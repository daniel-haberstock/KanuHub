<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();
$pdo  = db();

// ── GET: eigenes Profil laden ─────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    // Spalten termin_erinnerung / news_benachrichtigung evtl. noch nicht da — defensiv
    try {
        $stmt = $pdo->prepare('SELECT sichtbar, hat_ausgeblendet, telefon, telefon_sichtbar,
                                       email, email_sichtbar,
                                       COALESCE(termin_erinnerung,1) AS termin_erinnerung,
                                       COALESCE(news_benachrichtigung,1) AS news_benachrichtigung
                                FROM bekannte_nutzer WHERE user_id = ?');
        $stmt->execute([$user['user_id']]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?? [];
    } catch (Throwable $e) {
        try {
            $stmt = $pdo->prepare('SELECT sichtbar, hat_ausgeblendet, telefon, telefon_sichtbar,
                                           email, email_sichtbar, COALESCE(termin_erinnerung,1) AS termin_erinnerung
                                    FROM bekannte_nutzer WHERE user_id = ?');
            $stmt->execute([$user['user_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?? [];
        } catch (Throwable $e2) {
            $stmt = $pdo->prepare('SELECT sichtbar, hat_ausgeblendet, telefon, telefon_sichtbar, email, email_sichtbar
                                    FROM bekannte_nutzer WHERE user_id = ?');
            $stmt->execute([$user['user_id']]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC) ?? [];
        }
        $row['termin_erinnerung']     = $row['termin_erinnerung']     ?? 1;
        $row['news_benachrichtigung'] = $row['news_benachrichtigung'] ?? 1;
    }
    // Geburtstag + nach_fahrt_push defensiv nachladen
    $extra = ['geburtstag' => null, 'nach_fahrt_push' => true];
    try {
        $st2 = $pdo->prepare('SELECT geburtstag, COALESCE(nach_fahrt_push,1) AS nach_fahrt_push FROM bekannte_nutzer WHERE user_id = ?');
        $st2->execute([$user['user_id']]);
        $r2 = $st2->fetch(PDO::FETCH_ASSOC);
        if ($r2) {
            $extra['geburtstag']      = $r2['geburtstag'] ?? null;
            $extra['nach_fahrt_push'] = (bool)($r2['nach_fahrt_push'] ?? 1);
        }
    } catch (Throwable $e) { /* Migrations evtl. fehlen */ }

    // Zielgruppen-Felder defensiv nachladen (Migration 039)
    $emailZ   = (bool)($row['email_sichtbar']   ?? 0) ? 'mitglieder' : 'privat';
    $telefonZ = (bool)($row['telefon_sichtbar'] ?? 0) ? 'mitglieder' : 'privat';
    try {
        $st3 = $pdo->prepare('SELECT email_zielgruppe, telefon_zielgruppe FROM bekannte_nutzer WHERE user_id = ?');
        $st3->execute([$user['user_id']]);
        $r3 = $st3->fetch(PDO::FETCH_ASSOC);
        if ($r3) {
            $emailZ   = $r3['email_zielgruppe']   ?? $emailZ;
            $telefonZ = $r3['telefon_zielgruppe'] ?? $telefonZ;
        }
    } catch (Throwable $e) { /* Migration 039 evtl. noch nicht durch */ }

    json_ok([
        'sichtbar'              => (bool)($row['sichtbar']         ?? 0),
        'hat_ausgeblendet'      => (bool)($row['hat_ausgeblendet'] ?? 0),
        'kann_ausblenden'       => !(bool)($row['hat_ausgeblendet'] ?? 0),
        'telefon'               => $row['telefon']          ?? '',
        'telefon_sichtbar'      => (bool)($row['telefon_sichtbar'] ?? 0),
        'telefon_zielgruppe'    => $telefonZ,
        'email'                 => $row['email']            ?? '',
        'email_sichtbar'        => (bool)($row['email_sichtbar']   ?? 0),
        'email_zielgruppe'      => $emailZ,
        'termin_erinnerung'     => (bool)($row['termin_erinnerung']     ?? 1),
        'news_benachrichtigung' => (bool)($row['news_benachrichtigung'] ?? 1),
        'geburtstag'            => $extra['geburtstag'],
        'nach_fahrt_push'       => $extra['nach_fahrt_push'],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur GET/POST');
csrf_check();

$body    = json_decode(file_get_contents('php://input'), true) ?? [];
$aktion  = $body['aktion'] ?? '';

$stmt = $pdo->prepare('SELECT sichtbar, hat_ausgeblendet FROM bekannte_nutzer WHERE user_id = ?');
$stmt->execute([$user['user_id']]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) json_error(404, 'Profil nicht gefunden');

$sichtbar         = (bool)$row['sichtbar'];
$hat_ausgeblendet = (bool)$row['hat_ausgeblendet'];

if ($aktion === 'onboarding_setzen') {
    // Erst-Wahl beim ersten Login. Drei mögliche Modi:
    //   'voll_sichtbar'  → in Mitgliederliste UND in Statistik mit Klarnamen
    //   'nur_statistik'  → in Mitgliederliste anonym, aber in Erfolgs-Feeds mit Namen
    //   'voll_anonym'    → überall anonym (Mitgliederliste aus, Statistik-Feeds anonymisiert)
    $modus = (string)($body['modus'] ?? '');
    $valid = ['voll_sichtbar' => [1, 0], 'nur_statistik' => [0, 0], 'voll_anonym' => [0, 1]];
    if (!isset($valid[$modus])) json_error(400, 'Ungültiger Modus');
    [$neuSichtbar, $neuHide] = $valid[$modus];
    try {
        $pdo->prepare('UPDATE bekannte_nutzer
                          SET sichtbar = ?, hide_statistics = ?
                        WHERE user_id = ?')
            ->execute([$neuSichtbar, $neuHide, $user['user_id']]);
    } catch (Throwable $e) {
        // Spalte hide_statistics evtl. erst nach Migration 004
        $pdo->prepare('UPDATE bekannte_nutzer SET sichtbar = ? WHERE user_id = ?')
            ->execute([$neuSichtbar, $user['user_id']]);
    }
    $_SESSION['sichtbar']        = (bool)$neuSichtbar;
    $_SESSION['hide_statistics'] = (int)$neuHide;
    json_ok([
        'sichtbar'        => (bool)$neuSichtbar,
        'hide_statistics' => (int)$neuHide,
        'modus'           => $modus,
    ]);
}

if ($aktion === 'sichtbar_ein') {
    $pdo->prepare('UPDATE bekannte_nutzer SET sichtbar = 1 WHERE user_id = ?')->execute([$user['user_id']]);
    json_ok(['sichtbar' => true]);
}

if ($aktion === 'sichtbar_aus') {
    if ($hat_ausgeblendet) {
        json_error(403, 'Du hast dein einmaliges Ausblenden bereits verwendet');
    }
    if (!$sichtbar) {
        json_error(400, 'Du bist bereits ausgeblendet');
    }
    $pdo->prepare('UPDATE bekannte_nutzer SET sichtbar = 0, hat_ausgeblendet = 1 WHERE user_id = ?')->execute([$user['user_id']]);
    json_ok(['sichtbar' => false, 'hat_ausgeblendet' => true]);
}

if ($aktion === 'telefon') {
    $tel = isset($body['telefon']) ? trim(substr($body['telefon'], 0, 50)) : '';
    $pdo->prepare('UPDATE bekannte_nutzer SET telefon = ? WHERE user_id = ?')->execute([$tel ?: null, $user['user_id']]);
    json_ok(['telefon' => $tel]);
}

if ($aktion === 'telefon_sichtbar') {
    $val = !empty($body['sichtbar']) ? 1 : 0;
    $pdo->prepare('UPDATE bekannte_nutzer SET telefon_sichtbar = ? WHERE user_id = ?')->execute([$val, $user['user_id']]);
    json_ok(['telefon_sichtbar' => (bool)$val]);
}

if ($aktion === 'email') {
    $mail = isset($body['email']) ? trim(substr($body['email'], 0, 255)) : '';
    if ($mail !== '' && !filter_var($mail, FILTER_VALIDATE_EMAIL)) {
        json_error(400, 'Ungültige E-Mail-Adresse');
    }
    $pdo->prepare('UPDATE bekannte_nutzer SET email = ? WHERE user_id = ?')->execute([$mail ?: null, $user['user_id']]);
    json_ok(['email' => $mail]);
}

if ($aktion === 'email_sichtbar') {
    $val = !empty($body['sichtbar']) ? 1 : 0;
    $pdo->prepare('UPDATE bekannte_nutzer SET email_sichtbar = ? WHERE user_id = ?')->execute([$val, $user['user_id']]);
    json_ok(['email_sichtbar' => (bool)$val]);
}

if ($aktion === 'email_zielgruppe' || $aktion === 'telefon_zielgruppe') {
    $feld = $aktion;
    $val  = (string)($body['zielgruppe'] ?? 'privat');
    if (!in_array($val, ['privat','vorstand','mitglieder'], true)) {
        json_error(400, 'Ungültige Zielgruppe');
    }
    // Sync mit Legacy-Flag (sichtbar = mitglieder)
    $sichtbarLegacy = $val === 'mitglieder' ? 1 : 0;
    $sichtbarSpalte = $aktion === 'email_zielgruppe' ? 'email_sichtbar' : 'telefon_sichtbar';
    try {
        $pdo->prepare("UPDATE bekannte_nutzer SET $feld = ?, $sichtbarSpalte = ? WHERE user_id = ?")
            ->execute([$val, $sichtbarLegacy, $user['user_id']]);
    } catch (Throwable $e) {
        json_error(500, "Spalte $feld fehlt — Migration 039 ausführen");
    }
    json_ok([$feld => $val, $sichtbarSpalte => (bool)$sichtbarLegacy]);
}

if ($aktion === 'termin_erinnerung') {
    $val = !empty($body['aktiv']) ? 1 : 0;
    try {
        $pdo->prepare('UPDATE bekannte_nutzer SET termin_erinnerung = ? WHERE user_id = ?')->execute([$val, $user['user_id']]);
    } catch (Throwable $e) {
        json_error(500, 'Spalte termin_erinnerung fehlt — Migration 019 ausführen');
    }
    json_ok(['termin_erinnerung' => (bool)$val]);
}

if ($aktion === 'nach_fahrt_push') {
    $val = !empty($body['aktiv']) ? 1 : 0;
    try {
        $pdo->prepare('UPDATE bekannte_nutzer SET nach_fahrt_push = ? WHERE user_id = ?')->execute([$val, $user['user_id']]);
    } catch (Throwable $e) {
        json_error(500, 'Spalte nach_fahrt_push fehlt — Migration 035 ausführen');
    }
    json_ok(['nach_fahrt_push' => (bool)$val]);
}

if ($aktion === 'geburtstag') {
    $d = trim($body['datum'] ?? '');
    if ($d !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) json_error(400, 'Ungültiges Datum');
    try {
        $pdo->prepare('UPDATE bekannte_nutzer SET geburtstag = ? WHERE user_id = ?')
            ->execute([$d !== '' ? $d : null, $user['user_id']]);
    } catch (Throwable $e) {
        json_error(500, 'Spalte geburtstag fehlt — Migration 038 ausführen');
    }
    json_ok(['geburtstag' => $d !== '' ? $d : null]);
}

if ($aktion === 'news_benachrichtigung') {
    $val = !empty($body['aktiv']) ? 1 : 0;
    try {
        $pdo->prepare('UPDATE bekannte_nutzer SET news_benachrichtigung = ? WHERE user_id = ?')->execute([$val, $user['user_id']]);
    } catch (Throwable $e) {
        json_error(500, 'Spalte news_benachrichtigung fehlt — Migration 027 ausführen');
    }
    json_ok(['news_benachrichtigung' => (bool)$val]);
}

json_error(400, 'Unbekannte Aktion');
