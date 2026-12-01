<?php
/**
 * Kiosk-Status für die Admin-Page.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_vorstand();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$pdo = db();
$state = $pdo->query("SELECT * FROM kiosk_state WHERE id = 1")->fetch(PDO::FETCH_ASSOC);

$letzteHistorie = $pdo->query("
    SELECT rl.*, bn.name AS angefordert_von_name
    FROM kiosk_reboot_log rl
    LEFT JOIN bekannte_nutzer bn ON bn.user_id = rl.angefordert_von
    ORDER BY rl.id DESC
    LIMIT 10
")->fetchAll(PDO::FETCH_ASSOC);

// Online-Heuristik: 10 Min Tolleranz (5 Min Heartbeat + 5 Min Puffer)
$online = false;
$sekunden_seit_heartbeat = null;
if ($state && $state['letzter_heartbeat']) {
    $sekunden_seit_heartbeat = time() - strtotime($state['letzter_heartbeat']);
    $online = $sekunden_seit_heartbeat < 600;
}

json_ok([
    'state'                      => $state,
    'online'                     => $online,
    'sekunden_seit_heartbeat'    => $sekunden_seit_heartbeat,
    'historie'                   => $letzteHistorie,
]);
