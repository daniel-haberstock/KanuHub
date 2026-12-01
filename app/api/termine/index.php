<?php
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';
require_once __DIR__ . '/../../config/config.php';

require_auth();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET erlaubt');

// ── Helfer: Curl GET mit kurzem Timeout ──────────────────────────────────
function fb_fetch(string $url, array $headers = []): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
        CURLOPT_USERAGENT      => 'Kanuhub-App/1.0',
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !$raw) return null;
    $j = json_decode($raw, true);
    return is_array($j) ? $j : null;
}

// ── 1) Bootshaus-Termine ─────────────────────────────────────────────────
// Bootshaus expandiert wiederkehrende Events bereits in einzelne Vorkommnisse.
// per_event_limit=3 → max. 3 Vorkommnisse pro Event (kommender + 2 weitere).
$base   = rtrim(FAHRTENBUCH_API_URL, '/');
$bsResp = fb_fetch($base . '/api/events/upcoming.php?days=120&limit=200&per_event_limit=3');
$bsRaw  = $bsResp['events'] ?? (is_array($bsResp) && isset($bsResp[0]) ? $bsResp : []);

// Pro extern_id sammeln, damit wir wiederkehrende Events bei Bedarf
// app-seitig auf 3 Vorkommnisse hochextrapolieren können
$bsByExtId = [];
foreach ($bsRaw as $e) {
    if (!is_array($e) || empty($e['id'])) continue;
    $bsByExtId[(string)$e['id']][] = $e;
}

// Fallback: wenn ein wiederkehrendes Event vom Bootshaus zu wenige Vorkommnisse
// liefert (alte API-Version ohne per_event_limit), generieren wir die fehlenden
// Daten lokal nach (Wochenrhythmus aus den vorhandenen 2 Vorkommnissen ableiten).
$ZIEL = 3; // gewünschte Vorkommnisse pro wiederkehrendem Termin
foreach ($bsByExtId as $extId => &$group) {
    if (count($group) >= $ZIEL) continue;
    if (!array_filter($group, fn($x) => !empty($x['is_recurring']))) continue;

    usort($group, fn($a, $b) => strcmp((string)($a['date_time'] ?? $a['date'] ?? ''),
                                       (string)($b['date_time'] ?? $b['date'] ?? '')));

    // Intervall ableiten: wenn 2 Datums vorhanden, deren Differenz nehmen, sonst 7 Tage
    $tagAbstand = 7;
    if (count($group) >= 2) {
        $d1 = strtotime(substr((string)($group[0]['date'] ?? $group[0]['date_time'] ?? ''), 0, 10));
        $d2 = strtotime(substr((string)($group[1]['date'] ?? $group[1]['date_time'] ?? ''), 0, 10));
        if ($d1 && $d2 && $d2 > $d1) {
            $tagAbstand = max(1, (int)round(($d2 - $d1) / 86400));
        }
    }

    // Letztes Vorkommnis als Vorlage nehmen, dann die fehlenden Termine erzeugen
    $letztes = end($group);
    $startDatum = strtotime(substr((string)($letztes['date'] ?? $letztes['date_time'] ?? ''), 0, 10));
    if (!$startDatum) continue;
    while (count($group) < $ZIEL) {
        $startDatum += $tagAbstand * 86400;
        $neuesDatum = date('Y-m-d', $startDatum);
        $kopie = $letztes;
        $kopie['date'] = $neuesDatum;
        if (!empty($letztes['date_time'])) {
            // Zeit-Suffix vom Original behalten
            $zeitSuffix = substr((string)$letztes['date_time'], 10);
            $kopie['date_time'] = $neuesDatum . $zeitSuffix;
        }
        $kopie['_app_extrapoliert'] = true;
        $group[] = $kopie;
    }
}
unset($group);

