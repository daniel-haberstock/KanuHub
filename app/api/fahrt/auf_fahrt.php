<?php
/**
 * Antwortet ob der User aktuell auf einer Fahrt ist (Trip oder Reservierung).
 * Wird vom SOS-Floating-Button gepollt.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$mn = $user['membership_no'] ?? null;
if (!$mn) json_ok(['aktiv' => false]);

try {
    $fb = fb_db();
    $st = $fb->prepare("SELECT id FROM members WHERE membership_no = ? LIMIT 1");
    $st->execute([$mn]);
    $memberId = (int)$st->fetchColumn();
    if (!$memberId) json_ok(['aktiv' => false]);

    // Aktive Fahrt
    $st = $fb->prepare("
        SELECT t.id, COALESCE(b.boat_name, t.boat_name) AS boat
        FROM trips t
        LEFT JOIN boats b ON b.id = t.boat_id
        JOIN trip_crew tc ON tc.trip_id = t.id
        WHERE tc.member_id = ? AND t.is_completed = 0
        LIMIT 1
    ");
    $st->execute([$memberId]);
    $trip = $st->fetch(PDO::FETCH_ASSOC);
    if ($trip) {
        json_ok([
            'aktiv'   => true,
            'typ'     => 'trip',
            'trip_id' => (int)$trip['id'],
            'kontext' => 'Fahrt mit ' . ($trip['boat'] ?? 'Boot'),
        ]);
    }

    // Aktive Reservierung (jetzt)
    $st = $fb->prepare("
        SELECT r.id, COALESCE(b.boat_name, '') AS boat
        FROM boat_reservations r
        LEFT JOIN boats b ON b.id = r.boat_id
        WHERE r.member_id = ?
          AND r.reservation_start <= NOW()
          AND r.reservation_end   >= NOW()
        LIMIT 1
    ");
    $st->execute([$memberId]);
    $resv = $st->fetch(PDO::FETCH_ASSOC);
    if ($resv) {
        json_ok([
            'aktiv'   => true,
            'typ'     => 'reservierung',
            'resv_id' => (int)$resv['id'],
            'kontext' => 'Reservierung: ' . ($resv['boat'] ?? 'Boot'),
        ]);
    }

    json_ok(['aktiv' => false]);
} catch (Throwable $e) {
    error_log("[" . basename(__FILE__) . "] " . $e->getMessage());
    json_error(500, "Fahrtenbuch momentan nicht erreichbar");
}

