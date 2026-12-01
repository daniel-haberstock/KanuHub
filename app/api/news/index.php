<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

session_init();
require_auth();
$user = current_user();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    try {
        $pdo  = db();
        // Defensiv: erst mit neuen Feldern probieren, sonst Legacy-Query
        try {
            $stmt = $pdo->prepare("
                SELECT n.id, n.titel, n.inhalt, n.bild, n.link_extern, n.button_label, n.slug,
                       COALESCE(n.sticky,0) AS sticky,
                       n.lesebestaetigung, n.erstellt_am,
                       (SELECT COUNT(*) FROM news_lesebestaetigung WHERE news_id = n.id AND user_id = :uid) AS bereits_bestaetigt
                FROM news n
                WHERE n.veroeffentlicht = 1
                ORDER BY COALESCE(n.sticky,0) DESC, n.erstellt_am DESC
                LIMIT 50
            ");
            $stmt->execute([':uid' => $user['user_id']]);
            $rows = $stmt->fetchAll();
        } catch (Throwable $e) {
            // Legacy-Fallback
            $stmt = $pdo->prepare("
                SELECT n.id, n.titel, n.inhalt,
                       n.lesebestaetigung, n.erstellt_am,
                       (SELECT COUNT(*) FROM news_lesebestaetigung WHERE news_id = n.id AND user_id = :uid) AS bereits_bestaetigt
                FROM news n
                WHERE n.veroeffentlicht = 1
                ORDER BY n.erstellt_am DESC
                LIMIT 50
            ");
            $stmt->execute([':uid' => $user['user_id']]);
            $rows = $stmt->fetchAll();
        }
    } catch (Throwable $e) {
        json_error(500, 'Datenbankfehler: ' . $e->getMessage());
    }

    $mediaUrl = defined('REDAXO_MEDIA_URL') ? REDAXO_MEDIA_URL : '';
    $detailUrl = defined('REDAXO_NEWS_DETAIL_URL') ? REDAXO_NEWS_DETAIL_URL : '';

    foreach ($rows as &$r) {
        $plain = trim(strip_tags($r['inhalt'] ?? ''));
        $r['vorschau']           = mb_substr($plain, 0, 150);
        $r['hat_langtext']       = mb_strlen($plain) > 30;  // alles drüber gilt als "echter" Inhalt
        $r['lesebestaetigung']   = (bool)$r['lesebestaetigung'];
        $r['bereits_bestaetigt'] = (bool)$r['bereits_bestaetigt'];
        $r['autor_name']         = 'Vorstand';
        $r['sticky']             = (bool)($r['sticky'] ?? 0);

        // Bild-URL absolut machen
        $r['bild_url'] = !empty($r['bild']) ? $mediaUrl . rawurlencode($r['bild']) : null;

        // Web-Detail-Link auf Vereinsseite (Slug-basiert) — falls vorhanden
        $r['web_url'] = (!empty($r['slug']) && $detailUrl)
            ? rtrim($detailUrl, '/') . '/' . rawurlencode($r['slug']) . '/'
            : null;

        unset($r['inhalt']);
    }

    json_ok($rows);
}

if ($method === 'POST') {
    // News werden in REDAXO erstellt — App-interner Composer ist abgeschaltet.
    // Endpoint bleibt für interne Skripte (z.B. Cron-Sync) erreichbar, ist aber für User gesperrt.
    if (empty($_SERVER['HTTP_X_INTERNAL_SYNC']) || $_SERVER['HTTP_X_INTERNAL_SYNC'] !== (defined('SYNC_SECRET_TOKEN') ? SYNC_SECRET_TOKEN : '__nope__')) {
        json_error(410, 'News-Composer abgeschaltet — News werden in REDAXO erstellt');
    }
    if ($user['rolle'] !== 'vorstand') json_error(403, 'Nur für Vorstand');
    csrf_check();

    $body = json_decode(file_get_contents('php://input'), true);
    $titel    = trim($body['titel'] ?? '');
    $inhalt   = trim($body['inhalt'] ?? '');
    $bestaet  = !empty($body['lesebestaetigung']) ? 1 : 0;
    $pushText = trim($body['push_text'] ?? '');     // optional — sonst News-Titel
    $sendPush = !isset($body['send_push']) || !empty($body['send_push']); // default: ja

    if (!$titel || !$inhalt) json_error(400, 'Titel und Inhalt erforderlich');
    if (mb_strlen($titel) > 255) json_error(400, 'Titel zu lang');

    try {
        $pdo  = db();
        $stmt = $pdo->prepare("
            INSERT INTO news (titel, inhalt, autor_id, lesebestaetigung, veroeffentlicht)
            VALUES (?, ?, ?, ?, 1)
        ");
        $stmt->execute([$titel, $inhalt, $user['user_id'], $bestaet]);
        $newsId = (int)$pdo->lastInsertId();

        if ($sendPush) {
            require_once __DIR__ . '/../lib/push.php';
            $vorschau = mb_substr(strip_tags($inhalt), 0, 120);
            $bodyTxt = $pushText !== '' ? $pushText : $vorschau;
            send_push_news("News: $titel", $bodyTxt, '#/news');
            // push_gesendet-Flag setzen, falls Spalte existiert
            try { $pdo->prepare('UPDATE news SET push_gesendet = 1 WHERE id = ?')->execute([$newsId]); }
            catch (Throwable $e) { /* Spalte evtl. nicht da */ }
        }

        json_ok(['id' => $newsId], 201);
    } catch (Throwable $e) {
        json_error(500, 'Datenbankfehler: ' . $e->getMessage());
    }
}

json_error(405, 'Methode nicht erlaubt');
