-- ============================================================
-- Migration: Letzter Login im Mitglieder-Bereich
-- Datum: 2026-04
-- ============================================================

ALTER TABLE members
    ADD COLUMN last_login_stats DATETIME NULL COMMENT 'Letzter Login im Statistik-/Mitglieder-Bereich';
