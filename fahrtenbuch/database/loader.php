<?php
/**
 * DB-Loader fuer Beta-Fahrtenbuch
 *
 * Nachbau aus app/public/database/loader.php — fuehrt Migrations aus
 * dem Ordner database/migrations/*.sql in alphabetischer Reihenfolge aus
 * und merkt sich ausgefuehrte Dateien in schema_migrations.
 *
 * Zugang: Browser auf /database/loader.php, Passwort = LOADER_PASSWORD (config.php).
 * Nach dem Deployment loeschen oder per Webserver-Regel sperren.
 */

require_once __DIR__ . '/../config/config.php';

session_name('beta_loader_session');
session_start();

$error   = '';
$success = '';
$output  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['password'])) {
    if (defined('LOADER_PASSWORD') && $_POST['password'] === LOADER_PASSWORD) {
        $_SESSION['loader_auth'] = true;
    } else {
        $error = 'Falsches Passwort.';
    }
}

$authed = !empty($_SESSION['loader_auth']);

function loader_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("CREATE TABLE IF NOT EXISTS schema_migrations (
            id              INT AUTO_INCREMENT PRIMARY KEY,
            dateiname       VARCHAR(255) NOT NULL UNIQUE,
            ausgefuehrt_am  DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
    return $pdo;
}

function run_sql_file(string $path): array {
    $results = [];
    $sql     = file_get_contents($path);

    // Erst Kommentar-Zeilen (-- ...) entfernen, dann splitten
    $linesNoComments = array_filter(
        explode("\n", $sql),
        fn($l) => !preg_match('/^\s*--/', $l)
    );
    $sqlClean = implode("\n", $linesNoComments);

    // /* ... */ Block-Kommentare entfernen
    $sqlClean = preg_replace('#/\*.*?\*/#s', '', $sqlClean);

    $statements = array_filter(
        array_map('trim', explode(';', $sqlClean)),
        fn($s) => $s !== ''
    );
    $pdo = loader_db();
    foreach ($statements as $stmt) {
        try {
            $pdo->exec($stmt);
            $results[] = ['ok' => true, 'sql' => substr($stmt, 0, 80)];
        } catch (PDOException $e) {
            $results[] = ['ok' => false, 'sql' => substr($stmt, 0, 80), 'err' => $e->getMessage()];
        }
    }
    return $results;
}

function mark_done(string $filename): void {
    $pdo = loader_db();
    $pdo->prepare('INSERT IGNORE INTO schema_migrations (dateiname) VALUES (?)')->execute([$filename]);
}

function already_run(string $filename): bool {
    $pdo = loader_db();
    $st  = $pdo->prepare('SELECT COUNT(*) FROM schema_migrations WHERE dateiname = ?');
    $st->execute([$filename]);
    return (bool) $st->fetchColumn();
}

function get_migrations(): array {
    $files = glob(__DIR__ . '/migrations/*.sql') ?: [];
    sort($files);
    return $files;
}

