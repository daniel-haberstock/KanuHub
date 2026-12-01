-- 053: Vereinsverwaltung (Mitgliedsarten, Beitragsordnung, Familien, Lagerplätze, Forderungen, Mahnwesen)
-- Die Tabellen werden automatisch von api/lib/verein.php → vv_tabellen() angelegt und mit den
-- Regeln aus Satzung/BGO (Stand 16.03.2025) vorbelegt. Diese Datei dient der Doku bzw. manuellen Einspielung.

CREATE TABLE IF NOT EXISTS vv_mitgliedsarten (
    schluessel VARCHAR(30) PRIMARY KEY, name VARCHAR(80) NOT NULL, beschreibung VARCHAR(255) NULL,
    ist_mitglied TINYINT(1) NOT NULL DEFAULT 1, nach_alter TINYINT(1) NOT NULL DEFAULT 0,
    stimmrecht ENUM('ja','ab16','nein') NOT NULL DEFAULT 'ja', bootsnutzung TINYINT(1) NOT NULL DEFAULT 1,
    arbeitspflicht TINYINT(1) NOT NULL DEFAULT 1, sortierung INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vv_beitragsregeln (
    id INT AUTO_INCREMENT PRIMARY KEY, art VARCHAR(30) NOT NULL, beitrag DECIMAL(10,2) NOT NULL DEFAULT 0,
    aufnahme DECIMAL(10,2) NOT NULL DEFAULT 0, gueltig_ab DATE NOT NULL, beschluss VARCHAR(255) NULL, INDEX (art, gueltig_ab)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vv_gebuehren (
    id INT AUTO_INCREMENT PRIMARY KEY, typ VARCHAR(30) NOT NULL, staffel INT NOT NULL DEFAULT 1,
    betrag DECIMAL(10,2) NOT NULL, gueltig_ab DATE NOT NULL, beschluss VARCHAR(255) NULL, INDEX (typ, staffel, gueltig_ab)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vv_familien (
    id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, zahler_member_id INT NULL,
    notiz VARCHAR(255) NULL, erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- vv_mitglieder, vv_lagerplaetze, vv_warteliste, vv_laeufe, vv_forderungen, vv_mahnungen:
-- vollständige Definition siehe api/lib/verein.php (vv_tabellen)
