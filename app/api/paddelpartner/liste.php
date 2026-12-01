<?php
/**
 * GET ?tab=liga|weiter|alle &ziel=<key>
 * Paddelpartner nach Liga (Ø km pro Fahrt der laufenden Saison).
 *   Liga   = 65–135 % des eigenen Ø
 *   Weiter = über 135 %
 * Opt-out: ausgeblendete, inaktive, gesperrte Nutzer und Mitglieder mit verborgener
 * Statistik erscheinen nicht. Wer sich ausgeblendet hat, sieht selbst niemanden (403).
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/paddel.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');
$user = current_user();
$me   = (int)$user['user_id'];

$tab  = in_array($_GET['tab'] ?? 'liga', ['liga', 'weiter', 'alle'], true) ? $_GET['tab'] : 'liga';
$ziel = array_key_exists($_GET['ziel'] ?? '', PADDEL_ZIELE) ? $_GET['ziel'] : null;

try {
    $mein = paddel_profil_laden($me);
    if ($mein['ausgeblendet']) json_error(403, 'Du bist aus „Paddelpartner finden“ ausgeblendet');

    $werte = paddel_saison_werte();
    $meineWerte = $werte[$me] ?? ['km' => 0, 'fahrten' => 0, 'avg' => 0];
    $avg = (float)$meineWerte['avg'];
    $lo  = round($avg * 0.65, 1);
    $hi  = round($avg * 1.35, 1);

    $kandidaten = array_keys($werte);
    $kandidaten = array_values(array_filter($kandidaten, fn($id) => $id !== $me));
    $partner = [];
    $zaehler = ['liga' => 0, 'weiter' => 0, 'alle' => 0];

    if ($kandidaten) {
        $in = implode(',', array_map('intval', $kandidaten));
        $rows = db()->query("
            SELECT bn.user_id, bn.name, pp.*
            FROM bekannte_nutzer bn
            LEFT JOIN paddel_profile pp   ON pp.user_id = bn.user_id
            LEFT JOIN gesperrte_nutzer gn ON gn.user_id = bn.user_id
            WHERE bn.user_id IN ($in)
              AND COALESCE(bn.aktiv, 1) = 1
              AND gn.user_id IS NULL
              AND COALESCE(pp.ausgeblendet, 0) = 0
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as $r) {
            $id = (int)$r['user_id'];
            $w  = $werte[$id];
            $ratio = $avg > 0 ? $w['avg'] / $avg : null;
            $gruppe = $ratio === null ? 'alle' : ($ratio > 1.35 ? 'weiter' : ($ratio >= 0.65 ? 'liga' : 'kuerzer'));
            $ziele = paddel_json_list($r['ziele'] ?? null, array_keys(PADDEL_ZIELE));
            if ($ziel && !in_array($ziel, $ziele, true)) continue;

            $zaehler['alle']++;
            if (isset($zaehler[$gruppe])) $zaehler[$gruppe]++;
            if ($tab !== 'alle' && $gruppe !== $tab) continue;

            $klassen = paddel_json_list($r['bootsklassen'] ?? null, PADDEL_KLASSEN);
            $partner[] = [
                'user_id'      => $id,
                'name'         => $r['name'],
                'gruppe'       => $gruppe,
                'match_pct'    => $gruppe === 'liga' ? max(50, (int)round(100 - abs(1 - $ratio) * 100)) : null,
                'delta_avg'    => $avg > 0 ? round($w['avg'] - $avg, 1) : null,
                'avg'          => $w['avg'],
                'season_km'    => $w['km'],
                'fahrten'      => $w['fahrten'],
                'paddelt_seit' => $r['paddelt_seit'] ? (int)$r['paddelt_seit'] : null,
                'tempo'        => PADDEL_TEMPO[$r['tempo'] ?? ''] ?? null,
                'bootsklasse'  => $klassen[0] ?? null,
                'zeiten'       => $r['user_id'] && ($r['zeit_woche'] || $r['zeit_wochenende'])
                                  ? paddel_zeiten_text($r['zeit_woche'], $r['zeit_wochenende']) : null,
                'ziele'        => array_map(fn($k) => PADDEL_ZIELE[$k], array_slice($ziele, 0, 3)),
            ];
        }
    }

    usort($partner, function ($a, $b) use ($tab) {
        if ($tab === 'liga') return ($b['match_pct'] ?? 0) <=> ($a['match_pct'] ?? 0);
        return $b['avg'] <=> $a['avg'];
    });

    json_ok([
        'me'      => ['avg' => $avg, 'season_km' => $meineWerte['km'], 'fahrten' => $meineWerte['fahrten'], 'lo' => $lo, 'hi' => $hi],
        'tab'     => $tab,
        'counts'  => $zaehler,
        'ziele'   => PADDEL_ZIELE,
        'partner' => $partner,
    ]);
} catch (Throwable $e) {
    error_log('[api/paddelpartner/liste] ' . $e->getMessage());
    json_error(503, 'Paddelpartner können gerade nicht geladen werden');
}
