<?php
/**
 * Kanuhub App — Wanderfahrt-Etappen-Verwaltung
 *
 * Endpoint laeuft direkt gegen die Beta-Fahrtenbuch-DB (fb_db()). Berechtigung:
 * Crew-Mitgliedschaft an der Tour. KEIN besonderer "Leiter" — jeder Crew darf
 * Etappen-für-alle abschliessen, Tour beenden, Plan korrigieren. Eigene Etappe
 * kann jeder Crew-Teilnehmer korrigieren (nur seinen eigenen Trip).
 *
 * GET  ?action=active       — aktive Tour des eingeloggten Users + Restzeit/-km
 * POST ?action=leg_finish   — Etappe fuer alle abschliessen + neue oeffnen
 * POST ?action=finish_tour  — Tour komplett beenden
 * POST ?action=leg_update   — eigene Etappe korrigieren (Distanz/Strecke/Notiz)
 * POST ?action=plan_update  — planned_distance / end_date der Tour aendern
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();
$action = $_REQUEST['action'] ?? 'active';

// Die App schickt POST-Daten als JSON-Body (Content-Type: application/json).
// PHP befuellt $_POST nur bei form-urlencoded/multipart — daher JSON-Body
// manuell parsen und in $_POST mergen, damit die Handler einheitlich
// $_POST lesen koennen.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ctype = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($ctype, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $json = json_decode($raw, true);
        if (is_array($json)) {
            $_POST = array_merge($_POST, $json);
        }
    }
}

// App-User → member_id im Fahrtenbuch aufloesen (analog auf_fahrt.php)
$mn = $user['membership_no'] ?? null;
if (!$mn) json_error(403, 'Keine Mitgliedsnummer im Profil.');

$fb = fb_db();
$st = $fb->prepare("SELECT id FROM members WHERE membership_no = ? LIMIT 1");
$st->execute([$mn]);
$memberId = (int)$st->fetchColumn();
if (!$memberId) json_error(403, 'Mitglied nicht gefunden.');

try {
    switch ($action) {
        case 'active':           handleActive($fb, $memberId); break;
        case 'leg_finish':       handleLegFinish($fb, $memberId); break;
        case 'finish_tour':      handleFinishTour($fb, $memberId); break;
        case 'leg_update':       handleLegUpdate($fb, $memberId); break;
        case 'plan_update':      handlePlanUpdate($fb, $memberId); break;
        default:                 json_error(400, 'Unbekannte action: ' . $action);
    }
} catch (Throwable $e) {
    error_log('[Kanuhub App wanderfahrt.php action=' . $action . '] ' . $e->getMessage());
    error_log("[" . basename(__FILE__) . "] " . $e->getMessage());
    json_error(500, "Fahrtenbuch momentan nicht erreichbar");
}

// ─────────────────────────────────────────────────────────────────

function handleActive(PDO $fb, int $memberId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET.');

    // Aktive Tour finden in der der User Crew ist. Rennveranstaltungen (Regatta)
    // bleiben zwar offen (beitretbar), gelten aber NICHT als laufende Tour —
    // jeder Trip ist einzeln abgeschlossen, es gibt kein "Etappe/Tour beenden".
    $st = $fb->prepare(
        "SELECT sg.* FROM session_groups sg
         JOIN trips t ON t.session_group_id = sg.id
         JOIN trip_crew tc ON tc.trip_id = t.id
         WHERE sg.is_completed = 0 AND sg.event_type <> 'Regatta' AND tc.member_id = :mid
         ORDER BY sg.start_date DESC, sg.id DESC LIMIT 1"
    );
    $st->execute(['mid' => $memberId]);
    $sg = $st->fetch(PDO::FETCH_ASSOC);
    if (!$sg) {
        json_ok(['active' => false]);
    }

    $groupId = (int)$sg['id'];

    // Nur die EIGENEN Etappen des Users laden (er ist Crew). So bleibt die
    // Liste bei grossen Touren (10 Teilnehmer x 5 Tage = 50 Trips) uebersichtlich.
    $legsStmt = $fb->prepare(
        "SELECT t.*, COALESCE(b.boat_name, t.boat_name) AS boat_display
         FROM trips t
         JOIN trip_crew tc ON tc.trip_id = t.id
         LEFT JOIN boats b ON b.id = t.boat_id
         WHERE t.session_group_id = :sgid AND tc.member_id = :mid
         ORDER BY t.start_date ASC, t.start_time ASC, t.id ASC"
    );
    $legsStmt->execute(['sgid' => $groupId, 'mid' => $memberId]);
    $legs = $legsStmt->fetchAll(PDO::FETCH_ASSOC);

    // Crew pro Trip
    $tripIds = array_column($legs, 'id');
    $crewByTrip = [];
    if (!empty($tripIds)) {
        $ph = implode(',', array_fill(0, count($tripIds), '?'));
        $crewStmt = $fb->prepare(
            "SELECT tc.trip_id, tc.member_id, tc.guest_id, tc.member_name,
                    m.first_name, m.last_name, g.display_name AS guest_display_name
             FROM trip_crew tc
             LEFT JOIN members m ON m.id = tc.member_id
             LEFT JOIN guests g ON g.id = tc.guest_id
             WHERE tc.trip_id IN ($ph)
             ORDER BY tc.trip_id, tc.seat_position"
        );
        $crewStmt->execute($tripIds);
        foreach ($crewStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $crewByTrip[(int)$c['trip_id']][] = $c;
        }
    }

    $totalKm = 0.0;
    foreach ($legs as &$leg) {
        $leg['crew']         = $crewByTrip[(int)$leg['id']] ?? [];
        $leg['is_user_crew'] = false;
        foreach ($leg['crew'] as $c) {
            if ((int)($c['member_id'] ?? 0) === $memberId) { $leg['is_user_crew'] = true; break; }
        }
        $totalKm += (float)$leg['distance'];
    }
    unset($leg);

    // Restzeit / Restkilometer
    $remainingDays = null;
    if (!empty($sg['end_date'])) {
        $today = new DateTime('today');
        $end   = new DateTime($sg['end_date']);
        $remainingDays = (int)$today->diff($end)->format('%r%a');
    }
    $remainingKm  = ($sg['planned_distance'] !== null) ? max(0, (float)$sg['planned_distance'] - $totalKm) : null;
    $overPlanned  = ($sg['planned_distance'] !== null) ? max(0, $totalKm - (float)$sg['planned_distance']) : null;

    json_ok([
        'active'           => true,
        'tour'             => $sg,
        'legs'             => $legs,
        'total_km'         => round($totalKm, 2),
        'leg_count'        => count($legs),
        'remaining_days'   => $remainingDays,
        'remaining_km'     => $remainingKm,
        'over_planned_km'  => $overPlanned,
        'app_user_id'      => $memberId,
    ]);
}

function requireCrewOfTour(PDO $fb, int $memberId, int $groupId): void {
    $st = $fb->prepare(
        "SELECT 1 FROM trip_crew tc
         JOIN trips t ON t.id = tc.trip_id
         WHERE t.session_group_id = :sgid AND tc.member_id = :mid LIMIT 1"
    );
    $st->execute(['sgid' => $groupId, 'mid' => $memberId]);
    if (!$st->fetchColumn()) {
        json_error(403, 'Keine Berechtigung — du bist nicht Crew dieser Tour.');
    }
}

/**
 * Prueft, ob der Zeitraum [startDT, endDT] des Trips $tripId mit einer ANDEREN
 * Etappe ueberlappt, an der mind. ein gemeinsames Crew-Mitglied teilnimmt.
 * Eine Person kann nicht gleichzeitig auf zwei Etappen sein.
 *
 * Wirft via json_error(409), wenn eine Ueberlappung gefunden wird.
 * Wenn start/end nicht beide gesetzt sind, wird nicht geprueft (keine Basis).
 */
