<?php
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../config/config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error(405, 'Nur POST erlaubt');
}

// Brute-Force-Schutz (IP-basiert, in Session)
session_name('kh_ratelimit');
session_start();
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$key = 'attempts_' . md5($ip);

if (!empty($_SESSION[$key]['blocked_until']) && time() < $_SESSION[$key]['blocked_until']) {
    $wait = ceil(($_SESSION[$key]['blocked_until'] - time()) / 60);
    json_error(429, "Zu viele Versuche, bitte {$wait} Minuten warten");
}

// Eingabe
$body = json_decode(file_get_contents('php://input'), true);
$email    = trim($body['username'] ?? $body['email'] ?? '');
$password = $body['password'] ?? '';

if (!$email || !$password) {
    json_error(400, 'E-Mail und Passwort erforderlich');
}

// Proxy-Aufruf an Fahrtenbuch-Beta-API
$apiUrl = rtrim(FAHRTENBUCH_API_URL, '/') . '/api/statistics/login.php';

$ch = curl_init($apiUrl);
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query(['email' => $email, 'password' => $password]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_CONNECTTIMEOUT => 4,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
]);
$raw      = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if ($curlErr) {
    error_log('[Kanuhub login] cURL Fehler: ' . $curlErr);
    json_error(502, 'Anmeldung derzeit nicht verfügbar');
}

$data = json_decode($raw, true);

if ($httpCode !== 200 || empty($data['success'])) {
    // Fehlversuch zählen
    $_SESSION[$key]['count'] = ($_SESSION[$key]['count'] ?? 0) + 1;
    if ($_SESSION[$key]['count'] >= 5) {
        $_SESSION[$key]['blocked_until'] = time() + 15 * 60;
    }
    $msg = 'E-Mail oder Passwort falsch';
    if (defined('DEBUG') && DEBUG) {
        $msg .= ' [HTTP ' . $httpCode . '] ' . substr($raw ?? '', 0, 200);
    }
    audit_log('login_fail', null, null, [
        'email' => $email,
        'http_code' => $httpCode,
        'attempts' => $_SESSION[$key]['count'] ?? 0,
    ], 0);
    json_error(401, $msg);
}

// Login erfolgreich — Rate-Limit zurücksetzen
unset($_SESSION[$key]);
session_write_close();

// Rolle ermitteln + Sperr-Check
$userId = (int)$data['member_id'];
$name   = $data['member_name'] ?? '';

$pdo = db();

// Sperr-Check (Tabelle existiert erst nach Migration 003)
try {
    $stmtG = $pdo->prepare('SELECT grund FROM gesperrte_nutzer WHERE user_id = ?');
    $stmtG->execute([$userId]);
    $gesperrt = $stmtG->fetch(PDO::FETCH_ASSOC);
    if ($gesperrt) {
        audit_log('login_blocked', 'bekannte_nutzer', $userId, [
            'reason' => 'gesperrt',
            'grund'  => $gesperrt['grund'] ?? null,
        ], $userId, $name);
        json_error(403, 'Dein Konto wurde gesperrt: ' . ($gesperrt['grund'] ?? ''));
    }
} catch (Exception $e) { /* Tabelle noch nicht vorhanden */ }

// Ex-Mitglied-Check: deaktivierte Konten dürfen sich nicht anmelden
try {
    $stmtA = $pdo->prepare('SELECT aktiv, status FROM bekannte_nutzer WHERE user_id = ?');
    $stmtA->execute([$userId]);
    $row = $stmtA->fetch(PDO::FETCH_ASSOC);
    if ($row && (int)$row['aktiv'] === 0) {
        audit_log('login_blocked', 'bekannte_nutzer', $userId, [
            'reason' => 'inaktiv',
            'status' => $row['status'] ?? null,
        ], $userId, $name);
        json_error(403, 'Dein Konto ist nicht mehr aktiv (' . ($row['status'] ?? 'Ex-Mitglied') . ')');
    }
} catch (Exception $e) { /* Spalte noch nicht vorhanden */ }

// Rolle + membership_no aus bekannte_nutzer (Source of Truth, vom Sync gesetzt)
$rolle = 'mitglied';
$membershipNo = null;
try {
    $stmtR = $pdo->prepare('SELECT rolle, membership_no FROM bekannte_nutzer WHERE user_id = ?');
    $stmtR->execute([$userId]);
    $row = $stmtR->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $rolle = $row['rolle'] ?: 'mitglied';
        $membershipNo = $row['membership_no'] ?? null;
    }
} catch (Exception $e) {
    // Spalten evtl. noch nicht vorhanden
    try {
        $stmtR = $pdo->prepare('SELECT rolle FROM bekannte_nutzer WHERE user_id = ?');
        $stmtR->execute([$userId]);
        $rolle = $stmtR->fetchColumn() ?: 'mitglied';
    } catch (Exception $e2) {}
}

