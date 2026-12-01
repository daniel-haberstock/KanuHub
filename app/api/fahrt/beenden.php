<?php
/**
 * POST JSON: Laufende Fahrt aus der App beenden.
 *
 * Beenden darf, wer in der Crew sitzt oder in derselben gemeinsamen Ausfahrt
 * (trip_groups) unterwegs ist (fb_darf_fahrt_beenden). Vergessene Fahrten
 * anderer beendet man am Terminal im Bootshaus.
 * Delegiert an Fahrtenbuch api/trips/end.php (Badges, Gäste, Tracker,
 * Veranstaltungs-Abschluss bleiben dort).
 *
 * { trip_id, distance_km, end_time?: 'HH:MM', route_id?, route_custom?,
 *   experiences?: [keys], notes?, comments? (Alias für notes),
 *   group_trip_ids?: [int]  — weitere Boote derselben Ausfahrt mit gleichen Werten beenden }
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';
require_once __DIR__ . '/../../api/lib/fahrt_helpers.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$tid  = (int)($body['trip_id'] ?? 0);
if (!$tid) json_error(400, 'trip_id erforderlich');

$km = (float)str_replace(',', '.', (string)($body['distance_km'] ?? '0'));
if ($km <= 0)  json_error(400, 'Bitte die gefahrenen Kilometer angeben');
if ($km > 500) json_error(400, 'Distanz unplausibel');

const ERLEBNIS_KEYS = ['alles-super', 'wind', 'wellen', 'sonnenbrand', 'regen', 'gekentert',
                       'stechmuecke', 'nebel', 'gegenwind', 'neue-strecke', 'sehr-anstrengend'];

try {
    $fb = fb_db();
    $st = $fb->prepare("SELECT t.id, t.is_completed, t.start_date, t.start_time, t.route_id, t.route_custom, t.trip_group_id,
                               (SELECT GROUP_CONCAT(tc.member_id) FROM trip_crew tc WHERE tc.trip_id = t.id) AS crew_ids
                        FROM trips t WHERE t.id = ?");
    $st->execute([$tid]);
    $trip = $st->fetch(PDO::FETCH_ASSOC);
    if (!$trip) json_error(404, 'Fahrt nicht gefunden');
    if ((int)$trip['is_completed'] === 1) json_error(409, 'Fahrt ist bereits beendet');
    $me = (int)fb_member_id();
    if (!$me || !fb_darf_fahrt_beenden($fb, $tid, $me)) {
        json_error(403, 'Du kannst nur deine eigene Fahrt oder Boote deiner Ausfahrt beenden');
    }

    // Mitbeenden: nur offene Boote derselben Ausfahrt
    $gruppenIds = [];
    $wunsch = array_values(array_unique(array_filter(array_map('intval', (array)($body['group_trip_ids'] ?? [])))));
    if ($wunsch && $trip['trip_group_id']) {
        $ph = implode(',', array_fill(0, count($wunsch), '?'));
        $st = $fb->prepare("SELECT id FROM trips WHERE id IN ($ph) AND id <> ? AND trip_group_id = ? AND is_completed = 0");
        $st->execute([...$wunsch, $tid, (int)$trip['trip_group_id']]);
        $gruppenIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    // Endzeit: Standard jetzt; nicht vor dem Start und nicht in der Zukunft
    $tz    = new DateTimeZone('Europe/Berlin');
    $now   = new DateTime('now', $tz);
    $start = new DateTime($trip['start_date'] . ' ' . $trip['start_time'], $tz);
    $end   = clone $now;
    if (!empty($body['end_time']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $body['end_time'])) {
        [$h, $m] = array_map('intval', explode(':', $body['end_time']));
        $end = (clone $now)->setTime($h, $m);
        // Mehrtägige Fahrt / nach Mitternacht: Endzeit am Vortag
        if ($end > (clone $now)->modify('+5 minutes')) $end->modify('-1 day');
    }
    // Endzeit kommt minutengenau (HH:MM), Start mit Sekunden → Beenden in derselben Minute zulassen
    if ($end < $start && $start->getTimestamp() - $end->getTimestamp() < 60) $end = clone $start;
    if ($end < $start) json_error(400, 'Die Endzeit liegt vor dem Start (' . $start->format('d.m. H:i') . ')');

    $fields = [
        'trip_id'      => $tid,
        'source_table' => 'trips',
        'end_date'     => $end->format('Y-m-d'),
        'end_time'     => $end->format('H:i:s'),
        'distance'     => number_format($km, 2, '.', ''),
    ];
    // Strecke: aus Eingabe, sonst die beim Start gewählte beibehalten (end.php überschreibt sonst mit leer)
    $routeId = (int)($body['route_id'] ?? 0);
    $routeCustom = trim($body['route_custom'] ?? '');
    if ($routeId) {
        $fields['route_id'] = $routeId;
    } elseif ($routeCustom !== '') {
        $fields['route_custom'] = mb_substr($routeCustom, 0, 255);
    } else {
        if ($trip['route_id'])     $fields['route_id']     = (int)$trip['route_id'];
        if ($trip['route_custom']) $fields['route_custom'] = $trip['route_custom'];
    }
    $exp = array_values(array_intersect((array)($body['experiences'] ?? []), ERLEBNIS_KEYS));
    if ($exp) $fields['trip_experiences'] = $exp;
    $notes = trim($body['notes'] ?? ($body['comments'] ?? ''));
    if ($notes !== '') $fields['trip_notes'] = mb_substr($notes, 0, 2000);

    if ($gruppenIds) $fields['group_end_trip_ids'] = $gruppenIds;   // Sammelbeendigung in end.php
    $result = fb_post('/api/trips/end.php', $fields);
    [$code, $resp] = $result;
    if ($code !== 200 || empty($resp['success'])) fb_forward($result, 'Fahrt konnte nicht beendet werden');

    // Was die Sammelbeendigung nicht erwischt hat (z.B. älteres end.php), einzeln nachziehen
    $mitBeendet = 0;
    if ($gruppenIds) {
        $ph = implode(',', array_fill(0, count($gruppenIds), '?'));
        $st = $fb->prepare("SELECT id FROM trips WHERE id IN ($ph) AND is_completed = 0");
        $st->execute($gruppenIds);
        $offen = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        foreach ($offen as $gid) {
            $gf = $fields;
            unset($gf['group_end_trip_ids'], $gf['trip_notes']);
            $gf['trip_id'] = $gid;
            [$gc, $gr] = fb_post('/api/trips/end.php', $gf);
            if ($gc !== 200 || empty($gr['success'])) error_log("[api/fahrt/beenden] Gruppen-Trip #$gid: " . ($gr['message'] ?? $gc));
        }
        $st->execute($gruppenIds);
        $mitBeendet = count($gruppenIds) - count($st->fetchAll(PDO::FETCH_COLUMN));
    }

    $crewIds = array_map('intval', array_filter(explode(',', (string)$trip['crew_ids'])));
    audit_log('fahrt_beenden_app', 'trips', $tid, [
        'distance'    => $km,
        'by'          => $me,
        'crew_member' => in_array($me, $crewIds, true),
        'mit_beendet' => $gruppenIds,
    ]);
    fb_invalidate_proxy_cache();

    json_ok([
        'ok'                  => true,
        'message'             => $resp['message'] ?? 'Fahrt beendet',
        'group_ended'         => $mitBeendet,
        'new_badges_count'    => (int)($resp['new_badges_count'] ?? 0),
        'boat_note_end'       => $resp['boat_note_end'] ?? '',
        'has_tracker_session' => !empty($resp['has_tracker_session']),
    ]);
} catch (Throwable $e) {
    error_log('[api/fahrt/beenden] ' . $e->getMessage());
    json_error(500, 'Fahrt konnte nicht beendet werden');
}

