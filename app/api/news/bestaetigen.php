<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
csrf_check();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST erlaubt');

$body    = json_decode(file_get_contents('php://input'), true);
$news_id = (int)($body['news_id'] ?? 0);
if (!$news_id) json_error(400, 'news_id erforderlich');

$pdo  = db();
$stmt = $pdo->prepare('SELECT id FROM news WHERE id = ? AND veroeffentlicht = 1');
$stmt->execute([$news_id]);
if (!$stmt->fetch()) json_error(404, 'News nicht gefunden');

$ins = $pdo->prepare('INSERT IGNORE INTO news_lesebestaetigung (news_id, user_id) VALUES (?, ?)');
$ins->execute([$news_id, $user['user_id']]);

json_ok(['ok' => true]);
