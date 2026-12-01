-- ============================================================
-- Migration: trip_crew member_id aus member_name nachpflegen
-- Datum: 2026-04-12
--
-- Problem: Bei Mehrsitzern wird oft nur member_name gespeichert
--          z.B. "Martin Lenhart-Höß (1153)" ohne member_id.
--          Die Zahl in Klammern ist die membership_no.
--
-- Vorher prüfen (Anzahl betroffener Zeilen):
--   SELECT COUNT(*) FROM trip_crew WHERE member_id IS NULL AND member_name REGEXP '\\([0-9]+\\)$';
--
-- Trockenlauf (zeigt was aktualisiert wird):
--   SELECT tc.id, tc.member_name, m.id AS resolved_member_id, m.first_name, m.last_name
--   FROM trip_crew tc
--   JOIN members m ON m.membership_no = TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(tc.member_name, '(', -1), ')', 1))
--   WHERE tc.member_id IS NULL
--     AND tc.member_name REGEXP '\\([0-9]+\\)[[:space:]]*$';
-- ============================================================

UPDATE trip_crew tc
JOIN members m
  ON m.membership_no = TRIM(SUBSTRING_INDEX(SUBSTRING_INDEX(tc.member_name, '(', -1), ')', 1))
SET tc.member_id = m.id
WHERE tc.member_id IS NULL
  AND tc.member_name REGEXP '\\([0-9]+\\)[[:space:]]*$';
