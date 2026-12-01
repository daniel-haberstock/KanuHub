-- 038: Geburtstage (Mitglied trägt Datum + Anzeige-Toggle)

ALTER TABLE bekannte_nutzer
    ADD COLUMN IF NOT EXISTS geburtstag         DATE NULL,
    ADD COLUMN IF NOT EXISTS geburtstag_zeigen  TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS geburtstag_push_versendet (
    user_id      INT NOT NULL,
    jahr         INT NOT NULL,
    versendet_am DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, jahr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
