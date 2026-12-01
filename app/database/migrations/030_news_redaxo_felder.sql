-- 030: Zusätzliche REDAXO-News-Felder in App-News übernehmen
-- - bild         = erstes Bild aus REDAXO-News images (Komma-Liste)
-- - link_extern  = direkter externer Link (öffnet im neuen Tab)
-- - button_label = Custom Button-Beschriftung ("Zur Ausschreibung", "Zum Programm" …)
-- - slug         = für Deep-Link auf die Vereins-Website/.../<slug>/
-- - sticky       = Anpinnen oben in der Liste

ALTER TABLE news
    ADD COLUMN IF NOT EXISTS bild         VARCHAR(255) NULL AFTER inhalt,
    ADD COLUMN IF NOT EXISTS link_extern  VARCHAR(500) NULL AFTER bild,
    ADD COLUMN IF NOT EXISTS button_label VARCHAR(100) NULL AFTER link_extern,
    ADD COLUMN IF NOT EXISTS slug         VARCHAR(255) NULL AFTER button_label,
    ADD COLUMN IF NOT EXISTS sticky       TINYINT(1) NOT NULL DEFAULT 0 AFTER slug;
