<?php
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../../config/config.php';

require_auth();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET erlaubt');

$termin_id    = trim($_GET['termin_id']    ?? '');
$termin_datum = trim($_GET['termin_datum'] ?? '');
// Optionale Hints vom Listen-Endpoint — sparen Pattern-Match wenn das Listen-Endpoint
// die Auflösung schon korrekt gemacht hat (saubere Single-Source-of-Truth).
$hintGruppeId = isset($_GET['gruppe_id']) && ctype_digit((string)$_GET['gruppe_id']) ? (int)$_GET['gruppe_id'] : null;
$hintModus    = in_array($_GET['anmeldemodus'] ?? '', ['opt_in','opt_out'], true) ? $_GET['anmeldemodus'] : null;
if ($termin_id === '') json_error(400, 'termin_id erforderlich');

$pdo = db();

// Trainingsgruppen-Zugehoerigkeit pruefen — wenn Termin einer Trainingsgruppe zugeordnet ist
// und der User nicht in dieser Gruppe (und kein Vorstand), wird die Teilnehmerliste anonymisiert.
$gruppeId = null;
$darfTeilnehmerSehen = true;
$isVorstand = ($user['rolle'] ?? '') === 'vorstand';

$maxTeilnehmer = null;
$anmeldemodus  = null;  // 'opt_in' | 'opt_out' | null
try {
    // Zuerst termine_meta für lokale Termine pruefen
    $stmt = $pdo->prepare("SELECT zielgruppe, trainingsgruppe_id, max_teilnehmer, anmeldemodus
                           FROM termine_meta WHERE termin_id_extern = ?");
    $stmt->execute([$termin_id]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        // Nur als „echte" TG-Konfiguration werten wenn explizit so markiert + Gruppen-ID da
        // (Stub-Zeilen mit Default 'alle' / 'opt_in' nicht versehentlich greifen lassen)
        $hatEchteTgKonfig = $row['zielgruppe'] === 'trainingsgruppe'
                          && !empty($row['trainingsgruppe_id']);
        if ($hatEchteTgKonfig) {
            $gruppeId = (int)$row['trainingsgruppe_id'];
            // anmeldemodus nur übernehmen wenn meta echte TG-Konfig hat — sonst überschreibt
            // der NOT-NULL-Default 'opt_in' das vom Mapping gesetzte 'opt_out'
            if (!empty($row['anmeldemodus'])) $anmeldemodus = $row['anmeldemodus'];
        }
        if ($row['max_teilnehmer'] !== null && $row['max_teilnehmer'] !== '') {
            $maxTeilnehmer = (int)$row['max_teilnehmer'];
        }
    }

    // Fallback: wenn keine termine_meta-Zuordnung vorliegt, versuchen wir das
    // termin_mapping über den Termin-Namen aus termin_cache (Pattern-Match).
    if ($gruppeId === null || $anmeldemodus === null) {
        $tname = null;
        try {
            if ($termin_datum !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_datum)) {
                $st = $pdo->prepare("SELECT name FROM termin_cache WHERE termin_id = ? AND termin_datum = ?");
                $st->execute([$termin_id, $termin_datum]);
            } else {
                $st = $pdo->prepare("SELECT name FROM termin_cache WHERE termin_id = ? LIMIT 1");
                $st->execute([$termin_id]);
            }
            $tname = $st->fetchColumn() ?: null;
        } catch (Throwable $e) { /* termin_cache evtl. nicht da */ }

        if ($tname !== null) {
            $nameLc = mb_strtolower($tname);
            try {
                $mappings = $pdo->query("SELECT name_pattern, trainingsgruppe_id, anmeldemodus
                                          FROM termin_mapping
                                          WHERE aktiv = 1 AND geloescht_am IS NULL")
                                ->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                // Fallback ohne geloescht_am (Migration 028 noch nicht durch)
                $mappings = $pdo->query("SELECT name_pattern, trainingsgruppe_id, anmeldemodus
                                          FROM termin_mapping WHERE aktiv = 1")
                                ->fetchAll(PDO::FETCH_ASSOC);
            }
            foreach ($mappings as $m) {
                $pat = mb_strtolower($m['name_pattern']);
                if ($pat !== '' && strpos($nameLc, $pat) !== false) {
                    if ($gruppeId === null && !empty($m['trainingsgruppe_id'])) {
                        $gruppeId = (int)$m['trainingsgruppe_id'];
                    }
                    if ($anmeldemodus === null && !empty($m['anmeldemodus'])) {
                        $anmeldemodus = $m['anmeldemodus'];
                    }
                    break; // erstes Match gewinnt
                }
            }
        }
    }

    // Letzte Sicherung: Hints vom Frontend übernehmen wenn lokal nichts aufgelöst werden konnte
    // (z.B. termin_cache leer oder Pattern matcht nicht — das Listen-Endpoint kannte die Werte aber)
    if ($gruppeId === null    && $hintGruppeId !== null) $gruppeId    = $hintGruppeId;
    if ($anmeldemodus === null && $hintModus    !== null) $anmeldemodus = $hintModus;

    if ($gruppeId !== null && !$isVorstand) {
        $check = $pdo->prepare("SELECT 1 FROM bekannte_nutzer_gruppen WHERE gruppe_id = ? AND user_id = ?");
        $check->execute([$gruppeId, $user['user_id']]);
        if (!$check->fetch()) {
            $darfTeilnehmerSehen = false;
        }
    }
} catch (Throwable $e) { /* fallback: alles zeigen */ }

// Eigene Sichtbarkeit (für gegenseitige Anonymisierung bei NICHT-Trainings-Terminen)
$ichBinSichtbar = (bool)($user['sichtbar'] ?? false);

// Trainingsgruppen-Kontext: Innerhalb der eigenen Trainingsgruppe sind Namen
// generell sichtbar (auch unsichtbarer Mitglieder), weil man wissen muss wer kommt.
// Außenstehende sehen die Gruppe sowieso nicht (darfTeilnehmerSehen=false).
$istTrainingsgruppenKontext = ($gruppeId !== null);

// Helper: Roh-Row → Teilnehmer-Eintrag mit Anonymisierungs-Regeln
$mkTeilnehmer = function (array $row, $angemeldetAm = null, $opt_out_default = false)
                use ($user, $ichBinSichtbar, $istTrainingsgruppenKontext) {
    $isSelf      = (int)$row['user_id'] === (int)$user['user_id'];
    $rowSichtbar = (bool)$row['sichtbar'];
    if ($isSelf) {
        $name = ($row['name'] ?? 'Du');
    } elseif ($istTrainingsgruppenKontext) {
        // Innerhalb der Trainingsgruppe: Klartext-Name (auch unsichtbarer Mitglieder)
        $name = $row['name'] ?? 'Unbekannt';
    } elseif (!$ichBinSichtbar) {
        // Außerhalb Training: wenn ich selber unsichtbar bin → ich sehe auch nur anonym
        $name = 'Anonymer Paddler';
    } elseif (!$rowSichtbar) {
        $name = 'Anonymer Paddler';
    } else {
        $name = $row['name'] ?? 'Unbekannt';
    }
    return [
        'user_id'      => (int)$row['user_id'],
        'name'         => $name,
        'sichtbar'     => $rowSichtbar,
        'angemeldet_am'=> $angemeldetAm,
        'is_self'      => $isSelf,
        'opt_out'      => $opt_out_default,
    ];
};

$teilnehmer  = [];
$rohRows     = [];   // für teilnehmer_count

// ── A) Reguläre/Opt-in: nur explizit Angemeldete ─────────────────────
$sqlWhere = "a.termin_id = ? AND a.status = 'angemeldet'";
$params   = [$termin_id];
if ($termin_datum !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_datum)) {
    $sqlWhere .= " AND a.termin_datum = ?";
    $params[]  = $termin_datum;
}
$stmt = $pdo->prepare("
    SELECT a.user_id, a.erstellt_am AS angemeldet_am,
           bn.name, COALESCE(bn.sichtbar, 0) AS sichtbar
    FROM termin_anmeldungen a
    LEFT JOIN bekannte_nutzer bn ON bn.user_id = a.user_id
    WHERE $sqlWhere
    ORDER BY a.erstellt_am ASC
");
$stmt->execute($params);
$angemeldetRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ── B) Opt-out + Trainingsgruppe: ALLE Gruppen-Mitglieder minus Abgemeldete ──
$optOutRows = [];
if ($anmeldemodus === 'opt_out' && $gruppeId !== null) {
    // Mitglieder der Gruppe (aktiv)
    $stmt = $pdo->prepare("
        SELECT bng.user_id, bn.name, COALESCE(bn.sichtbar, 0) AS sichtbar
        FROM bekannte_nutzer_gruppen bng
        JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
        WHERE bng.gruppe_id = ? AND COALESCE(bn.aktiv, 1) = 1
    ");
    $stmt->execute([$gruppeId]);
    $alleMitglieder = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Abmeldungen für dieses Datum
    $abMap = [];
    if ($termin_datum !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_datum)) {
        $stmt = $pdo->prepare("SELECT user_id FROM training_abmeldungen WHERE termin_id = ? AND termin_datum = ?");
        $stmt->execute([$termin_id, $termin_datum]);
    } else {
        $stmt = $pdo->prepare("SELECT user_id FROM training_abmeldungen WHERE termin_id = ?");
        $stmt->execute([$termin_id]);
    }
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $uid) {
        $abMap[(int)$uid] = true;
    }

    foreach ($alleMitglieder as $r) {
        if (isset($abMap[(int)$r['user_id']])) continue;
        $r['angemeldet_am'] = null; // implizit (Opt-out)
        $optOutRows[] = $r;
    }
}

