<?php
/**
 * Kanuhub – Demo-Daten erzeugen
 *
 *   docker compose exec web php /var/www/seed/seed.php
 *
 * Legt an (vorhandene Demo-Daten dieser Tabellen werden vorher geleert):
 *   Fahrtenbuch: 100 Mitglieder, 40 Vereinsboote, 60 Privatboote,
 *                Gewässer, Strecken, 1 Admin
 *   App:         bekannte_nutzer (= Mitglieder), Gruppen, Vorstand
 *
 * Alle Mitglieder-Passwörter: SEED_PASSWORD (Default "kanuhub").
 * Daten sind frei erfunden, Zufall mit festem Startwert → reproduzierbar.
 */

if (PHP_SAPI !== 'cli') { http_response_code(403); exit("Nur per CLI.\n"); }

function env_or(string $k, string $d): string { $v = getenv($k); return ($v === false || $v === '') ? $d : $v; }

function pdo_for(string $prefix): PDO {
    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4',
        env_or($prefix . '_DB_HOST', 'db'), env_or($prefix . '_DB_NAME', $prefix === 'FB' ? 'kanuhub_fahrtenbuch' : 'kanuhub_app'));
    return new PDO($dsn, env_or($prefix . '_DB_USER', 'kanuhub'), env_or($prefix . '_DB_PASS', ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

mt_srand(20261130);
function pick(array $a) { return $a[mt_rand(0, count($a) - 1)]; }
function chance(int $pct): bool { return mt_rand(1, 100) <= $pct; }

$fb  = pdo_for('FB');
$app = pdo_for('APP');

$password    = env_or('SEED_PASSWORD', 'kanuhub');
$adminPass   = env_or('FB_ADMIN_PASS', 'admin');
$prefix      = env_or('CLUB_BOAT_PREFIX', env_or('CLUB_SHORT_NAME', 'KH'));
$emailDomain = 'kanuhub.test';   // .test ist reserviert → keine echten Postfächer

// ── Aufräumen ────────────────────────────────────────────────────────────
echo "Leere Demo-Tabellen …\n";
$fb->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (['trip_crew', 'trips', 'boat_reservations', 'boat_damages', 'member_badges',
          'boats', 'routes', 'waters', 'members', 'admins'] as $t) {
    $fb->exec("TRUNCATE TABLE `$t`");
}
$fb->exec('SET FOREIGN_KEY_CHECKS=1');
foreach (['bekannte_nutzer', 'bekannte_nutzer_gruppen', 'redaxo_gruppen', 'vorstand_mitglieder'] as $t) {
    $app->exec("TRUNCATE TABLE `$t`");
}

// ── Namen ────────────────────────────────────────────────────────────────
$vornamenW = ['Anna','Laura','Julia','Lena','Sarah','Katharina','Lisa','Hannah','Sophie','Marie','Clara','Emma',
              'Mia','Lea','Johanna','Paula','Franziska','Nina','Sabine','Petra','Andrea','Claudia','Monika','Ute',
              'Birgit','Kerstin','Helga','Ines','Theresa','Greta','Ronja','Frieda','Ida','Carla','Vera','Elke'];
$vornamenM = ['Lukas','Felix','Jonas','Maximilian','Paul','Leon','Tim','Niklas','Jan','David','Simon','Tobias',
              'Moritz','Florian','Stefan','Thomas','Michael','Andreas','Markus','Peter','Klaus','Jürgen','Wolfgang','Uwe',
              'Matthias','Sebastian','Philipp','Benedikt','Konstantin','Elias','Noah','Emil','Anton','Oskar','Ralf','Bernd'];
$nachnamen = ['Müller','Schmidt','Schneider','Fischer','Weber','Meyer','Wagner','Becker','Schulz','Hoffmann',
              'Koch','Richter','Klein','Wolf','Schröder','Neumann','Schwarz','Braun','Zimmermann','Hofmann',
              'Hartmann','Krüger','Lange','Werner','Krause','Lehmann','Köhler','Maier','Huber','Kaiser',
              'Fuchs','Peters','Lang','Scholz','Möller','Weiß','Jung','Hahn','Vogel','Keller',
              'Roth','Frank','Berger','Winkler','Albrecht','Baumann','Seidel','Brandt','Haas','Graf',
              'Dietrich','Kühn','Pfeiffer','Sauter','Bühler','Gnädinger','Riedlinger','Wehrle','Eberle','Störk'];

// Status-Verteilung für 100 Mitglieder
$statusPool = array_merge(
    array_fill(0, 70, 'Aktiv'), array_fill(0, 15, 'Jugendmitglied'),
    array_fill(0, 8, 'Passiv'), array_fill(0, 3, 'Ehrenmitglied'), array_fill(0, 4, 'Gastmitglied')
);
shuffle($statusPool);

// ── Mitglieder ───────────────────────────────────────────────────────────
echo "Lege 100 Mitglieder an …\n";
$hash = password_hash($password, PASSWORD_DEFAULT);
$insM = $fb->prepare("
    INSERT INTO members (id, first_name, last_name, salutation, status, membership_no, email, password,
                         valid_until, hide_statistics, hide_statistics_returned_visible, hide_statistics_locked,
                         email_notify_after_trip, email_notify_weekly, tracker_allowed)
    VALUES (?,?,?,?,?,?,?,?,NULL,?,0,0,?,?,?)
");
$members = [];
$usedEmails = [];
for ($i = 1; $i <= 100; $i++) {
    $female = ($i % 2 === 1);
    // Erste drei = Vorstand mit gut merkbaren Namen
    if ($i === 1)      { $vn = 'Anna';  $nn = 'Vorstand'; $female = true;  }
    elseif ($i === 2)  { $vn = 'Bernd'; $nn = 'Kassier';  $female = false; }
    elseif ($i === 3)  { $vn = 'Clara'; $nn = 'Sportwart'; $female = true; }
    else {
        $vn = pick($female ? $vornamenW : $vornamenM);
        $nn = pick($nachnamen);
    }
    $status = $i <= 3 ? 'Aktiv' : $statusPool[$i - 1];
    if ($status === 'Jugendmitglied') {
        // Jugendliche bekommen eher jüngere Vornamen
        $vn = pick($female ? ['Mia','Lea','Ronja','Frieda','Ida','Emma','Greta','Paula'] : ['Elias','Noah','Emil','Anton','Oskar','Leon','Paul','Jonas']);
    }
    $base  = strtolower(strtr("$vn.$nn", ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss','Ä'=>'ae','Ö'=>'oe','Ü'=>'ue']));
    $email = "$base@$emailDomain";
    $n = 2;
    while (isset($usedEmails[$email])) { $email = "$base$n@$emailDomain"; $n++; }
    $usedEmails[$email] = true;

    $mno = (string)(1000 + $i);
    $insM->execute([
        $i, $vn, $nn, $female ? 'Frau' : 'Herr', $status, $mno, $email, $hash,
        chance(80) ? 0 : (chance(50) ? 1 : null),
        chance(30) ? 1 : 0, chance(10) ? 1 : 0, chance(15) ? 1 : 0,
    ]);
    $members[] = ['id' => $i, 'vn' => $vn, 'nn' => $nn, 'mno' => $mno, 'email' => $email, 'status' => $status];
}

// ── Gewässer & Strecken ──────────────────────────────────────────────────
echo "Lege Gewässer und Strecken an …\n";
$waters = [
    'Bodensee – Untersee' => 'Hausgewässer am Bootshaus',
    'Hochrhein'           => 'Stein am Rhein bis Schaffhausen',
    'Radolfzeller Aach'   => 'Kleinfluss, nur bei gutem Pegel',
    'Bodensee – Überlinger See' => 'Tagestouren mit Anhänger',
];
$wIds = [];
$insW = $fb->prepare('INSERT INTO waters (name, description) VALUES (?, ?)');
foreach ($waters as $name => $desc) { $insW->execute([$name, $desc]); $wIds[$name] = (int)$fb->lastInsertId(); }

$routes = [
    // start, ende, gewässer, beschreibung, km, rundfahrt, start=bootshaus
    ['Bootshaus', 'Bootshaus',         'Bodensee – Untersee', 'Hausrunde Markelfinger Winkel', 6.0,  1, 1],
    ['Bootshaus', 'Insel Reichenau',   'Bodensee – Untersee', 'Bootshaus – Reichenau und zurück', 14.0, 1, 1],
    ['Bootshaus', 'Mettnau-Spitze',    'Bodensee – Untersee', 'Bootshaus – Mettnau', 8.5, 1, 1],
    ['Bootshaus', 'Steckborn',         'Bodensee – Untersee', 'Querung nach Steckborn', 18.0, 1, 1],
    ['Bootshaus', 'Bootshaus',         'Bodensee – Untersee', 'Training Regattastrecke', 10.0, 1, 1],
    ['Stein am Rhein', 'Diessenhofen', 'Hochrhein',           'Rhein: Stein am Rhein – Diessenhofen', 16.0, 0, 0],
    ['Diessenhofen', 'Schaffhausen',   'Hochrhein',           'Rhein: Diessenhofen – Schaffhausen', 13.0, 0, 0],
    ['Volkertshausen', 'Bootshaus',            'Radolfzeller Aach',   'Aach-Abfahrt bis zum Bootshaus', 9.0, 0, 0],
    ['Ludwigshafen', 'Überlingen',     'Bodensee – Überlinger See', 'Überlinger See Ost', 12.0, 0, 0],
];
$insR = $fb->prepare('INSERT INTO routes (start_point, end_point, water_id, description, distance, is_roundtrip, start_is_boathouse) VALUES (?,?,?,?,?,?,?)');
foreach ($routes as $r) { $insR->execute([$r[0], $r[1], $wIds[$r[2]], $r[3], $r[4], $r[5], $r[6]]); }

// ── Boote ────────────────────────────────────────────────────────────────
// Typ => [Sitze-Optionen, [Hersteller => [Modelle]]]
$boatTypes = [
    'Seekajak'         => [[1, 1, 2], ['Prijon' => ['Kodiak', 'Seayak'], 'Lettmann' => ['Biscaya', 'Ostsee'], 'P&H' => ['Cetus', 'Scorpio']]],
    'Tourenkajak'      => [[1, 1, 2], ['Prijon' => ['Touryak', 'Yukon Expedition'], 'Dagger' => ['Stratos'], 'Zölzer' => ['Tour 2']]],
    'Freizeitkajak'    => [[1, 2],    ['Point65' => ['Martini', 'Tequila'], 'Perception' => ['Pescador'], 'Wavesport' => ['Hydra']]],
    'Rennkajak'        => [[1, 1, 2, 4], ['Nelo' => ['Cinco', 'Vanquish', 'K4 Sprint'], 'Plastex' => ['Delta', 'Maximus']]],
    'Surf Ski'         => [[1, 2],    ['Epic' => ['V8', 'V10 Sport'], 'Nelo' => ['550', '520']]],
    'Canadier'         => [[2, 2, 3], ['Old Town' => ['Discovery 158', 'Penobscot'], 'Mad River' => ['Explorer 16'], 'Nova Craft' => ['Prospector 16']]],
    'Wildwasser Kajak' => [[1],       ['Wavesport' => ['Diesel 65'], 'Dagger' => ['Mamba 8.1'], 'Jackson' => ['Antix 2.0']]],
    'Outrigger'        => [[1, 6],    ['Kai Waa' => ['OC1 Pro'], 'Outrigger Connection' => ['OC6 Bradley']]],
    'SUP'              => [[1],       ['Red Paddle' => ['Ride 10.6'], 'Starboard' => ['iGo 11.2']]],
    'Faltboot'         => [[1, 2],    ['Pouch' => ['RZ 85', 'E 68'], 'Klepper' => ['Aerius II']]],
];
// Verteilung der Vereinsboote (Summe 40)
$clubMix = ['Seekajak' => 6, 'Tourenkajak' => 7, 'Freizeitkajak' => 5, 'Rennkajak' => 6, 'Surf Ski' => 3,
            'Canadier' => 5, 'Wildwasser Kajak' => 3, 'Outrigger' => 2, 'SUP' => 3];
$clubNames = ['Möwe','Haubentaucher','Kormoran','Reiher','Eisvogel','Schwan','Blesshuhn','Graugans','Seeschwalbe','Milan',
              'Hecht','Felchen','Barsch','Forelle','Äsche','Zander','Seeforelle','Rotauge','Brachse','Karpfen',
              'Reichenau','Mettnau','Mainau','Höri','Hegau','Hohentwiel','Hohenkrähen','Mägdeberg','Hohenstoffeln','Untersee',
              'Seerose','Schilf','Wellenreiter','Westwind','Föhn','Morgenrot','Abendrot','Nebelhorn','Sturmvogel','Ruhepol'];
shuffle($clubNames);
// Privatboot-Namen
$privNames = ['Lisbeth','Flotte Lotte','Pfeil','Wasserfloh','Seestern','Blauer Blitz','Nordlicht','Paddelfix','Trude','Kalle',
              'Silberfisch','Sonnenschein','Tramp','Wanderer','Kompass','Odyssee','Polarstern','Freiheit','Libelle','Albatros',
              'Rakete','Schneewittchen','Bodenseeperle','Wellenbrecher','Seebär','Flaschenpost','Kiel','Neptun','Triton','Delfin',
              'Speedy','Bummler','Kiesel','Treibholz','Strudel','Gischt','Brise','Zugvogel','Querkopf','Pirat',
              'Krümel','Hummel','Mücke','Smaragd','Saphir','Tiger','Panther','Biber','Otter','Fischotter',
              'Lady Lake','Bella','Ella','Mira','Juno','Luna','Nova','Stella','Vega','Zora'];
shuffle($privNames);

$insB = $fb->prepare("
    INSERT INTO boats (boat_name, boat_type, seats, valid_until, storage_location, note_start, note_end,
                       owner_member_id, manufacturer, model, serial_number, purchase_date, purchase_price)
    VALUES (?,?,?,NULL,?,?,?,?,?,?,?,?,?)
");
$makeBoat = function (string $type) use ($boatTypes): array {
    [$seatOpts, $makers] = $boatTypes[$type];
    $maker = array_rand($makers);
    $model = pick($makers[$maker]);
    $seats = pick($seatOpts);
    return [$seats, $maker, $model];
};

echo "Lege 40 Vereinsboote an …\n";
$n = 0; $halle = ['Halle A', 'Halle B', 'Außenlager'];
foreach ($clubMix as $type => $count) {
    for ($k = 0; $k < $count; $k++) {
        [$seats, $maker, $model] = $makeBoat($type);
        $name = sprintf('%s %s', $prefix, $clubNames[$n]);
        $noteStart = $type === 'Rennkajak' ? 'Nur mit Rennboot-Freigabe fahren.' : (chance(20) ? 'Steuer vor der Fahrt prüfen.' : null);
        $noteEnd   = chance(25) ? 'Lenzstopfen nach der Fahrt öffnen.' : null;
        $insB->execute([
            $name, $type, $seats,
            sprintf('%s, Platz %d', pick($halle), $n + 1),
            $noteStart, $noteEnd, null, $maker, $model,
            sprintf('KH-%04d-%s', 2010 + mt_rand(0, 15), strtoupper(substr(md5($name), 0, 5))),
            sprintf('%d-%02d-%02d', mt_rand(2008, 2025), mt_rand(1, 12), mt_rand(1, 28)),
            mt_rand(8, 45) * 100,
        ]);
        $n++;
    }
}

echo "Lege 60 Privatboote an …\n";
$owners = array_values(array_filter($members, fn($m) => $m['status'] !== 'Passiv'));
$privTypes = ['Seekajak' => 14, 'Tourenkajak' => 12, 'Freizeitkajak' => 6, 'Rennkajak' => 7, 'Surf Ski' => 7,
              'Canadier' => 4, 'Wildwasser Kajak' => 4, 'SUP' => 4, 'Faltboot' => 2];
$typeList = [];
foreach ($privTypes as $t => $c) { $typeList = array_merge($typeList, array_fill(0, $c, $t)); }
shuffle($typeList);
for ($i = 0; $i < 60; $i++) {
    $type  = $typeList[$i];
    $owner = pick($owners);
    [$seats, $maker, $model] = $makeBoat($type);
    $name = sprintf('%s (%s. %s)', $privNames[$i], mb_substr($owner['vn'], 0, 1), $owner['nn']);
    $insB->execute([
        $name, $type, min($seats, 2),
        sprintf('Privatlager, Platz P-%02d', $i + 1),
        null, null, $owner['id'], $maker, $model, null,
        chance(60) ? sprintf('%d-%02d-%02d', mt_rand(2005, 2026), mt_rand(1, 12), mt_rand(1, 28)) : null,
        chance(50) ? mt_rand(6, 40) * 100 : null,
    ]);
}

// ── Abgeschlossene Fahrten (April 2025 bis gestern) ──────────────────────
echo "Lege Fahrten an …\n";
$routeRows = $fb->query('SELECT id, distance FROM routes')->fetchAll();
$allBoats  = $fb->query("SELECT id, boat_name, boat_type, seats, owner_member_id FROM boats")->fetchAll();
$clubBoats = array_values(array_filter($allBoats, fn($b) => $b['owner_member_id'] === null));
$ownBoats  = [];
foreach ($allBoats as $b) if ($b['owner_member_id'] !== null) $ownBoats[(int)$b['owner_member_id']][] = $b;

// Paddler: aktive + Jugend; einige sind Vielpaddler (Gewicht)
$paddlers = [];
foreach ($members as $m) {
    if (!in_array($m['status'], ['Aktiv', 'Jugendmitglied'], true)) continue;
    $w = chance(20) ? 8 : (chance(40) ? 3 : 1);
    if ($m['id'] <= 3) $w = 6;                      // Vorstand paddelt gern
    for ($k = 0; $k < $w; $k++) $paddlers[] = $m;
}
// Monatsgewichte (Jan..Dez) – Sommer stark, Winter schwach
$monthWeight = [1 => 1, 2 => 1, 3 => 3, 4 => 6, 5 => 10, 6 => 14, 7 => 16, 8 => 15, 9 => 10, 10 => 6, 11 => 2, 12 => 1];
$experiencesPool = ['sonnenbrand', 'stechmuecke', 'regen', 'wellen', 'wind', 'sonnenaufgang', 'sonnenuntergang', 'gekentert'];

$insT = $fb->prepare("
    INSERT INTO trips (boat_id, boat_name, start_date, start_time, end_date, end_time, route_id, distance,
                       session_type, is_completed, trip_experiences)
    VALUES (?,?,?,?,?,?,?,?,?,1,?)
");
$insC = $fb->prepare('INSERT INTO trip_crew (trip_id, seat_position, member_id, member_name) VALUES (?,?,?,?)');

$yesterday = (new DateTime('yesterday'))->format('Y-m-d');
$tripCount = 0;
$cursor = new DateTime('2025-04-01');
while ($cursor->format('Y-m-d') <= $yesterday) {
    $month = (int)$cursor->format('n');
    $daysInMonth = (int)$cursor->format('t');
    $n = (int)round($monthWeight[$month] * 5);    // Fahrten pro Monat
    for ($i = 0; $i < $n; $i++) {
        $date = sprintf('%s-%02d', $cursor->format('Y-m'), mt_rand(1, $daysInMonth));
        if ($date > $yesterday) continue;
        $skipper = pick($paddlers);
        // eigenes Boot (falls vorhanden) oder Vereinsboot
        $boat = (!empty($ownBoats[$skipper['id']]) && chance(45)) ? pick($ownBoats[$skipper['id']]) : pick($clubBoats);
        $route = pick($routeRows);
        $km    = (float)$route['distance'];
        $startH = $month >= 5 && $month <= 8 ? mt_rand(6, 19) : mt_rand(9, 16);
        $start  = sprintf('%02d:%02d:00', $startH, pick([0, 15, 30, 45]));
        $durMin = (int)round($km / 6.5 * 60) + mt_rand(10, 40);
        $end    = (new DateTime("$date $start"))->modify("+$durMin minutes");
        $type   = chance(8) ? 'Schulung' : 'Normal';
        $exp    = chance(25) ? json_encode(array_values(array_unique([pick($experiencesPool), pick($experiencesPool)]))) : null;
        $insT->execute([$boat['id'], $boat['boat_name'], $date, $start, $end->format('Y-m-d'), $end->format('H:i:s'),
                        $route['id'], $km, $type, $exp]);
        $tid = (int)$fb->lastInsertId();
        $crew = [$skipper];
        $seats = min((int)$boat['seats'], 3);
        while (count($crew) < $seats) {
            $p = pick($paddlers);
            if (!in_array($p['id'], array_column($crew, 'id'), true)) $crew[] = $p;
        }
        foreach ($crew as $pos => $p) $insC->execute([$tid, $pos + 1, $p['id'], $p['vn'] . ' ' . $p['nn']]);
        $tripCount++;
    }
    $cursor->modify('first day of next month');
}
echo "  $tripCount Fahrten\n";


// ── Badges für die Demo-Fahrten vergeben (Logik des Fahrtenbuchs) ─────────
$bc = '/var/www/fahrtenbuch/includes/BadgeChecker.php';
if (is_file($bc)) {
    require_once '/var/www/fahrtenbuch/config/database.php';
    $er = error_reporting(E_ALL & ~E_WARNING);   // Session-Hinweise im CLI ausblenden
    require_once '/var/www/fahrtenbuch/includes/functions.php';
    error_reporting($er);
    require_once $bc;
    $awarded = 0;
    foreach ($members as $m) {
        try { $awarded += count(BadgeChecker::checkAndAward($m['id'], $fb)); }
        catch (Throwable $e) { echo "  Badge-Hinweis: " . $e->getMessage() . "\n"; break; }
    }
    $fb->exec('UPDATE member_badges SET seen = 1');
    echo "  $awarded Badges vergeben\n";
}

// ── Fahrtenbuch-Admin ────────────────────────────────────────────────────
$fb->prepare('INSERT INTO admins (username, password) VALUES (?, ?)')
   ->execute(['admin', password_hash($adminPass, PASSWORD_DEFAULT)]);

// ── App: Nutzer, Gruppen, Vorstand ───────────────────────────────────────
echo "Lege App-Nutzer und Gruppen an …\n";
$gruppen = [
    1 => ['Vorstand', 0], 2 => ['Jugendtraining', 1], 3 => ['Rennsport', 1],
    4 => ['Wanderpaddler', 0], 5 => ['Seekajak-Gruppe', 1], 6 => ['Mitglieder', 0],
];
$insG = $app->prepare('INSERT INTO redaxo_gruppen (id, name, training_gruppe) VALUES (?,?,?)');
foreach ($gruppen as $id => [$name, $tg]) { $insG->execute([$id, $name, $tg]); }

$insN = $app->prepare("
    INSERT INTO bekannte_nutzer (user_id, name, email, email_sichtbar, email_zielgruppe, membership_no,
        telefon, telefon_sichtbar, telefon_zielgruppe, sichtbar, rolle, status, aktiv, geburtstag, geburtstag_zeigen)
    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,1,?,?)
");
$insNG = $app->prepare('INSERT INTO bekannte_nutzer_gruppen (user_id, gruppe_id, gruppe_name) VALUES (?,?,?)');
$insV  = $app->prepare('INSERT INTO vorstand_mitglieder (user_id, name) VALUES (?,?)');
$ziel  = ['privat', 'vorstand', 'mitglieder'];

foreach ($members as $m) {
    $isVorstand = $m['id'] <= 3;
    $name = $m['vn'] . ' ' . $m['nn'];
    $year = $m['status'] === 'Jugendmitglied' ? mt_rand(2008, 2014) : mt_rand(1950, 2003);
    $insN->execute([
        $m['id'], $name, $m['email'],
        chance(40) ? 1 : 0, pick($ziel), $m['mno'],
        sprintf('0151 %03d %04d', mt_rand(100, 999), mt_rand(0, 9999)), chance(30) ? 1 : 0, pick($ziel),
        chance(70) ? 1 : 0,
        $isVorstand ? 'vorstand' : 'mitglied', $m['status'],
        sprintf('%d-%02d-%02d', $year, mt_rand(1, 12), mt_rand(1, 28)), chance(50) ? 1 : 0,
    ]);
    $insNG->execute([$m['id'], 6, 'Mitglieder']);
    if ($isVorstand) { $insNG->execute([$m['id'], 1, 'Vorstand']); $insV->execute([$m['id'], $name]); }
    if ($m['status'] === 'Jugendmitglied') $insNG->execute([$m['id'], 2, 'Jugendtraining']);
    elseif (chance(15)) $insNG->execute([$m['id'], 3, 'Rennsport']);
    if (chance(25)) $insNG->execute([$m['id'], 4, 'Wanderpaddler']);
    if (chance(15)) $insNG->execute([$m['id'], 5, 'Seekajak-Gruppe']);
}

// ── Zusammenfassung ──────────────────────────────────────────────────────
$c = fn(PDO $p, string $sql) => (int)$p->query($sql)->fetchColumn();
printf("\nFertig.\n  Fahrten:       %d\n  Mitglieder:    %d\n  Vereinsboote:  %d\n  Privatboote:   %d\n  Strecken:      %d\n  App-Nutzer:    %d\n",
    $c($fb, 'SELECT COUNT(*) FROM trips'),
    $c($fb, 'SELECT COUNT(*) FROM members'),
    $c($fb, 'SELECT COUNT(*) FROM boats WHERE owner_member_id IS NULL'),
    $c($fb, 'SELECT COUNT(*) FROM boats WHERE owner_member_id IS NOT NULL'),
    $c($fb, 'SELECT COUNT(*) FROM routes'),
    $c($app, 'SELECT COUNT(*) FROM bekannte_nutzer'));
echo "\nLogin App (http://localhost:8090):  anna.vorstand@$emailDomain / $password  (Vorstand)\n";
echo "Login Fahrtenbuch-Admin (http://localhost:8091/admin/):  admin / $adminPass\n";
