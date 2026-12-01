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
$nachrichtId = (int)($body['nachricht_id'] ?? 0);
$emoji       = mb_substr(trim($body['emoji'] ?? ''), 0, 10);

if (!$nachrichtId || !$emoji) json_error(400, 'Fehlende Parameter');

$pdo = db();

// Verify message exists and user has channel access
$stmt = $pdo->prepare("SELECT kanal_id FROM chat_nachrichten WHERE id=? AND geloescht=0");
$stmt->execute([$nachrichtId]);
$msg = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$msg) json_error(404, 'Nachricht nicht gefunden');

require_once __DIR__ . '/../lib/chat_zugang.php';
$kst = $pdo->prepare("SELECT id, typ, zugang, trainingsgruppe_id FROM chat_kanaele WHERE id = ?");
$kst->execute([(int)$msg['kanal_id']]);
$kanal = $kst->fetch(PDO::FETCH_ASSOC);
if (!$kanal || !chat_darf_kanal_sehen($pdo, $kanal, $userId, is_vorstand())) json_error(403, 'Kein Zugang');

// Toggle: add or remove
$exists = $pdo->prepare("SELECT id FROM chat_reaktionen WHERE nachricht_id=? AND user_id=? AND emoji=?");
$exists->execute([$nachrichtId, $userId, $emoji]);

if ($exists->fetch()) {
    $pdo->prepare("DELETE FROM chat_reaktionen WHERE nachricht_id=? AND user_id=? AND emoji=?")
        ->execute([$nachrichtId, $userId, $emoji]);
    json_ok(['action' => 'removed']);
} else {
    $pdo->prepare("INSERT INTO chat_reaktionen (nachricht_id, user_id, emoji) VALUES (?,?,?)")
        ->execute([$nachrichtId, $userId, $emoji]);
    json_ok(['action' => 'added']);
}
