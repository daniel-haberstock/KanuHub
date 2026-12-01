-- Migration 021 — App-Version-Tracking + SOS-Toggle
-- Datum: 2026-05-28

ALTER TABLE bekannte_nutzer
    ADD COLUMN app_version VARCHAR(20) NULL COMMENT 'Letzte gemeldete App-Version (X-App-Version Header beim Login)';

-- Default fuer SOS-Toggle (kann via Admin-Einstellungen geandert werden)
INSERT INTO app_settings (setting_key, setting_value) VALUES ('sos_enabled', '1')
    ON DUPLICATE KEY UPDATE setting_value = setting_value;
