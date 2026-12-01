-- 027: User-Toggle für News-Push
-- Standard: an. User kann in Einstellungen abschalten.

ALTER TABLE bekannte_nutzer
    ADD COLUMN IF NOT EXISTS news_benachrichtigung TINYINT(1) NOT NULL DEFAULT 1
    AFTER termin_erinnerung;
