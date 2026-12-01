-- Abstimmungen & Fotowettbewerbe. Wird von api/lib/abstimmung.php → abst_tabellen() angelegt;
-- Spalten im Medienarchiv (abstimmung_id, gross_pfad) zieht api/lib/medien.php → medien_tabellen() nach.
-- Diese Datei dient der Dokumentation bzw. manuellen Einspielung.
ALTER TABLE medien_ordner  ADD COLUMN abstimmung_id INT NULL AFTER sichtbar_bis;
ALTER TABLE medien_dateien ADD COLUMN gross_pfad VARCHAR(255) NULL AFTER thumb_pfad;
-- Tabellen abstimmungen, abstimmung_optionen, abstimmung_beitraege, abstimmung_stimmen:
-- siehe CREATE TABLE in api/lib/abstimmung.php (abst_tabellen)
