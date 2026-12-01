-- Verzeichnis-Sichtbarkeit pro Kontakt-Feld
ALTER TABLE bekannte_nutzer
    ADD COLUMN IF NOT EXISTS email_sichtbar   TINYINT(1) NOT NULL DEFAULT 0 AFTER email,
    ADD COLUMN IF NOT EXISTS telefon_sichtbar TINYINT(1) NOT NULL DEFAULT 0 AFTER telefon;
