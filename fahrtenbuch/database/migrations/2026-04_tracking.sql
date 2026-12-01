-- ============================================================
-- Migration: GPS-Tracking
-- Datum: 2026-04
-- ============================================================

-- Mitglieder: Tracker-Freigabe durch Admin
ALTER TABLE members
    ADD COLUMN tracker_allowed TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'Darf GPS-Tracker bei Fahrtstart verwenden (Admin-Freigabe)';

-- GPS-Tracker-Geräte
CREATE TABLE tracker (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    nummer           VARCHAR(16) UNIQUE NOT NULL        COMMENT 'Gerätenummer aus Firmware-Config (z.B. Kanuhub-01)',
    api_token        CHAR(64) NOT NULL                  COMMENT 'HMAC-Shared-Secret (hex, 32 Byte random)',
    status           ENUM('idle','armed','recording','uploading','offline')
                     NOT NULL DEFAULT 'offline',
    last_seen        DATETIME NULL,
    battery_mv       INT NULL                           COMMENT 'Akkuspannung in Millivolt',
    battery_pct      TINYINT NULL                       COMMENT 'Akku-Ladestand in Prozent (0-100)',
    charging         TINYINT(1) NOT NULL DEFAULT 0      COMMENT 'USB angeschlossen (VBUS-Sense)',
    fast_poll_until  DATETIME NULL                      COMMENT 'Bis wann 15s-Poll-Intervall aktiv',
    firmware_version VARCHAR(32) NULL,
    firmware_target  VARCHAR(32) NULL                   COMMENT 'Ziel-Version für OTA-Update',
    aktiv            TINYINT(1) NOT NULL DEFAULT 1,
    notes            VARCHAR(255) NULL                  COMMENT 'Freitext z.B. Bootsname',
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_status (status, aktiv),
    INDEX idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Session: Fahrt ↔ Tracker
CREATE TABLE tracker_sessions (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    trip_id     INT NOT NULL,
    tracker_id  INT NOT NULL,
    member_id   INT NOT NULL,
    started_at  DATETIME NOT NULL,
    ended_at    DATETIME NULL,
    status      ENUM('assigned','active','finished','aborted')
                NOT NULL DEFAULT 'assigned',
    nonce       CHAR(32) NOT NULL               COMMENT 'Idempotenz-Key gegen Doppel-Assign',
    UNIQUE KEY uq_trip (trip_id),
    KEY ix_tracker_status (tracker_id, status),
    CONSTRAINT fk_ts_tracker FOREIGN KEY (tracker_id) REFERENCES tracker(id),
    CONSTRAINT fk_ts_trip    FOREIGN KEY (trip_id)    REFERENCES trips(id) ON DELETE CASCADE,
    CONSTRAINT fk_ts_member  FOREIGN KEY (member_id)  REFERENCES members(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- GPS-Messpunkte
CREATE TABLE tracker_points (
    id         BIGINT AUTO_INCREMENT PRIMARY KEY,
    session_id INT NOT NULL,
    ts         DATETIME(3) NOT NULL              COMMENT 'Messzeitpunkt (ms-genau)',
    lat        DECIMAL(10,7) NOT NULL,
    lon        DECIMAL(10,7) NOT NULL,
    speed_ms   FLOAT NULL                        COMMENT 'Geschwindigkeit m/s aus NMEA',
    hdop       FLOAT NULL,
    sats       TINYINT NULL,
    KEY ix_session_ts (session_id, ts),
    CONSTRAINT fk_tp_session FOREIGN KEY (session_id)
        REFERENCES tracker_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Ausgewertete Kennzahlen je Session
CREATE TABLE tracker_stats (
    session_id   INT PRIMARY KEY,
    distance_m   FLOAT NULL,
    duration_s   INT NULL,
    max_speed_ms FLOAT NULL,
    avg_speed_ms FLOAT NULL,
    best_250m_s  FLOAT NULL,
    best_500m_s  FLOAT NULL,
    best_1000m_s FLOAT NULL,
    best_1500m_s FLOAT NULL,
    best_2000m_s FLOAT NULL,
    computed_at  DATETIME NOT NULL,
    CONSTRAINT fk_stats_session FOREIGN KEY (session_id)
        REFERENCES tracker_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Globale Konfiguration (Geofence, Schwellen)
CREATE TABLE IF NOT EXISTS app_config (
    k          VARCHAR(64) PRIMARY KEY,
    v          VARCHAR(255) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
                        ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_config (k, v) VALUES
    ('geofence_lat',            '47.715694'),
    ('geofence_lon',            '8.963472'),
    ('geofence_radius_m',       '50'),
    ('tracker_min_battery_pct', '30'),
    ('tracker_heartbeat_timeout_s', '600')
ON DUPLICATE KEY UPDATE v = VALUES(v);

-- Replay-Schutz: verhindert HMAC-Wiederholung innerhalb 5 min.
-- Nonce (16 Byte hex = 32 chars) wird pro Request vom Tracker generiert.
-- Duplikat-Insert => Replay => 401.
CREATE TABLE tracker_nonces (
    tracker_id INT NOT NULL,
    nonce      VARCHAR(64) NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (tracker_id, nonce),
    KEY ix_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
