-- ============================================================
-- Migration: Fahrt-Erlebnisse (trip_experiences)
-- Datum: 2026-04
-- ============================================================

-- Erlebnisse als JSON-Array pro Fahrt speichern
ALTER TABLE trips
    ADD COLUMN trip_experiences JSON NULL COMMENT 'Erlebnisse nach Fahrtende, z.B. ["gekentert","sonnenbrand"]',
    ADD COLUMN trip_notes TEXT NULL COMMENT 'Freitext-Notizen zur Fahrt';

ALTER TABLE trailer_trips
    ADD COLUMN trip_experiences JSON NULL COMMENT 'Erlebnisse nach Fahrtende, z.B. ["gekentert","sonnenbrand"]',
    ADD COLUMN trip_notes TEXT NULL COMMENT 'Freitext-Notizen zur Fahrt';