function assertNoOverlap(PDO $fb, int $tripId, int $groupId, ?string $startDT, ?string $endDT): void {
    if (!$startDT || !$endDT) return;
    if ($startDT >= $endDT) {
        json_error(400, 'Start muss vor dem Ende liegen.');
    }

    // Crew-Member dieses Trips
    $cm = $fb->prepare("SELECT member_id FROM trip_crew WHERE trip_id = :tid AND member_id IS NOT NULL");
    $cm->execute(['tid' => $tripId]);
    $memberIds = array_map('intval', $cm->fetchAll(PDO::FETCH_COLUMN));
    if (empty($memberIds)) return;

    $ph = implode(',', array_fill(0, count($memberIds), '?'));
    // Andere Trips derselben Tour mit gemeinsamem Member, deren Zeitraum ueberlappt.
    // Ueberlappung: s1 < e2 AND s2 < e1. end_time-NULL → als 23:59:59 behandeln.
    $sql = "SELECT t.id, t.start_date, t.start_time, t.end_date, t.end_time
            FROM trips t
            JOIN trip_crew tc ON tc.trip_id = t.id
            WHERE t.session_group_id = ?
              AND t.id != ?
              AND t.end_date IS NOT NULL
              AND tc.member_id IN ($ph)
              AND CONCAT(t.start_date,' ',COALESCE(t.start_time,'00:00:00')) < ?
              AND ? < CONCAT(t.end_date,' ',COALESCE(t.end_time,'23:59:59'))
            LIMIT 1";
    $params = array_merge([$groupId, $tripId], $memberIds, [$endDT, $startDT]);
    $st = $fb->prepare($sql);
    $st->execute($params);
    $conflict = $st->fetch(PDO::FETCH_ASSOC);
    if ($conflict) {
        $cs = date('d.m.Y H:i', strtotime($conflict['start_date'] . ' ' . ($conflict['start_time'] ?? '00:00')));
        $ce = date('d.m.Y H:i', strtotime($conflict['end_date'] . ' ' . ($conflict['end_time'] ?? '23:59')));
        json_error(409, "Zeitliche Überschneidung mit einer anderen Etappe ($cs – $ce). Eine Person kann nicht gleichzeitig auf zwei Etappen sein.");
    }
}

