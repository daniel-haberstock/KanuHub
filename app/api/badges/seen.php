<?php
/**
 * Markiert ein Badge als "gesehen" — setzt `seen=1` in member_badges.
 * Wird vom Frontend aufgerufen wenn der User die Badge-Seite öffnet.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
csrf_check();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');

$body     = json_decode(file_get_contents('php://input'), true) ?? [];
$badgeKey = trim($body['badge_key'] ?? '');
$alle     = !empty($body['alle']);  // Alle ungelesenen als gelesen markieren
if (!$badgeKey && !$alle) json_error(400, 'badge_key oder alle=true erforderlich');

$mn = $user['membership_no'] ?? null;
if (!$mn) json_error(400, 'Mitgliedsnummer fehlt');

try {
    $fb = fb_db();
    // Member-ID via membership_no
    $st = $fb->prepare("SELECT id FROM members WHERE membership_no = ? LIMIT 1");
    $st->execute([$mn]);
    $memberId = (int)$st->fetchColumn();
    if (!$memberId) json_error(404, 'Mitglied nicht gefunden');

    if ($alle) {
        $fb->prepare("UPDATE member_badges SET seen = 1 WHERE member_id = ? AND seen = 0")
           ->execute([$memberId]);
    } else {
        $fb->prepare("UPDATE member_badges SET seen = 1 WHERE member_id = ? AND badge_key = ?")
           ->execute([$memberId, $badgeKey]);
    }
    json_ok(['ok' => true]);
} catch (Throwable $e) {
    json_error(500, 'Fehler: ' . $e->getMessage());
}
