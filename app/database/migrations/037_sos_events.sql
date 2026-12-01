-- 037: SOS-Events (Notruf-Vorfälle)

CREATE TABLE IF NOT EXISTS sos_events (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    user_id         INT NOT NULL,
    erstellt_am     DATETIME DEFAULT CURRENT_TIMESTAMP,
    lat             DECIMAL(9,6) NULL,
    lon             DECIMAL(9,6) NULL,
    accuracy_m      INT NULL,
    kontext         TEXT NULL,
    aktive_trip_id  INT NULL,
    bestaetigt_am   DATETIME NULL,
    bestaetigt_von  INT NULL,
    geloest_am      DATETIME NULL,
    geloest_von     INT NULL,
    geloest_grund   VARCHAR(255) NULL,
    INDEX idx_sos_zeit (erstellt_am),
    INDEX idx_sos_offen (geloest_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
