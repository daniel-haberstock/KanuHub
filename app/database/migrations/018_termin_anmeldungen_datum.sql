-- Composite-Key (termin_id, termin_datum, user_id) fuer wiederkehrende Termine.
-- Hintergrund: REDAXO/Fahrtenbuch liefert fuer eine wiederkehrende Reihe (z.B. Mittwochstraining)
-- dieselbe ID fuer jede Woche — daher reicht termin_id allein nicht als Schluessel.

-- 1) termin_anmeldungen
ALTER TABLE termin_anmeldungen
    ADD COLUMN IF NOT EXISTS termin_datum DATE NOT NULL DEFAULT '1970-01-01' AFTER termin_id;

-- Bestehende Daten: termin_datum aus erstellt_am ableiten (Notfall-Fallback)
UPDATE termin_anmeldungen
   SET termin_datum = DATE(erstellt_am)
 WHERE termin_datum = '1970-01-01';

-- Alten unique-Key entfernen falls vorhanden, neuen Composite-Key setzen
-- (Try/Catch via separate Statement — Loader teilt nach ;)
ALTER TABLE termin_anmeldungen DROP INDEX uq_termin_user;
ALTER TABLE termin_anmeldungen ADD UNIQUE KEY uq_termin_datum_user (termin_id, termin_datum, user_id);

-- 2) training_abmeldungen
ALTER TABLE training_abmeldungen
    ADD COLUMN IF NOT EXISTS termin_datum DATE NOT NULL DEFAULT '1970-01-01' AFTER termin_id;

UPDATE training_abmeldungen
   SET termin_datum = DATE(erstellt_am)
 WHERE termin_datum = '1970-01-01';

ALTER TABLE training_abmeldungen DROP INDEX uq_termin_user;
ALTER TABLE training_abmeldungen ADD UNIQUE KEY uq_termin_datum_user (termin_id, termin_datum, user_id);
