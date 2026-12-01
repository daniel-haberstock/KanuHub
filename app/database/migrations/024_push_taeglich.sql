-- 024: Tagesgrenze-Idempotenz für Push-Versand
-- Verhindert dass derselbe User mehrere Pushes pro Tag in der gleichen Kategorie bekommt.
-- Beispiel: 5 neue Trainings-Vorlagen am Tag → nur 1 Push, nicht 5.
--
-- kategorie: 'neuer_termin', 'reminder_2w', 'reminder_1w', 'reminder_1d', 'reminder_2h', 'merken_1w', 'merken_1d', 'news', ...
-- gilt jeweils PRO USER PRO TAG.

CREATE TABLE IF NOT EXISTS push_taeglich (
    user_id      INT NOT NULL,
    datum        DATE NOT NULL,
    kategorie    VARCHAR(40) NOT NULL,
    anzahl       INT NOT NULL DEFAULT 1,
    erstellt_am  DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, datum, kategorie),
    INDEX idx_pt_datum (datum)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
