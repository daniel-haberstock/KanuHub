-- 044: Kiosk-PC Remote-Management (Bootshaus-Fahrtenbuch-Kiosk)
--
-- Singleton-Tabelle (id immer = 1) — wir managen genau einen Kiosk.
-- Kiosk pollt alle 5 Min und sendet Heartbeat + Screenshot. Vorstand kann
-- über die Admin-UI einen Neustart erzwingen (neustart_pending = 1).
-- Beim nächsten Heartbeat sieht der Kiosk das Flag und führt reboot aus.

CREATE TABLE IF NOT EXISTS kiosk_state (
    id                       TINYINT      NOT NULL DEFAULT 1,
    letzter_heartbeat        DATETIME     NULL,
    letzte_ip                VARCHAR(45)  NULL,
    letzte_user_agent        VARCHAR(255) NULL,
    screenshot_pfad          VARCHAR(255) NULL,
    screenshot_updated_at    DATETIME     NULL,
    neustart_pending         TINYINT(1)   NOT NULL DEFAULT 0,
    neustart_angefordert_am  DATETIME     NULL,
    neustart_angefordert_von INT          NULL,
    neustart_bestaetigt_am   DATETIME     NULL,   -- wenn Kiosk Reboot ack'd
    aktualisiert_am          DATETIME     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Singleton sicherstellen
INSERT IGNORE INTO kiosk_state (id) VALUES (1);

-- Reboot-Historie (für Forensik wer wann Reboot ausgelöst hat)
CREATE TABLE IF NOT EXISTS kiosk_reboot_log (
    id                  INT AUTO_INCREMENT PRIMARY KEY,
    angefordert_am      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    angefordert_von     INT NULL,
    bestaetigt_am       DATETIME NULL,
    grund               VARCHAR(255) NULL,
    INDEX idx_angefordert_am (angefordert_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
