CREATE TABLE IF NOT EXISTS vorstand_mitglieder (
    user_id     INT NOT NULL PRIMARY KEY,
    name        VARCHAR(200) NOT NULL,
    hinzugefuegt_am DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS push_subscriptions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    endpoint    TEXT NOT NULL,
    p256dh      TEXT NOT NULL,
    auth_key    TEXT NOT NULL,
    created_at  DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_endpoint (endpoint(191)),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS news (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    titel               VARCHAR(255) NOT NULL,
    inhalt              LONGTEXT NOT NULL,
    autor_id            INT NOT NULL,
    lesebestaetigung    TINYINT(1) DEFAULT 0,
    push_gesendet       TINYINT(1) DEFAULT 0,
    erstellt_am         DATETIME DEFAULT CURRENT_TIMESTAMP,
    veroeffentlicht     TINYINT(1) DEFAULT 1,
    INDEX idx_autor (autor_id),
    INDEX idx_veroeffentlicht (veroeffentlicht, erstellt_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS termine_meta (
    termin_id_extern    VARCHAR(64) NOT NULL PRIMARY KEY,
    typ                 ENUM('Ausfahrt','Arbeitseinsatz','Feier','Versammlung','Meisterschaft') NOT NULL,
    anmeldung           ENUM('ohne','bitte') DEFAULT 'ohne',
    zielgruppe          ENUM('alle','trainingsgruppe') DEFAULT 'alle',
    trainingsgruppe_id  INT NULL,
    chat_kanal_id       INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_kanaele (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    name                VARCHAR(100) NOT NULL,
    erstellt_von        INT NOT NULL,
    typ                 ENUM('gruppe','direkt','termin') DEFAULT 'gruppe',
    termin_id           VARCHAR(64) NULL,
    zugang              ENUM('alle','trainingsgruppe','vorstand') DEFAULT 'alle',
    trainingsgruppe_id  INT NULL,
    erstellt_am         DATETIME DEFAULT CURRENT_TIMESTAMP,
    archiviert          TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brett_kategorien (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    typ             ENUM('text','verkauf') DEFAULT 'text',
    erstellt_von    INT NOT NULL,
    aktiv           TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bekannte_nutzer (
    user_id     INT NOT NULL PRIMARY KEY,
    name        VARCHAR(200) NOT NULL,
    email       VARCHAR(255) NULL,
    telefon     VARCHAR(50) NULL,
    sichtbar    TINYINT(1) NOT NULL DEFAULT 0,
    hat_ausgeblendet TINYINT(1) NOT NULL DEFAULT 0,
    hide_statistics  TINYINT(1) NULL,
    hide_statistics_locked TINYINT(1) NOT NULL DEFAULT 0,
    hide_statistics_returned_visible TINYINT(1) NOT NULL DEFAULT 0,
    rolle       ENUM('mitglied','vorstand') DEFAULT 'mitglied',
    status      VARCHAR(40) NULL,
    letzter_login DATETIME NULL,
    erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS trainingsgruppen (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100) NOT NULL,
    beschreibung TEXT,
    aktiv        TINYINT(1) DEFAULT 1,
    erstellt_am  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gesperrte_nutzer (
    user_id      INT NOT NULL PRIMARY KEY,
    gesperrt_am  DATETIME DEFAULT CURRENT_TIMESTAMP,
    grund        TEXT,
    gesperrt_von INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO chat_kanaele (id, name, erstellt_von, typ, zugang) VALUES
(1, 'Allgemein',       1, 'gruppe', 'alle'),
(2, 'Vorstand',        1, 'gruppe', 'vorstand'),
(3, 'Rennsport-Team',  1, 'gruppe', 'trainingsgruppe');

INSERT IGNORE INTO brett_kategorien (id, name, typ, erstellt_von) VALUES
(1, 'Allgemein',    'text',    1),
(2, 'Verkauf',      'verkauf', 1),
(3, 'Gesuche',      'verkauf', 1);
