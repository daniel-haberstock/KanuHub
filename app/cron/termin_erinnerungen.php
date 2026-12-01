<?php
/**
 * Cron-Job: Termin-Erinnerungen via Push (Vortag 19:00 Uhr).
 *
 * Sendet pro angemeldetem User eine Erinnerung am Vortag des Termins
 * zwischen 19:00 und 23:00 Uhr (Catch-Up bei Cron-Ausfall bis 22:59).
 *
 * Idempotent über `termin_erinnerungen_versendet`-Tabelle —
 * pro (termin_id, termin_datum, user_id, typ) wird genau einmal gesendet.
 *
 * 2h-Reminder ist noch offen — siehe BESPRECHUNG.md
 * (braucht Termin-Zeit-Cache, da Termine extern liegen).
 *
 * Aufruf:
 *   - HTTP:  /cron/termin_erinnerungen.php  (Basic-Auth via .htaccess)
 *   - CLI:   php cron/termin_erinnerungen.php  (kein Auth)
 *
 * Empfohlener Cron: stündlich zwischen 19 und 23 Uhr
 *   0 19-22 * * * curl -s "https://app.example.org/cron/termin_erinnerungen.php?token=..." > /dev/null
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/push.php';

$isCli = (PHP_SAPI === 'cli');
$debug = isset($_GET['debug']);
ob_start();
header('Content-Type: text/plain; charset=utf-8');

// HTTP-Schutz erfolgt via .htaccess (Basic-Auth) — siehe app/public/cron/.htaccess

$logFile = __DIR__ . '/termin_erinnerungen.log';
$start   = microtime(true);

function tlog(string $line, bool $debug = false): void {
    global $logFile;
    file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo $line . "\n";
}

date_default_timezone_set('Europe/Berlin');
$now = new DateTimeImmutable('now');
$hour = (int)$now->format('H');

tlog("=== Termin-Erinnerungen Cron @ " . $now->format('Y-m-d H:i'), $debug);

// Reservierungs-Erinnerung (2h vorher) — läuft jede Stunde, vor den Termin-Zeitfenstern
require_once __DIR__ . '/../api/lib/reservierung_erinnerung.php';
$resv = reservierung_erinnerungen_senden(fn($s) => tlog($s, $debug));
tlog("Reservierungen: {$resv['gesendet']} gesendet · {$resv['uebersprungen']} übersprungen"
     . ($resv['fehler'] ? " · FEHLER: {$resv['fehler']}" : ''), $debug);

// Abstimmungen/Fotowettbewerbe: Start, Abstimmungsbeginn, Erinnerung, Ergebnis (Nachtruhe beachtet abst_pushes selbst)
try {
    require_once __DIR__ . '/../api/lib/abstimmung.php';
    abst_pushes(fn($s) => tlog($s, $debug));
} catch (Throwable $e) { tlog('Abstimmungen FEHLER: ' . $e->getMessage(), $debug); }

// Cron läuft stündlich. Welche Reminder-Typen sind in diesem Slot fällig?
$doVortag    = ($hour >= 19 && $hour < 23);   // Vortag-19h-Push (Legacy-Block, Catch-Up bis 22:59)
$do2h        = ($hour >= 7  && $hour < 23);   // 2h-vorher-Push (außerhalb Nachtruhe 23–7, siehe push_ruhezeit)
$doVorausTag = ($hour >= 9  && $hour < 11);   // 2W/1W/1T-Reminder einmal morgens (9–10 Uhr)
if (!$doVortag && !$do2h && !$doVorausTag) {
    tlog("Außerhalb aller Sende-Zeitfenster ($hour Uhr), nichts zu tun", $debug);
    echo "OK: außerhalb Zeitfenster\n";
    exit;
}

try {
    $pdo = db();
} catch (Throwable $e) {
    tlog("FEHLER DB: " . $e->getMessage(), $debug);
    exit;
}

// Voraussetzungen prüfen
$hasReminder = false;
try {
    if ($pdo->query("SHOW TABLES LIKE 'termin_erinnerungen_versendet'")->fetch()) {
        $hasReminder = true;
    }
} catch (Throwable $e) {}
if (!$hasReminder) {
    tlog("WARN: Tabelle termin_erinnerungen_versendet fehlt — Migration 019 ausführen!", $debug);
    echo "Migration 019 fehlt\n";
    exit;
}

$tomorrow = $now->modify('+1 day')->format('Y-m-d');
$gesendetTotal = 0;
$skippedTotal  = 0;

// ============================================================
// ▶ BLOCK 1: Vortag-19h-Reminder (für Termine MORGEN)
// ============================================================
if ($doVortag) { tlog("--- Vortag-19h-Block ---", $debug);

// ── Anmeldungen für morgen sammeln ──────────────────────────────────────
$empfaenger = []; // [ ['termin_id','user_id'], ... ]

// 1) Opt-in: explizit angemeldete User
try {
    $stmt = $pdo->prepare("
        SELECT termin_id, user_id
        FROM termin_anmeldungen
        WHERE status = 'angemeldet' AND termin_datum = ?
    ");
    $stmt->execute([$tomorrow]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $empfaenger[] = ['termin_id' => $r['termin_id'], 'user_id' => (int)$r['user_id']];
    }
} catch (Throwable $e) { tlog("WARN termin_anmeldungen: " . $e->getMessage(), $debug); }

tlog("Opt-in-Anmeldungen für morgen: " . count($empfaenger), $debug);

// 2) Opt-out: Trainingsgruppen-Termine wo sich User NICHT abgemeldet hat
// Termine kommen extern (Bootshaus + REDAXO) — wir laden sie direkt im Cron
function fetch_json(string $url, array $headers = [], int $timeout = 8): ?array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_HTTPHEADER     => array_merge(['Accept: application/json'], $headers),
        CURLOPT_USERAGENT      => 'Kanuhub-App-Cron/1.0',
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200 || !$raw) return null;
    $j = json_decode($raw, true);
    return is_array($j) ? $j : null;
}

try {
    $base = defined('FAHRTENBUCH_API_URL') ? rtrim(FAHRTENBUCH_API_URL, '/') : '';
    $externalEvents = [];

    if ($base) {
        $bs = fetch_json($base . '/api/events/upcoming.php?days=2');
        $bsList = $bs['events'] ?? (is_array($bs) && isset($bs[0]) ? $bs : []);
        foreach ($bsList as $e) {
            if (empty($e['id'])) continue;
            $datum = substr((string)($e['date_time'] ?? $e['date'] ?? ''), 0, 10);
            if ($datum !== $tomorrow) continue;
            $externalEvents[] = ['id' => (string)$e['id'], 'name' => $e['name'] ?? '', 'datum' => $datum];
        }
    }

    if (defined('FAHRTENBUCH_API_KEY') && FAHRTENBUCH_API_KEY && REDAXO_TERMINE_API_URL) {
        $rx = fetch_json(REDAXO_TERMINE_API_URL . '?months=1&limit=80',
                        ['Authorization: Bearer ' . FAHRTENBUCH_API_KEY]);
        foreach (($rx['termine'] ?? []) as $e) {
            $datum = substr((string)($e['date_time'] ?? $e['datum'] ?? ''), 0, 10);
            if ($datum !== $tomorrow) continue;
            $externalEvents[] = ['id' => (string)($e['id'] ?? ''), 'name' => $e['bezeichnung'] ?? '', 'datum' => $datum];
        }
    }
    // Duplikate entfernen: Bootshaus liefert REDAXO-Termine mit (gleiche ID + Datum)
    $seen = [];
    $externalEvents = array_values(array_filter($externalEvents, function($ev) use (&$seen) {
        $key = $ev['id'] . '||' . $ev['datum'];
        if (isset($seen[$key])) return false;
        $seen[$key] = true;
        return true;
    }));
    tlog("Externe Termine für morgen: " . count($externalEvents), $debug);

    if ($externalEvents) {
        // Mappings (Pattern → trainingsgruppe + modus)
        $mappings = [];
        try {
            foreach ($pdo->query("SELECT * FROM termin_mapping WHERE aktiv = 1 AND anmeldemodus = 'opt_out' AND trainingsgruppe_id IS NOT NULL")
                         ->fetchAll(PDO::FETCH_ASSOC) as $m) { $mappings[] = $m; }
        } catch (Throwable $e) {}

        // termine_meta: Override (opt_out + trainingsgruppe_id)
        $metaMap = [];
        try {
            foreach ($pdo->query("SELECT * FROM termine_meta
                                  WHERE anmeldemodus = 'opt_out' AND trainingsgruppe_id IS NOT NULL")
                         ->fetchAll(PDO::FETCH_ASSOC) as $m) { $metaMap[$m['termin_id_extern']] = $m; }
        } catch (Throwable $e) {}

        // Group → Members
        $groupMembers = [];
        $groupIdsNeeded = [];
        foreach ($externalEvents as $ev) {
            $tgid = null;
            if (isset($metaMap[$ev['id']])) $tgid = (int)$metaMap[$ev['id']]['trainingsgruppe_id'];
            else {
                $name = mb_strtolower($ev['name']);
                foreach ($mappings as $m) {
                    $pat = mb_strtolower($m['name_pattern']);
                    if ($pat !== '' && strpos($name, $pat) !== false) { $tgid = (int)$m['trainingsgruppe_id']; break; }
                }
            }
            if ($tgid) { $groupIdsNeeded[$tgid] = true; $ev['_tgid'] = $tgid; }
        }
        $groupIdsNeeded = array_keys($groupIdsNeeded);
        if ($groupIdsNeeded) {
            $ph = implode(',', array_fill(0, count($groupIdsNeeded), '?'));
            $stmt = $pdo->prepare("SELECT bng.gruppe_id, bng.user_id
                                    FROM bekannte_nutzer_gruppen bng
                                    JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                                    WHERE bng.gruppe_id IN ($ph) AND COALESCE(bn.aktiv,1) = 1");
            $stmt->execute($groupIdsNeeded);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $groupMembers[(int)$r['gruppe_id']][] = (int)$r['user_id'];
            }
        }

        // Abmeldungen für morgen pro Termin
        $abgemeldetByEvent = [];
        if ($externalEvents) {
            $eIds = array_map(fn($e) => $e['id'], $externalEvents);
            $ph = implode(',', array_fill(0, count($eIds), '?'));
            $stmt = $pdo->prepare("SELECT termin_id, user_id FROM training_abmeldungen
                                    WHERE termin_id IN ($ph) AND termin_datum = ?");
            $stmt->execute([...$eIds, $tomorrow]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $abgemeldetByEvent[$r['termin_id']][(int)$r['user_id']] = true;
            }
        }

        $optOutAdded = 0;
        foreach ($externalEvents as $ev) {
            $tgid = null;
            if (isset($metaMap[$ev['id']])) $tgid = (int)$metaMap[$ev['id']]['trainingsgruppe_id'];
            else {
                $name = mb_strtolower($ev['name']);
                foreach ($mappings as $m) {
                    $pat = mb_strtolower($m['name_pattern']);
                    if ($pat !== '' && strpos($name, $pat) !== false) { $tgid = (int)$m['trainingsgruppe_id']; break; }
                }
            }
            if (!$tgid) continue;
            $members = $groupMembers[$tgid] ?? [];
            $skip = $abgemeldetByEvent[$ev['id']] ?? [];
            foreach ($members as $uid) {
                if (isset($skip[$uid])) continue;
                $empfaenger[] = ['termin_id' => $ev['id'], 'user_id' => $uid];
                $optOutAdded++;
            }
        }
        tlog("Opt-out-Empfänger ergänzt: $optOutAdded", $debug);
    }
} catch (Throwable $e) {
    tlog("WARN Opt-out-Block: " . $e->getMessage(), $debug);
}

// Doppelte (termin_id+user) entfernen
$seen = []; $uniq = [];
foreach ($empfaenger as $e) {
    $k = $e['termin_id'] . '|' . $e['user_id'];
    if (isset($seen[$k])) continue;
    $seen[$k] = true; $uniq[] = $e;
}
$empfaenger = $uniq;

if ($empfaenger) {
    // ── User-Toggle "termin_erinnerung" filtern ─────────────────────────────
    $userIds = array_unique(array_map(fn($e) => $e['user_id'], $empfaenger));
    $wantsReminder = [];
    try {
        $ph = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $pdo->prepare("SELECT user_id, COALESCE(termin_erinnerung,1) AS opt
                                FROM bekannte_nutzer
                                WHERE user_id IN ($ph) AND COALESCE(aktiv,1) = 1");
        $stmt->execute($userIds);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $wantsReminder[(int)$r['user_id']] = (int)$r['opt'] === 1;
        }
    } catch (Throwable $e) { tlog("WARN profil-check: " . $e->getMessage(), $debug); }

    // ── Bereits versandte filtern ────────────────────────────────────────────
    $alreadySent = [];
    try {
        $stmt = $pdo->prepare("SELECT termin_id, user_id FROM termin_erinnerungen_versendet
                                WHERE termin_datum = ? AND typ = 'vortag_19'");
        $stmt->execute([$tomorrow]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $alreadySent[$r['termin_id'] . '|' . $r['user_id']] = true;
        }
    } catch (Throwable $e) { tlog("WARN already-sent: " . $e->getMessage(), $debug); }

    $markSent = $pdo->prepare("INSERT IGNORE INTO termin_erinnerungen_versendet
        (termin_id, termin_datum, user_id, typ) VALUES (?, ?, ?, 'vortag_19')");

    $gesendet = 0;
    $skipped  = 0;
    foreach ($empfaenger as $e) {
        $uid = $e['user_id'];
        $tid = $e['termin_id'];

        if (empty($wantsReminder[$uid])) { $skipped++; continue; }
        if (!empty($alreadySent[$tid . '|' . $uid])) { $skipped++; continue; }

        send_push(
            'Erinnerung: Termin morgen',
            "Du bist morgen für einen Termin angemeldet. Tippe für Details.",
            '#/termine',
            null, null,
            [$uid]
        );

        $markSent->execute([$tid, $tomorrow, $uid]);
        $gesendet++;
    }
    tlog("Vortag: $gesendet gesendet · $skipped übersprungen", $debug);
    $gesendetTotal += $gesendet; $skippedTotal += $skipped;
}

} // end if($doVortag)

// ============================================================
// ▶ BLOCK 2: 2-Stunden-vorher-Reminder (für Termine HEUTE in 2-3h)
// ============================================================
if ($do2h) { tlog("--- 2h-Vorher-Block ---", $debug);

$gesendet2h = 0; $skipped2h = 0;

// Termin-Cache prüfen
$hasCache = false;
try {
    if ($pdo->query("SHOW TABLES LIKE 'termin_cache'")->fetch()) $hasCache = true;
} catch (Throwable $e) {}

if (!$hasCache) {
    tlog("WARN: Tabelle termin_cache fehlt — Migration 023 ausführen!", $debug);
} else {
    // Termine die in 1h45 bis 2h45 starten (Cron läuft stündlich → Fenster muss überlappen)
    $today      = $now->format('Y-m-d');
    $windowFrom = $now->modify('+1 hour 45 minutes');
    $windowTo   = $now->modify('+2 hours 45 minutes');

    // Wenn das Fenster den Tag überschreitet, überspringen — Termine nach 22:30 melden wir nicht
    if ($windowFrom->format('Y-m-d') !== $today || $windowTo->format('Y-m-d') !== $today) {
        tlog("2h-Fenster überschreitet Tagesgrenze — übersprungen", $debug);
        $termineSoon = [];
        $fromTime = $toTime = '00:00:00';
    } else {
        $fromTime = $windowFrom->format('H:i:s');
        $toTime   = $windowTo->format('H:i:s');
    }
    tlog("2h-Fenster: heute zwischen $fromTime und $toTime", $debug);

    $stmt = $pdo->prepare("SELECT termin_id, termin_datum, termin_zeit, name, location
                            FROM termin_cache
                            WHERE termin_datum = ? AND termin_zeit IS NOT NULL
                              AND termin_zeit >= ? AND termin_zeit < ?");
    $stmt->execute([$today, $fromTime, $toTime]);
    $termineSoon = $stmt->fetchAll(PDO::FETCH_ASSOC);
    tlog("Termine im 2h-Fenster: " . count($termineSoon), $debug);

    if ($termineSoon) {
        // Empfänger sammeln (gleiche Logik wie Vortag, aber für heute)
        $emp2h = [];

        // Opt-in: Anmeldungen für heute
        $eIds = array_map(fn($t) => $t['termin_id'], $termineSoon);
        $ph = implode(',', array_fill(0, count($eIds), '?'));
        $stmt = $pdo->prepare("SELECT termin_id, user_id FROM termin_anmeldungen
                                WHERE termin_id IN ($ph) AND termin_datum = ? AND status = 'angemeldet'");
        $stmt->execute([...$eIds, $today]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $emp2h[] = ['termin_id' => $r['termin_id'], 'user_id' => (int)$r['user_id']];
        }

        // Opt-out (Trainingsgruppen): wer NICHT abgemeldet ist
        $mappings = [];
        try {
            foreach ($pdo->query("SELECT * FROM termin_mapping WHERE aktiv = 1
                                  AND anmeldemodus = 'opt_out' AND trainingsgruppe_id IS NOT NULL")
                         ->fetchAll(PDO::FETCH_ASSOC) as $m) { $mappings[] = $m; }
        } catch (Throwable $e) {}

        $metaMap = [];
        try {
            foreach ($pdo->query("SELECT * FROM termine_meta
                                  WHERE anmeldemodus = 'opt_out' AND trainingsgruppe_id IS NOT NULL")
                         ->fetchAll(PDO::FETCH_ASSOC) as $m) { $metaMap[$m['termin_id_extern']] = $m; }
        } catch (Throwable $e) {}

        // Abmeldungen für heute
        $abgM = [];
        $stmt = $pdo->prepare("SELECT termin_id, user_id FROM training_abmeldungen
                                WHERE termin_id IN ($ph) AND termin_datum = ?");
        $stmt->execute([...$eIds, $today]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $abgM[$r['termin_id']][(int)$r['user_id']] = true;
        }

        // Gruppen-Member-Cache
        $gMembers = [];
        foreach ($termineSoon as $t) {
            $tid = $t['termin_id'];
            $tgid = null;
            if (isset($metaMap[$tid])) $tgid = (int)$metaMap[$tid]['trainingsgruppe_id'];
            else {
                $name = mb_strtolower($t['name']);
                foreach ($mappings as $m) {
                    $pat = mb_strtolower($m['name_pattern']);
                    if ($pat !== '' && strpos($name, $pat) !== false) { $tgid = (int)$m['trainingsgruppe_id']; break; }
                }
            }
            if (!$tgid) continue;
            if (!isset($gMembers[$tgid])) {
                $st = $pdo->prepare("SELECT bng.user_id FROM bekannte_nutzer_gruppen bng
                                      JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                                      WHERE bng.gruppe_id = ? AND COALESCE(bn.aktiv,1) = 1");
                $st->execute([$tgid]);
                $gMembers[$tgid] = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            }
            foreach ($gMembers[$tgid] as $uid) {
                if (isset($abgM[$tid][$uid])) continue;
                $emp2h[] = ['termin_id' => $tid, 'user_id' => $uid];
            }
        }

        // Deduplizieren
        $seen = []; $uniq = [];
        foreach ($emp2h as $e) {
            $k = $e['termin_id'] . '|' . $e['user_id'];
            if (isset($seen[$k])) continue;
            $seen[$k] = true; $uniq[] = $e;
        }
        $emp2h = $uniq;
        tlog("2h-Empfänger (dedupliziert): " . count($emp2h), $debug);

        // Opt-out-Filter (User-Toggle)
        $userIds2h = array_unique(array_map(fn($e) => $e['user_id'], $emp2h));
        $wants2h = [];
        if ($userIds2h) {
            $ph2 = implode(',', array_fill(0, count($userIds2h), '?'));
            $st = $pdo->prepare("SELECT user_id, COALESCE(termin_erinnerung,1) AS opt
                                  FROM bekannte_nutzer WHERE user_id IN ($ph2) AND COALESCE(aktiv,1) = 1");
            $st->execute($userIds2h);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $wants2h[(int)$r['user_id']] = (int)$r['opt'] === 1;
            }
        }

        // Bereits versandte filtern
        $sent2h = [];
        $st = $pdo->prepare("SELECT termin_id, user_id FROM termin_erinnerungen_versendet
                              WHERE termin_datum = ? AND typ = 'zwei_stunden'");
        $st->execute([$today]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sent2h[$r['termin_id'] . '|' . $r['user_id']] = true;
        }

        // Termin-Info-Lookup für Push-Text
        $tinfo = [];
        foreach ($termineSoon as $t) {
            $kurzZeit = preg_replace('/:00$/', '', $t['termin_zeit']);
            $tinfo[$t['termin_id']] = [
                'name' => $t['name'],
                'zeit' => $kurzZeit,
                'ort'  => $t['location'],
            ];
        }

        $mark2h = $pdo->prepare("INSERT IGNORE INTO termin_erinnerungen_versendet
            (termin_id, termin_datum, user_id, typ) VALUES (?, ?, ?, 'zwei_stunden')");

        foreach ($emp2h as $e) {
            $uid = $e['user_id']; $tid = $e['termin_id'];
            if (empty($wants2h[$uid])) { $skipped2h++; continue; }
            if (!empty($sent2h[$tid . '|' . $uid])) { $skipped2h++; continue; }

            $info = $tinfo[$tid] ?? null;
            $titel = "In 2h: " . ($info['name'] ?? 'Termin');
            $body  = $info ? ('Um ' . $info['zeit'] . ($info['ort'] ? ' · ' . $info['ort'] : '')) : 'Dein Termin steht an';

            send_push($titel, $body, '#/termine', null, null, [$uid]);
            $mark2h->execute([$tid, $today, $uid]);
            $gesendet2h++;
        }
        tlog("2h-Block: $gesendet2h gesendet · $skipped2h übersprungen", $debug);
        $gesendetTotal += $gesendet2h; $skippedTotal += $skipped2h;
    }
}

} // end if($do2h)

// ============================================================
// ▶ BLOCK 3: 2W/1W/1T-Voraus-Reminder (gesteuert per termine_meta.reminder_modi)
// ============================================================
if ($doVorausTag) { tlog("--- Voraus-Block (2W/1W/1T) ---", $debug);

$gesendetVoraus = 0; $skippedVoraus = 0;

// Termin-Cache muss vorhanden sein
$hasCacheV = false;
try {
    if ($pdo->query("SHOW TABLES LIKE 'termin_cache'")->fetch()) $hasCacheV = true;
} catch (Throwable $e) {}

if (!$hasCacheV) {
    tlog("WARN: Tabelle termin_cache fehlt — Migration 023 nötig", $debug);
} else {
    $modusToOffset = [
        'reminder_2w' => 14,
        'reminder_1w' => 7,
        'reminder_1d' => 1,
    ];

    foreach ($modusToOffset as $mod => $tageVoraus) {
        $zielDatum = $now->modify("+$tageVoraus days")->format('Y-m-d');

        // Termine an dem Datum
        $stmt = $pdo->prepare("SELECT termin_id, termin_datum, termin_zeit, name, location
                                FROM termin_cache WHERE termin_datum = ?");
        $stmt->execute([$zielDatum]);
        $termineV = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$termineV) { tlog("$mod ($zielDatum): keine Termine im Cache", $debug); continue; }

        // Nur Termine wo dieser Modus aktiv ist (termine_meta.reminder_modi)
        $eIds = array_map(fn($t) => $t['termin_id'], $termineV);
        $ph = implode(',', array_fill(0, count($eIds), '?'));
        $stmtMeta = $pdo->prepare("SELECT termin_id_extern, reminder_modi
                                    FROM termine_meta WHERE termin_id_extern IN ($ph)");
        $stmtMeta->execute($eIds);
        $modiMap = [];
        foreach ($stmtMeta->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $modi = array_filter(array_map('trim', explode(',', (string)$r['reminder_modi'])));
            $modiMap[$r['termin_id_extern']] = $modi;
        }

        $relevant = [];
        foreach ($termineV as $t) {
            // Default-Modi: nur 1d + 2h. 2W/1W nur wenn explizit gesetzt.
            $modiAktiv = $modiMap[$t['termin_id']] ?? ['reminder_1d','reminder_2h'];
            if (in_array($mod, $modiAktiv, true)) $relevant[] = $t;
        }
        if (!$relevant) { tlog("$mod: keine Termine mit diesem Modus aktiviert", $debug); continue; }

        // Empfänger pro Termin: angemeldete + Opt-out-Gruppe ohne Abmeldung
        $empV = [];
        $eIdsR = array_map(fn($t) => $t['termin_id'], $relevant);
        $phR = implode(',', array_fill(0, count($eIdsR), '?'));

        // Opt-in Anmeldungen
        $st = $pdo->prepare("SELECT termin_id, user_id FROM termin_anmeldungen
                              WHERE termin_id IN ($phR) AND termin_datum = ? AND status = 'angemeldet'");
        $st->execute([...$eIdsR, $zielDatum]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $empV[] = ['termin_id' => $r['termin_id'], 'user_id' => (int)$r['user_id']];
        }

        // Opt-out Trainingsgruppen
        $mappingsV = [];
        try {
            foreach ($pdo->query("SELECT * FROM termin_mapping WHERE aktiv = 1
                                  AND anmeldemodus = 'opt_out' AND trainingsgruppe_id IS NOT NULL")
                         ->fetchAll(PDO::FETCH_ASSOC) as $m) { $mappingsV[] = $m; }
        } catch (Throwable $e) {}
        $metaMapV = [];
        try {
            foreach ($pdo->query("SELECT * FROM termine_meta
                                  WHERE anmeldemodus = 'opt_out' AND trainingsgruppe_id IS NOT NULL")
                         ->fetchAll(PDO::FETCH_ASSOC) as $m) { $metaMapV[$m['termin_id_extern']] = $m; }
        } catch (Throwable $e) {}

        $abgV = [];
        $st = $pdo->prepare("SELECT termin_id, user_id FROM training_abmeldungen
                              WHERE termin_id IN ($phR) AND termin_datum = ?");
        $st->execute([...$eIdsR, $zielDatum]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $abgV[$r['termin_id']][(int)$r['user_id']] = true;
        }

        $gMembersV = [];
        foreach ($relevant as $t) {
            $tid = $t['termin_id']; $tgid = null;
            if (isset($metaMapV[$tid])) $tgid = (int)$metaMapV[$tid]['trainingsgruppe_id'];
            else {
                $name = mb_strtolower($t['name']);
                foreach ($mappingsV as $m) {
                    $pat = mb_strtolower($m['name_pattern']);
                    if ($pat !== '' && strpos($name, $pat) !== false) { $tgid = (int)$m['trainingsgruppe_id']; break; }
                }
            }
            if (!$tgid) continue;
            if (!isset($gMembersV[$tgid])) {
                $stG = $pdo->prepare("SELECT bng.user_id FROM bekannte_nutzer_gruppen bng
                                       JOIN bekannte_nutzer bn ON bn.user_id = bng.user_id
                                       WHERE bng.gruppe_id = ? AND COALESCE(bn.aktiv,1) = 1");
                $stG->execute([$tgid]);
                $gMembersV[$tgid] = array_map('intval', $stG->fetchAll(PDO::FETCH_COLUMN));
            }
            foreach ($gMembersV[$tgid] as $uid) {
                if (isset($abgV[$tid][$uid])) continue;
                $empV[] = ['termin_id' => $tid, 'user_id' => $uid];
            }
        }

        // Deduplizieren
        $seen = []; $uniq = [];
        foreach ($empV as $e) {
            $k = $e['termin_id'] . '|' . $e['user_id'];
            if (isset($seen[$k])) continue;
            $seen[$k] = true; $uniq[] = $e;
        }
        $empV = $uniq;

        // User-Toggle filtern
        $userIdsV = array_unique(array_map(fn($e) => $e['user_id'], $empV));
        $wantsV = [];
        if ($userIdsV) {
            $ph2 = implode(',', array_fill(0, count($userIdsV), '?'));
            $st = $pdo->prepare("SELECT user_id, COALESCE(termin_erinnerung,1) AS opt
                                  FROM bekannte_nutzer WHERE user_id IN ($ph2) AND COALESCE(aktiv,1) = 1");
            $st->execute($userIdsV);
            foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $wantsV[(int)$r['user_id']] = (int)$r['opt'] === 1;
            }
        }

        // Bereits versandte filtern
        $sentV = [];
        $st = $pdo->prepare("SELECT termin_id, user_id FROM termin_erinnerungen_versendet
                              WHERE termin_datum = ? AND typ = ?");
        $st->execute([$zielDatum, $mod]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sentV[$r['termin_id'] . '|' . $r['user_id']] = true;
        }

        $tinfoV = [];
        foreach ($relevant as $t) {
            $kurzZeit = $t['termin_zeit'] ? preg_replace('/:00$/', '', $t['termin_zeit']) : null;
            $tinfoV[$t['termin_id']] = [
                'name' => $t['name'],
                'zeit' => $kurzZeit,
                'ort'  => $t['location'],
            ];
        }

        $markV = $pdo->prepare("INSERT IGNORE INTO termin_erinnerungen_versendet
            (termin_id, termin_datum, user_id, typ) VALUES (?, ?, ?, ?)");

        $labelKurz = ['reminder_2w' => 'In 2 Wochen', 'reminder_1w' => 'In 1 Woche', 'reminder_1d' => 'Morgen'];
        $labelTitel = $labelKurz[$mod];

        foreach ($empV as $e) {
            $uid = $e['user_id']; $tid = $e['termin_id'];
            if (empty($wantsV[$uid])) { $skippedVoraus++; continue; }
            if (!empty($sentV[$tid . '|' . $uid])) { $skippedVoraus++; continue; }

            $info = $tinfoV[$tid] ?? null;
            $titel = "$labelTitel: " . ($info['name'] ?? 'Termin');
            $body = '';
            if ($info) {
                if ($mod === 'reminder_1d') {
                    $body = ($info['zeit'] ? 'Um ' . $info['zeit'] : 'Termin')
                          . ($info['ort'] ? ' · ' . $info['ort'] : '');
                } else {
                    $body = ($info['ort'] ? $info['ort'] . ' · ' : '')
                          . date('d.m.Y', strtotime($zielDatum))
                          . ($info['zeit'] ? ' um ' . $info['zeit'] : '');
                }
            }

            send_push($titel, $body, '#/termine', null, null, [$uid]);
            $markV->execute([$tid, $zielDatum, $uid, $mod]);
            $gesendetVoraus++;
        }
    }
    tlog("Voraus-Block: $gesendetVoraus gesendet · $skippedVoraus übersprungen", $debug);
    $gesendetTotal += $gesendetVoraus; $skippedTotal += $skippedVoraus;
}

} // end if($doVorausTag)

// ============================================================
// ▶ BLOCK 4: "Termin merken"-Reminder (1W + 1T vorher)
// User-Toggle wird IGNORIERT — User hat aktiv "merken" gewählt
// ============================================================
if ($doVorausTag) { tlog("--- Merken-Block ---", $debug);

$gesendetMerk = 0; $skippedMerk = 0;
$hasMerken = false;
try {
    if ($pdo->query("SHOW TABLES LIKE 'termin_merken'")->fetch()) $hasMerken = true;
} catch (Throwable $e) {}

if (!$hasMerken) {
    tlog("WARN: Tabelle termin_merken fehlt — Migration 026 nötig", $debug);
} else {
    foreach (['merken_1w' => 7, 'merken_1d' => 1] as $typ => $tageVoraus) {
        $zielDatum = $now->modify("+$tageVoraus days")->format('Y-m-d');

        // Alle Merken-Einträge für dieses Datum
        $stmt = $pdo->prepare("SELECT m.user_id, m.termin_id, m.termin_datum,
                                       c.name, c.termin_zeit, c.location
                                FROM termin_merken m
                                LEFT JOIN termin_cache c
                                  ON c.termin_id = m.termin_id AND c.termin_datum = m.termin_datum
                                JOIN bekannte_nutzer bn ON bn.user_id = m.user_id
                                WHERE m.termin_datum = ? AND COALESCE(bn.aktiv,1) = 1");
        $stmt->execute([$zielDatum]);
        $merker = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$merker) { tlog("$typ ($zielDatum): keine Merker", $debug); continue; }

        // Bereits versandte filtern
        $sentMerk = [];
        $st = $pdo->prepare("SELECT termin_id, user_id FROM termin_erinnerungen_versendet
                              WHERE termin_datum = ? AND typ = ?");
        $st->execute([$zielDatum, $typ]);
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $sentMerk[$r['termin_id'] . '|' . $r['user_id']] = true;
        }

        $markM = $pdo->prepare("INSERT IGNORE INTO termin_erinnerungen_versendet
            (termin_id, termin_datum, user_id, typ) VALUES (?, ?, ?, ?)");

        $labelTitel = $typ === 'merken_1w' ? 'In 1 Woche' : 'Morgen';

        foreach ($merker as $m) {
            $tid = $m['termin_id']; $uid = (int)$m['user_id'];
            if (!empty($sentMerk[$tid . '|' . $uid])) { $skippedMerk++; continue; }

            $name = $m['name'] ?? 'Termin';
            $zeit = $m['termin_zeit'] ? preg_replace('/:00$/', '', $m['termin_zeit']) : null;
            $titel = "$labelTitel: $name";
            $body  = ($m['location'] ? $m['location'] . ' · ' : '')
                   . date('d.m.Y', strtotime($zielDatum))
                   . ($zeit ? ' um ' . $zeit : '');

            // KEIN User-Toggle-Filter — User hat aktiv vorgemerkt
            send_push($titel, $body, '#/termine', null, null, [$uid]);
            $markM->execute([$tid, $zielDatum, $uid, $typ]);
            $gesendetMerk++;
        }
    }
    tlog("Merken-Block: $gesendetMerk gesendet · $skippedMerk übersprungen", $debug);
    $gesendetTotal += $gesendetMerk; $skippedTotal += $skippedMerk;
}

} // end if($doVorausTag) — Merken-Block

$dauer = round(microtime(true) - $start, 2);
$info = "$gesendetTotal Reminder gesendet · $skippedTotal übersprungen";
tlog("OK: $info in {$dauer}s", $debug);
echo "OK: $info\n";

