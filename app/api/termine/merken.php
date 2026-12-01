<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['POST', 'DELETE'])) json_error(405, 'Nur POST/DELETE');
csrf_check();

$body  = json_decode(file_get_contents('php://input'), true) ?? [];
$tid   = trim($body['termin_id']    ?? $_GET['termin_id']    ?? '');
$datum = trim($body['termin_datum'] ?? $_GET['termin_datum'] ?? '');
if (!$tid)                                              json_error(400, 'termin_id erforderlich');
if (!$datum || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) json_error(400, 'termin_datum (YYYY-MM-DD) erforderlich');

$pdo = db();
if ($method === 'POST') {
    $pdo->prepare("INSERT IGNORE INTO termin_merken (user_id, termin_id, termin_datum) VALUES (?,?,?)")
        ->execute([$user['user_id'], $tid, $datum]);
    json_ok(['gemerkt' => true]);
} else {
    $pdo->prepare("DELETE FROM termin_merken WHERE user_id = ? AND termin_id = ? AND termin_datum = ?")
        ->execute([$user['user_id'], $tid, $datum]);
    json_ok(['gemerkt' => false]);
}
