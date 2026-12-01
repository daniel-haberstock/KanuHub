<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/push.php';
require_once __DIR__ . '/../../api/lib/settings.php';

require_auth();
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$lat  = isset($body['lat'])  && is_numeric($body['lat'])  ? (float)$body['lat']  : null;
$lon  = isset($body['lon'])  && is_numeric($body['lon'])  ? (float)$body['lon']  : null;
$acc  = isset($body['accuracy_m']) && is_numeric($body['accuracy_m']) ? (int)$body['accuracy_m'] : null;
$kontext = trim((string)($body['kontext'] ?? '')) ?: null;

$mn = $user['membership_no'] ?? null;

// Auf-Fahrt-Check (Voraussetzung)
$aktivTripId = null;
if ($mn) {
    try {
        $fb = fb_db();
        $st = $fb->prepare("SELECT id FROM members WHERE membership_no = ? LIMIT 1");
        $st->execute([$mn]);
        $memberId = (int)$st->fetchColumn();

        if ($memberId) {
            // Trip-Crew
            $st = $fb->prepare("SELECT t.id FROM trips t JOIN trip_crew tc ON tc.trip_id = t.id
                                WHERE tc.member_id = ? AND t.is_completed = 0 LIMIT 1");
            $st->execute([$memberId]);
            $aktivTripId = (int)($st->fetchColumn() ?: 0) ?: null;

            // Wenn nicht in Trip, dann Reservierung
            if (!$aktivTripId) {
                $st = $fb->prepare("SELECT id FROM boat_reservations
                                    WHERE member_id = ? AND reservation_start <= NOW() AND reservation_end >= NOW()
                                    LIMIT 1");
                $st->execute([$memberId]);
                if (!$st->fetchColumn()) {
                    // Kein Trip und keine Reservierung
                    json_error(403, 'SOS nur möglich wenn du gerade auf einer Fahrt oder Reservierung bist');
                }
            }
        }
    } catch (Throwable $e) {
        // Bei Fehler trotzdem zulassen — Sicherheit überwiegt
    }
}

try {
    $pdo = db();
    $st = $pdo->prepare("INSERT INTO sos_events (user_id, lat, lon, accuracy_m, kontext, aktive_trip_id)
                         VALUES (?,?,?,?,?,?)");
    $st->execute([$user['user_id'], $lat, $lon, $acc, $kontext, $aktivTripId]);
    $sosId = (int)$pdo->lastInsertId();

    audit_log('sos_ausloesen', 'sos_events', $sosId, [
        'lat' => $lat, 'lon' => $lon, 'accuracy_m' => $acc, 'trip_id' => $aktivTripId,
    ]);

    // SOS-Empfänger: konfigurierte Liste (komma-separiert) ODER fallback alle Vorstandsmitglieder
    $konfig = trim((string)app_setting('sos_empfaenger_user_ids', ''));
    if ($konfig !== '') {
        $ids = array_values(array_filter(array_map('intval', explode(',', $konfig))));
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $stIds = $pdo->prepare("SELECT user_id FROM bekannte_nutzer
                                    WHERE user_id IN ($ph) AND COALESCE(aktiv,1) = 1
                                      AND EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = bekannte_nutzer.user_id)");
            $stIds->execute($ids);
            $vIds = array_map('intval', $stIds->fetchAll(PDO::FETCH_COLUMN));
        } else {
            $vIds = [];
        }
    } else {
        // Fallback: alle Vorstandsmitglieder mit Push-Subscription
        $vIds = array_map('intval', $pdo->query("
            SELECT bn.user_id FROM bekannte_nutzer bn
            WHERE bn.rolle = 'vorstand' AND COALESCE(bn.aktiv,1) = 1
              AND EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = bn.user_id)
        ")->fetchAll(PDO::FETCH_COLUMN));
    }

    // Position-Beschreibung
    $posStr = ($lat !== null && $lon !== null) ? sprintf('%.5f, %.5f', $lat, $lon) : 'Position nicht verfügbar';
    $titel = '🚨 SOS von ' . ($user['name'] ?? 'Mitglied');
    $bodyText = $kontext ? mb_substr($kontext, 0, 80) . ' · ' . $posStr : $posStr;

    if ($vIds) {
        send_push($titel, $bodyText, '#/sos?id=' . $sosId, 'sos', $sosId, $vIds);
    }

    json_ok([
        'ok'        => true,
        'sos_id'    => $sosId,
        'empfaenger'=> count($vIds),
    ]);
} catch (Throwable $e) {
    json_error(500, $e->getMessage());
}
