-- Wiederkehrende Trainings pro YCom-Trainingsgruppe
CREATE TABLE IF NOT EXISTS trainingsgruppe_termine (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    trainingsgruppe_id  INT NOT NULL COMMENT 'FK auf redaxo_gruppen.id (training_gruppe=1)',
    bezeichnung         VARCHAR(150) NOT NULL,
    wochentag           TINYINT NOT NULL COMMENT '1=Mo, 2=Di, ..., 7=So',
    uhrzeit             TIME NOT NULL,
    dauer_minuten       INT DEFAULT 90,
    ort                 VARCHAR(255) NULL,
    beschreibung        TEXT NULL,
    anmeldemodus        ENUM('opt_in','opt_out') NOT NULL DEFAULT 'opt_out'
                          COMMENT 'opt_in=anmelden noetig, opt_out=abmelden noetig (default fuer Trainings)',
    aktiv               TINYINT(1) NOT NULL DEFAULT 1,
    erstellt_am         DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_gruppe (trainingsgruppe_id, aktiv),
    INDEX idx_wochentag (wochentag, aktiv)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
