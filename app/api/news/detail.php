<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET erlaubt');

$id = (int)($_GET['id'] ?? 0);
if (!$id) json_error(400, 'ID erforderlich');

$pdo  = db();
$stmt = $pdo->prepare("
    SELECT n.*,
           (SELECT COUNT(*) FROM news_lesebestaetigung WHERE news_id = n.id AND user_id = :uid) AS bereits_bestaetigt
    FROM news n WHERE n.id = :id AND n.veroeffentlicht = 1
");
$stmt->execute([':uid' => $user['user_id'], ':id' => $id]);
$news = $stmt->fetch();

if (!$news) json_error(404, 'Nicht gefunden');

$news['lesebestaetigung']  = (bool)$news['lesebestaetigung'];
$news['bereits_bestaetigt'] = (bool)$news['bereits_bestaetigt'];
$news['sticky']             = (bool)($news['sticky'] ?? 0);
$news['hat_langtext']       = mb_strlen(trim(strip_tags($news['inhalt'] ?? ''))) > 30;

// REDAXO-Felder anreichern (bild_url, web_url) — defensiv falls Migration 030 fehlt
$mediaUrl  = defined('REDAXO_MEDIA_URL')        ? REDAXO_MEDIA_URL        : '';
$detailUrl = defined('REDAXO_NEWS_DETAIL_URL')  ? REDAXO_NEWS_DETAIL_URL  : '';
$news['bild_url'] = !empty($news['bild']) ? $mediaUrl . rawurlencode($news['bild']) : null;
$news['web_url']  = (!empty($news['slug']) && $detailUrl)
    ? rtrim($detailUrl, '/') . '/' . rawurlencode($news['slug']) . '/'
    : null;

if ($news['lesebestaetigung'] && !$news['bereits_bestaetigt']) {
    json_ok(['requires_confirmation' => true, 'id' => $news['id'], 'titel' => $news['titel']]);
}

json_ok($news);
