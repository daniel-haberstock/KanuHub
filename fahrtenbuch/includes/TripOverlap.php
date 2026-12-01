<?php
/**
 * TripOverlap — Kollisionspruefung fuer Fahrten (Boot und Person).
 *
 * Fachregel: Ein Boot kann zu einem Zeitpunkt nur auf EINER Fahrt sein, und eine
 * Person kann zu einem Zeitpunkt nur in EINEM Boot sitzen. Beim Nachtrag (und beim
 * normalen Start) muss deshalb geprueft werden, ob sich das neue Zeitfenster mit
 * einer bestehenden Fahrt ueberschneidet.
 *
 * Intervall-Logik (halb offen, [start, end)):
 *   Ueberschneidung  <=>  neuStart < altEnde  UND  neuEnde > altStart
 * Damit kollidieren direkt aneinander grenzende Fahrten (09:00–10:00 und
 * 10:00–11:00) NICHT.
 *
 * Offene Enden:
 *   - Bestehende Fahrt ohne end_date/end_time = "noch auf dem Wasser", aber nur
 *     fuer eine plausible Dauer (OPEN_CAP_*). Danach gilt sie als verwaist und
 *     blockiert nicht mehr — sonst sperrt eine einmal vergessene Fahrt Boot und
 *     Crew auf Dauer.
 *   - Neue Fahrt ohne Ende: Live-Start -> effektives Ende = JETZT.
 *     Nachtrag / abgeschlossene Fahrt (`is_closed`) -> nur der Startpunkt, denn
 *     eine nachgetragene Fahrt laeuft nicht bis jetzt weiter.
 *   - Nur end_date ohne end_time -> Tagesende (die Angabe wird nicht verworfen).
 *
 * Geprueft wird immer ueber beide Tabellenpaare (trips/trip_crew und
 * trailer_trips/trailer_trip_crew), weil eine Person nicht gleichzeitig im Boot
 * und mit dem Anhaenger unterwegs sein kann.
 *
 * Aufruf-Pattern (api/trips/create.php, vor dem INSERT):
 *   $conflicts = TripOverlap::find($db, [
 *       'start_date' => $startDate, 'start_time' => $startTime,
 *       'end_date'   => $endDate,   'end_time'   => $endTime,
 *       'boat_id'    => $boatId,    'boat_name'  => $boatName,
 *       'crew'       => $crew,          // [['member_id'=>..,'guest_id'=>..,'name'=>..], ...]
 *       'is_closed'  => $isBacklog,     // Nachtrag/abgeschlossen (kein Live-Start)
 *       'exclude_trip_id' => null,      // beim Bearbeiten: eigene Fahrt-ID
 *       'exclude_is_trailer' => false,
 *   ]);
 *   if ($conflicts) {
 *       jsonResponse(['success' => false,
 *                     'message'   => TripOverlap::message($conflicts),
 *                     'conflicts' => $conflicts], 409);
 *   }
 */

require_once __DIR__ . '/GuestRegistry.php';

final class TripOverlap
{
    /** Wie lange eine Fahrt ohne Ende als "laeuft noch" gilt (Stunden). */
    private const OPEN_CAP_NORMAL_H   = 48;
    private const OPEN_CAP_MULTIDAY_H = 504;   // 21 Tage, fuer Wanderfahrt/Regatta/Trainingslager


