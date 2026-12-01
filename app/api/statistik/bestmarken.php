<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$mn = $user['membership_no'] ?? null;
if (!$mn) json_error(400, 'Mitgliedsnummer fehlt');

try {
    $fb = fb_db();

    $st = $fb->prepare("SELECT id FROM members WHERE membership_no = ? LIMIT 1");
    $st->execute([$mn]);
    $memberId = (int)$st->fetchColumn();
    if (!$memberId) json_error(404, 'Mitglied nicht gefunden');

    // Längste Tour
    $st = $fb->prepare("SELECT MAX(t.distance) FROM trips t
                        JOIN trip_crew tc ON tc.trip_id = t.id
                        WHERE tc.member_id = ? AND t.distance IS NOT NULL");
    $st->execute([$memberId]);
    $laengsteTour = (float)$st->fetchColumn();

    // Meiste km in einem Monat (über alle Zeiten)
    $st = $fb->prepare("SELECT DATE_FORMAT(t.start_date, '%Y-%m') AS monat, SUM(t.distance) AS km
                        FROM trips t
                        JOIN trip_crew tc ON tc.trip_id = t.id
                        WHERE tc.member_id = ?
                        GROUP BY monat ORDER BY km DESC LIMIT 1");
    $st->execute([$memberId]);
    $besterMonat = $st->fetch(PDO::FETCH_ASSOC);

    // Gesamt-km
    $st = $fb->prepare("SELECT COALESCE(SUM(t.distance),0) FROM trips t
                        JOIN trip_crew tc ON tc.trip_id = t.id
                        WHERE tc.member_id = ?");
    $st->execute([$memberId]);
    $gesamtKm = (float)$st->fetchColumn();

    // Gesamt-Fahrten
    $st = $fb->prepare("SELECT COUNT(DISTINCT t.id) FROM trips t
                        JOIN trip_crew tc ON tc.trip_id = t.id
                        WHERE tc.member_id = ?");
    $st->execute([$memberId]);
    $gesamtFahrten = (int)$st->fetchColumn();

    // Boots-Diversität
    $st = $fb->prepare("SELECT COUNT(DISTINCT t.boat_id) FROM trips t
                        JOIN trip_crew tc ON tc.trip_id = t.id
                        WHERE tc.member_id = ? AND t.boat_id IS NOT NULL");
    $st->execute([$memberId]);
    $verschiedeneBoote = (int)$st->fetchColumn();

    $alleBoote = (int)$fb->query("SELECT COUNT(*) FROM boats
                                   WHERE valid_until IS NULL OR valid_until >= CURDATE()")->fetchColumn();

    // Streak (aktuell + längste)
    $st = $fb->prepare("SELECT DISTINCT t.start_date FROM trips t
                        JOIN trip_crew tc ON tc.trip_id = t.id
                        WHERE tc.member_id = ? ORDER BY t.start_date DESC LIMIT 365");
    $st->execute([$memberId]);
    $datums = $st->fetchAll(PDO::FETCH_COLUMN);

    $aktuelleStreak = 0;
    $laengsteStreak = 0;
    $cur = 0;
    $prev = null;
    foreach ($datums as $d) {
        if ($prev === null) {
            $cur = 1;
            // Aktuelle Streak nur wenn jüngstes Datum ≤ heute
            $today = strtotime(date('Y-m-d'));
            $diff = round(($today - strtotime($d)) / 86400);
            if ($diff <= 1) $aktuelleStreak = 1;
        } else {
            $diff = round((strtotime($prev) - strtotime($d)) / 86400);
            if ($diff === 1.0 || $diff === 1) {
                $cur++;
                if ($aktuelleStreak > 0 && $aktuelleStreak === $cur - 1) $aktuelleStreak = $cur;
            } else {
                if ($cur > $laengsteStreak) $laengsteStreak = $cur;
                $cur = 1;
            }
        }
        $prev = $d;
    }
    if ($cur > $laengsteStreak) $laengsteStreak = $cur;

    // Erste & letzte Fahrt
    $st = $fb->prepare("SELECT MIN(t.start_date) AS erste, MAX(t.start_date) AS letzte FROM trips t
                        JOIN trip_crew tc ON tc.trip_id = t.id WHERE tc.member_id = ?");
    $st->execute([$memberId]);
    $zeitspanne = $st->fetch(PDO::FETCH_ASSOC);

    json_ok([
        'gesamt_km'           => round($gesamtKm, 1),
        'gesamt_fahrten'      => $gesamtFahrten,
        'laengste_tour'       => round($laengsteTour, 1),
        'bester_monat'        => $besterMonat ? [
                                    'monat' => $besterMonat['monat'],
                                    'km'    => round((float)$besterMonat['km'], 1),
                                ] : null,
        'verschiedene_boote'  => $verschiedeneBoote,
        'alle_boote'          => $alleBoote,
        'aktuelle_streak'     => $aktuelleStreak,
        'laengste_streak'     => $laengsteStreak,
        'erste_fahrt'         => $zeitspanne['erste'] ?? null,
        'letzte_fahrt'        => $zeitspanne['letzte'] ?? null,
    ]);
} catch (Throwable $e) {
    json_error(500, $e->getMessage());
}