$bsEvents = [];
foreach ($bsByExtId as $extId => $group) {
    foreach ($group as $e) {
        // anmeldung: Bool (REDAXO/Beta) → string (App-Konvention 'bitte'/'ohne')
        $anmRaw = $e['anmeldung'] ?? $e['registration_required'] ?? null;
        if (is_bool($anmRaw))   $anm = $anmRaw ? 'bitte' : 'ohne';
        elseif ($anmRaw === 1 || $anmRaw === '1')   $anm = 'bitte';
        elseif (is_string($anmRaw) && in_array($anmRaw, ['bitte','ohne'], true)) $anm = $anmRaw;
        else $anm = 'ohne';

        // Datum aus date oder date_time-Anfang
        $datum = '';
        if (!empty($e['date']) && preg_match('/^\d{4}-\d{2}-\d{2}/', $e['date'])) {
            $datum = substr($e['date'], 0, 10);
        } elseif (!empty($e['date_time'])) {
            $datum = substr((string)$e['date_time'], 0, 10);
        }

        // Eindeutige Frontend-ID pro Vorkommnis: bs_<extern>_<YYYY-MM-DD>
        // (extern_id bleibt für API-Calls einfach die rohe ID)
        $frontendId = 'bs_' . $extId . ($datum ? '_' . $datum : '');

        $bsEvents[] = [
            'id'           => $frontendId,
            'extern_id'    => $extId,
            'quelle'       => 'bootshaus',
            'name'         => $e['name'] ?? $e['title'] ?? $e['titel'] ?? '',
            'description'  => $e['description'] ?? $e['beschreibung'] ?? '',
            'date_time'    => $e['date_time'] ?? $e['date'] ?? null,
            'time'         => $e['time'] ?? null,
            'location'     => $e['location'] ?? null,
            'anmeldung'    => $anm,
            'kategorie'    => $e['kategorie']        ?? $e['category']        ?? null,
            'kategorie_titel' => $e['kategorie_titel'] ?? $e['category_title'] ?? null,
            'zielgruppe'   => $e['zielgruppe'] ?? 'alle',
            'trainingsgruppe_id' => $e['trainingsgruppe_id'] ?? null,
            'is_recurring' => !empty($e['is_recurring']),
            // alle weiteren REDAXO-Felder durchreichen
            '_raw'         => $e,
        ];
    }
}

// ── 2) REDAXO-Termine ────────────────────────────────────────────────────
// Token siehe Plugin api_termine.php — gleicher Token wie Auth/Members
$redaxoBase  = defined('REDAXO_TERMINE_API_URL') ? REDAXO_TERMINE_API_URL : '';
$redaxoUrl   = rtrim($redaxoBase, '?') . '?months=6&limit=50';
$redaxoToken = defined('FAHRTENBUCH_API_KEY') ? FAHRTENBUCH_API_KEY : '';
$rxResp      = ($redaxoToken && $redaxoBase) ? fb_fetch($redaxoUrl, ['Authorization: Bearer ' . $redaxoToken]) : null;
$rxEvents = [];
if (!empty($rxResp['termine']) && is_array($rxResp['termine'])) {
    foreach ($rxResp['termine'] as $e) {
        // REDAXO `anmeldung`-Werte:
        //   0  = Nein (ohne)
        //   1  = Ja (Kanuhub-intern, App kümmert sich)
        //   2  = Ja-Extern (Veranstalter ist nicht Kanuhub → anzeigen, aber Anmelden nur extern)
        //   91 = unbekannt → wie 0
        $anmRaw = (int)($e['anmeldung'] ?? 0);
        $istExt = $anmRaw === 2;
        $anm    = $anmRaw === 1 ? 'bitte' : 'ohne';
        // Plätze: anmeldung_plaetze_gesamt = max, anmeldung_anzahl = aktuell belegt
        $maxTn   = isset($e['anmeldung_plaetze_gesamt']) && (int)$e['anmeldung_plaetze_gesamt'] > 0
                 ? (int)$e['anmeldung_plaetze_gesamt'] : null;
        $belegt  = isset($e['anmeldung_anzahl']) ? (int)$e['anmeldung_anzahl'] : 0;

        $rxEvents[] = [
            'id'          => 'rx_' . ($e['id'] ?? ''),
            'extern_id'   => (string)($e['id'] ?? ''),
            'quelle'      => 'redaxo',
            'name'        => $e['bezeichnung'] ?? '',
            'description' => $e['beschreibung'] ?? '',
            'date_time'   => $e['date_time'] ?? $e['datum'] ?? null,
            'time'        => null,
            'location'    => null,
            'anmeldung'   => $anm,
            'extern'      => $istExt,                              // ← Markierung externe Veranstaltung
            'kategorie'   => $e['kategorie']        ?? null,
            'kategorie_titel' => $e['kategorie_titel'] ?? null,
            'zielgruppe'  => 'alle',
            'trainingsgruppe_id' => null,
            'max_teilnehmer'    => $maxTn,                          // ← für Progress-Bar
            'anmeldungen_count' => $istExt ? $belegt : 0,           // bei extern: vom Veranstalter geführter Counter
            '_raw'        => $e,
            'anmeldung_email' => $e['anmeldung_email'] ?? null,
            'verantwortlich'  => $e['verantwortlich'] ?? null,
            'verantwortlich_extern' => $e['verantwortlich_extern'] ?? null,
            'verantwortlich_extern_display' => $e['verantwortlich_extern_display'] ?? null,
            'ausschreibung'   => $e['ausschreibung']  ?? null,
        ];
    }
}

