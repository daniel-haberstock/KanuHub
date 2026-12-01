<?php
/**
 * API: Aktive Wanderfahrt/Regatta fuer ein Mitglied finden.
 *
 * GET ?member_id=<id>
 *
 * Response: { success, tour: { ... } | null }
 *
 * Wenn das Mitglied an einer nicht abgeschlossenen Tour als Crew teilnimmt,
 * wird diese mit allen Etappen zurueckgegeben. Sonst null.
 */
header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/SessionGroupManager.php';

try {
    $db = Database::getInstance()->getConnection();
    $memberId = !empty($_GET['member_id']) ? (int)$_GET['member_id'] : 0;
    if ($memberId <= 0) {
        jsonResponse(['success' => false, 'message' => 'member_id Pflicht'], 400);
    }

    $sg = SessionGroupManager::getActiveTourForMember($memberId, $db);
    if (!$sg) {
        jsonResponse(['success' => true, 'tour' => null]);
    }

    $tour = SessionGroupManager::getTour((int)$sg['id'], $db);
    jsonResponse(['success' => true, 'tour' => $tour]);
} catch (\Throwable $e) {
    error_log('[Kanuhub api/session-groups/active-for-member.php] ' . $e->getMessage());
    jsonResponse(['success' => false, 'message' => 'Serverfehler – bitte später erneut versuchen'], 500);
}
