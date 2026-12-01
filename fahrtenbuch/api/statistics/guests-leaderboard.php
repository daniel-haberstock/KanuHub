<?php
/**
 * API: Top-Externe nach gefahrenen Kilometern.
 *
 * GET-Parameter:
 *   season — Saison als "YYYY-YYYY", default = aktuelle Saison
 *   limit  — Anzahl Eintraege (default 10, max 50)
 *
 * Response: { success, guests: [ { guest_id, display_name, trips, km } ] }
 *
 * Hinweis: Im Gegensatz zur Mitglieder-Rangliste wird hier nicht aus der
 * aggregierten `guests.total_km` gelesen (das ist lifetime), sondern direkt
 * aus den Trip-Daten gerechnet, damit der Saison-Filter funktioniert.
 */
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

$season = $_GET['season'] ?? getCurrentSeason();
$limit  = min(50, max(1, (int)($_GET['limit'] ?? 10)));

[$yearFrom, $yearTo] = array_pad(explode('-', $season, 2), 2, null);
$seasonStart = $yearFrom ? ($yearFrom . '-10-01') : getCurrentSeasonStartDate();
$seasonEnd   = $yearTo   ? ($yearTo   . '-09-30') : getCurrentSeasonEndDate();

try {
    $db = Database::getInstance()->getConnection();

    $stmt = $db->prepare("
        SELECT
            g.id            AS guest_id,
            g.display_name,
            COUNT(DISTINCT t.id)         AS trips,
            COALESCE(SUM(t.distance), 0) AS km
        FROM guests g
        JOIN trip_crew tc ON tc.guest_id = g.id
        JOIN trips t      ON t.id        = tc.trip_id
        WHERE t.is_completed = 1
          AND t.start_date >= :s AND t.start_date <= :e
        GROUP BY g.id
        ORDER BY km DESC
        LIMIT :lim
    ");
    $stmt->bindValue(':s',   $seasonStart);
    $stmt->bindValue(':e',   $seasonEnd);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['km']    = round((float)$r['km'], 2);
        $r['trips'] = (int)$r['trips'];
    }
    unset($r);

    echo json_encode(['success' => true, 'season' => $season, 'guests' => $rows]);
} catch (\Throwable $e) {
    error_log('[Kanuhub guests-leaderboard.php] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen']);
}
