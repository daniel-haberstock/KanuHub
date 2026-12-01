-- 046: Kiosk Black-Screen-Detection mit Auto-Heilung
--
-- Misst Helligkeit des Screenshots bei jedem Heartbeat. Wenn 5 Heartbeats
-- in Folge unter dem Schwellwert liegen (Standardfall: Chromium tot,
-- nur Cursor sichtbar), versucht das System bis zu 3× automatisch einen
-- Chromium-Restart. Wenn nach 3 Versuchen weiterhin schwarz → Push an
-- Super-Admin.
--
-- Reset des Versuchszählers, sobald wieder normale Helligkeit gemessen
-- wird ODER manuell vom Admin (UI-Button).

ALTER TABLE kiosk_state
  ADD COLUMN screenshot_avg_brightness   DECIMAL(5,2) NULL AFTER screenshot_updated_at,
  ADD COLUMN consecutive_black_screens   INT NOT NULL DEFAULT 0 AFTER screenshot_avg_brightness,
  ADD COLUMN auto_restart_attempts       INT NOT NULL DEFAULT 0 AFTER consecutive_black_screens,
  ADD COLUMN last_auto_restart_at        DATETIME NULL AFTER auto_restart_attempts,
  ADD COLUMN escalated_at                DATETIME NULL AFTER last_auto_restart_at;
