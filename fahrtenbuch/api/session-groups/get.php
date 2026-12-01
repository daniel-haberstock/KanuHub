<?php
/**
 * API: Tour-Detail mit allen Etappen + Crew + Gesamt-km
 *
 * GET ?id=<session_group_id>
 *
 * Response: { success, tour: { ..., legs: [ {..., crew: [...]} ], total_km, leg_count } }
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/SessionGroupManager.php';

try {
    $db = Database::getInstance()->getConnection();
    $id = !empty($_GET['id']) ? (int)$_GET['id'] : 0;
    if ($id <= 0) {
        jsonResponse(['success' => false, 'message' => 'id Pflicht'], 400);
    }

    $tour = SessionGroupManager::getTour($id, $db);
    if (!$tour) {
        jsonResponse(['success' => false, 'message' => 'Tour nicht gefunden'], 404);
    }

    // Restzeit / Restkilometer berechnen (fuer App-Indikatoren)
    if (!empty($tour['end_date'])) {
        $today = new DateTime('today');
        $end   = new DateTime($tour['end_date']);
        $diff  = (int)$today->diff($end)->format('%r%a');  // negativ wenn schon vorbei
        $tour['remaining_days'] = $diff;
    } else {
        $tour['remaining_days'] = null;
    }
    if (isset($tour['planned_distance']) && $tour['planned_distance'] !== null) {
        $tour['remaining_km'] = max(0, (float)$tour['planned_distance'] - (float)$tour['total_km']);
        $tour['over_planned_km'] = max(0, (float)$tour['total_km'] - (float)$tour['planned_distance']);
    } else {
        $tour['remaining_km']    = null;
        $tour['over_planned_km'] = null;
    }

    // is_crew_of_tour: hat der ?member_id User Crew-Status in dieser Tour?
    if (!empty($_GET['member_id'])) {
        $mid = (int)$_GET['member_id'];
        $tour['is_crew_of_tour'] = SessionGroupManager::isCrewOfTour($mid, $id, $db);
    } else {
        $tour['is_crew_of_tour'] = null;
    }

    jsonResponse(['success' => true, 'tour' => $tour]);
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/get.php] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
