<?php
/**
 * SessionGroupManager — Wanderfahrten, Regatten und Trainingslager als Container
 * mit mehreren Etappen-Trips. Ein `session_groups`-Eintrag klammert N
 * `trips`-Eintraege (Etappen), die per `session_group_id` verknuepft sind.
 *
 * Lifecycle:
 *   1. startTour(): legt session_group + ersten Trip (Tag 1, offen) an
 *   2. addLeg(): schliesst aktuell offenen Trip ab, oeffnet naechsten Trip
 *   3. finishTour(): schliesst letzten offenen Trip + session_group als completed
 *
 * Aufruf durch:
 *   - api/session-groups/create.php (startTour)
 *   - api/session-groups/leg-add.php (addLeg)
 *   - api/session-groups/finish.php (finishTour)
 *
 * Crew-Vererbung: addLeg() uebernimmt automatisch die Crew aus der vorherigen
 * Etappe, sofern der Aufrufer nichts anderes uebergibt.
 */

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/GuestRegistry.php';

final class SessionGroupManager
{
    public const EVENT_TYPES = ['Wanderfahrt', 'Regatta', 'Trainingslager', 'Anderes'];

    /**
     * Karenzzeit in Tagen nach dem geplanten Enddatum, bevor eine noch offene
     * Veranstaltung als "ueberfaellig" gilt (Cron + Admin-Warnung).
     */
    public const STALE_GRACE_DAYS = 3;

