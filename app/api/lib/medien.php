<?php
/**
 * Medienarchiv — gemeinsame Helfer für App-API (api/medien/*) und Admin (admin/pages/app/medien.php).
 *
 * Ordner:
 *   typ 'eigen'  — legt ein Mitglied für sich an (eine Person, ein Ordner)
 *   typ 'sammel' — legt der Vorstand für eine Veranstaltung an (Ausfahrt, Feier …),
 *                  optional nur für eine Trainingsgruppe (gruppe_id = redaxo_gruppen.id)
 * Beitrag = Anteil einer Person an einem Ordner (Verwendungsfreigabe + Kommentar).
 * Sichtbarkeit (medien_darf_sehen):
 *   eigener Ordner      → nur die Person (+ Vorstand)
 *   offener Sammelordner → alle Mitglieder bzw. die Gruppe, samt Inhalt aller Beteiligten,
 *                          optional nur bis sichtbar_bis (danach wie geschlossen)
 *   geschlossener Sammelordner → nur noch der Vorstand
 *   Vorstand: in der App bis sichtbar_bis + MEDIEN_VORSTAND_NACHLAUF Tage gelistet, in der Verwaltung immer
 * Löschen von Dateien: eigene (solange nicht verwendet), Vorstand alles.
 *
 * Ablage: außerhalb des Webroots (neben sessions/), Auslieferung nur über medien_ausliefern().
 */
require_once __DIR__ . '/db.php';

const MEDIEN_VERWENDUNG = [
    'webseite' => 'Webseite',
    'social'   => 'Social Media',
    'presse'   => 'Pressearbeit',
    'intern'   => 'Nur intern',
];
const MEDIEN_CHUNK_MAX  = 8 * 1024 * 1024;           // Obergrenze pro Upload-Stück
const MEDIEN_DATEI_MAX  = 8 * 1024 * 1024 * 1024;    // 8 GB pro Datei
const MEDIEN_THUMB_MAX  = 2 * 1024 * 1024;
const MEDIEN_VORSTAND_NACHLAUF = 30;                 // Tage, die der Vorstand abgelaufene Sammelordner in der App noch sieht

/** Basisverzeichnis der Ablage (wird bei Bedarf angelegt) */
function medien_basis(): string {
    static $basis = null;
    if ($basis !== null) return $basis;
    $aussen = dirname(__DIR__, 3) . '/medien';            // neben public/ (wie sessions/)
    if (!is_dir($aussen)) @mkdir($aussen, 0750, true);
    if (is_dir($aussen) && is_writable($aussen)) return $basis = $aussen;

    // Fallback im Webroot, per .htaccess komplett gesperrt
    $innen = dirname(__DIR__, 2) . '/uploads/medien';
    if (!is_dir($innen)) @mkdir($innen, 0750, true);
    if (!file_exists($innen . '/.htaccess')) {
        @file_put_contents($innen . '/.htaccess', "Require all denied\nDeny from all\n");
    }
    return $basis = $innen;
}

function medien_pfad(string $relativ): string {
    return medien_basis() . '/' . ltrim($relativ, '/');
}

