-- 041: Wiederherstellung — alle Serien-weiten Absagen aufheben
--
-- Hintergrund: Vor Migration 040 wurde jede Termin-Absage in
-- termine_meta.abgesagt_* gespeichert (PRIMARY KEY = termin_id_extern, ohne
-- Datum). Bei wiederkehrenden Terminen wirkte das auf ALLE Vorkommen.
--
-- Ab Migration 040 erfolgt jede Absage in termine_abgesagt mit Composite-Key
-- (termin_id, termin_datum). Diese Migration räumt die alten Serien-Absagen
-- auf, damit fälschlich abgesagte Wiederholungs-Termine wieder als „aktiv"
-- erscheinen. Vorstand muss anschließend gewünschte Vorkommen einzeln neu
-- absagen.
--
-- Idempotent: kann gefahrlos mehrfach ausgeführt werden.

UPDATE termine_meta
   SET abgesagt_am = NULL, abgesagt_von = NULL, abgesagt_grund = NULL
 WHERE abgesagt_am IS NOT NULL;
