<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';

require_vorstand();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();
$user = current_user();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$id   = (int)($body['id'] ?? 0);
$grund = trim((string)($body['grund'] ?? '')) ?: null;
if (!$id) json_error(400, 'id erforderlich');

$pdo = db();
$st = $pdo->prepare("SELECT geloest_am FROM sos_events WHERE id = ?");
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) json_error(404, 'Nicht gefunden');
if ($row['geloest_am']) json_error(409, 'Bereits gelöst');

$pdo->prepare("UPDATE sos_events SET geloest_am = NOW(), geloest_von = ?, geloest_grund = ? WHERE id = ?")
    ->execute([$user['user_id'], $grund ? mb_substr($grund, 0, 255) : null, $id]);

audit_log('sos_loesen', 'sos_events', $id, ['grund' => $grund]);
json_ok(['ok' => true]);