    /**
     * Sucht alle Kollisionen fuer das uebergebene Zeitfenster.
     *
     * @param array $opts siehe Klassen-Doc
     * @return array Liste von Konflikten:
     *               ['type' => 'boat'|'person', 'subject' => string, 'trip_id' => int,
     *                'is_trailer' => bool, 'boat_name' => string,
     *                'start' => 'Y-m-d H:i:s', 'end' => 'Y-m-d H:i:s'|null]
     */
    public static function find(PDO $db, array $opts): array
    {
        $start = self::combine($opts['start_date'] ?? null, $opts['start_time'] ?? null);
        if ($start === null) {
            return []; // ohne Startzeitpunkt greift bereits die Pflichtfeld-Validierung
        }
        // Nur end_date ohne end_time: Tagesende statt "kein Ende" — sonst wuerde
        // die Angabe verworfen und das Fenster faelschlich bis JETZT reichen.
        $endDate = trim((string)($opts['end_date'] ?? ''));
        $endTime = trim((string)($opts['end_time'] ?? ''));
        if ($endDate !== '' && $endTime === '') {
            $endTime = '23:59:59';
        }
        $end = self::combine($endDate, $endTime);

        $now = date('Y-m-d H:i:s');

        if ($end !== null) {
            $endEff = $end;
        } elseif (!empty($opts['is_closed'])) {
            // Nachtrag / abgeschlossene Fahrt ohne Ende: Dauer unbekannt. Das
            // Fenster NICHT bis jetzt aufziehen — ein Nachtrag von vor Monaten
            // wuerde sonst mit allem kollidieren, was seither passiert ist.
            // Nur der Startpunkt zaehlt.
            $endEff = $start;
        } else {
            // Live-Start ohne Ende -> laeuft noch, also bis jetzt.
            $endEff = max($start, $now);
        }

        if ($endEff <= $start) {
            $endEff = $start; // Null-Intervall: nur exakte Ueberdeckung des Startpunkts
        }

        $excludeId      = !empty($opts['exclude_trip_id']) ? (int)$opts['exclude_trip_id'] : null;
        $excludeTrailer = !empty($opts['exclude_is_trailer']);

        $conflicts = [];

        // ── 1) Boot ────────────────────────────────────────────────
        $boatId   = !empty($opts['boat_id']) ? (int)$opts['boat_id'] : null;
        $boatName = trim((string)($opts['boat_name'] ?? ''));

        if ($boatId || $boatName !== '') {
            foreach (['trips' => false, 'trailer_trips' => true] as $table => $isTrailer) {
                $where  = $boatId ? 't.boat_id = :boat_id' : 't.boat_name = :boat_name';
                $params = $boatId ? ['boat_id' => $boatId] : ['boat_name' => $boatName];

                $rows = self::query($db, $table, null, $where, $params, $start, $endEff,
                                    ($excludeId !== null && $excludeTrailer === $isTrailer) ? $excludeId : null);

                foreach ($rows as $r) {
                    $conflicts[] = self::conflict('boat', $boatName !== '' ? $boatName : ('Boot #' . $boatId), $r, $isTrailer);
                }
            }
        }

        // ── 2) Personen ────────────────────────────────────────────
        foreach (($opts['crew'] ?? []) as $person) {
            $memberId = !empty($person['member_id']) ? (int)$person['member_id'] : null;
            $guestId  = !empty($person['guest_id'])  ? (int)$person['guest_id']  : null;
            $name     = trim((string)($person['name'] ?? ''));

            if (!$memberId && !$guestId && $name === '') {
                continue;
            }

            if ($memberId) {
                $where  = 'c.member_id = :member_id';
                $params = ['member_id' => $memberId];

                // Altlast aus den XML-Importen: rund 2100 Crew-Zeilen haben
                // weder member_id noch guest_id, nur member_name — die Migration
                // 2026-04_fix_trip_crew_member_ids konnte nur Zeilen mit
                // Mitgliedsnummer in der Klammer nachpflegen. Der ID-Vergleich
                // findet sie nicht, deshalb zusaetzlich Namensabgleich gegen die
                // members-Zeile: EXAKT und nur in beiden Reihenfolgen, damit
                // nicht halbe Familien aufeinander matchen. Umlaut-/ß-Varianten
                // deckt die Collation utf8mb4_unicode_ci ab.
                $variants = self::memberNameVariants($db, $memberId);
                if ($variants) {
                    $ph = [];
                    foreach ($variants as $i => $v) {
                        $ph[]              = ":nm$i";
                        $params["nm$i"]    = $v;
                    }
                    $where = '(' . $where
                           . ' OR (c.member_id IS NULL AND c.guest_id IS NULL'
                           . ' AND TRIM(c.member_name) IN (' . implode(', ', $ph) . ')))';
                }
            } elseif ($guestId) {
                $where  = 'c.guest_id = :guest_id';
                $params = ['guest_id' => $guestId];
            } else {
                // Freitext-Crew ohne member_id/guest_id: Vergleich ueber Kleinschreibung
                // und ohne Mitgliedsnummer-Suffix. Umlaut- und ß-Varianten
                // ("Lenhart-Höß" vs. "Lenhart-Höss") deckt die Spalten-Collation
                // utf8mb4_unicode_ci ab, NICHT dieser Code. Transliterationen wie
                // "Müller"/"Mueller" werden hier bewusst nicht zusammengefuehrt —
                // dafuer waere GuestRegistry::normalizeName() noetig, das sich in SQL
                // nicht verlaesslich nachbilden laesst.
                $where  = 'c.member_name IS NOT NULL AND LOWER(TRIM(c.member_name)) = :crew_name';
                $params = ['crew_name' => mb_strtolower(trim(preg_replace('/\s*\(\d+\)\s*$/', '', $name)))];
            }

            foreach (['trips' => false, 'trailer_trips' => true] as $table => $isTrailer) {
                $crewTable = $isTrailer ? 'trailer_trip_crew' : 'trip_crew';

                $rows = self::query($db, $table, $crewTable, $where, $params, $start, $endEff,
                                    ($excludeId !== null && $excludeTrailer === $isTrailer) ? $excludeId : null);

                // Anzeigename ohne Mitgliedsnummer-Suffix — "(1153)" gehoert
                // nicht in eine Meldung fuer den Nutzer.
                $display = trim(preg_replace('/\s*\(\d+\)\s*$/', '', $name));
                if ($display === '') {
                    $display = 'Mitglied #' . $memberId;
                }

                foreach ($rows as $r) {
                    $conflicts[] = self::conflict('person', $display, $r, $isTrailer);
                }
            }
        }

        return $conflicts;
    }

