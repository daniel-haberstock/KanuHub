-- Idempotenz-Tabelle: jeder Reminder wird nur einmal versendet
CREATE TABLE IF NOT EXISTS termin_erinnerungen_versendet (
    termin_id    VARCHAR(64) NOT NULL,
    termin_datum DATE NOT NULL,
    user_id      INT NOT NULL,
    typ          ENUM('vortag_19','zwei_stunden') NOT NULL,
    versendet_am DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (termin_id, termin_datum, user_id, typ)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- User-Toggle "Termin-Erinnerungen ein/aus"
ALTER TABLE bekannte_nutzer
    ADD COLUMN IF NOT EXISTS termin_erinnerung TINYINT(1) NOT NULL DEFAULT 1 AFTER hat_ausgeblendet;
