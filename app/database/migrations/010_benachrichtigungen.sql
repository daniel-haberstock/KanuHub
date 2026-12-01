-- Pro-Kanal-Benachrichtigung im Chat (default: an)
CREATE TABLE IF NOT EXISTS chat_benachrichtigungen (
    user_id INT NOT NULL,
    kanal_id INT NOT NULL,
    notify  TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (user_id, kanal_id),
    INDEX idx_user (user_id),
    INDEX idx_kanal (kanal_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Schwarzes Brett: kategorie_id = 0 fuer generelle Praeferenz, sonst pro Kategorie
CREATE TABLE IF NOT EXISTS brett_benachrichtigungen (
    user_id      INT NOT NULL,
    kategorie_id INT NOT NULL DEFAULT 0,
    notify       TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (user_id, kategorie_id),
    INDEX idx_user (user_id),
    INDEX idx_kategorie (kategorie_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