    /**
     * Baut eine kurze deutsche Fehlermeldung aus den Konflikten.
     * Beispiel: «Überschneidung: Aerius II 01.09. 10:00–12:30, Marianne Zwick seit 10:00 (offen)»
     */
    public static function message(array $conflicts): string
    {
        $parts = [];
        foreach ($conflicts as $c) {
            $parts[] = $c['subject'] . ' ' . self::formatRange($c['start'], $c['end']);
        }
        // Duplikate (z. B. Boot- und Personenkonflikt auf derselben Fahrt) zusammenfassen
        $parts = array_values(array_unique($parts));

        return 'Überschneidung: ' . implode(', ', $parts);
    }

    // ── intern ──────────────────────────────────────────────────────

    /**
     * Fuehrt die Ueberschneidungs-Abfrage auf einem Tabellenpaar aus.
     * $crewTable = null -> reine Boot-Abfrage ohne Join.
     */
    private static function query(PDO $db, string $tripTable, ?string $crewTable,
                                  string $where, array $params,
                                  string $start, string $endEff, ?int $excludeId): array
    {
        $join = $crewTable ? "INNER JOIN $crewTable c ON c.trip_id = t.id" : '';

        // Effektives Ende der BESTEHENDEN Fahrt.
        //
        // Offenes Ende heisst "noch auf dem Wasser" — angesetzt mit einer
        // plausiblen Dauer ab Start, NICHT bis JETZT:
        //   * bis JETZT waere die Fahrt am Zeitpunkt "jetzt" exklusiv, und ein
        //     Live-Start (Fenster = Punkt auf jetzt) wuerde an der eigenen
        //     laufenden Fahrt vorbeilaufen — genau der Fall, der blockieren muss.
        //   * ausserdem wuerde eine einmal vergessene Fahrt Boot und Crew
        //     dauerhaft sperren (der close-stale-tours-Job laeuft auf dem Server
        //     noch nicht). Jenseits der Deckelung gilt sie als verwaist.
        // Mehrtaegige Fahrtarten bekommen ein groesseres Fenster.
        // Wichtig: nur eine Fahrt mit is_completed = 0 laeuft wirklich noch.
        // Ist sie abgeschlossen, aber ohne Endzeitstempel, ist die Dauer
        // unbekannt — dann zaehlt nur der Startpunkt, nicht ein offenes
        // Intervall. Ohne diese Bedingung meldete die Pruefung Fahrten als
        // "(offen)", die /admin/ghost-trips.php zu Recht nicht listet.
        $existEnd = "IF(t.end_date IS NULL OR t.end_time IS NULL,
                        IF(t.is_completed = 0,
                           DATE_ADD(TIMESTAMP(t.start_date, t.start_time),
                             INTERVAL IF(t.session_type IN ('Wanderfahrt','Regatta','Trainingslager'),
                                         " . self::OPEN_CAP_MULTIDAY_H . ",
                                         " . self::OPEN_CAP_NORMAL_H . ") HOUR),
                           TIMESTAMP(t.start_date, t.start_time)),
                        TIMESTAMP(t.end_date, t.end_time))";

