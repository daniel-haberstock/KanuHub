<?php
/**
 * API: Tour endgueltig abschliessen — letzte offene Etappe wird beendet,
 * session_group bekommt is_completed=1.
 *
 * POST:
 *   session_group_id (Pflicht)
 *   distance (Pflicht — Strecke der letzten Etappe)
 *   end_date, end_time (optional)
 *   route_id|route_custom (optional)
 *
 * Response: { success, message, new_badges_count, new_badges_html, total_km, leg_count }
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/SessionGroupManager.php';
require_once __DIR__ . '/../_auth_write.php';
requireWriteAuth();

// Badge-System optional laden (graceful fallback)
$badgesAvailable = false;
try {
    require_once __DIR__ . '/../../includes/BadgeChecker.php';
    require_once __DIR__ . '/../../includes/BadgeRenderer.php';
    $badgesAvailable = true;
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/finish.php] Badge-System nicht verfuegbar: ' . $e->getMessage());
}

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

    SessionGroupManager::finishTour($groupId, $endData, $db);

    // Badge-Check: ueber alle Crew-Mitglieder dieser Tour iterieren und nach
    // Wanderfahrt-spezifischen Badges suchen (longtrip_first, longtrip_century).
    $badgeKeys = [];
    $badgesHtml = '';
    if ($badgesAvailable) {
        try {
            $tour = SessionGroupManager::getTour($groupId, $db);
            $memberIds = [];
            foreach ($tour['legs'] ?? [] as $leg) {
                foreach ($leg['crew'] ?? [] as $c) {
                    if (!empty($c['member_id'])) $memberIds[] = (int)$c['member_id'];
                }
            }
            $memberIds = array_values(array_unique($memberIds));
            foreach ($memberIds as $mid) {
                if (method_exists('BadgeChecker', 'checkAfterTour')) {
                    $newKeys = BadgeChecker::checkAfterTour($mid, $groupId, $db);
                    foreach ((array)$newKeys as $k) {
                        if (!in_array($k, $badgeKeys, true)) $badgeKeys[] = $k;
                    }
                }
            }
            if (!empty($badgeKeys) && method_exists('BadgeRenderer', 'renderBadgeList')) {
                $badgesHtml = BadgeRenderer::renderBadgeList($badgeKeys);
            }
        } catch (\Throwable $e) {
            error_log('[Kanuhub api/session-groups/finish.php] Badge-Check Fehler: ' . $e->getMessage());
        }
    }

    $tour = SessionGroupManager::getTour($groupId, $db);

    jsonResponse([
        'success'          => true,
        'message'          => 'Tour abgeschlossen.',
        'session_group_id' => $groupId,
        'total_km'         => $tour['total_km'] ?? 0,
        'leg_count'        => $tour['leg_count'] ?? 0,
        'new_badges_count' => count($badgeKeys),
        'new_badges_html'  => $badgesHtml,
        'new_badges_keys'  => $badgeKeys,
    ]);
} catch (InvalidArgumentException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/finish.php] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
