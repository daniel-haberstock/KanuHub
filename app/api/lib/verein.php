<?php
/**
 * Vereinsverwaltung: Mitgliedsarten, Beitragsordnung, Familien, Lagerplätze,
 * Beitragslauf, Forderungen/Offene Posten, Mahnwesen, SEPA-Lastschrift (pain.008),
 * Arbeitsstunden-Abrechnung, Listen/Verbandsmeldung.
 *
 * Mitglieder-Stammdaten (Name, Status, Mitgliedsnummer) liegen in der Fahrtenbuch-DB (members).
 * Alles Vereinsrechtliche liegt in der App-DB in Tabellen mit Präfix vv_.
 * Tabellen werden über vv_tabellen() angelegt (Doku: database/migrations/053_vereinsverwaltung.sql).
 *
 * Grundsätze:
 *  - Beträge sind Regeln mit gueltig_ab + Beschluss, keine Zahlen im Code.
 *  - Stichtag für Alter ist der 1. Januar des Beitragsjahres.
 *  - Kanuhub erzeugt Forderungen + SEPA-Datei; Buchhaltung bleibt beim Kassier (Export).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/settings.php';

/* ───────────────────────────── Schema ───────────────────────────── */

function vv_tabellen(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $pdo = db();
    $opt = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_mitgliedsarten (
        schluessel    VARCHAR(30) PRIMARY KEY,
        name          VARCHAR(80) NOT NULL,
        beschreibung  VARCHAR(255) NULL,
        ist_mitglied  TINYINT(1) NOT NULL DEFAULT 1,
        nach_alter    TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 = Kind/Jugend/Erwachsen wird automatisch aus dem Alter bestimmt',
        stimmrecht    ENUM('ja','ab16','nein') NOT NULL DEFAULT 'ja',
        bootsnutzung  TINYINT(1) NOT NULL DEFAULT 1,
        arbeitspflicht TINYINT(1) NOT NULL DEFAULT 1,
        sortierung    INT NOT NULL DEFAULT 0
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_beitragsregeln (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        art           VARCHAR(30) NOT NULL,
        beitrag       DECIMAL(10,2) NOT NULL DEFAULT 0,
        aufnahme      DECIMAL(10,2) NOT NULL DEFAULT 0,
        gueltig_ab    DATE NOT NULL,
        beschluss     VARCHAR(255) NULL COMMENT 'z.B. JHV 16.03.2025',
        INDEX (art, gueltig_ab)
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_gebuehren (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        typ           VARCHAR(30) NOT NULL COMMENT 'lager|spind|arbeitsstunde|mahnung|familie_deckel|familie_aufnahme',
        staffel       INT NOT NULL DEFAULT 1,
        betrag        DECIMAL(10,2) NOT NULL,
        gueltig_ab    DATE NOT NULL,
        beschluss     VARCHAR(255) NULL,
        INDEX (typ, staffel, gueltig_ab)
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_familien (
        id               INT AUTO_INCREMENT PRIMARY KEY,
        name             VARCHAR(120) NOT NULL,
        zahler_member_id INT NULL,
        notiz            VARCHAR(255) NULL,
        erstellt_am      DATETIME DEFAULT CURRENT_TIMESTAMP
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_mitglieder (
        member_id          INT PRIMARY KEY COMMENT 'Fahrtenbuch members.id',
        art                VARCHAR(30) NOT NULL DEFAULT 'erwachsen',
        geschlecht         ENUM('m','w','d') NULL,
        geburtsdatum       DATE NULL,
        eintritt           DATE NULL,
        austritt           DATE NULL,
        kuendigung_eingang DATE NULL,
        austritt_grund     VARCHAR(120) NULL,
        strasse            VARCHAR(150) NULL,
        plz                VARCHAR(10) NULL,
        ort                VARCHAR(100) NULL,
        land               VARCHAR(2) NOT NULL DEFAULT 'DE',
        telefon            VARCHAR(50) NULL,
        familie_id         INT NULL,
        zahlungsart        ENUM('lastschrift','ueberweisung') NOT NULL DEFAULT 'lastschrift',
        kontoinhaber       VARCHAR(120) NULL COMMENT 'leer = Mitglied selbst; bei Minderjährigen Erziehungsberechtigte',
        iban               VARCHAR(34) NULL,
        bic                VARCHAR(11) NULL,
        mandatsreferenz    VARCHAR(35) NULL,
        mandat_datum       DATE NULL,
        mandat_erstlastschrift TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1 = noch nie eingezogen (FRST)',
        befreiung_grund    VARCHAR(80) NULL COMMENT 'Vorstand, Partner Vorstand, Härtefall …',
        befreiung_bis      DATE NULL,
        nachweis_bis       DATE NULL COMMENT 'Ermäßigung: Nachweis Ausbildung/Studium gültig bis',
        aufnahme_status    ENUM('offen','rate1','bezahlt','keine') NOT NULL DEFAULT 'bezahlt',
        aufnahme_raten     TINYINT NOT NULL DEFAULT 1,
        arbeit_befreit     VARCHAR(80) NULL COMMENT 'Grund für Befreiung von Arbeitsstunden',
        ehrungen           VARCHAR(255) NULL,
        notizen            TEXT NULL,
        geaendert_am       DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        geaendert_von      VARCHAR(120) NULL,
        INDEX (familie_id), INDEX (art)
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_lagerplaetze (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        typ          ENUM('boot','spind') NOT NULL DEFAULT 'boot',
        bezeichnung  VARCHAR(100) NOT NULL,
        bereich      VARCHAR(80) NULL,
        boat_id      INT NULL COMMENT 'Fahrtenbuch boats.id (Privatboot)',
        member_id    INT NULL COMMENT 'Mieter (bei Spind oder Platz ohne Boot)',
        seit         DATE NULL,
        notiz        VARCHAR(255) NULL,
        INDEX (member_id), INDEX (boat_id)
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_warteliste (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        typ        ENUM('boot','spind') NOT NULL DEFAULT 'boot',
        member_id  INT NOT NULL,
        eingetragen DATE NOT NULL,
        notiz      VARCHAR(255) NULL
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_laeufe (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        typ         ENUM('beitrag','arbeitsstunden','sonstig') NOT NULL,
        jahr        INT NOT NULL,
        faellig_am  DATE NOT NULL,
        anzahl      INT NOT NULL DEFAULT 0,
        summe       DECIMAL(12,2) NOT NULL DEFAULT 0,
        storniert   TINYINT(1) NOT NULL DEFAULT 0,
        erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP,
        erstellt_von VARCHAR(120) NULL
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_forderungen (
        id            INT AUTO_INCREMENT PRIMARY KEY,
        rechnungsnr   VARCHAR(30) NOT NULL,
        lauf_id       INT NULL,
        zahler_id     INT NOT NULL COMMENT 'Fahrtenbuch members.id der zahlenden Person',
        member_id     INT NULL COMMENT 'Mitglied, auf das sich die Position bezieht',
        jahr          INT NOT NULL,
        typ           VARCHAR(30) NOT NULL COMMENT 'beitrag|aufnahme|lager|spind|arbeitsstunden|mahngebuehr|bankgebuehr|sonstiges',
        bezeichnung   VARCHAR(255) NOT NULL,
        betrag        DECIMAL(10,2) NOT NULL,
        faellig_am    DATE NOT NULL,
        status        ENUM('offen','bezahlt','storniert') NOT NULL DEFAULT 'offen',
        bezahlt_am    DATE NULL,
        zahlweg       VARCHAR(30) NULL,
        sepa_export_am DATETIME NULL,
        ruecklastschrift_am DATE NULL,
        mahnstufe     TINYINT NOT NULL DEFAULT 0,
        letzte_mahnung DATE NULL,
        notiz         VARCHAR(255) NULL,
        erstellt_am   DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX (rechnungsnr), INDEX (zahler_id), INDEX (status), INDEX (lauf_id)
    ) $opt");

    $pdo->exec("CREATE TABLE IF NOT EXISTS vv_mahnungen (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        rechnungsnr VARCHAR(30) NOT NULL,
        zahler_id   INT NOT NULL,
        stufe       TINYINT NOT NULL,
        datum       DATE NOT NULL,
        betrag_offen DECIMAL(10,2) NOT NULL,
        gebuehr     DECIMAL(10,2) NOT NULL DEFAULT 0,
        erstellt_von VARCHAR(120) NULL
    ) $opt");

    vv_standardwerte();
}

/** Legt beim ersten Start die Regeln aus Satzung/BGO (Stand 16.03.2025) an. */
function vv_standardwerte(): void {
    $pdo = db();
    if ((int)$pdo->query("SELECT COUNT(*) FROM vv_mitgliedsarten")->fetchColumn() === 0) {
        $arten = [
            // schluessel, name, beschreibung, ist_mitglied, nach_alter, stimmrecht, boot, arbeit, sort
            ['erwachsen',  'Erwachsener',        'ab 18 Jahren (Satzung § 4 Nr. 1)',                     1, 1, 'ja',   1, 1, 10],
            ['ermaessigt', 'Ermäßigt',           'über 18, in Ausbildung/Studium – Nachweis bis 1.3.',  1, 0, 'ja',   1, 1, 20],
            ['jugend',     'Jugendmitglied',     '10 bis 18 Jahre (Satzung § 4 Nr. 2)',                  1, 1, 'ab16', 1, 1, 30],
            ['kind',       'Kind',               'unter 10 Jahren, beitragsfrei (BGO § 4)',              1, 1, 'nein', 1, 0, 40],
            ['passiv',     'Passives Mitglied',  'fördernd, keine Bootsnutzung (Satzung § 4 Nr. 3)',     1, 0, 'nein', 0, 0, 50],
            ['ausserord',  'Außerordentlich',    'Förderer, natürliche/juristische Person (§ 4 Nr. 4)',  1, 0, 'nein', 0, 0, 60],
            ['ehren',      'Ehrenmitglied',      'durch Beschluss der MV, beitragsfrei (§ 4 Nr. 5)',     1, 0, 'ja',   1, 0, 70],
            ['gast',       'Gast / Interessent', 'kein Mitglied (Schnupperpaddler, Kontakt)',            0, 0, 'nein', 0, 0, 90],
        ];
        $st = $pdo->prepare("INSERT INTO vv_mitgliedsarten (schluessel,name,beschreibung,ist_mitglied,nach_alter,stimmrecht,bootsnutzung,arbeitspflicht,sortierung) VALUES (?,?,?,?,?,?,?,?,?)");
        foreach ($arten as $a) $st->execute($a);
    }
    if ((int)$pdo->query("SELECT COUNT(*) FROM vv_beitragsregeln")->fetchColumn() === 0) {
        $b = 'JHV 16.03.2025 (BGO § 4)';
        $regeln = [
            ['erwachsen', 90, 250], ['ermaessigt', 65, 250], ['jugend', 45, 0], ['kind', 0, 0],
            ['passiv', 53, 0], ['ausserord', 0, 0], ['ehren', 0, 0], ['gast', 0, 0],
        ];
        $st = $pdo->prepare("INSERT INTO vv_beitragsregeln (art,beitrag,aufnahme,gueltig_ab,beschluss) VALUES (?,?,?,'2025-01-01',?)");
        foreach ($regeln as $r) $st->execute([$r[0], $r[1], $r[2], $b]);
    }
    if ((int)$pdo->query("SELECT COUNT(*) FROM vv_gebuehren")->fetchColumn() === 0) {
        $g = [
            ['lager', 1, 50, 'BGO § 10'], ['lager', 2, 75, 'BGO § 10'], ['lager', 3, 100, 'BGO § 10'],
            ['spind', 1, 25, 'BGO § 11'],
            ['arbeitsstunde', 1, 20, 'Vorstandssitzung 06.03.2025 (BGO § 9)'],
            ['mahnung', 1, 12, 'BGO § 6'],
            ['familie_deckel', 1, 210, 'JHV 16.03.2025 (BGO § 4)'],
            ['familie_aufnahme', 1, 350, 'JHV 16.03.2025 (BGO § 4)'],
        ];
        $st = $pdo->prepare("INSERT INTO vv_gebuehren (typ,staffel,betrag,gueltig_ab,beschluss) VALUES (?,?,?,'2025-01-01',?)");
        foreach ($g as $r) $st->execute($r);
    }
}

/* ───────────────────────────── Einstellungen ───────────────────────────── */

function vv_einstellungen_def(): array {
    return [
        'vv_glaeubiger_id'   => ['Gläubiger-ID (SEPA)', 'DE98ZZZ09999999999', 'Von der Bundesbank vergeben'],
        'vv_konto_inhaber'   => ['Kontoinhaber Verein', CLUB_NAME, ''],
        'vv_konto_iban'      => ['IBAN Vereinskonto', '', ''],
        'vv_konto_bic'       => ['BIC Vereinskonto', '', ''],
        'vv_faelligkeit'     => ['Beitrag fällig am (TT.MM.)', '01.03.', 'BGO: 1. März'],
        'vv_alter_jugend'    => ['Jugendmitglied ab Alter', '10', 'Satzung § 4 Nr. 2'],
        'vv_alter_erwachsen' => ['Erwachsener ab Alter (am 1.1.)', '18', 'Im Folgejahr des 18. Geburtstags'],
        'vv_arbeit_soll'     => ['Arbeitsstunden pro Jahr', '10', 'BGO § 9'],
        'vv_arbeit_alter_von'=> ['Arbeitspflicht ab Alter', '16', 'vollendetes 16. Lebensjahr'],
        'vv_arbeit_alter_bis'=> ['Arbeitspflicht bis unter Alter', '63', 'bis zum vollendeten 63. Lebensjahr'],
        'vv_befreiung_arbeit'=> ['Beitragsbefreiung gilt auch für Arbeitsstunden (0/1)', '0', 'Offene Frage C5'],
        'vv_kuendigung_frist'=> ['Kündigung bis (TT.MM.) zum Jahresende', '30.09.', 'Satzung: 3 Monate'],
        'vv_ausschluss_monate'=>['Ausschluss möglich nach Monaten Rückstand', '6', 'Satzung § 16'],
        'vv_mahn_tage'       => ['Tage zwischen Mahnstufen', '14', ''],
    ];
}

function vv_set(string $key): string {
    $def = vv_einstellungen_def()[$key][1] ?? '';
    return (string)(app_setting($key, $def) ?? $def);
}

function vv_datum_im_jahr(string $ttmm, int $jahr): string {
    [$t, $m] = array_map('intval', explode('.', trim($ttmm, '. ')) + [1, 1]);
    return sprintf('%04d-%02d-%02d', $jahr, max(1, min(12, $m)), max(1, min(31, $t)));
}

/* ───────────────────────────── Helfer ───────────────────────────── */

function vv_d(?string $d): string { return $d ? date('d.m.Y', strtotime($d)) : ''; }

function vv_euro($v): string { return number_format((float)$v, 2, ',', '.') . ' €'; }

function vv_alter(?string $geb, string $stichtag): ?int {
    if (!$geb) return null;
    try { return (new DateTime($geb))->diff(new DateTime($stichtag))->y; } catch (Throwable $e) { return null; }
}

function vv_arten(): array {
    vv_tabellen();
    $r = [];
    foreach (db()->query("SELECT * FROM vv_mitgliedsarten ORDER BY sortierung, name") as $a) $r[$a['schluessel']] = $a;
    return $r;
}

/** Gültige Beitragsregel einer Art zum Stichtag. */
function vv_regel(string $art, string $stichtag): array {
    $st = db()->prepare("SELECT * FROM vv_beitragsregeln WHERE art=? AND gueltig_ab<=? ORDER BY gueltig_ab DESC, id DESC LIMIT 1");
    $st->execute([$art, $stichtag]);
    return $st->fetch() ?: ['beitrag' => 0, 'aufnahme' => 0, 'beschluss' => 'keine Regel'];
}

function vv_gebuehr(string $typ, int $staffel, string $stichtag): float {
    $st = db()->prepare("SELECT betrag FROM vv_gebuehren WHERE typ=? AND staffel<=? AND gueltig_ab<=? ORDER BY staffel DESC, gueltig_ab DESC, id DESC LIMIT 1");
    $st->execute([$typ, $staffel, $stichtag]);
    $v = $st->fetchColumn();
    return $v === false ? 0.0 : (float)$v;
}

function vv_status_zu_art(?string $status): string {
    return match ($status) {
        'Jugendmitglied' => 'jugend',
        'Passiv'         => 'passiv',
        'Ehrenmitglied'  => 'ehren',
        'Gastmitglied'   => 'gast',
        default          => 'erwachsen',
    };
}

function vv_art_zu_status(string $art): string {
    return match ($art) {
        'jugend', 'kind' => 'Jugendmitglied',
        'passiv', 'ausserord' => 'Passiv',
        'ehren'  => 'Ehrenmitglied',
        'gast'   => 'Gastmitglied',
        default  => 'Aktiv',
    };
}

/**
 * Legt für jedes Fahrtenbuch-Mitglied einen vv_mitglieder-Datensatz an (falls fehlend)
 * und übernimmt beim ersten Mal Lagerplätze aus boats.storage_location.
 */
function vv_sync(): int {
    vv_tabellen();
    $pdo = db();
    $fb  = fb_db();
    $vorhanden = array_flip($pdo->query("SELECT member_id FROM vv_mitglieder")->fetchAll(PDO::FETCH_COLUMN));
    $geb = [];
    foreach ($pdo->query("SELECT user_id, geburtstag, telefon FROM bekannte_nutzer") as $r) $geb[(int)$r['user_id']] = $r;
    $ins = $pdo->prepare("INSERT INTO vv_mitglieder (member_id, art, geschlecht, geburtsdatum, eintritt, austritt, telefon, mandatsreferenz, aufnahme_status) VALUES (?,?,?,?,?,?,?,?, 'bezahlt')");
    $neu = 0;
    foreach ($fb->query("SELECT id, salutation, status, membership_no, valid_until FROM members") as $m) {
        $id = (int)$m['id'];
        if (isset($vorhanden[$id])) continue;
        $g = $geb[$id] ?? [];
        $sex = match ($m['salutation']) { 'Herr' => 'm', 'Frau' => 'w', 'Divers' => 'd', default => null };
        $ins->execute([
            $id, vv_status_zu_art($m['status']), $sex, $g['geburtstag'] ?? null,
            null /* Eintritt: created_at im Fahrtenbuch ist NICHT das Eintrittsdatum → bitte pflegen */, $m['valid_until'],
            $g['telefon'] ?? null, $m['membership_no'] ? 'MV-' . $m['membership_no'] : null,
        ]);
        $neu++;
    }
    // Kinder/Jugend aus Alter ableiten (nur beim Erstimport sinnvoll, schadet sonst nicht)
    if ($neu > 0) {
        $pdo->exec("UPDATE vv_mitglieder SET art='kind' WHERE art IN ('erwachsen','jugend') AND geburtsdatum IS NOT NULL AND TIMESTAMPDIFF(YEAR, geburtsdatum, MAKEDATE(YEAR(CURDATE()),1)) < " . (int)vv_set('vv_alter_jugend'));
        $pdo->exec("UPDATE vv_mitglieder SET aufnahme_status='keine' WHERE art IN ('jugend','kind','passiv','ehren','gast','ausserord') AND aufnahme_status='bezahlt'");
    }
    // Lagerplätze aus dem Fahrtenbuch übernehmen (nur wenn noch keine existieren)
    if ((int)$pdo->query("SELECT COUNT(*) FROM vv_lagerplaetze")->fetchColumn() === 0) {
        $st = $pdo->prepare("INSERT INTO vv_lagerplaetze (typ, bezeichnung, bereich, boat_id, seit) VALUES ('boot', ?, ?, ?, CURDATE())");
        foreach ($fb->query("SELECT id, storage_location FROM boats WHERE owner_member_id IS NOT NULL AND storage_location IS NOT NULL AND storage_location <> '' AND (valid_until IS NULL OR valid_until >= CURDATE())") as $b) {
            $bereich = trim(explode(',', $b['storage_location'])[0]);
            $st->execute([$b['storage_location'], $bereich, (int)$b['id']]);
        }
    }
    return $neu;
}

/**
 * Alle Mitglieder zusammengeführt (Fahrtenbuch + Vereinsdaten).
 * @return array<int,array> member_id => Datensatz
 */
function vv_mitglieder(bool $mitAusgetretenen = true): array {
    vv_sync();
    $vv = [];
    foreach (db()->query("SELECT * FROM vv_mitglieder") as $r) $vv[(int)$r['member_id']] = $r;
    $out = [];
    foreach (fb_db()->query("SELECT id, first_name, last_name, salutation, status, membership_no, email, valid_until FROM members ORDER BY last_name, first_name") as $m) {
        $id = (int)$m['id'];
        $r  = array_merge($vv[$id] ?? [], $m);
        $r['member_id'] = $id;
        $r['name'] = trim($m['first_name'] . ' ' . $m['last_name']);
        if (!$mitAusgetretenen && !empty($r['austritt']) && $r['austritt'] < date('Y-m-d')) continue;
        $out[$id] = $r;
    }
    return $out;
}

/** Ist das Mitglied im Jahr (irgendwann) Mitglied? */
function vv_mitglied_im_jahr(array $m, int $jahr): bool {
    if (!empty($m['eintritt']) && $m['eintritt'] > "$jahr-12-31") return false;
    if (!empty($m['austritt']) && $m['austritt'] < "$jahr-01-01") return false;
    return true;
}

/**
 * Effektive Mitgliedsart für das Beitragsjahr (Alter am 1.1., Ermäßigungsnachweis bis Fälligkeit).
 * @return array{0:string,1:?string} [art, hinweis]
 */
function vv_effektive_art(array $m, int $jahr, array $arten): array {
    $art = $m['art'] ?? 'erwachsen';
    $stichtag = "$jahr-01-01";
    $alter = vv_alter($m['geburtsdatum'] ?? null, $stichtag);
    $jugAb = (int)vv_set('vv_alter_jugend');
    $erwAb = (int)vv_set('vv_alter_erwachsen');
    $hinweis = null;
    if (!empty($arten[$art]['nach_alter']) || $art === 'ermaessigt') {
        if ($alter === null) {
            $hinweis = 'Geburtsdatum fehlt';
        } elseif ($alter < $jugAb) {
            $art = 'kind';
        } elseif ($alter < $erwAb) {
            $art = 'jugend';
        } elseif ($art === 'ermaessigt') {
            $frist = vv_datum_im_jahr(vv_set('vv_faelligkeit'), $jahr);
            if (empty($m['nachweis_bis']) || $m['nachweis_bis'] < $frist) {
                $art = 'erwachsen';
                $hinweis = 'Ermäßigungsnachweis fehlt/abgelaufen → Erwachsenenbeitrag';
            }
        } else {
            $art = 'erwachsen';
        }
    }
    return [$art, $hinweis];
}

function vv_befreit(array $m, int $jahr): bool {
    return !empty($m['befreiung_grund']) && (empty($m['befreiung_bis']) || $m['befreiung_bis'] >= "$jahr-01-01");
}

/** Lagerplätze/Spinde je Mitglied: member_id => ['boot'=>[...], 'spind'=>[...]] */
function vv_belegung(): array {
    vv_tabellen();
    $owner = [];
    foreach (fb_db()->query("SELECT id, boat_name, owner_member_id FROM boats WHERE owner_member_id IS NOT NULL") as $b) {
        $owner[(int)$b['id']] = ['member' => (int)$b['owner_member_id'], 'boot' => $b['boat_name']];
    }
    $r = [];
    foreach (db()->query("SELECT * FROM vv_lagerplaetze ORDER BY typ, bereich, bezeichnung") as $p) {
        $mid = $p['member_id'] ? (int)$p['member_id'] : ($p['boat_id'] && isset($owner[(int)$p['boat_id']]) ? $owner[(int)$p['boat_id']]['member'] : null);
        if (!$mid) continue;
        $p['boot_name'] = $p['boat_id'] ? ($owner[(int)$p['boat_id']]['boot'] ?? null) : null;
        $r[$mid][$p['typ']][] = $p;
    }
    return $r;
}

/* ───────────────────────────── Beitragslauf ───────────────────────────── */

/**
 * Berechnet den Beitragslauf eines Jahres (ohne zu speichern).
 * @return array{rechnungen:array, summe:float, hinweise:array, faellig:string}
 */
function vv_beitragslauf_berechnen(int $jahr): array {
    $arten   = vv_arten();
    $alle    = vv_mitglieder();
    $beleg   = vv_belegung();
    $stich   = "$jahr-01-01";
    $faellig = vv_datum_im_jahr(vv_set('vv_faelligkeit'), $jahr);
    $familien = [];
    foreach (db()->query("SELECT * FROM vv_familien") as $f) $familien[(int)$f['id']] = $f;

    $rech = [];      // key => rechnung
    $famBeitrag = []; // familie_id => [summe, rechnungskey]
    $famAufnahme = [];
    $hinweiseGes = [];

    foreach ($alle as $id => $m) {
        if (!vv_mitglied_im_jahr($m, $jahr)) continue;
        [$art, $hinweis] = vv_effektive_art($m, $jahr, $arten);
        if (empty($arten[$art]['ist_mitglied'])) continue;

        $famId = $m['familie_id'] ? (int)$m['familie_id'] : null;
        $zahler = $famId && !empty($familien[$famId]['zahler_member_id']) ? (int)$familien[$famId]['zahler_member_id'] : $id;
        if ($famId && empty($familien[$famId]['zahler_member_id'])) $hinweiseGes[] = "Familie „{$familien[$famId]['name']}“ hat keine zahlende Person – Rechnung an {$m['name']}.";
        $key = $famId ? "F$famId" : "M$id";
        if (!isset($rech[$key])) {
            $z = $alle[$zahler] ?? $m;
            $rech[$key] = [
                'key' => $key, 'zahler_id' => $zahler, 'zahler_name' => $z['name'],
                'familie' => $famId ? $familien[$famId]['name'] : null, 'familie_id' => $famId,
                'zahlungsart' => $z['zahlungsart'] ?? 'lastschrift',
                'mandat_ok' => ($z['zahlungsart'] ?? '') === 'lastschrift' && !empty($z['iban']) && !empty($z['mandatsreferenz']) && !empty($z['mandat_datum']),
                'positionen' => [], 'hinweise' => [], 'summe' => 0.0,
            ];
            if (($z['zahlungsart'] ?? '') === 'lastschrift' && !$rech[$key]['mandat_ok']) $rech[$key]['hinweise'][] = 'SEPA-Mandat unvollständig (IBAN/Referenz/Datum)';
        }
        if ($hinweis) $rech[$key]['hinweise'][] = "{$m['name']}: $hinweis";

        $regel = vv_regel($art, $stich);
        $artName = $arten[$art]['name'] ?? $art;

        // Grundbeitrag
        if (vv_befreit($m, $jahr)) {
            $rech[$key]['positionen'][] = ['member_id' => $id, 'typ' => 'beitrag', 'bezeichnung' => "Mitgliedsbeitrag $jahr – {$m['name']} ($artName) – befreit: {$m['befreiung_grund']}", 'betrag' => 0.0];
        } else {
            $rech[$key]['positionen'][] = ['member_id' => $id, 'typ' => 'beitrag', 'bezeichnung' => "Mitgliedsbeitrag $jahr – {$m['name']} ($artName)", 'betrag' => (float)$regel['beitrag']];
            if ($famId) $famBeitrag[$famId] = ($famBeitrag[$famId] ?? 0) + (float)$regel['beitrag'];
        }

        // Aufnahmegebühr
        $aStatus = $m['aufnahme_status'] ?? 'bezahlt';
        if (in_array($aStatus, ['offen', 'rate1'], true)) {
            $raten = max(1, (int)($m['aufnahme_raten'] ?? 1));
            if ($famId) {
                $famAufnahme[$famId] = ['raten' => $raten, 'status' => $aStatus, 'key' => $key];
            } elseif ((float)$regel['aufnahme'] > 0) {
                $voll = (float)$regel['aufnahme'];
                $betr = $raten > 1 ? round($voll / $raten, 2) : $voll;
                $txt = $raten > 1 ? ($aStatus === 'offen' ? '1. Rate' : '2. Rate') : 'einmalig';
                $rech[$key]['positionen'][] = ['member_id' => $id, 'typ' => 'aufnahme', 'bezeichnung' => "Aufnahmegebühr – {$m['name']} ($txt)", 'betrag' => $betr, 'aufnahme_next' => ($raten > 1 && $aStatus === 'offen') ? 'rate1' : 'bezahlt'];
            }
        }

        // Lagerplätze (Staffel pro Person) und Spinde
        $n = 0;
        foreach ($beleg[$id]['boot'] ?? [] as $p) {
            $n++;
            $betr = vv_gebuehr('lager', min($n, 3), $stich);
            $rech[$key]['positionen'][] = ['member_id' => $id, 'typ' => 'lager', 'bezeichnung' => "Bootslagerplatz $n: {$p['bezeichnung']}" . ($p['boot_name'] ? " ({$p['boot_name']})" : '') . " – {$m['name']}", 'betrag' => $betr];
        }
        if ($n > 3) $rech[$key]['hinweise'][] = "{$m['name']} hat $n Lagerplätze (BGO § 10: max. 3)";
        foreach ($beleg[$id]['spind'] ?? [] as $p) {
            $rech[$key]['positionen'][] = ['member_id' => $id, 'typ' => 'spind', 'bezeichnung' => "Spind {$p['bezeichnung']} – {$m['name']}", 'betrag' => vv_gebuehr('spind', 1, $stich)];
        }
    }

    // Familiendeckel
    $deckel = vv_gebuehr('familie_deckel', 1, $stich);
    foreach ($famBeitrag as $fid => $summe) {
        $key = "F$fid";
        if ($deckel > 0 && $summe > $deckel && isset($rech[$key])) {
            $rech[$key]['positionen'][] = ['member_id' => null, 'typ' => 'beitrag', 'bezeichnung' => 'Familienermäßigung (Deckel ' . vv_euro($deckel) . ')', 'betrag' => round($deckel - $summe, 2)];
        }
    }
    // Familien-Aufnahmegebühr (einmal pro Familie)
    $famAufBetrag = vv_gebuehr('familie_aufnahme', 1, $stich);
    foreach ($famAufnahme as $fid => $fa) {
        if ($famAufBetrag <= 0) continue;
        $betr = $fa['raten'] > 1 ? round($famAufBetrag / $fa['raten'], 2) : $famAufBetrag;
        $txt = $fa['raten'] > 1 ? ($fa['status'] === 'offen' ? '1. Rate' : '2. Rate') : 'einmalig';
        $rech[$fa['key']]['positionen'][] = ['member_id' => null, 'typ' => 'aufnahme', 'bezeichnung' => "Aufnahmegebühr Familie ($txt)", 'betrag' => $betr, 'familie_aufnahme' => $fid, 'aufnahme_next' => ($fa['raten'] > 1 && $fa['status'] === 'offen') ? 'rate1' : 'bezahlt'];
    }

    $summe = 0.0;
    foreach ($rech as &$r) {
        $r['summe'] = round(array_sum(array_column($r['positionen'], 'betrag')), 2);
        $summe += $r['summe'];
    }
    unset($r);
    uasort($rech, fn($a, $b) => strcmp($a['zahler_name'], $b['zahler_name']));
    return ['rechnungen' => array_values($rech), 'summe' => round($summe, 2), 'hinweise' => array_values(array_unique($hinweiseGes)), 'faellig' => $faellig];
}

function vv_lauf_existiert(string $typ, int $jahr): ?array {
    $st = db()->prepare("SELECT * FROM vv_laeufe WHERE typ=? AND jahr=? AND storniert=0 ORDER BY id DESC LIMIT 1");
    $st->execute([$typ, $jahr]);
    return $st->fetch() ?: null;
}

function vv_naechste_rechnungsnr(string $prefix, int $jahr): string {
    $st = db()->prepare("SELECT rechnungsnr FROM vv_forderungen WHERE rechnungsnr LIKE ? ORDER BY CAST(SUBSTRING_INDEX(rechnungsnr,'-',-1) AS UNSIGNED) DESC LIMIT 1");
    $st->execute(["$prefix$jahr-%"]);
    $letzte = $st->fetchColumn();
    $n = $letzte ? (int)substr(strrchr($letzte, '-'), 1) + 1 : 1;
    return sprintf('%s%d-%04d', $prefix, $jahr, $n);
}

/** Speichert einen berechneten Lauf als Forderungen. Gibt lauf_id zurück. */
function vv_lauf_buchen(string $typ, int $jahr, array $rechnungen, string $faellig, string $wer): int {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO vv_laeufe (typ, jahr, faellig_am, erstellt_von) VALUES (?,?,?,?)")->execute([$typ, $jahr, $faellig, $wer]);
        $lauf = (int)$pdo->lastInsertId();
        $prefix = $typ === 'arbeitsstunden' ? 'A' : 'B';
        $ins = $pdo->prepare("INSERT INTO vv_forderungen (rechnungsnr, lauf_id, zahler_id, member_id, jahr, typ, bezeichnung, betrag, faellig_am, status, bezahlt_am, zahlweg) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)");
        $updAuf = $pdo->prepare("UPDATE vv_mitglieder SET aufnahme_status=? WHERE member_id=?");
        $updFamAuf = $pdo->prepare("UPDATE vv_mitglieder SET aufnahme_status=? WHERE familie_id=? AND aufnahme_status IN ('offen','rate1')");
        $anzahl = 0; $summe = 0.0;
        foreach ($rechnungen as $r) {
            if (abs($r['summe']) < 0.005 && !array_filter($r['positionen'], fn($p) => $p['betrag'] != 0)) continue;
            $nr = vv_naechste_rechnungsnr($prefix, $jahr);
            foreach ($r['positionen'] as $p) {
                $null = abs((float)$p['betrag']) < 0.005;
                $ins->execute([$nr, $lauf, $r['zahler_id'], $p['member_id'], $jahr, $p['typ'], mb_substr($p['bezeichnung'], 0, 255), $p['betrag'], $faellig,
                               $null ? 'bezahlt' : 'offen', $null ? $faellig : null, $null ? 'kostenfrei' : null]);
                if (!empty($p['aufnahme_next'])) {
                    if (!empty($p['familie_aufnahme'])) $updFamAuf->execute([$p['aufnahme_next'], $p['familie_aufnahme']]);
                    elseif ($p['member_id']) $updAuf->execute([$p['aufnahme_next'], $p['member_id']]);
                }
            }
            $anzahl++; $summe += $r['summe'];
        }
        $pdo->prepare("UPDATE vv_laeufe SET anzahl=?, summe=? WHERE id=?")->execute([$anzahl, round($summe, 2), $lauf]);
        $pdo->commit();
        return $lauf;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

/** Storniert einen Lauf (nur offene, nicht exportierte Positionen). */
function vv_lauf_stornieren(int $laufId): int {
    $pdo = db();
    $st = $pdo->prepare("SELECT COUNT(*) FROM vv_forderungen WHERE lauf_id=? AND (sepa_export_am IS NOT NULL OR (status='bezahlt' AND zahlweg<>'kostenfrei'))");
    $st->execute([$laufId]);
    if ((int)$st->fetchColumn() > 0) throw new RuntimeException('Lauf enthält bereits exportierte oder bezahlte Positionen – bitte einzeln stornieren.');
    $pdo->prepare("UPDATE vv_forderungen SET status='storniert' WHERE lauf_id=?")->execute([$laufId]);
    $pdo->prepare("UPDATE vv_laeufe SET storniert=1 WHERE id=?")->execute([$laufId]);
    return 1;
}

/* ───────────────────────────── Arbeitsstunden ───────────────────────────── */

function vv_arbeitsstunden_berechnen(int $jahr): array {
    $arten = vv_arten();
    $alle  = vv_mitglieder();
    $stich = "$jahr-01-01";
    $soll  = (float)vv_set('vv_arbeit_soll');
    $von   = (int)vv_set('vv_arbeit_alter_von');
    $bis   = (int)vv_set('vv_arbeit_alter_bis');
    $satz  = vv_gebuehr('arbeitsstunde', 1, $stich);
    $befrArbeit = vv_set('vv_befreiung_arbeit') === '1';
    $ist = [];
    $st = fb_db()->prepare("SELECT member_id, SUM(hours) h FROM work_hours WHERE YEAR(work_date)=? GROUP BY member_id");
    $st->execute([$jahr]);
    foreach ($st as $r) $ist[(int)$r['member_id']] = (float)$r['h'];

    $zeilen = [];
    foreach ($alle as $id => $m) {
        if (!vv_mitglied_im_jahr($m, $jahr)) continue;
        [$art] = vv_effektive_art($m, $jahr, $arten);
        if (empty($arten[$art]['ist_mitglied'])) continue;
        $alter = vv_alter($m['geburtsdatum'] ?? null, $stich);
        $grund = null;
        if (empty($arten[$art]['arbeitspflicht'])) $grund = 'Mitgliedsart ohne Arbeitspflicht';
        elseif ($alter === null) $grund = 'Geburtsdatum fehlt';
        elseif ($alter < $von) $grund = "unter $von Jahren";
        elseif ($alter >= $bis) $grund = "$bis Jahre oder älter";
        elseif (!empty($m['arbeit_befreit'])) $grund = 'befreit: ' . $m['arbeit_befreit'];
        elseif ($befrArbeit && vv_befreit($m, $jahr)) $grund = 'Beitragsbefreiung: ' . $m['befreiung_grund'];
        elseif (!empty($m['eintritt']) && $m['eintritt'] > "$jahr-06-30") $grund = 'Eintritt im 2. Halbjahr';
        $s = $grund ? 0.0 : $soll;
        $i = $ist[$id] ?? 0.0;
        $fehl = max(0.0, $s - $i);
        $zeilen[] = ['member_id' => $id, 'name' => $m['name'], 'alter' => $alter, 'art' => $arten[$art]['name'] ?? $art,
                     'soll' => $s, 'ist' => $i, 'fehl' => $fehl, 'betrag' => round($fehl * $satz, 2), 'grund' => $grund,
                     'familie_id' => $m['familie_id'] ?? null];
    }
    return ['zeilen' => $zeilen, 'satz' => $satz, 'soll' => $soll];
}

/** Wandelt Arbeitsstunden-Zeilen in Rechnungen (Zahler = Familienzahler oder Mitglied). */
function vv_arbeitsstunden_rechnungen(int $jahr, array $zeilen): array {
    $alle = vv_mitglieder();
    $fam = [];
    foreach (db()->query("SELECT id, zahler_member_id FROM vv_familien") as $f) $fam[(int)$f['id']] = (int)$f['zahler_member_id'];
    $r = [];
    foreach ($zeilen as $z) {
        if ($z['betrag'] <= 0) continue;
        $zahler = $z['familie_id'] && !empty($fam[(int)$z['familie_id']]) ? $fam[(int)$z['familie_id']] : $z['member_id'];
        $r[$zahler] ??= ['zahler_id' => $zahler, 'zahler_name' => $alle[$zahler]['name'] ?? '?', 'positionen' => [], 'summe' => 0];
        $r[$zahler]['positionen'][] = ['member_id' => $z['member_id'], 'typ' => 'arbeitsstunden',
            'bezeichnung' => sprintf('Ersatz Arbeitsstunden %d – %s: %s h fehlend', $jahr, $z['name'], rtrim(rtrim(number_format($z['fehl'], 1, ',', ''), '0'), ',')),
            'betrag' => $z['betrag']];
        $r[$zahler]['summe'] += $z['betrag'];
    }
    return array_values($r);
}

/* ───────────────────────────── Offene Posten / Mahnwesen ───────────────────────────── */

/** Offene Rechnungen gruppiert: rechnungsnr => [...] */
function vv_offene_rechnungen(?string $filter = null): array {
    vv_tabellen();
    $sql = "SELECT rechnungsnr, zahler_id, MIN(jahr) jahr, MIN(faellig_am) faellig_am, SUM(betrag) offen, MAX(mahnstufe) mahnstufe,
                   MAX(letzte_mahnung) letzte_mahnung, MAX(sepa_export_am) sepa_export_am, MAX(ruecklastschrift_am) ruecklastschrift_am,
                   COUNT(*) positionen, GROUP_CONCAT(DISTINCT typ) typen
            FROM vv_forderungen WHERE status='offen' GROUP BY rechnungsnr, zahler_id ORDER BY faellig_am, rechnungsnr";
    $alle = vv_mitglieder();
    $out = [];
    foreach (db()->query($sql) as $r) {
        $z = $alle[(int)$r['zahler_id']] ?? [];
        $r['zahler_name'] = $z['name'] ?? ('#' . $r['zahler_id']);
        $r['email'] = $z['email'] ?? null;
        $r['zahlungsart'] = $z['zahlungsart'] ?? 'lastschrift';
        $r['mandat_ok'] = ($z['zahlungsart'] ?? '') === 'lastschrift' && !empty($z['iban']) && !empty($z['mandatsreferenz']) && !empty($z['mandat_datum']);
        $r['ueberfaellig_tage'] = max(0, (int)floor((time() - strtotime($r['faellig_am'])) / 86400));
        $r['ausschluss'] = $r['ueberfaellig_tage'] > 30 * (int)vv_set('vv_ausschluss_monate') && (int)$r['mahnstufe'] >= 1;
        if ($filter === 'ueberfaellig' && $r['ueberfaellig_tage'] <= 0) continue;
        if ($filter === 'lastschrift' && !($r['mandat_ok'] && !$r['sepa_export_am'])) continue;
        $out[] = $r;
    }
    return $out;
}

function vv_positionen(string $rechnungsnr): array {
    $st = db()->prepare("SELECT * FROM vv_forderungen WHERE rechnungsnr=? ORDER BY id");
    $st->execute([$rechnungsnr]);
    return $st->fetchAll();
}

function vv_rechnung_bezahlt(string $nr, string $datum, string $zahlweg): void {
    db()->prepare("UPDATE vv_forderungen SET status='bezahlt', bezahlt_am=?, zahlweg=? WHERE rechnungsnr=? AND status='offen'")->execute([$datum, $zahlweg, $nr]);
}

/** Rücklastschrift: Rechnung wieder offen + Bankgebühr als neue Position. */
function vv_ruecklastschrift(string $nr, float $bankgebuehr, string $datum): void {
    $pdo = db();
    $pos = vv_positionen($nr);
    if (!$pos) throw new RuntimeException('Rechnung nicht gefunden');
    $pdo->prepare("UPDATE vv_forderungen SET status='offen', bezahlt_am=NULL, zahlweg=NULL, sepa_export_am=NULL, ruecklastschrift_am=? WHERE rechnungsnr=? AND status IN ('offen','bezahlt') AND typ NOT IN ('bankgebuehr','mahngebuehr')")->execute([$datum, $nr]);
    if ($bankgebuehr > 0) {
        $pdo->prepare("INSERT INTO vv_forderungen (rechnungsnr, zahler_id, jahr, typ, bezeichnung, betrag, faellig_am, ruecklastschrift_am) VALUES (?,?,?,?,?,?,?,?)")
            ->execute([$nr, $pos[0]['zahler_id'], $pos[0]['jahr'], 'bankgebuehr', 'Bankgebühr Rücklastschrift vom ' . date('d.m.Y', strtotime($datum)), $bankgebuehr, $datum, $datum]);
    }
    // Erste Lastschrift fehlgeschlagen → nächster Einzug wieder als FRST
    $pdo->prepare("UPDATE vv_mitglieder SET mandat_erstlastschrift=1 WHERE member_id=?")->execute([$pos[0]['zahler_id']]);
}

/**
 * Nächste Mahnstufe: 1 = Zahlungserinnerung (ohne Gebühr), 2 = Mahnung (+ Mahngebühr), 3 = letzte Mahnung / Hinweis Ausschluss.
 */
function vv_mahnen(string $nr, string $wer): array {
    $pdo = db();
    $pos = array_values(array_filter(vv_positionen($nr), fn($p) => $p['status'] === 'offen'));
    if (!$pos) throw new RuntimeException('Keine offenen Positionen');
    $stufe = min(3, max(array_column($pos, 'mahnstufe')) + 1);
    $offen = array_sum(array_column($pos, 'betrag'));
    $gebuehr = $stufe >= 2 ? vv_gebuehr('mahnung', 1, date('Y-m-d')) : 0.0;
    if ($gebuehr > 0) {
        $pdo->prepare("INSERT INTO vv_forderungen (rechnungsnr, zahler_id, jahr, typ, bezeichnung, betrag, faellig_am, mahnstufe, letzte_mahnung) VALUES (?,?,?,?,?,?,?,?,CURDATE())")
            ->execute([$nr, $pos[0]['zahler_id'], $pos[0]['jahr'], 'mahngebuehr', "Mahngebühr ($stufe. Stufe)", $gebuehr, date('Y-m-d', strtotime('+' . (int)vv_set('vv_mahn_tage') . ' days')), $stufe]);
    }
    $pdo->prepare("UPDATE vv_forderungen SET mahnstufe=?, letzte_mahnung=CURDATE() WHERE rechnungsnr=? AND status='offen'")->execute([$stufe, $nr]);
    $pdo->prepare("INSERT INTO vv_mahnungen (rechnungsnr, zahler_id, stufe, datum, betrag_offen, gebuehr, erstellt_von) VALUES (?,?,?,CURDATE(),?,?,?)")
        ->execute([$nr, $pos[0]['zahler_id'], $stufe, $offen + $gebuehr, $gebuehr, $wer]);
    return ['stufe' => $stufe, 'gebuehr' => $gebuehr, 'offen' => $offen + $gebuehr];
}

function vv_mahnstufe_name(int $s): string {
    return [0 => '–', 1 => 'Erinnerung', 2 => 'Mahnung', 3 => 'Letzte Mahnung'][$s] ?? "Stufe $s";
}

/* ───────────────────────────── SEPA pain.008 ───────────────────────────── */

function vv_sepa_text(string $s, int $max = 140): string {
    $s = strtr($s, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss', '–' => '-', '&' => '+']);
    $s = preg_replace("/[^A-Za-z0-9\/\-?:().,'+ ]/", '', $s);
    return mb_substr(trim(preg_replace('/\s+/', ' ', $s)), 0, $max);
}

function vv_iban_ok(string $iban): bool {
    $iban = strtoupper(str_replace(' ', '', $iban));
    if (!preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{10,30}$/', $iban)) return false;
    $num = '';
    foreach (str_split(substr($iban, 4) . substr($iban, 0, 4)) as $c) $num .= ctype_alpha($c) ? (string)(ord($c) - 55) : $c;
    $rest = 0;
    foreach (str_split($num, 7) as $part) $rest = (int)(($rest . $part) % 97);
    return $rest === 1;
}

/**
 * Erzeugt pain.008.001.02 (SEPA-Basislastschrift CORE) für die angegebenen Rechnungsnummern.
 * @return array{xml:string, anzahl:int, summe:float, fehler:array, nummern:array}
 */
function vv_sepa_erzeugen(array $nummern, string $einzug): array {
    $alle = vv_mitglieder();
    $glaeubiger = vv_set('vv_glaeubiger_id');
    $inhaber = vv_sepa_text(vv_set('vv_konto_inhaber'), 70);
    $iban = strtoupper(str_replace(' ', '', vv_set('vv_konto_iban')));
    $bic  = strtoupper(str_replace(' ', '', vv_set('vv_konto_bic')));
    $fehler = [];
    if (!vv_iban_ok($iban)) $fehler[] = 'IBAN des Vereinskontos fehlt oder ist ungültig (Einstellungen).';
    if (!$glaeubiger) $fehler[] = 'Gläubiger-ID fehlt (Einstellungen).';

    $txs = ['FRST' => [], 'RCUR' => []];
    $ok = [];
    foreach ($nummern as $nr) {
        $pos = array_values(array_filter(vv_positionen($nr), fn($p) => $p['status'] === 'offen'));
        if (!$pos) continue;
        $betrag = round(array_sum(array_column($pos, 'betrag')), 2);
        if ($betrag <= 0) continue;
        $z = $alle[(int)$pos[0]['zahler_id']] ?? null;
        $ziban = strtoupper(str_replace(' ', '', (string)($z['iban'] ?? '')));
        if (!$z || ($z['zahlungsart'] ?? '') !== 'lastschrift' || !vv_iban_ok($ziban) || empty($z['mandatsreferenz']) || empty($z['mandat_datum'])) {
            $fehler[] = "$nr: " . ($z['name'] ?? '?') . ' – kein gültiges Mandat/IBAN, übersprungen.';
            continue;
        }
        $seq = (int)$z['mandat_erstlastschrift'] === 1 ? 'FRST' : 'RCUR';
        $zweck = vv_sepa_text("$nr " . CLUB_SHORT_NAME . ' ' . implode(', ', array_unique(array_map(fn($p) => match ($p['typ']) {
            'beitrag' => 'Beitrag ' . $p['jahr'], 'aufnahme' => 'Aufnahmegebuehr', 'lager' => 'Bootslager', 'spind' => 'Spind',
            'arbeitsstunden' => 'Arbeitsstunden ' . $p['jahr'], 'mahngebuehr' => 'Mahngebuehr', 'bankgebuehr' => 'Ruecklastschrift', default => 'Gebuehr' }, $pos))), 140);
        $txs[$seq][] = ['nr' => $nr, 'betrag' => $betrag, 'name' => vv_sepa_text($z['kontoinhaber'] ?: $z['name'], 70), 'iban' => $ziban,
                        'bic' => strtoupper(trim((string)$z['bic'])), 'mandat' => vv_sepa_text($z['mandatsreferenz'], 35), 'mandat_datum' => $z['mandat_datum'], 'zweck' => $zweck,
                        'zahler_id' => (int)$z['member_id']];
        $ok[] = $nr;
    }
    $anzahl = count($txs['FRST']) + count($txs['RCUR']);
    $summe = round(array_sum(array_column(array_merge($txs['FRST'], $txs['RCUR']), 'betrag')), 2);
    if ($fehler && (!$iban || !vv_iban_ok($iban) || !$glaeubiger)) return ['xml' => '', 'anzahl' => 0, 'summe' => 0, 'fehler' => $fehler, 'nummern' => [], 'txs' => $txs];

    $msgId = 'KH' . date('YmdHis') . random_int(100, 999);
    $x = new XMLWriter();
    $x->openMemory(); $x->setIndent(true);
    $x->startDocument('1.0', 'UTF-8');
    $x->startElement('Document');
    $x->writeAttribute('xmlns', 'urn:iso:std:iso:20022:tech:xsd:pain.008.001.02');
    $x->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
    $x->startElement('CstmrDrctDbtInitn');
      $x->startElement('GrpHdr');
        $x->writeElement('MsgId', $msgId);
        $x->writeElement('CreDtTm', date('Y-m-d\TH:i:s'));
        $x->writeElement('NbOfTxs', (string)$anzahl);
        $x->writeElement('CtrlSum', number_format($summe, 2, '.', ''));
        $x->startElement('InitgPty'); $x->writeElement('Nm', $inhaber); $x->endElement();
      $x->endElement();
      foreach ($txs as $seq => $liste) {
        if (!$liste) continue;
        $x->startElement('PmtInf');
          $x->writeElement('PmtInfId', "$msgId-$seq");
          $x->writeElement('PmtMtd', 'DD');
          $x->writeElement('BtchBookg', 'true');
          $x->writeElement('NbOfTxs', (string)count($liste));
          $x->writeElement('CtrlSum', number_format(array_sum(array_column($liste, 'betrag')), 2, '.', ''));
          $x->startElement('PmtTpInf');
            $x->startElement('SvcLvl'); $x->writeElement('Cd', 'SEPA'); $x->endElement();
            $x->startElement('LclInstrm'); $x->writeElement('Cd', 'CORE'); $x->endElement();
            $x->writeElement('SeqTp', $seq);
          $x->endElement();
          $x->writeElement('ReqdColltnDt', $einzug);
          $x->startElement('Cdtr'); $x->writeElement('Nm', $inhaber); $x->endElement();
          $x->startElement('CdtrAcct'); $x->startElement('Id'); $x->writeElement('IBAN', $iban); $x->endElement(); $x->endElement();
          $x->startElement('CdtrAgt'); $x->startElement('FinInstnId');
            if ($bic) $x->writeElement('BIC', $bic); else { $x->startElement('Othr'); $x->writeElement('Id', 'NOTPROVIDED'); $x->endElement(); }
          $x->endElement(); $x->endElement();
          $x->writeElement('ChrgBr', 'SLEV');
          $x->startElement('CdtrSchmeId'); $x->startElement('Id'); $x->startElement('PrvtId'); $x->startElement('Othr');
            $x->writeElement('Id', $glaeubiger);
            $x->startElement('SchmeNm'); $x->writeElement('Prtry', 'SEPA'); $x->endElement();
          $x->endElement(); $x->endElement(); $x->endElement(); $x->endElement();
          foreach ($liste as $t) {
            $x->startElement('DrctDbtTxInf');
              $x->startElement('PmtId'); $x->writeElement('EndToEndId', vv_sepa_text($t['nr'], 35)); $x->endElement();
              $x->startElement('InstdAmt'); $x->writeAttribute('Ccy', 'EUR'); $x->text(number_format($t['betrag'], 2, '.', '')); $x->endElement();
              $x->startElement('DrctDbtTx'); $x->startElement('MndtRltdInf');
                $x->writeElement('MndtId', $t['mandat']);
                $x->writeElement('DtOfSgntr', $t['mandat_datum']);
              $x->endElement(); $x->endElement();
              $x->startElement('DbtrAgt'); $x->startElement('FinInstnId');
                if ($t['bic']) $x->writeElement('BIC', $t['bic']); else { $x->startElement('Othr'); $x->writeElement('Id', 'NOTPROVIDED'); $x->endElement(); }
              $x->endElement(); $x->endElement();
              $x->startElement('Dbtr'); $x->writeElement('Nm', $t['name']); $x->endElement();
              $x->startElement('DbtrAcct'); $x->startElement('Id'); $x->writeElement('IBAN', $t['iban']); $x->endElement(); $x->endElement();
              $x->startElement('RmtInf'); $x->writeElement('Ustrd', $t['zweck']); $x->endElement();
            $x->endElement();
          }
        $x->endElement();
      }
    $x->endElement();
    $x->endElement();
    $x->endDocument();
    return ['xml' => $x->outputMemory(), 'anzahl' => $anzahl, 'summe' => $summe, 'fehler' => $fehler, 'nummern' => $ok, 'txs' => $txs];
}

/** Markiert exportierte Rechnungen; Lastschrift gilt als bezahlt (Rücklastschrift kann es wieder öffnen). */
function vv_sepa_markieren(array $res, string $einzug): void {
    $pdo = db();
    $upd = $pdo->prepare("UPDATE vv_forderungen SET sepa_export_am=NOW(), status='bezahlt', bezahlt_am=?, zahlweg='lastschrift' WHERE rechnungsnr=? AND status='offen'");
    $mand = $pdo->prepare("UPDATE vv_mitglieder SET mandat_erstlastschrift=0 WHERE member_id=?");
    foreach (array_merge($res['txs']['FRST'], $res['txs']['RCUR']) as $t) {
        $upd->execute([$einzug, $t['nr']]);
        $mand->execute([$t['zahler_id']]);
    }
}

/* ───────────────────────────── CSV ───────────────────────────── */

function vv_csv_senden(string $dateiname, array $kopf, array $zeilen): void {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $dateiname . '"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $kopf, ';', '"', '');
    foreach ($zeilen as $z) fputcsv($out, array_map(fn($v) => is_float($v) ? number_format($v, 2, ',', '') : $v, $z), ';', '"', '');
    exit;
}
