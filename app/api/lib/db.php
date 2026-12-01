<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/response.php';

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        try {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            json_error(500, 'Datenbankfehler');
        }
    }
    return $pdo;
}

/**
 * Verbindung zur Fahrtenbuch-Datenbank (für integrierte Verwaltung im Admin).
 * Wirft PDOException bei Fehler — Caller muss try/catch.
 */
function fb_db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = 'mysql:host=' . FB_DB_HOST . ';dbname=' . FB_DB_NAME . ';charset=utf8mb4';
        $pdo = new PDO($dsn, FB_DB_USER, FB_DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}