function handleLegFinish(PDO $fb, int $memberId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST.');
    $groupId  = (int)($_POST['session_group_id'] ?? 0);
    $distance = isset($_POST['distance']) ? (float)$_POST['distance'] : -1;
    if ($groupId <= 0 || $distance < 0) json_error(400, 'session_group_id + distance Pflicht.');

    requireCrewOfTour($fb, $memberId, $groupId);

    $endDate     = $_POST['end_date']     ?: date('Y-m-d');
    $endTime     = $_POST['end_time']     ?: date('H:i:s');
    $routeCustom = $_POST['route_custom'] ?? null;

    // "Etappe abschliessen fuer alle": schliesst ALLE aktuell offenen Trips der
    // Tour (= die aktuelle Etappe, ueber alle Boote/Crew hinweg) mit denselben
    // Daten ab. Mehrere Etappen pro Tag entstehen durch wiederholtes
    // Abschliessen (nach jedem Abschluss oeffnet sich automatisch die naechste).
    // Eine einzelne Etappe individuell korrigieren → action=leg_update.
    $openStmt = $fb->prepare(
        "SELECT id, start_date, start_time FROM trips WHERE session_group_id = :sgid AND is_completed = 0
         ORDER BY start_date ASC, start_time ASC, id ASC"
    );
    $openStmt->execute(['sgid' => $groupId]);
    $openTrips = $openStmt->fetchAll(PDO::FETCH_ASSOC);
    if (empty($openTrips)) json_error(400, 'Keine offene Etappe gefunden.');
    $openTripIds = array_column($openTrips, 'id');

    // Optionale Start-Korrektur (z.B. Etappe ueber Mitternacht: Start gestern Abend)
    $startDate = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
    $startTime = !empty($_POST['start_time']) ? $_POST['start_time'] : null;

    // Ueberlappungs-Pruefung VOR der Transaktion: fuer jeden zu schliessenden
    // Trip den effektiven Zeitraum gegen andere Etappen der gleichen Crew pruefen.
    $endDT = $endDate . ' ' . $endTime;
    foreach ($openTrips as $ot) {
        $effStart = ($startDate ?: $ot['start_date']) . ' ' . ($startTime ?: ($ot['start_time'] ?: '00:00:00'));
        assertNoOverlap($fb, (int)$ot['id'], $groupId, $effStart, $endDT);
    }

    $fb->beginTransaction();
    try {
        $upd = $fb->prepare(
            "UPDATE trips SET end_date = :ed, end_time = :et, distance = :dist,
                              route_custom = COALESCE(:rc, route_custom),
                              start_date = COALESCE(:sd, start_date),
                              start_time = COALESCE(:st, start_time),
                              is_completed = 1
             WHERE id = :tid"
        );
        foreach ($openTripIds as $tid) {
            $upd->execute([
                'ed'   => $endDate,
                'et'   => $endTime,
                'dist' => $distance,
                'rc'   => $routeCustom,
                'sd'   => $startDate,
                'st'   => $startTime,
                'tid'  => (int)$tid,
            ]);
        }

        // Folge-Etappe smart oeffnen: NUR wenn nach dem Schliessen keine andere
        // offene Etappe mehr existiert (= die Tour wuerde sonst ohne offene Fahrt
        // dastehen). Wenn noch eine offen ist (z.B. Nachtrag waehrend die heutige
        // Etappe schon laeuft), oeffnen wir KEINE neue.
        // Mit explizit open_next_leg='0' kann der Aufrufer das Oeffnen unterdruecken
        // (z.B. wenn er gleich danach die Tour beendet).
        $forceNoNext = isset($_POST['open_next_leg']) && ($_POST['open_next_leg'] === '0' || $_POST['open_next_leg'] === 0 || $_POST['open_next_leg'] === false);

        $stillOpen = (int)$fb->query(
            "SELECT COUNT(*) FROM trips WHERE session_group_id = " . (int)$groupId . " AND is_completed = 0"
        )->fetchColumn();

        $openedNext = false;
        if ($stillOpen === 0 && !$forceNoNext) {
            // Fuer JEDES gerade geschlossene Boot eine Folge-Etappe oeffnen
            // (Boot + Crew uebernehmen) — so bleiben alle Boote der Tour aktiv.
            $nextDate = $_POST['next_start_date'] ?? date('Y-m-d', strtotime($endDate . ' +1 day'));
            $nextTime = $_POST['next_start_time'] ?? '08:00:00';
            $orig = $fb->prepare("SELECT boat_id, boat_name, session_type FROM trips WHERE id = :id");
            $ins = $fb->prepare(
                "INSERT INTO trips (boat_id, boat_name, start_date, start_time,
                                    session_type, session_group_id, is_completed)
                 VALUES (:bid, :bname, :sd, :st, :stype, :sgid, 0)"
            );
            $copyCrew = $fb->prepare(
                "INSERT INTO trip_crew (trip_id, seat_position, member_id, guest_id, member_name)
                 SELECT :new_id, seat_position, member_id, guest_id, member_name
                 FROM trip_crew WHERE trip_id = :old_id"
            );
            foreach ($openTripIds as $tplId) {
                $tplId = (int)$tplId;
                $orig->execute(['id' => $tplId]);
                $orow = $orig->fetch(PDO::FETCH_ASSOC);
                $ins->execute([
                    'bid'   => $orow['boat_id'],
                    'bname' => $orow['boat_name'],
                    'sd'    => $nextDate,
                    'st'    => $nextTime,
                    'stype' => $orow['session_type'] ?: 'Wanderfahrt',
                    'sgid'  => $groupId,
                ]);
                $newTripId = (int)$fb->lastInsertId();
                $copyCrew->execute(['new_id' => $newTripId, 'old_id' => $tplId]);
            }
            $openedNext = true;
        }

        $fb->commit();
        json_ok([
            'success'        => true,
            'closed_trip_ids'=> array_map('intval', $openTripIds),
            'opened_next'    => $openedNext,
        ]);
    } catch (Throwable $e) {
        if ($fb->inTransaction()) $fb->rollBack();
        throw $e;
    }
}