// ── 3) Pattern-Mappings aus termin_mapping ──────────────────────────────
// Setzt pro Termin die zielgruppe (alle / trainingsgruppe X) + anmeldemodus
$mappings = [];
try {
    $pdoTmp = db();
    $stmt = $pdoTmp->query("SELECT m.*, g.name AS gruppe_name
                             FROM termin_mapping m
                             LEFT JOIN redaxo_gruppen g ON g.id = m.trainingsgruppe_id
                             WHERE m.aktiv = 1");
    $mappings = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) { /* Tabelle evtl noch nicht da */ }

// ── 4) Mergen + Sortieren ────────────────────────────────────────────────
// Die Bootshaus-API liefert REDAXO-Termine inzwischen mit (gleiche ID + Datum).
// REDAXO-Eintrag gewinnt (Anmeldung, Plätze, Ausschreibung); Zeit/Ort/Beschreibung
// werden vom Bootshaus-Duplikat übernommen, falls dort vorhanden.
$rxByKey = [];
foreach ($rxEvents as $i => $rx) {
    $rxByKey[$rx['extern_id'] . '||' . substr((string)$rx['date_time'], 0, 10)] = $i;
}
$bsEvents = array_values(array_filter($bsEvents, function($bs) use (&$rxEvents, $rxByKey) {
    $key = $bs['extern_id'] . '||' . substr((string)$bs['date_time'], 0, 10);
    if (!isset($rxByKey[$key])) return true;
    $rx = &$rxEvents[$rxByKey[$key]];
    foreach (['time', 'location', 'description'] as $f) {
        if (empty($rx[$f]) && !empty($bs[$f])) $rx[$f] = $bs[$f];
    }
    if (!empty($bs['date_time']) && substr((string)$rx['date_time'], 11) === '00:00:00'
        && substr((string)$bs['date_time'], 11) !== '00:00:00') {
        $rx['date_time'] = $bs['date_time'];
    }
    return false;
}));
$events = array_merge($bsEvents, $rxEvents);

// Pattern-Mapping anwenden
foreach ($events as &$e) {
    $name = mb_strtolower($e['name'] ?? '');
    foreach ($mappings as $map) {
        $pat = mb_strtolower($map['name_pattern']);
        if ($pat !== '' && strpos($name, $pat) !== false) {
            if ($map['trainingsgruppe_id']) {
                $e['zielgruppe']         = 'trainingsgruppe';
                $e['trainingsgruppe_id'] = (int)$map['trainingsgruppe_id'];
                $e['gruppe_name']        = $map['gruppe_name'] ?? null;
            } else {
                $e['zielgruppe'] = 'alle';
            }
            $e['anmeldemodus'] = $map['anmeldemodus'];
            $e['anmeldung']    = $map['anmeldemodus'] === 'opt_in' ? 'bitte' : 'ohne';
            break; // erstes Match gewinnt
        }
    }
}
unset($e);
usort($events, function($a, $b) {
    $ta = strtotime((string)$a['date_time']);
    $tb = strtotime((string)$b['date_time']);
    return ($ta ?: PHP_INT_MAX) <=> ($tb ?: PHP_INT_MAX);
});

// ── 4) Lokale Metadaten anziehen (anmeldestatus, training_abgemeldet) ────
try {
    $pdo = db();
    $ids = array_column($events, 'extern_id');

    // termine_meta — chat_kanal_id + zielgruppe + trainingsgruppe_id pro Termin (serien-weit)
    $metaMap = [];
    if ($ids) {
        $phMeta = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT termin_id_extern, zielgruppe, trainingsgruppe_id, chat_kanal_id, anmeldemodus,
                                       COALESCE(max_teilnehmer, NULL) AS max_teilnehmer
                                FROM termine_meta WHERE termin_id_extern IN ($phMeta)");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $metaMap[$row['termin_id_extern']] = $row;
        }
    }

    // termine_abgesagt — Absage pro (termin_id, termin_datum)
    $abgesagtMap = [];
    if ($ids) {
        $phAb = implode(',', array_fill(0, count($ids), '?'));
        try {
            $stmt = $pdo->prepare("SELECT termin_id, termin_datum, abgesagt_am, abgesagt_grund
                                    FROM termine_abgesagt WHERE termin_id IN ($phAb)");
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $abgesagtMap[$row['termin_id'] . '||' . $row['termin_datum']] = $row;
            }
        } catch (Throwable $e) { /* Migration 040 evtl. noch nicht durch */ }
    }

    // Lookup-Key: extern_id || YYYY-MM-DD (eindeutig pro Datum, auch bei wiederkehrenden)
    $angemeldet  = [];
    $abgemeldet  = [];
    $anmCounts   = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT termin_id, termin_datum, status FROM termin_anmeldungen
            WHERE termin_id IN ($ph) AND user_id = ?");
        $stmt->execute([...$ids, $user['user_id']]);
        foreach ($stmt->fetchAll() as $r) {
            $key = $r['termin_id'] . '||' . $r['termin_datum'];
            $angemeldet[$key] = $r['status'];
        }

        $stmt = $pdo->prepare("SELECT termin_id, termin_datum FROM training_abmeldungen
            WHERE termin_id IN ($ph) AND user_id = ?");
        $stmt->execute([...$ids, $user['user_id']]);
        foreach ($stmt->fetchAll() as $r) {
            $key = $r['termin_id'] . '||' . $r['termin_datum'];
            $abgemeldet[$key] = true;
        }

        // Gesamtzahl angemeldeter pro (Termin, Datum)
        $stmt = $pdo->prepare("SELECT termin_id, termin_datum, COUNT(*) AS cnt FROM termin_anmeldungen
            WHERE termin_id IN ($ph) AND status = 'angemeldet'
            GROUP BY termin_id, termin_datum");
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $r) {
            $key = $r['termin_id'] . '||' . $r['termin_datum'];
            $anmCounts[$key] = (int)$r['cnt'];
        }

        // "Termin merken" — Lookup für aktuellen User
        $gemerkt = [];
        try {
            $stmt = $pdo->prepare("SELECT termin_id, termin_datum FROM termin_merken
                WHERE termin_id IN ($ph) AND user_id = ?");
            $stmt->execute([...$ids, $user['user_id']]);
            foreach ($stmt->fetchAll() as $r) {
                $gemerkt[$r['termin_id'] . '||' . $r['termin_datum']] = true;
            }
        } catch (Throwable $e) { /* termin_merken evtl. noch nicht da */ }
    }

    foreach ($events as &$e) {
        $eid = $e['extern_id'];
        $datum = substr((string)($e['date_time'] ?? ''), 0, 10);
        $e['termin_datum']         = $datum;  // für Frontend (anmelden/abmelden Calls)
        $key = $eid . '||' . $datum;

        // Meta-Override: zielgruppe, trainingsgruppe_id, chat_kanal_id, anmeldemodus
        // Wichtig: 'alle' ist der Default für zielgruppe und 'opt_in' für anmeldemodus —
        // beide kommen oft von Stub-Zeilen (z.B. durch frühere INSERT IGNORE bei Absagen).
        // Diese Default-Werte dürfen das vom termin_mapping korrekt gesetzte NICHT überschreiben.
        if (isset($metaMap[$eid])) {
            $meta = $metaMap[$eid];
            // Echte TG-Konfiguration im meta = Trainingsgruppen-Zuordnung explizit gesetzt
            $hatEchteTgKonfig = ($meta['zielgruppe'] ?? '') === 'trainingsgruppe'
                              && !empty($meta['trainingsgruppe_id']);
            if ($hatEchteTgKonfig) {
                $e['zielgruppe']         = 'trainingsgruppe';
                $e['trainingsgruppe_id'] = (int)$meta['trainingsgruppe_id'];
                // anmeldemodus nur übernehmen wenn meta wirklich eine TG-Konfiguration hat —
                // sonst killt der NOT-NULL-Default 'opt_in' das vom Mapping gesetzte 'opt_out'
                if (!empty($meta['anmeldemodus'])) $e['anmeldemodus'] = $meta['anmeldemodus'];
            }
            if (!empty($meta['chat_kanal_id']))  $e['chat_kanal_id']  = (int)$meta['chat_kanal_id'];
            if ($meta['max_teilnehmer'] !== null && $meta['max_teilnehmer'] !== '')
                                                 $e['max_teilnehmer']  = (int)$meta['max_teilnehmer'];
        }
        // Absage pro Datum (Composite-Key) — überschreibt nur dieses Vorkommen
        if (isset($abgesagtMap[$key])) {
            $ab = $abgesagtMap[$key];
            $e['abgesagt']       = true;
            $e['abgesagt_am']    = $ab['abgesagt_am'];
            $e['abgesagt_grund'] = $ab['abgesagt_grund'];
        }
        $e['anmeldestatus']        = $angemeldet[$key] ?? null;
        $e['training_abgemeldet']  = !empty($abgemeldet[$key]);
        // Bei externen Veranstaltungen kommt anmeldungen_count vom Veranstalter-Counter (oben gesetzt).
        // Sonst aus den eigenen termin_anmeldungen.
        if (empty($e['extern'])) {
            $e['anmeldungen_count'] = $anmCounts[$key] ?? 0;
        }
        $e['gemerkt']              = !empty($gemerkt[$key]);
    }
    unset($e);

    // anmeldungen_count für opt-out-Trainings: effektive Teilnehmerzahl = Mitglieder − Abmeldungen
    // (sonst steht überall 0, weil bei opt-out niemand explizit in termin_anmeldungen ist)
    try {
        $tgCount = [];   // gruppe_id => count(aktive Mitglieder)
        $absByEv = [];   // (termin_id||termin_datum) => count(Abmeldungen)

        $tgIds = [];
        foreach ($events as $e) {
            if (($e['anmeldemodus'] ?? null) === 'opt_out' && !empty($e['trainingsgruppe_id'])) {
                $tgIds[(int)$e['trainingsgruppe_id']] = true;
            }
        }
        if ($tgIds) {
            $tgIdList = array_keys($tgIds);
            $phT = implode(',', array_fill(0, count($tgIdList), '?'));
            $st = $pdo->prepare("
                SELECT bng.gruppe_id, COUNT(*) AS cnt
                FROM bekannte_nutzer_gruppen bng
                JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                WHERE bng.gruppe_id IN ($phT) AND COALESCE(bn.aktiv,1) = 1
                GROUP BY bng.gruppe_id
            ");
            $st->execute($tgIdList);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $tgCount[(int)$r['gruppe_id']] = (int)$r['cnt'];
            }

            // Abmeldungen pro (termin_id, termin_datum) — bereits in $ph vorhanden
            $st = $pdo->prepare("
                SELECT termin_id, termin_datum, COUNT(*) AS cnt
                FROM training_abmeldungen
                WHERE termin_id IN ($ph)
                GROUP BY termin_id, termin_datum
            ");
            $st->execute($ids);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $absByEv[$r['termin_id'] . '||' . $r['termin_datum']] = (int)$r['cnt'];
            }
        }

        foreach ($events as &$e) {
            if (($e['anmeldemodus'] ?? null) !== 'opt_out') continue;
            $tg = (int)($e['trainingsgruppe_id'] ?? 0);
            if (!$tg || !isset($tgCount[$tg])) continue;
            $datum = $e['termin_datum'] ?? '';
            $key2 = ($e['extern_id'] ?? '') . '||' . $datum;
            $effective = max(0, $tgCount[$tg] - ($absByEv[$key2] ?? 0));
            // explizite Anmeldungen werden separat gezählt, opt-out + opt-in dedupen wir nicht hier
            // (kleine Überzählung im Edge-Case dass jemand zusätzlich opt-in macht ist tolerabel)
            $e['anmeldungen_count'] = $effective + ($e['anmeldungen_count'] ?? 0);
        }
        unset($e);
    } catch (Throwable $e) { /* fail-silent — kein Showstopper */ }

    // gruppe_name nachladen wo trainingsgruppe_id gesetzt ist aber kein gruppe_name
    $needGroup = [];
    foreach ($events as $e) {
        $gid = (int)($e['trainingsgruppe_id'] ?? 0);
        if ($gid && empty($e['gruppe_name'])) $needGroup[$gid] = true;
    }
    if ($needGroup) {
        $gids = array_keys($needGroup);
        $ph = implode(',', array_fill(0, count($gids), '?'));
        $stmt = $pdo->prepare("SELECT id, name FROM redaxo_gruppen WHERE id IN ($ph)");
        $stmt->execute($gids);
        $gMap = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $g) { $gMap[(int)$g['id']] = $g['name']; }
        foreach ($events as &$e) {
            $gid = (int)($e['trainingsgruppe_id'] ?? 0);
            if ($gid && empty($e['gruppe_name']) && isset($gMap[$gid])) {
                $e['gruppe_name'] = $gMap[$gid];
            }
        }
        unset($e);
    }
} catch (Throwable $e) {
    // Lokale Tabelle fehlt evtl. — leer lassen
}

