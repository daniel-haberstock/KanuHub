<?php
// Diagnose-Endpunkt: zeigt DB-Status, Tabellen, Migrationen
// Schutz: nur via Loader-Passwort erreichbar
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../api/lib/db.php';

session_start();

if (!isset($_SESSION['loader_auth'])) {
    if (($_POST['password'] ?? '') === LOADER_PASSWORD) {
        $_SESSION['loader_auth'] = true;
    } else {
        echo '<form method="post"><input type="password" name="password" required><button>OK</button></form>';
        exit;
    }
}

header('Content-Type: text/plain; charset=utf-8');

try {
    $pdo = db();
    echo "=== DB CONNECTION OK ===\n\n";

    echo "=== TABELLEN ===\n";
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($tables as $t) echo "  - $t\n";
    echo "\n";

    echo "=== AUSGEFÜHRTE MIGRATIONEN ===\n";
    if (in_array('schema_migrations', $tables)) {
        $migs = $pdo->query("SELECT dateiname, ausgefuehrt_am FROM schema_migrations ORDER BY id")->fetchAll();
        foreach ($migs as $m) echo "  - {$m['dateiname']} ({$m['ausgefuehrt_am']})\n";
    } else {
        echo "  schema_migrations Tabelle existiert nicht!\n";
    }
    echo "\n";

    echo "=== WICHTIGE TABELLEN PRÜFEN ===\n";
    $needed = ['bekannte_nutzer', 'chat_kanaele', 'chat_nachrichten', 'chat_gelesen',
               'trainingsgruppen', 'trainingsgruppe_mitglieder', 'news', 'termine_meta'];
    foreach ($needed as $t) {
        if (in_array($t, $tables)) {
            $count = $pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
            echo "  ✓ $t ($count Zeilen)\n";
        } else {
            echo "  ✗ $t FEHLT!\n";
        }
    }
    echo "\n";

    echo "=== bekannte_nutzer SPALTEN ===\n";
    if (in_array('bekannte_nutzer', $tables)) {
        $cols = $pdo->query("SHOW COLUMNS FROM bekannte_nutzer")->fetchAll();
        foreach ($cols as $c) echo "  - {$c['Field']} ({$c['Type']})\n";
    }
    echo "\n";

    echo "=== MYSQL VERSION ===\n";
    echo "  " . $pdo->query("SELECT VERSION()")->fetchColumn() . "\n";

} catch (Throwable $e) {
    echo "FEHLER: " . $e->getMessage() . "\n";
    echo "Datei: " . $e->getFile() . ":" . $e->getLine() . "\n";
}
