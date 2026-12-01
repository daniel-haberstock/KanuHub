<?php
/**
 * API: Reservierung abbrechen (löschen)
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../_auth_write.php';
$auth = requireWriteAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Nur POST erlaubt'], 405);
}

try {
    $db = Database::getInstance()->getConnection();

    $reservationId = $_POST['reservation_id'] ?? null;

    if (!$reservationId) {
        jsonResponse(['success' => false, 'message' => 'Reservierungs-ID ist erforderlich'], 400);
    }

    // Prüfen, ob Reservierung existiert
    $checkQuery = "SELECT id, member_id FROM boat_reservations WHERE id = :reservation_id";
    $checkStmt = $db->prepare($checkQuery);
    $checkStmt->execute(['reservation_id' => $reservationId]);
    $reservation = $checkStmt->fetch();

    if (!$reservation) {
        jsonResponse(['success' => false, 'message' => 'Reservierung nicht gefunden'], 404);
    }

    // Server-zu-Server (App): nur eigene Reservierungen, wenn acting_member_id mitgeschickt wird
    $acting = (int)($_POST['acting_member_id'] ?? 0);
    if (($auth['via'] ?? '') === 'bearer' && $acting && (int)$reservation['member_id'] !== $acting
        && empty($_POST['is_admin'])) {
        jsonResponse(['success' => false, 'message' => 'Nur eigene Reservierungen können storniert werden'], 403);
    }

    // Reservierung löschen
    $deleteQuery = "DELETE FROM boat_reservations WHERE id = :reservation_id";
    $deleteStmt = $db->prepare($deleteQuery);
    $result = $deleteStmt->execute(['reservation_id' => $reservationId]);

    if ($result) {
        jsonResponse(['success' => true, 'message' => 'Reservierung erfolgreich abgebrochen']);
    } else {
        jsonResponse(['success' => false, 'message' => 'Fehler beim Abbrechen der Reservierung'], 500);
    }

} catch (\Throwable $e) {
    error_log('[Kanuhub api/reservations/cancel.php] Fehler: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Stornierung fehlgeschlagen'], 500);
}
