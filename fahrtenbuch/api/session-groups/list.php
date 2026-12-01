<?php
/**
 * API: Touren-Liste (Wanderfahrten + Regatten + Trainingslager)
 *
 * GET-Parameter (alle optional):
 *   event_type     — Wanderfahrt|Regatta|Trainingslager|Anderes
 *   is_completed   — 0 oder 1
 *   season         — Jahres-Start (z.B. 2026) → start_date in Saison
 *   member_id      — nur Touren an denen Mitglied teilnahm
 *
 * Response: { success, tours: [ { id, name, event_type, start_date, end_date, is_completed, leg_count, total_km, participants_count } ] }
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/SessionGroupManager.php';

try {
    $db = Database::getInstance()->getConnection();

    $eventType   = $_GET['event_type']   ?? null;
    $isCompleted = isset($_GET['is_completed']) ? (int)$_GET['is_completed'] : null;
    $memberId    = !empty($_GET['member_id']) ? (int)$_GET['member_id'] : null;
    $season      = !empty($_GET['season']) ? (int)$_GET['season'] : null;

    $where = [];
    $params = [];
    if ($eventType && in_array($eventType, SessionGroupManager::EVENT_TYPES, true)) {
        $where[] = 'sg.event_type = :etype';
        $params['etype'] = $eventType;
    }
    if ($isCompleted !== null) {
        $where[] = 'sg.is_completed = :comp';
        $params['comp'] = $isCompleted;
    }
    if ($season) {
        $where[] = 'sg.start_date BETWEEN :sStart AND :sEnd';
        $params['sStart'] = $season . '-01-01';
        $params['sEnd']   = $season . '-12-31';
    }

    $sql = "SELECT sg.id, sg.name, sg.event_type, sg.organizer, sg.location,
                   sg.start_date, sg.end_date, sg.is_completed, sg.completed_at,
                   sg.planned_distance,
                   (SELECT COUNT(*) FROM trips WHERE session_group_id = sg.id) AS leg_count,
                   (SELECT COALESCE(SUM(distance),0) FROM trips WHERE session_group_id = sg.id AND is_completed = 1) AS total_km,
                   (SELECT COUNT(DISTINCT COALESCE(tc.member_id, tc.guest_id))
                      FROM trip_crew tc
                      JOIN trips t ON t.id = tc.trip_id
                      WHERE t.session_group_id = sg.id) AS participants_count
            FROM session_groups sg";

    if ($memberId) {
        $sql .= " WHERE EXISTS (
                    SELECT 1 FROM trips t
                    JOIN trip_crew tc ON tc.trip_id = t.id
                    WHERE t.session_group_id = sg.id AND tc.member_id = :mid
                  )";
        $params['mid'] = $memberId;
        if (!empty($where)) {
            $sql .= ' AND ' . implode(' AND ', $where);
        }
    } elseif (!empty($where)) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }

    $sql .= ' ORDER BY sg.is_completed ASC, sg.start_date DESC, sg.id DESC';

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $tours = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($tours as &$t) {
        $t['total_km'] = round((float)$t['total_km'], 2);
        $t['leg_count'] = (int)$t['leg_count'];
        $t['participants_count'] = (int)$t['participants_count'];
        $t['is_completed'] = (int)$t['is_completed'];
    }
    unset($t);

    jsonResponse(['success' => true, 'tours' => $tours]);
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/list.php] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
