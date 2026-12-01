-- Badge-Push nur einmal pro (User, Badge) — vorher wurde jedes ungesehene
-- Badge taeglich erneut gepusht, bis der User den Auszeichnungen-Tab oeffnete.
CREATE TABLE IF NOT EXISTS badge_push_versendet (
    user_id     INT          NOT NULL,
    badge_key   VARCHAR(100) NOT NULL,
    gesendet_am DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, badge_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
