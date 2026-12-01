-- 026: "Termin merken" — Lesezeichen für Termine ohne Anmeldung
-- User markiert einen Termin als "interessant" → bekommt 1 Woche + 1 Tag vorher Push.
-- User-Reminder-Einstellung (`bekannte_nutzer.termin_erinnerung`) wird HIER bewusst ignoriert,
-- weil der User aktiv "merken" gewählt hat.

CREATE TABLE IF NOT EXISTS termin_merken (
    user_id      INT NOT NULL,
    termin_id    VARCHAR(64) NOT NULL,
    termin_datum DATE NOT NULL,
    erstellt_am  DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, termin_id, termin_datum),
    INDEX idx_merken_datum (termin_datum)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- typ in termin_erinnerungen_versendet erweitern
ALTER TABLE termin_erinnerungen_versendet
    MODIFY COLUMN typ ENUM(
        'vortag_19','zwei_stunden',
        'reminder_2w','reminder_1w','reminder_1d','reminder_2h',
        'merken_1w','merken_1d'
    ) NOT NULL;
