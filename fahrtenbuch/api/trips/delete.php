<?php
/**
 * API: Fahrt löschen
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../_auth_write.php';
requireWriteAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Nur POST erlaubt'], 405);
}

try {
    $db = Database::getInstance()->getConnection();

    $tripId = $_POST['trip_id'] ?? null;
    $isTrailer = isset($_POST['is_trailer']) && $_POST['is_trailer'] == '1';

    if (!$tripId) {
        jsonResponse(['success' => false, 'message' => 'Fahrt-ID erforderlich'], 400);
    }

    $db->beginTransaction();

    // Unterschiedliche Tabellen für Anhänger und normale Boote
    $tripTable = $isTrailer ? 'trailer_trips' : 'trips';
    $crewTable = $isTrailer ? 'trailer_trip_crew' : 'trip_crew';

    // Crew löschen
    $deleteCrewQuery = "DELETE FROM $crewTable WHERE trip_id = :trip_id";
    $deleteCrewStmt = $db->prepare($deleteCrewQuery);
    $deleteCrewStmt->execute(['trip_id' => $tripId]);

    // Fahrt löschen
    $deleteTripQuery = "DELETE FROM $tripTable WHERE id = :trip_id";
    $deleteTripStmt = $db->prepare($deleteTripQuery);
    $deleteTripStmt->execute(['trip_id' => $tripId]);

    // Zugeordnete GPS-Tracker-Session abbrechen und Tracker wieder freigeben
    if (!$isTrailer) {
        try {
            $ts = $db->prepare("SELECT id, tracker_id FROM tracker_sessions
                                WHERE trip_id = :tid AND status IN ('assigned','active')");
            $ts->execute(['tid' => $tripId]);
            foreach ($ts->fetchAll() as $sess) {
                $db->prepare("UPDATE tracker_sessions SET status = 'aborted', ended_at = NOW() WHERE id = :id")
                   ->execute(['id' => $sess['id']]);
                $db->prepare("UPDATE tracker SET status = 'idle' WHERE id = :id")
                   ->execute(['id' => $sess['tracker_id']]);
            }
        } catch (\Throwable $e) {
            error_log('[Kanuhub api/trips/delete.php] Tracker-Freigabe Fehler: ' . $e->getMessage());
        }
    }

    $db->commit();

    jsonResponse(['success' => true, 'message' => 'Fahrt erfolgreich gelöscht']);

} catch (\Throwable $e) {
    error_log('[Kanuhub api/trips/delete.php] Fehler: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
