<?php
/**
 * GET: Strecken für das "Fahrt beenden"-Sheet.
 * ?trip_id= optional → "zuletzt gefahren" der Person auf Platz 1 dieser Fahrt,
 * sonst des angemeldeten Mitglieds.
 * Antwort: { routes:[{id,label,km}], recent:[{route_id,label,km}] }
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';
require_once __DIR__ . '/../../api/lib/fahrt_helpers.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

try {
    $fb  = fb_db();
    $who = fb_member_id();
    $tid = (int)($_GET['trip_id'] ?? 0);
    if ($tid) {
        $st = $fb->prepare("SELECT member_id FROM trip_crew WHERE trip_id = ? AND member_id IS NOT NULL ORDER BY seat_position LIMIT 1");
        $st->execute([$tid]);
        $who = (int)$st->fetchColumn() ?: $who;
    }
    json_ok([
        'routes' => fb_strecken($fb),
        'recent' => $who ? fb_zuletzt_gefahren($fb, $who) : [],
    ]);
} catch (Throwable $e) {
    error_log('[api/fahrt/strecken] ' . $e->getMessage());
    json_error(503, 'Fahrtenbuch momentan nicht erreichbar');
}

