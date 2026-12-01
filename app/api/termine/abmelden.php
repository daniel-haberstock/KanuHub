<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['POST', 'DELETE'])) json_error(405, 'Nur POST/DELETE erlaubt');

csrf_check();

$body      = json_decode(file_get_contents('php://input'), true) ?? [];
$termin_id = trim($body['termin_id']    ?? $_GET['termin_id']    ?? '');
$termin_dt = trim($body['termin_datum'] ?? $_GET['termin_datum'] ?? '');
if (!$termin_id) json_error(400, 'termin_id erforderlich');
if (!$termin_dt || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_dt)) {
    json_error(400, 'termin_datum (YYYY-MM-DD) erforderlich');
}

$pdo = db();

if ($method === 'POST') {
    $grund = trim($body['grund'] ?? '');
    if (mb_strlen($grund) < 3) json_error(400, 'Bitte Grund angeben (mind. 3 Zeichen)');
    if (mb_strlen($grund) > 500) json_error(400, 'Grund zu lang (max. 500 Zeichen)');

    $stmt = $pdo->prepare("
        INSERT INTO training_abmeldungen (termin_id, termin_datum, user_id, grund)
        VALUES (?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE grund = VALUES(grund)
    ");
    $stmt->execute([$termin_id, $termin_dt, $user['user_id'], $grund]);
    json_ok(['ok' => true]);
}

// DELETE – Abmeldung rückgängig
$stmt = $pdo->prepare('DELETE FROM training_abmeldungen
                       WHERE termin_id = ? AND termin_datum = ? AND user_id = ?');
$stmt->execute([$termin_id, $termin_dt, $user['user_id']]);
json_ok(['ok' => true]);