// ── C) Mergen + Deduplizieren (per user_id) ───────────────────────────
$seen = [];
$alleRows = [];
// erst opt-out (implizit dabei), dann opt-in (überschreibt mit angemeldet_am)
foreach ($optOutRows as $r) {
    $uid = (int)$r['user_id'];
    if (isset($seen[$uid])) continue;
    $r['_opt_out'] = true;
    $alleRows[$uid] = $r;
    $seen[$uid] = true;
}
foreach ($angemeldetRows as $r) {
    $uid = (int)$r['user_id'];
    $r['_opt_out'] = false;
    if (isset($alleRows[$uid])) {
        // wenn schon als opt-out drin: angemeldet_am setzen (zusätzlich angemeldet)
        $alleRows[$uid]['angemeldet_am'] = $r['angemeldet_am'];
        $alleRows[$uid]['_opt_out'] = false;  // explizit angemeldet, nicht nur opt-out
    } else {
        $alleRows[$uid] = $r;
        $seen[$uid] = true;
    }
}
$rohRows = array_values($alleRows);

foreach ($rohRows as $row) {
    if ($darfTeilnehmerSehen) {
        $teilnehmer[] = $mkTeilnehmer($row, $row['angemeldet_am'] ?? null, !empty($row['_opt_out']));
    } else {
        // Außenstehender (nicht in der Trainingsgruppe, nicht Vorstand) sieht nur sich selbst
        if ((int)$row['user_id'] === (int)$user['user_id']) {
            $teilnehmer[] = $mkTeilnehmer($row, $row['angemeldet_am'] ?? null, !empty($row['_opt_out']));
        }
    }
}