if ($authed && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_POST['run_file'])) {
        $file = basename($_POST['run_file']);
        $path = __DIR__ . '/migrations/' . $file;
        if (file_exists($path)) {
            $output  = run_sql_file($path);
            mark_done($file);
            $success = 'Migration "' . $file . '" ausgefuehrt.';
        }
    } elseif (!empty($_POST['rerun_file'])) {
        $file = basename($_POST['rerun_file']);
        $path = __DIR__ . '/migrations/' . $file;
        if (file_exists($path)) {
            loader_db()->prepare('DELETE FROM schema_migrations WHERE dateiname = ?')->execute([$file]);
            $output  = run_sql_file($path);
            mark_done($file);
            $success = 'Migration "' . $file . '" erneut ausgefuehrt.';
        }
    } elseif (!empty($_POST['run_all'])) {
        foreach (get_migrations() as $path) {
            $file = basename($path);
            if (!already_run($file)) {
                $res    = run_sql_file($path);
                $output = array_merge($output, $res);
                mark_done($file);
            }
        }
        $success = 'Alle ausstehenden Migrations ausgefuehrt.';
    } elseif (!empty($_POST['free_sql'])) {
        $sql = trim($_POST['free_sql']);
        if ($sql) {
            try {
                $pdo    = loader_db();
                $st     = $pdo->query($sql);
                $rows   = $st ? $st->fetchAll() : [];
                $output = [['ok' => true, 'sql' => substr($sql, 0, 80), 'rows' => $rows]];
                $success = 'SQL ausgefuehrt.';
            } catch (PDOException $e) {
                $output = [['ok' => false, 'sql' => substr($sql, 0, 80), 'err' => $e->getMessage()]];
            }
        }
    } elseif (!empty($_POST['logout'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: ' . $_SERVER['PHP_SELF']);
        exit;
    }
}

?><!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>DB-Loader — <?= defined('CLUB_NAME') ? htmlspecialchars(CLUB_NAME) : 'Fahrtenbuch' ?></title>
<style>
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:#f5f5f5;padding:20px;color:#222}
h1{font-size:1.4rem;margin-bottom:16px;color:#0d4d4a}
.card{background:#fff;border-radius:8px;padding:20px;margin-bottom:16px;box-shadow:0 1px 4px rgba(0,0,0,.1)}
input[type=password],textarea{width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;font-size:1rem;margin-top:4px;font-family:inherit}
button{padding:8px 16px;background:#0d4d4a;color:#fff;border:none;border-radius:4px;cursor:pointer;font-size:.9rem}
button:hover{background:#18a59a}
button.danger{background:#c0392b}
button.danger:hover{background:#e74c3c}
button.small{padding:4px 10px;font-size:.8rem}
.ok{background:#d4edda;color:#155724;padding:8px;border-radius:4px;margin-top:8px}
.err{background:#f8d7da;color:#721c24;padding:8px;border-radius:4px;margin-top:8px}
.warn{background:#fff3cd;color:#856404;padding:8px;border-radius:4px;margin-bottom:8px;font-size:.85rem}
table{width:100%;border-collapse:collapse;font-size:.9rem}
th,td{text-align:left;padding:8px;border-bottom:1px solid #eee}
th{background:#f0f0f0}
.badge-ok{color:#155724;font-weight:bold}
.badge-pend{color:#856404}
pre{background:#f0f0f0;padding:8px;border-radius:4px;overflow-x:auto;font-size:.8rem;white-space:pre-wrap}
.topbar{display:flex;justify-content:space-between;align-items:center;margin-bottom:16px}
.topbar h1{margin:0}
</style>
</head>
<body>

<?php if (!$authed): ?>
<h1>DB-Loader</h1>
<div class="card">
    <h2 style="font-size:1.1rem;margin-bottom:12px">Anmelden</h2>
    <?php if ($error): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif ?>
    <?php if (!defined('LOADER_PASSWORD')): ?>
        <div class="err">LOADER_PASSWORD ist nicht in config.php definiert. Bitte ergaenzen (siehe config.sample.php).</div>
    <?php endif ?>
    <form method="post" style="margin-top:12px">
        <label>Passwort:
            <input type="password" name="password" autofocus>
        </label>
        <button type="submit" style="margin-top:12px">Anmelden</button>
    </form>
</div>

<?php else: ?>

<div class="topbar">
    <h1>DB-Loader<?= defined('CLUB_NAME') ? ' — ' . htmlspecialchars(CLUB_NAME) : '' ?></h1>
    <form method="post"><button type="submit" name="logout" value="1" class="small">Abmelden</button></form>
</div>

<div class="warn">Hinweis: Diese Datei nach dem Deployment loeschen oder per Webserver-Regel sperren.</div>

<?php if ($success): ?><div class="ok"><?= htmlspecialchars($success) ?></div><?php endif ?>

<?php if ($output): ?>
<div class="card">
    <h2 style="font-size:1rem;margin-bottom:8px">Ausgabe</h2>
    <?php foreach ($output as $r): ?>
        <div class="<?= $r['ok'] ? 'ok' : 'err' ?>" style="margin-bottom:4px">
            <?= $r['ok'] ? '&#x2713;' : '&#x2717;' ?> <code><?= htmlspecialchars($r['sql']) ?>...</code>
            <?php if (!$r['ok']): ?><br><small><?= htmlspecialchars($r['err']) ?></small><?php endif ?>
            <?php if (!empty($r['rows'])): ?>
                <pre><?= htmlspecialchars(json_encode($r['rows'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</div>
<?php endif ?>

<div class="card">
    <h2 style="font-size:1.1rem;margin-bottom:12px">Migrations</h2>
    <form method="post" style="margin-bottom:12px">
        <button type="submit" name="run_all" value="1">Alle ausstehenden ausfuehren</button>
    </form>
    <table>
        <tr><th>Datei</th><th>Status</th><th>Aktion</th></tr>
        <?php foreach (get_migrations() as $mpath):
            $file = basename($mpath);
            $done = already_run($file);
        ?>
        <tr>
            <td><?= htmlspecialchars($file) ?></td>
            <td><?= $done ? '<span class="badge-ok">&#x2713; ausgefuehrt</span>' : '<span class="badge-pend">ausstehend</span>' ?></td>
            <td>
                <?php if (!$done): ?>
                <form method="post" style="display:inline">
                    <input type="hidden" name="run_file" value="<?= htmlspecialchars($file) ?>">
                    <button type="submit" class="small">Ausfuehren</button>
                </form>
                <?php else: ?>
                <form method="post" style="display:inline" onsubmit="return confirm('Migration erneut ausfuehren? CREATE TABLE IF NOT EXISTS ist sicher, INSERT mit IGNORE auch — ALTER TABLE schlaegt bei bereits existierenden Spalten fehl.')">
                    <input type="hidden" name="rerun_file" value="<?= htmlspecialchars($file) ?>">
                    <button type="submit" class="small danger">Erneut</button>
                </form>
                <?php endif ?>
            </td>
        </tr>
        <?php endforeach ?>
        <?php if (empty(get_migrations())): ?>
        <tr><td colspan="3" style="color:#888">Keine .sql-Dateien in database/migrations/ gefunden.</td></tr>
        <?php endif ?>
    </table>
</div>

<div class="card">
    <h2 style="font-size:1.1rem;margin-bottom:8px">Freies SQL</h2>
    <div class="warn">Nur fuer Experten. Kein Undo moeglich.</div>
    <form method="post" style="margin-top:8px">
        <textarea name="free_sql" rows="5" placeholder="SELECT * FROM schema_migrations ORDER BY ausgefuehrt_am DESC;"></textarea>
        <button type="submit" class="danger" style="margin-top:8px">SQL ausfuehren</button>
    </form>
</div>

<?php endif ?>
</body>
</html>
