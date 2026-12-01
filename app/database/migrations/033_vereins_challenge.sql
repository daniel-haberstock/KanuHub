-- 033: Vereins-Saison-Challenge (gemeinsames Ziel mit Meilenstein-Push)

CREATE TABLE IF NOT EXISTS vereins_challenges (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    titel         VARCHAR(120) NOT NULL,
    beschreibung  TEXT NULL,
    metric        ENUM('km','fahrten','teilnehmer') NOT NULL DEFAULT 'km',
    ziel_wert     DECIMAL(12,2) NOT NULL,
    saison_start  DATE NOT NULL,
    saison_ende   DATE NOT NULL,
    aktiv         TINYINT(1) NOT NULL DEFAULT 1,
    icon          VARCHAR(40) NULL,
    erstellt_am   DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vereins_challenges_meilensteine (
    challenge_id  INT NOT NULL,
    prozent       TINYINT NOT NULL,
    versendet_am  DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (challenge_id, prozent)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
