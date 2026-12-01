-- ============================================================
-- Fahrtenbuch Bootshaus - Komplettes Datenbankschema
-- ============================================================
-- MySQL/MariaDB Datenbank für das Fahrtenbuch-System
-- Universell einsetzbar für beliebige Kanu-/Kajak-Vereine
-- Keine Demo-Daten, produktionsbereit
-- ============================================================

-- Datenbank erstellen (Name anpassen!)
CREATE DATABASE IF NOT EXISTS fahrtenbuch CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE fahrtenbuch;

-- ============================================================
-- TABELLE: Mitglieder
-- ============================================================
CREATE TABLE IF NOT EXISTS members (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    salutation ENUM('Herr', 'Frau', 'Divers') DEFAULT 'Herr',
    status ENUM('Gastmitglied', 'Jugendmitglied', 'Passiv', 'Ehrenmitglied', 'Aktiv') DEFAULT 'Aktiv',
    membership_no VARCHAR(50) UNIQUE,
    email VARCHAR(255),
    password VARCHAR(255) NULL DEFAULT NULL COMMENT 'DEPRECATED — Auth via REDAXO-API. Wird nicht mehr befüllt.',
    valid_until DATE NULL COMMENT 'Mitglied bis (NULL = unbegrenzt, Datum = ab dann inaktiv/nicht mehr in Dropdowns)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_membership_no (membership_no),
    INDEX idx_name (last_name, first_name),
    INDEX idx_valid_until (valid_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Gewässer
-- ============================================================
CREATE TABLE IF NOT EXISTS waters (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL UNIQUE,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Strecken
-- ============================================================
CREATE TABLE IF NOT EXISTS routes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    start_point VARCHAR(255) NOT NULL,
    end_point VARCHAR(255) NOT NULL,
    water_id INT,
    description VARCHAR(500) DEFAULT NULL,
    distance DECIMAL(10, 2) NOT NULL COMMENT 'Entfernung in Kilometern',
    is_roundtrip BOOLEAN DEFAULT FALSE COMMENT 'Rundfahrt (Start = Ziel)',
    start_is_boathouse BOOLEAN DEFAULT TRUE COMMENT 'Startpunkt ist Bootshaus',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (water_id) REFERENCES waters(id) ON DELETE SET NULL,
    INDEX idx_water (water_id),
    UNIQUE KEY uq_route_desc (description)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Boot-Icons
-- ============================================================
CREATE TABLE IF NOT EXISTS boat_icons (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL COMMENT 'Anzeigename des Icons',
    category ENUM('Boot', 'Paddel', 'Schwimmweste', 'Helm', 'Spritzdecke', 'Zubehoer') NOT NULL DEFAULT 'Boot'
        COMMENT 'Kategorie zur Gruppierung',
    file_path VARCHAR(500) NOT NULL COMMENT 'Pfad zur Datei (relativ zu /assets/icons/boats/)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_category (category)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Boote
-- ============================================================
CREATE TABLE IF NOT EXISTS boats (
    id INT AUTO_INCREMENT PRIMARY KEY,
    boat_name VARCHAR(100) NOT NULL UNIQUE,
    boat_type ENUM('Seekajak', 'Tourenkajak', 'Freizeitkajak', 'Rennkajak', 'Surf Ski', 'Faltboot', 'Modul-Kajak', 'Packraft', 'Canadier', 'Wildwasser Kajak', 'Wildwasser-Canadier', 'Outrigger', 'SUP', 'Anhänger') NOT NULL,
    seats INT NOT NULL CHECK (seats >= 1 AND seats <= 10),
    default_crew_1 INT NULL COMMENT 'Standard-Mannschaft Platz 1',
    default_crew_2 INT NULL COMMENT 'Standard-Mannschaft Platz 2',
    valid_until DATE NULL COMMENT 'Boot im Bestand bis (NULL = unbegrenzt)',
    storage_location VARCHAR(255) NULL COMMENT 'Bootsplatz/Lagerort',
    note_start TEXT NULL COMMENT 'Hinweis bei Fahrtbeginn',
    note_end TEXT NULL COMMENT 'Hinweis bei Rückkehr',
    video_url VARCHAR(500) NULL COMMENT 'YouTube-Anleitungsvideo URL',
    boat_image VARCHAR(500) NULL COMMENT 'URL zum eigenen Boot-Bild (relativ oder absolut)',
    boat_icon_id INT NULL COMMENT 'Referenz auf boat_icons (eigenes Icon)',
    boat_details JSON NULL COMMENT 'Boot-Steckbrief als JSON (Modell, Hersteller, Technik, Eignung, etc.)',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (default_crew_1) REFERENCES members(id) ON DELETE SET NULL,
    FOREIGN KEY (default_crew_2) REFERENCES members(id) ON DELETE SET NULL,
    FOREIGN KEY (boat_icon_id) REFERENCES boat_icons(id) ON DELETE SET NULL,
    INDEX idx_boat_name (boat_name),
    INDEX idx_boat_type (boat_type),
    INDEX idx_valid_until (valid_until)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Fahrtgruppen (Wanderfahrten, Regatten, Trainingslager)
-- ============================================================
CREATE TABLE IF NOT EXISTS session_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    event_type ENUM('Wanderfahrt','Regatta','Trainingslager','Anderes')
        NOT NULL DEFAULT 'Wanderfahrt',
    route VARCHAR(255),
    organizer VARCHAR(255),
    location VARCHAR(255) NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    description TEXT,
    website_url VARCHAR(500) NULL,
    planned_distance DECIMAL(10,2) NULL COMMENT 'Geplante Gesamtstrecke in km',
    is_completed BOOLEAN DEFAULT FALSE,
    completed_at DATETIME NULL,
    created_by_member_id INT NULL,
    initial_boat_id INT NULL COMMENT 'Boot beim Start (Audit-Spur)',
    vereinsboot_acknowledged BOOLEAN DEFAULT FALSE
        COMMENT 'Hinweis "Uebernachtausleihe mit Vorstand klaeren" bestaetigt',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (created_by_member_id) REFERENCES members(id) ON DELETE SET NULL,
    FOREIGN KEY (initial_boat_id) REFERENCES boats(id) ON DELETE SET NULL,
    INDEX idx_dates (start_date, end_date),
    INDEX idx_event_type (event_type),
    INDEX idx_sg_completed (is_completed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Fahrtengruppen (gemeinsame Ausfahrten)
-- ============================================================
-- Kurzlebige Klammer um mehrere Einzel-Trips die gemeinsam unterwegs sind.
-- Ermöglicht Sammelbeendigung: Eine Person beendet für alle.
CREATE TABLE IF NOT EXISTS trip_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL COMMENT 'z.B. "Paddeltreff 15.05.2026"',
    source_type ENUM('termin', 'local_event', 'manual') NOT NULL DEFAULT 'manual'
        COMMENT 'Woher die Gruppe stammt (REDAXO-Termin, lokales Event, manuell)',
    source_id INT NULL COMMENT 'ID des REDAXO-Termins oder local_events-Eintrags',
    created_by_trip_id INT NULL COMMENT 'Erste Fahrt die die Gruppe gegründet hat',
    started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    is_completed BOOLEAN DEFAULT FALSE COMMENT 'Alle Fahrten beendet',
    completed_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_source (source_type, source_id),
    INDEX idx_completed (is_completed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Lokale Events (wiederkehrende Trainings/Ausfahrten)
-- ============================================================
-- Im Admin pflegbare Events mit optionaler Wiederholung (wöchentlich/monatlich).
-- Ersetzt den hardcodierten Paddeltreff.
CREATE TABLE IF NOT EXISTS local_events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL COMMENT 'z.B. "Donnerstags-Paddeltreff"',
    description TEXT NULL COMMENT 'Beschreibung/Infos zur Veranstaltung',
    start_time TIME NOT NULL COMMENT 'Uhrzeit (z.B. 18:00)',
    color VARCHAR(7) NOT NULL DEFAULT '#28a745' COMMENT 'Anzeigefarbe (Hex)',
    icon VARCHAR(50) NOT NULL DEFAULT 'bi-calendar-event' COMMENT 'Bootstrap-Icon-Klasse',
    is_recurring BOOLEAN DEFAULT FALSE COMMENT 'Wiederkehrendes Event',
    recurrence_type ENUM('weekly', 'monthly') NULL COMMENT 'Art der Wiederholung',
    recurrence_day TINYINT NULL
        COMMENT 'Wochentag (1=Mo..7=So) bei weekly, Tag im Monat (1-31) bei monthly',
    valid_from DATE NULL COMMENT 'Wiederkehrend gültig ab (NULL = sofort)',
    valid_to DATE NULL COMMENT 'Wiederkehrend gültig bis (NULL = unbegrenzt)',
    one_time_date DATE NULL COMMENT 'Datum für einmalige Events',
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_active (is_active),
    INDEX idx_recurring (is_recurring, recurrence_type, recurrence_day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Fahrten (Logbuch)
-- ============================================================
CREATE TABLE IF NOT EXISTS trips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    boat_id INT NULL COMMENT 'Boot aus Dropdown (ID)',
    boat_name VARCHAR(255) NULL COMMENT 'Boot freie Eingabe (Name)',
    boat_type_custom VARCHAR(50) NULL COMMENT 'Bootstyp bei Fremdboot',
    boat_seats_custom TINYINT NULL COMMENT 'Sitzplätze bei Fremdboot',
    start_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_date DATE,
    end_time TIME,
    route_id INT NULL COMMENT 'Strecke aus Dropdown',
    route_custom VARCHAR(255) NULL COMMENT 'Freie Streckeneingabe',
    distance DECIMAL(10, 2) NULL COMMENT 'Entfernung in Kilometern',
    session_type ENUM('Normal', 'Tour', 'Wanderfahrt', 'Regatta', 'Trainingslager', 'Schulung') DEFAULT 'Normal' COMMENT 'Fahrtart',
    session_group_id INT NULL COMMENT 'Zugehörigkeit zu Session-Gruppe (Wanderfahrt etc.)',
    trip_group_id INT NULL COMMENT 'Zugehörigkeit zu Fahrtengruppe (gemeinsame Ausfahrt)',
    comments TEXT COMMENT 'Bemerkungen zur Fahrt',
    is_completed BOOLEAN DEFAULT FALSE,
    is_overdue BOOLEAN DEFAULT FALSE COMMENT 'End-Zeit überschritten',
    is_backlog BOOLEAN DEFAULT FALSE COMMENT 'Nachtrag',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE SET NULL,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL,
    FOREIGN KEY (session_group_id) REFERENCES session_groups(id) ON DELETE SET NULL,
    FOREIGN KEY (trip_group_id) REFERENCES trip_groups(id) ON DELETE SET NULL,
    INDEX idx_boat (boat_id),
    INDEX idx_boat_name (boat_name),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_completed (is_completed),
    INDEX idx_session_type (session_type),
    INDEX idx_session_group (session_group_id),
    INDEX idx_trip_group (trip_group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Externe (Gaeste ohne Mitglieds-ID) — Wiedererkennung via normalized_name
-- ============================================================
CREATE TABLE IF NOT EXISTS guests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    display_name VARCHAR(255) NOT NULL COMMENT 'Anzeige z.B. "Max Mueller"',
    normalized_name VARCHAR(255) NOT NULL COMMENT 'lowercase, ohne Umlaute, trim',
    note TEXT NULL,
    first_seen TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_seen TIMESTAMP NULL,
    trip_count INT NOT NULL DEFAULT 0,
    total_km DECIMAL(10,2) NOT NULL DEFAULT 0,
    UNIQUE KEY uq_normalized (normalized_name),
    INDEX idx_last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Fahrten-Crew (bis zu 10 Personen pro Boot)
-- ============================================================
CREATE TABLE IF NOT EXISTS trip_crew (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    seat_position INT NOT NULL CHECK (seat_position >= 1 AND seat_position <= 10),
    member_id INT NULL COMMENT 'Mitglied aus Dropdown',
    guest_id INT NULL COMMENT 'Externer Gast (wenn kein member_id)',
    member_name VARCHAR(255) NULL COMMENT 'Display-Cache (Freitext oder aus members)',
    FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE SET NULL,
    FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE SET NULL,
    INDEX idx_trip (trip_id),
    INDEX idx_member (member_id),
    INDEX idx_tc_guest (guest_id),
    UNIQUE KEY unique_trip_seat (trip_id, seat_position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Wettkampf-Ergebnisse (1 pro Regatta-Trip)
-- ============================================================
CREATE TABLE IF NOT EXISTS competition_results (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    session_group_id INT NULL COMMENT 'Optional: Teil einer mehrtaegigen Regatta',
    discipline VARCHAR(100) NOT NULL COMMENT 'Sprint, Marathon, Slalom, SUP-Race, ...',
    boat_class VARCHAR(50) NULL COMMENT 'K1, K2, K4, C1, SUP 14ft, ...',
    age_class VARCHAR(50) NULL,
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

-- ============================================================
-- TABELLE: Bootsreservierungen
-- ============================================================
CREATE TABLE IF NOT EXISTS boat_reservations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    boat_id INT NOT NULL,
    member_id INT NULL COMMENT 'Mitglied aus Dropdown',
    member_name VARCHAR(255) NULL COMMENT 'Freie Eingabe des Namens',
    reservation_type ENUM('ONETIME', 'WEEKLY', 'WEEKLY_LIMITED') DEFAULT 'ONETIME' COMMENT 'Reservierungstyp',
    reservation_start DATETIME NOT NULL,
    reservation_end DATETIME NOT NULL,
    day_of_week TINYINT NULL COMMENT 'Wochentag für wöchentliche Reservierungen (1=Montag, 7=Sonntag)',
    valid_from DATE NULL COMMENT 'Gültig ab (für zeitlich begrenzte wöchentliche Reservierungen)',
    valid_to DATE NULL COMMENT 'Gültig bis (für zeitlich begrenzte wöchentliche Reservierungen)',
    reason TEXT NOT NULL,
    phone VARCHAR(50),
    water_id INT NULL COMMENT 'Gewässer',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE SET NULL,
    FOREIGN KEY (water_id) REFERENCES waters(id) ON DELETE SET NULL,
    INDEX idx_boat (boat_id),
    INDEX idx_dates (reservation_start, reservation_end),
    INDEX idx_member (member_id),
    INDEX idx_type (reservation_type),
    INDEX idx_day_of_week (day_of_week),
    INDEX idx_boat_interval (boat_id, reservation_start, reservation_end)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Bootsschäden
-- ============================================================
CREATE TABLE IF NOT EXISTS boat_damages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    boat_id INT NOT NULL,
    damage_description TEXT NOT NULL,
    photo_path VARCHAR(500) NULL COMMENT 'Foto der Schadensmeldung',
    damage_type ENUM('Boot voll nutzbar', 'Boot eingeschränkt nutzbar', 'Boot nicht nutzbar') NOT NULL,
    damage_category ENUM('Rumpf','Cockpit','Sitz','Steuer','Paddel','Sonstiges') NULL COMMENT 'Betroffenes Bauteil',
    reporter_member_id INT NULL COMMENT 'Mitglied aus Dropdown',
    reporter_name VARCHAR(255) NULL COMMENT 'Freie Eingabe des Namens',
    is_fixed BOOLEAN DEFAULT FALSE,
    fixed_at TIMESTAMP NULL,
    fixed_by_member_id INT NULL COMMENT 'Repariert von (Mitglied)',
    fixed_by_name VARCHAR(255) NULL COMMENT 'Repariert von (freie Eingabe)',
    repair_cost DECIMAL(10, 2) NULL COMMENT 'Materialkosten in Euro',
    work_hours DECIMAL(5, 2) NULL COMMENT 'Benötigte Arbeitszeit in Stunden',
    is_insurance_claim BOOLEAN DEFAULT FALSE COMMENT 'Versicherungsfall',
    repair_notes TEXT COMMENT 'Bemerkungen zur Reparatur',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE CASCADE,
    FOREIGN KEY (reporter_member_id) REFERENCES members(id) ON DELETE SET NULL,
    FOREIGN KEY (fixed_by_member_id) REFERENCES members(id) ON DELETE SET NULL,
    INDEX idx_boat (boat_id),
    INDEX idx_fixed (is_fixed)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Arbeitsdienst (Work Duty)
-- ============================================================
CREATE TABLE IF NOT EXISTS work_hours (
    id INT AUTO_INCREMENT PRIMARY KEY,
    member_id INT NOT NULL,
    work_date DATE NOT NULL,
    hours DECIMAL(3, 1) NOT NULL,
    description TEXT NOT NULL,
    work_leader VARCHAR(255) NULL COMMENT 'Name des Arbeitsdienst-Leiters (nur bei Admin-Einträgen)',
    created_by VARCHAR(50) DEFAULT 'member' COMMENT 'member oder admin',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    INDEX idx_member_date (member_id, work_date),
    INDEX idx_work_date (work_date),
    INDEX idx_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Anhänger-Fahrten (Separate Statistik, nur für Admin)
-- ============================================================
CREATE TABLE IF NOT EXISTS trailer_trips (
    id INT AUTO_INCREMENT PRIMARY KEY,
    boat_id INT NULL COMMENT 'Anhänger aus Dropdown (ID)',
    boat_name VARCHAR(255) NULL COMMENT 'Anhänger freie Eingabe (Name)',
    start_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_date DATE,
    end_time TIME,
    route_id INT NULL COMMENT 'Strecke aus Dropdown',
    route_custom VARCHAR(255) NULL COMMENT 'Freie Streckeneingabe',
    water_id INT NULL COMMENT 'Gewässer aus Dropdown',
    water_custom VARCHAR(255) NULL COMMENT 'Freie Gewässer-Eingabe',
    distance DECIMAL(10, 2) NULL COMMENT 'Entfernung in Kilometern',
    session_type ENUM('Normal', 'Tour', 'Wanderfahrt', 'Regatta', 'Trainingslager', 'Schulung') DEFAULT 'Normal' COMMENT 'Fahrtart',
    session_group_id INT NULL COMMENT 'Zugehörigkeit zu Fahrtgruppe',
    trip_group_id INT NULL COMMENT 'Zugehörigkeit zu Fahrtengruppe (gemeinsame Ausfahrt)',
    comments TEXT COMMENT 'Bemerkungen zur Fahrt',
    is_completed BOOLEAN DEFAULT FALSE,
    is_overdue BOOLEAN DEFAULT FALSE COMMENT 'End-Zeit überschritten',
    is_backlog BOOLEAN DEFAULT FALSE COMMENT 'Nachtrag',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (boat_id) REFERENCES boats(id) ON DELETE SET NULL,
    FOREIGN KEY (route_id) REFERENCES routes(id) ON DELETE SET NULL,
    FOREIGN KEY (water_id) REFERENCES waters(id) ON DELETE SET NULL,
    FOREIGN KEY (session_group_id) REFERENCES session_groups(id) ON DELETE SET NULL,
    FOREIGN KEY (trip_group_id) REFERENCES trip_groups(id) ON DELETE SET NULL,
    INDEX idx_boat (boat_id),
    INDEX idx_boat_name (boat_name),
    INDEX idx_water (water_id),
    INDEX idx_dates (start_date, end_date),
    INDEX idx_completed (is_completed),
    INDEX idx_session_type (session_type),
    INDEX idx_session_group (session_group_id),
    INDEX idx_trip_group (trip_group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Anhänger-Fahrten-Crew
-- ============================================================
CREATE TABLE IF NOT EXISTS trailer_trip_crew (
    id INT AUTO_INCREMENT PRIMARY KEY,
    trip_id INT NOT NULL,
    seat_position INT NOT NULL CHECK (seat_position >= 1 AND seat_position <= 10),
    member_id INT NULL COMMENT 'Mitglied aus Dropdown',
    guest_id INT NULL COMMENT 'Externer Gast (wenn kein member_id)',
    member_name VARCHAR(255) NULL COMMENT 'Display-Cache (Freitext oder aus members)',
    FOREIGN KEY (trip_id) REFERENCES trailer_trips(id) ON DELETE CASCADE,
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE SET NULL,
    FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE SET NULL,
    INDEX idx_trip (trip_id),
    INDEX idx_member (member_id),
    INDEX idx_ttc_guest (guest_id),
    UNIQUE KEY unique_trip_seat (trip_id, seat_position)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Admin-Benutzer
-- ============================================================
CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(100) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- STANDARD-DATEN: Admin-Benutzer
-- ============================================================
-- Standard Admin-Benutzer (Benutzername: admin, Passwort: password)
-- WICHTIG: Passwort nach der Installation ändern!
INSERT INTO admins (username, password) VALUES
('admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi');

-- ============================================================
-- TABELLE: System-Meldungen (bearbeitbare Hinweise/Warnungen)
-- ============================================================
CREATE TABLE IF NOT EXISTS system_messages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    msg_key VARCHAR(100) NOT NULL UNIQUE COMMENT 'Eindeutiger Schlüssel',
    msg_label VARCHAR(255) NOT NULL COMMENT 'Beschreibung für Admin-UI',
    msg_text TEXT NOT NULL COMMENT 'Meldungstext',
    msg_type ENUM('danger','warning','info','secondary') NOT NULL DEFAULT 'info' COMMENT 'Bootstrap-Alert-Typ',
    msg_icon VARCHAR(100) NOT NULL DEFAULT 'bi-info-circle' COMMENT 'Bootstrap-Icon-Klasse',
    is_active TINYINT(1) NOT NULL DEFAULT 1 COMMENT '1=aktiv, 0=deaktiviert',
    sort_order INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- MIGRATION: E-Mail Benachrichtigungen (2026-04)
-- ============================================================
-- Neue Spalten in members-Tabelle (falls noch nicht vorhanden):
--
-- ALTER TABLE members
--   ADD COLUMN IF NOT EXISTS email_notify_after_trip TINYINT(1) NOT NULL DEFAULT 0,
--   ADD COLUMN IF NOT EXISTS email_notify_weekly     TINYINT(1) NOT NULL DEFAULT 0;
--
-- ============================================================

-- ============================================================
-- TABELLE: E-Mail Benachrichtigungs-Queue
-- ============================================================
CREATE TABLE IF NOT EXISTS email_notifications (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    member_id     INT NOT NULL,
    type          ENUM('trip','weekly') NOT NULL,
    reference_key VARCHAR(20) NOT NULL COMMENT 'Datum YYYY-MM-DD für trip, YYYY-WXX für weekly',
    status        ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    sent_at       DATETIME NULL,
    UNIQUE KEY uq_member_type_ref (member_id, type, reference_key),
    INDEX idx_status (status),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Mitglieder-Badges
-- ============================================================
CREATE TABLE IF NOT EXISTS member_badges (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    member_id   INT NOT NULL,
    badge_key   VARCHAR(50) NOT NULL,
    seen        TINYINT(1) NOT NULL DEFAULT 0 COMMENT '0 = neu/ungesehen, 1 = vom Mitglied gesehen',
    earned_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_member_badge (member_id, badge_key),
    INDEX idx_member (member_id),
    INDEX idx_badge_key (badge_key),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- TABELLE: Badge-Konfiguration (Scope + Aktiviert)
-- ============================================================
CREATE TABLE IF NOT EXISTS badge_config (
    badge_key   VARCHAR(50) PRIMARY KEY,
    scope       ENUM('season','lifetime') NOT NULL DEFAULT 'season',
    enabled     TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Standard-Badges fuer Regatta + Wanderfahrt
INSERT INTO badge_config (badge_key, scope, enabled) VALUES
    ('competition_first',  'lifetime', 1),
    ('competition_podium', 'season',   1),
    ('competition_winner', 'lifetime', 1),
    ('longtrip_first',     'lifetime', 1),
    ('longtrip_century',   'lifetime', 1)
ON DUPLICATE KEY UPDATE enabled = VALUES(enabled);

-- ============================================================
-- TABELLE: RFID-Karten (Quick-Start am Kiosk)
-- ============================================================
CREATE TABLE IF NOT EXISTS rfid_cards (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    uid        VARCHAR(20)  NOT NULL,
    name       VARCHAR(80)  NOT NULL,
    member_id  INT NOT NULL,
    boat_id    INT NULL,
    created_at DATETIME NOT NULL DEFAULT NOW(),
    UNIQUE KEY uq_uid (uid),
    INDEX idx_member (member_id),
    FOREIGN KEY (member_id) REFERENCES members(id) ON DELETE CASCADE,
    FOREIGN KEY (boat_id)   REFERENCES boats(id)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- INSTALLATION ABGESCHLOSSEN
-- ============================================================
-- Das Datenbankschema wurde erfolgreich erstellt.
--
-- Nächste Schritte:
-- 1. Admin-Passwort ändern (Standard: admin/password)
-- 2. YCom-Synchronisation durchführen um Mitglieder zu importieren
-- 3. Gewässer und Strecken über Admin-Bereich anlegen
-- 4. Optional: XML-Import für alte EFA-Daten nutzen
-- ============================================================
