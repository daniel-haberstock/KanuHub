<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';

session_init();
require_vorstand();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Method not allowed');

$newsId = (int)($_GET['news_id'] ?? 0);
if (!$newsId) json_error(400, 'news_id fehlt');

$stmt = db()->prepare("
    SELECT b.user_id, b.name, lb.bestaetigt_am
    FROM news_lesebestaetigung lb
    LEFT JOIN bekannte_nutzer b ON b.user_id = lb.user_id
    WHERE lb.news_id = ?
    ORDER BY lb.bestaetigt_am ASC
");
$stmt->execute([$newsId]);
json_ok($stmt->fetchAll(PDO::FETCH_ASSOC));
