<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';

session_init();
require_auth();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Method not allowed');

$body = json_decode(file_get_contents('php://input'), true);
$endpoint = trim($body['endpoint'] ?? '');
$p256dh   = trim($body['keys']['p256dh'] ?? '');
$auth     = trim($body['keys']['auth'] ?? '');

if (!$endpoint || !$p256dh || !$auth) json_error(400, 'Ungültige Subscription');

$userId = $_SESSION['user_id'];
$pdo    = db();

$pdo->prepare("
    INSERT INTO push_subscriptions (user_id, endpoint, p256dh, auth_key)
    VALUES (?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth_key = VALUES(auth_key)
")->execute([$userId, $endpoint, $p256dh, $auth]);

json_ok(['ok' => true]);
