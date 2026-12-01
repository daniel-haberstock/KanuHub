<?php
/**
 * Cron: Geburtstags-Push an Vorstand.
 * Empfohlen: täglich 07:30
 *   30 7 * * * /usr/bin/php /pfad/zu/htdocs/cron/geburtstage.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/push.php';

date_default_timezone_set('Europe/Berlin');
header('Content-Type: text/plain; charset=utf-8');

$logFile = __DIR__ . '/geburtstage.log';
$ts = date('Y-m-d H:i:s');
$debug = isset($_GET['debug']);

function glog(string $line): void {
    global $logFile, $ts, $debug;
    file_put_contents($logFile, "[$ts] $line\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo "$line\n";
}

try {
    $pdo = db();
} catch (Throwable $e) { glog('ERROR DB: ' . $e->getMessage()); exit(1); }

// Mitglieder mit Geburtstag heute (egal Jahr)
$rows = $pdo->query("
    SELECT user_id, name, geburtstag
    FROM bekannte_nutzer
    WHERE COALESCE(aktiv,1) = 1
      AND geburtstag IS NOT NULL
      AND DATE_FORMAT(geburtstag, '%m-%d') = DATE_FORMAT(CURDATE(), '%m-%d')
")->fetchAll(PDO::FETCH_ASSOC);

if (!$rows) { glog('Heute keine Geburtstage'); echo "OK: 0\n"; exit; }
glog(count($rows) . ' Geburtstag(e) heute');

// Vorstand-User mit Push
$vorstandIds = array_map('intval', $pdo->query("
    SELECT bn.user_id FROM bekannte_nutzer bn
    WHERE bn.rolle = 'vorstand' AND COALESCE(bn.aktiv,1) = 1
      AND EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = bn.user_id)
")->fetchAll(PDO::FETCH_COLUMN));

$insVer = $pdo->prepare("INSERT IGNORE INTO geburtstag_push_versendet (user_id, jahr) VALUES (?, ?)");
$jahr = (int)date('Y');
$count = 0;

foreach ($rows as $r) {
    // Schon gesendet?
    $st = $pdo->prepare("SELECT 1 FROM geburtstag_push_versendet WHERE user_id = ? AND jahr = ?");
    $st->execute([(int)$r['user_id'], $jahr]);
    if ($st->fetch()) continue;

    $alter = $jahr - (int)substr($r['geburtstag'], 0, 4);
    if ($vorstandIds) {
        send_push('🎂 Geburtstag', $r['name'] . ' wird heute ' . $alter, '#/mitglieder', null, null, $vorstandIds);
    }
    // Auch dem User selbst — eigener Push (auch wenn Push-Toggle aus, weil eigener Geburtstag)
    send_push('🎉 Alles Gute zum Geburtstag!', 'Der Kanuhub gratuliert!', '#/home', null, null, [(int)$r['user_id']]);

    $insVer->execute([(int)$r['user_id'], $jahr]);
    $count++;
}

glog("DONE: $count Geburtstags-Pushes");
echo "OK: $count\n";
