<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/settings.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

// Modul-Toggle: bei deaktivierter Challenge sauber „nicht aktiv" liefern
if (!app_setting_bool('module_challenge_aktiv', true)) {
    json_ok(['active' => false]);
}

try {
    $pdo = db();
    $st = $pdo->query("SELECT * FROM vereins_challenges
                       WHERE aktiv = 1 AND saison_start <= CURDATE() AND saison_ende >= CURDATE()
                       ORDER BY id DESC LIMIT 1");
    $c = $st->fetch(PDO::FETCH_ASSOC);
    if (!$c) { json_ok(['active' => false]); }

    // Aktuellen Wert aus Fahrtenbuch-DB berechnen
    $fb = fb_db();
    $aktWert = 0.0;
    $topPaddler = [];
    if ($c['metric'] === 'km') {
        $sf = $fb->prepare("SELECT COALESCE(SUM(distance),0) FROM trips WHERE start_date BETWEEN ? AND ?");
        $sf->execute([$c['saison_start'], $c['saison_ende']]);
        $aktWert = (float)$sf->fetchColumn();

        $st2 = $fb->prepare("
            SELECT m.first_name, m.last_name, m.membership_no, COALESCE(SUM(t.distance),0) AS wert
            FROM trips t
            JOIN trip_crew tc ON tc.trip_id = t.id
            JOIN members m ON m.id = tc.member_id
            WHERE t.start_date BETWEEN ? AND ?
            GROUP BY m.id ORDER BY wert DESC LIMIT 5
        ");
        $st2->execute([$c['saison_start'], $c['saison_ende']]);
        $topPaddler = $st2->fetchAll(PDO::FETCH_ASSOC);
    } elseif ($c['metric'] === 'fahrten') {
        $sf = $fb->prepare("SELECT COUNT(*) FROM trips WHERE start_date BETWEEN ? AND ?");
        $sf->execute([$c['saison_start'], $c['saison_ende']]);
        $aktWert = (int)$sf->fetchColumn();
    } elseif ($c['metric'] === 'teilnehmer') {
        $sf = $fb->prepare("SELECT COUNT(DISTINCT tc.member_id) FROM trips t
                            JOIN trip_crew tc ON tc.trip_id = t.id
                            WHERE t.start_date BETWEEN ? AND ?");
        $sf->execute([$c['saison_start'], $c['saison_ende']]);
        $aktWert = (int)$sf->fetchColumn();
    }

    $ziel = (float)$c['ziel_wert'];
    $prozent = $ziel > 0 ? min(100, ($aktWert / $ziel) * 100) : 0;

    // Anonymisierung der Top-Paddler basierend auf App-Sichtbarkeit
    if ($topPaddler) {
        $mns = array_filter(array_column($topPaddler, 'membership_no'));
        if ($mns) {
            $ph = implode(',', array_fill(0, count($mns), '?'));
            $sm = $pdo->prepare("SELECT membership_no, COALESCE(sichtbar,0) AS sichtbar FROM bekannte_nutzer WHERE membership_no IN ($ph)");
            $sm->execute(array_values($mns));
            $sichtMap = [];
            foreach ($sm->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $sichtMap[$r['membership_no']] = (int)$r['sichtbar'] === 1;
            }
            foreach ($topPaddler as &$p) {
                if (empty($sichtMap[$p['membership_no']])) {
                    $p['first_name'] = 'Anonymer';
                    $p['last_name']  = 'Paddler';
                }
                unset($p['membership_no']);
            }
            unset($p);
        }
    }

    json_ok([
        'active'      => true,
        'id'          => (int)$c['id'],
        'titel'       => $c['titel'],
        'beschreibung'=> $c['beschreibung'],
        'metric'      => $c['metric'],
        'icon'        => $c['icon'],
        'ziel_wert'   => $ziel,
        'akt_wert'    => $aktWert,
        'prozent'     => round($prozent, 1),
        'saison_start'=> $c['saison_start'],
        'saison_ende' => $c['saison_ende'],
        'top'         => $topPaddler,
    ]);
} catch (Throwable $e) {
    json_error(500, $e->getMessage());
}
