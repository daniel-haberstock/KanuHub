<?php
/**
 * Kiosk-Heartbeat: Bootshaus-PC ruft alle 5 Min auf.
 *
 * Eingang:  POST mit Bearer-Token (KIOSK_AUTH_TOKEN)
 *           Optional: multipart-File 'screenshot' (PNG vom Chromium)
 *           Optional: form-Field 'ack_reboot'            = '1' wenn Kiosk Reboot bestätigt
 *           Optional: form-Field 'ack_chromium_restart'  = '1' wenn Chromium-Restart bestätigt
 *
 * Antwort:  JSON { reboot: bool, chromium_restart: bool, message: '...' }
 *           reboot=true heißt: Kiosk soll JETZT rebooten.
 *           chromium_restart=true heißt: nur Chromium killen (Watchdog startet neu).
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/push.php';
require_once __DIR__ . '/../../api/lib/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');

// Bearer-Token-Auth
$hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
$token = preg_match('/^Bearer\s+(.+)$/i', $hdr, $m) ? $m[1] : ($_POST['token'] ?? '');
if (!defined('KIOSK_AUTH_TOKEN') || !hash_equals(KIOSK_AUTH_TOKEN, (string)$token)) {
    json_error(401, 'Ungültiger Token');
}

$pdo = db();
$ip  = $_SERVER['REMOTE_ADDR']     ?? null;
$ua  = mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

// Optionale ACKs: Kiosk bestätigt, dass er die letzte Aktion umsetzt
$ackReboot   = !empty($_POST['ack_reboot']);
$ackChromium = !empty($_POST['ack_chromium_restart']);

// Pi-Status: Chromium-Prozess + Screen-Blanking
$chromiumAlive = !empty($_POST['chromium_alive']);
$screenBlanked = !empty($_POST['screen_blanked']);
$idleSeconds   = (int)($_POST['idle_seconds'] ?? 0);

// Screenshot speichern (wenn beigelegt)
$screenshotPfad = null;
if (!empty($_FILES['screenshot']['tmp_name']) && is_uploaded_file($_FILES['screenshot']['tmp_name'])) {
    $size = (int)$_FILES['screenshot']['size'];
    // Max 2 MB
    if ($size > 0 && $size <= 2 * 1024 * 1024) {
        $type = mime_content_type($_FILES['screenshot']['tmp_name']);
        if (in_array($type, ['image/png','image/jpeg','image/webp'], true)) {
            $dir = __DIR__ . '/../../uploads/kiosk';
            if (!is_dir($dir)) @mkdir($dir, 0755, true);
            // Alte Screenshots aufräumen (älter als 1 Stunde)
            foreach (glob($dir . '/screenshot_*.{png,jpg,jpeg,webp}', GLOB_BRACE) ?: [] as $old) {
                if (time() - filemtime($old) > 3600) @unlink($old);
            }
            $ext = $type === 'image/jpeg' ? 'jpg' : ($type === 'image/webp' ? 'webp' : 'png');
            $name = 'screenshot_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $dest = $dir . '/' . $name;
            if (@move_uploaded_file($_FILES['screenshot']['tmp_name'], $dest)) {
                $screenshotPfad = 'uploads/kiosk/' . $name;
            }
        }
    }
}

// ── Helligkeit messen: erkennt "Chromium tot, nur Cursor sichtbar"-Bildschirm ──
// Schwelle 8 % vom Max (255*3 RGB-Summe). Unter 8 % → "schwarz" verdächtig.
$avgBrightness   = null;
$brightnessKnown = false;
if ($screenshotPfad && function_exists('imagecreatefromjpeg')) {
    $absPath = __DIR__ . '/../../' . $screenshotPfad;
    $img = @imagecreatefromjpeg($absPath) ?: @imagecreatefrompng($absPath) ?: @imagecreatefromwebp($absPath);
    if ($img) {
        $w = imagesx($img);
        $h = imagesy($img);
        // Subsampling — bei 1920×1080 mit step=20 → ~5000 Samples, ms-Bereich
        $step = max(10, (int)(min($w, $h) / 50));
        $sum = 0; $n = 0;
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $rgb = imagecolorat($img, $x, $y);
                $sum += (($rgb >> 16) & 0xFF) + (($rgb >> 8) & 0xFF) + ($rgb & 0xFF);
                $n++;
            }
        }
        imagedestroy($img);
        if ($n > 0) {
            // 0–100 % (Max RGB-Summe pro Pixel = 765)
            $avgBrightness   = round(($sum / $n) / 7.65, 2);
            $brightnessKnown = true;
        }
    }
}

// State updaten: Heartbeat + optional Screenshot + ACK + Helligkeit
$pdo->prepare("
    UPDATE kiosk_state SET
        letzter_heartbeat = NOW(),
        letzte_ip         = ?,
        letzte_user_agent = ?,
        screenshot_pfad   = COALESCE(?, screenshot_pfad),
        screenshot_updated_at     = CASE WHEN ? IS NOT NULL THEN NOW() ELSE screenshot_updated_at END,
        screenshot_avg_brightness = CASE WHEN ? = 1 THEN ? ELSE screenshot_avg_brightness END
    WHERE id = 1
")->execute([$ip, $ua, $screenshotPfad, $screenshotPfad, (int)$brightnessKnown, $avgBrightness]);

// ── Black-Screen-Eskalation: 3-3-3-2 Schema ──
// Phase 1 — Auto-Heilung: alle 3 schwarzen Heartbeats (~15 min) → Chromium-Restart
//          (jeweils 3 weitere dazwischen, max 3 Versuche)
// Phase 2 — Eskalation:   nach 3. Restart 2 weitere schwarze (~10 min) → Push an Super-Admin
$BLACK_THRESHOLD       = 8.0;   // Prozent
$RESTART_TRIGGER       = 3;     // 3 Heartbeats × 5 min = ~15 min vor jedem Restart
$ESCALATION_TRIGGER    = 2;     // 2 weitere = ~10 min nach 3. Restart → Push
$MAX_AUTO_RESTARTS     = 3;     // danach Push, kein weiterer Restart
$DAY_WINDOW_FROM       = '07:00:00';
$DAY_WINDOW_TO         = '22:00:00';

// Bei aktivem Screen-Blanking (X-Server-Screensaver) ist der Framebuffer
// absichtlich schwarz — kein Defekt. Black-Screen-Detection in dem Fall
// komplett überspringen.
if ($brightnessKnown && !$screenBlanked) {
    $isBlack = $avgBrightness < $BLACK_THRESHOLD;

    if ($isBlack) {
        $pdo->prepare("UPDATE kiosk_state
                       SET consecutive_black_screens = consecutive_black_screens + 1
                       WHERE id = 1")->execute();
    } else {
        // Bildschirm wieder normal hell → Counter UND Eskalation komplett zurücksetzen
        $pdo->prepare("UPDATE kiosk_state
                       SET consecutive_black_screens = 0,
                           auto_restart_attempts     = 0,
                           escalated_at              = NULL
                       WHERE id = 1")->execute();
    }

    // Aktuellen State lesen für Eskalations-Entscheidung
    $stmt = $pdo->prepare("SELECT consecutive_black_screens, auto_restart_attempts,
                                  chromium_restart_pending, neustart_pending,
                                  last_auto_restart_at, escalated_at,
                                  TIME(NOW()) AS jetzt
                           FROM kiosk_state WHERE id = 1");
    $stmt->execute();
    $st = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $countBlack     = (int)($st['consecutive_black_screens'] ?? 0);
    $attempts       = (int)($st['auto_restart_attempts']     ?? 0);
    $alreadyPending = !empty($st['chromium_restart_pending']) || !empty($st['neustart_pending']);
    $inDayWindow    = ($st['jetzt'] >= $DAY_WINDOW_FROM && $st['jetzt'] <= $DAY_WINDOW_TO);

    // Dynamische Schwelle: 3 vor jedem Restart, 2 vor Push nach 3 Restarts
    $threshold = ($attempts < $MAX_AUTO_RESTARTS) ? $RESTART_TRIGGER : $ESCALATION_TRIGGER;

    // Auto-Trigger sperren, wenn gerade ein ACK kommt (sonst würde unten der ACK-Handler
    // den frisch gesetzten Flag direkt wieder löschen)
    if ($isBlack && $countBlack >= $threshold && !$alreadyPending
        && !$ackReboot && !$ackChromium && $inDayWindow) {
        if ($attempts < $MAX_AUTO_RESTARTS) {
            // Auto-Chromium-Restart triggern
            $pdo->prepare("UPDATE kiosk_state
                           SET chromium_restart_pending = 1,
                               chromium_restart_angefordert_am = NOW(),
                               chromium_restart_angefordert_von = NULL,
                               chromium_restart_bestaetigt_am = NULL,
                               last_auto_restart_at = NOW(),
                               auto_restart_attempts = auto_restart_attempts + 1,
                               consecutive_black_screens = 0
                           WHERE id = 1")->execute();
            $grund = sprintf('Auto-Heilung Versuch %d/%d — Bildschirm schwarz (avg=%.1f%%)',
                             $attempts + 1, $MAX_AUTO_RESTARTS, (float)$avgBrightness);
            $pdo->prepare("INSERT INTO kiosk_reboot_log (angefordert_von, art, grund)
                           VALUES (NULL, 'chromium', ?)")->execute([$grund]);
            // chromium_restart_pending=1 wird vom folgenden SELECT mitgelesen → kommt automatisch in $chromium
        } elseif (empty($st['escalated_at'])) {
            // 3 Versuche durch, immer noch schwarz → Push an Super-Admin
            $superMNs = super_admin_member_nos();
            $adminIds = [];
            if ($superMNs) {
                $ph = implode(',', array_fill(0, count($superMNs), '?'));
                $q = $pdo->prepare("SELECT user_id FROM bekannte_nutzer
                                     WHERE membership_no IN ($ph) AND COALESCE(aktiv,1) = 1");
                $q->execute($superMNs);
                $adminIds = array_map('intval', $q->fetchAll(PDO::FETCH_COLUMN));
            }
            if ($adminIds) {
                send_push(
                    '⚠ Kiosk Bootshaus — Schwarzer Bildschirm',
                    sprintf('Auto-Heilung fehlgeschlagen nach %d Versuchen (Helligkeit %.1f%%). Bitte vor Ort prüfen.',
                            $MAX_AUTO_RESTARTS, (float)$avgBrightness),
                    '/admin/pages/app/kiosk.php',
                    'kiosk', null,
                    $adminIds
                );
            }
            $pdo->prepare("UPDATE kiosk_state SET escalated_at = NOW() WHERE id = 1")->execute();
        }
    }
}

// Flags prüfen — bei ACK Flag löschen und Historie aktualisieren
$stmt = $pdo->prepare("SELECT neustart_pending, chromium_restart_pending FROM kiosk_state WHERE id = 1");
$stmt->execute();
$row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
$reboot   = (bool)($row['neustart_pending']           ?? 0);
$chromium = (bool)($row['chromium_restart_pending']   ?? 0);

if ($reboot && $ackReboot) {
    $pdo->prepare("UPDATE kiosk_state
                   SET neustart_pending = 0,
                       neustart_bestaetigt_am = NOW()
                   WHERE id = 1")->execute();
    $pdo->prepare("UPDATE kiosk_reboot_log
                   SET bestaetigt_am = NOW()
                   WHERE bestaetigt_am IS NULL AND art = 'reboot'
                   ORDER BY id DESC
                   LIMIT 1")->execute();
}

if ($chromium && $ackChromium) {
    $pdo->prepare("UPDATE kiosk_state
                   SET chromium_restart_pending = 0,
                       chromium_restart_bestaetigt_am = NOW()
                   WHERE id = 1")->execute();
    $pdo->prepare("UPDATE kiosk_reboot_log
                   SET bestaetigt_am = NOW()
                   WHERE bestaetigt_am IS NULL AND art = 'chromium'
                   ORDER BY id DESC
                   LIMIT 1")->execute();
}

$rebootDue   = $reboot   && !$ackReboot;    // bei ACK schon ausgeführt → nicht nochmal
$chromiumDue = $chromium && !$ackChromium;

// Reboot hat Priorität vor Chromium-Restart (wenn beide pending sind)
$msg = 'OK';
if ($rebootDue)        $msg = 'Bitte jetzt neu starten';
elseif ($chromiumDue)  $msg = 'Bitte Chromium neu starten';
elseif ($ackReboot)    $msg = 'Reboot bestätigt';
elseif ($ackChromium)  $msg = 'Chromium-Restart bestätigt';

json_ok([
    'reboot'           => $rebootDue,
    'chromium_restart' => $chromiumDue && !$rebootDue,  // bei Reboot keinen Chromium-Restart triggern
    'message'          => $msg,
]);