// Training-Abmeldungen (Vorstand sieht alle, Mitglieder nur eigene)
// Bei wiederkehrenden Termin: Abmeldungen sind pro Datum (Composite-Key Migration 018)
$abmeldungen = [];
if (($user['rolle'] ?? '') === 'vorstand') {
    $sqlAb    = "ab.termin_id = ?";
    $paramsAb = [$termin_id];
    if ($termin_datum !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_datum)) {
        $sqlAb     .= " AND ab.termin_datum = ?";
        $paramsAb[] = $termin_datum;
    }
    $stmt = $pdo->prepare("
        SELECT ab.user_id, ab.grund, ab.erstellt_am, bn.name, COALESCE(bn.sichtbar,0) AS sichtbar
        FROM training_abmeldungen ab
        LEFT JOIN bekannte_nutzer bn ON bn.user_id = ab.user_id
        WHERE $sqlAb
        ORDER BY ab.erstellt_am ASC
    ");
    $stmt->execute($paramsAb);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        // Trainingsgruppen-Kontext: Vorstand sieht Klartext-Namen,
        // auch wenn die Person sonst im Verzeichnis unsichtbar ist.
        $nameAb = $istTrainingsgruppenKontext
            ? ($row['name'] ?? '?')
            : ($row['sichtbar'] ? ($row['name'] ?? '?') : 'Anonymer Paddler');
        $abmeldungen[] = [
            'user_id' => (int)$row['user_id'],
            'name'    => $nameAb,
            'grund'   => $row['grund'],
            'erstellt_am' => $row['erstellt_am'],
        ];
    }
}

// Eigene Abmeldung (für Trainingsgruppen-Termine) — pro Datum
$sqlEigen    = "termin_id = ? AND user_id = ?";
$paramsEigen = [$termin_id, $user['user_id']];
if ($termin_datum !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $termin_datum)) {
    $sqlEigen     .= " AND termin_datum = ?";
    $paramsEigen[] = $termin_datum;
}
$stmt = $pdo->prepare("SELECT grund, erstellt_am FROM training_abmeldungen WHERE $sqlEigen");
$stmt->execute($paramsEigen);
$eigeneAbmeldung = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

$response = [
    'termin_id'        => $termin_id,
    'teilnehmer_count' => count($rohRows),     // echte Anzahl, auch wenn Liste anonymisiert ist
    'teilnehmer'       => $teilnehmer,
    'teilnehmer_zugriff' => $darfTeilnehmerSehen,
    'abmeldungen'      => $abmeldungen,        // nur Vorstand
    'eigene_abmeldung' => $eigeneAbmeldung,    // selbst abgemeldet?
    'max_teilnehmer'   => $maxTeilnehmer,      // optional, aus termine_meta
    'anmeldemodus'     => $anmeldemodus,       // 'opt_in' | 'opt_out' | null
    // In Trainingsgruppen wird die Anonymität bewusst aufgehoben (alle sehen alle Namen).
    // Daher hier "true" melden, damit der Frontend-Hinweis "du siehst nur anonym" nicht erscheint.
    'ich_sichtbar'     => $istTrainingsgruppenKontext ? true : $ichBinSichtbar,
    'trainingsgruppe_id' => $gruppeId,
];

