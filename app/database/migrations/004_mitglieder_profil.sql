-- Migration 004: Mitglieder-Verzeichnis + Statistik-Sichtbarkeit

ALTER TABLE bekannte_nutzer
    ADD COLUMN telefon VARCHAR(50) NULL AFTER email,
    ADD COLUMN sichtbar TINYINT(1) NOT NULL DEFAULT 0 AFTER telefon,
    ADD COLUMN hat_ausgeblendet TINYINT(1) NOT NULL DEFAULT 0 AFTER sichtbar,
    ADD COLUMN hide_statistics TINYINT(1) NULL AFTER hat_ausgeblendet,
    ADD COLUMN hide_statistics_locked TINYINT(1) NOT NULL DEFAULT 0 AFTER hide_statistics,
    ADD COLUMN hide_statistics_returned_visible TINYINT(1) NOT NULL DEFAULT 0 AFTER hide_statistics_locked;
