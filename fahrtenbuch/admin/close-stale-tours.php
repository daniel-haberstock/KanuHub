<?php
/**
 * Aufraeum-Job: ueberfaellige Veranstaltungen abschliessen
 *
 * Schliesst Wanderfahrten / Regatten / Trainingslager, deren geplantes Enddatum
 * laenger als SessionGroupManager::STALE_GRACE_DAYS zurueckliegt UND die keine
 * offene Etappe mehr haben. Ohne diesen Job bleiben solche Veranstaltungen
 * dauerhaft im Dialog "Fahrt anschliessen" stehen, obwohl sie vorbei sind.
 *
 * Veranstaltungen mit NOCH OFFENEN Etappen werden bewusst NICHT geschlossen —
 * dabei wuerden Distanzen erfunden. Sie werden nur protokolliert und tauchen als
 * Warnung in /admin/session-groups.php auf, wo sie manuell entschieden werden.
 *
 * Aufruf:
 *   CLI:             php admin/close-stale-tours.php
 *   HTTP mit Token:  /admin/close-stale-tours.php?token=SYNC_SECRET_TOKEN
 *   Browser (Login): /admin/close-stale-tours.php?debug=1
 *   Probelauf:       zusaetzlich &dry=1 — zeigt nur an, aendert nichts
 *
 * Cronjob (taeglich):
 *   30 3 * * * /usr/bin/php /pfad/admin/close-stale-tours.php >> /pfad/admin/close-stale-tours.log 2>&1
 */

// Cron/CLI-Erkennung analog fetch-weather.php: echte CLI ODER per php-cgi aus
// Cron gestartet (kein Web-Request). Beide brauchen kein Auth.
$isCron = (PHP_SAPI === 'cli') || empty($_SERVER['REQUEST_METHOD']);

if ($isCron) {
    require_once __DIR__ . '/../config/config.php';
} elseif (
    isset($_GET['token']) &&
    defined('SYNC_SECRET_TOKEN') &&
    SYNC_SECRET_TOKEN !== '' &&
    hash_equals(SYNC_SECRET_TOKEN, $_GET['token'])
) {
    require_once __DIR__ . '/../config/config.php';
} else {
    require_once __DIR__ . '/auth_check.php';
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/SessionGroupManager.php';

$debug  = isset($_GET['debug']) || $isCron;
$dryRun = isset($_GET['dry']) || in_array('--dry', $argv ?? [], true);

if (!$isCron && !headers_sent()) {
    header('Content-Type: text/plain; charset=utf-8');
}

function cst_log(string $msg): void {
    global $debug;
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg;
    if ($debug) echo $line . "\n";
    error_log('[close-stale-tours] ' . $msg);
}

$db = Database::getInstance()->getConnection();

$grace = SessionGroupManager::STALE_GRACE_DAYS;
cst_log('Start' . ($dryRun ? ' (PROBELAUF — es wird nichts geaendert)' : '') . " — Karenz: {$grace} Tage");

$closed  = 0;
$skipped = 0;

try {
    $stale = SessionGroupManager::findStaleTours($db, $grace);

    if (empty($stale)) {
        cst_log('Keine ueberfaelligen Veranstaltungen gefunden.');
    }

    foreach ($stale as $tour) {
        $label = sprintf(
            '#%d "%s" (%s, geplantes Ende %s, %d Tage ueberfaellig, %d Etappen)',
            $tour['id'],
            $tour['name'],
            $tour['event_type'],
            $tour['effective_end'],
            $tour['days_overdue'],
            $tour['leg_count']
        );

        if ($tour['open_leg_count'] > 0) {
            $skipped++;
            cst_log("UEBERSPRUNGEN $label — noch {$tour['open_leg_count']} offene Etappe(n). "
                  . 'Manuell pruefen: /admin/session-groups.php?detail=' . (int)$tour['id']);
            continue;
        }

        if ($tour['leg_count'] === 0) {
            $skipped++;
            cst_log("UEBERSPRUNGEN $label — keine Etappen vorhanden, evtl. Fehlanlage.");
            continue;
        }

        if ($dryRun) {
            $closed++;
            cst_log("WUERDE SCHLIESSEN $label");
            continue;
        }

        // ignoreEndDate=true: das Datum ist durch findStaleTours() bereits geprueft
        if (SessionGroupManager::autoCompleteIfFinished((int)$tour['id'], $db, true)) {
            $closed++;
            cst_log("GESCHLOSSEN $label");
        } else {
            $skipped++;
            cst_log("UEBERSPRUNGEN $label — Zustand hat sich zwischenzeitlich geaendert.");
        }
    }

    cst_log(sprintf(
        'Fertig — %d %s, %d uebersprungen (manuelle Pruefung noetig).',
        $closed,
        $dryRun ? 'wuerden geschlossen' : 'geschlossen',
        $skipped
    ));
} catch (\Throwable $e) {
    cst_log('FEHLER: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!$isCron) http_response_code(500);
    exit(1);
}
