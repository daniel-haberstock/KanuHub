<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/push.php';

require_vorstand();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();
$user = current_user();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$id = (int)($body['id'] ?? 0);
if (!$id) json_error(400, 'id erforderlich');

$pdo = db();
$st = $pdo->prepare("SELECT user_id, bestaetigt_am FROM sos_events WHERE id = ?");
$st->execute([$id]);
$row = $st->fetch(PDO::FETCH_ASSOC);
if (!$row) json_error(404, 'Nicht gefunden');
if ($row['bestaetigt_am']) json_error(409, 'Bereits bestätigt');

$pdo->prepare("UPDATE sos_events SET bestaetigt_am = NOW(), bestaetigt_von = ? WHERE id = ?")
    ->execute([$user['user_id'], $id]);

audit_log('sos_bestaetigen', 'sos_events', $id);

// Push an Auslöser
send_push('✓ Hilfe ist unterwegs',
          ($user['name'] ?? 'Vorstand') . ' hat dein SOS gesehen — Hilfe ist auf dem Weg.',
          '#/sos?id=' . $id, 'sos', $id, [(int)$row['user_id']]);

json_ok(['ok' => true]);
