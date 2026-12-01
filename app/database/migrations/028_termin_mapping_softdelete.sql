-- 028: Soft-Delete für termin_mapping (Super-Admin kann Gelöschte sehen + wiederherstellen)
-- Bisher wurden Mappings hart gelöscht (DELETE) — keine Wiederherstellung möglich.

ALTER TABLE termin_mapping
    ADD COLUMN IF NOT EXISTS geloescht_am  DATETIME NULL AFTER aktiv,
    ADD COLUMN IF NOT EXISTS geloescht_von INT NULL AFTER geloescht_am;
