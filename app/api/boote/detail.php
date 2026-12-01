<?php
/**
 * GET ?id=: Boot-Detail für das Sheet in der App
 * { boat:{…Status, Steckbrief…}, schaeden:[offene], reservierungen:[kommende] }
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$id = (int)($_GET['id'] ?? 0);
if (!$id) json_error(400, 'id erforderlich');

try {
    $boat = null;
    foreach ((fb_get('/api/boats/all.php')['boats'] ?? []) as $b) {
        if ((int)$b['id'] === $id) { $boat = $b; break; }
    }
    if (!$boat) json_error(404, 'Boot nicht gefunden');

    $fb = fb_db();
    $st = $fb->prepare("SELECT id, damage_category, damage_type, damage_description,
                               DATE_FORMAT(created_at, '%d.%m.%Y') AS datum
                        FROM boat_damages WHERE boat_id = ? AND is_fixed = 0 ORDER BY created_at DESC");
    $st->execute([$id]);
    $schaeden = $st->fetchAll(PDO::FETCH_ASSOC);

    $st = $fb->prepare("SELECT br.id, COALESCE(CONCAT(m.first_name, ' ', m.last_name), br.member_name) AS wer,
                               br.member_id,
                               DATE_FORMAT(br.reservation_start, '%d.%m. %H:%i') AS von,
                               DATE_FORMAT(br.reservation_end,   '%d.%m. %H:%i') AS bis
                        FROM boat_reservations br LEFT JOIN members m ON m.id = br.member_id
                        WHERE br.boat_id = ? AND br.reservation_end >= NOW()
                        ORDER BY br.reservation_start LIMIT 5");
    $st->execute([$id]);
    $reservierungen = $st->fetchAll(PDO::FETCH_ASSOC);

    json_ok(['boat' => $boat, 'schaeden' => $schaeden, 'reservierungen' => $reservierungen]);
} catch (Throwable $e) {
    error_log('[api/boote/detail] ' . $e->getMessage());
    json_error(503, 'Fahrtenbuch momentan nicht erreichbar');
}