// Debug-Modus: Ursachenforschung bei leerer Teilnehmerliste — nur Super-Admin
if (isset($_GET['debug']) && is_super_admin()) {
    $debug = [
        'request_termin_id'    => $termin_id,
        'request_termin_datum' => $termin_datum,
        'aufgeloeste_gruppe'   => $gruppeId,
        'aufgeloester_modus'   => $anmeldemodus,
        'isVorstand'           => $isVorstand,
        'darfSehen'            => $darfTeilnehmerSehen,
        'angemeldet_count'     => count($angemeldetRows),
        'optout_count'         => count($optOutRows),
        'final_teilnehmer'     => count($teilnehmer),
        'session_user_id'      => $user['user_id'],
    ];
    // Cache-Lookup-Resultat
    try {
        $st = $pdo->prepare("SELECT name FROM termin_cache WHERE termin_id = ? AND termin_datum = ? LIMIT 1");
        $st->execute([$termin_id, $termin_datum]);
        $debug['termin_cache_name'] = $st->fetchColumn() ?: null;
    } catch (Throwable $e) { $debug['termin_cache_error'] = $e->getMessage(); }

    // Alle aktiven termin_mappings + Pattern-Match-Test
    try {
        $debug['mappings'] = $pdo->query("SELECT id, name_pattern, trainingsgruppe_id, anmeldemodus, aktiv
                                          FROM termin_mapping
                                          WHERE aktiv = 1")->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($debug['termin_cache_name'])) {
            $nameLc = mb_strtolower($debug['termin_cache_name']);
            $matches = [];
            foreach ($debug['mappings'] as $m) {
                $pat = mb_strtolower($m['name_pattern']);
                if ($pat !== '' && strpos($nameLc, $pat) !== false) {
                    $matches[] = $m;
                }
            }
            $debug['matchende_patterns'] = $matches;
        }
    } catch (Throwable $e) { $debug['mappings_error'] = $e->getMessage(); }

    // Mitglieder der aufgelösten Gruppe (= sollte für opt-out Teilnehmer ergeben)
    if ($gruppeId !== null) {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM bekannte_nutzer_gruppen WHERE gruppe_id = ?");
            $st->execute([$gruppeId]);
            $debug['gruppe_mitglieder_total'] = (int)$st->fetchColumn();

            $st = $pdo->prepare("SELECT COUNT(*) FROM bekannte_nutzer_gruppen bng
                                  JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                                  WHERE bng.gruppe_id = ? AND COALESCE(bn.aktiv,1) = 1");
            $st->execute([$gruppeId]);
            $debug['gruppe_mitglieder_aktiv'] = (int)$st->fetchColumn();

            $st = $pdo->prepare("SELECT bng.user_id, bn.name, COALESCE(bn.aktiv,1) AS aktiv
                                  FROM bekannte_nutzer_gruppen bng
                                  LEFT JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                                  WHERE bng.gruppe_id = ? LIMIT 50");
            $st->execute([$gruppeId]);
            $debug['gruppe_mitglieder_sample'] = $st->fetchAll(PDO::FETCH_ASSOC);

            // Gruppe in redaxo_gruppen lookup
            try {
                $st = $pdo->prepare("SELECT id, name, training_gruppe FROM redaxo_gruppen WHERE id = ?");
                $st->execute([$gruppeId]);
                $debug['redaxo_gruppe_row'] = $st->fetch(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {}

            // Eigene Mitgliedschaft
            $st = $pdo->prepare("SELECT 1 FROM bekannte_nutzer_gruppen WHERE gruppe_id = ? AND user_id = ?");
            $st->execute([$gruppeId, $user['user_id']]);
            $debug['eigene_mitgliedschaft'] = (bool)$st->fetch();
        } catch (Throwable $e) { $debug['gruppe_lookup_error'] = $e->getMessage(); }
    }

    // Alle Trainingsgruppen mit Mitgliederzahl — zeigt ob die Gruppe woanders Mitglieder hat
    try {
        $debug['alle_trainingsgruppen'] = $pdo->query("
            SELECT g.id, g.name, COUNT(bg.user_id) AS mitglieder
            FROM redaxo_gruppen g
            LEFT JOIN bekannte_nutzer_gruppen bg ON bg.gruppe_id = g.id
            WHERE g.training_gruppe = 1
            GROUP BY g.id, g.name
            ORDER BY g.name
        ")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {}

    $response['_debug'] = $debug;
}

json_ok($response);
