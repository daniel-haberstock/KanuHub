-- termine_meta: Anmeldemodus pro Bootshaus-/REDAXO-Termin
-- opt_in  = Mitglied muss sich aktiv anmelden
-- opt_out = Mitglied gilt als angemeldet, muss sich abmelden wenn nicht da (Standard fuer Trainings)
ALTER TABLE termine_meta
    ADD COLUMN IF NOT EXISTS anmeldemodus ENUM('opt_in','opt_out') NOT NULL DEFAULT 'opt_in' AFTER anmeldung;
