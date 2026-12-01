<?php
/**
 * GET ?q=<name>: Sucht ein Boot im Fahrtenbuch-Bestand (Fremdboot-Schritt im Wizard).
 * Durchsucht alle Boote inkl. fremder Privatboote, liefert aber nur gezielte
 * Treffer (min. 2 Zeichen, max. 8) — keine vollständige Liste.
 * Antwort: { boats: [{id, name, type, seats, status, is_club_boat, damage_reported}] }
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$q = mb_strtolower(trim((string)($_GET['q'] ?? '')));
if (mb_strlen($q) < 2) json_ok(['boats' => []]);

$all = fb_get('/api/boats/all.php');
if ($all === null) json_error(503, 'Fahrtenbuch momentan nicht erreichbar');

$treffer = [];
foreach (($all['boats'] ?? []) as $b) {
    if (($b['type_full'] ?? '') === 'Anhänger') continue;
    $name = (string)($b['name'] ?? '');
    $pos  = mb_strpos(mb_strtolower($name), $q);
    if ($pos === false) continue;
    $treffer[] = [
        'id'              => (int)$b['id'],
        'name'            => $name,
        'type'            => $b['type_full'] ?? null,
        'seats'           => (int)($b['seats'] ?? 1),
        'status'          => $b['status'] ?? 'available',
        'is_club_boat'    => !empty($b['is_club_boat']),
        'damage_reported' => !empty($b['damage_reported']),
        '_pos'            => $pos,
    ];
}
// Treffer am Wortanfang zuerst, dann alphabetisch
usort($treffer, fn($a, $b) => ($a['_pos'] > 0) <=> ($b['_pos'] > 0) ?: strcasecmp($a['name'], $b['name']));
$treffer = array_map(function($t) { unset($t['_pos']); return $t; }, array_slice($treffer, 0, 8));

json_ok(['boats' => $treffer]);
