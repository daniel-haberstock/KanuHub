<?php
/**
 * Achievements-Feed: letzte verdienten Badges im Verein (für Home-Mini-Feed).
 * Direkter Zugriff auf die Fahrtenbuch-DB.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/badge_labels.php';

require_auth();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$limit = max(1, min(50, (int)($_GET['limit'] ?? 10)));

try {
    $fb = fb_db();
    $stmt = $fb->prepare("
        SELECT mb.badge_key, mb.earned_at,
               m.first_name, m.last_name, m.membership_no
        FROM member_badges mb
        JOIN members m ON m.id = mb.member_id
        WHERE (m.valid_until IS NULL OR m.valid_until >= CURDATE())
        ORDER BY mb.earned_at DESC
        LIMIT $limit
    ");
    $stmt->execute();
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Lookup-Map: membership_no → hide_statistics (= explizit aus der Statistik raus)
    // Default ist Name sichtbar; nur wer hide_statistics=1 setzt, erscheint anonym.
    // Das `sichtbar`-Flag steuert die Mitgliederliste, nicht den Achievements-Feed.
    $mns = array_filter(array_column($rows, 'membership_no'));
    $hideMap = [];
    if ($mns) {
        $app = db();
        $ph  = implode(',', array_fill(0, count($mns), '?'));
        $stmtA = $app->prepare("SELECT membership_no, COALESCE(hide_statistics,0) AS hide
                                 FROM bekannte_nutzer WHERE membership_no IN ($ph)");
        $stmtA->execute(array_values($mns));
        foreach ($stmtA->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $hideMap[$r['membership_no']] = (int)$r['hide'] === 1;
        }
    }

    // Badge-Labels (schön geschrieben):
    //   1. Live-Map vom Fahrtenbuch (1h-File-Cache) — autoritativ, immer aktuell
    //   2. Lokale Spiegelung als Fallback wenn Fahrtenbuch nicht erreichbar
    //   3. Raw key als letzter Fallback
    $labelMap = badge_labels_load($user['membership_no'] ?? null);

    $feed = [];
    foreach ($rows as $r) {
        $hidden = !empty($hideMap[$r['membership_no']]);
        $key    = $r['badge_key'];
        $feed[] = [
            'badge_key'  => $key,
            'badge_name' => $labelMap[$key] ?? $key,
            'earned_at'  => $r['earned_at'],
            'name'       => $hidden ? 'Anonymer Paddler' : trim($r['first_name'].' '.$r['last_name']),
            'sichtbar'   => !$hidden,
        ];
    }

    json_ok($feed);
} catch (Throwable $e) {
    json_error(500, 'Feed-Fehler: ' . $e->getMessage());
}
