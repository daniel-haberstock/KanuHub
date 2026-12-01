<?php
/**
 * API: Wanderfahrt / Regatta / Trainingslager starten
 * (legt session_group + ersten offenen Trip + Crew an)
 *
 * Erwartet POST:
 *   name (Pflicht)
 *   event_type ∈ Wanderfahrt|Regatta|Trainingslager|Anderes
 *   start_date, start_time
 *   boat_id, boat_name
 *   crew_1..crew_10 + crew_N_id (wie bei trips/create.php)
 *   optional: end_date, location, organizer, planned_distance, description, website_url, route_id, route_custom, vereinsboot_acknowledged
 *
 * Response: { success, session_group_id, trip_id, message }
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
    $result = SessionGroupManager::startTour($_POST, $db);
    $completed = !empty($result['completed']);
    jsonResponse([
        'success'          => true,
        'session_group_id' => $result['session_group_id'],
        'trip_id'          => $result['trip_id'],
        'completed'        => $completed,
        'event_type'       => $result['event_type'] ?? null,
        'message'          => $completed ? 'Rennveranstaltung angelegt.' : 'Tour gestartet.',
    ]);
} catch (InvalidArgumentException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/create.php] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
