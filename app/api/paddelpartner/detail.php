<?php
/**
 * GET ?user_id=: Profil eines Paddelpartners.
 * Kontaktdaten nur, wenn die Person sie für Paddelpartner freigegeben hat.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/paddel.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');
$me  = (int)current_user()['user_id'];
$uid = (int)($_GET['user_id'] ?? 0);
if (!$uid) json_error(400, 'user_id fehlt');

try {
    if (paddel_profil_laden($me)['ausgeblendet']) json_error(403, 'Du bist aus „Paddelpartner finden“ ausgeblendet');

    $st = db()->prepare("SELECT bn.user_id, bn.name, bn.telefon, bn.email, COALESCE(bn.aktiv, 1) AS aktiv
                         FROM bekannte_nutzer bn
                         LEFT JOIN gesperrte_nutzer gn ON gn.user_id = bn.user_id
                         WHERE bn.user_id = ? AND gn.user_id IS NULL");
    $st->execute([$uid]);
    $bn = $st->fetch(PDO::FETCH_ASSOC);
    $werte = paddel_saison_werte();
    $p = paddel_profil_laden($uid);
    if (!$bn || !(int)$bn['aktiv'] || $p['ausgeblendet'] || !isset($werte[$uid])) {
        json_error(404, 'Profil nicht verfügbar');
    }

    $w = $werte[$uid];
    $mineAvg = (float)($werte[$me]['avg'] ?? 0);
    $match = null;
    if ($mineAvg > 0) {
        $ratio = $w['avg'] / $mineAvg;
        $diff  = round(abs($w['avg'] - $mineAvg), 1);
        $fmt   = str_replace('.', ',', (string)$diff);
        if ($ratio >= 0.65 && $ratio <= 1.35) {
            $match = 'Passt zu dir: ' . max(50, (int)round(100 - abs(1 - $ratio) * 100)) . ' % – ähnliche Streckenlänge';
        } elseif ($ratio > 1.35) {
            $match = "Fährt im Schnitt $fmt km weiter als du – gut zum Trainieren";
        } else {
            $match = "Fährt im Schnitt $fmt km kürzer als du";
        }
    }

    json_ok([
        'user_id'      => $uid,
        'name'         => $bn['name'],
        'verein_seit'  => $p['verein_seit_sichtbar'] ? $p['verein_seit'] : null,
        'paddelt_seit' => $p['paddelt_seit'],
        'match'        => $match,
        'avg'          => $w['avg'],
        'season_km'    => $w['km'],
        'fahrten'      => $w['fahrten'],
        'zeit_woche'   => $p['zeit_woche'] ? 'ab ' . $p['zeit_woche'] : 'selten',
        'zeit_wochenende' => $p['zeit_wochenende'] ? 'ab ' . $p['zeit_wochenende'] : 'selten',
        'ziele'        => array_map(fn($k) => PADDEL_ZIELE[$k], $p['ziele']),
        'tempo'        => PADDEL_TEMPO[$p['tempo'] ?? ''] ?? null,
        'bootsklassen' => $p['bootsklassen'],
        'bio'          => $p['bio'],
        'telefon'      => $p['telefon_fuer_partner'] ? $bn['telefon'] : null,
        'email'        => $p['email_fuer_partner'] ? $bn['email'] : null,
        'ist_ich'      => $uid === $me,
    ]);
} catch (Throwable $e) {
    error_log('[api/paddelpartner/detail] ' . $e->getMessage());
    json_error(503, 'Profil kann gerade nicht geladen werden');
}
