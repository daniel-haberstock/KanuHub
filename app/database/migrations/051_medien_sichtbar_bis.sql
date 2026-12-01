-- Sammelordner: optionales Sichtbarkeitsende für Mitglieder (Vorstand: App +30 Tage, Verwaltung immer).
-- Wird von api/lib/medien.php → medien_tabellen() automatisch nachgezogen.
ALTER TABLE medien_ordner ADD COLUMN sichtbar_bis DATE NULL AFTER gruppe_id;
