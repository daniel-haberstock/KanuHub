<?php
/**
 * Push-Erinnerungen zu Boots-Reservierungen:
 *   - 'tag_vorher'   ca. 24 h vor Beginn — nur wenn mind. 24 h im Voraus gebucht
 *   - 'zwei_stunden' ca. 2 h vor Beginn  — nur wenn mind. 2 h im Voraus gebucht
 * (Wer am Vorabend bucht, bekommt keine Vortags-Erinnerung.)
 *
 * Wird stündlich aus cron/termin_erinnerungen.php aufgerufen (und kann einzeln
 * über cron/reservierung_erinnerungen.php laufen). Gesendet wird beim ersten
 * stündlichen Lauf, sobald ≤ 24,5 h bzw. ≤ 2,5 h vor Beginn — außer in der
 * Nachtruhe 23–7 Uhr (push_ruhezeit), dann beim 7-Uhr-Lauf (solange noch ≥ 12 h
 * bzw. ≥ 45 min vor Beginn).
 *
 * Buchungszeitpunkt: boat_reservations.created_at, direkt per fb_db() gelesen
 * (die Fahrtenbuch-API liefert ihn nicht mit).
 * Empfänger: Fahrtenbuch-member_id → membership_no → App-User (bekannte_nutzer).
 * Idempotent über reservierung_erinnerungen_versendet (reservation_id, typ, user_id).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/push.php';
require_once __DIR__ . '/fb_client.php';

/** @return array{gesendet:int, uebersprungen:int, fehler:?string} */
function reservierung_erinnerungen_senden(?callable $log = null): array {
    $log = $log ?? function (string $s): void {};
    $res = ['gesendet' => 0, 'uebersprungen' => 0, 'fehler' => null];

    try {
        $pdo = db();
        // Migration 031 + 049 abgesichert: typ als VARCHAR (vorher ENUM ohne 'zwei_stunden')
        $pdo->exec("CREATE TABLE IF NOT EXISTS reservierung_erinnerungen_versendet (
                        reservation_id INT NOT NULL,
                        typ            VARCHAR(30) NOT NULL,
                        user_id        INT NOT NULL,
                        versendet_am   DATETIME DEFAULT CURRENT_TIMESTAMP,
                        PRIMARY KEY (reservation_id, typ, user_id)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $spalte = $pdo->query("SHOW COLUMNS FROM reservierung_erinnerungen_versendet LIKE 'typ'")->fetch(PDO::FETCH_ASSOC);
        if ($spalte && stripos($spalte['Type'], 'enum') === 0) {
            $pdo->exec("ALTER TABLE reservierung_erinnerungen_versendet MODIFY typ VARCHAR(30) NOT NULL");
        }

        // Nachtruhe 23–7 Uhr: nichts senden; fällige Erinnerungen holt der Lauf ab 7 Uhr nach
        if (push_ruhezeit()) { $log('Nachtruhe — Reservierungs-Erinnerungen werden ab 7 Uhr nachgeholt'); return $res; }

        $data = fb_get('/api/boats/reserved.php');
        if ($data === null) { $res['fehler'] = 'Fahrtenbuch nicht erreichbar'; return $res; }
        $reservations = $data['reservations'] ?? [];
        $log('Reservierungen geladen: ' . count($reservations));
        if (!$reservations) return $res;

        $tz  = new DateTimeZone('Europe/Berlin');
        $now = new DateTimeImmutable('now', $tz);

        $check = $pdo->prepare("SELECT 1 FROM reservierung_erinnerungen_versendet
                                WHERE reservation_id = ? AND typ = ? AND user_id = ?");
        $mark  = $pdo->prepare("INSERT IGNORE INTO reservierung_erinnerungen_versendet (reservation_id, typ, user_id)
                                VALUES (?, ?, ?)");
        $mnStmt = fb_db()->prepare("SELECT membership_no FROM members WHERE id = ?");

        // Buchungszeitpunkt (UNIX_TIMESTAMP → unabhängig von der Sitzungs-Zeitzone)
        $gebucht = [];
        $ids = array_values(array_filter(array_map(fn($r) => (int)($r['id'] ?? 0), $reservations)));
        if ($ids) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $st = fb_db()->prepare("SELECT id, UNIX_TIMESTAMP(created_at) FROM boat_reservations WHERE id IN ($ph)");
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_NUM) as [$id, $ts]) $gebucht[(int)$id] = $ts !== null ? (int)$ts : null;
        }
        $uStmt  = $pdo->prepare("SELECT user_id FROM bekannte_nutzer
                                 WHERE membership_no = ? AND COALESCE(aktiv,1) = 1 LIMIT 1");

        foreach ($reservations as $r) {
            $resvId   = (int)($r['id'] ?? 0);
            $memberId = (int)($r['member_id'] ?? 0);
            if (!$resvId || !$memberId || empty($r['start_iso'])) continue;

            try { $start = new DateTimeImmutable($r['start_iso'], $tz); }
            catch (Throwable $e) { continue; }
            $diffH = ($start->getTimestamp() - $now->getTimestamp()) / 3600;
            // Obergrenze = regulärer Zeitpunkt; die großzügige Untergrenze greift nur, wenn der
            // reguläre Zeitpunkt in die Nachtruhe fiel (dann kommt der Push beim 7-Uhr-Lauf).
            // Jede Erinnerung geht dank Idempotenz trotzdem nur einmal raus.
            if     ($diffH >= 12   && $diffH <= 24.5) { $typ = 'tag_vorher';   $vorlaufH = 24; }
            elseif ($diffH >= 0.75 && $diffH <= 2.5)  { $typ = 'zwei_stunden'; $vorlaufH = 2;  }
            else continue;

            // Nur erinnern, wenn mindestens so weit im Voraus gebucht wurde
            $gebuchtTs = $gebucht[$resvId] ?? null;
            if ($gebuchtTs === null || $start->getTimestamp() - $gebuchtTs < $vorlaufH * 3600) continue;

            // App-User über die Mitgliedsnummer (Fahrtenbuch-ID ≠ App-User-ID)
            $mnStmt->execute([$memberId]);
            $mn = $mnStmt->fetchColumn();
            if (!$mn) continue;
            $uStmt->execute([$mn]);
            $userId = (int)$uStmt->fetchColumn();
            if (!$userId) continue;

            $check->execute([$resvId, $typ, $userId]);
            if ($check->fetch()) { $res['uebersprungen']++; continue; }

            $boot  = $r['boat_name'] ?? 'Boot';
            $grund = trim((string)($r['reason'] ?? ''));
            $zusatz = $grund !== '' ? ' · ' . mb_substr($grund, 0, 50) : '';
            if ($typ === 'tag_vorher') {
                $titel = 'Morgen reserviert: ' . $boot;
                $text  = $start->format('d.m.') . ' ab ' . $start->format('H:i') . ' Uhr' . $zusatz;
            } else {
                $titel = 'In 2 Stunden: ' . $boot;
                $text  = 'Reserviert ab ' . $start->format('H:i') . ' Uhr' . $zusatz;
            }
            send_push($titel, $text, '#/boote', null, null, [$userId]);
            $mark->execute([$resvId, $typ, $userId]);
            $res['gesendet']++;
            $log("  → $typ: Reservierung #$resvId ($boot, " . $start->format('d.m. H:i') . ") an User $userId");
        }
    } catch (Throwable $e) {
        $res['fehler'] = $e->getMessage();
    }
    return $res;
}

