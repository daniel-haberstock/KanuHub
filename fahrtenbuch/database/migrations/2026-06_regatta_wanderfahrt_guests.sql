-- ============================================================
-- Migration: Regatta / Wanderfahrt / Externe-Statistik
-- Datum:     2026-06
-- ============================================================
-- Ausfuehren: mysql -u <user> -p fahrtenbuch < 2026-06_regatta_wanderfahrt_guests.sql
--
-- Aenderungen:
-- A) session_groups: Erweiterung um Event-Typ, Ort, Status, Boot-Audit
-- B) competition_results: neue Tabelle fuer Wettkampf-Ergebnisse
-- C) guests: neue Tabelle fuer Externe (ohne member_id) mit Wiedererkennung
-- D) trip_crew + trailer_trip_crew: zusaetzliche guest_id Spalte
-- E) badge_config: 5 neue Badge-Keys
-- ============================================================

-- ------------------------------------------------------------
-- A) session_groups erweitern
-- ------------------------------------------------------------
ALTER TABLE session_groups
    ADD COLUMN event_type ENUM('Wanderfahrt','Regatta','Trainingslager','Anderes')
        NOT NULL DEFAULT 'Wanderfahrt' AFTER name,
    ADD COLUMN location VARCHAR(255) NULL AFTER organizer,
    ADD COLUMN website_url VARCHAR(500) NULL AFTER description,
    ADD COLUMN planned_distance DECIMAL(10,2) NULL COMMENT 'Geplante Gesamtstrecke in km',
    ADD COLUMN is_completed BOOLEAN DEFAULT FALSE COMMENT 'Tour/Veranstaltung abgeschlossen',
    ADD COLUMN completed_at DATETIME NULL,
    ADD COLUMN created_by_member_id INT NULL COMMENT 'Mitglied das die Tour gestartet hat',
    ADD COLUMN initial_boat_id INT NULL COMMENT 'Boot beim Start (Audit-Spur)',
    ADD COLUMN vereinsboot_acknowledged BOOLEAN DEFAULT FALSE
        COMMENT 'Hinweis "Uebernachtausleihe mit Vorstand klaeren" bestaetigt (CLUB_BOAT_PREFIX-Boote)',
    ADD CONSTRAINT fk_sg_creator
        FOREIGN KEY (created_by_member_id) REFERENCES members(id) ON DELETE SET NULL,
    ADD CONSTRAINT fk_sg_initial_boat
        FOREIGN KEY (initial_boat_id) REFERENCES boats(id) ON DELETE SET NULL,
    ADD INDEX idx_event_type (event_type),
    ADD INDEX idx_sg_completed (is_completed);

-- ------------------------------------------------------------
-- B) competition_results
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS competition_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL COMMENT 'Bezug zur Fahrt (liefert Datum, Boot, Crew)',
    session_group_id INT NULL COMMENT 'Optional: Teil einer mehrtaegigen Regatta',
    discipline VARCHAR(100) NOT NULL COMMENT 'z.B. Sprint, Marathon, Slalom, SUP-Race',
    boat_class VARCHAR(50) NULL COMMENT 'K1, K2, K4, C1, SUP 14ft, ...',
    age_class VARCHAR(50) NULL COMMENT 'Senior, Junior, AK40, ...',
    placement INT NULL,
    participants_total INT NULL,
    race_time_seconds INT NULL COMMENT 'Renn-Zeit in Sekunden (UI: HH:MM:SS)',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
    FOREIGN KEY (session_group_id) REFERENCES session_groups(id) ON DELETE SET NULL,
    UNIQUE KEY uq_trip_result (trip_id),
    INDEX idx_placement (placement),
    INDEX idx_discipline (discipline)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- C) guests (Externe-Wiedererkennung)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS guests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    display_name VARCHAR(255) NOT NULL COMMENT 'Anzeige z.B. "Max Mueller"',
    normalized_name VARCHAR(255) NOT NULL COMMENT 'lowercase, ohne Umlaute, trim',
    note TEXT NULL COMMENT 'Admin-Notiz (z.B. "Gast von Hans", "Kanuverein Bregenz")',
    first_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_seen TIMESTAMP NULL,
    trip_count INT NOT NULL DEFAULT 0,
    total_km DECIMAL(10,2) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_normalized (normalized_name),
    INDEX idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- D) trip_crew + trailer_trip_crew: guest_id
-- ------------------------------------------------------------
ALTER TABLE trip_crew
    ADD COLUMN guest_id INT NULL AFTER member_id,
    ADD CONSTRAINT fk_tc_guest FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE SET NULL,
    ADD INDEX idx_tc_guest (guest_id);

ALTER TABLE trailer_trip_crew
    ADD COLUMN guest_id INT NULL AFTER member_id,
    ADD CONSTRAINT fk_ttc_guest FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE SET NULL,
    ADD INDEX idx_ttc_guest (guest_id);

-- ------------------------------------------------------------
-- E) Badge-System sicherstellen + neue Keys
-- ------------------------------------------------------------
-- Falls die Beta-DB noch ohne Badge-Tabellen laeuft (war frueher nur in
-- schema.sql, nicht in Migrations), werden sie hier idempotent angelegt.
CREATE TABLE IF NOT EXISTS member_badges (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    member_id   INT NOT NULL,
    badge_key   VARCHAR(50) NOT NULL,
    seen        TINYINT(1) NOT NULL DEFAULT 0,
    earned_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_member_badge (member_id, badge_key),
    INDEX idx_member (member_id),
    INDEX idx_badge_key (badge_key),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS badge_config (
    badge_key   VARCHAR(50) PRIMARY KEY,
    scope       ENUM('season','lifetime') NOT NULL DEFAULT 'season',
    enabled     TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO badge_config (badge_key, scope, enabled) VALUES
    ('competition_first',  'lifetime', 1),
    ('competition_podium', 'season',   1),
    ('competition_winner', 'lifetime', 1),
    ('longtrip_first',     'lifetime', 1),
    ('longtrip_century',   'lifetime', 1)
ON DUPLICATE KEY UPDATE enabled = VALUES(enabled);
