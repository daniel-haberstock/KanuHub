<?php
/**
 * POST JSON: Laufende Fahrt abbrechen — wird gelöscht und nicht ins
 * Fahrtenbuch übernommen (keine Kilometer). { trip_id }
 * Nur für Fahrten, in deren Crew man selbst sitzt.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$tid  = (int)($body['trip_id'] ?? 0);
if (!$tid) json_error(400, 'trip_id erforderlich');

try {
    // Nur OFFENE Fahrten dürfen aus der App gelöscht werden
    $st = fb_db()->prepare("SELECT is_completed, session_group_id, COALESCE(boat_name, '') AS boat FROM trips WHERE id = ?");
    $st->execute([$tid]);
    $trip = $st->fetch(PDO::FETCH_ASSOC);
    if (!$trip) json_error(404, 'Fahrt nicht gefunden');
    if ((int)$trip['is_completed'] === 1) json_error(409, 'Beendete Fahrten können nicht abgebrochen werden');
    if ($trip['session_group_id']) json_error(409, 'Etappen einer Wanderfahrt bitte über die Wanderfahrt-Seite verwalten');
    $st = fb_db()->prepare("SELECT 1 FROM trip_crew WHERE trip_id = ? AND member_id = ? LIMIT 1");
    $st->execute([$tid, (int)fb_member_id()]);
    if (!$st->fetchColumn()) json_error(403, 'Du kannst nur deine eigene Fahrt abbrechen');

    $result = fb_post('/api/trips/delete.php', ['trip_id' => $tid]);
    [$code, $resp] = $result;
    if ($code !== 200 || empty($resp['success'])) fb_forward($result, 'Fahrt konnte nicht abgebrochen werden');

    audit_log('fahrt_abbrechen_app', 'trips', $tid, ['by' => fb_member_id(), 'boat' => $trip['boat']]);
    fb_invalidate_proxy_cache();
    json_ok(['ok' => true]);
} catch (Throwable $e) {
    error_log('[api/fahrt/abbrechen] ' . $e->getMessage());
    json_error(500, 'Fahrt konnte nicht abgebrochen werden');
}

