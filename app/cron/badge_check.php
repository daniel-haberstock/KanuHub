<?php
/**
 * Cron: Prüft pro aktivem Mitglied auf neue Badges + sendet Push.
 *
 * Logik:
 * 1. Hole alle aktiven Mitglieder mit App-Account (App-DB)
 * 2. Pro Mitglied: rufe Fahrtenbuch-API /api/badges/get-by-membership.php auf
 * 3. Filter: badges mit is_new=true → Push senden
 * 4. Wir setzen `seen` nicht — das macht das Frontend beim Öffnen der Page
 *
 * Empfohlener Cron: täglich 07:00
 *   0 7 * * * /usr/bin/php /pfad/zu/htdocs/cron/badge_check.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/push.php';

$isCli = (PHP_SAPI === 'cli');
$debug = isset($_GET['debug']);
date_default_timezone_set('Europe/Berlin');
header('Content-Type: text/plain; charset=utf-8');

$logFile = __DIR__ . '/badge_check.log';
$ts = date('Y-m-d H:i:s');

function blog(string $line): void {
    global $logFile, $ts, $debug;
    file_put_contents($logFile, "[$ts] $line\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo "$line\n";
}

if (!defined('FAHRTENBUCH_API_KEY') || !FAHRTENBUCH_API_KEY) {
    blog('ERROR: FAHRTENBUCH_API_KEY fehlt');
    exit(1);
}

// Nachtruhe 23–7 Uhr: keine Badge-Pushes; der nächste Lauf ab 7 Uhr sendet sie
if (push_ruhezeit()) {
    blog('Nachtruhe — Badge-Pushes werden beim nächsten Lauf ab 7 Uhr gesendet');
    echo "OK: Nachtruhe\n";
    exit;
}

try {
    $pdo = db();
    // Migration 048 — hier zusaetzlich abgesichert, damit der Cron nie ohne Tabelle laeuft
    $pdo->exec("CREATE TABLE IF NOT EXISTS badge_push_versendet (
                    user_id     INT          NOT NULL,
                    badge_key   VARCHAR(100) NOT NULL,
                    gesendet_am DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (user_id, badge_key)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
} catch (Throwable $e) {
    blog('ERROR DB: ' . $e->getMessage());
    exit(1);
}

// Nur frisch verdiente Badges melden (alte, nie angesehene Badges nicht nachpushen)
$MAX_ALTER_TAGE = 14;
$chkPush = $pdo->prepare("SELECT badge_key FROM badge_push_versendet WHERE user_id = ?");
$insPush = $pdo->prepare("INSERT IGNORE INTO badge_push_versendet (user_id, badge_key) VALUES (?, ?)");

$users = $pdo->query("
    SELECT user_id, membership_no, name
    FROM bekannte_nutzer
    WHERE COALESCE(aktiv,1) = 1 AND membership_no IS NOT NULL AND membership_no != ''
      AND EXISTS (SELECT 1 FROM push_subscriptions ps WHERE ps.user_id = bekannte_nutzer.user_id)
")->fetchAll(PDO::FETCH_ASSOC);

blog("Prüfe " . count($users) . " User mit Push-Subscription");

$fbBase = rtrim(FAHRTENBUCH_API_URL, '/');
$totalPushed = 0;

foreach ($users as $u) {
    $url = $fbBase . '/api/badges/get-by-membership.php?membership_no=' . urlencode($u['membership_no']);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 5,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . FAHRTENBUCH_API_KEY],
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || !$raw) continue;
    $data = json_decode($raw, true);
    if (!is_array($data) || empty($data['success'])) continue;

    // Jedes Badge nur EINMAL pushen — is_new bleibt im Fahrtenbuch stehen, bis der
    // User den Auszeichnungen-Tab oeffnet; ohne diese Liste kam derselbe Push taeglich.
    $chkPush->execute([(int)$u['user_id']]);
    $schonGepusht = array_flip($chkPush->fetchAll(PDO::FETCH_COLUMN));
    $grenze = time() - $MAX_ALTER_TAGE * 86400;

    $neueBadges = [];
    foreach ($data['badges'] ?? [] as $b) {
        if (empty($b['is_new']) || empty($b['key']) || isset($schonGepusht[$b['key']])) continue;
        $vergeben = !empty($b['awarded_at']) ? strtotime($b['awarded_at']) : false;
        if ($vergeben !== false && $vergeben < $grenze) {
            $insPush->execute([(int)$u['user_id'], $b['key']]);   // zu alt → still als erledigt merken
            continue;
        }
        $neueBadges[] = $b;
    }
    if (!$neueBadges) continue;

    $labels = array_map(fn($b) => $b['label'], array_values($neueBadges));
    $titel = '🏅 ' . count($neueBadges) . ' neue ' . (count($neueBadges) === 1 ? 'Auszeichnung' : 'Auszeichnungen');
    $body  = count($neueBadges) <= 3
        ? implode(' · ', $labels)
        : implode(' · ', array_slice($labels, 0, 2)) . ' · +' . (count($neueBadges) - 2) . ' weitere';

    // Tagesgrenze über push_taeglich (Kategorie 'badges')
    $sent = send_push_daily('badges', $titel, $body, '#/statistik?tab=badges', [(int)$u['user_id']]);
    if ($sent) {
        foreach ($neueBadges as $b) $insPush->execute([(int)$u['user_id'], $b['key']]);
        $totalPushed++;
        blog("  → Push an User {$u['user_id']} ({$u['name']}): " . count($neueBadges) . " neue Badges");
    }
}

blog("DONE: $totalPushed Pushes gesendet");
echo "OK: $totalPushed\n";

