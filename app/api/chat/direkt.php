<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';

session_init();
require_auth();
csrf_check();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST erlaubt');

$me   = (int)$_SESSION['user_id'];
$body = json_decode(file_get_contents('php://input'), true) ?? [];
$peer = (int)($body['user_id'] ?? 0);

if ($peer <= 0 || $peer === $me) json_error(400, 'Ungültige user_id');

$pdo = db();

// Pruefen ob Peer existiert + sichtbar (nur sichtbare Mitglieder erlauben DM)
$stmt = $pdo->prepare("SELECT name, COALESCE(sichtbar,0) AS sichtbar, COALESCE(aktiv,1) AS aktiv
                       FROM bekannte_nutzer WHERE user_id = ?");
$stmt->execute([$peer]);
$peerRow = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$peerRow || !$peerRow['aktiv']) json_error(404, 'Mitglied nicht gefunden');
if (!$peerRow['sichtbar']) json_error(403, 'Mitglied ist nicht sichtbar');

// Selbst sichtbar-Check
$stmt = $pdo->prepare("SELECT name, COALESCE(sichtbar,0) AS sichtbar FROM bekannte_nutzer WHERE user_id = ?");
$stmt->execute([$me]);
$myRow = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$myRow || !$myRow['sichtbar']) json_error(403, 'Du musst selbst sichtbar sein, um Direktnachrichten zu senden');

// Vorhandenen Direkt-Kanal mit genau diesen 2 Usern suchen
$stmt = $pdo->prepare("
    SELECT k.id FROM chat_kanaele k
    JOIN chat_direkt_mitglieder a ON a.kanal_id = k.id AND a.user_id = ?
    JOIN chat_direkt_mitglieder b ON b.kanal_id = k.id AND b.user_id = ?
    WHERE k.typ = 'direkt' AND COALESCE(k.geloescht,0) = 0
    LIMIT 1
");
$stmt->execute([$me, $peer]);
$existingId = $stmt->fetchColumn();

if ($existingId) {
    json_ok(['kanal_id' => (int)$existingId, 'created' => false]);
}

// Neuen Direkt-Kanal anlegen
$kanalName = 'DM ' . ($myRow['name'] ?? '?') . ' ↔ ' . ($peerRow['name'] ?? '?');
$pdo->prepare("INSERT INTO chat_kanaele (name, erstellt_von, typ, zugang) VALUES (?,?, 'direkt', 'alle')")
    ->execute([$kanalName, $me]);
$kanalId = (int)$pdo->lastInsertId();

$ins = $pdo->prepare("INSERT IGNORE INTO chat_direkt_mitglieder (kanal_id, user_id) VALUES (?, ?)");
$ins->execute([$kanalId, $me]);
$ins->execute([$kanalId, $peer]);

json_ok(['kanal_id' => $kanalId, 'created' => true]);
