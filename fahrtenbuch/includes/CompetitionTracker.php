<?php
/**
 * CompetitionTracker — Wettkampf-Ergebnisse zu Regatta-Trips erfassen
 * und auswerten.
 *
 * Datenmodell: Pro Trip max. ein `competition_results`-Eintrag (UNIQUE auf trip_id).
 * Wer am gleichen Tag in 2 Disziplinen startet, hat 2 Trips → 2 Ergebnisse.
 * Wer im K4-Team antritt, hat 1 Crew → 1 gemeinsames Ergebnis (alle Crew-
 * Mitglieder teilen sich Platzierung + Zeit).
 *
 * Aufruf:
 *   CompetitionTracker::recordResult($tripId, $data, $db);
 *   $results = CompetitionTracker::getMemberResults($memberId, 2026, $db);
 *   $best    = CompetitionTracker::getMemberBestTimes($memberId, $db);
 *   $top     = CompetitionTracker::getClubTopResults(2026, 20, $db);
 */

final class CompetitionTracker
{
    /**
     * Speichert oder aktualisiert das Ergebnis eines Regatta-Trips.
     * Erwartet:
     *   discipline (Pflicht)
     *   optional: session_group_id, boat_class, age_class, placement,
     *             participants_total, race_time_seconds, notes
     *
     * Returns die competition_results.id
     */
    public static function recordResult(int $tripId, array $data, PDO $db): int
    {
        if ($tripId <= 0) {
            throw new InvalidArgumentException('Ungueltige trip_id.');
        }
        $discipline = trim((string)($data['discipline'] ?? ''));
        if ($discipline === '') {
            throw new InvalidArgumentException('discipline ist Pflicht.');
        }

        // Leere Felder (leerer String aus dem Formular) sind OPTIONAL → null,
        // damit sie NICHT als 0 interpretiert werden und faelschlich die
        // "muss >= 1"-Pruefung ausloesen.
        $placement   = (isset($data['placement'])          && $data['placement']          !== '') ? (int)$data['placement']          : null;
        $participants= (isset($data['participants_total']) && $data['participants_total'] !== '') ? (int)$data['participants_total'] : null;
        $time        = (isset($data['race_time_seconds'])  && $data['race_time_seconds']  !== '') ? (int)$data['race_time_seconds']  : null;

        if ($placement !== null && $placement < 1) {
            throw new InvalidArgumentException('Die Platzierung muss mindestens 1 sein (z. B. 1 für den ersten Platz).');
        }
        if ($participants !== null && $participants < 1) {
            throw new InvalidArgumentException('Das Teilnehmerfeld muss mindestens 1 sein – oder lass das Feld einfach leer.');
        }
        if ($placement !== null && $participants !== null && $placement > $participants) {
            throw new InvalidArgumentException('Die Platzierung kann nicht größer sein als das Teilnehmerfeld.');
        }
        if ($time !== null && $time < 0) {
            throw new InvalidArgumentException('Die Renn-Zeit ist ungültig.');
        }

        // session_group_id: explizit gesetzt ODER vom Trip uebernehmen
        $sgid = !empty($data['session_group_id']) ? (int)$data['session_group_id'] : null;
        if ($sgid === null) {
            $stmt = $db->prepare("SELECT session_group_id FROM trips WHERE id = :id");
            $stmt->execute(['id' => $tripId]);
            $val = $stmt->fetchColumn();
            $sgid = $val ? (int)$val : null;
        }

        $stmt = $db->prepare(
            "INSERT INTO competition_results
             (trip_id, session_group_id, discipline, boat_class, age_class,
              placement, participants_total, race_time_seconds, notes)
             VALUES
             (:tid, :sgid, :disc, :bclass, :aclass, :place, :parts, :time, :notes)
             ON DUPLICATE KEY UPDATE
                id                = LAST_INSERT_ID(id),
                session_group_id  = VALUES(session_group_id),
                discipline        = VALUES(discipline),
                boat_class        = VALUES(boat_class),
                age_class         = VALUES(age_class),
                placement         = VALUES(placement),
                participants_total= VALUES(participants_total),
                race_time_seconds = VALUES(race_time_seconds),
                notes             = VALUES(notes)"
        );
        $stmt->execute([
            'tid'    => $tripId,
            'sgid'   => $sgid,
            'disc'   => $discipline,
            'bclass' => $data['boat_class'] ?: null,
            'aclass' => $data['age_class']  ?: null,
            'place'  => $placement,
            'parts'  => $participants,
            'time'   => $time,
            'notes'  => $data['notes'] ?: null,
        ]);
        return (int)$db->lastInsertId();
    }

