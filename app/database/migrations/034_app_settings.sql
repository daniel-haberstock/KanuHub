-- 034: App-weite Settings (Modul-Toggles, Konfigurations-Werte)

CREATE TABLE IF NOT EXISTS app_settings (
    setting_key   VARCHAR(80) PRIMARY KEY,
    setting_value TEXT NULL,
    updated_at    DATETIME ON UPDATE CURRENT_TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('module_arbeitsstunden_aktiv', '1'),
    ('arbeitsstunden_soll_jahr',    '10'),
    ('arbeitsstunden_satz_euro',    '15'),
    -- SOS-Empfänger: leer = alle Vorstandsmitglieder. Sonst: komma-separierte user_ids.
    ('sos_empfaenger_user_ids',     '');
