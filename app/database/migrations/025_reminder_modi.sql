-- 025: Reminder-Modi pro Termin (2W/1W/1T/2h)
-- Standard für die meisten Termine: 1 Tag vorher + 2h vorher (= 'reminder_1d,reminder_2h')
-- Für Feiern/größere Events: zusätzlich 'reminder_2w' und/oder 'reminder_1w' aktivieren.
--
-- NULL = Default (1d + 2h)

ALTER TABLE termine_meta
    ADD COLUMN IF NOT EXISTS reminder_modi
        SET('reminder_2w','reminder_1w','reminder_1d','reminder_2h')
        DEFAULT 'reminder_1d,reminder_2h'
    AFTER max_teilnehmer;

-- 'typ' in termin_erinnerungen_versendet erweitern
ALTER TABLE termin_erinnerungen_versendet
    MODIFY COLUMN typ ENUM('vortag_19','zwei_stunden','reminder_2w','reminder_1w','reminder_1d','reminder_2h')
    NOT NULL;
