-- ============================================================
-- Migration: Boot-Bilder und Boot-Steckbrief
-- Datum: 2026-04-09
-- Beschreibung: Fügt Felder für eigenes Boot-Bild und
--               Steckbrief-Infos zur boats-Tabelle hinzu.
-- ============================================================

-- Eigenes Boot-Bild (URL)
ALTER TABLE boats
    ADD COLUMN boat_image VARCHAR(500) NULL
    COMMENT 'URL zum eigenen Boot-Bild (relativ oder absolut)'
    AFTER video_url;

-- Bootsklasse (z.B. Touring, Racing, Allround)
ALTER TABLE boats
    ADD COLUMN boat_class VARCHAR(255) NULL
    COMMENT 'Bootsklasse (z.B. Touring, Racing)'
    AFTER boat_image;

-- Stabilität (z.B. Sehr stabil, Mittel, Kippelig)
ALTER TABLE boats
    ADD COLUMN stability VARCHAR(255) NULL
    COMMENT 'Stabilität (z.B. Anfänger, Fortgeschritten)'
    AFTER boat_class;

-- Paddler-Gewicht (z.B. 60-90 kg)
ALTER TABLE boats
    ADD COLUMN paddler_weight VARCHAR(100) NULL
    COMMENT 'Paddler Gewicht von-bis (z.B. 60-90 kg)'
    AFTER stability;

-- Allgemeiner Hinweis zum Boot
ALTER TABLE boats
    ADD COLUMN boat_info TEXT NULL
    COMMENT 'Allgemeiner Hinweis zum Boot'
    AFTER paddler_weight;

-- Pflegehinweis
ALTER TABLE boats
    ADD COLUMN care_info TEXT NULL
    COMMENT 'Pflegehinweis'
    AFTER boat_info;