        $sql = "
            SELECT DISTINCT t.id, t.boat_name, t.end_date, t.end_time,
                   TIMESTAMP(t.start_date, t.start_time) AS start_dt,
                   -- NULL bedeutet in der Meldung offen. Das gilt nur fuer
                   -- wirklich laufende Fahrten; abgeschlossene ohne Endzeit
                   -- werden auf ihren Startpunkt abgebildet.
                   IF(t.end_date IS NULL OR t.end_time IS NULL,
                      IF(t.is_completed = 0, NULL, TIMESTAMP(t.start_date, t.start_time)),
                      TIMESTAMP(t.end_date, t.end_time))  AS end_dt
            FROM $tripTable t
            $join
            WHERE ($where)
              AND TIMESTAMP(t.start_date, t.start_time) < :new_end
              AND $existEnd > :new_start
        ";
        $params['new_start'] = $start;
        $params['new_end']   = $endEff;

        if ($excludeId !== null) {
            $sql .= ' AND t.id <> :exclude_id';
            $params['exclude_id'] = $excludeId;
        }

        $sql .= ' ORDER BY start_dt LIMIT 5';

        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Namensvarianten eines Mitglieds fuer den Abgleich mit Alt-Crew-Zeilen.
     * Bewusst nur "Vorname Nachname" und "Nachname Vorname" — kein Teilstring,
     * keine Initialen. Ergebnis wird pro Aufruf gecacht.
     *
     * @return string[]
     */
    private static function memberNameVariants(PDO $db, int $memberId): array
    {
        static $cache = [];
        if (isset($cache[$memberId])) {
            return $cache[$memberId];
        }

        $stmt = $db->prepare('SELECT first_name, last_name FROM members WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $memberId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);

        $variants = [];
        if ($m) {
            $f = trim(preg_replace('/\s+/u', ' ', (string)$m['first_name']));
            $l = trim(preg_replace('/\s+/u', ' ', (string)$m['last_name']));
            if ($f !== '' && $l !== '') {
                $variants = array_values(array_unique(["$f $l", "$l $f"]));
            }
        }

        return $cache[$memberId] = $variants;
    }

    private static function conflict(string $type, string $subject, array $row, bool $isTrailer): array
    {
        return [
            'type'       => $type,
            'subject'    => $subject,
            'trip_id'    => (int)$row['id'],
            'is_trailer' => $isTrailer,
            'boat_name'  => (string)($row['boat_name'] ?? ''),
            'start'      => $row['start_dt'],
            'end'        => $row['end_dt'],
        ];
    }

    private static function combine(?string $date, ?string $time): ?string
    {
        $date = trim((string)$date);
        $time = trim((string)$time);
        if ($date === '' || $time === '') {
            return null;
        }
        if (strlen($time) === 5) {
            $time .= ':00';
        }
        $ts = strtotime($date . ' ' . $time);
        return $ts === false ? null : date('Y-m-d H:i:s', $ts);
    }

    /**
     * Datum kurz — aber mit Jahr, sobald es nicht das laufende ist. Ohne das
     * sieht eine Altfahrt aus wie ein Termin in wenigen Wochen.
     */
    private static function day(int $ts, bool $forceYear = false): string
    {
        return ($forceYear || date('Y', $ts) !== date('Y'))
            ? date('d.m.Y', $ts)
            : date('d.m.', $ts);
    }

    private static function formatRange(string $start, ?string $end): string
    {
        $s = strtotime($start);
        if ($end === null) {
            return 'seit ' . self::day($s) . ' ' . date('H:i', $s) . ' (offen)';
        }
        $e = strtotime($end);

        // Liegen Start und Ende in verschiedenen Jahren, MUSS das Jahr an beiden
        // stehen — sonst liest sich "03.10.2025 08:56–05.10. 17:00" wie zwei Tage,
        // obwohl die Fahrt ueber ein Jahr laeuft (genau so eine kaputte Zeile hat
        // die Diagnose zweimal in die Irre gefuehrt).
        $spansYears = date('Y', $s) !== date('Y', $e);

        if (date('Y-m-d', $s) === date('Y-m-d', $e)) {
            return sprintf('%s %s–%s', self::day($s), date('H:i', $s), date('H:i', $e));
        }
        return sprintf('%s %s–%s %s',
            self::day($s, $spansYears), date('H:i', $s),
            self::day($e, $spansYears), date('H:i', $e));
    }
}
