-- 036: Notfall-Kontakte (max. 3 priorisiert pro User)

CREATE TABLE IF NOT EXISTS notfall_kontakte (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NOT NULL,
    prio        TINYINT NOT NULL DEFAULT 1,
    name        VARCHAR(120) NOT NULL,
    telefon     VARCHAR(50)  NOT NULL,
    beziehung   VARCHAR(60)  NULL,
    erstellt_am DATETIME DEFAULT CURRENT_TIMESTAMP,
    aktualisiert_am DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_user_prio (user_id, prio),
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
