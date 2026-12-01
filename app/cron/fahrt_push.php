<?php
/**
 * Cron: Nach jeder abgeschlossenen Fahrt → Push an Crew-Mitglieder
 * mit Vorjahr-Vergleich + Ranglisten-Position + nächstem Badge.
 *
 * Empfohlen: alle 15 Min — Cron-Eintrag: 0,15,30,45 hourly bzw. siehe README
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/push.php';

$isCli = (PHP_SAPI === 'cli');
$debug = isset($_GET['debug']);
date_default_timezone_set('Europe/Berlin');
header('Content-Type: text/plain; charset=utf-8');

$logFile = __DIR__ . '/fahrt_push.log';
$ts = date('Y-m-d H:i:s');

function flog(string $line): void {
    global $logFile, $ts, $debug;
    file_put_contents($logFile, "[$ts] $line\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo "$line\n";
}

try {
    $pdo = db();
    $fb  = fb_db();
} catch (Throwable $e) { flog('ERROR DB: ' . $e->getMessage()); exit(1); }

// Nachtruhe 23–7 Uhr: keine Pushes. Der erste Lauf danach (7 Uhr) schaut 9 h zurück
// und holt die nachts beendeten Fahrten nach (Idempotenz über trip_push_versendet).
if (push_ruhezeit()) { flog('Nachtruhe — Fahrt-Pushes werden ab 7 Uhr nachgeholt'); echo "OK: Nachtruhe\n"; exit; }
$rueckblickMin = ((int)date('G') === PUSH_RUHE_BIS) ? 9 * 60 : 30;

// Fahrten die in den letzten 30 Min completed wurden — wir geben 5 Min Buffer für Nachkorrekturen
$st = $fb->prepare("SELECT id, boat_id, boat_name, start_date, end_date, distance, session_type
                    FROM trips
                    WHERE is_completed = 1
                      AND updated_at >= NOW() - INTERVAL $rueckblickMin MINUTE
                      AND updated_at <= NOW() - INTERVAL 5 MINUTE
                    ORDER BY updated_at DESC");
$st->execute();
$trips = $st->fetchAll(PDO::FETCH_ASSOC);

flog("Frische Fahrten: " . count($trips));
if (!$trips) { echo "OK: 0\n"; exit; }

// Saison-Start für Vergleichswerte
$jahr = (int)date('Y');
$monat = (int)date('n');
$saisonStartJahr = $monat >= 10 ? $jahr : $jahr - 1;
$saisonStart   = $saisonStartJahr . '-10-01';
$saisonStartVJ = ($saisonStartJahr - 1) . '-10-01';
$heuteSeitSS   = date('Y-m-d');
$heuteVorjahr  = date('Y-m-d', strtotime('-1 year'));

// Aktuelle Saison-Ranglisten (km pro member_id, sortiert)
$st = $fb->prepare("SELECT tc.member_id, COALESCE(SUM(t.distance),0) AS km
                    FROM trips t JOIN trip_crew tc ON tc.trip_id = t.id
                    WHERE t.start_date >= ? GROUP BY tc.member_id
                    ORDER BY km DESC");
$st->execute([$saisonStart]);
$ranglisteAll = $st->fetchAll(PDO::FETCH_ASSOC);
$totalPaddler = count($ranglisteAll);
$rangMap = [];
foreach ($ranglisteAll as $i => $r) {
    $rangMap[(int)$r['member_id']] = ['rang' => $i + 1, 'km' => (float)$r['km']];
}

$insVer = $pdo->prepare("INSERT IGNORE INTO trip_push_versendet (trip_id, user_id) VALUES (?, ?)");
$chkVer = $pdo->prepare("SELECT 1 FROM trip_push_versendet WHERE trip_id = ? AND user_id = ?");

$pushed = 0; $skipped = 0;

foreach ($trips as $t) {
    // Crew des Trips
    $st = $fb->prepare("SELECT tc.member_id, m.membership_no FROM trip_crew tc
                        JOIN members m ON m.id = tc.member_id
                        WHERE tc.trip_id = ?");
    $st->execute([$t['id']]);
    $crew = $st->fetchAll(PDO::FETCH_ASSOC);
    if (!$crew) continue;

    foreach ($crew as $c) {
        $mn = $c['membership_no'] ?? null;
        if (!$mn) continue;

        // App-User per mn finden + Push-Toggle prüfen
        $st2 = $pdo->prepare("SELECT user_id, COALESCE(nach_fahrt_push,1) AS toggle
                              FROM bekannte_nutzer
                              WHERE membership_no = ? AND COALESCE(aktiv,1) = 1
                                AND EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = bekannte_nutzer.user_id)
                              LIMIT 1");
        $st2->execute([$mn]);
        $appUser = $st2->fetch(PDO::FETCH_ASSOC);
        if (!$appUser) { $skipped++; continue; }
        if ((int)$appUser['toggle'] !== 1) { $skipped++; continue; }

        // Idempotenz
        $chkVer->execute([(int)$t['id'], (int)$appUser['user_id']]);
        if ($chkVer->fetch()) { $skipped++; continue; }

        $memberId = (int)$c['member_id'];
        $kmFahrt = (float)($t['distance'] ?? 0);
        $kmSaison = $rangMap[$memberId]['km'] ?? $kmFahrt;
        $rang = $rangMap[$memberId]['rang'] ?? null;

        // Vorjahr-Vergleich
        $stV = $fb->prepare("SELECT COALESCE(SUM(t.distance),0) FROM trips t
                              JOIN trip_crew tc ON tc.trip_id = t.id
                              WHERE tc.member_id = ? AND t.start_date BETWEEN ? AND ?");
        $stV->execute([$memberId, $saisonStartVJ, $heuteVorjahr]);
        $kmVorjahr = (float)$stV->fetchColumn();
        $diffVorjahr = $kmSaison - $kmVorjahr;

        // Push-Text bauen
        $titel = '🚣 Fahrt eingetragen' . ($kmFahrt > 0 ? ': ' . number_format($kmFahrt, 1, ',', '.') . ' km' : '');
        $lines = [];
        $lines[] = "Saison: " . number_format($kmSaison, 0, ',', '.') . ' km';
        if ($kmVorjahr > 0) {
            $vergl = $diffVorjahr >= 0
                ? '+' . number_format(abs($diffVorjahr), 0, ',', '.') . ' km vs. Vorjahr 🎉'
                : number_format($diffVorjahr, 0, ',', '.') . ' km vs. Vorjahr';
            $lines[] = $vergl;
        }
        if ($rang !== null && $totalPaddler > 1) {
            $vorRangText = '';
            if ($rang > 1) {
                $vor = $ranglisteAll[$rang - 2];
                $diff = (float)$vor['km'] - $kmSaison;
                if ($diff > 0) $vorRangText = " · " . number_format($diff, 0, ',', '.') . ' km zu Platz ' . ($rang - 1);
            }
            $lines[] = "Platz $rang von $totalPaddler" . $vorRangText;
        }
        $body = implode(' · ', $lines);

        send_push($titel, mb_substr($body, 0, 240), '#/statistik', null, null, [(int)$appUser['user_id']]);
        $insVer->execute([(int)$t['id'], (int)$appUser['user_id']]);
        $pushed++;
        if ($debug) flog("  → Fahrt #{$t['id']} → User {$appUser['user_id']} ($body)");
    }
}

flog("DONE: $pushed gesendet, $skipped übersprungen");
echo "OK: $pushed gesendet, $skipped übersprungen\n";