    public static function getResultsForTrip(int $tripId, PDO $db): ?array
    {
        $stmt = $db->prepare("SELECT * FROM competition_results WHERE trip_id = :id");
        $stmt->execute(['id' => $tripId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Alle Wettkampf-Teilnahmen eines Mitglieds (chronologisch absteigend).
     * Optional auf eine Saison eingeschraenkt (Jahr).
     */
    public static function getMemberResults(int $memberId, ?int $season, PDO $db): array
    {
        $params = ['mid' => $memberId];
        $whereSeason = '';
        if ($season) {
            $whereSeason = ' AND YEAR(t.start_date) = :year';
            $params['year'] = $season;
        }

        $stmt = $db->prepare(
            "SELECT cr.*, t.start_date, t.boat_name,
                    sg.name AS event_name, sg.location AS event_location
             FROM competition_results cr
             JOIN trips t ON t.id = cr.trip_id
             JOIN trip_crew tc ON tc.trip_id = t.id
             LEFT JOIN session_groups sg ON sg.id = cr.session_group_id
             WHERE tc.member_id = :mid $whereSeason
             ORDER BY t.start_date DESC, cr.id DESC"
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Bestzeiten pro Disziplin + Bootsklasse (lifetime).
     * Returns [['discipline', 'boat_class', 'best_time_seconds', 'trip_id', 'start_date'], ...]
     */
    public static function getMemberBestTimes(int $memberId, PDO $db): array
    {
        $stmt = $db->prepare(
            "SELECT cr.discipline, cr.boat_class,
                    MIN(cr.race_time_seconds) AS best_time_seconds,
                    (
                        SELECT cr2.trip_id
                        FROM competition_results cr2
                        JOIN trip_crew tc2 ON tc2.trip_id = cr2.trip_id
                        WHERE tc2.member_id = :mid_inner
                          AND cr2.discipline = cr.discipline
                          AND IFNULL(cr2.boat_class,'') = IFNULL(cr.boat_class,'')
                          AND cr2.race_time_seconds = MIN(cr.race_time_seconds)
                        ORDER BY cr2.id ASC LIMIT 1
                    ) AS best_trip_id
             FROM competition_results cr
             JOIN trip_crew tc ON tc.trip_id = cr.trip_id
             WHERE tc.member_id = :mid AND cr.race_time_seconds IS NOT NULL
             GROUP BY cr.discipline, cr.boat_class
             ORDER BY cr.discipline, cr.boat_class"
        );
        $stmt->execute(['mid' => $memberId, 'mid_inner' => $memberId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Top-Platzierungen einer Saison (placement <= 3) fuer Vereins-Bestenliste.
     */
    public static function getClubTopResults(int $season, int $limit, PDO $db): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $db->prepare(
            "SELECT cr.id, cr.trip_id, cr.discipline, cr.boat_class, cr.placement,
                    cr.participants_total, cr.race_time_seconds,
                    t.start_date, t.boat_name,
                    sg.name AS event_name, sg.location AS event_location
             FROM competition_results cr
             JOIN trips t ON t.id = cr.trip_id
             LEFT JOIN session_groups sg ON sg.id = cr.session_group_id
             WHERE YEAR(t.start_date) = :year
               AND cr.placement IS NOT NULL
               AND cr.placement <= 3
             ORDER BY cr.placement ASC, t.start_date DESC
             LIMIT $limit"
        );
        $stmt->execute(['year' => $season]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Crew jeweils anhaengen
        if (!empty($rows)) {
            $tripIds = array_unique(array_column($rows, 'trip_id'));
            $ph = implode(',', array_fill(0, count($tripIds), '?'));
            $crewStmt = $db->prepare(
                "SELECT tc.trip_id, tc.member_id, tc.guest_id, tc.member_name,
                        m.first_name, m.last_name, g.display_name AS guest_display_name
                 FROM trip_crew tc
                 LEFT JOIN members m ON m.id = tc.member_id
                 LEFT JOIN guests g ON g.id = tc.guest_id
                 WHERE tc.trip_id IN ($ph)
                 ORDER BY tc.trip_id, tc.seat_position"
            );
            $crewStmt->execute($tripIds);
            $crewByTrip = [];
            foreach ($crewStmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
                $crewByTrip[(int)$c['trip_id']][] = $c;
            }
            foreach ($rows as &$r) {
                $r['crew'] = $crewByTrip[(int)$r['trip_id']] ?? [];
            }
            unset($r);
        }
        return $rows;
    }

    // ── HH:MM:SS-Hilfsfunktionen ─────────────────────────────────────

    public static function secondsToHms(?int $sec): string
    {
        if ($sec === null || $sec < 0) return '';
        $h = intdiv($sec, 3600);
        $m = intdiv($sec % 3600, 60);
        $s = $sec % 60;
        return sprintf('%02d:%02d:%02d', $h, $m, $s);
    }

    public static function hmsToSeconds(string $hms): ?int
    {
        $hms = trim($hms);
        if ($hms === '') return null;
        $parts = explode(':', $hms);
        if (count($parts) === 3) {
            [$h, $m, $s] = array_map('intval', $parts);
        } elseif (count($parts) === 2) {
            [$h, $m, $s] = [0, (int)$parts[0], (int)$parts[1]];
        } else {
            return null;
        }
        if ($m < 0 || $m > 59 || $s < 0 || $s > 59 || $h < 0) return null;
        return $h * 3600 + $m * 60 + $s;
    }
}
