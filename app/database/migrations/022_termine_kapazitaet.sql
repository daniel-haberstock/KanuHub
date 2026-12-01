-- 022: Optionale Kapazität pro Termin (für Anmeldungs-Progress-Bar)
-- max_teilnehmer = NULL → keine Begrenzung, kein Progress-Bar im Frontend

ALTER TABLE termine_meta
    ADD COLUMN IF NOT EXISTS max_teilnehmer INT NULL AFTER chat_kanal_id;
