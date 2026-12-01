-- Migration 001: Initiales Schema
-- Alle Tabellen der Kanuhub Vereins-App

CREATE TABLE IF NOT EXISTS schema_migrations (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    dateiname       VARCHAR(255) NOT NULL UNIQUE,
    ausgefuehrt_am  DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vorstandsmitglieder (Rollen-Verwaltung)
-- user_id entspricht member_id aus Fahrtenbuch-API
CREATE TABLE IF NOT EXISTS vorstand_mitglieder (
    user_id     INT NOT NULL PRIMARY KEY,
    name        VARCHAR(200) NOT NULL,
    hinzugefuegt_am DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Push-Subscriptions (Web Push)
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

-- News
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

CREATE TABLE IF NOT EXISTS news_lesebestaetigung (
    news_id         INT NOT NULL,
    user_id         INT NOT NULL,
    bestaetigt_am   DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (news_id, user_id),
    INDEX idx_news_id (news_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Termine (nur lokale Metadaten, Terminliste kommt von Fahrtenbuch-API)
CREATE TABLE IF NOT EXISTS termine_meta (
    termin_id_extern    VARCHAR(64) NOT NULL PRIMARY KEY,
    typ                 ENUM('Ausfahrt','Arbeitseinsatz','Feier','Versammlung','Meisterschaft') NOT NULL,
    anmeldung           ENUM('ohne','bitte') DEFAULT 'ohne',
    zielgruppe          ENUM('alle','trainingsgruppe') DEFAULT 'alle',
    trainingsgruppe_id  INT NULL,
    chat_kanal_id       INT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS termin_anmeldungen (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    termin_id   VARCHAR(64) NOT NULL,
    user_id     INT NOT NULL,
    status      ENUM('angemeldet','abgemeldet') DEFAULT 'angemeldet',
    erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_termin_user (termin_id, user_id),
    INDEX idx_termin_id (termin_id),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS training_abmeldungen (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    termin_id   VARCHAR(64) NOT NULL,
    user_id     INT NOT NULL,
    grund       TEXT,
    erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_termin_user (termin_id, user_id),
    INDEX idx_termin_id (termin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chat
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

CREATE TABLE IF NOT EXISTS chat_nachrichten (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    kanal_id    INT NOT NULL,
    user_id     INT NOT NULL,
    inhalt      TEXT,
    bild_pfad   VARCHAR(500) NULL,
    antwort_auf INT NULL,
    erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP,
    geloescht   TINYINT(1) DEFAULT 0,
    INDEX idx_kanal_id (kanal_id, erstellt_am),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_reaktionen (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    nachricht_id    INT NOT NULL,
    user_id         INT NOT NULL,
    emoji           VARCHAR(10) NOT NULL,
    erstellt_am     DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_reaktion (nachricht_id, user_id, emoji),
    INDEX idx_nachricht (nachricht_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_gelesen (
    kanal_id            INT NOT NULL,
    user_id             INT NOT NULL,
    letzte_nachricht_id INT NOT NULL,
    gelesen_am          DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (kanal_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schwarzes Brett
CREATE TABLE IF NOT EXISTS brett_kategorien (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(100) NOT NULL,
    typ             ENUM('text','verkauf') DEFAULT 'text',
    erstellt_von    INT NOT NULL,
    aktiv           TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS brett_eintraege (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    kategorie_id    INT NOT NULL,
    user_id         INT NOT NULL,
    titel           VARCHAR(255) NOT NULL,
    beschreibung    TEXT,
    preis           DECIMAL(10,2) NULL,
    zustand         VARCHAR(100) NULL,
    bild_pfad       VARCHAR(500) NULL,
    aktiv           TINYINT(1) DEFAULT 1,
    erstellt_am     DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_kategorie (kategorie_id, aktiv),
    INDEX idx_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
