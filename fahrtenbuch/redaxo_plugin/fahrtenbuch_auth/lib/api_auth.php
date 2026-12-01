<?php
/**
 * Fahrtenbuch Auth API
 *
 * Authentifiziert Benutzer über YCom (rex_ycom_user)
 *
 * Endpunkt: POST /api/fahrtenbuch/auth
 *
 * Request Body (JSON):
 * {
 *   "email": "user@example.com",
 *   "password": "password123"
 * }
 *
 * Response (JSON):
 * {
 *   "success": true,
 *   "member_id": 123,
 *   "first_name": "Max",
 *   "last_name": "Mustermann",
 *   "email": "user@example.com",
 *   "status": "Aktiv",
 *   "membership_no": "12345"
 * }
 */

header('Content-Type: application/json');

// ── Erlaubte Aufrufer ───────────────────────────────────────────────────
$allowedOrigins = [
    'https://fahrtenbuch.example.org',
    'https://example.org',
    'https://www.example.org',
];

// CORS-Header
$requestOrigin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($requestOrigin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $requestOrigin);
} else {
    header('Access-Control-Allow-Origin: https://fahrtenbuch.example.org');
}
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// ── Herkunftsprüfung (Server-to-Server oder erlaubte Domains) ──────────
$origin  = $_SERVER['HTTP_ORIGIN'] ?? '';
$referer = $_SERVER['HTTP_REFERER'] ?? '';
// Server-to-Server (cURL) sendet i.d.R. keinen Origin/Referer → erlaubt
$isAllowed = empty($origin) && empty($referer);
if (!$isAllowed) {
    foreach ($allowedOrigins as $allowed) {
        if ($origin === $allowed || strpos($referer, $allowed) === 0) {
            $isAllowed = true;
            break;
        }
    }
}
if (!$isAllowed) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
    exit;
}

// Bearer-Token-Authentifizierung (Server-to-Server)
$authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
// Gleicher Wert wie FAHRTENBUCH_API_KEY im Fahrtenbuch (mind. 32 Zeichen)
$expectedToken = getenv('FAHRTENBUCH_API_KEY') ?: 'HIER-EIGENEN-TOKEN-EINTRAGEN';
if (!preg_match('/^Bearer\s+(.+)$/i', $authHeader, $matches) || $matches[1] !== $expectedToken) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Nur POST-Requests erlauben
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Nur POST-Requests erlaubt']);
    exit;
}

try {
    // Request-Daten lesen
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    $email = $data['email'] ?? '';
    $password = $data['password'] ?? '';

    if (empty($email) || empty($password)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'E-Mail und Passwort erforderlich']);
        exit;
    }

    // Datenbankverbindung
    $sql = rex_sql::factory();

    // Benutzer aus YCom-Tabelle laden
    // Tabelle rex_ycom_user:
    //   login          = E-Mail-Login
    //   password        = bcrypt-Hash (YCom Standard)
    //   firstname       = Vorname
    //   name            = Nachname
    //   mitglied_nr     = int (wird im ycom-sync als membership_no verwendet)
    //   Mitglieds_Nummer = varchar (angezeigte Nummer, Fallback)
    //   status          = text ('0' oder '1')
    //   fahrtenbuch_passwort = Default-Dummy, wird NICHT für Auth verwendet
    $sql->setQuery('
        SELECT
            u.id,
            u.login as email,
            u.password as ycom_password,
            u.anrede,
            u.ycom_groups,
            u.firstname,
            u.name as last_name,
            u.status as ycom_status,
            CAST(u.mitglied_nr AS CHAR) as membership_no,
            u.Mitglieds_Nummer as membership_no_display
        FROM
            rex_ycom_user u
        WHERE
            u.login = :email
            AND u.status = :status
        LIMIT 1
    ', ['email' => $email, 'status' => '1']);

    if ($sql->getRows() === 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Ungültige Anmeldedaten']);
        exit;
    }

    // Passwort-Verifikation: YCom speichert bcrypt(sha1(passwort))
    // Hinweis: rex_sql::getValue() statt getRow() verwenden,
    // da getRow() Keys mit Tabellen-Prefix liefert (z.B. "u.ycom_password")
    $hashedPassword = $sql->getValue('ycom_password');

    $passwordValid = false;
    if (!empty($hashedPassword)) {
        $passwordValid = password_verify(sha1($password), $hashedPassword);
    }

    if (!$passwordValid) {
        http_response_code(401);
        echo json_encode(['success' => false, 'message' => 'Ungültige Anmeldedaten']);
        exit;
    }

    // Anrede mapping
    $anrede = $sql->getValue('anrede');
    $salutation = ($anrede == 2) ? 'Frau' : 'Herr';

    // Status mapping (aus ycom_groups)
    $ycomGroups = $sql->getValue('ycom_groups') ?: '';
    if (strpos($ycomGroups, ',') !== false) {
        $parts = explode(',', $ycomGroups);
        $groupId = trim($parts[0]);
    } else {
        $groupId = trim($ycomGroups);
    }

    $status = 'Aktiv';
    if ($groupId == 2) $status = 'Gastmitglied';
    else if ($groupId == 3) $status = 'Jugendmitglied';
    else if ($groupId == 4) $status = 'Ehrenmitglied';
    else if ($groupId == 5) $status = 'Passiv';

    // membership_no: Bevorzugt Mitglieds_Nummer (varchar), Fallback auf mitglied_nr (int)
    $membershipNoDisplay = $sql->getValue('membership_no_display') ?: '';
    $membershipNoInt     = $sql->getValue('membership_no') ?: '';
    $membershipNo = !empty($membershipNoDisplay) ? $membershipNoDisplay : $membershipNoInt;

    // Erfolgreiche Authentifizierung
    $response = [
        'success' => true,
        'ycom_user_id' => $sql->getValue('id'),
        'membership_no' => $membershipNo,
        'email' => $sql->getValue('email'),
        'first_name' => $sql->getValue('firstname') ?: '',
        'last_name' => $sql->getValue('last_name') ?: '',
        'salutation' => $salutation,
        'status' => $status,
        'message' => 'Authentifizierung erfolgreich'
    ];

    echo json_encode($response);

} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Serverfehler: ' . $e->getMessage()]);
}