    /**
     * Startet eine neue Tour. Legt session_groups + ersten offenen Trip an,
     * inkl. Crew. Erwartet:
     *   name, event_type, start_date, start_time
     *   boat_id|boat_name, mind. crew_1
     *   optional: end_date (geplant), location, organizer, planned_distance, description, website_url, route_id, route_custom, vereinsboot_acknowledged
     *   crew_1, crew_1_id, crew_2, ... bis crew_10
     *
     * Returns ['session_group_id' => int, 'trip_id' => int]
     */
    public static function startTour(array $data, PDO $db): array
    {
        $name        = trim($data['name'] ?? '');
        $eventType   = $data['event_type'] ?? 'Wanderfahrt';
        $startDate   = $data['start_date'] ?? null;
        $startTime   = $data['start_time'] ?? null;
        $endDate     = $data['end_date']   ?? null;
        $boatId      = !empty($data['boat_id']) ? (int)$data['boat_id'] : null;
        $boatName    = $data['boat_name']  ?? null;
        $location    = $data['location']   ?? null;
        $organizer   = $data['organizer']  ?? null;
        $description = $data['description'] ?? null;
        $websiteUrl  = $data['website_url'] ?? null;
        $plannedDist = !empty($data['planned_distance']) ? (float)$data['planned_distance'] : null;
        $routeId     = !empty($data['route_id']) ? (int)$data['route_id'] : null;
        $routeCustom = $data['route_custom'] ?? null;
        $ack         = !empty($data['vereinsboot_acknowledged']);

        if ($name === '')       throw new InvalidArgumentException('Veranstaltungsname (name) ist erforderlich.');
        if (!in_array($eventType, self::EVENT_TYPES, true)) {
            throw new InvalidArgumentException('Ungueltiger event_type.');
        }
        if (!$startDate || !$startTime) throw new InvalidArgumentException('Start-Datum und -Uhrzeit erforderlich.');
        if (!$boatName) throw new InvalidArgumentException('Boot erforderlich.');

        // Vereinsboot-Check: falls Bootname mit CLUB_BOAT_PREFIX startet, muss
        // der Vorstand-Hinweis bestaetigt sein.
        if (isClubBoat($boatName) && !$ack) {
            throw new RuntimeException('Bei Vereinsbooten muss die Uebernachtausleihe mit dem Vorstand bestaetigt werden.');
        }

        // Crew-Daten extrahieren
        $crewRows = self::extractCrewFromInput($data);
        if (empty($crewRows)) {
            throw new InvalidArgumentException('Mindestens ein Crew-Mitglied erforderlich.');
        }

        // initialer creator: erstes Crew-Mitglied mit member_id
        $creatorMemberId = null;
        foreach ($crewRows as $r) {
            $rid = resolveCrewMemberId($r['id'], $r['name'], $db);
            if ($rid) { $creatorMemberId = $rid; break; }
        }

        $endDateSafe = $endDate ?: $startDate;

        // Rennveranstaltungen (event_type=Regatta) — zwei Faelle:
        //  • LIVE gestartet (kein Backlog): genau wie eine Wanderfahrt — Trip UND
        //    Veranstaltung bleiben OFFEN. Weitere Starter koennen per "anschliessen"
        //    beitreten. Platzierung/Klasse/Zeit/km traegt JEDER beim Beenden seines
        //    eigenen Trips ein (kein "einer beendet fuer alle").
        //  • NACHGETRAGEN (Backlog): alles auf einmal — Trip wird sofort
        //    abgeschlossen UND die Veranstaltung geschlossen (keine offene Gruppe).
        //    Das Ergebnis erfasst das Frontend direkt im Ergebnis-Modal.
        $isRace          = ($eventType === 'Regatta');
        $isBacklog       = !empty($data['is_backlog']) && $data['is_backlog'] !== '0';
        $tripCompleteNow = ($isRace && $isBacklog);
        $groupCompleteNow= ($isRace && $isBacklog);
        $endTimeSafe = !empty($data['end_time']) ? $data['end_time'] : $startTime;

        $db->beginTransaction();
        try {
            // 1) session_group anlegen
            $sgStmt = $db->prepare(
                "INSERT INTO session_groups
                 (name, event_type, route, organizer, location, start_date, end_date,
                  description, website_url, planned_distance, created_by_member_id,
                  initial_boat_id, vereinsboot_acknowledged, is_completed, completed_at)
                 VALUES
                 (:name, :etype, :route, :organizer, :location, :sd, :ed,
                  :descr, :url, :pdist, :creator, :boat, :ack, :done, :doneat)"
            );
            $sgStmt->execute([
                'name'      => $name,
                'etype'     => $eventType,
                'route'     => $routeCustom,
                'organizer' => $organizer,
                'location'  => $location,
                'sd'        => $startDate,
                'ed'        => $endDateSafe,
                'descr'     => $description,
                'url'       => $websiteUrl,
                'pdist'     => $plannedDist,
                'creator'   => $creatorMemberId,
                'boat'      => $boatId,
                'ack'       => $ack ? 1 : 0,
                // Live: offen (beitretbar). Nachgetragenes Rennen: sofort geschlossen.
                'done'      => $groupCompleteNow ? 1 : 0,
                'doneat'    => $groupCompleteNow ? date('Y-m-d H:i:s') : null,
            ]);
            $sessionGroupId = (int)$db->lastInsertId();

            // 2) Trip anlegen — bei Rennveranstaltung sofort abgeschlossen
            //    (Ende = Start), sonst offene Etappe 1.
            $tripStmt = $db->prepare(
                "INSERT INTO trips
                 (boat_id, boat_name, start_date, start_time, end_date, end_time, route_id, route_custom,
                  session_type, session_group_id, is_completed)
                 VALUES
                 (:bid, :bname, :sd, :st, :ed, :et, :rid, :rc, :stype, :sgid, :done)"
            );
            // session_type matched event_type fuer einfache Statistik-Filterung
            $sessionType = $eventType === 'Wanderfahrt' ? 'Wanderfahrt'
                : ($eventType === 'Regatta' ? 'Regatta'
                : ($eventType === 'Trainingslager' ? 'Trainingslager' : 'Tour'));

            $tripStmt->execute([
                'bid'   => $boatId,
                'bname' => $boatName,
                'sd'    => $startDate,
                'st'    => $startTime,
                'ed'    => $tripCompleteNow ? $startDate : null,
                'et'    => $tripCompleteNow ? $endTimeSafe : null,
                'rid'   => $routeId,
                'rc'    => $routeCustom,
                'stype' => $sessionType,
                'sgid'  => $sessionGroupId,
                'done'  => $tripCompleteNow ? 1 : 0,
            ]);
            $tripId = (int)$db->lastInsertId();

            // 3) Crew
            self::insertCrew($tripId, $crewRows, $db);

            $db->commit();
            return [
                'session_group_id' => $sessionGroupId,
                'trip_id'          => $tripId,
                'completed'        => $tripCompleteNow,
                'event_type'       => $eventType,
            ];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Tritt einer bestehenden Tour bei: legt einen neuen Trip in der
     * existierenden session_group an, mit eigenem Boot + Crew. Event-Daten
     * (Name, Ort, Typ) werden NICHT veraendert — sie gehoeren der Tour.
     *
     * $data erwartet: boat_id|boat_name, start_date, start_time, crew_N
     *                 optional: vereinsboot_acknowledged
     *
     * Returns ['session_group_id' => int, 'trip_id' => int]
     */
    public static function joinTour(int $groupId, array $data, PDO $db): array
    {
        if ($groupId <= 0) {
            throw new InvalidArgumentException('Ungueltige session_group_id.');
        }

        $sg = $db->prepare("SELECT * FROM session_groups WHERE id = :id");
        $sg->execute(['id' => $groupId]);
        $tour = $sg->fetch(PDO::FETCH_ASSOC);
        if (!$tour) {
            throw new InvalidArgumentException('Tour nicht gefunden.');
        }
        if ((int)$tour['is_completed'] === 1) {
            throw new RuntimeException('Tour ist bereits abgeschlossen, kein Anschluss moeglich.');
        }

        $boatId    = !empty($data['boat_id']) ? (int)$data['boat_id'] : null;
        $boatName  = $data['boat_name'] ?? null;
        $startDate = $data['start_date'] ?? null;
        $startTime = $data['start_time'] ?? null;

        // boat_name aus boat_id nachladen, falls nur die ID uebergeben wurde
        if (!$boatName && $boatId) {
            $bs = $db->prepare("SELECT boat_name FROM boats WHERE id = :id");
            $bs->execute(['id' => $boatId]);
            $boatName = $bs->fetchColumn() ?: null;
        }

        if (!$boatName)               throw new InvalidArgumentException('Boot erforderlich.');
        if (!$startDate || !$startTime) throw new InvalidArgumentException('Start-Datum und -Uhrzeit erforderlich.');

        // Hinweis: Beim Anschluss KEINE Vereinsboot-Acknowledgement-Pflicht.
        // Die Uebernacht-Ausleihe ist von der Tour-Anlage (startTour) bereits
        // geklaert; der Anschliessende hat dieselbe Verantwortung wie jeder
        // andere Crew-Teilnehmer.

        $crewRows = self::extractCrewFromInput($data);
        if (empty($crewRows)) {
            throw new InvalidArgumentException('Mindestens ein Crew-Mitglied erforderlich.');
        }

        // session_type aus dem event_type der Tour ableiten — gleicher Mapper wie startTour
        $eventType = $tour['event_type'] ?? 'Wanderfahrt';
        $sessionType = $eventType === 'Wanderfahrt' ? 'Wanderfahrt'
            : ($eventType === 'Regatta' ? 'Regatta'
            : ($eventType === 'Trainingslager' ? 'Trainingslager' : 'Tour'));

        // Strecke + Start-Zeit aus letzter offener Etappe vererben — Anschluss =
        // gemeinsame Etappe. Original-Werte haben Vorrang vor Client-Werten.
        $inheritedRouteId = null;
        $inheritedRouteCustom = null;
        $inheritedStartDate = null;
        $inheritedStartTime = null;
        $refStmt = $db->prepare(
            "SELECT route_id, route_custom, start_date, start_time FROM trips
             WHERE session_group_id = :sgid AND is_completed = 0
             ORDER BY start_date DESC, start_time DESC, id DESC
             LIMIT 1"
        );
        $refStmt->execute(['sgid' => $groupId]);
        $ref = $refStmt->fetch(PDO::FETCH_ASSOC);
        if ($ref) {
            $inheritedRouteId     = $ref['route_id']     ?: null;
            $inheritedRouteCustom = $ref['route_custom'] ?: null;
            $inheritedStartDate   = $ref['start_date']   ?: null;
            $inheritedStartTime   = $ref['start_time']   ?: null;
        }
        $routeId     = $inheritedRouteId     ?: (!empty($data['route_id']) ? (int)$data['route_id'] : null);
        $routeCustom = $inheritedRouteCustom ?: ($data['route_custom'] ?? null);
        $startDate   = $inheritedStartDate   ?: $startDate;
        $startTime   = $inheritedStartTime   ?: $startTime;

        // Anschluss an ein LAUFENDES Rennen (offene Veranstaltung): der eigene Trip
        // bleibt OFFEN und wird einzeln beendet. Platzierung/Klasse/Zeit/km traegt
        // der Anschliessende beim Beenden SEINES Trips ein — kein Sofort-Abschluss,
        // kein gemeinsames Beenden. (Nachgetragene Rennen sind geschlossen und somit
        // nicht beitretbar.)
        $isRace = ($eventType === 'Regatta');

        $db->beginTransaction();
        try {
            $tripStmt = $db->prepare(
                "INSERT INTO trips
                 (boat_id, boat_name, start_date, start_time, route_id, route_custom,
                  session_type, session_group_id, is_completed)
                 VALUES
                 (:bid, :bname, :sd, :st, :rid, :rc, :stype, :sgid, 0)"
            );
            $tripStmt->execute([
                'bid'   => $boatId,
                'bname' => $boatName,
                'sd'    => $startDate,
                'st'    => $startTime,
                'rid'   => $routeId,
                'rc'    => $routeCustom,
                'stype' => $sessionType,
                'sgid'  => $groupId,
            ]);
            $tripId = (int)$db->lastInsertId();

            self::insertCrew($tripId, $crewRows, $db);

            $db->commit();
            return ['session_group_id' => $groupId, 'trip_id' => $tripId, 'completed' => false, 'event_type' => $eventType];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Findet die aktive (nicht abgeschlossene) Tour, an der das Mitglied
     * als Crew teilnimmt. Mehrere parallele Touren waeren ungewoehnlich —
     * wir liefern die juengste.
     */
    public static function getActiveTourForMember(int $memberId, PDO $db): ?array
    {
        // Rennveranstaltungen (Regatta) gelten nie als "aktive Tour" — sie werden
        // sofort abgeschlossen. Damit verschwindet auch eine evtl. alte, haengende
        // Regatta aus der "Aktive ..."-Karte im Mitgliederbereich.
        $stmt = $db->prepare(
            "SELECT sg.*
             FROM session_groups sg
             JOIN trips t ON t.session_group_id = sg.id
             JOIN trip_crew tc ON tc.trip_id = t.id
             WHERE sg.is_completed = 0
               AND sg.event_type <> 'Regatta'
               AND tc.member_id = :mid
             ORDER BY sg.start_date DESC, sg.id DESC
             LIMIT 1"
        );
        $stmt->execute(['mid' => $memberId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Gibt alle Etappen (Trips) einer Tour zurueck, sortiert nach Datum/Zeit.
     */
    public static function getTourLegs(int $groupId, PDO $db): array
    {
        $stmt = $db->prepare(
            "SELECT t.*, b.boat_name AS boat_name_from_dict
             FROM trips t
             LEFT JOIN boats b ON b.id = t.boat_id
             WHERE t.session_group_id = :sgid
             ORDER BY t.start_date ASC, t.start_time ASC, t.id ASC"
        );
        $stmt->execute(['sgid' => $groupId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Komplettes Tour-Detail (session_group + alle Etappen + Crew).
     */
    public static function getTour(int $groupId, PDO $db): ?array
    {
        $sgStmt = $db->prepare("SELECT * FROM session_groups WHERE id = :id");
        $sgStmt->execute(['id' => $groupId]);
        $sg = $sgStmt->fetch(PDO::FETCH_ASSOC);
        if (!$sg) return null;

        $legs = self::getTourLegs($groupId, $db);
        $tripIds = array_column($legs, 'id');

        // Crew aller Etappen — Mitglieder + Gaeste
        $crewByTrip = [];
        if (!empty($tripIds)) {
            $ph = implode(',', array_fill(0, count($tripIds), '?'));
            $crewStmt = $db->prepare(
                "SELECT tc.trip_id, tc.seat_position, tc.member_id, tc.guest_id, tc.member_name,
                        m.first_name, m.last_name, g.display_name AS guest_display_name
                 FROM trip_crew tc
                 LEFT JOIN members m ON m.id = tc.member_id
                 LEFT JOIN guests g ON g.id = tc.guest_id
                 WHERE tc.trip_id IN ($ph)
                 ORDER BY tc.trip_id, tc.seat_position"
            );
            $crewStmt->execute($tripIds);
            foreach ($crewStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $tid = (int)$c['trip_id'];
                $crewByTrip[$tid][] = $c;
            }
        }

        $totalKm = 0;
        foreach ($legs as &$leg) {
            $leg['crew']  = $crewByTrip[(int)$leg['id']] ?? [];
            $totalKm += (float)$leg['distance'];
        }
        unset($leg);

        $sg['legs']     = $legs;
        $sg['total_km'] = round($totalKm, 2);
        $sg['leg_count']= count($legs);

        return $sg;
    }

    /**
     * Schliesst die aktuell offene Etappe ab und oeffnet eine neue (mit Crew-
     * und Boots-Uebernahme aus der vorigen Etappe).
     *
     * $endData fuer alte Etappe: end_date, end_time, distance, route_id|route_custom (optional)
     * $newStartData fuer neue Etappe: start_date, start_time (sonst NOW), optional neues Boot
     */
    public static function addLeg(int $groupId, array $endData, array $newStartData, PDO $db): int
    {
        $endDate     = $endData['end_date']     ?? date('Y-m-d');
        $endTime     = $endData['end_time']     ?? date('H:i:s');
        $distance    = isset($endData['distance']) ? (float)$endData['distance'] : null;
        $routeCustom = $endData['route_custom'] ?? null;
        $routeId     = !empty($endData['route_id']) ? (int)$endData['route_id'] : null;

        if ($distance === null || $distance < 0) {
            throw new InvalidArgumentException('Distanz der abzuschliessenden Etappe erforderlich.');
        }

        $db->beginTransaction();
        try {
            // 1) aktuell offene Etappe finden
            $openStmt = $db->prepare(
                "SELECT * FROM trips
                 WHERE session_group_id = :sgid AND is_completed = 0
                 ORDER BY start_date ASC, start_time ASC, id ASC
                 LIMIT 1 FOR UPDATE"
            );
            $openStmt->execute(['sgid' => $groupId]);
            $openTrip = $openStmt->fetch(PDO::FETCH_ASSOC);
            if (!$openTrip) {
                throw new RuntimeException('Keine offene Etappe in dieser Tour gefunden.');
            }

            // 2) offene Etappe abschliessen
            $updStmt = $db->prepare(
                "UPDATE trips
                 SET end_date = :ed, end_time = :et, distance = :dist,
                     route_id = COALESCE(:rid, route_id),
                     route_custom = COALESCE(:rc, route_custom),
                     is_completed = 1
                 WHERE id = :id"
            );
            $updStmt->execute([
                'ed'   => $endDate,
                'et'   => $endTime,
                'dist' => $distance,
                'rid'  => $routeId,
                'rc'   => $routeCustom,
                'id'   => $openTrip['id'],
            ]);

            // Gast-Stats fortschreiben
            self::propagateGuestStats((int)$openTrip['id'], $distance, $db);

            // 3) Crew der vorigen Etappe holen (fuer Vererbung)
            $crewStmt = $db->prepare(
                "SELECT seat_position, member_id, guest_id, member_name
                 FROM trip_crew
                 WHERE trip_id = :tid
                 ORDER BY seat_position"
            );
            $crewStmt->execute(['tid' => $openTrip['id']]);
            $prevCrew = $crewStmt->fetchAll(PDO::FETCH_ASSOC);

            // 4) neue Etappe anlegen
            $newStartDate = $newStartData['start_date'] ?? $endDate;
            $newStartTime = $newStartData['start_time'] ?? date('H:i:s');
            if (!empty($newStartData['boat_id'])) {
                $newBoatId = (int)$newStartData['boat_id'];
            } elseif (!empty($openTrip['boat_id'])) {
                $newBoatId = (int)$openTrip['boat_id'];
            } else {
                $newBoatId = null;
            }
            $newBoatName  = $newStartData['boat_name']  ?? $openTrip['boat_name'];

            $newTripStmt = $db->prepare(
                "INSERT INTO trips
                 (boat_id, boat_name, start_date, start_time, session_type,
                  session_group_id, is_completed)
                 VALUES
                 (:bid, :bname, :sd, :st, :stype, :sgid, 0)"
            );
            $newTripStmt->execute([
                'bid'   => $newBoatId,
                'bname' => $newBoatName,
                'sd'    => $newStartDate,
                'st'    => $newStartTime,
                'stype' => $openTrip['session_type'] ?: 'Wanderfahrt',
                'sgid'  => $groupId,
            ]);
            $newTripId = (int)$db->lastInsertId();

            // 5) Crew uebernehmen
            $copyStmt = $db->prepare(
                "INSERT INTO trip_crew (trip_id, seat_position, member_id, guest_id, member_name)
                 VALUES (:tid, :sp, :mid, :gid, :mname)"
            );
            foreach ($prevCrew as $c) {
                $copyStmt->execute([
                    'tid'   => $newTripId,
                    'sp'    => $c['seat_position'],
                    'mid'   => $c['member_id'],
                    'gid'   => $c['guest_id'],
                    'mname' => $c['member_name'],
                ]);
            }

            $db->commit();
            return $newTripId;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Korrigiert eine einzelne (eigene) Etappe — App-User darf nur Trips
     * aendern, in denen er selbst als Crew steht.
     *
     * $appUserId = die member_id des aufrufenden App-Users
     * $data: distance, route_custom, route_id, end_date, end_time, comments (jeweils optional)
     *
     * Wirft RuntimeException wenn der User nicht Crew des Trips ist.
     */
    public static function updateLeg(int $tripId, int $appUserId, array $data, PDO $db): void
    {
        if ($tripId <= 0 || $appUserId <= 0) {
            throw new InvalidArgumentException('tripId und appUserId erforderlich.');
        }

        // Berechtigung: ist der User Crew dieser Etappe?
        $check = $db->prepare(
            "SELECT 1 FROM trip_crew WHERE trip_id = :tid AND member_id = :mid LIMIT 1"
        );
        $check->execute(['tid' => $tripId, 'mid' => $appUserId]);
        if (!$check->fetchColumn()) {
            throw new RuntimeException('Du bist nicht Crew dieser Etappe — keine Berechtigung zur Korrektur.');
        }

        // Welche Felder akzeptieren wir? Pragmatisch: distance, route, end_date/time, comments.
        // Nur Werte uebernehmen, die der Client explizit setzt.
        $sets = [];
        $params = ['tid' => $tripId];
        if (isset($data['distance']) && $data['distance'] !== '') {
            $sets[] = 'distance = :distance';
            $params['distance'] = (float)$data['distance'];
        }
        if (array_key_exists('route_id', $data)) {
            $sets[] = 'route_id = :route_id';
            $params['route_id'] = !empty($data['route_id']) ? (int)$data['route_id'] : null;
        }
        if (array_key_exists('route_custom', $data)) {
            $sets[] = 'route_custom = :route_custom';
            $params['route_custom'] = $data['route_custom'] !== '' ? $data['route_custom'] : null;
        }
        if (!empty($data['end_date'])) {
            $sets[] = 'end_date = :end_date';
            $params['end_date'] = $data['end_date'];
        }
        if (!empty($data['end_time'])) {
            $sets[] = 'end_time = :end_time';
            $params['end_time'] = $data['end_time'];
        }
        if (array_key_exists('comments', $data)) {
            $sets[] = 'comments = :comments';
            $params['comments'] = $data['comments'] !== '' ? $data['comments'] : null;
        }

        if (empty($sets)) {
            return; // keine Aenderung
        }

        $sql = "UPDATE trips SET " . implode(', ', $sets) . " WHERE id = :tid";
        $db->prepare($sql)->execute($params);

        // Gast-Stats nicht hier anfassen — die werden erst beim Trip-Abschluss
        // (is_completed=1) gesetzt, nicht bei Etappen-Korrekturen.
    }

    /**
     * Prueft ob ein Mitglied an mindestens einer Etappe der Tour als Crew teilnimmt.
     * Berechtigungs-Check fuer "Etappe fuer alle abschliessen" und "Tour beenden".
     */
    public static function isCrewOfTour(int $appUserId, int $groupId, PDO $db): bool
    {
        $stmt = $db->prepare(
            "SELECT 1 FROM trip_crew tc
             JOIN trips t ON t.id = tc.trip_id
             WHERE t.session_group_id = :sgid AND tc.member_id = :mid
             LIMIT 1"
        );
        $stmt->execute(['sgid' => $groupId, 'mid' => $appUserId]);
        return (bool)$stmt->fetchColumn();
    }

    /**
     * Schliesst die Tour endgueltig ab: letzte offene Etappe wird beendet,
     * session_group bekommt is_completed=1.
     */
    public static function finishTour(int $groupId, array $endData, PDO $db): void
    {
        $endDate     = $endData['end_date']     ?? date('Y-m-d');
        $endTime     = $endData['end_time']     ?? date('H:i:s');
        $distance    = isset($endData['distance']) ? (float)$endData['distance'] : null;
        $routeCustom = $endData['route_custom'] ?? null;
        $routeId     = !empty($endData['route_id']) ? (int)$endData['route_id'] : null;

        if ($distance === null || $distance < 0) {
            throw new InvalidArgumentException('Distanz der letzten Etappe erforderlich.');
        }

        $db->beginTransaction();
        try {
            // letzte offene Etappe schliessen (falls vorhanden)
            $openStmt = $db->prepare(
                "SELECT id FROM trips
                 WHERE session_group_id = :sgid AND is_completed = 0
                 ORDER BY start_date ASC, start_time ASC, id ASC
                 LIMIT 1 FOR UPDATE"
            );
            $openStmt->execute(['sgid' => $groupId]);
            $openTripId = $openStmt->fetchColumn();

            if ($openTripId) {
                $updStmt = $db->prepare(
                    "UPDATE trips
                     SET end_date = :ed, end_time = :et, distance = :dist,
                         route_id = COALESCE(:rid, route_id),
                         route_custom = COALESCE(:rc, route_custom),
                         is_completed = 1
                     WHERE id = :id"
                );
                $updStmt->execute([
                    'ed' => $endDate, 'et' => $endTime, 'dist' => $distance,
                    'rid' => $routeId, 'rc' => $routeCustom, 'id' => $openTripId,
                ]);

                self::propagateGuestStats((int)$openTripId, $distance, $db);
            }

            // Tour selbst beenden
            $db->prepare(
                "UPDATE session_groups
                 SET is_completed = 1, completed_at = NOW(),
                     end_date = GREATEST(end_date, :ed)
                 WHERE id = :id"
            )->execute(['ed' => $endDate, 'id' => $groupId]);

            $db->commit();
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /**
     * Schliesst eine Veranstaltung automatisch, wenn sich der letzte Teilnehmer
     * abgemeldet hat — also keine offene Etappe mehr existiert.
     *
     * Zusaetzliche Bedingung (ausser bei $ignoreEndDate): das geplante Enddatum
     * muss erreicht sein. Sonst wuerde eine mehrtaegige Wanderfahrt schon am
     * Abend von Tag 1 geschlossen, wenn alle Teilnehmer ihre Etappe einzeln
     * beenden statt ueber addLeg() weiterzumachen.
     *
     * $ignoreEndDate = true nutzen fuer:
     *   - Rennveranstaltungen (Regatta), die nie ein "Tour beenden" haben
     *   - den Aufraeum-Cron, der das Datum bereits selbst geprueft hat
     *
     * Returns true, wenn die Veranstaltung dabei geschlossen wurde.
     */
    public static function autoCompleteIfFinished(int $groupId, PDO $db, bool $ignoreEndDate = false): bool
    {
        if ($groupId <= 0) return false;

        $sgStmt = $db->prepare(
            "SELECT id, name, event_type, start_date, end_date, is_completed
             FROM session_groups WHERE id = :id"
        );
        $sgStmt->execute(['id' => $groupId]);
        $sg = $sgStmt->fetch(PDO::FETCH_ASSOC);

        if (!$sg || (int)$sg['is_completed'] === 1) {
            return false;
        }

        // Noch jemand unterwegs? Dann bleibt die Veranstaltung offen.
        $openStmt = $db->prepare(
            "SELECT COUNT(*) FROM trips WHERE session_group_id = :id AND is_completed = 0"
        );
        $openStmt->execute(['id' => $groupId]);
        if ((int)$openStmt->fetchColumn() > 0) {
            return false;
        }

        // Ohne Etappen gibt es nichts abzuschliessen — eine frisch angelegte,
        // noch leere Veranstaltung darf der Cron nicht wegraeumen.
        $legStmt = $db->prepare("SELECT COUNT(*) FROM trips WHERE session_group_id = :id");
        $legStmt->execute(['id' => $groupId]);
        if ((int)$legStmt->fetchColumn() === 0) {
            return false;
        }

        if (!$ignoreEndDate) {
            $plannedEnd = $sg['end_date'] ?: $sg['start_date'];
            if ($plannedEnd && $plannedEnd > date('Y-m-d')) {
                return false; // laeuft planmaessig noch — naechste Etappe moeglich
            }
        }

        // Enddatum auf das tatsaechlich letzte Etappenende nachziehen, damit die
        // Veranstaltung nicht mit einem Datum in der Zukunft geschlossen wird.
        $lastStmt = $db->prepare(
            "SELECT MAX(COALESCE(end_date, start_date)) FROM trips WHERE session_group_id = :id"
        );
        $lastStmt->execute(['id' => $groupId]);
        $lastLegDate = $lastStmt->fetchColumn() ?: null;

        $db->prepare(
            "UPDATE session_groups
             SET is_completed = 1,
                 completed_at = NOW(),
                 end_date = COALESCE(:lastleg, end_date)
             WHERE id = :id AND is_completed = 0"
        )->execute([
            'lastleg' => $lastLegDate,
            'id'      => $groupId,
        ]);

        error_log(sprintf(
            '[SessionGroupManager] Veranstaltung #%d "%s" (%s) automatisch abgeschlossen — letzte offene Etappe beendet.',
            $groupId,
            (string)$sg['name'],
            (string)$sg['event_type']
        ));

        return true;
    }

    /**
     * Liefert alle offenen Veranstaltungen, deren geplantes Enddatum mehr als
     * $graceDays zurueckliegt — inkl. Anzahl noch offener Etappen.
     *
     * Genutzt vom Aufraeum-Cron (admin/close-stale-tours.php) und der
     * Admin-Warnung in admin/session-groups.php.
     */
    public static function findStaleTours(PDO $db, ?int $graceDays = null): array
    {
        // Bewusst als Integer interpoliert statt als Platzhalter: MySQL erlaubt in
        // "INTERVAL ? DAY" je nach Prepare-Modus keinen Parameter. Der Wert kommt
        // aus einer Klassenkonstante bzw. wird hier hart zu int gecastet.
        $graceDays = max(0, (int)($graceDays ?? self::STALE_GRACE_DAYS));

        $stmt = $db->prepare(
            "SELECT sg.id, sg.name, sg.event_type, sg.start_date, sg.end_date,
                    COALESCE(sg.end_date, sg.start_date) AS effective_end,
                    (SELECT COUNT(*) FROM trips WHERE session_group_id = sg.id) AS leg_count,
                    (SELECT COUNT(*) FROM trips WHERE session_group_id = sg.id AND is_completed = 0) AS open_leg_count
             FROM session_groups sg
             WHERE sg.is_completed = 0
               AND COALESCE(sg.end_date, sg.start_date) < DATE_SUB(CURDATE(), INTERVAL $graceDays DAY)
             ORDER BY effective_end ASC, sg.id ASC"
        );
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['leg_count']      = (int)$r['leg_count'];
            $r['open_leg_count'] = (int)$r['open_leg_count'];
            $r['days_overdue']   = (int)floor((time() - strtotime($r['effective_end'])) / 86400);
        }
        unset($r);

        return $rows;
    }

    /**
     * Mappt POST-style Crew-Eingaben (crew_1, crew_1_id, ...) auf Array.
     * Erwartet entweder bereits ein Array `crew` mit Objekten {name, id}
     * oder das klassische POST-Format mit crew_N / crew_N_id.
     */
    private static function extractCrewFromInput(array $data): array
    {
        if (isset($data['crew']) && is_array($data['crew'])) {
            $rows = [];
            foreach ($data['crew'] as $c) {
                $name = trim((string)($c['name'] ?? ''));
                if ($name !== '') {
                    $rows[] = ['name' => $name, 'id' => $c['id'] ?? null];
                }
            }
            return $rows;
        }
        $rows = [];
        $i = 1;
        while (isset($data['crew_' . $i])) {
            $name = trim((string)$data['crew_' . $i]);
            if ($name !== '') {
                $rows[] = ['name' => $name, 'id' => $data['crew_' . $i . '_id'] ?? null];
            }
            $i++;
        }
        return $rows;
    }

    /**
     * Schreibt eine Crew-Liste in trip_crew, inkl. GuestRegistry fuer Externe.
     */
    private static function insertCrew(int $tripId, array $crewRows, PDO $db): void
    {
        $stmt = $db->prepare(
            "INSERT INTO trip_crew (trip_id, seat_position, member_id, guest_id, member_name)
             VALUES (:tid, :sp, :mid, :gid, :mname)"
        );
        $seat = 1;
        foreach ($crewRows as $row) {
            $name = $row['name'] ?? '';
            if ($name === '') continue;
            $resolvedId = resolveCrewMemberId($row['id'] ?? null, $name, $db);
            $guestId = null;
            if (!$resolvedId) {
                try {
                    $guestId = GuestRegistry::findOrCreate($name, $db);
                } catch (\Throwable $e) {
                    error_log('[SessionGroupManager] GuestRegistry Fehler: ' . $e->getMessage());
                }
            }
            $stmt->execute([
                'tid'   => $tripId,
                'sp'    => $seat,
                'mid'   => $resolvedId,
                'gid'   => $guestId,
                'mname' => $resolvedId ? null : $name,
            ]);
            $seat++;
        }
    }

    /**
     * Schreibt fuer alle guest_id-Crew-Eintraege eines abgeschlossenen Trips
     * den trip_count + total_km in `guests` fort.
     */
    private static function propagateGuestStats(int $tripId, float $distance, PDO $db): void
    {
        $stmt = $db->prepare(
            "SELECT guest_id FROM trip_crew WHERE trip_id = :tid AND guest_id IS NOT NULL"
        );
        $stmt->execute(['tid' => $tripId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $gid) {
            try {
                GuestRegistry::incrementTripStats((int)$gid, $distance, $db);
            } catch (\Throwable $e) {
                error_log('[SessionGroupManager] propagateGuestStats Fehler: ' . $e->getMessage());
            }
        }
    }
}
