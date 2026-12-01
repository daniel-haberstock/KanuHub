<?php
/**
 * Cron: Prüft alle aktiven Vereins-Challenges auf erreichte Meilensteine
 * (25%, 50%, 75%, 100%) und sendet einmaligen Push pro Schwelle.
 *
 * Empfohlener Cron: täglich 18:00 (eine vernünftige Tageszeit für Push)
 *   0 18 * * * /usr/bin/php /pfad/zu/htdocs/cron/challenge_check.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/push.php';

$isCli = (PHP_SAPI === 'cli');
$debug = isset($_GET['debug']);
date_default_timezone_set('Europe/Berlin');
header('Content-Type: text/plain; charset=utf-8');

$logFile = __DIR__ . '/challenge_check.log';
$ts = date('Y-m-d H:i:s');

function clog(string $line): void {
    global $logFile, $ts, $debug;
    file_put_contents($logFile, "[$ts] $line\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo "$line\n";
}

try {
    $pdo = db();
    $fb  = fb_db();
} catch (Throwable $e) {
    clog('ERROR DB: ' . $e->getMessage());
    exit(1);
}

$challenges = $pdo->query("SELECT * FROM vereins_challenges
                            WHERE aktiv = 1 AND saison_start <= CURDATE() AND saison_ende >= CURDATE()")
                  ->fetchAll(PDO::FETCH_ASSOC);

if (!$challenges) { clog('Keine aktiven Challenges'); echo "OK: 0\n"; exit; }

$totalPushed = 0;
foreach ($challenges as $c) {
    $cid    = (int)$c['id'];
    $metric = $c['metric'];
    $ziel   = (float)$c['ziel_wert'];

    if ($metric === 'km') {
        $st = $fb->prepare("SELECT COALESCE(SUM(distance),0) FROM trips WHERE start_date BETWEEN ? AND ?");
    } elseif ($metric === 'fahrten') {
        $st = $fb->prepare("SELECT COUNT(*) FROM trips WHERE start_date BETWEEN ? AND ?");
    } else {
        $st = $fb->prepare("SELECT COUNT(DISTINCT tc.member_id) FROM trips t
                            JOIN trip_crew tc ON tc.trip_id = t.id
                            WHERE t.start_date BETWEEN ? AND ?");
    }
    $st->execute([$c['saison_start'], $c['saison_ende']]);
    $akt = (float)$st->fetchColumn();
    $prozent = $ziel > 0 ? ($akt / $ziel) * 100 : 0;
    clog("Challenge #$cid '{$c['titel']}': $akt / $ziel = " . round($prozent, 1) . '%');

    $bereits = $pdo->prepare("SELECT prozent FROM vereins_challenges_meilensteine WHERE challenge_id = ?");
    $bereits->execute([$cid]);
    $sent = array_map('intval', $bereits->fetchAll(PDO::FETCH_COLUMN));

    $markStmt = $pdo->prepare("INSERT IGNORE INTO vereins_challenges_meilensteine (challenge_id, prozent) VALUES (?, ?)");

    foreach ([25, 50, 75, 100] as $schwelle) {
        if ($prozent < $schwelle) continue;
        if (in_array($schwelle, $sent, true)) continue;

        // Alle aktiven App-User mit Push-Subscription
        $userStmt = $pdo->query("SELECT bn.user_id FROM bekannte_nutzer bn
                                  WHERE COALESCE(bn.aktiv,1) = 1
                                    AND EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = bn.user_id)");
        $userIds = array_map('intval', $userStmt->fetchAll(PDO::FETCH_COLUMN));

        $emoji = $schwelle === 100 ? '🏆' : '🎉';
        $einheit = $metric === 'km' ? 'km' : ($metric === 'fahrten' ? 'Fahrten' : 'Teilnehmer');
        $titel = "$emoji $schwelle% des Saison-Ziels erreicht!";
        $body  = number_format($akt, 0, ',', '.') . " $einheit gemeinsam — " . $c['titel'];

        send_push($titel, $body, '#/challenge', null, null, $userIds);
        $markStmt->execute([$cid, $schwelle]);
        $totalPushed++;
        clog("  → $schwelle% Push gesendet an " . count($userIds) . ' User');
    }
}

clog("DONE: $totalPushed Meilensteine gepusht");
echo "OK: $totalPushed Meilensteine\n";
