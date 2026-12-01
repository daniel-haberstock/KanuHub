<?php
/**
 * GuestRegistry — Verwaltung externer Crew-Mitglieder ohne Mitglieds-ID.
 *
 * Externe Personen, die nur als Freitext in trip_crew.member_name auftauchen,
 * werden hier in der Tabelle `guests` zentralisiert. Wiedererkennung erfolgt
 * ueber normalized_name (lowercase, Umlaute aufgeloest, Whitespace normalisiert),
 * sodass "Max Mueller", "max  müller " und "Max Müller" denselben Eintrag treffen.
 *
 * Aufruf-Pattern (in api/trips/create.php):
 *   if (!$memberId && !empty($crewName)) {
 *       $guestId = GuestRegistry::findOrCreate($crewName, $db);
 *   }
 *
 * Stats-Update (in api/trips/end.php nach distance-Setzen):
 *   GuestRegistry::incrementTripStats($guestId, (float)$distance, $db);
 */

final class GuestRegistry
{
    /**
     * Normalisiert einen Anzeigenamen fuer Wiedererkennung.
     * Wenn der Name ein Muster wie "Max Mueller (1234)" enthaelt (Mitgliedsnummer
     * in Klammern), wird die Klammer entfernt — der reine Personenname ist der Key.
     */
    public static function normalizeName(string $name): string
    {
        // Mitgliedsnummer in Klammern entfernen: "Max Müller (1234)" → "Max Müller"
        $name = preg_replace('/\s*\(\d+\)\s*$/', '', $name);

        // Umlaute aufloesen
        $map = [
            'ä' => 'ae', 'Ä' => 'ae',
            'ö' => 'oe', 'Ö' => 'oe',
            'ü' => 'ue', 'Ü' => 'ue',
            'ß' => 'ss',
            'é' => 'e',  'è' => 'e',  'ê' => 'e',  'ë' => 'e',
            'á' => 'a',  'à' => 'a',  'â' => 'a',
            'í' => 'i',  'ì' => 'i',  'î' => 'i',
            'ó' => 'o',  'ò' => 'o',  'ô' => 'o',
            'ú' => 'u',  'ù' => 'u',  'û' => 'u',
            'ñ' => 'n',  'ç' => 'c',
        ];
        $name = strtr($name, $map);

        // lowercase, trim, mehrfach-Whitespace kollabieren
        $name = mb_strtolower($name, 'UTF-8');
        $name = preg_replace('/\s+/u', ' ', $name);
        return trim($name);
    }

    /**
     * Display-Name aufraeumen (Whitespace normalisieren, Klammer-Suffix entfernen).
     * Bleibt mit Umlauten und Originalschreibweise — nur fuer Anzeige.
     */
    private static function cleanDisplayName(string $name): string
    {
        $name = preg_replace('/\s*\(\d+\)\s*$/', '', $name);
        $name = preg_replace('/\s+/u', ' ', $name);
        return trim($name);
    }

    /**
     * Findet einen bestehenden Gast per normalisiertem Namen oder legt einen neuen an.
     * Gibt die guest_id zurueck oder null bei leerem/ungueltigem Namen.
     */
    public static function findOrCreate(string $displayName, PDO $db): ?int
    {
        $display    = self::cleanDisplayName($displayName);
        $normalized = self::normalizeName($displayName);

        if ($normalized === '' || mb_strlen($normalized) < 2) {
            return null;
        }

        // UPSERT — INSERT mit ON DUPLICATE KEY (uq_normalized).
        // LAST_INSERT_ID(id) sorgt dafuer, dass lastInsertId auch bei UPDATE die existierende id liefert.
        $stmt = $db->prepare(
            "INSERT INTO guests (display_name, normalized_name, first_seen)
             VALUES (:display, :norm, NOW())
             ON DUPLICATE KEY UPDATE
                id = LAST_INSERT_ID(id),
                display_name = VALUES(display_name)"
        );
        $stmt->execute([
            'display' => $display,
            'norm'    => $normalized,
        ]);

        return (int)$db->lastInsertId();
    }

    /**
     * Schreibt trip_count, total_km und last_seen fort fuer einen Gast.
     * Wird beim Trip-Abschluss fuer jeden Crew-Eintrag mit guest_id aufgerufen.
     */
    public static function incrementTripStats(int $guestId, float $km, PDO $db): void
    {
        if ($guestId <= 0) {
            return;
        }
        $stmt = $db->prepare(
            "UPDATE guests
             SET trip_count = trip_count + 1,
                 total_km   = total_km + :km,
                 last_seen  = NOW()
             WHERE id = :id"
        );
        $stmt->execute([
            'km' => max(0, $km),
            'id' => $guestId,
        ]);
    }

    /**
     * Rekonstruiert trip_count + total_km aus den tatsaechlichen trip_crew-Eintraegen.
     * Wird vom Admin-Merge-Tool und nach Schema-Migrationen benutzt, um aufgelaufene
     * Drift zu korrigieren.
     */
    public static function recomputeStats(int $guestId, PDO $db): void
    {
        if ($guestId <= 0) {
            return;
        }
        $stmt = $db->prepare(
            "UPDATE guests g
             SET trip_count = (
                    SELECT COUNT(DISTINCT tc.trip_id)
                    FROM trip_crew tc
                    JOIN trips t ON t.id = tc.trip_id
                    WHERE tc.guest_id = g.id AND t.is_completed = 1
                 ),
                 total_km = (
                    SELECT COALESCE(SUM(t.distance), 0)
                    FROM trip_crew tc
                    JOIN trips t ON t.id = tc.trip_id
                    WHERE tc.guest_id = g.id AND t.is_completed = 1
                 ),
                 last_seen = (
                    SELECT MAX(t.updated_at)
                    FROM trip_crew tc
                    JOIN trips t ON t.id = tc.trip_id
                    WHERE tc.guest_id = g.id AND t.is_completed = 1
                 )
             WHERE g.id = :id"
        );
        $stmt->execute(['id' => $guestId]);
    }
}
