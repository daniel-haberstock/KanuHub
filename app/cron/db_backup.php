<?php
/**
 * DB-Backup-Cron — exportiert die App-Datenbank täglich nach /backups/.
 *
 * Strategie: mysqldump via shell_exec (auf Strato verfügbar).
 * Alternative: PDO-basierter PHP-Dump (langsamer, aber nicht von Shell-Exec abhängig)
 *   → wird automatisch genutzt wenn shell_exec/mysqldump nicht verfügbar.
 *

 * Aufruf:
 *   - HTTP: /cron/db_backup.php  (Basic-Auth via .htaccess)
 *   - CLI:  php cron/db_backup.php  (kein Auth)
 *
 * Retention: behält die letzten 14 Tagesbackups + die letzten 12 Monatsbackups (1. eines Monats).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';

$isCli = (PHP_SAPI === 'cli');
$debug = isset($_GET['debug']);
header('Content-Type: text/plain; charset=utf-8');

// HTTP-Schutz erfolgt via .htaccess (Basic-Auth) — siehe app/public/cron/.htaccess

$logFile    = __DIR__ . '/db_backup.log';
$backupDir  = __DIR__ . '/../../backups';
date_default_timezone_set('Europe/Berlin');
$ts         = date('Y-m-d H:i:s');
$dateStr    = date('Y-m-d');
$start      = microtime(true);

if (!is_dir($backupDir)) {
    if (!@mkdir($backupDir, 0700, true)) {
        echo "[$ts] ERROR: Backup-Verzeichnis nicht anlegbar: $backupDir\n";
        @file_put_contents($logFile, "[$ts] ERROR mkdir failed\n", FILE_APPEND);
        exit(1);
    }
    // .htaccess: Web-Zugriff sperren
    @file_put_contents($backupDir . '/.htaccess', "Require all denied\nDeny from all\n");
}

$outFile = $backupDir . "/kh_app_$dateStr.sql.gz";

if (file_exists($outFile)) {
    echo "[$ts] OK: Backup für heute existiert bereits: " . basename($outFile) . "\n";
    exit(0);
}

$dbHost = defined('DB_HOST') ? DB_HOST : 'localhost';
$dbUser = defined('DB_USER') ? DB_USER : '';
$dbPass = defined('DB_PASS') ? DB_PASS : '';
$dbName = defined('DB_NAME') ? DB_NAME : '';

if ($dbUser === '' || $dbName === '') {
    echo "[$ts] ERROR: DB-Credentials fehlen in config.php\n";
    exit(1);
}

$success = false;

// 1) mysqldump-Variante (bevorzugt — schnell + komplett)
if (function_exists('shell_exec') && !empty(shell_exec('which mysqldump 2>/dev/null')) && function_exists('proc_open')) {
    // Passwort über Env-Variable übergeben (sicher gegen ps-aux)
    $cmd = sprintf(
        'MYSQL_PWD=%s mysqldump --single-transaction --quick --hex-blob --default-character-set=utf8mb4 -h %s -u %s %s | gzip -c > %s',
        escapeshellarg($dbPass),
        escapeshellarg($dbHost),
        escapeshellarg($dbUser),
        escapeshellarg($dbName),
        escapeshellarg($outFile)
    );
    exec($cmd . ' 2>&1', $cmdOut, $rc);
    if ($rc === 0 && file_exists($outFile) && filesize($outFile) > 1024) {
        $success = true;
        echo "[$ts] OK: mysqldump → " . basename($outFile) . " (" . round(filesize($outFile)/1024) . " KB)\n";
    } else {
        echo "[$ts] WARN: mysqldump fehlgeschlagen (rc=$rc), versuche PHP-Fallback\n";
        @unlink($outFile);
    }
}

// 2) PHP-PDO-Fallback (wenn mysqldump nicht verfügbar oder gefehlt hat)
if (!$success) {
    try {
        $pdo  = db();
        $tabs = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        $sql = "-- Kanuhub App DB-Backup (PHP-Fallback)\n-- $ts\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach ($tabs as $t) {
            $sql .= "DROP TABLE IF EXISTS `$t`;\n";
            $create = $pdo->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_ASSOC);
            $sql .= $create['Create Table'] . ";\n\n";

            // Daten in Batches (max 500 Zeilen pro INSERT)
            $rowsStmt = $pdo->query("SELECT * FROM `$t`");
            $batch = [];
            $cols  = null;
            while ($row = $rowsStmt->fetch(PDO::FETCH_ASSOC)) {
                if ($cols === null) {
                    $cols = '`' . implode('`,`', array_keys($row)) . '`';
                }
                $vals = array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote($v), array_values($row));
                $batch[] = '(' . implode(',', $vals) . ')';
                if (count($batch) >= 500) {
                    $sql .= "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $batch) . ";\n";
                    $batch = [];
                }
            }
            if ($batch) {
                $sql .= "INSERT INTO `$t` ($cols) VALUES\n" . implode(",\n", $batch) . ";\n";
            }
            $sql .= "\n";
        }
        $sql .= "SET FOREIGN_KEY_CHECKS=1;\n";

        $gz = gzopen($outFile, 'w9');
        gzwrite($gz, $sql);
        gzclose($gz);
        $success = true;
        echo "[$ts] OK: PHP-Fallback → " . basename($outFile) . " (" . round(filesize($outFile)/1024) . " KB)\n";
    } catch (Throwable $e) {
        echo "[$ts] ERROR: PHP-Fallback gescheitert: " . $e->getMessage() . "\n";
        @file_put_contents($logFile, "[$ts] ERROR " . $e->getMessage() . "\n", FILE_APPEND);
        exit(1);
    }
}

// Retention: löscht alte Backups
$kept = []; $deleted = 0;
$files = glob($backupDir . '/kh_app_*.sql.gz') ?: [];
sort($files);
$today = strtotime($dateStr);

foreach ($files as $f) {
    if (!preg_match('/kh_app_(\d{4}-\d{2}-\d{2})\.sql\.gz$/', $f, $m)) continue;
    $d = $m[1];
    $tFile = strtotime($d);
    $ageDays = (int)(($today - $tFile) / 86400);
    $isMonth1 = (substr($d, -2) === '01');

    // Letzte 14 Tage IMMER behalten
    if ($ageDays <= 14) { $kept[] = basename($f); continue; }
    // Monatsbackup (1.) behalten falls jünger als 12 Monate
    if ($isMonth1 && $ageDays <= 365) { $kept[] = basename($f); continue; }
    // Sonst löschen
    if (@unlink($f)) $deleted++;
}

$dur = round(microtime(true) - $start, 2);
$line = "[$ts] DONE in {$dur}s — backup=" . basename($outFile) . " kept=" . count($kept) . " deleted=$deleted";
echo "$line\n";
@file_put_contents($logFile, $line . "\n", FILE_APPEND);
