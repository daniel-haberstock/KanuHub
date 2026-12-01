-- ============================================================
-- Migration: Erweiterung für Vereins-App (Schaden-Kategorie/Foto,
--            Fremdboot-Angaben, Reservierungs-Index)
-- Datum: 2026-10
-- Ausführen: phpMyAdmin auf der Fahrtenbuch-DB
-- ============================================================

-- Schadensmeldung: betroffenes Bauteil (getrennt von der Nutzbarkeit in damage_type)
-- und optionales Foto (Pfad relativ zum Webroot, z.B. uploads/damages/12_ab12cd.jpg)
ALTER TABLE boat_damages
    ADD COLUMN damage_category ENUM('Rumpf','Cockpit','Sitz','Steuer','Paddel','Sonstiges') NULL
        COMMENT 'Betroffenes Bauteil' AFTER damage_type,
    ADD COLUMN photo_path VARCHAR(500) NULL COMMENT 'Foto der Schadensmeldung' AFTER damage_description;

-- Fremdboot (geliehen/Gast): Bootstyp und Sitzplätze, wenn kein boat_id gesetzt ist
ALTER TABLE trips
    ADD COLUMN boat_type_custom VARCHAR(50) NULL COMMENT 'Bootstyp bei Fremdboot' AFTER boat_name,
    ADD COLUMN boat_seats_custom TINYINT NULL COMMENT 'Sitzplätze bei Fremdboot' AFTER boat_type_custom;

-- Schnelle Überschneidungsprüfung bei Reservierungen
ALTER TABLE boat_reservations
    ADD INDEX idx_boat_interval (boat_id, reservation_start, reservation_end);
