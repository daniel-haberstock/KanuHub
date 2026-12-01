<?php
/**
 * Abstimmungen & Fotowettbewerbe — gemeinsame Helfer für App-API (api/abstimmungen/) und Verwaltung.
 *
 * typ 'frage': Frage + Erklärtext + frei definierte Antworten (eine oder mehrere ankreuzbar)
 * typ 'foto' : Fotowettbewerb — je Person ein Foto (Ablage im Medienarchiv, eigener Sammelordner)
 *
 * Phasen (abst_phase):  geplant → [einreichen (nur foto)] → abstimmung → beendet
 *   start_at        ab dann sichtbar (foto: Einreichen möglich)
 *   abstimmung_ab   nur foto: ab dann wird abgestimmt, keine neuen Fotos mehr
 *   ende_at         danach keine Stimmen mehr
 *
 * Einstellungen je Abstimmung: aenderbar, zwischenergebnis (nach eigener Stimme),
 * ergebnis_anzeigen (nach Ende für Mitglieder), oeffentlich (wer wie gestimmt hat),
 * fotograf_sichtbar (foto, während der Laufzeit), max_stimmen, gruppe_id (Trainingsgruppe).
 *
 * Geheime Abstimmungen: abstimmung_stimmen enthält user_id (nötig für "eine Stimme pro Person"
 * und Ändern), wird aber NIRGENDS ausgegeben — weder App noch Verwaltung. Bitte so lassen.
 */
require_once __DIR__ . '/db.php';

