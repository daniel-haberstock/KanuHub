-- 035: Nach-Fahrt-Push Idempotenz + User-Toggle

CREATE TABLE IF NOT EXISTS trip_push_versendet (
    trip_id      INT NOT NULL,
    user_id      INT NOT NULL,
    versendet_am DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (trip_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE bekannte_nutzer
    ADD COLUMN IF NOT EXISTS nach_fahrt_push TINYINT(1) NOT NULL DEFAULT 1
    AFTER news_benachrichtigung;
