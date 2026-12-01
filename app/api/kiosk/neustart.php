<?php
/**
 * Neustart-Anforderung durch Vorstand.
 * Setzt das Flag in kiosk_state — wird beim nächsten Heartbeat ausgeliefert.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';

require_vorstand();
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();

$body  = json_decode(file_get_contents('php://input'), true) ?? [];
$grund = trim((string)($body['grund'] ?? '')) ?: null;

$pdo = db();
$pdo->prepare("UPDATE kiosk_state
               SET neustart_pending = 1,
                   neustart_angefordert_am = NOW(),
                   neustart_angefordert_von = ?,
                   neustart_bestaetigt_am = NULL
               WHERE id = 1")->execute([$user['user_id']]);

$pdo->prepare("INSERT INTO kiosk_reboot_log (angefordert_von, grund) VALUES (?, ?)")
    ->execute([$user['user_id'], $grund]);

audit_log('kiosk_neustart', 'kiosk_state', 1, ['grund' => $grund]);

json_ok([
    'ok' => true,
    'hinweis' => 'Neustart wird beim nächsten Heartbeat (max. 5 Min) ausgeführt.',
]);
