<?php
/**
 * GET:  eigenes Paddel-Profil inkl. Telefon/E-Mail (aus bekannte_nutzer)
 * POST: Profil speichern { paddelt_seit, verein_seit, verein_seit_sichtbar, telefon,
 *       telefon_fuer_partner, email_fuer_partner, zeit_woche, zeit_wochenende,
 *       ziele[], tempo, bootsklassen[], bio }
 *       oder { ausblenden: true } → aus "Paddelpartner finden" ausblenden
 *       (nur ein Admin kann das rückgängig machen).
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/paddel.php';

require_auth();
$user = current_user();
$uid  = (int)$user['user_id'];
$pdo  = db();

function eigene_kontakte(PDO $pdo, int $uid): array {
    $st = $pdo->prepare('SELECT telefon, email FROM bekannte_nutzer WHERE user_id = ?');
    $st->execute([$uid]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: ['telefon' => null, 'email' => null];
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $k = eigene_kontakte($pdo, $uid);
        json_ok(paddel_profil_laden($uid) + [
            'name'    => $user['name'] ?? '',
            'telefon' => $k['telefon'],
            'email'   => $k['email'],
            'optionen' => ['ziele' => PADDEL_ZIELE, 'tempo' => PADDEL_TEMPO, 'bootsklassen' => PADDEL_KLASSEN],
        ]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur GET/POST');
    csrf_check();
    $b = json_decode(file_get_contents('php://input'), true) ?? [];

    // ── Ausblenden (einseitig) ─────────────────────────────────
    if (!empty($b['ausblenden'])) {
        $pdo->prepare('INSERT INTO paddel_profile (user_id, ausgeblendet, ausgeblendet_am) VALUES (?, 1, NOW())
                       ON DUPLICATE KEY UPDATE ausgeblendet = 1, ausgeblendet_am = NOW()')->execute([$uid]);
        audit_log('paddelpartner_ausgeblendet', 'paddel_profile', $uid);
        json_ok(['ok' => true, 'ausgeblendet' => true]);
    }
    if (array_key_exists('ausgeblendet', $b) && !$b['ausgeblendet'] && paddel_profil_laden($uid)['ausgeblendet']) {
        json_error(403, 'Wieder einblenden kann nur ein Admin');
    }

    // ── Profil speichern ───────────────────────────────────────
    $jahr = function ($v) {
        $v = (int)$v;
        return ($v >= 1940 && $v <= (int)date('Y')) ? $v : null;
    };
    $zeit = fn($v) => (is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v)) ? $v : null;
    $liste = fn($v, $allowed) => json_encode(array_values(array_intersect((array)($v ?? []), $allowed)));

    $tempo = in_array($b['tempo'] ?? null, array_keys(PADDEL_TEMPO), true) ? $b['tempo'] : null;
    $bio   = trim((string)($b['bio'] ?? ''));

    $pdo->prepare("
        INSERT INTO paddel_profile (user_id, paddelt_seit, verein_seit, verein_seit_sichtbar,
                                    telefon_fuer_partner, email_fuer_partner, zeit_woche, zeit_wochenende,
                                    ziele, tempo, bootsklassen, bio)
        VALUES (:uid, :ps, :vs, :vss, :tfp, :efp, :zw, :zwe, :ziele, :tempo, :klassen, :bio)
        ON DUPLICATE KEY UPDATE
            paddelt_seit = VALUES(paddelt_seit), verein_seit = VALUES(verein_seit),
            verein_seit_sichtbar = VALUES(verein_seit_sichtbar),
            telefon_fuer_partner = VALUES(telefon_fuer_partner), email_fuer_partner = VALUES(email_fuer_partner),
            zeit_woche = VALUES(zeit_woche), zeit_wochenende = VALUES(zeit_wochenende),
            ziele = VALUES(ziele), tempo = VALUES(tempo), bootsklassen = VALUES(bootsklassen), bio = VALUES(bio)
    ")->execute([
        'uid'     => $uid,
        'ps'      => $jahr($b['paddelt_seit'] ?? null),
        'vs'      => $jahr($b['verein_seit'] ?? null),
        'vss'     => !empty($b['verein_seit_sichtbar']) ? 1 : 0,
        'tfp'     => !empty($b['telefon_fuer_partner']) ? 1 : 0,
        'efp'     => !empty($b['email_fuer_partner']) ? 1 : 0,
        'zw'      => $zeit($b['zeit_woche'] ?? null),
        'zwe'     => $zeit($b['zeit_wochenende'] ?? null),
        'ziele'   => $liste($b['ziele'] ?? [], array_keys(PADDEL_ZIELE)),
        'tempo'   => $tempo,
        'klassen' => $liste($b['bootsklassen'] ?? [], PADDEL_KLASSEN),
        'bio'     => $bio !== '' ? mb_substr($bio, 0, 500) : null,
    ]);

    // Telefon gehört zum Konto (gleiches Feld wie in den Einstellungen)
    if (array_key_exists('telefon', $b)) {
        $tel = trim(mb_substr((string)$b['telefon'], 0, 50));
        $pdo->prepare('UPDATE bekannte_nutzer SET telefon = ? WHERE user_id = ?')->execute([$tel !== '' ? $tel : null, $uid]);
    }

    json_ok(['ok' => true] + paddel_profil_laden($uid));
} catch (Throwable $e) {
    error_log('[api/profil/paddel] ' . $e->getMessage());
    if (str_contains($e->getMessage(), 'paddel_profile')) {
        json_error(503, 'Paddel-Profil noch nicht eingerichtet (Migration 047 fehlt)');
    }
    json_error(500, 'Profil konnte nicht gespeichert werden');
}