function handleFinishTour(PDO $fb, int $memberId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST.');
    $groupId  = (int)($_POST['session_group_id'] ?? 0);
    if ($groupId <= 0) json_error(400, 'session_group_id Pflicht.');

    requireCrewOfTour($fb, $memberId, $groupId);

    $endDate  = $_POST['end_date'] ?: date('Y-m-d');
    $endTime  = $_POST['end_time'] ?: date('H:i:s');
    $distance = (isset($_POST['distance']) && $_POST['distance'] !== '')
        ? (float)str_replace(',', '.', $_POST['distance']) : null;

    // Offene Etappen + Anzahl bereits abgeschlossener Etappen ermitteln.
    $openStmt = $fb->prepare(
        "SELECT id, distance, end_date FROM trips WHERE session_group_id = :sgid AND is_completed = 0"
    );
    $openStmt->execute(['sgid' => $groupId]);
    $open = $openStmt->fetchAll(PDO::FETCH_ASSOC);

    $completedCount = (int)$fb->query(
        "SELECT COUNT(*) FROM trips WHERE session_group_id = " . (int)$groupId . " AND is_completed = 1"
    )->fetchColumn();

    // Eine "leere" Etappe (auto-geoeffneter Platzhalter, nie gefahren) hat weder
    // Distanz noch Ende. Solche werden beim Tour-Ende verworfen statt mit 0 km
    // gespeichert (das verhinderte sonst die 0-km-Geister-Etappe in der Statistik).
    $isEmpty = fn($t) => ($t['distance'] === null || (float)$t['distance'] == 0.0) && empty($t['end_date']);

    // Wenn keine Distanz angegeben ist UND es noch keine abgeschlossene Etappe gibt
    // UND alle offenen Etappen leer sind, gaebe es eine Tour mit 0 km → Distanz erzwingen.
    if ($distance === null && $completedCount === 0) {
        $anyNonEmpty = false;
        foreach ($open as $t) { if (!$isEmpty($t)) { $anyNonEmpty = true; break; } }
        if (!$anyNonEmpty) {
            json_error(400, 'Bitte die gefahrene Distanz angeben, bevor du die Tour beendest.');
        }
    }

    $fb->beginTransaction();
    try {
        $upd = $fb->prepare(
            "UPDATE trips SET end_date = :ed, end_time = :et,
                              distance = COALESCE(:dist, distance),
                              is_completed = 1
             WHERE id = :tid"
        );
        $delCrew = $fb->prepare("DELETE FROM trip_crew WHERE trip_id = :tid");
        $delTrip = $fb->prepare("DELETE FROM trips WHERE id = :tid");

        $closedIds  = [];
        $deletedIds = [];
        foreach ($open as $t) {
            $tid = (int)$t['id'];
            // Leere Platzhalter-Etappe ohne explizite Distanz verwerfen — aber nur,
            // solange noch eine echte (abgeschlossene oder gefuellte) Etappe bleibt.
            if ($distance === null && $isEmpty($t) && $completedCount > 0) {
                $delCrew->execute(['tid' => $tid]);
                $delTrip->execute(['tid' => $tid]);
                $deletedIds[] = $tid;
            } else {
                $upd->execute(['ed' => $endDate, 'et' => $endTime, 'dist' => $distance, 'tid' => $tid]);
                $closedIds[] = $tid;
            }
        }

        // Tour beenden (end_date robust gegen NULL behandeln)
        $fb->prepare(
            "UPDATE session_groups SET is_completed = 1, completed_at = NOW(),
                                       end_date = GREATEST(COALESCE(end_date, :ed), :ed)
             WHERE id = :id"
        )->execute(['ed' => $endDate, 'id' => $groupId]);

        $fb->commit();
        json_ok([
            'success'          => true,
            'closed_trip_ids'  => $closedIds,
            'deleted_trip_ids' => $deletedIds,
        ]);
    } catch (Throwable $e) {
        if ($fb->inTransaction()) $fb->rollBack();
        throw $e;
    }
}

