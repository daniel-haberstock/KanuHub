-- ============================================================
-- Migration: Boot-Steckbrief als JSON + Icon-Verwaltung
-- Datum: 2026-04-09
-- Beschreibung: Ersetzt die 6 Einzelspalten durch eine JSON-Spalte
--               und erstellt die boat_icons-Tabelle.
-- ============================================================

-- 1) Bestehende Daten in JSON migrieren (falls schon befüllt)
UPDATE boats SET boat_image = NULL WHERE boat_image = '';

-- 2) Neue JSON-Spalte hinzufügen
ALTER TABLE boats
    ADD COLUMN boat_details JSON NULL
    COMMENT 'Boot-Steckbrief als JSON (Modell, Hersteller, Technik, Eignung, etc.)'
    AFTER boat_image;

-- 3) Bestehende Einzelspalten-Daten in JSON übertragen
UPDATE boats
SET boat_details = JSON_OBJECT(
    'bootsklasse', COALESCE(boat_class, ''),
    'stabilitaet', COALESCE(stability, ''),
    'paddler_gewicht', COALESCE(paddler_weight, ''),
    'hinweis', COALESCE(boat_info, ''),
    'pflegehinweis', COALESCE(care_info, '')
)
WHERE boat_class IS NOT NULL
   OR stability IS NOT NULL
   OR paddler_weight IS NOT NULL
   OR boat_info IS NOT NULL
   OR care_info IS NOT NULL;

-- 4) Einzelspalten entfernen
ALTER TABLE boats DROP COLUMN boat_class;
ALTER TABLE boats DROP COLUMN stability;
ALTER TABLE boats DROP COLUMN paddler_weight;
ALTER TABLE boats DROP COLUMN boat_info;
ALTER TABLE boats DROP COLUMN care_info;

-- 5) Icon-Spalte zur boats-Tabelle (Referenz auf boat_icons)
ALTER TABLE boats
    ADD COLUMN boat_icon_id INT NULL
    COMMENT 'Referenz auf boat_icons (eigenes Icon)'
    AFTER boat_image;

-- 6) Neue Tabelle: boat_icons
CREATE TABLE IF NOT EXISTS boat_icons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL COMMENT 'Anzeigename des Icons',
    category ENUM('Boot', 'Paddel', 'Schwimmweste', 'Helm', 'Spritzdecke', 'Zubehoer') NOT NULL DEFAULT 'Boot'
        COMMENT 'Kategorie zur Gruppierung',
    file_path VARCHAR(500) NOT NULL COMMENT 'Pfad zur Datei (relativ zu /assets/icons/boats/)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7) FK für boat_icon_id
ALTER TABLE boats
    ADD FOREIGN KEY (boat_icon_id) REFERENCES boat_icons(id) ON DELETE SET NULL;
