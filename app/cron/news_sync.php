<?php
/**
 * Cron: News aus REDAXO (News-Addon) in App-DB synchronisieren + Push-Trigger.
 *
 * Liest direkt aus der News-Tabelle (REDAXO_NEWS_TABLE) (Status='published' und publish_date <= NOW()).
 * Bei NEUEN News (rex_id noch nicht in unserer news.rex_id) → Insert + Push.
 * Bei UPDATES → Inhalt nachziehen (Titel/Text), KEIN erneuter Push.
 * Bei Status-Wechsel published → draft/archived → veroeffentlicht=0 (App-News verschwindet).
 *
 * Aufruf:
 *   - HTTP: /cron/news_sync.php  (Basic-Auth via .htaccess)
 *   - CLI:  php cron/news_sync.php  (kein Auth)
 *
 * Empfohlener Cron: alle 5 Minuten (CLI bevorzugt — keine HTTP-Auth nötig)
 *

 * Voraussetzungen:
 *   - YCOM_DB_* in config.php (REDAXO-DB-Zugang)
 *   - Migration 029 (news.rex_id + push_gesendet)
 *   - Migration 027 (bekannte_nutzer.news_benachrichtigung)
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';
require_once __DIR__ . '/../api/lib/push.php';

$isCli = (PHP_SAPI === 'cli');
$debug = isset($_GET['debug']);
header('Content-Type: text/plain; charset=utf-8');

// HTTP-Schutz erfolgt via .htaccess (Basic-Auth) — siehe app/public/cron/.htaccess

$logFile = __DIR__ . '/news_sync.log';
date_default_timezone_set('Europe/Berlin');
$ts = date('Y-m-d H:i:s');
$start = microtime(true);

function nlog(string $line, bool $debug = false): void {
    global $logFile, $ts;
    file_put_contents($logFile, "[$ts] $line\n", FILE_APPEND);
    if ($debug || PHP_SAPI === 'cli') echo "$line\n";
}

if (!defined('YCOM_DB_HOST')) {
    nlog('ERROR: YCOM_DB_* fehlen in config.php', $debug);
    exit(1);
}

// REDAXO-DB
try {
    $rex = new PDO(
        'mysql:host=' . YCOM_DB_HOST . ';dbname=' . YCOM_DB_NAME . ';charset=utf8mb4',
        YCOM_DB_USER, YCOM_DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (Throwable $e) {
    nlog('ERROR REDAXO-DB: ' . $e->getMessage(), $debug);
    exit(1);
}
$pdo = db();

// Tabellenname des REDAXO-News-Addons (konfigurierbar, nur [a-z0-9_])
$newsTable = preg_replace('/[^a-z0-9_]/i', '', REDAXO_NEWS_TABLE) ?: 'rex_news';

// News-Tabelle existiert?
try {
    $rex->query("SELECT 1 FROM `$newsTable` LIMIT 1");
} catch (Throwable $e) {
    nlog("ERROR: Tabelle $newsTable fehlt im REDAXO — ist das News-Addon installiert? (REDAXO_NEWS_TABLE)", $debug);
    exit(1);
}

// Schema-Check App-News
try {
    $pdo->query('SELECT rex_id FROM news LIMIT 1');
} catch (Throwable $e) {
    nlog('ERROR: news.rex_id fehlt — Migration 029 ausführen!', $debug);
    exit(1);
}

// ── REDAXO-News laden (alle, auch draft/archived — wir steuern via veroeffentlicht-Flag) ──
// button_label ist erst seit News-Addon 1.1.0 da → defensiv mit COALESCE im SELECT
try {
    $rexNews = $rex->query("
        SELECT id, title, slug, news_date, publish_date, preview_text, long_text,
               link_external, link_internal, images, button_label,
               status, sticky, author_id, created_at, updated_at
        FROM `$newsTable`
        ORDER BY news_date DESC, id DESC
        LIMIT 200
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $e) {
    // Fallback ohne button_label (Plugin-Version < 1.1.0)
    nlog('INFO: button_label nicht vorhanden, nutze Fallback-Query', $debug);
    $rexNews = $rex->query("
        SELECT id, title, slug, news_date, publish_date, preview_text, long_text,
               link_external, link_internal, images,
               status, sticky, author_id, created_at, updated_at
        FROM `$newsTable`
        ORDER BY news_date DESC, id DESC
        LIMIT 200
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rexNews as &$_n) { $_n['button_label'] = ''; }
    unset($_n);
}

if (!$rexNews) {
    nlog('Keine News in REDAXO', $debug);
    echo "OK: 0 News\n";
    exit;
}
nlog('REDAXO-News geladen: ' . count($rexNews) . ' · Server-Zeit (Europe/Berlin): ' . date('Y-m-d H:i:s'), $debug);

// Bestehende News in App-DB
$existing = [];
foreach ($pdo->query("SELECT id, rex_id, push_gesendet, veroeffentlicht, titel, slug, sticky
                       FROM news WHERE rex_id IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    $existing[(int)$r['rex_id']] = $r;
}

$inserted = 0; $updated = 0; $pushSent = 0; $skipped = 0;
$pushKandidaten = []; // [ ['news_id', 'titel', 'vorschau'], ... ]

// Schema-Check für neue Felder (Migration 030)
$hasNeueFelder = false;
try {
    $pdo->query('SELECT bild, link_extern, button_label, slug, sticky FROM news LIMIT 0');
    $hasNeueFelder = true;
} catch (Throwable $e) {
    nlog('WARN: news.bild/link_extern/button_label/slug/sticky fehlen — Migration 030 nicht ausgeführt. Sync läuft im Legacy-Modus (nur Titel/Inhalt).', $debug);
}

if ($hasNeueFelder) {
    $insStmt = $pdo->prepare("
        INSERT INTO news (rex_id, titel, inhalt, bild, link_extern, button_label, slug, sticky,
                          autor_id, lesebestaetigung, veroeffentlicht, push_gesendet, erstellt_am)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 0, ?)
    ");
    $updStmt = $pdo->prepare("
        UPDATE news
        SET titel = ?, inhalt = ?, bild = ?, link_extern = ?, button_label = ?,
            slug = ?, sticky = ?, veroeffentlicht = ?
        WHERE rex_id = ?
    ");
} else {
    $insStmt = $pdo->prepare("
        INSERT INTO news (rex_id, titel, inhalt, autor_id, lesebestaetigung, veroeffentlicht, push_gesendet, erstellt_am)
        VALUES (?, ?, ?, ?, 0, ?, 0, ?)
    ");
    $updStmt = $pdo->prepare("
        UPDATE news
        SET titel = ?, inhalt = ?, veroeffentlicht = ?
        WHERE rex_id = ?
    ");
}

$nowSql = date('Y-m-d H:i:s');
foreach ($rexNews as $r) {
    $rexId = (int)$r['id'];
    $statusOk     = ($r['status'] === 'published');
    $publishDate  = (string)($r['publish_date'] ?? '');
    $publishOk    = ($publishDate !== '' && $publishDate !== '0000-00-00 00:00:00')
                  ? ($publishDate <= $nowSql)
                  : true;  // leeres publish_date = sofort sichtbar
    $isPub = $statusOk && $publishOk;
    $veroeffentlicht = $isPub ? 1 : 0;
    if ($debug) {
        nlog("  rex#$rexId '" . mb_substr($r['title'], 0, 40) . "' status=" . $r['status']
            . " publish_date=$publishDate → veroeffentlicht=$veroeffentlicht", $debug);
    }

    // Inhalt: long_text bevorzugt, sonst preview_text (Direkt-Link-News haben oft nur preview)
    $inhalt = trim((string)$r['long_text']);
    if ($inhalt === '') $inhalt = trim((string)$r['preview_text']);
    $titel = mb_substr((string)$r['title'], 0, 255);

    // Erstes Bild aus Komma-Liste extrahieren
    $bild = null;
    $imgRaw = trim((string)($r['images'] ?? ''));
    if ($imgRaw !== '') {
        $imgs = array_values(array_filter(array_map('trim', explode(',', $imgRaw))));
        $bild = $imgs[0] ?? null;
        if ($bild !== null) $bild = mb_substr($bild, 0, 255);
    }

    $linkExtern  = mb_substr(trim((string)($r['link_external'] ?? '')), 0, 500) ?: null;
    $buttonLabel = mb_substr(trim((string)($r['button_label']  ?? '')), 0, 100) ?: null;
    $slug        = mb_substr(trim((string)($r['slug']          ?? '')), 0, 255) ?: null;
    $sticky      = !empty($r['sticky']) ? 1 : 0;
    $autorId     = (int)$r['author_id'];

    if (!isset($existing[$rexId])) {
        // ── Neue News ──
        $createdAt = $r['publish_date'] ?: ($r['news_date'] ?: $r['created_at']);
        if ($hasNeueFelder) {
            $insStmt->execute([$rexId, $titel, $inhalt, $bild, $linkExtern, $buttonLabel, $slug, $sticky,
                               $autorId, $veroeffentlicht, $createdAt]);
        } else {
            $insStmt->execute([$rexId, $titel, $inhalt, $autorId, $veroeffentlicht, $createdAt]);
        }
        $newsId = (int)$pdo->lastInsertId();
        $inserted++;

        if ($veroeffentlicht) {
            $vorschau = mb_substr(strip_tags($inhalt), 0, 120);
            $pushKandidaten[] = ['news_id' => $newsId, 'titel' => $titel, 'vorschau' => $vorschau];
        }
    } else {
        // ── Update bestehende News ──
        $cur = $existing[$rexId];
        $changed = false;
        if ($cur['titel'] !== $titel) $changed = true;
        if ((int)$cur['veroeffentlicht'] !== $veroeffentlicht) $changed = true;
        if ($hasNeueFelder) {
            // Auch bei Slug/Sticky-Änderung Update auslösen
            if (($cur['slug'] ?? null) !== $slug) $changed = true;
            if ((int)($cur['sticky'] ?? 0) !== $sticky) $changed = true;
        }
        // Inhalt-Diff lassen wir, immer mit-updaten wenn Titel/Status sich änderte
        if ($changed) {
            if ($hasNeueFelder) {
                $updStmt->execute([$titel, $inhalt, $bild, $linkExtern, $buttonLabel, $slug, $sticky,
                                   $veroeffentlicht, $rexId]);
            } else {
                $updStmt->execute([$titel, $inhalt, $veroeffentlicht, $rexId]);
            }
            $updated++;

            if ($veroeffentlicht && !(int)$cur['push_gesendet']) {
                $vorschau = mb_substr(strip_tags($inhalt), 0, 120);
                $pushKandidaten[] = ['news_id' => (int)$cur['id'], 'titel' => $titel, 'vorschau' => $vorschau];
            }
        } else {
            $skipped++;
        }
    }
}

// Nachtruhe 23–7 Uhr: nicht senden (push_gesendet bleibt 0). Ab 7 Uhr werden
// veröffentlichte News der letzten 24 h ohne Push nachgeholt.
if (push_ruhezeit()) {
    if ($pushKandidaten) nlog(count($pushKandidaten) . ' News-Push(es) wegen Nachtruhe verschoben', $debug);
    $pushKandidaten = [];
} else {
    $offen = $pdo->query("SELECT id AS news_id, titel, inhalt FROM news
                          WHERE veroeffentlicht = 1 AND COALESCE(push_gesendet,0) = 0
                            AND erstellt_am >= NOW() - INTERVAL 24 HOUR")->fetchAll(PDO::FETCH_ASSOC);
    $schon = array_column($pushKandidaten, 'news_id');
    foreach ($offen as $o) {
        if (in_array((int)$o['news_id'], array_map('intval', $schon), true)) continue;
        $pushKandidaten[] = ['news_id' => (int)$o['news_id'], 'titel' => $o['titel'],
                             'vorschau' => mb_substr(strip_tags((string)$o['inhalt']), 0, 120)];
    }
}

// Pushes senden
if ($pushKandidaten) {
    $markPush = $pdo->prepare("UPDATE news SET push_gesendet = 1 WHERE id = ?");
    foreach ($pushKandidaten as $p) {
        send_push_news("News: " . $p['titel'], $p['vorschau'], '#/news');
        $markPush->execute([$p['news_id']]);
        $pushSent++;
    }
}

$dauer = round(microtime(true) - $start, 2);
$summary = "$inserted neu · $updated aktualisiert · $skipped unverändert · $pushSent Push gesendet · {$dauer}s";
nlog("OK: $summary", $debug);
echo "OK: $summary\n";

