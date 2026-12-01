-- 039: Drei-Stufen-Sichtbarkeit für E-Mail und Telefon
-- privat     = niemand sieht es (außer dem Mitglied selbst)
-- vorstand   = nur Vorstandsmitglieder sehen es
-- mitglieder = alle aktiven Mitglieder sehen es

ALTER TABLE bekannte_nutzer
    ADD COLUMN IF NOT EXISTS email_zielgruppe   ENUM('privat','vorstand','mitglieder')
        NOT NULL DEFAULT 'privat' AFTER email_sichtbar,
    ADD COLUMN IF NOT EXISTS telefon_zielgruppe ENUM('privat','vorstand','mitglieder')
        NOT NULL DEFAULT 'privat' AFTER telefon_sichtbar;

-- Backwards-Compat: Bestehende sichtbar=1 → 'mitglieder', sichtbar=0 bleibt 'privat'
UPDATE bekannte_nutzer SET email_zielgruppe   = 'mitglieder' WHERE email_sichtbar   = 1;
UPDATE bekannte_nutzer SET telefon_zielgruppe = 'mitglieder' WHERE telefon_sichtbar = 1;
