<?php
/**
 * API: Wettkampf-Ergebnis zu einem Trip eintragen (oder aktualisieren).
 *
 * POST:
 *   trip_id (Pflicht)
 *   discipline (Pflicht — Freitext, z.B. "Marathon")
 *   optional: boat_class, age_class, placement, participants_total,
 *             race_time_seconds  (oder race_time als "HH:MM:SS"),
 *             notes, session_group_id
 *
 * Response: { success, competition_result_id, new_badges_count, new_badges_html }
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/CompetitionTracker.php';
require_once __DIR__ . '/../../includes/SessionGroupManager.php';
require_once __DIR__ . '/../_auth_write.php';
requireWriteAuth();

$badgesAvailable = false;
try {
    require_once __DIR__ . '/../../includes/BadgeChecker.php';
    require_once __DIR__ . '/../../includes/BadgeRenderer.php';
    $badgesAvailable = true;
} catch (\Throwable $e) {
    error_log('[Kanuhub competition-result.php] Badge-System nicht verfuegbar: ' . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Nur POST erlaubt'], 405);
}

try {
    $db = Database::getInstance()->getConnection();

    $tripId = !empty($_POST['trip_id']) ? (int)$_POST['trip_id'] : 0;
    if ($tripId <= 0) {
        jsonResponse(['success' => false, 'message' => 'trip_id Pflicht'], 400);
    }

    // race_time akzeptiert HH:MM:SS oder direkt Sekunden
    $raceTimeSec = null;
    if (!empty($_POST['race_time_seconds'])) {
        $raceTimeSec = (int)$_POST['race_time_seconds'];
    } elseif (!empty($_POST['race_time'])) {
        $raceTimeSec = CompetitionTracker::hmsToSeconds((string)$_POST['race_time']);
        if ($raceTimeSec === null) {
            jsonResponse(['success' => false, 'message' => 'race_time muss Format HH:MM:SS haben'], 400);
        }
    }

    $data = [
        'discipline'         => $_POST['discipline']         ?? '',
        'boat_class'         => $_POST['boat_class']         ?? null,
        'age_class'          => $_POST['age_class']          ?? null,
        'placement'          => $_POST['placement']          ?? null,
        'participants_total' => $_POST['participants_total'] ?? null,
        'race_time_seconds'  => $raceTimeSec,
        'notes'              => $_POST['notes']              ?? null,
        'session_group_id'   => $_POST['session_group_id']   ?? null,
    ];

    $resultId = CompetitionTracker::recordResult($tripId, $data, $db);

    // Das Ergebnis-Modal ist bei Rennen zugleich das "Fahrt beenden"-Modal:
    // ist der Trip noch offen, wird er hier abgeschlossen (Ende = jetzt) und die
    // gefahrenen km werden gesetzt. Ist er bereits abgeschlossen (Nachtrag oder
    // spaetere Ergebnis-Korrektur), bleibt der Abschluss unveraendert; nur die km
    // werden ggf. aktualisiert.
    $km = (isset($_POST['distance']) && $_POST['distance'] !== '')
        ? (float)str_replace(',', '.', (string)$_POST['distance'])
        : null;

    $tripInfoStmt = $db->prepare("SELECT is_completed, session_group_id FROM trips WHERE id = :id");
    $tripInfoStmt->execute(['id' => $tripId]);
    $tripInfo    = $tripInfoStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $isCompleted = (int)($tripInfo['is_completed'] ?? 1);
    $sessionGroupId = !empty($tripInfo['session_group_id']) ? (int)$tripInfo['session_group_id'] : null;

    if ($isCompleted === 0) {
        // Offener Renn-Trip → jetzt abschliessen (Ende = aktueller Zeitpunkt).
        $db->prepare(
            "UPDATE trips
             SET is_completed = 1,
                 end_date = COALESCE(end_date, CURDATE()),
                 end_time = COALESCE(end_time, CURTIME()),
                 distance = COALESCE(:d, distance)
             WHERE id = :id"
        )->execute(['d' => $km, 'id' => $tripId]);
    } elseif ($km !== null && $km >= 0) {
        $db->prepare("UPDATE trips SET distance = :d WHERE id = :id")
           ->execute(['d' => $km, 'id' => $tripId]);
    }

    // Wenn dies der LETZTE offene Trip einer (offenen) Rennveranstaltung war,
    // wird die Veranstaltung geschlossen — bei Rennen gibt es kein separates
    // "Tour beenden". (Nur fuer Regatta; Wanderfahrten schliesst der Nutzer
    // bewusst ueber "Tour beenden".)
    if ($sessionGroupId) {
        $sgStmt = $db->prepare("SELECT event_type FROM session_groups WHERE id = :id");
        $sgStmt->execute(['id' => $sessionGroupId]);
        if ($sgStmt->fetchColumn() === 'Regatta') {
            // ignoreEndDate=true: ein Rennen kennt keine Folge-Etappen, es endet
            // mit dem letzten Starter — unabhaengig vom hinterlegten Enddatum.
            SessionGroupManager::autoCompleteIfFinished($sessionGroupId, $db, true);
        }
    }

    // Badge-Check fuer Crew-Mitglieder dieses Trips
    $badgeKeys = [];
    $badgesHtml = '';
    if ($badgesAvailable) {
        try {
            $crewStmt = $db->prepare(
                "SELECT DISTINCT member_id FROM trip_crew
                 WHERE trip_id = :tid AND member_id IS NOT NULL"
            );
            $crewStmt->execute(['tid' => $tripId]);
            foreach ($crewStmt->fetchAll(PDO::FETCH_COLUMN) as $mid) {
                if (method_exists('BadgeChecker', 'checkAfterCompetition')) {
                    $newKeys = BadgeChecker::checkAfterCompetition((int)$mid, $tripId, $db);
                    foreach ((array)$newKeys as $k) {
                        if (!in_array($k, $badgeKeys, true)) $badgeKeys[] = $k;
                    }
                }
            }
            if (!empty($badgeKeys) && method_exists('BadgeRenderer', 'renderBadgeList')) {
                $badgesHtml = BadgeRenderer::renderBadgeList($badgeKeys);
            }
        } catch (\Throwable $e) {
            error_log('[Kanuhub competition-result.php] Badge-Check Fehler: ' . $e->getMessage());
        }
    }

    jsonResponse([
        'success'               => true,
        'competition_result_id' => $resultId,
        'message'               => 'Ergebnis gespeichert.',
        'new_badges_count'      => count($badgeKeys),
        'new_badges_html'       => $badgesHtml,
        'new_badges_keys'       => $badgeKeys,
    ]);
} catch (InvalidArgumentException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
} catch (\Throwable $e) {
    error_log('[Kanuhub competition-result.php] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
