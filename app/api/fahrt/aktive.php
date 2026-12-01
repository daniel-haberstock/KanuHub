<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$mn = $user['membership_no'] ?? null;
// Ohne Mitgliedsnummer kann es keine FB-Zuordnung und damit keine aktive Fahrt geben.
// Sauber leer zurückgeben statt Fehler — das Frontend zeigt dann „keine aktive Fahrt".
if (!$mn) json_ok([]);

try {
    $fb = fb_db();
    $st = $fb->prepare("SELECT id FROM members WHERE membership_no = ? LIMIT 1");
    $st->execute([$mn]);
    $memberId = (int)$st->fetchColumn();
    if (!$memberId) json_ok([]);

    // Aktive Fahrten wo User in Crew
    $st = $fb->prepare("
        SELECT t.id, t.start_date, t.start_time, t.distance, t.route_id, t.route_custom,
               COALESCE(b.boat_name, t.boat_name) AS boat,
               t.session_type, t.boat_id,
               t.session_group_id,
               sg.name        AS session_group_name,
               sg.event_type  AS session_event_type,
               sg.is_completed AS session_group_completed,
               sg.start_date  AS tour_start,
               sg.end_date    AS tour_end,
               (SELECT GROUP_CONCAT(CONCAT(m.first_name,' ',m.last_name) SEPARATOR ', ')
                FROM trip_crew tc2 JOIN members m ON m.id = tc2.member_id
                WHERE tc2.trip_id = t.id) AS crew_namen,
               (SELECT COUNT(*) FROM trip_crew WHERE trip_id = t.id) AS crew_count,
               r.distance AS route_distance,
               CONCAT(r.start_point,' → ',r.end_point) AS route_label
        FROM trips t
        LEFT JOIN boats b ON b.id = t.boat_id
        LEFT JOIN routes r ON r.id = t.route_id
        LEFT JOIN session_groups sg ON sg.id = t.session_group_id
        JOIN trip_crew tc ON tc.trip_id = t.id
        WHERE tc.member_id = ? AND t.is_completed = 0
        ORDER BY t.start_date DESC, t.start_time DESC
    ");
    $st->execute([$memberId]);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $r['is_solo']   = (int)$r['crew_count'] === 1;
        $r['startTs']   = strtotime($r['start_date'] . ' ' . $r['start_time']);
        // is_tour nur fuer echte Mehrtagestouren (Wanderfahrt/Trainingslager) mit
        // Etappen-Logik. Rennveranstaltungen (Regatta) sind KEINE Tour — jeder
        // beendet seine Fahrt einzeln wie eine normale Fahrt (Ergebnis traegt er
        // anschliessend auf der Website ein).
        $r['is_tour']   = !empty($r['session_group_id']) && ($r['session_event_type'] ?? '') !== 'Regatta';
        $r['tour_type'] = $r['session_event_type'] ?? null; // Wanderfahrt|Regatta|Trainingslager|Anderes
        $r['is_race']   = ($r['session_event_type'] ?? '') === 'Regatta';
    }
    unset($r);

    json_ok($rows);
} catch (Throwable $e) {
    error_log("[" . basename(__FILE__) . "] " . $e->getMessage());
    json_error(500, "Fahrtenbuch momentan nicht erreichbar");
}

