-- Self-Enrollment: Tracker identifiziert sich per Hardware-UID (12-hex MAC).
-- Admin vergibt den Anzeige-Namen nachträglich.
-- Additive Migration: bestehende Tracker bleiben erhalten (hwid = NULL bis Tracker sich meldet).

ALTER TABLE tracker
  ADD COLUMN hwid CHAR(12) NULL AFTER id,
  ADD UNIQUE KEY uq_hwid (hwid);

-- Nummer wird optional (auto-enrollte Geräte haben erst mal keinen Namen)
ALTER TABLE tracker
  MODIFY nummer VARCHAR(32) NULL;

-- Enrollment-Secret (Shared Secret für Erstkontakt).
-- Wird hier mit SHA2(UUID()) erstmalig befüllt; Admin kann in Config rotieren.
INSERT INTO app_config (k, v) VALUES
  ('enrollment_secret', SHA2(CONCAT(UUID(), RAND()), 256))
ON DUPLICATE KEY UPDATE v = v;

-- Default neuer Tracker: aktiv=0 (Admin muss freischalten)
ALTER TABLE tracker
  MODIFY aktiv TINYINT(1) NOT NULL DEFAULT 0;
