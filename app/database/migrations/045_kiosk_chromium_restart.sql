-- 045: Kiosk Chromium-Neustart (zusätzlich zum Vollreboot aus 044)
--
-- Erlaubt es, statt eines kompletten Reboots nur den Chromium-Browser
-- auf dem Bootshaus-Pi neuzustarten. Spart 60+ Sekunden Bootzeit, wenn
-- z. B. nur die Browser-Session hängt.
--
-- Watchdog auf dem Pi (kiosk-watchdog.service) startet Chromium nach
-- pkill automatisch neu, deshalb reicht im Heartbeat-Script ein pkill.

ALTER TABLE kiosk_state
  ADD COLUMN chromium_restart_pending          TINYINT(1) NOT NULL DEFAULT 0 AFTER neustart_bestaetigt_am,
  ADD COLUMN chromium_restart_angefordert_am   DATETIME   NULL              AFTER chromium_restart_pending,
  ADD COLUMN chromium_restart_angefordert_von  INT        NULL              AFTER chromium_restart_angefordert_am,
  ADD COLUMN chromium_restart_bestaetigt_am    DATETIME   NULL              AFTER chromium_restart_angefordert_von;

-- Historien-Tabelle bekommt eine "art"-Spalte, damit reboot und chromium-restart
-- gemeinsam protokolliert werden können. Bestehende Einträge bleiben 'reboot'.
ALTER TABLE kiosk_reboot_log
  ADD COLUMN art ENUM('reboot','chromium') NOT NULL DEFAULT 'reboot' AFTER angefordert_von;
