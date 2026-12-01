-- Direktnachrichten: Verknuepfungstabelle fuer chat_kanaele.typ='direkt'
CREATE TABLE IF NOT EXISTS chat_direkt_mitglieder (
    kanal_id INT NOT NULL,
    user_id  INT NOT NULL,
    PRIMARY KEY (kanal_id, user_id),
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
