-- Medienarchiv: Ordner (eigen/sammel), Beiträge je Person, Dateien, Verwendungen.
-- Wird zusätzlich von api/lib/medien.php → medien_tabellen() angelegt (CREATE IF NOT EXISTS),
-- diese Datei dient der Dokumentation bzw. manuellen Einspielung.
CREATE TABLE IF NOT EXISTS medien_ordner (
    id           INT AUTO_INCREMENT PRIMARY KEY,
    typ          ENUM('eigen','sammel') NOT NULL DEFAULT 'eigen',
    titel        VARCHAR(150) NOT NULL,
    datum        DATE NULL,
    beschreibung TEXT NULL,
    offen        TINYINT(1) NOT NULL DEFAULT 1,
    gruppe_id    INT NULL,
    erstellt_von INT NOT NULL,
    created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_typ (typ), KEY idx_ersteller (erstellt_von)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medien_beitraege (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    ordner_id   INT NOT NULL,
    user_id     INT NOT NULL,
    verwendung  SET('webseite','social','presse','intern') NOT NULL DEFAULT '',
    kommentar   TEXT NULL,
    created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ordner_user (ordner_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medien_dateien (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    ordner_id      INT NOT NULL,
    beitrag_id     INT NOT NULL,
    user_id        INT NOT NULL,
    original_name  VARCHAR(255) NOT NULL,
    mime           VARCHAR(100) NOT NULL DEFAULT 'application/octet-stream',
    typ            ENUM('bild','video','sonstig') NOT NULL DEFAULT 'bild',
    groesse        BIGINT UNSIGNED NOT NULL,
    empfangen      BIGINT UNSIGNED NOT NULL DEFAULT 0,
    datei_datum    DATETIME NULL,
    sha256         CHAR(64) NULL,
    crc32          CHAR(8) NULL,
    pfad           VARCHAR(255) NULL,
    thumb_pfad     VARCHAR(255) NULL,
    status         ENUM('upload','fertig') NOT NULL DEFAULT 'upload',
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    fertig_am      DATETIME NULL,
    KEY idx_ordner (ordner_id), KEY idx_beitrag (beitrag_id), KEY idx_user (user_id), KEY idx_sha (sha256)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS medien_verwendungen (
    id             INT AUTO_INCREMENT PRIMARY KEY,
    datei_id       INT NOT NULL,
    kanal          ENUM('webseite','social','presse','intern') NOT NULL,
    beschreibung   VARCHAR(255) NOT NULL,
    link           VARCHAR(500) NULL,
    verwendet_am   DATE NOT NULL,
    erfasst_von    INT NOT NULL,
    benachrichtigt TINYINT(1) NOT NULL DEFAULT 0,
    created_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_datei (datei_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
