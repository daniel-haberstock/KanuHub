-- Soft-Delete fuer Kanaele und Kategorien (nur Super-Admin sieht geloescht=1)
ALTER TABLE chat_kanaele
    ADD COLUMN IF NOT EXISTS geloescht       TINYINT(1) NOT NULL DEFAULT 0 AFTER archiviert,
    ADD COLUMN IF NOT EXISTS geloescht_am    DATETIME NULL AFTER geloescht,
    ADD COLUMN IF NOT EXISTS geloescht_von   INT NULL AFTER geloescht_am;

ALTER TABLE brett_kategorien
    ADD COLUMN IF NOT EXISTS geloescht       TINYINT(1) NOT NULL DEFAULT 0 AFTER aktiv,
    ADD COLUMN IF NOT EXISTS geloescht_am    DATETIME NULL AFTER geloescht,
    ADD COLUMN IF NOT EXISTS geloescht_von   INT NULL AFTER geloescht_am;

-- Chat-Nachrichten: erweitern um Soft-Delete-Metadaten (geloescht existiert schon)
ALTER TABLE chat_nachrichten
    ADD COLUMN IF NOT EXISTS geloescht_am    DATETIME NULL AFTER geloescht,
    ADD COLUMN IF NOT EXISTS geloescht_von   INT NULL AFTER geloescht_am;

-- Brett-Eintraege: gleich. aktiv=0 bedeutet "user-soft-deleted",
-- aber Inhalt bleibt unveraendert in der DB.
ALTER TABLE brett_eintraege
    ADD COLUMN IF NOT EXISTS geloescht_am    DATETIME NULL AFTER aktiv,
    ADD COLUMN IF NOT EXISTS geloescht_von   INT NULL AFTER geloescht_am;
