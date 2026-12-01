CREATE TABLE IF NOT EXISTS redaxo_gruppen (
    id              INT NOT NULL PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    training_gruppe TINYINT(1) NOT NULL DEFAULT 0,
    aktualisiert_am DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_training (training_gruppe),
    INDEX idx_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
