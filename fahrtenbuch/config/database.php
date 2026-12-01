<?php
/**
 * Kanuhub Fahrtenbuch - Datenbank-Verbindungsklasse
 */

require_once __DIR__ . '/config.php';

class Database {
    private static $instance = null;
    private $conn;

    private function __construct() {
        try {
            $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=" . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => true,
            ];

            $this->conn = new PDO($dsn, DB_USER, DB_PASS, $options);
            // MySQL-Sitzung auf deutsche Zeit stellen, damit NOW()/CURDATE() zu PHP (Europe/Berlin) passen.
            // Offset statt Name, da auf Shared Hosting die Zeitzonen-Tabellen oft fehlen.
            $this->conn->exec("SET time_zone = '" . (new DateTime('now', new DateTimeZone('Europe/Berlin')))->format('P') . "'");
        } catch (PDOException $e) {
            // Kein die() mehr: das erzeugte bei kurzem Internet-/DB-Ausfall eine weiße Seite
            // bzw. kaputtes JSON (Klartext mitten in der Antwort). Stattdessen sauber werfen —
            // API-Endpunkte fangen das ab und liefern 503-JSON, der Router (index.php) rendert
            // trotzdem die Oberfläche. Keine DB-Zugangsdaten in der Meldung (Sicherheit).
            error_log('[Kanuhub Database] Verbindung fehlgeschlagen: ' . $e->getMessage());
            throw new RuntimeException('DB_CONNECT_FAILED', 0, $e);
        }
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function getConnection() {
        return $this->conn;
    }

    // Verhindert Klonen
    private function __clone() {}

    // Verhindert Deserialisierung
    public function __wakeup() {
        throw new Exception("Cannot unserialize singleton");
    }
}
