-- Migration: app_settings
-- Additive Tabelle fuer Anwendungseinstellungen (ui_layout etc.)
-- Constraint: Keine bestehenden Tabellen/Spalten werden modifiziert

CREATE TABLE IF NOT EXISTS `app_settings` (
    `setting_key`   VARCHAR(100) NOT NULL,
    `setting_value` TEXT         NOT NULL DEFAULT '',
    `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default: v2-Layout (neues Beta-Design)
INSERT IGNORE INTO `app_settings` (`setting_key`, `setting_value`)
VALUES ('ui_layout', 'v2');
