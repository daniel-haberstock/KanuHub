<?php
/**
 * API: Einer existierenden Wanderfahrt / Regatta / Trainingslager beitreten.
 * Legt einen neuen Trip in der bestehenden session_group an — Event-Daten
 * werden von der Tour vererbt.
 *
 * POST:
 *   session_group_id (Pflicht)
 *   boat_id|boat_name (Pflicht)
 *   start_date, start_time (Pflicht)
 *   crew_1..crew_10 (mind. 1)
 *   optional: vereinsboot_acknowledged (Pflicht falls Vereinsboot)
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
    $groupId = !empty($_POST['session_group_id']) ? (int)$_POST['session_group_id'] : 0;
    if ($groupId <= 0) {
        jsonResponse(['success' => false, 'message' => 'session_group_id Pflicht'], 400);
    }

    $result = SessionGroupManager::joinTour($groupId, $_POST, $db);
    $completed = !empty($result['completed']);
    jsonResponse([
        'success'          => true,
        'session_group_id' => $result['session_group_id'],
        'trip_id'          => $result['trip_id'],
        'completed'        => $completed,
        'event_type'       => $result['event_type'] ?? null,
        'message'          => $completed ? 'Rennen erfasst – jetzt Ergebnis eintragen.' : 'Anschluss an Tour erfolgreich.',
    ]);
} catch (InvalidArgumentException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/join.php] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
