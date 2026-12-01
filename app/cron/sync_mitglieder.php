<?php
/**
 * Cron-Sync: Mitglieder direkt aus REDAXO YCom in bekannte_nutzer importieren.
 *
 * Liest direkt rex_ycom_user + rex_ycom_group (kein Fahrtenbuch-Detour),
 * wertet ALLE Gruppen pro Mitglied aus und setzt:
 *   - rolle  = 'vorstand' wenn Gruppe "Vorstand" enthalten
 *   - aktiv  = 0          wenn Gruppe "Ex-Mitglied" enthalten
 *
 * Aufruf:
 *   - HTTP:  /cron/sync_mitglieder.php  (Basic-Auth via .htaccess)
 *   - CLI:   php cron/sync_mitglieder.php  (kein Auth — Webserver wird umgangen)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';

$isCli = (PHP_SAPI === 'cli');
$debug = isset($_GET['debug']);
ob_start(); // damit http_response_code() auch nach echo noch funktioniert
header('Content-Type: text/plain; charset=utf-8');

// HTTP-Schutz erfolgt via .htaccess (Basic-Auth) — siehe app/public/cron/.htaccess
// CLI-Aufrufe sind ohne Auth möglich (umgeht den Webserver).

$logFile = __DIR__ . '/sync_mitglieder.log';
date_default_timezone_set('Europe/Berlin');
$start   = microtime(true);
$ts      = date('Y-m-d H:i:s');

function out(string $line, bool $debug = false): void {
    global $logFile;
    file_put_contents($logFile, $line . "\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo $line . "\n";
}

out("=== $ts === sync_mitglieder gestartet (direct YCom)", $debug);

try {
    // ── 1) YCom-DB direkt ─────────────────────────────────────────────────
    $ycom = new PDO(
        'mysql:host=' . YCOM_DB_HOST . ';dbname=' . YCOM_DB_NAME . ';charset=utf8mb4',
        YCOM_DB_USER, YCOM_DB_PASS,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );

    // Gruppen-Stammdaten
    $groupMap = [];
    foreach ($ycom->query("SELECT id, name, COALESCE(training_gruppe,0) AS training_gruppe FROM rex_ycom_group") as $g) {
        $groupMap[(int)$g['id']] = ['name' => $g['name'], 'training_gruppe' => (int)$g['training_gruppe']];
    }
    out("Gruppen geladen: " . count($groupMap), $debug);
    foreach ($groupMap as $gid => $g) {
        out(sprintf("  #%d  %-30s  training=%d", $gid, $g['name'], $g['training_gruppe']), $debug);
    }

    // YCom-User: per mitglied_nr indizierte Lookup-Map fuer Groups
    $ycomByNr = []; // mitglied_nr => groupNames[]
    foreach ($ycom->query("SELECT mitglied_nr, ycom_groups FROM rex_ycom_user WHERE mitglied_nr IS NOT NULL AND mitglied_nr != ''") as $u) {
        $key = trim((string)$u['mitglied_nr']);
        if ($key === '') continue;
        $names = [];
        $pairs = [];
        foreach (explode(',', (string)$u['ycom_groups']) as $part) {
            $gid = (int)trim($part);
            if ($gid > 0 && isset($groupMap[$gid])) {
                $pairs[] = [$gid, $groupMap[$gid]['name']];
                $names[] = $groupMap[$gid]['name'];
            }
        }
        $ycomByNr[$key] = ['groups' => $names, 'pairs' => $pairs];
    }
    out("YCom-User indiziert via mitglied_nr: " . count($ycomByNr), $debug);

    // ── 2) Fahrtenbuch-Members API (liefert fahrtenbuch.members.id als user_id) ──
    $apiUrl = rtrim(FAHRTENBUCH_API_URL, '/') . '/api/members/list.php';
    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_USERAGENT      => 'Kanuhub-App-Cron/1.0',
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200) {
        throw new RuntimeException("Fahrtenbuch /api/members/list.php HTTP $code");
    }
    $body = json_decode($raw, true) ?? [];
    $fbMembers = $body['members'] ?? (is_array($body) ? $body : []);
    out("Fahrtenbuch-Mitglieder gefunden: " . count($fbMembers), $debug);

} catch (Throwable $e) {
    out("FEHLER Quellsystem: " . $e->getMessage(), $debug);
    http_response_code(500);
    echo "Fehler: " . $e->getMessage() . "\n";
    exit;
}

try {
    $pdo = db();

    // 1) Gruppen-Stammdaten lokal spiegeln (redaxo_gruppen)
    // Falls Tabelle fehlt → freundliche Meldung statt Hard-Crash
    $hasGruppenTable = (bool)$pdo->query("SHOW TABLES LIKE 'redaxo_gruppen'")->fetch();
    if (!$hasGruppenTable) {
        out("WARNUNG: Tabelle redaxo_gruppen fehlt — bitte Migration 008+009 im Loader ausführen!", $debug);
        out("Sync wird ohne Gruppen-Spiegel fortgesetzt.", $debug);
    } else {
        $upsertGruppe = $pdo->prepare("
            INSERT INTO redaxo_gruppen (id, name, training_gruppe)
            VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name),
                training_gruppe = VALUES(training_gruppe)
        ");
        foreach ($groupMap as $gid => $g) {
            $upsertGruppe->execute([$gid, $g['name'], $g['training_gruppe']]);
        }
        // Veraltete Gruppen entfernen (in REDAXO geloeschte)
        if ($groupMap) {
            $placeholders = implode(',', array_fill(0, count($groupMap), '?'));
            $del = $pdo->prepare("DELETE FROM redaxo_gruppen WHERE id NOT IN ($placeholders)");
            $del->execute(array_keys($groupMap));
        }
    }

    $hasUserGruppenTable = (bool)$pdo->query("SHOW TABLES LIKE 'bekannte_nutzer_gruppen'")->fetch();
    if (!$hasUserGruppenTable) {
        out("WARNUNG: Tabelle bekannte_nutzer_gruppen fehlt — Memberships werden nicht gespeichert.", $debug);
    }

    // Force-Vorstand per Mitgliedsnummer: bleiben Vorstand auch wenn YCom etwas anderes sagt
    $forceMns = [];
    if (defined('FORCE_VORSTAND_MEMBER_NOS') && FORCE_VORSTAND_MEMBER_NOS !== '') {
        $forceMns = array_values(array_filter(array_map('trim', explode(',', FORCE_VORSTAND_MEMBER_NOS))));
    }
    if ($forceMns) out("Force-Vorstand-Mitgliedsnummern: " . implode(', ', $forceMns), $debug);

    // membership_no-Spalte existiert evtl. noch nicht
    $hasMembershipNo = false;
    try {
        $pdo->query("SELECT membership_no FROM bekannte_nutzer LIMIT 0");
        $hasMembershipNo = true;
    } catch (Throwable $e) {}

    if ($hasMembershipNo) {
        $upsert = $pdo->prepare("
            INSERT INTO bekannte_nutzer (user_id, name, email, membership_no, status, aktiv, rolle, letzter_login)
            VALUES (?, ?, ?, ?, ?, ?, ?, NULL)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name), email = VALUES(email), membership_no = VALUES(membership_no),
                status = VALUES(status), aktiv = VALUES(aktiv), rolle = VALUES(rolle)
        ");
    } else {
        $upsert = $pdo->prepare("
            INSERT INTO bekannte_nutzer (user_id, name, email, status, aktiv, rolle, letzter_login)
            VALUES (?, ?, ?, ?, ?, ?, NULL)
            ON DUPLICATE KEY UPDATE
                name = VALUES(name), email = VALUES(email), status = VALUES(status),
                aktiv = VALUES(aktiv), rolle = VALUES(rolle)
        ");
    }

    // Gruppen-Tabelle: pro User komplett ersetzen (delete + insert)
    $deleteGruppen = $pdo->prepare("DELETE FROM bekannte_nutzer_gruppen WHERE user_id = ?");
    $insertGruppe  = $pdo->prepare("INSERT IGNORE INTO bekannte_nutzer_gruppen (user_id, gruppe_id, gruppe_name) VALUES (?,?,?)");

    $synced = 0; $vorstaende = 0; $deaktiviert = 0; $gruppenInserts = 0;
    $unmatchedYcom = 0;
    $statusZaehler = [];
    $deaktivierteIds = []; // fuer Cleanup nach dem Loop

    foreach ($fbMembers as $m) {
        // user_id = Fahrtenbuch-Members-ID — passend zum Login-Flow
        $uid          = (int)($m['id'] ?? 0);
        $name         = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
        $email        = $m['email'] ?? '';
        $membershipNo = trim((string)($m['membership_no'] ?? ''));

        // YCom-Gruppen via mitglied_nr/membership_no joinen
        $groupPairs = [];
        $groupNames = [];
        if ($membershipNo !== '' && isset($ycomByNr[$membershipNo])) {
            $groupPairs = $ycomByNr[$membershipNo]['pairs'];
            $groupNames = $ycomByNr[$membershipNo]['groups'];
        } else {
            $unmatchedYcom++;
        }

        $isVorstand = in_array('Vorstand',    $groupNames, true);
        $isEx       = in_array('Ex-Mitglied', $groupNames, true);
        // Force-Liste hat immer Vorrang — Mitglieder aus FORCE_VORSTAND_MEMBER_NOS
        // bleiben unabhaengig von ihrer YCom-Mitgliedschaft Vorstand und aktiv.
        if ($membershipNo !== '' && in_array($membershipNo, $forceMns, true)) {
            $isVorstand = true;
            $isEx       = false;
        }
        $rolle = $isVorstand ? 'vorstand' : 'mitglied';
        $aktiv = $isEx       ? 0          : 1;
        if      ($isVorstand)     $primary = 'Vorstand';
        elseif  ($isEx)           $primary = 'Ex-Mitglied';
        elseif  ($groupNames)     $primary = $groupNames[0];
        else                      $primary = null;

        $statusZaehler[$primary ?? '(null)'] = ($statusZaehler[$primary ?? '(null)'] ?? 0) + 1;

        if ($uid && $name) {
            if ($hasMembershipNo) {
                $upsert->execute([$uid, $name, $email, $membershipNo, $primary, $aktiv, $rolle]);
            } else {
                $upsert->execute([$uid, $name, $email, $primary, $aktiv, $rolle]);
            }

            // Alle Gruppen-Memberships ersetzen (nur wenn Tabelle existiert)
            if ($hasUserGruppenTable) {
                $deleteGruppen->execute([$uid]);
                foreach ($groupPairs as [$gid, $gname]) {
                    $insertGruppe->execute([$uid, $gid, $gname]);
                    $gruppenInserts++;
                }
            }

            if ($isVorstand) {
                $vorstaende++;
                out("  Vorstand: $name (ID $uid) — Gruppen: " . implode(', ', $groupNames), $debug);
            }
            if (!$aktiv) {
                $deaktiviert++;
                $deaktivierteIds[] = $uid;
            }
            if ($debug) echo sprintf("  %4d  %-30s  %s\n", $uid, $name, $primary ?? '(null)');
            $synced++;
        }
    }

    // ── Cleanup fuer Ex-Mitglieder + manuell gesperrte User ─────────────
    // 1) Alle aus gesperrte_nutzer (manuell gesperrt durch Vorstand) hinzufuegen
    try {
        $stmt = $pdo->query("SELECT user_id FROM gesperrte_nutzer");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $gid) {
            $deaktivierteIds[] = (int)$gid;
        }
    } catch (Throwable $e) { /* tabelle ggf. nicht da */ }
    $deaktivierteIds = array_values(array_unique(array_filter($deaktivierteIds)));

    $pushDeleted    = 0;
    $anmeldDeleted  = 0;
    $abmeldDeleted  = 0;
    $dmArchived     = 0;

    if ($deaktivierteIds) {
        $ph = implode(',', array_fill(0, count($deaktivierteIds), '?'));

        // 2) Push-Subscriptions loeschen
        try {
            $stmt = $pdo->prepare("DELETE FROM push_subscriptions WHERE user_id IN ($ph)");
            $stmt->execute($deaktivierteIds);
            $pushDeleted = $stmt->rowCount();
        } catch (Throwable $e) { out("WARN push_subscriptions cleanup: " . $e->getMessage(), $debug); }

        // 3) Aktive Termin-Anmeldungen fuer kuenftige Termine auf abgemeldet
        try {
            $stmt = $pdo->prepare("UPDATE termin_anmeldungen
                                    SET status = 'abgemeldet'
                                    WHERE user_id IN ($ph)
                                      AND status = 'angemeldet'
                                      AND termin_datum >= CURDATE()");
            $stmt->execute($deaktivierteIds);
            $anmeldDeleted = $stmt->rowCount();
        } catch (Throwable $e) { out("WARN termin_anmeldungen cleanup: " . $e->getMessage(), $debug); }

        // 4) Training-Abmeldungen fuer kuenftige Termine entfernen (kein Sinn mehr)
        try {
            $stmt = $pdo->prepare("DELETE FROM training_abmeldungen
                                    WHERE user_id IN ($ph)
                                      AND termin_datum >= CURDATE()");
            $stmt->execute($deaktivierteIds);
            $abmeldDeleted = $stmt->rowCount();
        } catch (Throwable $e) { out("WARN training_abmeldungen cleanup: " . $e->getMessage(), $debug); }

        // 5) Direkt-Chats archivieren (nicht loeschen — Forensik bleibt)
        try {
            $stmt = $pdo->prepare("UPDATE chat_kanaele
                                    SET archiviert = 1
                                    WHERE typ = 'direkt'
                                      AND archiviert = 0
                                      AND id IN (
                                        SELECT kanal_id FROM chat_direkt_mitglieder WHERE user_id IN ($ph)
                                      )");
            $stmt->execute($deaktivierteIds);
            $dmArchived = $stmt->rowCount();
        } catch (Throwable $e) { out("WARN dm-archivierung: " . $e->getMessage(), $debug); }

        out("Cleanup deaktivierte User (" . count($deaktivierteIds) . "): "
            . "$pushDeleted Push gel., $anmeldDeleted Anmeldungen storniert, "
            . "$abmeldDeleted Abmeldungen entf., $dmArchived DM archiviert", $debug);
    }

    $dauer = round(microtime(true) - $start, 2);
    out("--- Status-Histogramm ---", $debug);
    foreach ($statusZaehler as $s => $c) {
        out(sprintf("  %-25s %d", $s, $c), $debug);
    }
    $info = "$synced Mitglieder · $vorstaende Vorstände · $deaktiviert Ex · $gruppenInserts Gruppen-Memberships · $unmatchedYcom ohne YCom-Match";
    if ($deaktivierteIds) {
        $info .= " · Cleanup: $pushDeleted Push, $anmeldDeleted+$abmeldDeleted Termin-Eintraege, $dmArchived DM";
    }
    out("OK: $info in {$dauer}s", $debug);
    echo "OK: $info\n";

} catch (Throwable $e) {
    out("FEHLER lokaler Sync: " . $e->getMessage(), $debug);
    http_response_code(500);
    echo "Fehler: " . $e->getMessage() . "\n";
}
