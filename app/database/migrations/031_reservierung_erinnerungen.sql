-- 031: Idempotenz-Tabelle für Reservierungs-Push-Reminder (1d + 1h vorher)

CREATE TABLE IF NOT EXISTS reservierung_erinnerungen_versendet (
    reservation_id INT NOT NULL,
    typ            ENUM('tag_vorher','stunde_vorher') NOT NULL,
    user_id        INT NOT NULL,
    versendet_am   DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reservation_id, typ, user_id),
    INDEX idx_resv_typ_zeit (typ, versendet_am)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
