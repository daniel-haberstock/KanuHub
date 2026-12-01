<?php
/**
 * Paddel-Profil & Paddelpartner: gemeinsame Helfer.
 * Profil in App-DB (paddel_profile, Migration 047), Leistungsdaten aus dem Fahrtenbuch.
 */
require_once __DIR__ . '/db.php';

const PADDEL_ZIELE = [
    'training'  => 'Training & Fitness',
    'fun'       => 'Just 4 Fun',
    'touren'    => 'Touren & Wanderfahrten',
    'wettkampf' => 'Wettkampf',
    'technik'   => 'Technik verbessern',
    'gesellig'  => 'Neue Leute kennenlernen',
];
const PADDEL_TEMPO  = ['gemuetlich' => 'Gemütlich', 'zuegig' => 'Zügig', 'sportlich' => 'Sportlich'];
const PADDEL_KLASSEN = ['Seekajak', 'Tourenkajak', 'Rennkajak', 'Wildwasser', 'Canadier', 'SUP'];

/** Saisonbeginn (1. Oktober, wie SEASON_START im Fahrtenbuch) als Y-m-d */
function paddel_saison_start(): string {
    $y = (int)date('Y');
    return ((int)date('n') >= 10 ? $y : $y - 1) . '-10-01';
}

/** Profilzeile (oder Defaults) eines Users */
function paddel_profil_laden(int $userId): array {
    $st = db()->prepare('SELECT * FROM paddel_profile WHERE user_id = ?');
    $st->execute([$userId]);
    $p = $st->fetch(PDO::FETCH_ASSOC) ?: [];
    return [
        'paddelt_seit'         => isset($p['paddelt_seit']) ? (int)$p['paddelt_seit'] : null,
        'verein_seit'          => isset($p['verein_seit']) ? (int)$p['verein_seit'] : null,
        'verein_seit_sichtbar' => (bool)($p['verein_seit_sichtbar'] ?? true),
        'telefon_fuer_partner' => (bool)($p['telefon_fuer_partner'] ?? false),
        'email_fuer_partner'   => (bool)($p['email_fuer_partner'] ?? false),
        'zeit_woche'           => $p['zeit_woche'] ?? null,
        'zeit_wochenende'      => $p['zeit_wochenende'] ?? null,
        'ziele'                => paddel_json_list($p['ziele'] ?? null, array_keys(PADDEL_ZIELE)),
        'tempo'                => $p['tempo'] ?? null,
        'bootsklassen'         => paddel_json_list($p['bootsklassen'] ?? null, PADDEL_KLASSEN),
        'bio'                  => $p['bio'] ?? null,
        'ausgeblendet'         => (bool)($p['ausgeblendet'] ?? false),
        'hat_profil'           => (bool)$p,
    ];
}

function paddel_json_list(?string $json, array $allowed): array {
    $v = $json ? json_decode($json, true) : [];
    return array_values(array_intersect(is_array($v) ? $v : [], $allowed));
}

/**
 * Saisonwerte aller Mitglieder aus dem Fahrtenbuch:
 * [member_id => ['km' => float, 'fahrten' => int, 'avg' => float]]
 * Ausgeschlossen: Mitglieder mit verborgener Statistik (hide_statistics = 1) und Ehemalige.
 * 10 Minuten Datei-Cache (Aggregation über alle Fahrten).
 */
function paddel_saison_werte(): array {
    $cacheFile = sys_get_temp_dir() . '/kh_paddelpartner_' . md5(paddel_saison_start()) . '.json';
    if (is_file($cacheFile) && filemtime($cacheFile) > time() - 600) {
        $c = json_decode((string)file_get_contents($cacheFile), true);
        if (is_array($c)) return $c;
    }
    $st = fb_db()->prepare("
        SELECT tc.member_id, COUNT(DISTINCT t.id) AS fahrten, SUM(t.distance) AS km
        FROM trips t
        JOIN trip_crew tc ON tc.trip_id = t.id
        JOIN members m    ON m.id = tc.member_id
        WHERE t.is_completed = 1 AND t.distance > 0 AND t.start_date >= ?
          AND COALESCE(m.hide_statistics, 0) = 0
          AND (m.valid_until IS NULL OR m.valid_until >= CURDATE())
        GROUP BY tc.member_id
    ");
    $st->execute([paddel_saison_start()]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $f = (int)$r['fahrten'];
        $out[(int)$r['member_id']] = [
            'km'      => round((float)$r['km'], 1),
            'fahrten' => $f,
            'avg'     => $f ? round((float)$r['km'] / $f, 1) : 0.0,
        ];
    }
    @file_put_contents($cacheFile, json_encode($out));
    return $out;
}

/** Zeiten-Text wie im Mockup: "Mo–Fr ab 17:30 · Sa/So ab 09:00" */
function paddel_zeiten_text(?string $woche, ?string $we): string {
    $p = [];
    $p[] = $woche ? "Mo–Fr ab $woche" : 'Unter der Woche selten';
    if ($we) $p[] = "Sa/So ab $we";
    return implode(' · ', $p);
}