// ── 5) Trainingsgruppen-Filter (bekannte_nutzer_gruppen) ─────────────────
try {
    $stmt = $pdo->prepare("SELECT gruppe_id FROM bekannte_nutzer_gruppen WHERE user_id = ?");
    $stmt->execute([$user['user_id']]);
    $myGroupIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    $isVorstand = ($user['rolle'] ?? '') === 'vorstand';

    $events = array_values(array_filter($events, function($e) use ($myGroupIds, $isVorstand) {
        if (($e['zielgruppe'] ?? 'alle') !== 'trainingsgruppe') return true;
        if ($isVorstand) return true;
        return in_array((int)($e['trainingsgruppe_id'] ?? 0), $myGroupIds, true);
    }));
} catch (Throwable $e) { /* fallback: alles zeigen */ }

// Termin-Cache aktualisieren (für Cron-Reminder) — fail-silent
try {
    $cacheStmt = $pdo->prepare("
        INSERT INTO termin_cache (termin_id, termin_datum, termin_zeit, name, location, quelle)
        VALUES (?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            termin_zeit = VALUES(termin_zeit),
            name = VALUES(name),
            location = VALUES(location),
            quelle = VALUES(quelle)
    ");
    foreach ($events as $e) {
        $datum = $e['termin_datum'] ?? substr((string)($e['date_time'] ?? ''), 0, 10);
        if (!$datum || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) continue;

        // Zeit aus date_time oder time-Feld extrahieren
        $zeit = null;
        if (!empty($e['time']) && preg_match('/^\d{1,2}:\d{2}/', $e['time'])) {
            $zeit = substr($e['time'], 0, 5) . ':00';
        } elseif (!empty($e['date_time'])) {
            $dt = strtotime($e['date_time']);
            if ($dt) {
                $hms = date('H:i:s', $dt);
                if ($hms !== '00:00:00') $zeit = $hms;
            }
        }

        $cacheStmt->execute([
            (string)$e['extern_id'],
            $datum,
            $zeit,
            mb_substr($e['name'] ?? '', 0, 255),
            isset($e['location']) ? mb_substr((string)$e['location'], 0, 255) : null,
            $e['quelle'] ?? 'bootshaus',
        ]);
    }
} catch (Throwable $e) { /* termin_cache evtl. noch nicht da — Migration 023 fehlt */ }

// _raw wird nur intern für die Pattern-Verarbeitung gebraucht — nicht an Frontend ausliefern
foreach ($events as &$e) { unset($e['_raw']); }
unset($e);

json_ok($events);
