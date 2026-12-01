<?php
/**
 * API: Eigene Etappe korrigieren (App-User mit Crew-Berechtigung).
 *
 * Der App-User darf nur Trips aendern, in denen er selbst als Crew steht.
 * Berechtigungs-Check erfolgt in SessionGroupManager::updateLeg().
 *
 * POST:
 *   trip_id (Pflicht)
 *   member_id (Pflicht — die member_id des aufrufenden App-Users)
 *   optional: distance, route_id, route_custom, end_date, end_time, comments
 *
 * Response: { success, message }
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
    $tripId   = !empty($_POST['trip_id'])   ? (int)$_POST['trip_id']   : 0;
    $memberId = !empty($_POST['member_id']) ? (int)$_POST['member_id'] : 0;
    if ($tripId <= 0 || $memberId <= 0) {
        jsonResponse(['success' => false, 'message' => 'trip_id und member_id Pflicht'], 400);
    }

    SessionGroupManager::updateLeg($tripId, $memberId, $_POST, $db);
    jsonResponse(['success' => true, 'message' => 'Etappe aktualisiert.']);
} catch (InvalidArgumentException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 400);
} catch (RuntimeException $e) {
    jsonResponse(['success' => false, 'message' => $e->getMessage()], 403);
} catch (\Throwable $e) {
    error_log('[Kanuhub leg-update.php] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
