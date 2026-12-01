-- ============================================================
-- Kanuhub Fahrtenbuch – aktuelles Gesamtschema (Struktur, keine Daten)
-- Stand: Live-Struktur 2026-09 + Migration 2026-10_app_extension
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET AUTOCOMMIT = 0;
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
--

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(100) NOT NULL,
  `password` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `app_config`
--

CREATE TABLE `app_config` (
  `k` varchar(64) NOT NULL,
  `v` varchar(255) NOT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `app_settings`
--

CREATE TABLE `app_settings` (
  `setting_key` varchar(100) NOT NULL,
  `setting_value` text NOT NULL DEFAULT '',
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `badge_config`
--

CREATE TABLE `badge_config` (
  `badge_key` varchar(50) NOT NULL,
  `scope` enum('season','lifetime') NOT NULL DEFAULT 'season',
  `enabled` tinyint(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `boats`
--

CREATE TABLE `boats` (
  `id` int(11) NOT NULL,
  `boat_name` varchar(100) NOT NULL,
  `boat_type` enum('Seekajak','Tourenkajak','Freizeitkajak','Rennkajak','Surf Ski','Faltboot','Modul-Kajak','Packraft','Canadier','Wildwasser Kajak','Wildwasser-Canadier','Outrigger','SUP','Anhänger') NOT NULL,
  `seats` int(11) NOT NULL CHECK (`seats` >= 1 and `seats` <= 10),
  `default_crew_1` int(11) DEFAULT NULL COMMENT 'Standard-Mannschaft Platz 1',
  `default_crew_2` int(11) DEFAULT NULL COMMENT 'Standard-Mannschaft Platz 2',
  `valid_until` date DEFAULT NULL COMMENT 'Boot im Bestand bis (NULL = unbegrenzt)',
  `storage_location` varchar(255) DEFAULT NULL COMMENT 'Bootsplatz/Lagerort',
  `note_start` text DEFAULT NULL COMMENT 'Hinweis bei Fahrtbeginn (z.B. "Steuer prüfen")',
  `note_end` text DEFAULT NULL COMMENT 'Hinweis bei Rückkehr (z.B. "Lenzstopfen schließen")',
  `video_url` varchar(500) DEFAULT NULL COMMENT 'YouTube Video URL für Bootsanleitung',
  `boat_image` varchar(500) DEFAULT NULL COMMENT 'URL zum eigenen Boot-Bild (relativ oder absolut)',
  `boat_icon_id` int(11) DEFAULT NULL COMMENT 'Referenz auf boat_icons (eigenes Icon)',
  `boat_details` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Boot-Steckbrief als JSON (Modell, Hersteller, Technik, Eignung, etc.)' CHECK (json_valid(`boat_details`)),
  `owner_member_id` int(11) DEFAULT NULL COMMENT 'Mitglieds-ID des Bootseigentümers (NULL = Vereinsboot)',
  `manufacturer` varchar(100) DEFAULT NULL COMMENT 'Hersteller des Boots',
  `model` varchar(100) DEFAULT NULL COMMENT 'Modell des Boots',
  `serial_number` varchar(100) DEFAULT NULL COMMENT 'Seriennummer / Chassisnummer',
  `purchase_date` date DEFAULT NULL COMMENT 'Kaufdatum',
  `purchase_price` decimal(10,2) DEFAULT NULL COMMENT 'Kaufpreis in EUR',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `boat_damages`
--

CREATE TABLE `boat_damages` (
  `id` int(11) NOT NULL,
  `boat_id` int(11) NOT NULL,
  `damage_description` text NOT NULL,
  `damage_type` enum('Boot voll nutzbar','Boot eingeschränkt nutzbar','Boot nicht nutzbar') NOT NULL,
  `reporter_member_id` int(11) DEFAULT NULL COMMENT 'Mitglied aus Dropdown',
  `reporter_name` varchar(255) DEFAULT NULL COMMENT 'Freie Eingabe des Namens',
  `is_fixed` tinyint(1) DEFAULT 0,
  `fixed_at` timestamp NULL DEFAULT NULL,
  `fixed_by_member_id` int(11) DEFAULT NULL COMMENT 'Repariert von (Mitglied)',
  `fixed_by_name` varchar(255) DEFAULT NULL COMMENT 'Repariert von (freie Eingabe)',
  `repair_cost` decimal(10,2) DEFAULT NULL COMMENT 'Materialkosten in Euro',
  `work_hours` decimal(5,2) DEFAULT NULL COMMENT 'Benötigte Arbeitszeit in Stunden',
  `is_insurance_claim` tinyint(1) DEFAULT 0 COMMENT 'Versicherungsfall',
  `repair_notes` text DEFAULT NULL COMMENT 'Bemerkungen zur Reparatur',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `boat_icons`
--

CREATE TABLE `boat_icons` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL COMMENT 'Anzeigename des Icons',
  `category` enum('Boot','Paddel','Schwimmweste','Helm','Spritzdecke','Zubehoer') NOT NULL DEFAULT 'Boot' COMMENT 'Kategorie zur Gruppierung',
  `file_path` varchar(500) NOT NULL COMMENT 'Pfad zur Datei (relativ zu /assets/icons/boats/)',
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `boat_reservations`
--

CREATE TABLE `boat_reservations` (
  `id` int(11) NOT NULL,
  `boat_id` int(11) NOT NULL,
  `member_id` int(11) DEFAULT NULL COMMENT 'Mitglied aus Dropdown',
  `member_name` varchar(255) DEFAULT NULL COMMENT 'Freie Eingabe des Namens',
  `reservation_type` enum('ONETIME','WEEKLY','WEEKLY_LIMITED') DEFAULT 'ONETIME' COMMENT 'Reservierungstyp',
  `reservation_start` datetime NOT NULL,
  `reservation_end` datetime NOT NULL,
  `day_of_week` tinyint(4) DEFAULT NULL COMMENT 'Wochentag für wöchentliche Reservierungen (1=Montag, 7=Sonntag)',
  `valid_from` date DEFAULT NULL COMMENT 'Gültig ab (für zeitlich begrenzte wöchentliche Reservierungen)',
  `valid_to` date DEFAULT NULL COMMENT 'Gültig bis (für zeitlich begrenzte wöchentliche Reservierungen)',
  `reason` text NOT NULL,
  `phone` varchar(50) DEFAULT NULL,
  `water_id` int(11) DEFAULT NULL COMMENT 'Gewässer',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `competition_results`
--

CREATE TABLE `competition_results` (
  `id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL COMMENT 'Bezug zur Fahrt (liefert Datum, Boot, Crew)',
  `session_group_id` int(11) DEFAULT NULL COMMENT 'Optional: Teil einer mehrtaegigen Regatta',
  `discipline` varchar(100) NOT NULL COMMENT 'z.B. Sprint, Marathon, Slalom, SUP-Race',
  `boat_class` varchar(50) DEFAULT NULL COMMENT 'K1, K2, K4, C1, SUP 14ft, ...',
  `age_class` varchar(50) DEFAULT NULL COMMENT 'Senior, Junior, AK40, ...',
  `placement` int(11) DEFAULT NULL,
  `participants_total` int(11) DEFAULT NULL,
  `race_time_seconds` int(11) DEFAULT NULL COMMENT 'Renn-Zeit in Sekunden (UI: HH:MM:SS)',
  `notes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `email_notifications`
--

CREATE TABLE `email_notifications` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `type` enum('trip','weekly') NOT NULL,
  `reference_key` varchar(20) NOT NULL COMMENT 'Datum YYYY-MM-DD für trip, YYYY-WXX für weekly',
  `status` enum('pending','sent','failed') NOT NULL DEFAULT 'pending',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `sent_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `guests`
--

CREATE TABLE `guests` (
  `id` int(11) NOT NULL,
  `display_name` varchar(255) NOT NULL COMMENT 'Anzeige z.B. "Max Mueller"',
  `normalized_name` varchar(255) NOT NULL COMMENT 'lowercase, ohne Umlaute, trim',
  `note` text DEFAULT NULL COMMENT 'Admin-Notiz (z.B. "Gast von Hans", "Kanuverein Bregenz")',
  `first_seen` timestamp NULL DEFAULT current_timestamp(),
  `last_seen` timestamp NULL DEFAULT NULL,
  `trip_count` int(11) NOT NULL DEFAULT 0,
  `total_km` decimal(10,2) NOT NULL DEFAULT 0.00
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `import_unmatched`
--

CREATE TABLE `import_unmatched` (
  `id` int(11) NOT NULL,
  `original_name` varchar(255) NOT NULL COMMENT 'Name wie er in den XML-Daten stand',
  `trip_count` int(11) NOT NULL DEFAULT 0 COMMENT 'Anzahl Fahrten mit diesem Namen',
  `status` enum('pending','ignored','matched') NOT NULL DEFAULT 'pending',
  `matched_member_id` int(11) DEFAULT NULL COMMENT 'Zugeordnetes Mitglied (bei status=matched)',
  `matched_at` datetime DEFAULT NULL COMMENT 'Zeitpunkt der Zuordnung',
  `matched_by` varchar(100) DEFAULT NULL COMMENT 'Admin der die Zuordnung vorgenommen hat',
  `notes` text DEFAULT NULL COMMENT 'Optionale Notizen (z.B. Grund für Ignorieren)',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `import_unmatched_persons`
--

CREATE TABLE `import_unmatched_persons` (
  `id` int(11) NOT NULL,
  `raw_name` varchar(255) NOT NULL,
  `normalized_name` varchar(255) NOT NULL,
  `trip_count` int(11) NOT NULL DEFAULT 0,
  `status` enum('pending','ignored','matched') NOT NULL DEFAULT 'pending',
  `matched_member_id` int(11) DEFAULT NULL,
  `matched_at` timestamp NULL DEFAULT NULL,
  `matched_by` varchar(100) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `local_events`
--

CREATE TABLE `local_events` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL COMMENT 'z.B. "Donnerstags-Paddeltreff"',
  `description` text DEFAULT NULL COMMENT 'Beschreibung/Infos zur Veranstaltung',
  `start_time` time NOT NULL COMMENT 'Uhrzeit (z.B. 18:00)',
  `color` varchar(7) NOT NULL DEFAULT '#28a745' COMMENT 'Anzeigefarbe (Hex)',
  `icon` varchar(50) NOT NULL DEFAULT 'bi-calendar-event' COMMENT 'Bootstrap-Icon',
  `is_recurring` tinyint(1) DEFAULT 0 COMMENT 'Wiederkehrendes Event',
  `recurrence_type` enum('weekly','monthly') DEFAULT NULL COMMENT 'Wochentag oder Monatstag',
  `recurrence_day` tinyint(4) DEFAULT NULL COMMENT 'Wochentag (1=Mo..7=So) oder Tag im Monat (1-31)',
  `valid_from` date DEFAULT NULL COMMENT 'Wiederkehrend ab (NULL = sofort)',
  `valid_to` date DEFAULT NULL COMMENT 'Wiederkehrend bis (NULL = unbegrenzt)',
  `one_time_date` date DEFAULT NULL COMMENT 'Datum fuer einmalige Events',
  `is_active` tinyint(1) DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `members`
--

CREATE TABLE `members` (
  `id` int(11) NOT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) NOT NULL,
  `salutation` enum('Herr','Frau','Divers') DEFAULT 'Herr',
  `status` enum('Gastmitglied','Jugendmitglied','Passiv','Ehrenmitglied','Aktiv') DEFAULT 'Aktiv',
  `membership_no` varchar(50) DEFAULT NULL,
  `email` varchar(255) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `valid_until` date DEFAULT NULL COMMENT 'Mitglied bis (NULL = unbegrenzt)',
  `hide_statistics` tinyint(1) DEFAULT NULL COMMENT 'Datenschutz: NULL=unentschieden, 0=sichtbar, 1=unsichtbar',
  `hide_statistics_returned_visible` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Einmaliger Rückwechsel bereits genutzt (0=nein, 1=ja)',
  `hide_statistics_locked` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Dauerhaft gesperrt: nur Vorstandschaft kann freischalten (0=nein, 1=ja)',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `email_notify_after_trip` tinyint(1) NOT NULL DEFAULT 0,
  `email_notify_weekly` tinyint(1) NOT NULL DEFAULT 0,
  `efb_id` int(11) DEFAULT NULL COMMENT 'DKV eFB Nutzer-ID',
  `last_login_stats` datetime DEFAULT NULL COMMENT 'Letzter Login im Statistik-/Mitglieder-Bereich',
  `tracker_allowed` tinyint(1) NOT NULL DEFAULT 0 COMMENT 'Darf GPS-Tracker bei Fahrtstart verwenden (Admin-Freigabe)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `member_badges`
--

CREATE TABLE `member_badges` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `badge_key` varchar(50) NOT NULL,
  `earned_at` datetime NOT NULL DEFAULT current_timestamp(),
  `seen` tinyint(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `rfid_cards`
--

CREATE TABLE `rfid_cards` (
  `id` int(11) NOT NULL,
  `uid` varchar(20) NOT NULL,
  `name` varchar(80) NOT NULL,
  `member_id` int(11) NOT NULL,
  `boat_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `routes`
--

CREATE TABLE `routes` (
  `id` int(11) NOT NULL,
  `start_point` varchar(255) NOT NULL,
  `end_point` varchar(255) NOT NULL,
  `water_id` int(11) DEFAULT NULL,
  `description` varchar(500) DEFAULT NULL,
  `distance` decimal(10,2) NOT NULL COMMENT 'Entfernung in Kilometern',
  `is_roundtrip` tinyint(1) DEFAULT 0 COMMENT 'Rundfahrt (Start = Ziel)',
  `start_is_boathouse` tinyint(1) DEFAULT 1 COMMENT 'Startpunkt ist Bootshaus',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `schema_migrations`
--

CREATE TABLE `schema_migrations` (
  `id` int(11) NOT NULL,
  `dateiname` varchar(255) NOT NULL,
  `ausgefuehrt_am` datetime DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `session_groups`
--

CREATE TABLE `session_groups` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `event_type` enum('Wanderfahrt','Regatta','Trainingslager','Anderes') NOT NULL DEFAULT 'Wanderfahrt',
  `route` varchar(255) DEFAULT NULL,
  `organizer` varchar(255) DEFAULT NULL,
  `location` varchar(255) DEFAULT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `description` text DEFAULT NULL,
  `website_url` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `planned_distance` decimal(10,2) DEFAULT NULL COMMENT 'Geplante Gesamtstrecke in km',
  `is_completed` tinyint(1) DEFAULT 0 COMMENT 'Tour/Veranstaltung abgeschlossen',
  `completed_at` datetime DEFAULT NULL,
  `created_by_member_id` int(11) DEFAULT NULL COMMENT 'Mitglied das die Tour gestartet hat',
  `initial_boat_id` int(11) DEFAULT NULL COMMENT 'Boot beim Start (Audit-Spur)',
  `vereinsboot_acknowledged` tinyint(1) DEFAULT 0 COMMENT 'Hinweis "Uebernachtausleihe mit Vorstand klaeren" bestaetigt (CLUB_BOAT_PREFIX-Boote)'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `system_messages`
--

CREATE TABLE `system_messages` (
  `id` int(11) NOT NULL,
  `msg_key` varchar(100) NOT NULL COMMENT 'Eindeutiger Schlüssel',
  `msg_label` varchar(255) NOT NULL COMMENT 'Beschreibung für Admin-UI',
  `msg_text` text NOT NULL COMMENT 'Meldungstext (HTML erlaubt)',
  `msg_type` enum('danger','warning','info','secondary') NOT NULL DEFAULT 'info' COMMENT 'Bootstrap-Alert-Typ',
  `msg_icon` varchar(100) NOT NULL DEFAULT 'bi-info-circle' COMMENT 'Bootstrap-Icon-Klasse',
  `is_active` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1=aktiv, 0=deaktiviert',
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `tracker`
--

CREATE TABLE `tracker` (
  `id` int(11) NOT NULL,
  `nummer` varchar(32) DEFAULT NULL,
  `api_token` char(64) NOT NULL,
  `status` enum('idle','armed','recording','uploading','offline') NOT NULL DEFAULT 'offline',
  `last_seen` datetime DEFAULT NULL,
  `battery_mv` int(11) DEFAULT NULL,
  `battery_pct` tinyint(4) DEFAULT NULL,
  `charging` tinyint(1) NOT NULL DEFAULT 0,
  `fast_poll_until` datetime DEFAULT NULL,
  `firmware_version` varchar(32) DEFAULT NULL,
  `firmware_target` varchar(32) DEFAULT NULL,
  `aktiv` tinyint(1) NOT NULL DEFAULT 0,
  `notes` varchar(255) DEFAULT NULL,
  `hwid` char(12) DEFAULT NULL,
  `last_lat` decimal(10,7) DEFAULT NULL,
  `last_lon` decimal(10,7) DEFAULT NULL,
  `last_loc_at` datetime DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `tracker_nonces`
--

CREATE TABLE `tracker_nonces` (
  `tracker_id` int(11) NOT NULL,
  `nonce` varchar(64) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `tracker_points`
--

CREATE TABLE `tracker_points` (
  `id` bigint(20) NOT NULL,
  `session_id` int(11) NOT NULL,
  `ts` datetime(3) NOT NULL,
  `lat` decimal(10,7) NOT NULL,
  `lon` decimal(10,7) NOT NULL,
  `speed_ms` float DEFAULT NULL,
  `hdop` float DEFAULT NULL,
  `sats` tinyint(4) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `tracker_sessions`
--

CREATE TABLE `tracker_sessions` (
  `id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `tracker_id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `started_at` datetime NOT NULL,
  `ended_at` datetime DEFAULT NULL,
  `status` enum('assigned','active','finished','aborted') NOT NULL DEFAULT 'assigned',
  `nonce` char(32) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `tracker_stats`
--

CREATE TABLE `tracker_stats` (
  `session_id` int(11) NOT NULL,
  `distance_m` float DEFAULT NULL,
  `duration_s` int(11) DEFAULT NULL,
  `max_speed_ms` float DEFAULT NULL,
  `avg_speed_ms` float DEFAULT NULL,
  `best_250m_s` float DEFAULT NULL,
  `best_500m_s` float DEFAULT NULL,
  `best_1000m_s` float DEFAULT NULL,
  `best_1500m_s` float DEFAULT NULL,
  `best_2000m_s` float DEFAULT NULL,
  `computed_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `trailer_trips`
--

CREATE TABLE `trailer_trips` (
  `id` int(11) NOT NULL,
  `boat_id` int(11) DEFAULT NULL COMMENT 'Anhänger aus Dropdown (ID)',
  `boat_name` varchar(255) DEFAULT NULL COMMENT 'Anhänger freie Eingabe (Name)',
  `start_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_date` date DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `route_id` int(11) DEFAULT NULL COMMENT 'Strecke aus Dropdown',
  `route_custom` varchar(255) DEFAULT NULL COMMENT 'Freie Streckeneingabe',
  `distance` decimal(10,2) DEFAULT NULL COMMENT 'Entfernung in Kilometern',
  `session_type` enum('Normal','Tour','Wanderfahrt','Regatta','Trainingslager','Schulung') DEFAULT 'Normal' COMMENT 'Fahrtart',
  `session_group_id` int(11) DEFAULT NULL COMMENT 'Zugehörigkeit zu Fahrtgruppe',
  `trip_group_id` int(11) DEFAULT NULL COMMENT 'Zugehoerigkeit zu einer Fahrtengruppe',
  `comments` text DEFAULT NULL COMMENT 'Bemerkungen zur Fahrt',
  `is_completed` tinyint(1) DEFAULT 0,
  `is_overdue` tinyint(1) DEFAULT 0 COMMENT 'End-Zeit überschritten',
  `is_backlog` tinyint(1) DEFAULT 0 COMMENT 'Nachtrag',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `trip_experiences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Erlebnisse nach Fahrtende, z.B. ["gekentert","sonnenbrand"]' CHECK (json_valid(`trip_experiences`)),
  `trip_notes` text DEFAULT NULL COMMENT 'Freitext-Notizen zur Fahrt'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `trailer_trip_crew`
--

CREATE TABLE `trailer_trip_crew` (
  `id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `seat_position` int(11) NOT NULL CHECK (`seat_position` >= 1 and `seat_position` <= 10),
  `member_id` int(11) DEFAULT NULL COMMENT 'Mitglied aus Dropdown',
  `guest_id` int(11) DEFAULT NULL,
  `member_name` varchar(255) DEFAULT NULL COMMENT 'Freie Eingabe des Namens'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `trips`
--

CREATE TABLE `trips` (
  `id` int(11) NOT NULL,
  `boat_id` int(11) DEFAULT NULL COMMENT 'Boot aus Dropdown (ID)',
  `boat_name` varchar(255) DEFAULT NULL COMMENT 'Boot freie Eingabe (Name)',
  `start_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_date` date DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  `route_id` int(11) DEFAULT NULL COMMENT 'Strecke aus Dropdown',
  `route_custom` varchar(255) DEFAULT NULL COMMENT 'Freie Streckeneingabe',
  `distance` decimal(10,2) DEFAULT NULL COMMENT 'Entfernung in Kilometern',
  `session_type` enum('Normal','Tour','Wanderfahrt','Regatta','Trainingslager','Schulung') DEFAULT 'Normal' COMMENT 'Fahrtart',
  `session_group_id` int(11) DEFAULT NULL COMMENT 'Zugehörigkeit zu Fahrtgruppe',
  `trip_group_id` int(11) DEFAULT NULL COMMENT 'Zugehoerigkeit zu einer Fahrtengruppe',
  `comments` text DEFAULT NULL COMMENT 'Bemerkungen zur Fahrt',
  `is_completed` tinyint(1) DEFAULT 0,
  `is_overdue` tinyint(1) DEFAULT 0 COMMENT 'End-Zeit überschritten',
  `is_backlog` tinyint(1) DEFAULT 0 COMMENT 'Nachtrag',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `trip_experiences` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL COMMENT 'Erlebnisse nach Fahrtende, z.B. ["gekentert","sonnenbrand"]' CHECK (json_valid(`trip_experiences`)),
  `trip_notes` text DEFAULT NULL COMMENT 'Freitext-Notizen zur Fahrt',
  `efb_sync_at` bigint(20) DEFAULT NULL COMMENT 'Unix-Timestamp der letzten eFB-Synchronisierung'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `trip_crew`
--

CREATE TABLE `trip_crew` (
  `id` int(11) NOT NULL,
  `trip_id` int(11) NOT NULL,
  `seat_position` int(11) NOT NULL CHECK (`seat_position` >= 1 and `seat_position` <= 10),
  `member_id` int(11) DEFAULT NULL COMMENT 'Mitglied aus Dropdown',
  `guest_id` int(11) DEFAULT NULL,
  `member_name` varchar(255) DEFAULT NULL COMMENT 'Freie Eingabe des Namens'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `trip_groups`
--

CREATE TABLE `trip_groups` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL COMMENT 'z.B. "Paddeltreff 15.05.2026"',
  `source_type` enum('termin','local_event','manual') NOT NULL DEFAULT 'manual' COMMENT 'Woher die Gruppe stammt',
  `source_id` int(11) DEFAULT NULL COMMENT 'ID des REDAXO-Termins oder local_events',
  `created_by_trip_id` int(11) DEFAULT NULL COMMENT 'Erste Fahrt die die Gruppe gegruendet hat',
  `started_at` datetime NOT NULL DEFAULT current_timestamp(),
  `is_completed` tinyint(1) DEFAULT 0 COMMENT 'Alle Fahrten beendet',
  `completed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `waters`
--

CREATE TABLE `waters` (
  `id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `weather_data`
--

CREATE TABLE `weather_data` (
  `id` int(11) NOT NULL,
  `type` varchar(20) NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `fetched_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 COLLATE=utf8mb3_general_ci;

-- --------------------------------------------------------

--
-- Tabellenstruktur für Tabelle `work_hours`
--

CREATE TABLE `work_hours` (
  `id` int(11) NOT NULL,
  `member_id` int(11) NOT NULL,
  `work_date` date NOT NULL,
  `hours` decimal(3,1) NOT NULL,
  `description` text NOT NULL,
  `work_leader` varchar(255) DEFAULT NULL COMMENT 'Name des Arbeitsdienst-Leiters (nur bei Admin-Einträgen)',
  `created_by` varchar(50) DEFAULT 'member' COMMENT 'member oder admin',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indizes der exportierten Tabellen
--

--
-- Indizes für die Tabelle `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indizes für die Tabelle `app_config`
--
ALTER TABLE `app_config`
  ADD PRIMARY KEY (`k`);

--
-- Indizes für die Tabelle `app_settings`
--
ALTER TABLE `app_settings`
  ADD PRIMARY KEY (`setting_key`);

--
-- Indizes für die Tabelle `badge_config`
--
ALTER TABLE `badge_config`
  ADD PRIMARY KEY (`badge_key`);

--
-- Indizes für die Tabelle `boats`
--
ALTER TABLE `boats`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `boat_name` (`boat_name`),
  ADD KEY `default_crew_1` (`default_crew_1`),
  ADD KEY `default_crew_2` (`default_crew_2`),
  ADD KEY `idx_boat_name` (`boat_name`),
  ADD KEY `idx_boat_type` (`boat_type`),
  ADD KEY `idx_valid_until` (`valid_until`),
  ADD KEY `idx_owner_member` (`owner_member_id`),
  ADD KEY `boat_icon_id` (`boat_icon_id`);

--
-- Indizes für die Tabelle `boat_damages`
--
ALTER TABLE `boat_damages`
  ADD PRIMARY KEY (`id`),
  ADD KEY `reporter_member_id` (`reporter_member_id`),
  ADD KEY `fixed_by_member_id` (`fixed_by_member_id`),
  ADD KEY `idx_boat` (`boat_id`),
  ADD KEY `idx_fixed` (`is_fixed`);

--
-- Indizes für die Tabelle `boat_icons`
--
ALTER TABLE `boat_icons`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_category` (`category`);

--
-- Indizes für die Tabelle `boat_reservations`
--
ALTER TABLE `boat_reservations`
  ADD PRIMARY KEY (`id`),
  ADD KEY `water_id` (`water_id`),
  ADD KEY `idx_boat` (`boat_id`),
  ADD KEY `idx_dates` (`reservation_start`,`reservation_end`),
  ADD KEY `idx_member` (`member_id`),
  ADD KEY `idx_type` (`reservation_type`),
  ADD KEY `idx_day_of_week` (`day_of_week`);

--
-- Indizes für die Tabelle `competition_results`
--
ALTER TABLE `competition_results`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_trip_result` (`trip_id`),
  ADD KEY `session_group_id` (`session_group_id`),
  ADD KEY `idx_placement` (`placement`),
  ADD KEY `idx_discipline` (`discipline`);

--
-- Indizes für die Tabelle `email_notifications`
--
ALTER TABLE `email_notifications`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_member_type_ref` (`member_id`,`type`,`reference_key`),
  ADD KEY `idx_status` (`status`);

--
-- Indizes für die Tabelle `guests`
--
ALTER TABLE `guests`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_normalized` (`normalized_name`),
  ADD KEY `idx_last_seen` (`last_seen`);

--
-- Indizes für die Tabelle `import_unmatched`
--
ALTER TABLE `import_unmatched`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_name` (`original_name`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `fk_unmatched_member` (`matched_member_id`);

--
-- Indizes für die Tabelle `import_unmatched_persons`
--
ALTER TABLE `import_unmatched_persons`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `raw_name` (`raw_name`),
  ADD KEY `matched_member_id` (`matched_member_id`),
  ADD KEY `idx_status` (`status`);

--
-- Indizes für die Tabelle `local_events`
--
ALTER TABLE `local_events`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_active` (`is_active`),
  ADD KEY `idx_recurring` (`is_recurring`,`recurrence_type`,`recurrence_day`);

--
-- Indizes für die Tabelle `members`
--
ALTER TABLE `members`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `membership_no` (`membership_no`),
  ADD KEY `idx_membership_no` (`membership_no`),
  ADD KEY `idx_name` (`last_name`,`first_name`),
  ADD KEY `idx_valid_until` (`valid_until`),
  ADD KEY `idx_hide_statistics` (`hide_statistics`),
  ADD KEY `idx_hide_statistics_locked` (`hide_statistics_locked`);

--
-- Indizes für die Tabelle `member_badges`
--
ALTER TABLE `member_badges`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_badge` (`member_id`,`badge_key`),
  ADD KEY `idx_member_id` (`member_id`),
  ADD KEY `idx_badge_key` (`badge_key`),
  ADD KEY `idx_unseen` (`member_id`,`seen`);

--
-- Indizes für die Tabelle `rfid_cards`
--
ALTER TABLE `rfid_cards`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_uid` (`uid`),
  ADD KEY `idx_member` (`member_id`),
  ADD KEY `boat_id` (`boat_id`);

--
-- Indizes für die Tabelle `routes`
--
ALTER TABLE `routes`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_route_desc` (`description`),
  ADD KEY `idx_water` (`water_id`);

--
-- Indizes für die Tabelle `schema_migrations`
--
ALTER TABLE `schema_migrations`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `dateiname` (`dateiname`);

--
-- Indizes für die Tabelle `session_groups`
--
ALTER TABLE `session_groups`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_dates` (`start_date`,`end_date`),
  ADD KEY `fk_sg_creator` (`created_by_member_id`),
  ADD KEY `fk_sg_initial_boat` (`initial_boat_id`),
  ADD KEY `idx_event_type` (`event_type`),
  ADD KEY `idx_sg_completed` (`is_completed`);

--
-- Indizes für die Tabelle `system_messages`
--
ALTER TABLE `system_messages`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `msg_key` (`msg_key`);

--
-- Indizes für die Tabelle `tracker`
--
ALTER TABLE `tracker`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nummer` (`nummer`),
  ADD UNIQUE KEY `uq_hwid` (`hwid`),
  ADD KEY `idx_status` (`status`,`aktiv`),
  ADD KEY `idx_last_seen` (`last_seen`);

--
-- Indizes für die Tabelle `tracker_nonces`
--
ALTER TABLE `tracker_nonces`
  ADD PRIMARY KEY (`tracker_id`,`nonce`),
  ADD KEY `ix_created` (`created_at`);

--
-- Indizes für die Tabelle `tracker_points`
--
ALTER TABLE `tracker_points`
  ADD PRIMARY KEY (`id`),
  ADD KEY `ix_session_ts` (`session_id`,`ts`);

--
-- Indizes für die Tabelle `tracker_sessions`
--
ALTER TABLE `tracker_sessions`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_trip` (`trip_id`),
  ADD KEY `ix_tracker_status` (`tracker_id`,`status`),
  ADD KEY `fk_ts_member` (`member_id`);

--
-- Indizes für die Tabelle `tracker_stats`
--
ALTER TABLE `tracker_stats`
  ADD PRIMARY KEY (`session_id`);

--
-- Indizes für die Tabelle `trailer_trips`
--
ALTER TABLE `trailer_trips`
  ADD PRIMARY KEY (`id`),
  ADD KEY `route_id` (`route_id`),
  ADD KEY `idx_boat` (`boat_id`),
  ADD KEY `idx_boat_name` (`boat_name`),
  ADD KEY `idx_dates` (`start_date`,`end_date`),
  ADD KEY `idx_completed` (`is_completed`),
  ADD KEY `idx_session_type` (`session_type`),
  ADD KEY `idx_session_group` (`session_group_id`),
  ADD KEY `idx_trip_group` (`trip_group_id`);

--
-- Indizes für die Tabelle `trailer_trip_crew`
--
ALTER TABLE `trailer_trip_crew`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_trip_seat` (`trip_id`,`seat_position`),
  ADD KEY `idx_trip` (`trip_id`),
  ADD KEY `idx_member` (`member_id`),
  ADD KEY `idx_ttc_guest` (`guest_id`);

--
-- Indizes für die Tabelle `trips`
--
ALTER TABLE `trips`
  ADD PRIMARY KEY (`id`),
  ADD KEY `route_id` (`route_id`),
  ADD KEY `idx_boat` (`boat_id`),
  ADD KEY `idx_boat_name` (`boat_name`),
  ADD KEY `idx_dates` (`start_date`,`end_date`),
  ADD KEY `idx_completed` (`is_completed`),
  ADD KEY `idx_session_type` (`session_type`),
  ADD KEY `idx_session_group` (`session_group_id`),
  ADD KEY `idx_trip_group` (`trip_group_id`);

--
-- Indizes für die Tabelle `trip_crew`
--
ALTER TABLE `trip_crew`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `unique_trip_seat` (`trip_id`,`seat_position`),
  ADD KEY `idx_trip` (`trip_id`),
  ADD KEY `idx_member` (`member_id`),
  ADD KEY `idx_tc_guest` (`guest_id`);

--
-- Indizes für die Tabelle `trip_groups`
--
ALTER TABLE `trip_groups`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_source` (`source_type`,`source_id`),
  ADD KEY `idx_completed` (`is_completed`);

--
-- Indizes für die Tabelle `waters`
--
ALTER TABLE `waters`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `name` (`name`);

--
-- Indizes für die Tabelle `weather_data`
--
ALTER TABLE `weather_data`
  ADD PRIMARY KEY (`id`),
  ADD KEY `type` (`type`,`fetched_at`);

--
-- Indizes für die Tabelle `work_hours`
--
ALTER TABLE `work_hours`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_member_date` (`member_id`,`work_date`),
  ADD KEY `idx_work_date` (`work_date`),
  ADD KEY `idx_created_by` (`created_by`);

--
-- AUTO_INCREMENT für exportierte Tabellen
--

--
-- AUTO_INCREMENT für Tabelle `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `boats`
--
ALTER TABLE `boats`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `boat_damages`
--
ALTER TABLE `boat_damages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `boat_icons`
--
ALTER TABLE `boat_icons`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `boat_reservations`
--
ALTER TABLE `boat_reservations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `competition_results`
--
ALTER TABLE `competition_results`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `email_notifications`
--
ALTER TABLE `email_notifications`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `guests`
--
ALTER TABLE `guests`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `import_unmatched`
--
ALTER TABLE `import_unmatched`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `import_unmatched_persons`
--
ALTER TABLE `import_unmatched_persons`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `local_events`
--
ALTER TABLE `local_events`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `members`
--
ALTER TABLE `members`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `member_badges`
--
ALTER TABLE `member_badges`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `rfid_cards`
--
ALTER TABLE `rfid_cards`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `routes`
--
ALTER TABLE `routes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `schema_migrations`
--
ALTER TABLE `schema_migrations`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `session_groups`
--
ALTER TABLE `session_groups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `system_messages`
--
ALTER TABLE `system_messages`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `tracker`
--
ALTER TABLE `tracker`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `tracker_points`
--
ALTER TABLE `tracker_points`
  MODIFY `id` bigint(20) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `tracker_sessions`
--
ALTER TABLE `tracker_sessions`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `trailer_trips`
--
ALTER TABLE `trailer_trips`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `trailer_trip_crew`
--
ALTER TABLE `trailer_trip_crew`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `trips`
--
ALTER TABLE `trips`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `trip_crew`
--
ALTER TABLE `trip_crew`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `trip_groups`
--
ALTER TABLE `trip_groups`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `waters`
--
ALTER TABLE `waters`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `weather_data`
--
ALTER TABLE `weather_data`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT für Tabelle `work_hours`
--
ALTER TABLE `work_hours`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- Constraints der exportierten Tabellen
--

--
-- Constraints der Tabelle `boats`
--
ALTER TABLE `boats`
  ADD CONSTRAINT `boats_ibfk_1` FOREIGN KEY (`default_crew_1`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `boats_ibfk_2` FOREIGN KEY (`default_crew_2`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `boats_ibfk_3` FOREIGN KEY (`boat_icon_id`) REFERENCES `boat_icons` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `boat_damages`
--
ALTER TABLE `boat_damages`
  ADD CONSTRAINT `boat_damages_ibfk_1` FOREIGN KEY (`boat_id`) REFERENCES `boats` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `boat_damages_ibfk_2` FOREIGN KEY (`reporter_member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `boat_damages_ibfk_3` FOREIGN KEY (`fixed_by_member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `boat_reservations`
--
ALTER TABLE `boat_reservations`
  ADD CONSTRAINT `boat_reservations_ibfk_1` FOREIGN KEY (`boat_id`) REFERENCES `boats` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `boat_reservations_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `boat_reservations_ibfk_3` FOREIGN KEY (`water_id`) REFERENCES `waters` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `competition_results`
--
ALTER TABLE `competition_results`
  ADD CONSTRAINT `competition_results_ibfk_1` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `competition_results_ibfk_2` FOREIGN KEY (`session_group_id`) REFERENCES `session_groups` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `email_notifications`
--
ALTER TABLE `email_notifications`
  ADD CONSTRAINT `email_notifications_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `import_unmatched`
--
ALTER TABLE `import_unmatched`
  ADD CONSTRAINT `fk_unmatched_member` FOREIGN KEY (`matched_member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `import_unmatched_persons`
--
ALTER TABLE `import_unmatched_persons`
  ADD CONSTRAINT `import_unmatched_persons_ibfk_1` FOREIGN KEY (`matched_member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `rfid_cards`
--
ALTER TABLE `rfid_cards`
  ADD CONSTRAINT `rfid_cards_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `rfid_cards_ibfk_2` FOREIGN KEY (`boat_id`) REFERENCES `boats` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `routes`
--
ALTER TABLE `routes`
  ADD CONSTRAINT `routes_ibfk_1` FOREIGN KEY (`water_id`) REFERENCES `waters` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `session_groups`
--
ALTER TABLE `session_groups`
  ADD CONSTRAINT `fk_sg_creator` FOREIGN KEY (`created_by_member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_sg_initial_boat` FOREIGN KEY (`initial_boat_id`) REFERENCES `boats` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `tracker_points`
--
ALTER TABLE `tracker_points`
  ADD CONSTRAINT `fk_tp_session` FOREIGN KEY (`session_id`) REFERENCES `tracker_sessions` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `tracker_sessions`
--
ALTER TABLE `tracker_sessions`
  ADD CONSTRAINT `fk_ts_member` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`),
  ADD CONSTRAINT `fk_ts_tracker` FOREIGN KEY (`tracker_id`) REFERENCES `tracker` (`id`),
  ADD CONSTRAINT `fk_ts_trip` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `tracker_stats`
--
ALTER TABLE `tracker_stats`
  ADD CONSTRAINT `fk_stats_session` FOREIGN KEY (`session_id`) REFERENCES `tracker_sessions` (`id`) ON DELETE CASCADE;

--
-- Constraints der Tabelle `trailer_trips`
--
ALTER TABLE `trailer_trips`
  ADD CONSTRAINT `trailer_trips_ibfk_1` FOREIGN KEY (`boat_id`) REFERENCES `boats` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trailer_trips_ibfk_2` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trailer_trips_ibfk_3` FOREIGN KEY (`session_group_id`) REFERENCES `session_groups` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trailer_trips_ibfk_4` FOREIGN KEY (`trip_group_id`) REFERENCES `trip_groups` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `trailer_trip_crew`
--
ALTER TABLE `trailer_trip_crew`
  ADD CONSTRAINT `fk_ttc_guest` FOREIGN KEY (`guest_id`) REFERENCES `guests` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trailer_trip_crew_ibfk_1` FOREIGN KEY (`trip_id`) REFERENCES `trailer_trips` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `trailer_trip_crew_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `trips`
--
ALTER TABLE `trips`
  ADD CONSTRAINT `trips_ibfk_1` FOREIGN KEY (`boat_id`) REFERENCES `boats` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trips_ibfk_2` FOREIGN KEY (`route_id`) REFERENCES `routes` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trips_ibfk_3` FOREIGN KEY (`session_group_id`) REFERENCES `session_groups` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trips_ibfk_4` FOREIGN KEY (`trip_group_id`) REFERENCES `trip_groups` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `trip_crew`
--
ALTER TABLE `trip_crew`
  ADD CONSTRAINT `fk_tc_guest` FOREIGN KEY (`guest_id`) REFERENCES `guests` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `trip_crew_ibfk_1` FOREIGN KEY (`trip_id`) REFERENCES `trips` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `trip_crew_ibfk_2` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE SET NULL;

--
-- Constraints der Tabelle `work_hours`
--
ALTER TABLE `work_hours`
  ADD CONSTRAINT `work_hours_ibfk_1` FOREIGN KEY (`member_id`) REFERENCES `members` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;

-- ── Migration 2026-10_app_extension ──
-- ============================================================
-- Migration: Erweiterung für Vereins-App (Schaden-Kategorie/Foto,
--            Fremdboot-Angaben, Reservierungs-Index)
-- Datum: 2026-10
-- ============================================================

-- Schadensmeldung: betroffenes Bauteil (getrennt von der Nutzbarkeit in damage_type)
-- und optionales Foto (Pfad relativ zum Webroot, z.B. uploads/damages/12_ab12cd.jpg)
ALTER TABLE boat_damages
    ADD COLUMN damage_category ENUM('Rumpf','Cockpit','Sitz','Steuer','Paddel','Sonstiges') NULL
        COMMENT 'Betroffenes Bauteil' AFTER damage_type,
    ADD COLUMN photo_path VARCHAR(500) NULL COMMENT 'Foto der Schadensmeldung' AFTER damage_description;

-- Fremdboot (geliehen/Gast): Bootstyp und Sitzplätze, wenn kein boat_id gesetzt ist
ALTER TABLE trips
    ADD COLUMN boat_type_custom VARCHAR(50) NULL COMMENT 'Bootstyp bei Fremdboot' AFTER boat_name,
    ADD COLUMN boat_seats_custom TINYINT NULL COMMENT 'Sitzplätze bei Fremdboot' AFTER boat_type_custom;

-- Schnelle Überschneidungsprüfung bei Reservierungen
ALTER TABLE boat_reservations
    ADD INDEX idx_boat_interval (boat_id, reservation_start, reservation_end);

-- ============================================================
-- Standard-Daten (Konfiguration, keine Personendaten)
-- ============================================================
INSERT INTO badge_config (badge_key, scope, enabled) VALUES
    ('competition_first',  'lifetime', 1),
    ('competition_podium', 'season',   1),
    ('competition_winner', 'lifetime', 1),
    ('longtrip_first',     'lifetime', 1),
    ('longtrip_century',   'lifetime', 1)
ON DUPLICATE KEY UPDATE enabled = VALUES(enabled);

INSERT INTO app_config (k, v) VALUES
    ('geofence_lat',                '47.715694'),
    ('geofence_lon',                '8.963472'),
    ('geofence_radius_m',           '50'),
    ('tracker_min_battery_pct',     '30'),
    ('tracker_heartbeat_timeout_s', '600')
ON DUPLICATE KEY UPDATE v = VALUES(v);

INSERT INTO app_config (k, v) VALUES
    ('enrollment_secret', SHA2(CONCAT(UUID(), RAND()), 256))
ON DUPLICATE KEY UPDATE v = v;

COMMIT;
