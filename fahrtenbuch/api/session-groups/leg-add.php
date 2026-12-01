<?php
/**
 * API: Etappe einer laufenden Tour abschliessen + neue Etappe oeffnen.
 *
 * POST:
 *   session_group_id (Pflicht)
 *   distance (Pflicht — Strecke der abzuschliessenden Etappe in km)
 *   end_date, end_time (optional, default heute / jetzt)
 *   route_id|route_custom (optional)
 *   start_date, start_time (optional — neue Etappe; default morgen)
 *   boat_id|boat_name (optional — falls Bootswechsel)
 *
 * Response: { success, new_trip_id, message }
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/SessionGroupManager.php';
require_once __DIR__ . '/../_auth_write.php';
requireWriteAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Nur POST erlaubt'], 405);
}

try {
    $db = Database::getInstance()->getConnection();
    $groupId = !empty($_POST['session_group_id']) ? (int)$_POST['session_group_id'] : 0;
    if ($groupId <= 0) {
        jsonResponse(['success' => false, 'message' => 'session_group_id Pflicht'], 400);
    }

    $endData = [
        'end_date'     => $_POST['end_date']     ?? null,
        'end_time'     => $_POST['end_time']     ?? null,
        'distance'     => $_POST['distance']     ?? null,
        'route_id'     => $_POST['route_id']     ?? null,
        'route_custom' => $_POST['route_custom'] ?? null,
    ];
    $newStart = [
        'start_date' => $_POST['start_date'] ?? null,
        'start_time' => $_POST['start_time'] ?? null,
        'boat_id'    => $_POST['boat_id']    ?? null,
        'boat_name'  => $_POST['boat_name']  ?? null,
    ];

    $newTripId = SessionGroupManager::addLeg($groupId, $endData, $newStart, $db);

    jsonResponse([
        'success'     => true,
        'new_trip_id' => $newTripId,
        'message'     => 'Etappe abgeschlossen, neue Etappe geoeffnet.',
    ]);
} catch (InvalidArgumentException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/leg-add.php] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
