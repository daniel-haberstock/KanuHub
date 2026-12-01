-- Migration 003: Admin-Portal + Chat-Hilfs-Tabellen

-- Bekannte User (für Chat und Admin-Übersicht)
CREATE TABLE IF NOT EXISTS bekannte_nutzer (
    user_id     INT NOT NULL PRIMARY KEY,
    name        VARCHAR(200) NOT NULL,
    email       VARCHAR(255) NULL,
    rolle       ENUM('mitglied','vorstand') DEFAULT 'mitglied',
    letzter_login DATETIME NULL,
    erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trainingsgruppen
CREATE TABLE IF NOT EXISTS trainingsgruppen (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100) NOT NULL,
    beschreibung TEXT,
    aktiv        TINYINT(1) DEFAULT 1,
    erstellt_am  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trainingsgruppe_mitglieder (
    gruppe_id        INT NOT NULL,
    user_id          INT NOT NULL,
    name             VARCHAR(200) NOT NULL,
    hinzugefuegt_am  DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (gruppe_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Gesperrte Nutzer
CREATE TABLE IF NOT EXISTS gesperrte_nutzer (
    user_id      INT NOT NULL PRIMARY KEY,
    gesperrt_am  DATETIME DEFAULT CURRENT_TIMESTAMP,
    grund        TEXT,
    gesperrt_von INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
