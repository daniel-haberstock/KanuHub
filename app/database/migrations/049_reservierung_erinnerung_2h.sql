-- Reservierungs-Erinnerung jetzt 2 Stunden vorher (typ 'zwei_stunden').
-- ENUM aus Migration 031 kannte diesen Wert nicht → VARCHAR.
-- Wird zusaetzlich von api/lib/reservierung_erinnerung.php abgesichert.
ALTER TABLE reservierung_erinnerungen_versendet MODIFY typ VARCHAR(30) NOT NULL;
