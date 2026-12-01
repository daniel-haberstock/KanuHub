-- Sortier-Reihenfolge fuer Brett-Kategorien und Chat-Kanaele.
-- Niedrige Werte zuerst, identische Werte alphabetisch.
ALTER TABLE brett_kategorien
    ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER name,
    ADD INDEX IF NOT EXISTS idx_sort_order (sort_order);

ALTER TABLE chat_kanaele
    ADD COLUMN IF NOT EXISTS sort_order INT NOT NULL DEFAULT 0 AFTER name,
    ADD INDEX IF NOT EXISTS idx_sort_order (sort_order);
