-- ============================================================
-- Migration: E-Mail Benachrichtigungen
-- Datum: 2026-04
-- ============================================================

-- Neue Spalten in members
ALTER TABLE members
    ADD COLUMN email_notify_after_trip TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN email_notify_weekly     TINYINT(1) NOT NULL DEFAULT 0;

-- Queue-Tabelle für ausstehende E-Mails
CREATE TABLE email_notifications (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    member_id     INT NOT NULL,
    type          ENUM('trip','weekly') NOT NULL,
    reference_key VARCHAR(20) NOT NULL COMMENT 'YYYY-MM-DD für trip, YYYY-WXX für weekly',
    status        ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at       DATETIME NULL,
    UNIQUE KEY uq_member_type_ref (member_id, type, reference_key),
    INDEX idx_status (status),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
