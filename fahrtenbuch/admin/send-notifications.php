<?php
/**
 * E-Mail Benachrichtigungen versenden (Cron-Skript)
 *
 * Versendet ausstehende Fahrten- und Wochen-Statistik-E-Mails aus der Queue.
 * Mitglieder die noch auf Tour sind werden übersprungen (bleibt 'pending').
 *
 * ZEITFENSTER WOCHENSTATISTIK
 * Der Queue-Eintrag für die Wochenstatistik entsteht bei der ersten beendeten
 * Fahrt der Woche (api/trips/end.php, dank UNIQUE KEY genau einmal pro Woche).
 * Ohne Fenster ginge er beim nächsten Lauf mitten in der Woche raus — genau
 * das war der Fehler. `type=weekly` wird deshalb nur im Fenster
 * Sonntag 21:00 – Montag 03:00 versendet; ausserhalb bleiben die Zeilen
 * 'pending' und gehen beim nächsten passenden Lauf raus.
 *
 * Bewusst KEIN globales exit(): die Fahrten-Mails (`type=trip`) sollen weiter
 * jeden Tag rausgehen. Gefiltert wird pro Eintrag, nicht pro Lauf.
 *
 * Aufruf:
 *   Browser (Cronjob-URL): /admin/send-notifications.php?token=SYNC_SECRET_TOKEN
 *   CLI:                   php /pfad/zu/admin/send-notifications.php
 *   Fenster übergehen:     ...&force_weekly=1   bzw. CLI --force-weekly
 *
 * Cronjobs — es braucht ZWEI Einträge, weil 20:00 ausserhalb des Fensters liegt:
 *   0 20 * * *   → Fahrten-Mails, täglich
 *   0 22 * * 0   → Wochenstatistik, Sonntagnacht
 */

require_once __DIR__ . '/../config/config.php';

if (php_sapi_name() !== 'cli') {
    $validToken = defined('SYNC_SECRET_TOKEN') &&
                  SYNC_SECRET_TOKEN !== '' &&
                  isset($_GET['token']) &&
                  hash_equals(SYNC_SECRET_TOKEN, $_GET['token']);
    if (!$validToken) {
        require_once __DIR__ . '/auth_check.php';
    }
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/TripEmailHelper.php';

$debug   = isset($_GET['debug']) || php_sapi_name() === 'cli';
$logFile = __DIR__ . '/send-notifications.log';

// ── Zeitfenster der Wochenstatistik ─────────────────────────────────
// Sonntagabend bis in die Nacht auf Montag. Grenzen hier anpassen.
const WEEKLY_FROM_HOUR = 21;   // Sonntag ab 21:00
const WEEKLY_TO_HOUR   = 3;    // Montag bis 02:59

/**
 * Darf `type=weekly` zu diesem Zeitpunkt versendet werden?
 * date('N'): 1 = Montag … 7 = Sonntag. date('G'): Stunde ohne fuehrende Null.
 */
function weeklyWindowOpen(?int $ts = null): bool
{
    $ts   = $ts ?? time();
    $dow  = (int)date('N', $ts);
    $hour = (int)date('G', $ts);

    if ($dow === 7 && $hour >= WEEKLY_FROM_HOUR) return true;   // So 21:00–23:59
    if ($dow === 1 && $hour <  WEEKLY_TO_HOUR)   return true;   // Mo 00:00–02:59
    return false;
}

$forceWeekly = isset($_GET['force_weekly']) || in_array('--force-weekly', $argv ?? [], true);
$weeklyOpen  = $forceWeekly || weeklyWindowOpen();

function notifyLog(string $msg, bool $debug, string $logFile): void
{
    $line = '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n";
    file_put_contents($logFile, $line, FILE_APPEND);
    if ($debug) {
        echo $line;
    }
}

if ($debug) {
    echo "=== E-Mail Benachrichtigungen ===\n";
    echo "Zeit: " . date('Y-m-d H:i:s') . " (" . date('D') . ")\n";
    echo "Wochenstatistik: " . ($weeklyOpen
        ? 'Fenster offen' . ($forceWeekly ? ' (erzwungen)' : '')
        : 'Fenster zu — nur So ' . WEEKLY_FROM_HOUR . ':00 bis Mo 0' . WEEKLY_TO_HOUR . ':00') . "\n\n";
    flush();
}

try {
    $db = Database::getInstance()->getConnection();

    // Alle ausstehenden Benachrichtigungen laden
    $pending = $db->query(
        "SELECT id, member_id, type, reference_key FROM email_notifications WHERE status = 'pending' ORDER BY created_at ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    notifyLog("Ausstehend: " . count($pending) . " Benachrichtigungen.", $debug, $logFile);

    $sent     = 0;
    $skipped  = 0;
    $deferred = 0;
    $failed   = 0;

    foreach ($pending as $row) {
        $memberId = (int)$row['member_id'];

        // Wochenstatistik nur im Zeitfenster — sonst bleibt der Eintrag 'pending'
        if ($row['type'] === 'weekly' && !$weeklyOpen) {
            notifyLog("Zurückgestellt (Wochenstatistik nur So " . WEEKLY_FROM_HOUR
                    . ":00–Mo 0" . WEEKLY_TO_HOUR . ":00): member_id=$memberId, ref={$row['reference_key']}",
                      $debug, $logFile);
            $deferred++;
            continue;
        }

        // Prüfen ob Mitglied noch auf Tour (aktive, nicht abgeschlossene Fahrt)
        $activeStmt = $db->prepare(
            "SELECT COUNT(*) FROM trips t
             JOIN trip_crew tc ON t.id = tc.trip_id
             WHERE tc.member_id = :mid AND t.is_completed = 0 AND t.is_backlog = 0"
        );
        $activeStmt->execute(['mid' => $memberId]);
        if ((int)$activeStmt->fetchColumn() > 0) {
            notifyLog("Übersprungen (noch auf Tour): member_id=$memberId, type={$row['type']}, ref={$row['reference_key']}", $debug, $logFile);
            $skipped++;
            continue;
        }

        try {
            TripEmailHelper::send(
                (int)$row['id'],
                $memberId,
                $row['type'],
                $row['reference_key'],
                $db
            );
            notifyLog("Gesendet: member_id=$memberId, type={$row['type']}, ref={$row['reference_key']}", $debug, $logFile);
            $sent++;
        } catch (\Throwable $e) {
            // Status auf 'failed' setzen
            $db->prepare("UPDATE email_notifications SET status='failed', sent_at=NOW() WHERE id=:id")
               ->execute(['id' => $row['id']]);
            notifyLog("Fehler: member_id=$memberId, type={$row['type']}, ref={$row['reference_key']} → " . $e->getMessage(), $debug, $logFile);
            $failed++;
        }
    }

    notifyLog("Fertig. Gesendet: $sent, Übersprungen: $skipped, "
            . "Zurückgestellt: $deferred, Fehler: $failed", $debug, $logFile);

    if ($debug) {
        echo "\n=== Fertig ===\n";
    }

} catch (\Throwable $e) {
    notifyLog("KRITISCHER FEHLER: " . $e->getMessage() . " in " . $e->getFile() . ":" . $e->getLine(), $debug, $logFile);
    if ($debug) {
        echo "FEHLER: " . $e->getMessage() . "\n";
    }
    exit(1);
}
