-- 042: Aufräumen von Stub-Zeilen in termine_meta
--
-- Hintergrund: Die alte Absage-Logik machte vor jeder Absage ein
--   INSERT IGNORE INTO termine_meta (termin_id_extern, typ) VALUES (?, 'Ausfahrt')
-- Damit blieben nach Migration 041 (Absagen-Reset) unkonfigurierte Stub-Zeilen
-- zurück mit zielgruppe='alle' (Default), die im Listen-Endpoint das per
-- termin_mapping korrekt gesetzte 'trainingsgruppe' überschrieben → opt-out
-- Termine zeigten keine Teilnehmer mehr und boten Anmelden statt Abmelden an.
--
-- Eine Zeile gilt als „Stub", wenn KEINE der folgenden Felder bewusst gesetzt ist:
--   - trainingsgruppe_id
--   - chat_kanal_id
--   - anmeldemodus
--   - max_teilnehmer
-- (typ='Ausfahrt' ist Default und kein Indiz für bewusste Konfiguration.)
--
-- Idempotent.

DELETE FROM termine_meta
 WHERE trainingsgruppe_id IS NULL
   AND chat_kanal_id      IS NULL
   AND (anmeldemodus IS NULL OR anmeldemodus = '')
   AND max_teilnehmer     IS NULL
   AND abgesagt_am        IS NULL;
