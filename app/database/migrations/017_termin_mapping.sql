-- Pattern-basiertes Mapping fuer Fahrtenbuch-/REDAXO-Termine zu Trainingsgruppen.
-- Beim Termin-Listing wird jeder Termin per Name-Pattern auf ein passendes Mapping geprueft.
-- trainingsgruppe_id NULL = "offen fuer alle".
CREATE TABLE IF NOT EXISTS termin_mapping (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    name_pattern         VARCHAR(150) NOT NULL COMMENT 'wird als LIKE %pattern% angewendet',
    trainingsgruppe_id   INT NULL COMMENT 'NULL = offen fuer alle',
    anmeldemodus         ENUM('opt_in','opt_out') NOT NULL DEFAULT 'opt_in',
    aktiv                TINYINT(1) NOT NULL DEFAULT 1,
    erstellt_am          DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_aktiv (aktiv),
    INDEX idx_gruppe (trainingsgruppe_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
