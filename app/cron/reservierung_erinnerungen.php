<?php
/**
 * Cron: Reservierungs-Erinnerung 2 Stunden vor Beginn.
 *
 * Läuft normalerweise automatisch mit cron/termin_erinnerungen.php (stündlich).
 * Diese Datei dient für manuellen Aufruf / Test:
 *   - HTTP: /cron/reservierung_erinnerungen.php?debug=1  (Basic-Auth via .htaccess)
 *   - CLI:  php cron/reservierung_erinnerungen.php
 * Logik: api/lib/reservierung_erinnerung.php
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/reservierung_erinnerung.php';

$debug = isset($_GET['debug']);
header('Content-Type: text/plain; charset=utf-8');
date_default_timezone_set('Europe/Berlin');

$logFile = __DIR__ . '/reservierung_erinnerungen.log';
$ts = date('Y-m-d H:i:s');
$log = function (string $line) use ($logFile, $ts, $debug): void {
    file_put_contents($logFile, "[$ts] $line\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo "$line\n";
};

$r = reservierung_erinnerungen_senden($log);
$summary = "{$r['gesendet']} Erinnerungen gesendet · {$r['uebersprungen']} übersprungen"
         . ($r['fehler'] ? " · FEHLER: {$r['fehler']}" : '');
$log("OK: $summary");
echo "OK: $summary\n";