// Trainingsgruppen des Users laden (nur die mit training_gruppe=1)
$trainingsgruppen = [];
try {
    $stmtT = $pdo->prepare("
        SELECT g.id, g.name FROM bekannte_nutzer_gruppen bng
        JOIN redaxo_gruppen g ON g.id = bng.gruppe_id
        WHERE bng.user_id = ? AND g.training_gruppe = 1
    ");
    $stmtT->execute([$userId]);
    foreach ($stmtT->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $trainingsgruppen[] = ['id' => (int)$row['id'], 'name' => $row['name']];
    }
} catch (Exception $e) { /* Tabellen evtl. noch nicht vorhanden */ }

// Statistik-Sichtbarkeit aus Fahrtenbuch-Antwort
$hideStats    = isset($data['hide_statistics']) ? ($data['hide_statistics'] === null ? null : (int)$data['hide_statistics']) : null;
$hideLocked   = !empty($data['hide_statistics_locked'])           ? 1 : 0;
$hideReturned = !empty($data['hide_statistics_returned_visible']) ? 1 : 0;

// Session anlegen
session_init();
session_regenerate_id(true);

$_SESSION['user_id']                          = $userId;
$_SESSION['name']                             = $name;
$_SESSION['email']                            = $email;
$_SESSION['rolle']                            = $rolle;
$_SESSION['membership_no']                    = $membershipNo;
$_SESSION['trainingsgruppen']                 = $trainingsgruppen;
$_SESSION['login_at']                         = time();
$_SESSION['csrf_token']                       = bin2hex(random_bytes(32));
$_SESSION['hide_statistics']                  = $hideStats;
$_SESSION['hide_statistics_locked']           = $hideLocked;
$_SESSION['hide_statistics_returned_visible'] = $hideReturned;

// Nutzer in bekannte_nutzer tracken + Sichtbarkeit + hide_statistics
try {
    // App-Version aus Request-Header (X-App-Version) — Client liefert sie beim Login mit
    $appVersion = $_SERVER['HTTP_X_APP_VERSION'] ?? null;
    if ($appVersion !== null) {
        $appVersion = substr(preg_replace('/[^a-zA-Z0-9._-]/', '', $appVersion), 0, 20) ?: null;
    }

    $stmt = $pdo->prepare("
        INSERT INTO bekannte_nutzer (user_id, name, email, rolle, letzter_login, app_version,
            hide_statistics, hide_statistics_locked, hide_statistics_returned_visible)
        VALUES (?,?,?,?,NOW(),?,?,?,?)
        ON DUPLICATE KEY UPDATE
            name=VALUES(name), email=VALUES(email), rolle=VALUES(rolle), letzter_login=NOW(),
            app_version=COALESCE(VALUES(app_version), app_version),
            hide_statistics=VALUES(hide_statistics),
            hide_statistics_locked=VALUES(hide_statistics_locked),
            hide_statistics_returned_visible=VALUES(hide_statistics_returned_visible)
    ");
    $stmt->execute([$userId, $name, $email, $rolle, $appVersion, $hideStats, $hideLocked, $hideReturned]);

    // Mitglieder-Profil in Session laden (sichtbar, hat_ausgeblendet)
    $profil = $pdo->prepare('SELECT sichtbar, hat_ausgeblendet FROM bekannte_nutzer WHERE user_id = ?');
    $profil->execute([$userId]);
    $profilRow = $profil->fetch(PDO::FETCH_ASSOC);
    $_SESSION['sichtbar']         = $profilRow ? (bool)$profilRow['sichtbar']         : false;
    $_SESSION['hat_ausgeblendet'] = $profilRow ? (bool)$profilRow['hat_ausgeblendet'] : false;
} catch (Exception $e) {
    $_SESSION['sichtbar']         = false;
    $_SESSION['hat_ausgeblendet'] = false;
}

audit_log('login_ok', 'bekannte_nutzer', $userId, [
    'rolle' => $rolle,
    'gruppen_count' => count($trainingsgruppen),
], $userId, $name);

json_ok([
    'ok'         => true,
    'user'       => current_user(),
    'csrf_token' => $_SESSION['csrf_token'],
]);
