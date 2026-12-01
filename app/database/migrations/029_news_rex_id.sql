-- 029: rex_id-Spalte in news für Sync mit REDAXO-News-Addon
-- Verbindet App-News mit Quelle in der REDAXO-News-Tabelle (id) (UNIQUE → Idempotenz im Sync)

ALTER TABLE news
    ADD COLUMN IF NOT EXISTS rex_id INT NULL UNIQUE AFTER id;

-- Optional: news.push_gesendet falls noch nicht da (für News-Push-Tracking)
ALTER TABLE news
    ADD COLUMN IF NOT EXISTS push_gesendet TINYINT(1) NOT NULL DEFAULT 0 AFTER veroeffentlicht;