function abst_tabellen(): void {
    static $ok = false;
    if ($ok) return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS abstimmungen (
        id                INT AUTO_INCREMENT PRIMARY KEY,
        typ               ENUM('frage','foto') NOT NULL DEFAULT 'frage',
        titel             VARCHAR(255) NOT NULL,
        erklaerung        TEXT NULL,
        start_at          DATETIME NOT NULL,
        abstimmung_ab     DATETIME NULL,
        ende_at           DATETIME NOT NULL,
        mehrfach          TINYINT(1) NOT NULL DEFAULT 0,
        max_stimmen       INT NOT NULL DEFAULT 1,
        aenderbar         TINYINT(1) NOT NULL DEFAULT 1,
        zwischenergebnis  TINYINT(1) NOT NULL DEFAULT 0,
        ergebnis_anzeigen TINYINT(1) NOT NULL DEFAULT 1,
        oeffentlich       TINYINT(1) NOT NULL DEFAULT 0,
        fotograf_sichtbar TINYINT(1) NOT NULL DEFAULT 0,
        gruppe_id         INT NULL,
        push              TINYINT(1) NOT NULL DEFAULT 1,
        medien_ordner_id  INT NULL,
        erstellt_von      INT NOT NULL,
        created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at        DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        push_start        TINYINT(1) NOT NULL DEFAULT 0,
        push_abstimmung   TINYINT(1) NOT NULL DEFAULT 0,
        push_erinnerung   TINYINT(1) NOT NULL DEFAULT 0,
        push_ergebnis     TINYINT(1) NOT NULL DEFAULT 0,
        KEY idx_zeit (start_at, ende_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS abstimmung_optionen (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        abstimmung_id INT NOT NULL,
        text          VARCHAR(255) NOT NULL,
        sort          INT NOT NULL DEFAULT 0,
        KEY idx_abst (abstimmung_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS abstimmung_beitraege (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        abstimmung_id INT NOT NULL,
        user_id       INT NOT NULL,
        datei_id      INT NOT NULL,
        titel         VARCHAR(150) NULL,
        created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uq_abst_user (abstimmung_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS abstimmung_stimmen (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        abstimmung_id INT NOT NULL,
        user_id       INT NOT NULL,
        option_id     INT NULL,
        beitrag_id    INT NULL,
        created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_abst_user (abstimmung_id, user_id),
        KEY idx_option (option_id), KEY idx_beitrag (beitrag_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $ok = true;
}

function abst_laden(int $id): ?array {
    $st = db()->prepare("SELECT * FROM abstimmungen WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function abst_phase(array $a, ?int $jetzt = null): string {
    $t = $jetzt ?? time();
    if ($t < strtotime($a['start_at'])) return 'geplant';
    if ($t >= strtotime($a['ende_at'])) return 'beendet';
    if ($a['typ'] === 'foto' && $a['abstimmung_ab'] && $t < strtotime($a['abstimmung_ab'])) return 'einreichen';
    return 'abstimmung';
}

/** Darf $uid die Abstimmung sehen? Vorstand: immer. Mitglieder: ab Start, ggf. nur Trainingsgruppe. */
function abst_sichtbar(array $a, int $uid, bool $vorstand): bool {
    if ($vorstand) return true;
    if (abst_phase($a) === 'geplant') return false;
    if (!$a['gruppe_id']) return true;
    $st = db()->prepare("SELECT 1 FROM bekannte_nutzer_gruppen WHERE user_id = ? AND gruppe_id = ? LIMIT 1");
    $st->execute([$uid, (int)$a['gruppe_id']]);
    return (bool)$st->fetchColumn();
}

/** Teilnahmeberechtigt (abstimmen/einreichen): gestartet und in der Zielgruppe — gilt auch für den Vorstand */
function abst_berechtigt(array $a, int $uid): bool {
    return abst_sichtbar($a, $uid, false);
}

/** user_ids aller Berechtigten (Push, Beteiligungsquote) */
function abst_berechtigte(array $a): array {
    $pdo = db();
    if ($a['gruppe_id']) {
        $st = $pdo->prepare("SELECT g.user_id FROM bekannte_nutzer_gruppen g JOIN bekannte_nutzer n ON n.user_id = g.user_id
                             WHERE g.gruppe_id = ? AND COALESCE(n.aktiv,1) = 1");
        $st->execute([(int)$a['gruppe_id']]);
    } else {
        $st = $pdo->query("SELECT user_id FROM bekannte_nutzer WHERE COALESCE(aktiv,1) = 1");
    }
    return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
}

/** Wurde schon abgestimmt? (sperrt Antworten/öffentlich/geheim gegen Änderungen) */
function abst_hat_stimmen(int $id): bool {
    $st = db()->prepare("SELECT 1 FROM abstimmung_stimmen WHERE abstimmung_id = ? LIMIT 1");
    $st->execute([$id]);
    return (bool)$st->fetchColumn();
}

/**
 * Vollständige Sicht auf eine Abstimmung für $uid.
 * $verwaltung = true: Ergebnis immer (Verwaltung), Namen nur bei öffentlichen Abstimmungen.
 */
function abst_ansicht(array $a, int $uid, bool $vorstand, bool $verwaltung = false): array {
    $pdo = db();
    $id = (int)$a['id'];
    $phase = abst_phase($a);

    $st = $pdo->prepare("SELECT option_id, beitrag_id FROM abstimmung_stimmen WHERE abstimmung_id = ? AND user_id = ?");
    $st->execute([$id, $uid]);
    $meine = $st->fetchAll(PDO::FETCH_ASSOC);
    $hatAbgestimmt = (bool)$meine;

    $st = $pdo->prepare("SELECT COUNT(DISTINCT user_id) FROM abstimmung_stimmen WHERE abstimmung_id = ?");
    $st->execute([$id]);
    $teilnehmer = (int)$st->fetchColumn();

    $zahlenSichtbar = $verwaltung || $vorstand
        || ($phase === 'beendet' && $a['ergebnis_anzeigen'])
        || ($phase === 'abstimmung' && $a['zwischenergebnis'] && $hatAbgestimmt);
    $namenSichtbar = $zahlenSichtbar && $a['oeffentlich'];

    // Stimmen zählen (+ Namen nur bei öffentlichen Abstimmungen)
    $zaehler = []; $wer = [];
    if ($zahlenSichtbar) {
        $feld = $a['typ'] === 'foto' ? 'beitrag_id' : 'option_id';
        $st = $pdo->prepare("SELECT s.$feld AS ziel, s.user_id, n.name FROM abstimmung_stimmen s
                             LEFT JOIN bekannte_nutzer n ON n.user_id = s.user_id WHERE s.abstimmung_id = ? ORDER BY n.name");
        $st->execute([$id]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $z = (int)$r['ziel'];
            $zaehler[$z] = ($zaehler[$z] ?? 0) + 1;
            if ($namenSichtbar) $wer[$z][] = $r['name'] ?: 'Unbekannt';
        }
    }

    $out = [
        'id' => $id, 'typ' => $a['typ'], 'titel' => $a['titel'], 'erklaerung' => $a['erklaerung'],
        'start_at' => $a['start_at'], 'abstimmung_ab' => $a['abstimmung_ab'], 'ende_at' => $a['ende_at'],
        'phase' => $phase, 'mehrfach' => (bool)$a['mehrfach'], 'max_stimmen' => (int)$a['max_stimmen'],
        'aenderbar' => (bool)$a['aenderbar'], 'zwischenergebnis' => (bool)$a['zwischenergebnis'],
        'ergebnis_anzeigen' => (bool)$a['ergebnis_anzeigen'], 'oeffentlich' => (bool)$a['oeffentlich'],
        'fotograf_sichtbar' => (bool)$a['fotograf_sichtbar'], 'gruppe_id' => $a['gruppe_id'] ? (int)$a['gruppe_id'] : null,
        'medien_ordner_id' => $a['medien_ordner_id'] ? (int)$a['medien_ordner_id'] : null,
        'hat_abgestimmt' => $hatAbgestimmt,
        'darf_abstimmen' => $phase === 'abstimmung' && abst_berechtigt($a, $uid) && (!$hatAbgestimmt || $a['aenderbar']),
        'zahlen_sichtbar' => $zahlenSichtbar, 'namen_sichtbar' => $namenSichtbar,
        'teilnehmer' => $teilnehmer,
        'berechtigte' => ($vorstand || $verwaltung) ? count(abst_berechtigte($a)) : null,
        'gesperrt' => abst_hat_stimmen($id),
    ];

    if ($a['typ'] === 'frage') {
        $st = $pdo->prepare("SELECT id, text FROM abstimmung_optionen WHERE abstimmung_id = ? ORDER BY sort, id");
        $st->execute([$id]);
        $meineIds = array_map('intval', array_filter(array_column($meine, 'option_id')));
        $out['optionen'] = array_map(fn($o) => [
            'id' => (int)$o['id'], 'text' => $o['text'],
            'stimmen' => $zahlenSichtbar ? ($zaehler[(int)$o['id']] ?? 0) : null,
            'wer' => $namenSichtbar ? ($wer[(int)$o['id']] ?? []) : null,
            'gewaehlt' => in_array((int)$o['id'], $meineIds, true),
        ], $st->fetchAll(PDO::FETCH_ASSOC));
    } else {
        $st = $pdo->prepare("SELECT b.id, b.user_id, b.datei_id, b.titel, b.created_at, n.name, d.thumb_pfad
                             FROM abstimmung_beitraege b
                             LEFT JOIN bekannte_nutzer n ON n.user_id = b.user_id
                             LEFT JOIN medien_dateien d ON d.id = b.datei_id
                             WHERE b.abstimmung_id = ? ORDER BY b.created_at, b.id");
        $st->execute([$id]);
        $fotografSichtbar = $vorstand || $verwaltung || $a['fotograf_sichtbar'] || $phase === 'beendet';
        $meineIds = array_map('intval', array_filter(array_column($meine, 'beitrag_id')));
        $out['beitraege'] = array_map(fn($b) => [
            'id' => (int)$b['id'], 'datei_id' => (int)$b['datei_id'], 'titel' => $b['titel'],
            'mein' => (int)$b['user_id'] === $uid,
            'fotograf' => ($fotografSichtbar || (int)$b['user_id'] === $uid) ? ($b['name'] ?: '') : null,
            'stimmen' => $zahlenSichtbar ? ($zaehler[(int)$b['id']] ?? 0) : null,
            'wer' => $namenSichtbar ? ($wer[(int)$b['id']] ?? []) : null,
            'gewaehlt' => in_array((int)$b['id'], $meineIds, true),
        ], $st->fetchAll(PDO::FETCH_ASSOC));
        $out['mein_beitrag'] = null;
        foreach ($out['beitraege'] as $b) if ($b['mein']) $out['mein_beitrag'] = $b;
        $out['darf_einreichen'] = $phase === 'einreichen' && abst_berechtigt($a, $uid);
    }
    return $out;
}

/** Fotowettbewerb: zugehöriger (versteckter) Medien-Sammelordner — für Mitglieder offen=0, damit er nicht im Medienarchiv auftaucht */
function abst_medienordner(array $a): int {
    if ($a['medien_ordner_id']) return (int)$a['medien_ordner_id'];
    require_once __DIR__ . '/medien.php';
    medien_tabellen();
    $pdo = db();
    $pdo->prepare("INSERT INTO medien_ordner (typ, titel, datum, beschreibung, offen, gruppe_id, abstimmung_id, erstellt_von)
                   VALUES ('sammel', ?, ?, ?, 0, ?, ?, ?)")
        ->execute(['Fotowettbewerb: ' . mb_substr($a['titel'], 0, 130), substr($a['start_at'], 0, 10),
                   'Einreichungen zum Fotowettbewerb (automatisch angelegt)', $a['gruppe_id'], (int)$a['id'], (int)$a['erstellt_von']]);
    $oid = (int)$pdo->lastInsertId();
    $pdo->prepare("UPDATE abstimmungen SET medien_ordner_id = ? WHERE id = ?")->execute([$oid, (int)$a['id']]);
    return $oid;
}

/** Abstimmung samt Stimmen/Beiträgen löschen. Fotos bleiben im Medienarchiv (Vorstand löscht dort bei Bedarf). */
function abst_loeschen(int $id): void {
    $pdo = db();
    foreach (['abstimmung_stimmen', 'abstimmung_beitraege', 'abstimmung_optionen'] as $t) {
        $pdo->prepare("DELETE FROM $t WHERE abstimmung_id = ?")->execute([$id]);
    }
    $pdo->prepare("DELETE FROM abstimmungen WHERE id = ?")->execute([$id]);
}

/**
 * Pushes (stündlich aus cron/termin_erinnerungen.php, außerdem direkt nach dem Anlegen):
 * Start, Beginn der Abstimmung (foto), Erinnerung 24 h vor Ende an Nicht-Abstimmer, Ergebnis.
 * Nachtruhe 23–7 Uhr: nichts senden, der nächste Lauf holt nach.
 */
function abst_pushes(?callable $log = null): int {
    require_once __DIR__ . '/push.php';
    abst_tabellen();
    if (push_ruhezeit()) return 0;
    $pdo = db();
    $n = 0;
    $rows = $pdo->query("SELECT * FROM abstimmungen WHERE push = 1 AND start_at <= NOW()
                         AND (push_start = 0 OR push_abstimmung = 0 OR push_erinnerung = 0 OR push_ergebnis = 0)
                         AND ende_at >= NOW() - INTERVAL 2 DAY")->fetchAll(PDO::FETCH_ASSOC);
    $flag = fn(int $id, string $f) => $pdo->prepare("UPDATE abstimmungen SET $f = 1 WHERE id = ?")->execute([$id]);
    foreach ($rows as $a) {
        $id = (int)$a['id']; $phase = abst_phase($a);
        $url = '#/abstimmungen?id=' . $id;
        $foto = $a['typ'] === 'foto';
        $empf = fn() => abst_berechtigte($a);

        if (!$a['push_start'] && $phase !== 'beendet') {
            send_push($foto ? '📸 Fotowettbewerb: ' . $a['titel'] : '🗳️ Abstimmung: ' . $a['titel'],
                      $foto ? 'Reiche dein bestes Foto ein – bis ' . date('d.m. H:i', strtotime($a['abstimmung_ab'])) . ' Uhr.'
                            : 'Stimm ab – bis ' . date('d.m. H:i', strtotime($a['ende_at'])) . ' Uhr.',
                      $url, null, null, $empf());
            $flag($id, 'push_start'); $n++;
            if ($phase === 'abstimmung' && $foto) $flag($id, 'push_abstimmung');
            continue;   // nicht mehrere Pushes zur selben Abstimmung in einem Lauf
        }
        if ($foto && !$a['push_abstimmung'] && $phase === 'abstimmung') {
            send_push('📸 Jetzt abstimmen: ' . $a['titel'], 'Die Fotos sind da – wähle deine Favoriten bis ' . date('d.m. H:i', strtotime($a['ende_at'])) . ' Uhr.',
                      $url, null, null, $empf());
            $flag($id, 'push_abstimmung'); $n++;
            continue;
        }
        // Erinnerung nur bei Abstimmungen, die länger als 2 Tage laufen (sonst kommt sie direkt nach dem Start)
        $laufzeit = strtotime($a['ende_at']) - strtotime($a['abstimmung_ab'] ?: $a['start_at']);
        if (!$a['push_erinnerung'] && $phase === 'abstimmung' && $laufzeit > 2 * 86400 && strtotime($a['ende_at']) - time() <= 86400) {
            // Nur an die, die noch nicht abgestimmt haben
            $st = $pdo->prepare("SELECT DISTINCT user_id FROM abstimmung_stimmen WHERE abstimmung_id = ?");
            $st->execute([$id]);
            $offen = array_values(array_diff($empf(), array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN))));
            if ($offen) send_push('⏰ Noch nicht abgestimmt: ' . $a['titel'], 'Die Abstimmung endet am ' . date('d.m. \u\m H:i', strtotime($a['ende_at'])) . ' Uhr.',
                                  $url, null, null, $offen);
            $flag($id, 'push_erinnerung'); $n++;
            continue;
        }
        if (!$a['push_ergebnis'] && $phase === 'beendet') {
            if ($a['ergebnis_anzeigen']) {
                send_push('🏁 Ergebnis: ' . $a['titel'], $foto ? 'Der Fotowettbewerb ist entschieden – schau dir die Sieger an.' : 'Die Abstimmung ist beendet – hier ist das Ergebnis.',
                          $url, null, null, $empf());
                $n++;
            }
            $flag($id, 'push_ergebnis');
        }
    }
    if ($log) $log("Abstimmungen: $n Push(es)");
    return $n;
}

/** "2026-10-20T18:00" / "2026-10-20 18:00" → "2026-10-20 18:00:00" oder null */
function abst_zeit($v): ?string {
    $v = trim(str_replace('T', ' ', (string)$v));
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $v)) return null;
    $t = strtotime($v);
    return $t ? date('Y-m-d H:i:s', $t) : null;
}

/**
 * Anlegen ($id = null) oder ändern. Wirft RuntimeException mit verständlicher Meldung.
 * Sobald abgestimmt wurde, sind Antworten, öffentlich/geheim, Mehrfachwahl und Stimmenzahl gesperrt.
 * @return int Abstimmungs-ID
 */
function abst_speichern(array $in, int $uid, ?int $id = null): int {
    abst_tabellen();
    $pdo = db();
    $alt = $id ? abst_laden($id) : null;
    if ($id && !$alt) throw new RuntimeException('Abstimmung nicht gefunden');
    $gesperrt = $id && abst_hat_stimmen($id);

    $typ = $alt['typ'] ?? (($in['typ'] ?? 'frage') === 'foto' ? 'foto' : 'frage');
    $titel = trim((string)($in['titel'] ?? ''));
    if (mb_strlen($titel) < 3) throw new RuntimeException($typ === 'foto' ? 'Bitte einen Titel für den Wettbewerb angeben' : 'Bitte die Frage eingeben');
    $start = abst_zeit($in['start_at'] ?? '');
    $ende  = abst_zeit($in['ende_at'] ?? '');
    $ab    = $typ === 'foto' ? abst_zeit($in['abstimmung_ab'] ?? '') : null;
    if (!$start || !$ende) throw new RuntimeException('Bitte Start und Ende angeben');
    if ($typ === 'foto') {
        if (!$ab) throw new RuntimeException('Bitte angeben, ab wann abgestimmt wird');
        if (!($start < $ab && $ab < $ende)) throw new RuntimeException('Reihenfolge: sichtbar ab → Abstimmung ab → Ende');
    } elseif ($start >= $ende) {
        throw new RuntimeException('Das Ende muss nach dem Start liegen');
    }
    $bool = fn($k, $def = false) => array_key_exists($k, $in) ? (!empty($in[$k]) && $in[$k] !== '0' && $in[$k] !== 'false' ? 1 : 0) : ($alt ? (int)$alt[$k] : ($def ? 1 : 0));

    $gruppe = (int)($in['gruppe_id'] ?? 0) ?: null;
    if ($gruppe) {
        $st = $pdo->prepare("SELECT 1 FROM redaxo_gruppen WHERE id = ? AND training_gruppe = 1");
        $st->execute([$gruppe]);
        if (!$st->fetchColumn()) throw new RuntimeException('Unbekannte Trainingsgruppe');
    }

    $optionen = array_values(array_filter(array_map(fn($t) => mb_substr(trim((string)$t), 0, 255), (array)($in['optionen'] ?? [])), 'strlen'));
    if ($typ === 'frage' && !$gesperrt) {
        if (count($optionen) < 2) throw new RuntimeException('Bitte mindestens zwei Antworten angeben');
        if (count(array_unique(array_map('mb_strtolower', $optionen))) !== count($optionen)) throw new RuntimeException('Zwei Antworten sind gleich');
    }
    $mehrfach = $typ === 'frage' ? $bool('mehrfach') : 0;
    $max = max(1, (int)($in['max_stimmen'] ?? ($alt['max_stimmen'] ?? 1)));
    if ($typ === 'frage' && !$mehrfach) $max = 1;
    if ($typ === 'frage' && $mehrfach && !$gesperrt) $max = min($max, count($optionen));

    $felder = [
        'titel' => mb_substr($titel, 0, 255), 'erklaerung' => trim((string)($in['erklaerung'] ?? '')) ?: null,
        'start_at' => $start, 'abstimmung_ab' => $ab, 'ende_at' => $ende,
        'aenderbar' => $bool('aenderbar', true), 'zwischenergebnis' => $bool('zwischenergebnis'),
        'ergebnis_anzeigen' => $bool('ergebnis_anzeigen', true), 'fotograf_sichtbar' => $typ === 'foto' ? $bool('fotograf_sichtbar') : 0,
        'gruppe_id' => $gruppe, 'push' => $bool('push', true),
    ];
    if (!$gesperrt) {
        $felder += ['mehrfach' => $mehrfach, 'max_stimmen' => $max, 'oeffentlich' => $bool('oeffentlich')];
    }

    if ($alt) {
        $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($felder)));
        $pdo->prepare("UPDATE abstimmungen SET $sets WHERE id = ?")->execute([...array_values($felder), $id]);
        // Zeiten verschoben → noch nicht fällige Pushes wieder zulassen
        if (strtotime($start) > time()) $pdo->prepare("UPDATE abstimmungen SET push_start = 0 WHERE id = ?")->execute([$id]);
        if (strtotime($ende) > time()) $pdo->prepare("UPDATE abstimmungen SET push_ergebnis = 0, push_erinnerung = IF(ende_at - INTERVAL 1 DAY > NOW(), 0, push_erinnerung) WHERE id = ?")->execute([$id]);
    } else {
        $felder += ['typ' => $typ, 'erstellt_von' => $uid];
        $cols = implode(', ', array_keys($felder));
        $ph = implode(', ', array_fill(0, count($felder), '?'));
        $pdo->prepare("INSERT INTO abstimmungen ($cols) VALUES ($ph)")->execute(array_values($felder));
        $id = (int)$pdo->lastInsertId();
    }

    if ($typ === 'frage' && !$gesperrt) {
        $pdo->prepare("DELETE FROM abstimmung_optionen WHERE abstimmung_id = ?")->execute([$id]);
        $ins = $pdo->prepare("INSERT INTO abstimmung_optionen (abstimmung_id, text, sort) VALUES (?, ?, ?)");
        foreach ($optionen as $i => $t) $ins->execute([$id, $t, $i]);
    }
    $a = abst_laden($id);
    if ($typ === 'foto') {
        $oid = abst_medienordner($a);
        // Ordnertitel/Gruppe mitziehen
        $pdo->prepare("UPDATE medien_ordner SET titel = ?, gruppe_id = ? WHERE id = ?")
            ->execute(['Fotowettbewerb: ' . mb_substr($a['titel'], 0, 130), $a['gruppe_id'], $oid]);
    }
    return $id;
}
