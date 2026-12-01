CREATE TABLE IF NOT EXISTS bekannte_nutzer_gruppen (
    user_id     INT NOT NULL,
    gruppe_id   INT NOT NULL,
    gruppe_name VARCHAR(100) NOT NULL,
    PRIMARY KEY (user_id, gruppe_id),
    INDEX idx_user (user_id),
    INDEX idx_gruppe (gruppe_id),
    INDEX idx_gruppe_name (gruppe_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
