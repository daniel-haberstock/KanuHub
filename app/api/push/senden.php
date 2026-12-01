<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';

session_init();
require_vorstand();
csrf_check();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Method not allowed');

$autoload = __DIR__ . '/../../lib/vendor/autoload.php';
if (!file_exists($autoload)) {
    json_error(500, 'Push-Bibliothek nicht installiert (composer require minishlink/web-push)');
}
require_once $autoload;

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

if (!VAPID_PUBLIC_KEY || !VAPID_PRIVATE_KEY) {
    json_error(500, 'VAPID-Keys nicht konfiguriert');
}

$body  = json_decode(file_get_contents('php://input'), true);
$titel = trim($body['titel'] ?? '');
$text  = trim($body['body']  ?? '');
$url   = trim($body['url']   ?? '/');
$scope = $body['scope'] ?? null;       // 'chat' | 'brett' | null = an alle
$refId = isset($body['ref_id']) ? (int)$body['ref_id'] : null;

if (!$titel) json_error(400, 'Titel fehlt');

$pdo = db();

// Empfaenger-Liste je nach Scope
if ($scope === 'chat' && $refId) {
    // Nur User, die den Kanal nicht stummgeschaltet haben (default: an)
    $stmt = $pdo->prepare("
        SELECT ps.* FROM push_subscriptions ps
        LEFT JOIN chat_benachrichtigungen b ON b.user_id = ps.user_id AND b.kanal_id = ?
        WHERE COALESCE(b.notify, 1) = 1
    ");
    $stmt->execute([$refId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} elseif ($scope === 'brett' && $refId) {
    // Pro Kategorie: explizite Praeferenz, sonst Allgemein-Praeferenz, sonst Default 1
    $stmt = $pdo->prepare("
        SELECT ps.* FROM push_subscriptions ps
        LEFT JOIN brett_benachrichtigungen bk ON bk.user_id = ps.user_id AND bk.kategorie_id = ?
        LEFT JOIN brett_benachrichtigungen ba ON ba.user_id = ps.user_id AND ba.kategorie_id = 0
        WHERE COALESCE(bk.notify, ba.notify, 1) = 1
    ");
    $stmt->execute([$refId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    $rows = $pdo->query("SELECT * FROM push_subscriptions")->fetchAll(PDO::FETCH_ASSOC);
}

if (!$rows) json_ok(['gesendet' => 0, 'fehlgeschlagen' => 0]);

$webPush = new WebPush([
    'VAPID' => [
        'subject'    => VAPID_SUBJECT,
        'publicKey'  => VAPID_PUBLIC_KEY,
        'privateKey' => VAPID_PRIVATE_KEY,
    ],
]);

$payload = json_encode(['title' => $titel, 'body' => $text, 'url' => $url]);

foreach ($rows as $row) {
    $sub = Subscription::create([
        'endpoint'        => $row['endpoint'],
        'contentEncoding' => 'aesgcm',
        'keys'            => ['p256dh' => $row['p256dh'], 'auth' => $row['auth_key']],
    ]);
    $webPush->queueNotification($sub, $payload);
}

$gesendet    = 0;
$fehlgeschlagen = 0;
$abgelaufen  = [];

foreach ($webPush->flush() as $report) {
    if ($report->isSuccess()) {
        $gesendet++;
    } else {
        $fehlgeschlagen++;
        if ($report->isSubscriptionExpired()) {
            $abgelaufen[] = $report->getEndpoint();
        }
    }
}

if ($abgelaufen) {
    $placeholders = implode(',', array_fill(0, count($abgelaufen), '?'));
    $pdo->prepare("DELETE FROM push_subscriptions WHERE endpoint IN ($placeholders)")
        ->execute($abgelaufen);
}

json_ok(['gesendet' => $gesendet, 'fehlgeschlagen' => $fehlgeschlagen]);
