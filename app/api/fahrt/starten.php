<?php
/**
 * POST JSON: Fahrt aus der App starten.
 *
 * {
 *   boat_kind: 'club'|'own'|'foreign',
 *   boat_id?: int,                               // club/own
 *   foreign?: {name, type?, seats},              // foreign
 *   crew: [{member_id?: int, name: string}],     // Platz 1 = Fahrer/in
 *   route_id?: int, route_custom?: string,
 *   session_type: 'Normal'|'Schulung'|'Wanderfahrt'|'Trainingslager'|'Regatta',
 *   event_name?: string,                         // bei Wanderfahrt/Trainingslager/Regatta
 *   planned_return: 'open'|'1h'|'2h'|'3h'|'evening',
 *   tracker_id?: int,
 *   join?: {group_id?: int, trip_id?: int}       // einer laufenden Fahrt anschließen (Fahrtenbuch join-group.php):
 *                                                // Startzeit + Strecke kommen von der Gruppe, Fahrtart/Rückkehr entfallen
 * }
 * Antwort: { ok, trip_id, boat, crew, started_at, planned_end, tracker_assigned }
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$me   = fb_member_id();
if (!$me) json_error(400, 'Dein Konto ist keinem Fahrtenbuch-Mitglied zugeordnet');

$kind = $body['boat_kind'] ?? '';
if (!in_array($kind, ['club', 'own', 'foreign'], true)) json_error(400, 'Bootsart fehlt');

$sessionType = $body['session_type'] ?? 'Normal';
if (!in_array($sessionType, ['Normal', 'Schulung', 'Wanderfahrt', 'Trainingslager', 'Regatta'], true)) {
    $sessionType = 'Normal';
}
$isTour = in_array($sessionType, ['Wanderfahrt', 'Trainingslager', 'Regatta'], true);
$joinGroup = (int)($body['join']['group_id'] ?? 0);
$joinTrip  = (int)($body['join']['trip_id'] ?? 0);
$isJoin    = $joinGroup > 0 || $joinTrip > 0;
if ($isJoin) $isTour = false;

try {
    $fb = fb_db();

    // ── Anschluss: Ziel muss eine offene, normale Fahrt sein ────────
    if ($isJoin) {
        $st = $joinGroup
            ? $fb->prepare("SELECT t.id FROM trips t JOIN trip_groups tg ON tg.id = t.trip_group_id
                            WHERE t.trip_group_id = ? AND t.is_completed = 0 AND tg.is_completed = 0 LIMIT 1")
            : $fb->prepare("SELECT id FROM trips WHERE id = ? AND is_completed = 0 AND session_group_id IS NULL");
        $st->execute([$joinGroup ?: $joinTrip]);
        if (!$st->fetchColumn()) json_error(409, 'Diese Ausfahrt ist schon beendet');
    }

    // ── Boot ────────────────────────────────────────────────────
    $boatId = null; $boatName = null; $seats = 1;
    // Fremdboot aus dem Bestand gewaehlt (Suche im Wizard) → wie ein normales Boot mit boat_id
    $fremdAusBestand = $kind === 'foreign' && (int)($body['boat_id'] ?? 0) > 0;
    if ($kind === 'foreign' && !$fremdAusBestand) {
        $boatName = trim($body['foreign']['name'] ?? '');
        if ($boatName === '') json_error(400, 'Bitte den Namen des Fremdboots angeben');
        $seats = max(1, min(10, (int)($body['foreign']['seats'] ?? 1)));
    } else {
        $boatId = (int)($body['boat_id'] ?? 0);
        $st = $fb->prepare("SELECT id, boat_name, seats, owner_member_id, default_crew_1, default_crew_2, boat_type FROM boats
                            WHERE id = ? AND (valid_until IS NULL OR valid_until >= CURDATE())");
        $st->execute([$boatId]);
        $boat = $st->fetch(PDO::FETCH_ASSOC);
        if (!$boat || $boat['boat_type'] === 'Anhänger') json_error(404, 'Boot nicht gefunden');
        // Besitzer: owner_member_id, sonst Standard-Crew (wie api/fahrt/start_daten.php)
        $istEigenes = (int)$boat['owner_member_id']
            ? (int)$boat['owner_member_id'] === $me
            : in_array($me, [(int)$boat['default_crew_1'], (int)$boat['default_crew_2']], true);
        if ($kind === 'own' && !$istEigenes) json_error(403, 'Das ist nicht dein Boot');
        $boatName = $boat['boat_name'];
        $seats    = (int)$boat['seats'];

        // gesperrt?
        $st = $fb->prepare("SELECT damage_description FROM boat_damages WHERE boat_id = ? AND is_fixed = 0
                            AND (damage_type IS NULL OR damage_type NOT IN ('Boot voll nutzbar','Boot eingeschränkt nutzbar'))
                            ORDER BY created_at DESC LIMIT 1");
        $st->execute([$boatId]);
        if (($lock = $st->fetchColumn()) !== false) json_error(409, $boatName . ' ist gesperrt: ' . $lock);

        // gerade auf dem Wasser?
        $st = $fb->prepare("SELECT 1 FROM trips WHERE boat_id = ? AND is_completed = 0 LIMIT 1");
        $st->execute([$boatId]);
        if ($st->fetchColumn()) json_error(409, $boatName . ' ist gerade auf dem Wasser');

        // aktuell von jemand anderem reserviert?
        $st = $fb->prepare("SELECT id, member_id, member_name FROM boat_reservations
                            WHERE boat_id = ? AND NOW() BETWEEN reservation_start AND reservation_end LIMIT 1");
        $st->execute([$boatId]);
        $resv = $st->fetch(PDO::FETCH_ASSOC);
        if ($resv && (int)$resv['member_id'] !== $me) {
            json_error(409, $boatName . ' ist gerade reserviert' . ($resv['member_name'] ? ' (' . $resv['member_name'] . ')' : ''));
        }
    }

    // ── Crew ────────────────────────────────────────────────────
    $crew = [];
    foreach (($body['crew'] ?? []) as $c) {
        $name = trim($c['name'] ?? '');
        if ($name === '') continue;
        $crew[] = ['member_id' => !empty($c['member_id']) ? (int)$c['member_id'] : null, 'name' => $name];
    }
    if (!$crew) json_error(400, 'Platz 1 (Fahrer/in) muss belegt sein');
    if (count($crew) > $seats) json_error(400, "$boatName hat nur $seats Sitzplätze");
    $ids = array_filter(array_column($crew, 'member_id'));
    if (count($ids) !== count(array_unique($ids))) json_error(400, 'Eine Person ist doppelt eingetragen');
    if ($ids) {
        // join-group.php prüft das nicht selbst — niemand darf zweimal auf dem Wasser sein
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $st = $fb->prepare("SELECT CONCAT(m.first_name, ' ', m.last_name) FROM trip_crew tc
                            JOIN trips t ON t.id = tc.trip_id JOIN members m ON m.id = tc.member_id
                            WHERE t.is_completed = 0 AND tc.member_id IN ($ph) LIMIT 1");
        $st->execute(array_values($ids));
        if (($wer = $st->fetchColumn()) !== false) json_error(409, $wer . ' ist schon auf dem Wasser');
    }

    // ── Zeiten ──────────────────────────────────────────────────
    $tz    = new DateTimeZone('Europe/Berlin');
    $now   = new DateTime('now', $tz);
    $plan  = null;
    switch ($body['planned_return'] ?? 'open') {
        case '1h':      $plan = (clone $now)->modify('+1 hour');  break;
        case '2h':      $plan = (clone $now)->modify('+2 hours'); break;
        case '3h':      $plan = (clone $now)->modify('+3 hours'); break;
        case 'evening': $plan = (clone $now)->setTime(20, 0);
                        if ($plan <= $now) $plan = (clone $now)->modify('+1 hour');
                        break;
    }

    $fields = [
        'boat_id'    => $boatId,
        'boat_name'  => $boatName,
        'start_date' => $now->format('Y-m-d'),
        'start_time' => $now->format('H:i:s'),
    ];
    // Geplante Rückkehr landet in end_date/end_time (Fahrt bleibt offen → Überfällig-Logik greift)
    if ($plan && !$isTour) {
        $fields['end_date'] = $plan->format('Y-m-d');
        $fields['end_time'] = $plan->format('H:i:s');
    }
    $routeId = (int)($body['route_id'] ?? 0);
    if ($routeId) $fields['route_id'] = $routeId;
    elseif (trim($body['route_custom'] ?? '') !== '') $fields['route_custom'] = mb_substr(trim($body['route_custom']), 0, 255);
    if ($kind === 'foreign' && !$fremdAusBestand) {
        $fields['boat_type_custom']  = mb_substr(trim($body['foreign']['type'] ?? ''), 0, 50) ?: null;
        $fields['boat_seats_custom'] = $seats;
    }
    foreach (array_values($crew) as $i => $c) {
        $fields['crew_' . ($i + 1)] = $c['name'];
        if ($c['member_id']) $fields['crew_' . ($i + 1) . '_id'] = $c['member_id'];
    }

    if ($isJoin) {
        unset($fields['end_date'], $fields['end_time']);
        if ($joinGroup) $fields['trip_group_id'] = $joinGroup;
        else            $fields['join_trip_id']  = $joinTrip;
        $result = fb_post('/api/trips/join-group.php', $fields);
    } elseif ($isTour) {
        $fields['event_type'] = $sessionType;
        $fields['name']       = trim($body['event_name'] ?? '') ?: ($sessionType . ' ' . $now->format('d.m.Y'));
        if ($kind === 'club') $fields['vereinsboot_acknowledged'] = '1';
        $result = fb_post('/api/session-groups/create.php', $fields);
    } else {
        $fields['session_type'] = $sessionType;
        $result = fb_post('/api/trips/create.php', $fields);
    }

    [$code, $resp] = $result;
    if ($code !== 200 || empty($resp['success']) || empty($resp['trip_id'])) {
        fb_forward($result, 'Fahrt konnte nicht gestartet werden');
    }
    $tripId = (int)$resp['trip_id'];

    // ── Nacharbeiten (Fehler hier brechen den Start nicht ab) ──────
    $trackerAssigned = false;
    if (!empty($body['tracker_id'])) {
        [$tc, $tr] = fb_post('/api/tracker/assign.php', [
            'trip_id' => $tripId, 'tracker_id' => (int)$body['tracker_id'], 'member_id' => $me,
        ]);
        $trackerAssigned = $tc === 200 && !empty($tr['success']);
    }
    if (!empty($resv) && (int)$resv['member_id'] === $me) {
        fb_post('/api/reservations/cancel.php', ['reservation_id' => (int)$resv['id'], 'acting_member_id' => $me]);
    }
    fb_invalidate_proxy_cache();

    audit_log('fahrt_starten_app', 'trips', $tripId, ['boat' => $boatName, 'kind' => $kind, 'type' => $sessionType,
                                                      'join' => $isJoin ? ($joinGroup ? "gruppe:$joinGroup" : "fahrt:$joinTrip") : null]);

    json_ok([
        'ok'               => true,
        'trip_id'          => $tripId,
        'boat'             => $boatName,
        'crew'             => array_column($crew, 'name'),
        'started_at'       => $now->format('H:i'),
        'planned_end'      => $plan && !$isJoin ? $plan->format('H:i') : null,
        'joined'           => $isJoin,
        'group_id'         => isset($resp['trip_group_id']) ? (int)$resp['trip_group_id'] : null,
        'tracker_assigned' => $trackerAssigned,
    ]);
} catch (Throwable $e) {
    error_log('[api/fahrt/starten] ' . $e->getMessage());
    json_error(500, 'Fahrt konnte nicht gestartet werden');
}

