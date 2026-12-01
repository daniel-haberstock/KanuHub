-- 023: Termin-Cache für Cron-Aufgaben (2h-Reminder etc.)
-- Wird beim regulären API-Aufruf in api/termine/index.php aktualisiert.
-- Speichert die Termin-Zeit pro (termin_id, termin_datum), damit der Cron
-- ohne User-Session-Context die Termine zeitlich filtern kann.

CREATE TABLE IF NOT EXISTS termin_cache (
    termin_id      VARCHAR(64) NOT NULL,
    termin_datum   DATE        NOT NULL,
    termin_zeit    TIME        NULL,        -- NULL = ganztags / Zeit unbekannt
    name           VARCHAR(255) NOT NULL,
    location       VARCHAR(255) NULL,
    quelle         ENUM('bootshaus','redaxo','manual') DEFAULT 'bootshaus',
    erstellt_am    DATETIME    DEFAULT CURRENT_TIMESTAMP,
    aktualisiert_am DATETIME   DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (termin_id, termin_datum),
    INDEX idx_termin_cache_datum (termin_datum, termin_zeit)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
