-- ============================================================
-- Migration: Neue Bootstypen hinzufügen
-- Datum: 2026-04-09
-- ============================================================

ALTER TABLE boats
    MODIFY COLUMN boat_type ENUM(
        'Seekajak', 'Tourenkajak', 'Freizeitkajak', 'Rennkajak',
        'Surf Ski', 'Faltboot', 'Modul-Kajak', 'Packraft',
        'Canadier', 'Wildwasser Kajak', 'Wildwasser-Canadier',
        'Outrigger', 'SUP', 'Anhänger'
    ) NOT NULL;