/** Tabellen anlegen (Migration 050 — hier abgesichert, damit nichts ohne Tabelle läuft) */
function medien_tabellen(): void {
    static $ok = false;
    if ($ok) return;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS medien_ordner (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        typ          ENUM('eigen','sammel') NOT NULL DEFAULT 'eigen',
        titel        VARCHAR(150) NOT NULL,
        datum        DATE NULL,
        beschreibung TEXT NULL,
        offen        TINYINT(1) NOT NULL DEFAULT 1,
        gruppe_id    INT NULL,
        sichtbar_bis DATE NULL,
        abstimmung_id INT NULL,
        erstellt_von INT NOT NULL,
        created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at   DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        KEY idx_typ (typ), KEY idx_ersteller (erstellt_von)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS medien_beitraege (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        ordner_id   INT NOT NULL,
        user_id     INT NOT NULL,
        verwendung  SET('webseite','social','presse','intern') NOT NULL DEFAULT '',
        kommentar   TEXT NULL,
        created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at  DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uq_ordner_user (ordner_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS medien_dateien (
        id             INT AUTO_INCREMENT PRIMARY KEY,
        ordner_id      INT NOT NULL,
        beitrag_id     INT NOT NULL,
        user_id        INT NOT NULL,
        original_name  VARCHAR(255) NOT NULL,
        mime           VARCHAR(100) NOT NULL DEFAULT 'application/octet-stream',
        typ            ENUM('bild','video','sonstig') NOT NULL DEFAULT 'bild',
        groesse        BIGINT UNSIGNED NOT NULL,
        empfangen      BIGINT UNSIGNED NOT NULL DEFAULT 0,
        datei_datum    DATETIME NULL,
        sha256         CHAR(64) NULL,
        crc32          CHAR(8) NULL,
        pfad           VARCHAR(255) NULL,
        thumb_pfad     VARCHAR(255) NULL,
        gross_pfad     VARCHAR(255) NULL,
        status         ENUM('upload','fertig') NOT NULL DEFAULT 'upload',
        created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        fertig_am      DATETIME NULL,
        KEY idx_ordner (ordner_id), KEY idx_beitrag (beitrag_id), KEY idx_user (user_id), KEY idx_sha (sha256)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS medien_verwendungen (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        datei_id      INT NOT NULL,
        kanal         ENUM('webseite','social','presse','intern') NOT NULL,
        beschreibung  VARCHAR(255) NOT NULL,
        link          VARCHAR(500) NULL,
        verwendet_am  DATE NOT NULL,
        erfasst_von   INT NOT NULL,
        benachrichtigt TINYINT(1) NOT NULL DEFAULT 0,
        created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY idx_datei (datei_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Migration 051: Sichtbarkeitsende für Sammelordner (Tabelle gab es schon ohne Spalte)
    try { $pdo->query("SELECT sichtbar_bis FROM medien_ordner LIMIT 0"); }
    catch (Throwable $e) { $pdo->exec("ALTER TABLE medien_ordner ADD COLUMN sichtbar_bis DATE NULL AFTER gruppe_id"); }
    // Migration 052: Fotowettbewerb-Ordner + große Vorschau
    try { $pdo->query("SELECT abstimmung_id FROM medien_ordner LIMIT 0"); }
    catch (Throwable $e) { $pdo->exec("ALTER TABLE medien_ordner ADD COLUMN abstimmung_id INT NULL AFTER sichtbar_bis"); }
    try { $pdo->query("SELECT gross_pfad FROM medien_dateien LIMIT 0"); }
    catch (Throwable $e) { $pdo->exec("ALTER TABLE medien_dateien ADD COLUMN gross_pfad VARCHAR(255) NULL AFTER thumb_pfad"); }
    $ok = true;
}

/** SET-String aus Liste — unbekannte Werte fallen weg */
function medien_verwendung_set($liste): string {
    return implode(',', array_values(array_intersect(array_keys(MEDIEN_VERWENDUNG), (array)$liste)));
}
function medien_verwendung_liste(?string $set): array {
    return $set ? array_values(array_filter(explode(',', $set))) : [];
}

function medien_typ(string $mime, string $name): string {
    if (str_starts_with($mime, 'image/')) return 'bild';
    if (str_starts_with($mime, 'video/')) return 'video';
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (in_array($ext, ['heic', 'heif', 'dng', 'cr2', 'cr3', 'nef', 'arw', 'raf', 'orf', 'rw2'], true)) return 'bild';
    if (in_array($ext, ['mov', 'mp4', 'm4v', 'avi', 'mts', 'mkv'], true)) return 'video';
    return 'sonstig';
}

/** Dateiname für Ablage und ZIP: keine Pfadanteile, keine Steuerzeichen */
function medien_dateiname(string $name): string {
    $name = basename(str_replace('\\', '/', $name));
    $name = preg_replace('/[\x00-\x1F\x7F\/:*?"<>|]+/u', '_', $name);
    $name = trim($name, " .");
    return mb_substr($name !== '' ? $name : 'datei', 0, 180);
}

function medien_ordner(int $id): ?array {
    $st = db()->prepare("SELECT * FROM medien_ordner WHERE id = ?");
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

function medien_in_gruppe(int $uid, int $gruppeId): bool {
    $st = db()->prepare("SELECT 1 FROM bekannte_nutzer_gruppen WHERE user_id = ? AND gruppe_id = ? LIMIT 1");
    $st->execute([$uid, $gruppeId]);
    return (bool)$st->fetchColumn();
}

/** Sammelordner abgelaufen? $nachlauf = zusätzliche Tage (Vorstand in der App) */
function medien_abgelaufen(array $ordner, int $nachlauf = 0): bool {
    if (empty($ordner['sichtbar_bis'])) return false;
    $grenze = (new DateTimeImmutable($ordner['sichtbar_bis']))->modify("+$nachlauf days")->format('Y-m-d');
    return date('Y-m-d') > $grenze;
}

/** Fotowettbewerb zum Ordner (oder null) */
function medien_wettbewerb(array $ordner): ?array {
    if (empty($ordner['abstimmung_id'])) return null;
    require_once __DIR__ . '/abstimmung.php';
    abst_tabellen();
    return abst_laden((int)$ordner['abstimmung_id']);
}

/** Darf $uid den Ordner (und seinen Inhalt) sehen? Vorstand immer (Dateien, Verwaltung). */
function medien_darf_sehen(array $ordner, int $uid, bool $vorstand): bool {
    if ($vorstand) return true;
    // Fotowettbewerb: Bilder sieht, wer den Wettbewerb sieht (Namen regelt die Abstimmungs-API)
    if (!empty($ordner['abstimmung_id'])) {
        $a = medien_wettbewerb($ordner);
        return $a && abst_sichtbar($a, $uid, false);
    }
    if ($ordner['typ'] === 'eigen') return (int)$ordner['erstellt_von'] === $uid;
    if (!$ordner['offen'] || medien_abgelaufen($ordner)) return false;
    return !$ordner['gruppe_id'] || medien_in_gruppe($uid, (int)$ordner['gruppe_id']);
}

/** Ordner, in den $uid ablegen darf: eigener Ordner oder offener, sichtbarer Sammelordner */
function medien_darf_ablegen(array $ordner, int $uid, bool $vorstand = false): bool {
    if ($ordner['typ'] === 'eigen') return (int)$ordner['erstellt_von'] === $uid;
    if (!empty($ordner['abstimmung_id'])) {
        $a = medien_wettbewerb($ordner);
        return $a && abst_phase($a) === 'einreichen' && abst_berechtigt($a, $uid);
    }
    return (bool)$ordner['offen'] && !medien_abgelaufen($ordner) && medien_darf_sehen($ordner, $uid, $vorstand);
}

/** Trainingsgruppen für die Auswahl beim Sammelordner: [{id, name}] */
function medien_trainingsgruppen(): array {
    try {
        return db()->query("SELECT id, name FROM redaxo_gruppen WHERE training_gruppe = 1 ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return []; }
}

/** Beitrag von $uid in $ordner holen oder anlegen */
function medien_beitrag(int $ordnerId, int $uid, ?string $verwendung = null, ?string $kommentar = null): array {
    $pdo = db();
    $st = $pdo->prepare("SELECT * FROM medien_beitraege WHERE ordner_id = ? AND user_id = ?");
    $st->execute([$ordnerId, $uid]);
    $b = $st->fetch(PDO::FETCH_ASSOC);
    if (!$b) {
        $pdo->prepare("INSERT INTO medien_beitraege (ordner_id, user_id, verwendung, kommentar) VALUES (?, ?, ?, ?)")
            ->execute([$ordnerId, $uid, $verwendung ?? '', $kommentar]);
        $st->execute([$ordnerId, $uid]);
        $b = $st->fetch(PDO::FETCH_ASSOC);
    }
    return $b;
}

/** Datei samt Ordner laden */
function medien_datei(int $id): ?array {
    $st = db()->prepare("SELECT d.*, o.titel AS ordner_titel, o.typ AS ordner_typ FROM medien_dateien d
                         JOIN medien_ordner o ON o.id = d.ordner_id WHERE d.id = ?");
    $st->execute([$id]);
    return $st->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Datei samt Thumbnail löschen (Platte + DB inkl. Verwendungen) */
function medien_datei_loeschen(array $d): void {
    foreach (['pfad', 'thumb_pfad', 'gross_pfad'] as $k) {
        if ($d[$k]) @unlink(medien_pfad($d[$k]));
    }
    @unlink(medien_pfad('teile/' . (int)$d['id'] . '.part'));
    $pdo = db();
    $pdo->prepare("DELETE FROM medien_verwendungen WHERE datei_id = ?")->execute([(int)$d['id']]);
    $pdo->prepare("DELETE FROM medien_dateien WHERE id = ?")->execute([(int)$d['id']]);
}

/** Beitrag (alle Dateien einer Person in einem Ordner) löschen */
function medien_beitrag_loeschen(int $beitragId): int {
    $st = db()->prepare("SELECT * FROM medien_dateien WHERE beitrag_id = ?");
    $st->execute([$beitragId]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) { medien_datei_loeschen($d); $n++; }
    db()->prepare("DELETE FROM medien_beitraege WHERE id = ?")->execute([$beitragId]);
    return $n;
}

/** Ganzen Ordner löschen */
function medien_ordner_loeschen(int $ordnerId): int {
    $st = db()->prepare("SELECT id FROM medien_beitraege WHERE ordner_id = ?");
    $st->execute([$ordnerId]);
    $n = 0;
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $bid) $n += medien_beitrag_loeschen((int)$bid);
    // Verwaiste Dateien ohne Beitrag (sollte es nicht geben) mitnehmen
    $st = db()->prepare("SELECT * FROM medien_dateien WHERE ordner_id = ?");
    $st->execute([$ordnerId]);
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) { medien_datei_loeschen($d); $n++; }
    db()->prepare("DELETE FROM medien_ordner WHERE id = ?")->execute([$ordnerId]);
    @rmdir(medien_pfad('o' . $ordnerId . '/thumbs'));
    @rmdir(medien_pfad('o' . $ordnerId));
    return $n;
}

/** Abgebrochene Uploads älter als 3 Tage aufräumen (läuft gelegentlich beim Upload-Start mit) */
function medien_aufraeumen(): void {
    $st = db()->query("SELECT * FROM medien_dateien WHERE status = 'upload' AND created_at < NOW() - INTERVAL 3 DAY LIMIT 50");
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $d) medien_datei_loeschen($d);
}

function medien_groesse_text(float $bytes): string {
    $e = ['B', 'KB', 'MB', 'GB', 'TB']; $i = 0;
    while ($bytes >= 1024 && $i < 4) { $bytes /= 1024; $i++; }
    return number_format($bytes, $i >= 2 ? 1 : 0, ',', '.') . ' ' . $e[$i];
}

/** Ausgabepuffer/Komprimierung abschalten, damit große Dateien direkt durchfließen */
function medien_stream_vorbereiten(): void {
    @set_time_limit(0);
    @ini_set('zlib.output_compression', '0');
    while (ob_get_level() > 0) @ob_end_clean();
    header('X-Accel-Buffering: no');
}

function medien_content_disposition(string $name, bool $download): string {
    $ascii = preg_replace('/[^\x20-\x7E]/', '_', $name);
    $ascii = str_replace(['"', '\\'], '_', $ascii);
    return ($download ? 'attachment' : 'inline') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($name);
}

/** Datei ausliefern, mit Range-Unterstützung (Video-Vorschau, abgebrochene Downloads) */
function medien_ausliefern(string $datei, string $mime, string $name, bool $download): void {
    if (!is_file($datei)) { http_response_code(404); echo 'Datei nicht gefunden'; exit; }
    medien_stream_vorbereiten();
    $size = filesize($datei);
    $von = 0; $bis = $size - 1;
    header('Accept-Ranges: bytes');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . medien_content_disposition($name, $download));
    header('Cache-Control: private, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/', $_SERVER['HTTP_RANGE'], $m)) {
        if ($m[1] === '' && $m[2] !== '') { $von = max(0, $size - (int)$m[2]); }
        else { $von = (int)$m[1]; if ($m[2] !== '') $bis = min((int)$m[2], $size - 1); }
        if ($von > $bis || $von >= $size) {
            http_response_code(416); header("Content-Range: bytes */$size"); exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $von-$bis/$size");
    }
    header('Content-Length: ' . ($bis - $von + 1));
    $fh = fopen($datei, 'rb');
    fseek($fh, $von);
    $rest = $bis - $von + 1;
    while ($rest > 0 && !feof($fh) && !connection_aborted()) {
        $buf = fread($fh, (int)min(1048576, $rest));
        if ($buf === false || $buf === '') break;
        echo $buf; flush();
        $rest -= strlen($buf);
    }
    fclose($fh);
    exit;
}

/**
 * ZIP-Stream ohne Zwischendatei (Methode "stored", Originale bleiben unverändert).
 * Größe und CRC32 stehen schon in der DB → Header können vorab geschrieben werden.
 * ZIP64 für Dateien/Archive über 4 GB.
 * $eintraege: [['pfad' => absolut, 'name' => 'Ordner/Datei.jpg', 'groesse' => int, 'crc32' => 'hex', 'zeit' => ts], ...]
 */
function medien_zip_stream(string $zipName, array $eintraege): void {
    medien_stream_vorbereiten();
    header('Content-Type: application/zip');
    header('Content-Disposition: ' . medien_content_disposition($zipName, true));
    header('Cache-Control: private, no-store');

    $offset = 0; $zentral = ''; $anzahl = 0;
    $raus = function (string $b) use (&$offset) { echo $b; $offset += strlen($b); };
    $namen = [];
    foreach ($eintraege as $e) {
        if (!is_file($e['pfad'])) continue;
        // doppelte Namen im Archiv vermeiden
        $name = $e['name'];
        $basis = $name; $i = 2;
        while (isset($namen[strtolower($name)])) {
            $p = pathinfo($basis);
            $name = ($p['dirname'] !== '.' ? $p['dirname'] . '/' : '') . $p['filename'] . " ($i)" . (isset($p['extension']) ? '.' . $p['extension'] : '');
            $i++;
        }
        $namen[strtolower($name)] = true;

        $size  = (int)$e['groesse'];
        $crc   = $e['crc32'] ? hexdec($e['crc32']) : 0;
        $t     = getdate($e['zeit'] ?: time());
        $dTime = ($t['hours'] << 11) | ($t['minutes'] << 5) | intdiv($t['seconds'], 2);
        $dDate = ((max(1980, $t['year']) - 1980) << 9) | ($t['mon'] << 5) | $t['mday'];
        $groß  = $size >= 0xFFFFFFFF;
        $lokal = $offset;

        $extra = $groß ? pack('vvPP', 0x0001, 16, $size, $size) : '';
        $raus(pack('VvvvvvVVVvv', 0x04034b50, $groß ? 45 : 20, 0x0800, 0, $dTime, $dDate, $crc,
                   $groß ? 0xFFFFFFFF : $size, $groß ? 0xFFFFFFFF : $size, strlen($name), strlen($extra)) . $name . $extra);

        $fh = fopen($e['pfad'], 'rb');
        while (!feof($fh)) {
            $buf = fread($fh, 1048576);
            if ($buf === false || $buf === '') break;
            $raus($buf);
            flush();
            if (connection_aborted()) { fclose($fh); exit; }
        }
        fclose($fh);

        $offGroß = $lokal >= 0xFFFFFFFF;
        $zExtra = '';
        if ($groß || $offGroß) {
            $felder = ($groß ? pack('PP', $size, $size) : '') . ($offGroß ? pack('P', $lokal) : '');
            $zExtra = pack('vv', 0x0001, strlen($felder)) . $felder;
        }
        $zentral .= pack('VvvvvvvVVVvvvvvVV', 0x02014b50, 45, ($groß || $offGroß) ? 45 : 20, 0x0800, 0, $dTime, $dDate, $crc,
                         $groß ? 0xFFFFFFFF : $size, $groß ? 0xFFFFFFFF : $size, strlen($name), strlen($zExtra), 0, 0, 0, 0,
                         $offGroß ? 0xFFFFFFFF : $lokal) . $name . $zExtra;
        $anzahl++;
    }

    $zStart = $offset;
    $zLen   = strlen($zentral);
    $raus($zentral);
    $zip64 = $zStart >= 0xFFFFFFFF || $anzahl >= 0xFFFF;
    if ($zip64) {
        $eocd64 = $offset;
        $raus(pack('VPvvVVPPPP', 0x06064b50, 44, 45, 45, 0, 0, $anzahl, $anzahl, $zLen, $zStart));
        $raus(pack('VVPV', 0x07064b50, 0, $eocd64, 1));
    }
    $raus(pack('VvvvvVVv', 0x06054b50, 0, 0, $zip64 ? 0xFFFF : $anzahl, $zip64 ? 0xFFFF : $anzahl,
               $zLen, $zip64 ? 0xFFFFFFFF : $zStart, 0));
    exit;
}

/** ZIP-Einträge für Dateien (fertig hochgeladen), gruppiert in Unterordner pro Ordner [+ Person] */
function medien_zip_eintraege(array $dateien, bool $mitOrdner): array {
    $out = [];
    foreach ($dateien as $d) {
        if ($d['status'] !== 'fertig' || !$d['pfad']) continue;
        $teile = [];
        if ($mitOrdner) $teile[] = medien_dateiname($d['ordner_titel'] ?? 'Ordner');
        if (($d['ordner_typ'] ?? '') === 'sammel' && !empty($d['user_name'])) $teile[] = medien_dateiname($d['user_name']);
        $teile[] = medien_dateiname($d['original_name']);
        $out[] = [
            'pfad'    => medien_pfad($d['pfad']),
            'name'    => implode('/', $teile),
            'groesse' => (int)$d['groesse'],
            'crc32'   => $d['crc32'],
            'zeit'    => strtotime($d['datei_datum'] ?: $d['fertig_am'] ?: 'now'),
        ];
    }
    return $out;
}

/** Bildnachweis-Text, z.B. "Foto: Iris Mathow" */
function medien_bildnachweis(array $d): string {
    return ($d['typ'] === 'video' ? 'Video: ' : 'Foto: ') . ($d['user_name'] ?? '');
}

/**
 * Verwendung festhalten (Vorstand) und die Personen per Push informieren.
 * @return array{erfasst:int, benachrichtigt:int}
 */
function medien_verwendung_erfassen(array $dateien, string $kanal, string $beschreibung, string $datum, ?string $link, bool $info, int $vonUid): array {
    $pdo = db();
    $ins = $pdo->prepare("INSERT INTO medien_verwendungen (datei_id, kanal, beschreibung, link, verwendet_am, erfasst_von, benachrichtigt)
                          VALUES (?, ?, ?, ?, ?, ?, ?)");
    $proPerson = [];
    foreach ($dateien as $d) {
        $ins->execute([(int)$d['id'], $kanal, mb_substr($beschreibung, 0, 255), $link, $datum, $vonUid, $info ? 1 : 0]);
        $proPerson[(int)$d['user_id']][] = $d;
    }
    $gepusht = 0;
    if ($info && $proPerson) {
        require_once __DIR__ . '/push.php';
        foreach ($proPerson as $pid => $liste) {
            if ($pid === $vonUid) continue;
            $n = count($liste);
            $was = $n === 1 ? ($liste[0]['typ'] === 'video' ? 'Dein Video wird' : 'Dein Foto wird') : "$n deiner Bilder/Videos werden";
            send_push('📣 ' . $was . ' verwendet', MEDIEN_VERWENDUNG[$kanal] . ': ' . $beschreibung . ' – danke!',
                      '#/medien?ordner=' . (int)$liste[0]['ordner_id'], null, null, [$pid]);
            $gepusht++;
        }
    }
    return ['erfasst' => count($dateien), 'benachrichtigt' => $gepusht];
}