function handleLegUpdate(PDO $fb, int $memberId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST.');
    $tripId = (int)($_POST['trip_id'] ?? 0);
    if ($tripId <= 0) json_error(400, 'trip_id Pflicht.');

    // Berechtigung: User muss Crew dieser konkreten Etappe sein + Trip-Daten holen
    $check = $fb->prepare(
        "SELECT t.session_group_id, t.start_date, t.start_time, t.end_date, t.end_time
         FROM trips t JOIN trip_crew tc ON tc.trip_id = t.id
         WHERE t.id = :tid AND tc.member_id = :mid LIMIT 1"
    );
    $check->execute(['tid' => $tripId, 'mid' => $memberId]);
    $cur = $check->fetch(PDO::FETCH_ASSOC);
    if (!$cur) {
        json_error(403, 'Keine Berechtigung — du bist nicht Crew dieser Etappe.');
    }

    // Effektiven Zeitraum nach Korrektur bestimmen + Ueberlappung pruefen
    $effStartDate = !empty($_POST['start_date']) ? $_POST['start_date'] : $cur['start_date'];
    $effStartTime = !empty($_POST['start_time']) ? $_POST['start_time'] : ($cur['start_time'] ?: '00:00:00');
    $effEndDate   = !empty($_POST['end_date'])   ? $_POST['end_date']   : $cur['end_date'];
    $effEndTime   = !empty($_POST['end_time'])   ? $_POST['end_time']   : ($cur['end_time'] ?: '23:59:59');
    if ($effStartDate && $effEndDate) {
        assertNoOverlap($fb, $tripId, (int)$cur['session_group_id'],
            $effStartDate . ' ' . $effStartTime, $effEndDate . ' ' . $effEndTime);
    }

    $sets   = [];
    $params = ['tid' => $tripId];
    if (isset($_POST['distance']) && $_POST['distance'] !== '') {
        $sets[] = 'distance = :distance';
        $params['distance'] = (float)str_replace(',', '.', $_POST['distance']);
    }
    if (array_key_exists('route_custom', $_POST)) {
        $sets[] = 'route_custom = :route_custom';
        $params['route_custom'] = $_POST['route_custom'] !== '' ? $_POST['route_custom'] : null;
    }
    if (!empty($_POST['start_date'])) { $sets[] = 'start_date = :start_date'; $params['start_date'] = $_POST['start_date']; }
    if (!empty($_POST['start_time'])) { $sets[] = 'start_time = :start_time'; $params['start_time'] = $_POST['start_time']; }
    if (!empty($_POST['end_date'])) { $sets[] = 'end_date = :end_date'; $params['end_date'] = $_POST['end_date']; }
    if (!empty($_POST['end_time'])) { $sets[] = 'end_time = :end_time'; $params['end_time'] = $_POST['end_time']; }
    if (array_key_exists('comments', $_POST)) {
        $sets[] = 'comments = :comments';
        $params['comments'] = $_POST['comments'] !== '' ? $_POST['comments'] : null;
    }

    if (empty($sets)) {
        json_ok(['success' => true, 'message' => 'Keine Aenderung.']);
    }

    $fb->prepare("UPDATE trips SET " . implode(', ', $sets) . " WHERE id = :tid")->execute($params);
    json_ok(['success' => true, 'message' => 'Etappe aktualisiert.']);
}

function handlePlanUpdate(PDO $fb, int $memberId): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST.');
    $groupId = (int)($_POST['session_group_id'] ?? 0);
    if ($groupId <= 0) json_error(400, 'session_group_id Pflicht.');

    requireCrewOfTour($fb, $memberId, $groupId);

    $sets = [];
    $params = ['id' => $groupId];
    if (isset($_POST['planned_distance']) && $_POST['planned_distance'] !== '') {
        $sets[] = 'planned_distance = :planned_distance';
        $params['planned_distance'] = (float)str_replace(',', '.', $_POST['planned_distance']);
    }
    if (!empty($_POST['end_date'])) {
        $sets[] = 'end_date = :end_date';
        $params['end_date'] = $_POST['end_date'];
    }

    if (empty($sets)) json_ok(['success' => true, 'message' => 'Keine Aenderung.']);

    $fb->prepare("UPDATE session_groups SET " . implode(', ', $sets) . " WHERE id = :id")
       ->execute($params);
    json_ok(['success' => true, 'message' => 'Plan aktualisiert.']);
}

