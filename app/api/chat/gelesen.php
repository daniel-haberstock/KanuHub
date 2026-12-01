<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';

session_init();
require_auth();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Method not allowed');
csrf_check();

$userId = (int)$_SESSION['user_id'];
$body   = json_decode(file_get_contents('php://input'), true);
$kanalId  = (int)($body['kanal_id']            ?? 0);
$letzteId = (int)($body['letzte_nachricht_id'] ?? 0);

if (!$kanalId || !$letzteId) json_error(400, 'Fehlende Parameter');

db()->prepare("
    INSERT INTO chat_gelesen (kanal_id, user_id, letzte_nachricht_id, gelesen_am)
    VALUES (?,?,?,NOW())
    ON DUPLICATE KEY UPDATE letzte_nachricht_id=GREATEST(letzte_nachricht_id,VALUES(letzte_nachricht_id)), gelesen_am=NOW()
")->execute([$kanalId, $userId, $letzteId]);

json_ok(['ok' => true]);
