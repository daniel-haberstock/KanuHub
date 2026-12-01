<?php
/**
 * GET: Alle Daten für den "Fahrt starten"-Wizard in einem Aufruf.
 * Antwort: { me:{id,name}, boats:[…], own_boats:[…], routes:[…], recent_routes:[…],
 *            members:[{id,name}], members_on_water:[ids], tracker:{allowed,trackers} }
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';
require_once __DIR__ . '/../../api/lib/fahrt_helpers.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

try {
    $fb = fb_db();
    $me = fb_member_id();
    if (!$me) json_error(400, 'Dein Konto ist keinem Fahrtenbuch-Mitglied zugeordnet');

    $st = $fb->prepare("SELECT id, CONCAT(first_name, ' ', last_name) AS name FROM members WHERE id = ?");
    $st->execute([$me]);
    $meRow = $st->fetch(PDO::FETCH_ASSOC) ?: ['id' => $me, 'name' => $_SESSION['name'] ?? ''];

    // Boote inkl. Status aus dem Fahrtenbuch (eine Quelle für die Status-Logik)
    $all   = fb_get('/api/boats/all.php');
    $boats = [];
    foreach (($all['boats'] ?? []) as $b) {
        if (($b['type_full'] ?? '') === 'Anhänger') continue;
        $boats[] = [
            'id'              => (int)$b['id'],
            'name'            => $b['name'],
            'type'            => $b['type_full'],
            'seats'           => (int)$b['seats'],
            'is_club_boat'    => !empty($b['is_club_boat']),
            'owner_member_id' => $b['owner_member_id'] ?? null,
            'default_crew'    => [(int)($b['default_crew_1'] ?? 0), (int)($b['default_crew_2'] ?? 0)],
            'status'          => $b['status'],
            'lock_reason'     => $b['lock_reason'] ?? null,
            'damage_reported' => !empty($b['damage_reported']),
            'stability'       => $b['stability'] ?? null,
            'paddler_weight'  => $b['paddler_weight'] ?? null,
            'handling_notes'  => $b['handling_notes'] ?? null,
            'note_start'      => $b['note_start'] ?? null,
            'since'           => $b['since'] ?? null,
            'crew'            => $b['crew'] ?? null,
        ];
    }
    // Besitzer: owner_member_id, sonst Standard-Crew (bei Privatbooten oft nur so gepflegt)
    $ownBoats  = array_values(array_filter($boats, fn($b) => !$b['is_club_boat'] && (
        (int)($b['owner_member_id'] ?? 0)
            ? (int)$b['owner_member_id'] === $me
            : in_array($me, $b['default_crew'], true))));
    $ohneCrew  = function(array $b): array { unset($b['default_crew']); return $b; };
    $ownBoats  = array_map($ohneCrew, $ownBoats);
    $clubBoats = array_map($ohneCrew, array_values(array_filter($boats, fn($b) => $b['is_club_boat'])));

    $routes = fb_strecken($fb);
    $recent = fb_zuletzt_gefahren($fb, $me);

    $members = $fb->query("
        SELECT id, CONCAT(first_name, ' ', last_name) AS name
        FROM members
        WHERE valid_until IS NULL OR valid_until >= CURDATE()
        ORDER BY first_name, last_name
    ")->fetchAll(PDO::FETCH_ASSOC);
    $members = array_map(fn($m) => ['id' => (int)$m['id'], 'name' => $m['name']], $members);

    $onWater = [];
    foreach (fb_laufende_fahrten($fb, $me) as $f) {
        foreach ($f['crew'] as $c) if ($c['member_id']) $onWater[] = $c['member_id'];
    }

    $tracker = fb_get('/api/tracker/available.php', ['member_id' => $me]) ?? ['allowed' => false, 'trackers' => []];

    json_ok([
        'me'               => ['id' => (int)$meRow['id'], 'name' => $meRow['name']],
        'boats'            => $clubBoats,
        'own_boats'        => $ownBoats,
        'routes'           => $routes,
        'recent_routes'    => $recent,
        'members'          => $members,
        'members_on_water' => array_values(array_unique($onWater)),
        'tracker'          => [
            'allowed'  => !empty($tracker['allowed']),
            'trackers' => $tracker['trackers'] ?? [],
        ],
    ]);
} catch (Throwable $e) {
    error_log('[api/fahrt/start_daten] ' . $e->getMessage());
    json_error(503, 'Fahrtenbuch momentan nicht erreichbar');
}
