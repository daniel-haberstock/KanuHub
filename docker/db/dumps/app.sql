/*M!999999\- enable the sandbox mode */ 
-- MariaDB dump 10.19  Distrib 10.11.18-MariaDB, for debian-linux-gnu (x86_64)
--
-- Host: localhost    Database: kanuhub_app
-- ------------------------------------------------------
-- Server version	10.11.18-MariaDB-ubu2204

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `abstimmung_beitraege`
--

DROP TABLE IF EXISTS `abstimmung_beitraege`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `abstimmung_beitraege` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `abstimmung_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `datei_id` int(11) NOT NULL,
  `titel` varchar(150) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_abst_user` (`abstimmung_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `abstimmung_beitraege`
--

LOCK TABLES `abstimmung_beitraege` WRITE;
/*!40000 ALTER TABLE `abstimmung_beitraege` DISABLE KEYS */;
/*!40000 ALTER TABLE `abstimmung_beitraege` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `abstimmung_optionen`
--

DROP TABLE IF EXISTS `abstimmung_optionen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `abstimmung_optionen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `abstimmung_id` int(11) NOT NULL,
  `text` varchar(255) NOT NULL,
  `sort` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_abst` (`abstimmung_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `abstimmung_optionen`
--

LOCK TABLES `abstimmung_optionen` WRITE;
/*!40000 ALTER TABLE `abstimmung_optionen` DISABLE KEYS */;
/*!40000 ALTER TABLE `abstimmung_optionen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `abstimmung_stimmen`
--

DROP TABLE IF EXISTS `abstimmung_stimmen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `abstimmung_stimmen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `abstimmung_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `option_id` int(11) DEFAULT NULL,
  `beitrag_id` int(11) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_abst_user` (`abstimmung_id`,`user_id`),
  KEY `idx_option` (`option_id`),
  KEY `idx_beitrag` (`beitrag_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `abstimmung_stimmen`
--

LOCK TABLES `abstimmung_stimmen` WRITE;
/*!40000 ALTER TABLE `abstimmung_stimmen` DISABLE KEYS */;
/*!40000 ALTER TABLE `abstimmung_stimmen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `abstimmungen`
--

DROP TABLE IF EXISTS `abstimmungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `abstimmungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `typ` enum('frage','foto') NOT NULL DEFAULT 'frage',
  `titel` varchar(255) NOT NULL,
  `erklaerung` text DEFAULT NULL,
  `start_at` datetime NOT NULL,
  `abstimmung_ab` datetime DEFAULT NULL,
  `ende_at` datetime NOT NULL,
  `mehrfach` tinyint(1) NOT NULL DEFAULT 0,
  `max_stimmen` int(11) NOT NULL DEFAULT 1,
  `aenderbar` tinyint(1) NOT NULL DEFAULT 1,
  `zwischenergebnis` tinyint(1) NOT NULL DEFAULT 0,
  `ergebnis_anzeigen` tinyint(1) NOT NULL DEFAULT 1,
  `oeffentlich` tinyint(1) NOT NULL DEFAULT 0,
  `fotograf_sichtbar` tinyint(1) NOT NULL DEFAULT 0,
  `gruppe_id` int(11) DEFAULT NULL,
  `push` tinyint(1) NOT NULL DEFAULT 1,
  `medien_ordner_id` int(11) DEFAULT NULL,
  `erstellt_von` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  `push_start` tinyint(1) NOT NULL DEFAULT 0,
  `push_abstimmung` tinyint(1) NOT NULL DEFAULT 0,
  `push_erinnerung` tinyint(1) NOT NULL DEFAULT 0,
  `push_ergebnis` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_zeit` (`start_at`,`ende_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `abstimmungen`
--

LOCK TABLES `abstimmungen` WRITE;
/*!40000 ALTER TABLE `abstimmungen` DISABLE KEYS */;
/*!40000 ALTER TABLE `abstimmungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `app_settings`
--

DROP TABLE IF EXISTS `app_settings`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `app_settings` (
  `setting_key` varchar(80) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `app_settings`
--

LOCK TABLES `app_settings` WRITE;
/*!40000 ALTER TABLE `app_settings` DISABLE KEYS */;
INSERT INTO `app_settings` VALUES
('arbeitsstunden_satz_euro','15','2026-11-30 21:17:46'),
('arbeitsstunden_soll_jahr','10','2026-11-30 21:17:46'),
('module_arbeitsstunden_aktiv','1','2026-11-30 21:17:46'),
('module_challenge_aktiv','1','2026-11-30 21:17:47'),
('sos_empfaenger_user_ids','','2026-11-30 21:17:46'),
('sos_enabled','1','2026-11-30 21:17:48'),
('vv_konto_bic','SOLADES1SNG','2026-11-30 22:19:52'),
('vv_konto_iban','DE68692500350003018215','2026-11-30 22:19:52');
/*!40000 ALTER TABLE `app_settings` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `audit_log`
--

DROP TABLE IF EXISTS `audit_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `audit_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `erstellt_am` datetime NOT NULL DEFAULT current_timestamp(),
  `actor_user_id` int(11) DEFAULT NULL,
  `actor_name` varchar(120) DEFAULT NULL,
  `actor_ip` varchar(45) DEFAULT NULL,
  `aktion` varchar(80) NOT NULL,
  `zielobjekt` varchar(80) DEFAULT NULL,
  `ziel_id` varchar(64) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_audit_actor` (`actor_user_id`,`erstellt_am`),
  KEY `idx_audit_aktion` (`aktion`,`erstellt_am`),
  KEY `idx_audit_ziel` (`zielobjekt`,`ziel_id`),
  KEY `idx_audit_zeit` (`erstellt_am`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `audit_log`
--

LOCK TABLES `audit_log` WRITE;
/*!40000 ALTER TABLE `audit_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `audit_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `badge_push_versendet`
--

DROP TABLE IF EXISTS `badge_push_versendet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `badge_push_versendet` (
  `user_id` int(11) NOT NULL,
  `badge_key` varchar(100) NOT NULL,
  `gesendet_am` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`badge_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `badge_push_versendet`
--

LOCK TABLES `badge_push_versendet` WRITE;
/*!40000 ALTER TABLE `badge_push_versendet` DISABLE KEYS */;
/*!40000 ALTER TABLE `badge_push_versendet` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bekannte_nutzer`
--

DROP TABLE IF EXISTS `bekannte_nutzer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `bekannte_nutzer` (
  `user_id` int(11) NOT NULL,
  `name` varchar(200) NOT NULL,
  `email` varchar(255) DEFAULT NULL,
  `email_sichtbar` tinyint(1) NOT NULL DEFAULT 0,
  `email_zielgruppe` enum('privat','vorstand','mitglieder') NOT NULL DEFAULT 'privat',
  `membership_no` varchar(40) DEFAULT NULL,
  `telefon` varchar(50) DEFAULT NULL,
  `telefon_sichtbar` tinyint(1) NOT NULL DEFAULT 0,
  `telefon_zielgruppe` enum('privat','vorstand','mitglieder') NOT NULL DEFAULT 'privat',
  `sichtbar` tinyint(1) NOT NULL DEFAULT 0,
  `hat_ausgeblendet` tinyint(1) NOT NULL DEFAULT 0,
  `termin_erinnerung` tinyint(1) NOT NULL DEFAULT 1,
  `news_benachrichtigung` tinyint(1) NOT NULL DEFAULT 1,
  `nach_fahrt_push` tinyint(1) NOT NULL DEFAULT 1,
  `hide_statistics` tinyint(1) DEFAULT NULL,
  `hide_statistics_locked` tinyint(1) NOT NULL DEFAULT 0,
  `hide_statistics_returned_visible` tinyint(1) NOT NULL DEFAULT 0,
  `rolle` enum('mitglied','vorstand') DEFAULT 'mitglied',
  `status` varchar(40) DEFAULT NULL,
  `aktiv` tinyint(1) NOT NULL DEFAULT 1,
  `letzter_login` datetime DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `app_version` varchar(20) DEFAULT NULL COMMENT 'Letzte gemeldete App-Version (X-App-Version Header beim Login)',
  `geburtstag` date DEFAULT NULL,
  `geburtstag_zeigen` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`),
  KEY `idx_membership_no` (`membership_no`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bekannte_nutzer`
--

LOCK TABLES `bekannte_nutzer` WRITE;
/*!40000 ALTER TABLE `bekannte_nutzer` DISABLE KEYS */;
INSERT INTO `bekannte_nutzer` VALUES
(1,'Anna Vorstand','anna.vorstand@kanuhub.test',1,'privat','1001','0151 615 0658',0,'vorstand',1,0,1,1,1,0,0,0,'vorstand','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1962-06-12',0),
(2,'Bernd Kassier','bernd.kassier@kanuhub.test',1,'privat','1002','0151 941 6169',0,'vorstand',0,0,1,1,1,0,0,0,'vorstand','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'2000-09-22',0),
(3,'Clara Sportwart','clara.sportwart@kanuhub.test',0,'privat','1003','0151 966 0518',0,'mitglieder',1,0,1,1,1,NULL,0,0,'vorstand','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1979-05-28',0),
(4,'Konstantin Müller','konstantin.mueller@kanuhub.test',0,'mitglieder','1004','0151 412 1909',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1980-12-17',1),
(5,'Marie Riedlinger','marie.riedlinger@kanuhub.test',0,'mitglieder','1005','0151 628 9266',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1973-03-10',0),
(6,'David Berger','david.berger@kanuhub.test',1,'privat','1006','0151 593 1971',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1971-01-04',1),
(7,'Ronja Scholz','ronja.scholz@kanuhub.test',1,'vorstand','1007','0151 461 3588',1,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2008-12-16',0),
(8,'Stefan Frank','stefan.frank@kanuhub.test',1,'mitglieder','1008','0151 713 1649',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1974-02-18',0),
(9,'Nina Dietrich','nina.dietrich@kanuhub.test',0,'vorstand','1009','0151 700 2555',1,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1990-12-01',1),
(10,'Konstantin Werner','konstantin.werner@kanuhub.test',0,'mitglieder','1010','0151 628 0081',1,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1950-02-13',1),
(11,'Lea Hofmann','lea.hofmann@kanuhub.test',1,'vorstand','1011','0151 696 7504',1,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1991-06-28',1),
(12,'Noah Huber','noah.huber@kanuhub.test',0,'privat','1012','0151 919 9518',0,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1993-10-02',0),
(13,'Paula Vogel','paula.vogel@kanuhub.test',1,'mitglieder','1013','0151 589 3805',0,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1967-03-24',1),
(14,'Ralf Berger','ralf.berger@kanuhub.test',1,'mitglieder','1014','0151 288 6887',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1964-10-04',0),
(15,'Marie Neumann','marie.neumann@kanuhub.test',0,'mitglieder','1015','0151 161 9723',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1998-07-24',1),
(16,'Paul Brandt','paul.brandt@kanuhub.test',1,'vorstand','1016','0151 594 2697',0,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2014-07-20',1),
(17,'Frieda Köhler','frieda.koehler@kanuhub.test',0,'mitglieder','1017','0151 585 2652',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1953-12-07',1),
(18,'Florian Albrecht','florian.albrecht@kanuhub.test',0,'vorstand','1018','0151 765 0555',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1952-12-23',1),
(19,'Franziska Zimmermann','franziska.zimmermann@kanuhub.test',0,'mitglieder','1019','0151 624 4792',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1955-09-12',1),
(20,'Simon Schmidt','simon.schmidt@kanuhub.test',1,'vorstand','1020','0151 978 1942',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1967-03-10',1),
(21,'Mia Schwarz','mia.schwarz@kanuhub.test',0,'privat','1021','0151 593 7897',1,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1967-03-18',0),
(22,'Emil Schmidt','emil.schmidt@kanuhub.test',0,'mitglieder','1022','0151 351 0873',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1981-11-16',0),
(23,'Andrea Lang','andrea.lang@kanuhub.test',1,'mitglieder','1023','0151 418 4081',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1975-01-28',1),
(24,'Emil Becker','emil.becker@kanuhub.test',0,'mitglieder','1024','0151 786 6886',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1974-07-13',1),
(25,'Sarah Frank','sarah.frank@kanuhub.test',0,'vorstand','1025','0151 591 4677',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1957-01-18',1),
(26,'Jürgen Hartmann','juergen.hartmann@kanuhub.test',0,'privat','1026','0151 963 5401',0,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1989-12-19',0),
(27,'Sabine Pfeiffer','sabine.pfeiffer@kanuhub.test',0,'privat','1027','0151 795 7974',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1995-04-07',0),
(28,'Philipp Schmidt','philipp.schmidt@kanuhub.test',1,'mitglieder','1028','0151 126 4869',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1961-06-16',1),
(29,'Johanna Dietrich','johanna.dietrich@kanuhub.test',0,'vorstand','1029','0151 560 3220',1,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1980-10-03',1),
(30,'Moritz Riedlinger','moritz.riedlinger@kanuhub.test',0,'mitglieder','1030','0151 332 7244',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1963-12-09',0),
(31,'Johanna Wolf','johanna.wolf@kanuhub.test',1,'vorstand','1031','0151 844 6705',0,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1998-11-14',0),
(32,'Felix Wagner','felix.wagner@kanuhub.test',1,'vorstand','1032','0151 440 4071',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1951-12-07',1),
(33,'Mia Roth','mia.roth@kanuhub.test',1,'vorstand','1033','0151 179 3847',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1961-06-12',1),
(34,'Lukas Wehrle','lukas.wehrle@kanuhub.test',0,'mitglieder','1034','0151 750 3868',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1965-08-17',1),
(35,'Elke Dietrich','elke.dietrich@kanuhub.test',0,'privat','1035','0151 102 4238',0,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1989-10-10',0),
(36,'Peter Fuchs','peter.fuchs@kanuhub.test',0,'vorstand','1036','0151 950 0502',0,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1985-03-06',0),
(37,'Petra Fuchs','petra.fuchs@kanuhub.test',0,'mitglieder','1037','0151 729 3297',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1971-09-13',0),
(38,'Philipp Hofmann','philipp.hofmann@kanuhub.test',1,'mitglieder','1038','0151 337 9271',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Gastmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2002-11-25',1),
(39,'Lea Schwarz','lea.schwarz@kanuhub.test',0,'privat','1039','0151 777 5627',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1971-07-26',0),
(40,'Moritz Eberle','moritz.eberle@kanuhub.test',0,'privat','1040','0151 566 5683',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Ehrenmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'1997-02-14',1),
(41,'Frieda Berger','frieda.berger@kanuhub.test',1,'mitglieder','1041','0151 132 0055',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2012-06-16',1),
(42,'Peter Wolf','peter.wolf@kanuhub.test',1,'privat','1042','0151 733 7949',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1981-02-13',1),
(43,'Katharina Brandt','katharina.brandt@kanuhub.test',0,'mitglieder','1043','0151 629 8783',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1998-02-14',1),
(44,'Paul Hofmann','paul.hofmann@kanuhub.test',1,'mitglieder','1044','0151 260 4443',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2011-07-01',0),
(45,'Mia Schulz','mia.schulz@kanuhub.test',0,'vorstand','1045','0151 928 3057',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2009-02-09',0),
(46,'Konstantin Lang','konstantin.lang@kanuhub.test',0,'mitglieder','1046','0151 838 3530',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1963-03-22',0),
(47,'Katharina Klein','katharina.klein@kanuhub.test',0,'privat','1047','0151 308 8122',0,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1989-10-25',1),
(48,'Emil Hartmann','emil.hartmann@kanuhub.test',1,'mitglieder','1048','0151 673 7821',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Gastmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'1994-09-07',0),
(49,'Theresa Schröder','theresa.schroeder@kanuhub.test',0,'privat','1049','0151 440 2962',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1971-05-14',0),
(50,'Emil Krause','emil.krause@kanuhub.test',1,'vorstand','1050','0151 662 6412',1,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2010-07-19',1),
(51,'Anna Weiß','anna.weiss@kanuhub.test',1,'vorstand','1051','0151 563 9665',0,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1963-07-15',0),
(52,'Noah Kaiser','noah.kaiser@kanuhub.test',0,'privat','1052','0151 379 1822',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2009-09-17',0),
(53,'Lea Brandt','lea.brandt@kanuhub.test',1,'mitglieder','1053','0151 925 5638',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1994-10-20',1),
(54,'Andreas Schmidt','andreas.schmidt@kanuhub.test',0,'privat','1054','0151 215 5954',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1983-12-26',0),
(55,'Mia Gnädinger','mia.gnaedinger@kanuhub.test',0,'vorstand','1055','0151 750 2327',1,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2012-09-28',1),
(56,'Florian Eberle','florian.eberle@kanuhub.test',1,'privat','1056','0151 749 9796',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1956-02-10',1),
(57,'Sabine Koch','sabine.koch@kanuhub.test',0,'vorstand','1057','0151 498 0265',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1958-01-21',1),
(58,'Andreas Störk','andreas.stoerk@kanuhub.test',1,'vorstand','1058','0151 128 9374',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1983-06-28',1),
(59,'Lea Berger','lea.berger@kanuhub.test',0,'mitglieder','1059','0151 208 8168',0,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1990-01-15',1),
(60,'David Lang','david.lang@kanuhub.test',1,'mitglieder','1060','0151 806 3667',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1979-08-19',0),
(61,'Andrea Wagner','andrea.wagner@kanuhub.test',1,'privat','1061','0151 690 3498',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1993-01-09',1),
(62,'Jonas Baumann','jonas.baumann@kanuhub.test',1,'mitglieder','1062','0151 579 2097',0,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1988-07-27',1),
(63,'Frieda Wolf','frieda.wolf@kanuhub.test',0,'privat','1063','0151 172 0616',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2008-11-23',0),
(64,'Jan Schmidt','jan.schmidt@kanuhub.test',0,'privat','1064','0151 551 2542',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1976-10-15',1),
(65,'Ronja Klein','ronja.klein@kanuhub.test',1,'privat','1065','0151 500 9942',1,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1974-01-09',1),
(66,'Uwe Maier','uwe.maier@kanuhub.test',1,'mitglieder','1066','0151 448 4344',1,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1996-06-12',0),
(67,'Mia Vogel','mia.vogel@kanuhub.test',1,'mitglieder','1067','0151 178 1218',1,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2010-06-27',0),
(68,'Anton Keller','anton.keller@kanuhub.test',0,'vorstand','1068','0151 260 1291',1,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2010-07-08',1),
(69,'Paula Schwarz','paula.schwarz@kanuhub.test',0,'privat','1069','0151 798 7308',0,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2011-05-07',0),
(70,'David Weiß','david.weiss@kanuhub.test',1,'mitglieder','1070','0151 261 9839',1,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1955-06-15',0),
(71,'Monika Störk','monika.stoerk@kanuhub.test',1,'mitglieder','1071','0151 367 9217',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1954-03-20',1),
(72,'Simon Becker','simon.becker@kanuhub.test',0,'vorstand','1072','0151 453 6132',1,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Ehrenmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'1955-11-03',0),
(73,'Birgit Bühler','birgit.buehler@kanuhub.test',0,'privat','1073','0151 654 3784',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1969-02-06',1),
(74,'Markus Fuchs','markus.fuchs@kanuhub.test',0,'mitglieder','1074','0151 904 7945',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1954-08-17',0),
(75,'Ida Albrecht','ida.albrecht@kanuhub.test',0,'vorstand','1075','0151 533 7982',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1978-05-06',1),
(76,'Oskar Weber','oskar.weber@kanuhub.test',0,'mitglieder','1076','0151 592 6739',1,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2011-01-01',0),
(77,'Laura Schwarz','laura.schwarz@kanuhub.test',0,'mitglieder','1077','0151 499 7075',1,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1963-06-02',1),
(78,'Uwe Schneider','uwe.schneider@kanuhub.test',1,'mitglieder','1078','0151 723 2268',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1974-05-06',0),
(79,'Lisa Berger','lisa.berger@kanuhub.test',1,'mitglieder','1079','0151 527 7355',1,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1964-06-10',1),
(80,'Paul Wagner','paul.wagner@kanuhub.test',1,'mitglieder','1080','0151 599 3245',0,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1998-10-26',0),
(81,'Vera Neumann','vera.neumann@kanuhub.test',0,'privat','1081','0151 931 6374',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Ehrenmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'1990-02-02',1),
(82,'Oskar Albrecht','oskar.albrecht@kanuhub.test',0,'vorstand','1082','0151 804 9063',0,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2013-05-28',1),
(83,'Kerstin Bühler','kerstin.buehler@kanuhub.test',1,'vorstand','1083','0151 895 8865',0,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1956-03-11',1),
(84,'Michael Weber','michael.weber@kanuhub.test',1,'mitglieder','1084','0151 639 9585',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'2001-03-13',0),
(85,'Lea Schulz','lea.schulz@kanuhub.test',0,'mitglieder','1085','0151 254 8569',0,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1951-11-02',1),
(86,'Peter Klein','peter.klein@kanuhub.test',0,'vorstand','1086','0151 604 0436',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1954-05-09',0),
(87,'Vera Lang','vera.lang@kanuhub.test',0,'mitglieder','1087','0151 669 4541',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1953-08-07',1),
(88,'Ralf Berger','ralf.berger2@kanuhub.test',1,'privat','1088','0151 853 7846',0,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1992-12-18',1),
(89,'Theresa Vogel','theresa.vogel@kanuhub.test',1,'mitglieder','1089','0151 969 6963',0,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1964-11-08',0),
(90,'Thomas Graf','thomas.graf@kanuhub.test',0,'mitglieder','1090','0151 753 3003',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1999-10-11',0),
(91,'Theresa Gnädinger','theresa.gnaedinger@kanuhub.test',0,'mitglieder','1091','0151 844 6093',0,'privat',0,0,1,1,1,NULL,0,0,'mitglied','Gastmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'1956-11-27',1),
(92,'Konstantin Dietrich','konstantin.dietrich@kanuhub.test',0,'mitglieder','1092','0151 825 2769',1,'vorstand',0,0,1,1,1,NULL,0,0,'mitglied','Passiv',1,NULL,'2026-12-01 11:21:23',NULL,'1978-08-10',1),
(93,'Julia Weiß','julia.weiss@kanuhub.test',0,'privat','1093','0151 329 0598',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Gastmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'1956-03-24',0),
(94,'Oskar Kaiser','oskar.kaiser@kanuhub.test',0,'privat','1094','0151 368 4174',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Jugendmitglied',1,NULL,'2026-12-01 11:21:23',NULL,'2008-10-20',1),
(95,'Lisa Zimmermann','lisa.zimmermann@kanuhub.test',0,'mitglieder','1095','0151 815 0715',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1968-08-05',1),
(96,'Emil Kaiser','emil.kaiser@kanuhub.test',0,'privat','1096','0151 477 5903',0,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1954-09-13',1),
(97,'Ida Baumann','ida.baumann@kanuhub.test',1,'mitglieder','1097','0151 347 7558',1,'mitglieder',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1950-04-16',1),
(98,'Klaus Kühn','klaus.kuehn@kanuhub.test',1,'mitglieder','1098','0151 713 5571',0,'mitglieder',0,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1981-06-14',0),
(99,'Kerstin Fuchs','kerstin.fuchs@kanuhub.test',1,'privat','1099','0151 762 3071',0,'privat',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1952-02-05',0),
(100,'Klaus Werner','klaus.werner@kanuhub.test',1,'privat','1100','0151 874 1195',1,'vorstand',1,0,1,1,1,NULL,0,0,'mitglied','Aktiv',1,NULL,'2026-12-01 11:21:23',NULL,'1987-01-14',0);
/*!40000 ALTER TABLE `bekannte_nutzer` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `bekannte_nutzer_gruppen`
--

DROP TABLE IF EXISTS `bekannte_nutzer_gruppen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `bekannte_nutzer_gruppen` (
  `user_id` int(11) NOT NULL,
  `gruppe_id` int(11) NOT NULL,
  `gruppe_name` varchar(100) NOT NULL,
  PRIMARY KEY (`user_id`,`gruppe_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_gruppe` (`gruppe_id`),
  KEY `idx_gruppe_name` (`gruppe_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `bekannte_nutzer_gruppen`
--

LOCK TABLES `bekannte_nutzer_gruppen` WRITE;
/*!40000 ALTER TABLE `bekannte_nutzer_gruppen` DISABLE KEYS */;
INSERT INTO `bekannte_nutzer_gruppen` VALUES
(7,2,'Jugendtraining'),
(16,2,'Jugendtraining'),
(41,2,'Jugendtraining'),
(44,2,'Jugendtraining'),
(45,2,'Jugendtraining'),
(50,2,'Jugendtraining'),
(52,2,'Jugendtraining'),
(55,2,'Jugendtraining'),
(63,2,'Jugendtraining'),
(67,2,'Jugendtraining'),
(68,2,'Jugendtraining'),
(69,2,'Jugendtraining'),
(76,2,'Jugendtraining'),
(82,2,'Jugendtraining'),
(94,2,'Jugendtraining'),
(1,6,'Mitglieder'),
(2,6,'Mitglieder'),
(3,6,'Mitglieder'),
(4,6,'Mitglieder'),
(5,6,'Mitglieder'),
(6,6,'Mitglieder'),
(7,6,'Mitglieder'),
(8,6,'Mitglieder'),
(9,6,'Mitglieder'),
(10,6,'Mitglieder'),
(11,6,'Mitglieder'),
(12,6,'Mitglieder'),
(13,6,'Mitglieder'),
(14,6,'Mitglieder'),
(15,6,'Mitglieder'),
(16,6,'Mitglieder'),
(17,6,'Mitglieder'),
(18,6,'Mitglieder'),
(19,6,'Mitglieder'),
(20,6,'Mitglieder'),
(21,6,'Mitglieder'),
(22,6,'Mitglieder'),
(23,6,'Mitglieder'),
(24,6,'Mitglieder'),
(25,6,'Mitglieder'),
(26,6,'Mitglieder'),
(27,6,'Mitglieder'),
(28,6,'Mitglieder'),
(29,6,'Mitglieder'),
(30,6,'Mitglieder'),
(31,6,'Mitglieder'),
(32,6,'Mitglieder'),
(33,6,'Mitglieder'),
(34,6,'Mitglieder'),
(35,6,'Mitglieder'),
(36,6,'Mitglieder'),
(37,6,'Mitglieder'),
(38,6,'Mitglieder'),
(39,6,'Mitglieder'),
(40,6,'Mitglieder'),
(41,6,'Mitglieder'),
(42,6,'Mitglieder'),
(43,6,'Mitglieder'),
(44,6,'Mitglieder'),
(45,6,'Mitglieder'),
(46,6,'Mitglieder'),
(47,6,'Mitglieder'),
(48,6,'Mitglieder'),
(49,6,'Mitglieder'),
(50,6,'Mitglieder'),
(51,6,'Mitglieder'),
(52,6,'Mitglieder'),
(53,6,'Mitglieder'),
(54,6,'Mitglieder'),
(55,6,'Mitglieder'),
(56,6,'Mitglieder'),
(57,6,'Mitglieder'),
(58,6,'Mitglieder'),
(59,6,'Mitglieder'),
(60,6,'Mitglieder'),
(61,6,'Mitglieder'),
(62,6,'Mitglieder'),
(63,6,'Mitglieder'),
(64,6,'Mitglieder'),
(65,6,'Mitglieder'),
(66,6,'Mitglieder'),
(67,6,'Mitglieder'),
(68,6,'Mitglieder'),
(69,6,'Mitglieder'),
(70,6,'Mitglieder'),
(71,6,'Mitglieder'),
(72,6,'Mitglieder'),
(73,6,'Mitglieder'),
(74,6,'Mitglieder'),
(75,6,'Mitglieder'),
(76,6,'Mitglieder'),
(77,6,'Mitglieder'),
(78,6,'Mitglieder'),
(79,6,'Mitglieder'),
(80,6,'Mitglieder'),
(81,6,'Mitglieder'),
(82,6,'Mitglieder'),
(83,6,'Mitglieder'),
(84,6,'Mitglieder'),
(85,6,'Mitglieder'),
(86,6,'Mitglieder'),
(87,6,'Mitglieder'),
(88,6,'Mitglieder'),
(89,6,'Mitglieder'),
(90,6,'Mitglieder'),
(91,6,'Mitglieder'),
(92,6,'Mitglieder'),
(93,6,'Mitglieder'),
(94,6,'Mitglieder'),
(95,6,'Mitglieder'),
(96,6,'Mitglieder'),
(97,6,'Mitglieder'),
(98,6,'Mitglieder'),
(99,6,'Mitglieder'),
(100,6,'Mitglieder'),
(3,3,'Rennsport'),
(5,3,'Rennsport'),
(8,3,'Rennsport'),
(13,3,'Rennsport'),
(22,3,'Rennsport'),
(25,3,'Rennsport'),
(31,3,'Rennsport'),
(34,3,'Rennsport'),
(35,3,'Rennsport'),
(49,3,'Rennsport'),
(71,3,'Rennsport'),
(77,3,'Rennsport'),
(81,3,'Rennsport'),
(88,3,'Rennsport'),
(90,3,'Rennsport'),
(98,3,'Rennsport'),
(2,5,'Seekajak-Gruppe'),
(9,5,'Seekajak-Gruppe'),
(26,5,'Seekajak-Gruppe'),
(27,5,'Seekajak-Gruppe'),
(32,5,'Seekajak-Gruppe'),
(43,5,'Seekajak-Gruppe'),
(53,5,'Seekajak-Gruppe'),
(55,5,'Seekajak-Gruppe'),
(57,5,'Seekajak-Gruppe'),
(60,5,'Seekajak-Gruppe'),
(63,5,'Seekajak-Gruppe'),
(68,5,'Seekajak-Gruppe'),
(69,5,'Seekajak-Gruppe'),
(72,5,'Seekajak-Gruppe'),
(80,5,'Seekajak-Gruppe'),
(92,5,'Seekajak-Gruppe'),
(96,5,'Seekajak-Gruppe'),
(1,1,'Vorstand'),
(2,1,'Vorstand'),
(3,1,'Vorstand'),
(1,4,'Wanderpaddler'),
(7,4,'Wanderpaddler'),
(8,4,'Wanderpaddler'),
(10,4,'Wanderpaddler'),
(13,4,'Wanderpaddler'),
(20,4,'Wanderpaddler'),
(23,4,'Wanderpaddler'),
(26,4,'Wanderpaddler'),
(28,4,'Wanderpaddler'),
(31,4,'Wanderpaddler'),
(32,4,'Wanderpaddler'),
(37,4,'Wanderpaddler'),
(38,4,'Wanderpaddler'),
(41,4,'Wanderpaddler'),
(49,4,'Wanderpaddler'),
(57,4,'Wanderpaddler'),
(70,4,'Wanderpaddler'),
(74,4,'Wanderpaddler'),
(76,4,'Wanderpaddler'),
(79,4,'Wanderpaddler'),
(81,4,'Wanderpaddler'),
(82,4,'Wanderpaddler'),
(83,4,'Wanderpaddler'),
(86,4,'Wanderpaddler'),
(88,4,'Wanderpaddler'),
(91,4,'Wanderpaddler'),
(93,4,'Wanderpaddler'),
(96,4,'Wanderpaddler'),
(100,4,'Wanderpaddler');
/*!40000 ALTER TABLE `bekannte_nutzer_gruppen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `brett_benachrichtigungen`
--

DROP TABLE IF EXISTS `brett_benachrichtigungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `brett_benachrichtigungen` (
  `user_id` int(11) NOT NULL,
  `kategorie_id` int(11) NOT NULL DEFAULT 0,
  `notify` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`user_id`,`kategorie_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_kategorie` (`kategorie_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `brett_benachrichtigungen`
--

LOCK TABLES `brett_benachrichtigungen` WRITE;
/*!40000 ALTER TABLE `brett_benachrichtigungen` DISABLE KEYS */;
/*!40000 ALTER TABLE `brett_benachrichtigungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `brett_eintraege`
--

DROP TABLE IF EXISTS `brett_eintraege`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `brett_eintraege` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kategorie_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `titel` varchar(255) NOT NULL,
  `beschreibung` text DEFAULT NULL,
  `preis` decimal(10,2) DEFAULT NULL,
  `zustand` varchar(100) DEFAULT NULL,
  `bild_pfad` varchar(500) DEFAULT NULL,
  `aktiv` tinyint(1) DEFAULT 1,
  `geloescht_am` datetime DEFAULT NULL,
  `geloescht_von` int(11) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_kategorie` (`kategorie_id`,`aktiv`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `brett_eintraege`
--

LOCK TABLES `brett_eintraege` WRITE;
/*!40000 ALTER TABLE `brett_eintraege` DISABLE KEYS */;
/*!40000 ALTER TABLE `brett_eintraege` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `brett_kategorien`
--

DROP TABLE IF EXISTS `brett_kategorien`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `brett_kategorien` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `typ` enum('text','verkauf') DEFAULT 'text',
  `erstellt_von` int(11) NOT NULL,
  `aktiv` tinyint(1) DEFAULT 1,
  `geloescht` tinyint(1) NOT NULL DEFAULT 0,
  `geloescht_am` datetime DEFAULT NULL,
  `geloescht_von` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sort_order` (`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `brett_kategorien`
--

LOCK TABLES `brett_kategorien` WRITE;
/*!40000 ALTER TABLE `brett_kategorien` DISABLE KEYS */;
INSERT INTO `brett_kategorien` VALUES
(1,'Allgemein',0,'text',1,1,0,NULL,NULL),
(2,'Verkauf',0,'verkauf',1,1,0,NULL,NULL),
(3,'Gesuche',0,'verkauf',1,1,0,NULL,NULL);
/*!40000 ALTER TABLE `brett_kategorien` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chat_benachrichtigungen`
--

DROP TABLE IF EXISTS `chat_benachrichtigungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_benachrichtigungen` (
  `user_id` int(11) NOT NULL,
  `kanal_id` int(11) NOT NULL,
  `notify` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`user_id`,`kanal_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_kanal` (`kanal_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chat_benachrichtigungen`
--

LOCK TABLES `chat_benachrichtigungen` WRITE;
/*!40000 ALTER TABLE `chat_benachrichtigungen` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_benachrichtigungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chat_direkt_mitglieder`
--

DROP TABLE IF EXISTS `chat_direkt_mitglieder`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_direkt_mitglieder` (
  `kanal_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  PRIMARY KEY (`kanal_id`,`user_id`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chat_direkt_mitglieder`
--

LOCK TABLES `chat_direkt_mitglieder` WRITE;
/*!40000 ALTER TABLE `chat_direkt_mitglieder` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_direkt_mitglieder` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chat_gelesen`
--

DROP TABLE IF EXISTS `chat_gelesen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_gelesen` (
  `kanal_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `letzte_nachricht_id` int(11) NOT NULL,
  `gelesen_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`kanal_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chat_gelesen`
--

LOCK TABLES `chat_gelesen` WRITE;
/*!40000 ALTER TABLE `chat_gelesen` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_gelesen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chat_kanaele`
--

DROP TABLE IF EXISTS `chat_kanaele`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_kanaele` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `sort_order` int(11) NOT NULL DEFAULT 0,
  `erstellt_von` int(11) NOT NULL,
  `typ` enum('gruppe','direkt','termin') DEFAULT 'gruppe',
  `termin_id` varchar(64) DEFAULT NULL,
  `zugang` enum('alle','trainingsgruppe','vorstand') DEFAULT 'alle',
  `trainingsgruppe_id` int(11) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `archiviert` tinyint(1) DEFAULT 0,
  `geloescht` tinyint(1) NOT NULL DEFAULT 0,
  `geloescht_am` datetime DEFAULT NULL,
  `geloescht_von` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sort_order` (`sort_order`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chat_kanaele`
--

LOCK TABLES `chat_kanaele` WRITE;
/*!40000 ALTER TABLE `chat_kanaele` DISABLE KEYS */;
INSERT INTO `chat_kanaele` VALUES
(1,'Allgemein',0,1,'gruppe',NULL,'alle',NULL,'2026-11-30 21:17:41',0,0,NULL,NULL),
(2,'Vorstand',0,1,'gruppe',NULL,'vorstand',NULL,'2026-11-30 21:17:41',0,0,NULL,NULL),
(3,'Rennsport-Team',0,1,'gruppe',NULL,'trainingsgruppe',NULL,'2026-11-30 21:17:41',0,0,NULL,NULL);
/*!40000 ALTER TABLE `chat_kanaele` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chat_nachrichten`
--

DROP TABLE IF EXISTS `chat_nachrichten`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_nachrichten` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `kanal_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `inhalt` text DEFAULT NULL,
  `bild_pfad` varchar(500) DEFAULT NULL,
  `antwort_auf` int(11) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `geloescht` tinyint(1) DEFAULT 0,
  `geloescht_am` datetime DEFAULT NULL,
  `geloescht_von` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_kanal_id` (`kanal_id`,`erstellt_am`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chat_nachrichten`
--

LOCK TABLES `chat_nachrichten` WRITE;
/*!40000 ALTER TABLE `chat_nachrichten` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_nachrichten` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `chat_reaktionen`
--

DROP TABLE IF EXISTS `chat_reaktionen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `chat_reaktionen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nachricht_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `emoji` varchar(10) NOT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_reaktion` (`nachricht_id`,`user_id`,`emoji`),
  KEY `idx_nachricht` (`nachricht_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `chat_reaktionen`
--

LOCK TABLES `chat_reaktionen` WRITE;
/*!40000 ALTER TABLE `chat_reaktionen` DISABLE KEYS */;
/*!40000 ALTER TABLE `chat_reaktionen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `geburtstag_push_versendet`
--

DROP TABLE IF EXISTS `geburtstag_push_versendet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `geburtstag_push_versendet` (
  `user_id` int(11) NOT NULL,
  `jahr` int(11) NOT NULL,
  `versendet_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`jahr`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `geburtstag_push_versendet`
--

LOCK TABLES `geburtstag_push_versendet` WRITE;
/*!40000 ALTER TABLE `geburtstag_push_versendet` DISABLE KEYS */;
/*!40000 ALTER TABLE `geburtstag_push_versendet` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `gesperrte_nutzer`
--

DROP TABLE IF EXISTS `gesperrte_nutzer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `gesperrte_nutzer` (
  `user_id` int(11) NOT NULL,
  `gesperrt_am` datetime DEFAULT current_timestamp(),
  `grund` text DEFAULT NULL,
  `gesperrt_von` int(11) NOT NULL,
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `gesperrte_nutzer`
--

LOCK TABLES `gesperrte_nutzer` WRITE;
/*!40000 ALTER TABLE `gesperrte_nutzer` DISABLE KEYS */;
/*!40000 ALTER TABLE `gesperrte_nutzer` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kiosk_reboot_log`
--

DROP TABLE IF EXISTS `kiosk_reboot_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kiosk_reboot_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `angefordert_am` datetime NOT NULL DEFAULT current_timestamp(),
  `angefordert_von` int(11) DEFAULT NULL,
  `art` enum('reboot','chromium') NOT NULL DEFAULT 'reboot',
  `bestaetigt_am` datetime DEFAULT NULL,
  `grund` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_angefordert_am` (`angefordert_am`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kiosk_reboot_log`
--

LOCK TABLES `kiosk_reboot_log` WRITE;
/*!40000 ALTER TABLE `kiosk_reboot_log` DISABLE KEYS */;
/*!40000 ALTER TABLE `kiosk_reboot_log` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `kiosk_state`
--

DROP TABLE IF EXISTS `kiosk_state`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `kiosk_state` (
  `id` tinyint(4) NOT NULL DEFAULT 1,
  `letzter_heartbeat` datetime DEFAULT NULL,
  `letzte_ip` varchar(45) DEFAULT NULL,
  `letzte_user_agent` varchar(255) DEFAULT NULL,
  `screenshot_pfad` varchar(255) DEFAULT NULL,
  `screenshot_updated_at` datetime DEFAULT NULL,
  `screenshot_avg_brightness` decimal(5,2) DEFAULT NULL,
  `consecutive_black_screens` int(11) NOT NULL DEFAULT 0,
  `auto_restart_attempts` int(11) NOT NULL DEFAULT 0,
  `last_auto_restart_at` datetime DEFAULT NULL,
  `escalated_at` datetime DEFAULT NULL,
  `neustart_pending` tinyint(1) NOT NULL DEFAULT 0,
  `neustart_angefordert_am` datetime DEFAULT NULL,
  `neustart_angefordert_von` int(11) DEFAULT NULL,
  `neustart_bestaetigt_am` datetime DEFAULT NULL,
  `chromium_restart_pending` tinyint(1) NOT NULL DEFAULT 0,
  `chromium_restart_angefordert_am` datetime DEFAULT NULL,
  `chromium_restart_angefordert_von` int(11) DEFAULT NULL,
  `chromium_restart_bestaetigt_am` datetime DEFAULT NULL,
  `aktualisiert_am` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `kiosk_state`
--

LOCK TABLES `kiosk_state` WRITE;
/*!40000 ALTER TABLE `kiosk_state` DISABLE KEYS */;
INSERT INTO `kiosk_state` VALUES
(1,NULL,NULL,NULL,NULL,NULL,NULL,0,0,NULL,NULL,0,NULL,NULL,NULL,0,NULL,NULL,NULL,'2026-11-30 21:17:48');
/*!40000 ALTER TABLE `kiosk_state` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `medien_beitraege`
--

DROP TABLE IF EXISTS `medien_beitraege`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `medien_beitraege` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ordner_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `verwendung` set('webseite','social','presse','intern') NOT NULL DEFAULT '',
  `kommentar` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_ordner_user` (`ordner_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `medien_beitraege`
--

LOCK TABLES `medien_beitraege` WRITE;
/*!40000 ALTER TABLE `medien_beitraege` DISABLE KEYS */;
/*!40000 ALTER TABLE `medien_beitraege` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `medien_dateien`
--

DROP TABLE IF EXISTS `medien_dateien`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `medien_dateien` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ordner_id` int(11) NOT NULL,
  `beitrag_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `original_name` varchar(255) NOT NULL,
  `mime` varchar(100) NOT NULL DEFAULT 'application/octet-stream',
  `typ` enum('bild','video','sonstig') NOT NULL DEFAULT 'bild',
  `groesse` bigint(20) unsigned NOT NULL,
  `empfangen` bigint(20) unsigned NOT NULL DEFAULT 0,
  `datei_datum` datetime DEFAULT NULL,
  `sha256` char(64) DEFAULT NULL,
  `crc32` char(8) DEFAULT NULL,
  `pfad` varchar(255) DEFAULT NULL,
  `thumb_pfad` varchar(255) DEFAULT NULL,
  `gross_pfad` varchar(255) DEFAULT NULL,
  `status` enum('upload','fertig') NOT NULL DEFAULT 'upload',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `fertig_am` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_ordner` (`ordner_id`),
  KEY `idx_beitrag` (`beitrag_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_sha` (`sha256`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `medien_dateien`
--

LOCK TABLES `medien_dateien` WRITE;
/*!40000 ALTER TABLE `medien_dateien` DISABLE KEYS */;
/*!40000 ALTER TABLE `medien_dateien` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `medien_ordner`
--

DROP TABLE IF EXISTS `medien_ordner`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `medien_ordner` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `typ` enum('eigen','sammel') NOT NULL DEFAULT 'eigen',
  `titel` varchar(150) NOT NULL,
  `datum` date DEFAULT NULL,
  `beschreibung` text DEFAULT NULL,
  `offen` tinyint(1) NOT NULL DEFAULT 1,
  `gruppe_id` int(11) DEFAULT NULL,
  `sichtbar_bis` date DEFAULT NULL,
  `abstimmung_id` int(11) DEFAULT NULL,
  `erstellt_von` int(11) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_typ` (`typ`),
  KEY `idx_ersteller` (`erstellt_von`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `medien_ordner`
--

LOCK TABLES `medien_ordner` WRITE;
/*!40000 ALTER TABLE `medien_ordner` DISABLE KEYS */;
/*!40000 ALTER TABLE `medien_ordner` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `medien_verwendungen`
--

DROP TABLE IF EXISTS `medien_verwendungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `medien_verwendungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `datei_id` int(11) NOT NULL,
  `kanal` enum('webseite','social','presse','intern') NOT NULL,
  `beschreibung` varchar(255) NOT NULL,
  `link` varchar(500) DEFAULT NULL,
  `verwendet_am` date NOT NULL,
  `erfasst_von` int(11) NOT NULL,
  `benachrichtigt` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_datei` (`datei_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `medien_verwendungen`
--

LOCK TABLES `medien_verwendungen` WRITE;
/*!40000 ALTER TABLE `medien_verwendungen` DISABLE KEYS */;
/*!40000 ALTER TABLE `medien_verwendungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `news`
--

DROP TABLE IF EXISTS `news`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `news` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rex_id` int(11) DEFAULT NULL,
  `titel` varchar(255) NOT NULL,
  `inhalt` longtext NOT NULL,
  `bild` varchar(255) DEFAULT NULL,
  `link_extern` varchar(500) DEFAULT NULL,
  `button_label` varchar(100) DEFAULT NULL,
  `slug` varchar(255) DEFAULT NULL,
  `sticky` tinyint(1) NOT NULL DEFAULT 0,
  `autor_id` int(11) NOT NULL,
  `lesebestaetigung` tinyint(1) DEFAULT 0,
  `push_gesendet` tinyint(1) DEFAULT 0,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `veroeffentlicht` tinyint(1) DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `rex_id` (`rex_id`),
  KEY `idx_autor` (`autor_id`),
  KEY `idx_veroeffentlicht` (`veroeffentlicht`,`erstellt_am`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `news`
--

LOCK TABLES `news` WRITE;
/*!40000 ALTER TABLE `news` DISABLE KEYS */;
/*!40000 ALTER TABLE `news` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `news_lesebestaetigung`
--

DROP TABLE IF EXISTS `news_lesebestaetigung`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `news_lesebestaetigung` (
  `news_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `bestaetigt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`news_id`,`user_id`),
  KEY `idx_news_id` (`news_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `news_lesebestaetigung`
--

LOCK TABLES `news_lesebestaetigung` WRITE;
/*!40000 ALTER TABLE `news_lesebestaetigung` DISABLE KEYS */;
/*!40000 ALTER TABLE `news_lesebestaetigung` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `notfall_kontakte`
--

DROP TABLE IF EXISTS `notfall_kontakte`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notfall_kontakte` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `prio` tinyint(4) NOT NULL DEFAULT 1,
  `name` varchar(120) NOT NULL,
  `telefon` varchar(50) NOT NULL,
  `beziehung` varchar(60) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `aktualisiert_am` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_user_prio` (`user_id`,`prio`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `notfall_kontakte`
--

LOCK TABLES `notfall_kontakte` WRITE;
/*!40000 ALTER TABLE `notfall_kontakte` DISABLE KEYS */;
/*!40000 ALTER TABLE `notfall_kontakte` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `paddel_profile`
--

DROP TABLE IF EXISTS `paddel_profile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `paddel_profile` (
  `user_id` int(11) NOT NULL,
  `paddelt_seit` smallint(6) DEFAULT NULL,
  `verein_seit` smallint(6) DEFAULT NULL,
  `verein_seit_sichtbar` tinyint(1) NOT NULL DEFAULT 1,
  `telefon_fuer_partner` tinyint(1) NOT NULL DEFAULT 0,
  `email_fuer_partner` tinyint(1) NOT NULL DEFAULT 0,
  `zeit_woche` char(5) DEFAULT NULL COMMENT 'HH:MM, NULL = unter der Woche selten',
  `zeit_wochenende` char(5) DEFAULT NULL COMMENT 'HH:MM, NULL = am Wochenende selten',
  `ziele` text DEFAULT NULL COMMENT 'JSON-Array: training, fun, touren, wettkampf, technik, gesellig',
  `tempo` enum('gemuetlich','zuegig','sportlich') DEFAULT NULL,
  `bootsklassen` text DEFAULT NULL COMMENT 'JSON-Array der Lieblings-Bootsklassen',
  `bio` varchar(500) DEFAULT NULL,
  `ausgeblendet` tinyint(1) NOT NULL DEFAULT 0,
  `ausgeblendet_am` datetime DEFAULT NULL,
  `aktualisiert_am` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`user_id`),
  KEY `idx_ausgeblendet` (`ausgeblendet`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `paddel_profile`
--

LOCK TABLES `paddel_profile` WRITE;
/*!40000 ALTER TABLE `paddel_profile` DISABLE KEYS */;
/*!40000 ALTER TABLE `paddel_profile` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `push_subscriptions`
--

DROP TABLE IF EXISTS `push_subscriptions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `push_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `endpoint` text NOT NULL,
  `p256dh` text NOT NULL,
  `auth_key` text NOT NULL,
  `created_at` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_endpoint` (`endpoint`(191)),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `push_subscriptions`
--

LOCK TABLES `push_subscriptions` WRITE;
/*!40000 ALTER TABLE `push_subscriptions` DISABLE KEYS */;
/*!40000 ALTER TABLE `push_subscriptions` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `push_taeglich`
--

DROP TABLE IF EXISTS `push_taeglich`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `push_taeglich` (
  `user_id` int(11) NOT NULL,
  `datum` date NOT NULL,
  `kategorie` varchar(40) NOT NULL,
  `anzahl` int(11) NOT NULL DEFAULT 1,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`datum`,`kategorie`),
  KEY `idx_pt_datum` (`datum`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `push_taeglich`
--

LOCK TABLES `push_taeglich` WRITE;
/*!40000 ALTER TABLE `push_taeglich` DISABLE KEYS */;
/*!40000 ALTER TABLE `push_taeglich` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `redaxo_gruppen`
--

DROP TABLE IF EXISTS `redaxo_gruppen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `redaxo_gruppen` (
  `id` int(11) NOT NULL,
  `name` varchar(100) NOT NULL,
  `training_gruppe` tinyint(1) NOT NULL DEFAULT 0,
  `aktualisiert_am` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_training` (`training_gruppe`),
  KEY `idx_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `redaxo_gruppen`
--

LOCK TABLES `redaxo_gruppen` WRITE;
/*!40000 ALTER TABLE `redaxo_gruppen` DISABLE KEYS */;
INSERT INTO `redaxo_gruppen` VALUES
(1,'Vorstand',0,'2026-12-01 11:21:23'),
(2,'Jugendtraining',1,'2026-12-01 11:21:23'),
(3,'Rennsport',1,'2026-12-01 11:21:23'),
(4,'Wanderpaddler',0,'2026-12-01 11:21:23'),
(5,'Seekajak-Gruppe',1,'2026-12-01 11:21:23'),
(6,'Mitglieder',0,'2026-12-01 11:21:23');
/*!40000 ALTER TABLE `redaxo_gruppen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `reservierung_erinnerungen_versendet`
--

DROP TABLE IF EXISTS `reservierung_erinnerungen_versendet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `reservierung_erinnerungen_versendet` (
  `reservation_id` int(11) NOT NULL,
  `typ` varchar(30) NOT NULL,
  `user_id` int(11) NOT NULL,
  `versendet_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`reservation_id`,`typ`,`user_id`),
  KEY `idx_resv_typ_zeit` (`typ`,`versendet_am`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `reservierung_erinnerungen_versendet`
--

LOCK TABLES `reservierung_erinnerungen_versendet` WRITE;
/*!40000 ALTER TABLE `reservierung_erinnerungen_versendet` DISABLE KEYS */;
/*!40000 ALTER TABLE `reservierung_erinnerungen_versendet` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `schema_migrations`
--

DROP TABLE IF EXISTS `schema_migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `schema_migrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dateiname` varchar(255) NOT NULL,
  `ausgefuehrt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `dateiname` (`dateiname`)
) ENGINE=InnoDB AUTO_INCREMENT=54 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `schema_migrations`
--

LOCK TABLES `schema_migrations` WRITE;
/*!40000 ALTER TABLE `schema_migrations` DISABLE KEYS */;
INSERT INTO `schema_migrations` VALUES
(1,'001_schema.sql','2026-11-30 21:17:41'),
(2,'002_seed_chat_kanaele.sql','2026-11-30 21:17:41'),
(3,'003_admin.sql','2026-11-30 21:17:41'),
(4,'004_mitglieder_profil.sql','2026-11-30 21:17:41'),
(5,'005_fehlende_tabellen.sql','2026-11-30 21:17:41'),
(6,'006_status_spalte.sql','2026-11-30 21:17:42'),
(7,'007_aktiv_flag.sql','2026-11-30 21:17:42'),
(8,'008_user_gruppen.sql','2026-11-30 21:17:42'),
(9,'009_redaxo_gruppen.sql','2026-11-30 21:17:42'),
(10,'010_benachrichtigungen.sql','2026-11-30 21:17:42'),
(11,'011_soft_delete.sql','2026-11-30 21:17:43'),
(12,'012_membership_no.sql','2026-11-30 21:17:43'),
(13,'013_kontakt_sichtbar.sql','2026-11-30 21:17:43'),
(14,'014_chat_direkt.sql','2026-11-30 21:17:43'),
(15,'015_trainingsgruppe_termine.sql','2026-11-30 21:17:43'),
(16,'016_termine_meta_anmeldemodus.sql','2026-11-30 21:17:44'),
(17,'017_termin_mapping.sql','2026-11-30 21:17:44'),
(18,'018_termin_anmeldungen_datum.sql','2026-11-30 21:17:44'),
(19,'019_termin_erinnerungen.sql','2026-11-30 21:17:44'),
(20,'020_sort_order.sql','2026-11-30 21:17:44'),
(21,'021_app_version_tracking.sql','2026-11-30 21:17:44'),
(22,'021_audit_log.sql','2026-11-30 21:17:44'),
(23,'022_termine_kapazitaet.sql','2026-11-30 21:17:44'),
(24,'023_termin_cache.sql','2026-11-30 21:17:45'),
(25,'024_push_taeglich.sql','2026-11-30 21:17:45'),
(26,'025_reminder_modi.sql','2026-11-30 21:17:45'),
(27,'026_termin_merken.sql','2026-11-30 21:17:45'),
(28,'027_news_benachrichtigung.sql','2026-11-30 21:17:45'),
(29,'028_termin_mapping_softdelete.sql','2026-11-30 21:17:45'),
(30,'029_news_rex_id.sql','2026-11-30 21:17:46'),
(31,'030_news_redaxo_felder.sql','2026-11-30 21:17:46'),
(32,'031_reservierung_erinnerungen.sql','2026-11-30 21:17:46'),
(33,'032_termine_abgesagt.sql','2026-11-30 21:17:46'),
(34,'033_vereins_challenge.sql','2026-11-30 21:17:46'),
(35,'034_app_settings.sql','2026-11-30 21:17:46'),
(36,'035_trip_push.sql','2026-11-30 21:17:46'),
(37,'036_notfall_kontakte.sql','2026-11-30 21:17:47'),
(38,'037_sos_events.sql','2026-11-30 21:17:47'),
(39,'038_geburtstag.sql','2026-11-30 21:17:47'),
(40,'039_kontakt_zielgruppe.sql','2026-11-30 21:17:47'),
(41,'040_termine_abgesagt_per_datum.sql','2026-11-30 21:17:47'),
(42,'041_termine_serien_absagen_aufheben.sql','2026-11-30 21:17:47'),
(43,'042_termine_meta_stubs_aufraeumen.sql','2026-11-30 21:17:47'),
(44,'043_module_challenge_toggle.sql','2026-11-30 21:17:47'),
(45,'044_kiosk_state.sql','2026-11-30 21:17:48'),
(46,'045_kiosk_chromium_restart.sql','2026-11-30 21:17:48'),
(47,'046_kiosk_black_screen_detection.sql','2026-11-30 21:17:48'),
(48,'047_paddel_profil.sql','2026-11-30 21:17:48'),
(49,'048_badge_push_versendet.sql','2026-11-30 21:17:48'),
(50,'049_reservierung_erinnerung_2h.sql','2026-11-30 21:17:48'),
(51,'050_medienarchiv.sql','2026-11-30 21:17:48'),
(52,'051_medien_sichtbar_bis.sql','2026-11-30 21:17:48'),
(53,'052_abstimmungen.sql','2026-11-30 21:17:48');
/*!40000 ALTER TABLE `schema_migrations` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `sos_events`
--

DROP TABLE IF EXISTS `sos_events`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `sos_events` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `lat` decimal(9,6) DEFAULT NULL,
  `lon` decimal(9,6) DEFAULT NULL,
  `accuracy_m` int(11) DEFAULT NULL,
  `kontext` text DEFAULT NULL,
  `aktive_trip_id` int(11) DEFAULT NULL,
  `bestaetigt_am` datetime DEFAULT NULL,
  `bestaetigt_von` int(11) DEFAULT NULL,
  `geloest_am` datetime DEFAULT NULL,
  `geloest_von` int(11) DEFAULT NULL,
  `geloest_grund` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_sos_zeit` (`erstellt_am`),
  KEY `idx_sos_offen` (`geloest_am`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `sos_events`
--

LOCK TABLES `sos_events` WRITE;
/*!40000 ALTER TABLE `sos_events` DISABLE KEYS */;
/*!40000 ALTER TABLE `sos_events` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `termin_anmeldungen`
--

DROP TABLE IF EXISTS `termin_anmeldungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `termin_anmeldungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `termin_id` varchar(64) NOT NULL,
  `termin_datum` date NOT NULL DEFAULT '1970-01-01',
  `user_id` int(11) NOT NULL,
  `status` enum('angemeldet','abgemeldet') DEFAULT 'angemeldet',
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_termin_datum_user` (`termin_id`,`termin_datum`,`user_id`),
  KEY `idx_termin_id` (`termin_id`),
  KEY `idx_user_id` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `termin_anmeldungen`
--

LOCK TABLES `termin_anmeldungen` WRITE;
/*!40000 ALTER TABLE `termin_anmeldungen` DISABLE KEYS */;
/*!40000 ALTER TABLE `termin_anmeldungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `termin_cache`
--

DROP TABLE IF EXISTS `termin_cache`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `termin_cache` (
  `termin_id` varchar(64) NOT NULL,
  `termin_datum` date NOT NULL,
  `termin_zeit` time DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `location` varchar(255) DEFAULT NULL,
  `quelle` enum('bootshaus','redaxo','manual') DEFAULT 'bootshaus',
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `aktualisiert_am` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`termin_id`,`termin_datum`),
  KEY `idx_termin_cache_datum` (`termin_datum`,`termin_zeit`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `termin_cache`
--

LOCK TABLES `termin_cache` WRITE;
/*!40000 ALTER TABLE `termin_cache` DISABLE KEYS */;
/*!40000 ALTER TABLE `termin_cache` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `termin_erinnerungen_versendet`
--

DROP TABLE IF EXISTS `termin_erinnerungen_versendet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `termin_erinnerungen_versendet` (
  `termin_id` varchar(64) NOT NULL,
  `termin_datum` date NOT NULL,
  `user_id` int(11) NOT NULL,
  `typ` enum('vortag_19','zwei_stunden','reminder_2w','reminder_1w','reminder_1d','reminder_2h','merken_1w','merken_1d') NOT NULL,
  `versendet_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`termin_id`,`termin_datum`,`user_id`,`typ`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `termin_erinnerungen_versendet`
--

LOCK TABLES `termin_erinnerungen_versendet` WRITE;
/*!40000 ALTER TABLE `termin_erinnerungen_versendet` DISABLE KEYS */;
/*!40000 ALTER TABLE `termin_erinnerungen_versendet` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `termin_mapping`
--

DROP TABLE IF EXISTS `termin_mapping`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `termin_mapping` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name_pattern` varchar(150) NOT NULL COMMENT 'wird als LIKE %pattern% angewendet',
  `trainingsgruppe_id` int(11) DEFAULT NULL COMMENT 'NULL = offen fuer alle',
  `anmeldemodus` enum('opt_in','opt_out') NOT NULL DEFAULT 'opt_in',
  `aktiv` tinyint(1) NOT NULL DEFAULT 1,
  `geloescht_am` datetime DEFAULT NULL,
  `geloescht_von` int(11) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_aktiv` (`aktiv`),
  KEY `idx_gruppe` (`trainingsgruppe_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `termin_mapping`
--

LOCK TABLES `termin_mapping` WRITE;
/*!40000 ALTER TABLE `termin_mapping` DISABLE KEYS */;
/*!40000 ALTER TABLE `termin_mapping` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `termin_merken`
--

DROP TABLE IF EXISTS `termin_merken`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `termin_merken` (
  `user_id` int(11) NOT NULL,
  `termin_id` varchar(64) NOT NULL,
  `termin_datum` date NOT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`,`termin_id`,`termin_datum`),
  KEY `idx_merken_datum` (`termin_datum`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `termin_merken`
--

LOCK TABLES `termin_merken` WRITE;
/*!40000 ALTER TABLE `termin_merken` DISABLE KEYS */;
/*!40000 ALTER TABLE `termin_merken` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `termine_abgesagt`
--

DROP TABLE IF EXISTS `termine_abgesagt`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `termine_abgesagt` (
  `termin_id` varchar(64) NOT NULL,
  `termin_datum` date NOT NULL,
  `abgesagt_am` datetime NOT NULL DEFAULT current_timestamp(),
  `abgesagt_von` int(11) NOT NULL,
  `abgesagt_grund` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`termin_id`,`termin_datum`),
  KEY `idx_abgesagt_am` (`abgesagt_am`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `termine_abgesagt`
--

LOCK TABLES `termine_abgesagt` WRITE;
/*!40000 ALTER TABLE `termine_abgesagt` DISABLE KEYS */;
/*!40000 ALTER TABLE `termine_abgesagt` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `termine_meta`
--

DROP TABLE IF EXISTS `termine_meta`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `termine_meta` (
  `termin_id_extern` varchar(64) NOT NULL,
  `typ` enum('Ausfahrt','Arbeitseinsatz','Feier','Versammlung','Meisterschaft') NOT NULL,
  `anmeldung` enum('ohne','bitte') DEFAULT 'ohne',
  `anmeldemodus` enum('opt_in','opt_out') NOT NULL DEFAULT 'opt_in',
  `zielgruppe` enum('alle','trainingsgruppe') DEFAULT 'alle',
  `trainingsgruppe_id` int(11) DEFAULT NULL,
  `chat_kanal_id` int(11) DEFAULT NULL,
  `max_teilnehmer` int(11) DEFAULT NULL,
  `reminder_modi` set('reminder_2w','reminder_1w','reminder_1d','reminder_2h') DEFAULT 'reminder_1d,reminder_2h',
  `abgesagt_am` datetime DEFAULT NULL,
  `abgesagt_von` int(11) DEFAULT NULL,
  `abgesagt_grund` varchar(500) DEFAULT NULL,
  PRIMARY KEY (`termin_id_extern`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `termine_meta`
--

LOCK TABLES `termine_meta` WRITE;
/*!40000 ALTER TABLE `termine_meta` DISABLE KEYS */;
/*!40000 ALTER TABLE `termine_meta` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `training_abmeldungen`
--

DROP TABLE IF EXISTS `training_abmeldungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `training_abmeldungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `termin_id` varchar(64) NOT NULL,
  `termin_datum` date NOT NULL DEFAULT '1970-01-01',
  `user_id` int(11) NOT NULL,
  `grund` text DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_termin_datum_user` (`termin_id`,`termin_datum`,`user_id`),
  KEY `idx_termin_id` (`termin_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `training_abmeldungen`
--

LOCK TABLES `training_abmeldungen` WRITE;
/*!40000 ALTER TABLE `training_abmeldungen` DISABLE KEYS */;
/*!40000 ALTER TABLE `training_abmeldungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `trainingsgruppe_mitglieder`
--

DROP TABLE IF EXISTS `trainingsgruppe_mitglieder`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `trainingsgruppe_mitglieder` (
  `gruppe_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `name` varchar(200) NOT NULL,
  `hinzugefuegt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`gruppe_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `trainingsgruppe_mitglieder`
--

LOCK TABLES `trainingsgruppe_mitglieder` WRITE;
/*!40000 ALTER TABLE `trainingsgruppe_mitglieder` DISABLE KEYS */;
/*!40000 ALTER TABLE `trainingsgruppe_mitglieder` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `trainingsgruppe_termine`
--

DROP TABLE IF EXISTS `trainingsgruppe_termine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `trainingsgruppe_termine` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `trainingsgruppe_id` int(11) NOT NULL COMMENT 'FK auf redaxo_gruppen.id (training_gruppe=1)',
  `bezeichnung` varchar(150) NOT NULL,
  `wochentag` tinyint(4) NOT NULL COMMENT '1=Mo, 2=Di, ..., 7=So',
  `uhrzeit` time NOT NULL,
  `dauer_minuten` int(11) DEFAULT 90,
  `ort` varchar(255) DEFAULT NULL,
  `beschreibung` text DEFAULT NULL,
  `anmeldemodus` enum('opt_in','opt_out') NOT NULL DEFAULT 'opt_out' COMMENT 'opt_in=anmelden noetig, opt_out=abmelden noetig (default fuer Trainings)',
  `aktiv` tinyint(1) NOT NULL DEFAULT 1,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_gruppe` (`trainingsgruppe_id`,`aktiv`),
  KEY `idx_wochentag` (`wochentag`,`aktiv`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `trainingsgruppe_termine`
--

LOCK TABLES `trainingsgruppe_termine` WRITE;
/*!40000 ALTER TABLE `trainingsgruppe_termine` DISABLE KEYS */;
/*!40000 ALTER TABLE `trainingsgruppe_termine` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `trainingsgruppen`
--

DROP TABLE IF EXISTS `trainingsgruppen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `trainingsgruppen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `beschreibung` text DEFAULT NULL,
  `aktiv` tinyint(1) DEFAULT 1,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `trainingsgruppen`
--

LOCK TABLES `trainingsgruppen` WRITE;
/*!40000 ALTER TABLE `trainingsgruppen` DISABLE KEYS */;
/*!40000 ALTER TABLE `trainingsgruppen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `trip_push_versendet`
--

DROP TABLE IF EXISTS `trip_push_versendet`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `trip_push_versendet` (
  `trip_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `versendet_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`trip_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `trip_push_versendet`
--

LOCK TABLES `trip_push_versendet` WRITE;
/*!40000 ALTER TABLE `trip_push_versendet` DISABLE KEYS */;
/*!40000 ALTER TABLE `trip_push_versendet` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vereins_challenges`
--

DROP TABLE IF EXISTS `vereins_challenges`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vereins_challenges` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `titel` varchar(120) NOT NULL,
  `beschreibung` text DEFAULT NULL,
  `metric` enum('km','fahrten','teilnehmer') NOT NULL DEFAULT 'km',
  `ziel_wert` decimal(12,2) NOT NULL,
  `saison_start` date NOT NULL,
  `saison_ende` date NOT NULL,
  `aktiv` tinyint(1) NOT NULL DEFAULT 1,
  `icon` varchar(40) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vereins_challenges`
--

LOCK TABLES `vereins_challenges` WRITE;
/*!40000 ALTER TABLE `vereins_challenges` DISABLE KEYS */;
/*!40000 ALTER TABLE `vereins_challenges` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vereins_challenges_meilensteine`
--

DROP TABLE IF EXISTS `vereins_challenges_meilensteine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vereins_challenges_meilensteine` (
  `challenge_id` int(11) NOT NULL,
  `prozent` tinyint(4) NOT NULL,
  `versendet_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`challenge_id`,`prozent`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vereins_challenges_meilensteine`
--

LOCK TABLES `vereins_challenges_meilensteine` WRITE;
/*!40000 ALTER TABLE `vereins_challenges_meilensteine` DISABLE KEYS */;
/*!40000 ALTER TABLE `vereins_challenges_meilensteine` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vorstand_mitglieder`
--

DROP TABLE IF EXISTS `vorstand_mitglieder`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vorstand_mitglieder` (
  `user_id` int(11) NOT NULL,
  `name` varchar(200) NOT NULL,
  `hinzugefuegt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vorstand_mitglieder`
--

LOCK TABLES `vorstand_mitglieder` WRITE;
/*!40000 ALTER TABLE `vorstand_mitglieder` DISABLE KEYS */;
INSERT INTO `vorstand_mitglieder` VALUES
(1,'Anna Vorstand','2026-12-01 11:21:23'),
(2,'Bernd Kassier','2026-12-01 11:21:23'),
(3,'Clara Sportwart','2026-12-01 11:21:23');
/*!40000 ALTER TABLE `vorstand_mitglieder` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_beitragsregeln`
--

DROP TABLE IF EXISTS `vv_beitragsregeln`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_beitragsregeln` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `art` varchar(30) NOT NULL,
  `beitrag` decimal(10,2) NOT NULL DEFAULT 0.00,
  `aufnahme` decimal(10,2) NOT NULL DEFAULT 0.00,
  `gueltig_ab` date NOT NULL,
  `beschluss` varchar(255) DEFAULT NULL COMMENT 'z.B. JHV 16.03.2025',
  PRIMARY KEY (`id`),
  KEY `art` (`art`,`gueltig_ab`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_beitragsregeln`
--

LOCK TABLES `vv_beitragsregeln` WRITE;
/*!40000 ALTER TABLE `vv_beitragsregeln` DISABLE KEYS */;
INSERT INTO `vv_beitragsregeln` VALUES
(1,'erwachsen',90.00,250.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(2,'ermaessigt',65.00,250.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(3,'jugend',45.00,0.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(4,'kind',0.00,0.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(5,'passiv',53.00,0.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(6,'ausserord',0.00,0.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(7,'ehren',0.00,0.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(8,'gast',0.00,0.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)');
/*!40000 ALTER TABLE `vv_beitragsregeln` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_familien`
--

DROP TABLE IF EXISTS `vv_familien`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_familien` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(120) NOT NULL,
  `zahler_member_id` int(11) DEFAULT NULL,
  `notiz` varchar(255) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_familien`
--

LOCK TABLES `vv_familien` WRITE;
/*!40000 ALTER TABLE `vv_familien` DISABLE KEYS */;
INSERT INTO `vv_familien` VALUES
(1,'Familie Test',1,NULL,'2026-11-30 22:19:54');
/*!40000 ALTER TABLE `vv_familien` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_forderungen`
--

DROP TABLE IF EXISTS `vv_forderungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_forderungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rechnungsnr` varchar(30) NOT NULL,
  `lauf_id` int(11) DEFAULT NULL,
  `zahler_id` int(11) NOT NULL COMMENT 'Fahrtenbuch members.id der zahlenden Person',
  `member_id` int(11) DEFAULT NULL COMMENT 'Mitglied, auf das sich die Position bezieht',
  `jahr` int(11) NOT NULL,
  `typ` varchar(30) NOT NULL COMMENT 'beitrag|aufnahme|lager|spind|arbeitsstunden|mahngebuehr|bankgebuehr|sonstiges',
  `bezeichnung` varchar(255) NOT NULL,
  `betrag` decimal(10,2) NOT NULL,
  `faellig_am` date NOT NULL,
  `status` enum('offen','bezahlt','storniert') NOT NULL DEFAULT 'offen',
  `bezahlt_am` date DEFAULT NULL,
  `zahlweg` varchar(30) DEFAULT NULL,
  `sepa_export_am` datetime DEFAULT NULL,
  `ruecklastschrift_am` date DEFAULT NULL,
  `mahnstufe` tinyint(4) NOT NULL DEFAULT 0,
  `letzte_mahnung` date DEFAULT NULL,
  `notiz` varchar(255) DEFAULT NULL,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `rechnungsnr` (`rechnungsnr`),
  KEY `zahler_id` (`zahler_id`),
  KEY `status` (`status`),
  KEY `lauf_id` (`lauf_id`)
) ENGINE=InnoDB AUTO_INCREMENT=220 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_forderungen`
--

LOCK TABLES `vv_forderungen` WRITE;
/*!40000 ALTER TABLE `vv_forderungen` DISABLE KEYS */;
INSERT INTO `vv_forderungen` VALUES
(1,'B2026-0001',1,23,23,2026,'beitrag','Mitgliedsbeitrag 2026 – Andrea Lang (Passives Mitglied)',53.00,'2026-03-01','offen',NULL,NULL,NULL,'2026-12-10',0,NULL,NULL,'2026-11-30 22:20:18'),
(2,'B2026-0002',1,61,61,2026,'beitrag','Mitgliedsbeitrag 2026 – Andrea Wagner (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(3,'B2026-0003',1,54,54,2026,'beitrag','Mitgliedsbeitrag 2026 – Andreas Schmidt (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(4,'B2026-0003',1,54,54,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-17 (Pfeil (A. Schmidt)) – Andreas Schmidt',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(5,'B2026-0004',1,58,58,2026,'beitrag','Mitgliedsbeitrag 2026 – Andreas Störk (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(6,'B2026-0004',1,58,58,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-13 (Seebär (A. Störk)) – Andreas Störk',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(7,'B2026-0004',1,58,58,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-23 (Krümel (A. Störk)) – Andreas Störk',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(8,'B2026-0005',1,1,16,2026,'beitrag','Mitgliedsbeitrag 2026 – Paul Brandt (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(9,'B2026-0005',1,1,2,2026,'beitrag','Mitgliedsbeitrag 2026 – Bernd Kassier (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(10,'B2026-0005',1,1,2,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-55 (Luna (B. Kassier)) – Bernd Kassier',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(11,'B2026-0005',1,1,2,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-59 (Gischt (B. Kassier)) – Bernd Kassier',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(12,'B2026-0005',1,1,7,2026,'beitrag','Mitgliedsbeitrag 2026 – Ronja Scholz (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(13,'B2026-0005',1,1,1,2026,'beitrag','Mitgliedsbeitrag 2026 – Anna Vorstand (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(14,'B2026-0005',1,1,1,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-54 (Wanderer (A. Vorstand)) – Anna Vorstand',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(15,'B2026-0005',1,1,NULL,2026,'beitrag','Familienermäßigung (Deckel 210,00 €)',-60.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(16,'B2026-0006',1,51,51,2026,'beitrag','Mitgliedsbeitrag 2026 – Anna Weiß (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(17,'B2026-0006',1,51,51,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-27 (Paddelfix (A. Weiß)) – Anna Weiß',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(18,'B2026-0007',1,68,68,2026,'beitrag','Mitgliedsbeitrag 2026 – Anton Keller (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(19,'B2026-0007',1,68,68,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-46 (Zugvogel (A. Keller)) – Anton Keller',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(20,'B2026-0008',1,73,73,2026,'beitrag','Mitgliedsbeitrag 2026 – Birgit Bühler (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(21,'B2026-0008',1,73,73,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-34 (Tiger (B. Bühler)) – Birgit Bühler',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(22,'B2026-0009',1,3,3,2026,'beitrag','Mitgliedsbeitrag 2026 – Clara Sportwart (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(23,'B2026-0010',1,6,6,2026,'beitrag','Mitgliedsbeitrag 2026 – David Berger (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(24,'B2026-0010',1,6,6,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-14 (Saphir (D. Berger)) – David Berger',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(25,'B2026-0011',1,60,60,2026,'beitrag','Mitgliedsbeitrag 2026 – David Lang (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,3,'2026-11-30',NULL,'2026-11-30 22:20:18'),
(26,'B2026-0011',1,60,60,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-56 (Wasserfloh (D. Lang)) – David Lang',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,3,'2026-11-30',NULL,'2026-11-30 22:20:18'),
(27,'B2026-0012',1,70,70,2026,'beitrag','Mitgliedsbeitrag 2026 – David Weiß (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(28,'B2026-0013',1,35,35,2026,'beitrag','Mitgliedsbeitrag 2026 – Elke Dietrich (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(29,'B2026-0013',1,35,35,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-07 (Lisbeth (E. Dietrich)) – Elke Dietrich',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(30,'B2026-0014',1,24,24,2026,'beitrag','Mitgliedsbeitrag 2026 – Emil Becker (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(31,'B2026-0015',1,96,96,2026,'beitrag','Mitgliedsbeitrag 2026 – Emil Kaiser (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(32,'B2026-0015',1,96,96,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-57 (Libelle (E. Kaiser)) – Emil Kaiser',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(33,'B2026-0016',1,50,50,2026,'beitrag','Mitgliedsbeitrag 2026 – Emil Krause (Jugendmitglied)',45.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(34,'B2026-0017',1,22,22,2026,'beitrag','Mitgliedsbeitrag 2026 – Emil Schmidt (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(35,'B2026-0018',1,32,32,2026,'beitrag','Mitgliedsbeitrag 2026 – Felix Wagner (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(36,'B2026-0019',1,18,18,2026,'beitrag','Mitgliedsbeitrag 2026 – Florian Albrecht (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(37,'B2026-0019',1,18,18,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-04 (Nova (F. Albrecht)) – Florian Albrecht',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(38,'B2026-0020',1,56,56,2026,'beitrag','Mitgliedsbeitrag 2026 – Florian Eberle (Passives Mitglied)',53.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(39,'B2026-0021',1,19,19,2026,'beitrag','Mitgliedsbeitrag 2026 – Franziska Zimmermann (Passives Mitglied)',53.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(40,'B2026-0022',1,41,41,2026,'beitrag','Mitgliedsbeitrag 2026 – Frieda Berger (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(41,'B2026-0023',1,17,17,2026,'beitrag','Mitgliedsbeitrag 2026 – Frieda Köhler (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(42,'B2026-0023',1,17,17,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-48 (Sonnenschein (F. Köhler)) – Frieda Köhler',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(43,'B2026-0024',1,63,63,2026,'beitrag','Mitgliedsbeitrag 2026 – Frieda Wolf (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(44,'B2026-0024',1,63,63,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-60 (Vega (F. Wolf)) – Frieda Wolf',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(45,'B2026-0025',1,75,75,2026,'beitrag','Mitgliedsbeitrag 2026 – Ida Albrecht (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(46,'B2026-0026',1,97,97,2026,'beitrag','Mitgliedsbeitrag 2026 – Ida Baumann (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(47,'B2026-0026',1,97,97,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-21 (Fischotter (I. Baumann)) – Ida Baumann',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(48,'B2026-0026',1,97,97,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-35 (Kiesel (I. Baumann)) – Ida Baumann',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(49,'B2026-0027',1,64,64,2026,'beitrag','Mitgliedsbeitrag 2026 – Jan Schmidt (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(50,'B2026-0028',1,29,29,2026,'beitrag','Mitgliedsbeitrag 2026 – Johanna Dietrich (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(51,'B2026-0028',1,29,29,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-39 (Mira (J. Dietrich)) – Johanna Dietrich',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(52,'B2026-0029',1,31,31,2026,'beitrag','Mitgliedsbeitrag 2026 – Johanna Wolf (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(53,'B2026-0029',1,31,31,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-18 (Trude (J. Wolf)) – Johanna Wolf',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(54,'B2026-0030',1,62,62,2026,'beitrag','Mitgliedsbeitrag 2026 – Jonas Baumann (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(55,'B2026-0031',1,26,26,2026,'beitrag','Mitgliedsbeitrag 2026 – Jürgen Hartmann (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(56,'B2026-0032',1,43,43,2026,'beitrag','Mitgliedsbeitrag 2026 – Katharina Brandt (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(57,'B2026-0032',1,43,43,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-49 (Bodenseeperle (K. Brandt)) – Katharina Brandt',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(58,'B2026-0033',1,47,47,2026,'beitrag','Mitgliedsbeitrag 2026 – Katharina Klein (Passives Mitglied)',53.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(59,'B2026-0034',1,83,83,2026,'beitrag','Mitgliedsbeitrag 2026 – Kerstin Bühler (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(60,'B2026-0034',1,83,83,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-31 (Blauer Blitz (K. Bühler)) – Kerstin Bühler',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(61,'B2026-0035',1,99,99,2026,'beitrag','Mitgliedsbeitrag 2026 – Kerstin Fuchs (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(62,'B2026-0036',1,98,98,2026,'beitrag','Mitgliedsbeitrag 2026 – Klaus Kühn (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(63,'B2026-0037',1,100,100,2026,'beitrag','Mitgliedsbeitrag 2026 – Klaus Werner (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(64,'B2026-0038',1,92,92,2026,'beitrag','Mitgliedsbeitrag 2026 – Konstantin Dietrich (Passives Mitglied)',53.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(65,'B2026-0039',1,46,46,2026,'beitrag','Mitgliedsbeitrag 2026 – Konstantin Lang (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(66,'B2026-0040',1,4,4,2026,'beitrag','Mitgliedsbeitrag 2026 – Konstantin Müller (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(67,'B2026-0041',1,10,10,2026,'beitrag','Mitgliedsbeitrag 2026 – Konstantin Werner (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(68,'B2026-0041',1,10,10,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-37 (Hummel (K. Werner)) – Konstantin Werner',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(69,'B2026-0041',1,10,10,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-58 (Freiheit (K. Werner)) – Konstantin Werner',75.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(70,'B2026-0042',1,77,77,2026,'beitrag','Mitgliedsbeitrag 2026 – Laura Schwarz (Passives Mitglied)',53.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(71,'B2026-0043',1,59,59,2026,'beitrag','Mitgliedsbeitrag 2026 – Lea Berger (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(72,'B2026-0043',1,59,59,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-03 (Speedy (L. Berger)) – Lea Berger',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(73,'B2026-0044',1,53,53,2026,'beitrag','Mitgliedsbeitrag 2026 – Lea Brandt (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(74,'B2026-0045',1,11,11,2026,'beitrag','Mitgliedsbeitrag 2026 – Lea Hofmann (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(75,'B2026-0045',1,11,11,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-40 (Lady Lake (L. Hofmann)) – Lea Hofmann',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(76,'B2026-0046',1,85,85,2026,'beitrag','Mitgliedsbeitrag 2026 – Lea Schulz (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(77,'B2026-0046',1,85,85,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-15 (Albatros (L. Schulz)) – Lea Schulz',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(78,'B2026-0047',1,39,39,2026,'beitrag','Mitgliedsbeitrag 2026 – Lea Schwarz (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(79,'B2026-0047',1,39,39,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-44 (Schneewittchen (L. Schwarz)) – Lea Schwarz',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(80,'B2026-0048',1,79,79,2026,'beitrag','Mitgliedsbeitrag 2026 – Lisa Berger (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(81,'B2026-0048',1,79,79,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-25 (Rakete (L. Berger)) – Lisa Berger',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(82,'B2026-0048',1,79,79,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-29 (Silberfisch (L. Berger)) – Lisa Berger',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(83,'B2026-0049',1,95,95,2026,'beitrag','Mitgliedsbeitrag 2026 – Lisa Zimmermann (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(84,'B2026-0050',1,34,34,2026,'beitrag','Mitgliedsbeitrag 2026 – Lukas Wehrle (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(85,'B2026-0050',1,34,34,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-30 (Querkopf (L. Wehrle)) – Lukas Wehrle',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(86,'B2026-0051',1,15,15,2026,'beitrag','Mitgliedsbeitrag 2026 – Marie Neumann (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(87,'B2026-0051',1,15,15,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-12 (Panther (M. Neumann)) – Marie Neumann',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(88,'B2026-0051',1,15,15,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-26 (Otter (M. Neumann)) – Marie Neumann',75.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(89,'B2026-0052',1,5,5,2026,'beitrag','Mitgliedsbeitrag 2026 – Marie Riedlinger (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(90,'B2026-0053',1,74,74,2026,'beitrag','Mitgliedsbeitrag 2026 – Markus Fuchs (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(91,'B2026-0054',1,55,55,2026,'beitrag','Mitgliedsbeitrag 2026 – Mia Gnädinger (Jugendmitglied)',45.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(92,'B2026-0055',1,33,33,2026,'beitrag','Mitgliedsbeitrag 2026 – Mia Roth (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(93,'B2026-0056',1,45,45,2026,'beitrag','Mitgliedsbeitrag 2026 – Mia Schulz (Jugendmitglied)',45.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(94,'B2026-0056',1,45,45,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-06 (Brise (M. Schulz)) – Mia Schulz',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(95,'B2026-0056',1,45,45,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-41 (Smaragd (M. Schulz)) – Mia Schulz',75.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(96,'B2026-0057',1,21,21,2026,'beitrag','Mitgliedsbeitrag 2026 – Mia Schwarz (Ermäßigt)',65.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(97,'B2026-0058',1,67,67,2026,'beitrag','Mitgliedsbeitrag 2026 – Mia Vogel (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(98,'B2026-0059',1,84,84,2026,'beitrag','Mitgliedsbeitrag 2026 – Michael Weber (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(99,'B2026-0059',1,84,84,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-05 (Seestern (M. Weber)) – Michael Weber',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(100,'B2026-0059',1,84,84,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-47 (Kompass (M. Weber)) – Michael Weber',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(101,'B2026-0060',1,71,71,2026,'beitrag','Mitgliedsbeitrag 2026 – Monika Störk (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(102,'B2026-0061',1,40,40,2026,'beitrag','Mitgliedsbeitrag 2026 – Moritz Eberle (Ehrenmitglied)',0.00,'2026-03-01','bezahlt','2026-03-01','kostenfrei',NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(103,'B2026-0061',1,40,40,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-24 (Kalle (M. Eberle)) – Moritz Eberle',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(104,'B2026-0061',1,40,40,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-53 (Pirat (M. Eberle)) – Moritz Eberle',75.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(105,'B2026-0062',1,30,30,2026,'beitrag','Mitgliedsbeitrag 2026 – Moritz Riedlinger (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(106,'B2026-0062',1,30,30,2026,'aufnahme','Aufnahmegebühr – Moritz Riedlinger (1. Rate)',125.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(107,'B2026-0062',1,30,30,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-11 (Strudel (M. Riedlinger)) – Moritz Riedlinger',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(108,'B2026-0062',1,30,30,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-51 (Flaschenpost (M. Riedlinger)) – Moritz Riedlinger',75.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(109,'B2026-0063',1,9,9,2026,'beitrag','Mitgliedsbeitrag 2026 – Nina Dietrich (Passives Mitglied)',53.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(110,'B2026-0064',1,12,12,2026,'beitrag','Mitgliedsbeitrag 2026 – Noah Huber (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(111,'B2026-0064',1,12,12,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-43 (Nordlicht (N. Huber)) – Noah Huber',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(112,'B2026-0065',1,52,52,2026,'beitrag','Mitgliedsbeitrag 2026 – Noah Kaiser (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(113,'B2026-0065',1,52,52,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-38 (Delfin (N. Kaiser)) – Noah Kaiser',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(114,'B2026-0066',1,82,82,2026,'beitrag','Mitgliedsbeitrag 2026 – Oskar Albrecht (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(115,'B2026-0067',1,94,94,2026,'beitrag','Mitgliedsbeitrag 2026 – Oskar Kaiser (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(116,'B2026-0067',1,94,94,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-20 (Ella (O. Kaiser)) – Oskar Kaiser',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(117,'B2026-0068',1,76,76,2026,'beitrag','Mitgliedsbeitrag 2026 – Oskar Weber (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(118,'B2026-0068',1,76,76,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-22 (Biber (O. Weber)) – Oskar Weber',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(119,'B2026-0069',1,44,44,2026,'beitrag','Mitgliedsbeitrag 2026 – Paul Hofmann (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(120,'B2026-0069',1,44,44,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-02 (Neptun (P. Hofmann)) – Paul Hofmann',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(121,'B2026-0070',1,80,80,2026,'beitrag','Mitgliedsbeitrag 2026 – Paul Wagner (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(122,'B2026-0071',1,69,69,2026,'beitrag','Mitgliedsbeitrag 2026 – Paula Schwarz (Jugendmitglied)',45.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(123,'B2026-0072',1,13,13,2026,'beitrag','Mitgliedsbeitrag 2026 – Paula Vogel (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(124,'B2026-0072',1,13,13,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-52 (Stella (P. Vogel)) – Paula Vogel',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(125,'B2026-0073',1,36,36,2026,'beitrag','Mitgliedsbeitrag 2026 – Peter Fuchs (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(126,'B2026-0074',1,86,86,2026,'beitrag','Mitgliedsbeitrag 2026 – Peter Klein (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(127,'B2026-0075',1,42,42,2026,'beitrag','Mitgliedsbeitrag 2026 – Peter Wolf (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(128,'B2026-0076',1,37,37,2026,'beitrag','Mitgliedsbeitrag 2026 – Petra Fuchs (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(129,'B2026-0077',1,28,28,2026,'beitrag','Mitgliedsbeitrag 2026 – Philipp Schmidt (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(130,'B2026-0078',1,14,14,2026,'beitrag','Mitgliedsbeitrag 2026 – Ralf Berger (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(131,'B2026-0078',1,14,14,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-08 (Bella (R. Berger)) – Ralf Berger',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(132,'B2026-0078',1,14,14,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-16 (Polarstern (R. Berger)) – Ralf Berger',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(133,'B2026-0079',1,88,88,2026,'beitrag','Mitgliedsbeitrag 2026 – Ralf Berger (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(134,'B2026-0079',1,88,88,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-01 (Bummler (R. Berger)) – Ralf Berger',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(135,'B2026-0079',1,88,88,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-10 (Triton (R. Berger)) – Ralf Berger',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(136,'B2026-0079',1,88,88,2026,'lager','Bootslagerplatz 3: Privatlager, Platz P-32 (Kiel (R. Berger)) – Ralf Berger',100.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(137,'B2026-0080',1,65,65,2026,'beitrag','Mitgliedsbeitrag 2026 – Ronja Klein (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(138,'B2026-0081',1,57,57,2026,'beitrag','Mitgliedsbeitrag 2026 – Sabine Koch (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(139,'B2026-0082',1,27,27,2026,'beitrag','Mitgliedsbeitrag 2026 – Sabine Pfeiffer (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(140,'B2026-0082',1,27,27,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-50 (Juno (S. Pfeiffer)) – Sabine Pfeiffer',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(141,'B2026-0083',1,25,25,2026,'beitrag','Mitgliedsbeitrag 2026 – Sarah Frank (Erwachsener)',90.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(142,'B2026-0084',1,72,72,2026,'beitrag','Mitgliedsbeitrag 2026 – Simon Becker (Ehrenmitglied)',0.00,'2026-03-01','bezahlt','2026-03-01','kostenfrei',NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(143,'B2026-0084',1,72,72,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-36 (Mücke (S. Becker)) – Simon Becker',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(144,'B2026-0084',1,72,72,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-45 (Treibholz (S. Becker)) – Simon Becker',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(145,'B2026-0085',1,20,20,2026,'beitrag','Mitgliedsbeitrag 2026 – Simon Schmidt (Ermäßigt)',65.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(146,'B2026-0085',1,20,20,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-19 (Tramp (S. Schmidt)) – Simon Schmidt',50.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(147,'B2026-0086',1,8,8,2026,'beitrag','Mitgliedsbeitrag 2026 – Stefan Frank (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(148,'B2026-0087',1,49,49,2026,'beitrag','Mitgliedsbeitrag 2026 – Theresa Schröder (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(149,'B2026-0088',1,89,89,2026,'beitrag','Mitgliedsbeitrag 2026 – Theresa Vogel (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(150,'B2026-0088',1,89,89,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-28 (Flotte Lotte (T. Vogel)) – Theresa Vogel',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(151,'B2026-0089',1,90,90,2026,'beitrag','Mitgliedsbeitrag 2026 – Thomas Graf (Passives Mitglied)',53.00,'2026-03-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(152,'B2026-0090',1,66,66,2026,'beitrag','Mitgliedsbeitrag 2026 – Uwe Maier (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(153,'B2026-0090',1,66,66,2026,'lager','Bootslagerplatz 1: Privatlager, Platz P-09 (Wellenbrecher (U. Maier)) – Uwe Maier',50.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(154,'B2026-0090',1,66,66,2026,'lager','Bootslagerplatz 2: Privatlager, Platz P-42 (Zora (U. Maier)) – Uwe Maier',75.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(155,'B2026-0091',1,78,78,2026,'beitrag','Mitgliedsbeitrag 2026 – Uwe Schneider (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(156,'B2026-0092',1,87,87,2026,'beitrag','Mitgliedsbeitrag 2026 – Vera Lang (Erwachsener)',90.00,'2026-03-01','bezahlt','2026-12-08','lastschrift','2026-11-30 22:20:21',NULL,0,NULL,NULL,'2026-11-30 22:20:18'),
(157,'B2026-0011',NULL,60,NULL,2026,'mahngebuehr','Mahngebühr (2. Stufe)',12.00,'2026-12-14','offen',NULL,NULL,NULL,NULL,3,'2026-11-30',NULL,'2026-11-30 22:20:41'),
(158,'B2026-0011',NULL,60,NULL,2026,'mahngebuehr','Mahngebühr (3. Stufe)',12.00,'2026-12-14','offen',NULL,NULL,NULL,NULL,3,'2026-11-30',NULL,'2026-11-30 22:20:41'),
(159,'B2026-0001',NULL,23,NULL,2026,'bankgebuehr','Bankgebühr Rücklastschrift vom 10.12.2026',3.50,'2026-12-10','offen',NULL,NULL,NULL,'2026-12-10',0,NULL,NULL,'2026-11-30 22:20:43'),
(160,'A2026-0001',2,30,30,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Moritz Riedlinger: 10 h fehlend',200.00,'2027-01-01','storniert',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:20:44'),
(161,'A2026-0002',3,18,18,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Florian Albrecht: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(162,'A2026-0003',3,75,75,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Ida Albrecht: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(163,'A2026-0004',3,82,82,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Oskar Albrecht: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(164,'A2026-0005',3,97,97,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Ida Baumann: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(165,'A2026-0006',3,62,62,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Jonas Baumann: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(166,'A2026-0007',3,24,24,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Emil Becker: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(167,'A2026-0008',3,6,6,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – David Berger: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(168,'A2026-0009',3,59,59,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Lea Berger: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(169,'A2026-0010',3,79,79,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Lisa Berger: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(170,'A2026-0011',3,14,14,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Ralf Berger: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(171,'A2026-0012',3,88,88,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Ralf Berger: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(172,'A2026-0013',3,43,43,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Katharina Brandt: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(173,'A2026-0014',3,53,53,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Lea Brandt: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(174,'A2026-0015',3,1,16,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Paul Brandt: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(175,'A2026-0016',3,73,73,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Birgit Bühler: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(176,'A2026-0017',3,83,83,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Kerstin Bühler: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(177,'A2026-0018',3,35,35,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Elke Dietrich: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(178,'A2026-0019',3,29,29,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Johanna Dietrich: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(179,'A2026-0020',3,25,25,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Sarah Frank: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(180,'A2026-0021',3,99,99,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Kerstin Fuchs: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(181,'A2026-0022',3,74,74,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Markus Fuchs: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(182,'A2026-0023',3,36,36,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Peter Fuchs: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(183,'A2026-0024',3,37,37,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Petra Fuchs: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(184,'A2026-0025',3,26,26,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Jürgen Hartmann: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(185,'A2026-0026',3,11,11,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Lea Hofmann: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(186,'A2026-0027',3,12,12,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Noah Huber: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(187,'A2026-0028',3,96,96,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Emil Kaiser: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(188,'A2026-0029',3,86,86,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Peter Klein: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(189,'A2026-0030',3,65,65,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Ronja Klein: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(190,'A2026-0031',3,57,57,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Sabine Koch: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(191,'A2026-0032',3,17,17,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Frieda Köhler: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(192,'A2026-0033',3,50,50,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Emil Krause: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(193,'A2026-0034',3,98,98,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Klaus Kühn: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(194,'A2026-0035',3,60,60,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – David Lang: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(195,'A2026-0036',3,46,46,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Konstantin Lang: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(196,'A2026-0037',3,66,66,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Uwe Maier: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(197,'A2026-0038',3,5,5,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Marie Riedlinger: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(198,'A2026-0039',3,30,30,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Moritz Riedlinger: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(199,'A2026-0040',3,33,33,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Mia Roth: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(200,'A2026-0041',3,22,22,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Emil Schmidt: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(201,'A2026-0042',3,64,64,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Jan Schmidt: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(202,'A2026-0043',3,28,28,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Philipp Schmidt: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(203,'A2026-0044',3,20,20,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Simon Schmidt: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(204,'A2026-0045',3,78,78,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Uwe Schneider: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(205,'A2026-0046',3,21,21,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Mia Schwarz: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(206,'A2026-0047',3,3,3,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Clara Sportwart: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(207,'A2026-0048',3,58,58,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Andreas Störk: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(208,'A2026-0049',3,71,71,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Monika Störk: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(209,'A2026-0050',3,13,13,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Paula Vogel: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(210,'A2026-0051',3,89,89,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Theresa Vogel: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(211,'A2026-0052',3,61,61,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Andrea Wagner: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(212,'A2026-0053',3,32,32,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Felix Wagner: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(213,'A2026-0054',3,80,80,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Paul Wagner: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(214,'A2026-0055',3,84,84,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Michael Weber: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(215,'A2026-0056',3,34,34,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Lukas Wehrle: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(216,'A2026-0057',3,51,51,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Anna Weiß: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(217,'A2026-0058',3,70,70,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – David Weiß: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(218,'A2026-0059',3,100,100,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Klaus Werner: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15'),
(219,'A2026-0060',3,10,10,2026,'arbeitsstunden','Ersatz Arbeitsstunden 2026 – Konstantin Werner: 10 h fehlend',200.00,'2027-01-01','offen',NULL,NULL,NULL,NULL,0,NULL,NULL,'2026-11-30 22:21:15');
/*!40000 ALTER TABLE `vv_forderungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_gebuehren`
--

DROP TABLE IF EXISTS `vv_gebuehren`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_gebuehren` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `typ` varchar(30) NOT NULL COMMENT 'lager|spind|arbeitsstunde|mahnung|familie_deckel|familie_aufnahme',
  `staffel` int(11) NOT NULL DEFAULT 1,
  `betrag` decimal(10,2) NOT NULL,
  `gueltig_ab` date NOT NULL,
  `beschluss` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `typ` (`typ`,`staffel`,`gueltig_ab`)
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_gebuehren`
--

LOCK TABLES `vv_gebuehren` WRITE;
/*!40000 ALTER TABLE `vv_gebuehren` DISABLE KEYS */;
INSERT INTO `vv_gebuehren` VALUES
(1,'lager',1,50.00,'2025-01-01','BGO § 10'),
(2,'lager',2,75.00,'2025-01-01','BGO § 10'),
(3,'lager',3,100.00,'2025-01-01','BGO § 10'),
(4,'spind',1,25.00,'2025-01-01','BGO § 11'),
(5,'arbeitsstunde',1,20.00,'2025-01-01','Vorstandssitzung 06.03.2025 (BGO § 9)'),
(6,'mahnung',1,12.00,'2025-01-01','BGO § 6'),
(7,'familie_deckel',1,210.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)'),
(8,'familie_aufnahme',1,350.00,'2025-01-01','JHV 16.03.2025 (BGO § 4)');
/*!40000 ALTER TABLE `vv_gebuehren` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_laeufe`
--

DROP TABLE IF EXISTS `vv_laeufe`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_laeufe` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `typ` enum('beitrag','arbeitsstunden','sonstig') NOT NULL,
  `jahr` int(11) NOT NULL,
  `faellig_am` date NOT NULL,
  `anzahl` int(11) NOT NULL DEFAULT 0,
  `summe` decimal(12,2) NOT NULL DEFAULT 0.00,
  `storniert` tinyint(1) NOT NULL DEFAULT 0,
  `erstellt_am` datetime DEFAULT current_timestamp(),
  `erstellt_von` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_laeufe`
--

LOCK TABLES `vv_laeufe` WRITE;
/*!40000 ALTER TABLE `vv_laeufe` DISABLE KEYS */;
INSERT INTO `vv_laeufe` VALUES
(1,'beitrag',2026,'2026-03-01',92,10764.00,0,'2026-11-30 22:20:18','Anna Vorstand'),
(2,'arbeitsstunden',2026,'2027-01-01',1,200.00,1,'2026-11-30 22:20:44','Anna Vorstand'),
(3,'arbeitsstunden',2026,'2027-01-01',59,11800.00,0,'2026-11-30 22:21:15','Anna Vorstand');
/*!40000 ALTER TABLE `vv_laeufe` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_lagerplaetze`
--

DROP TABLE IF EXISTS `vv_lagerplaetze`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_lagerplaetze` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `typ` enum('boot','spind') NOT NULL DEFAULT 'boot',
  `bezeichnung` varchar(100) NOT NULL,
  `bereich` varchar(80) DEFAULT NULL,
  `boat_id` int(11) DEFAULT NULL COMMENT 'Fahrtenbuch boats.id (Privatboot)',
  `member_id` int(11) DEFAULT NULL COMMENT 'Mieter (bei Spind oder Platz ohne Boot)',
  `seit` date DEFAULT NULL,
  `notiz` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `member_id` (`member_id`),
  KEY `boat_id` (`boat_id`)
) ENGINE=InnoDB AUTO_INCREMENT=61 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_lagerplaetze`
--

LOCK TABLES `vv_lagerplaetze` WRITE;
/*!40000 ALTER TABLE `vv_lagerplaetze` DISABLE KEYS */;
INSERT INTO `vv_lagerplaetze` VALUES
(1,'boot','Privatlager, Platz P-01','Privatlager',41,NULL,'2026-11-30',NULL),
(2,'boot','Privatlager, Platz P-02','Privatlager',42,NULL,'2026-11-30',NULL),
(3,'boot','Privatlager, Platz P-03','Privatlager',43,NULL,'2026-11-30',NULL),
(4,'boot','Privatlager, Platz P-04','Privatlager',44,NULL,'2026-11-30',NULL),
(5,'boot','Privatlager, Platz P-05','Privatlager',45,NULL,'2026-11-30',NULL),
(6,'boot','Privatlager, Platz P-06','Privatlager',46,NULL,'2026-11-30',NULL),
(7,'boot','Privatlager, Platz P-07','Privatlager',47,NULL,'2026-11-30',NULL),
(8,'boot','Privatlager, Platz P-08','Privatlager',48,NULL,'2026-11-30',NULL),
(9,'boot','Privatlager, Platz P-09','Privatlager',49,NULL,'2026-11-30',NULL),
(10,'boot','Privatlager, Platz P-10','Privatlager',50,NULL,'2026-11-30',NULL),
(11,'boot','Privatlager, Platz P-11','Privatlager',51,NULL,'2026-11-30',NULL),
(12,'boot','Privatlager, Platz P-12','Privatlager',52,NULL,'2026-11-30',NULL),
(13,'boot','Privatlager, Platz P-13','Privatlager',53,NULL,'2026-11-30',NULL),
(14,'boot','Privatlager, Platz P-14','Privatlager',54,NULL,'2026-11-30',NULL),
(15,'boot','Privatlager, Platz P-15','Privatlager',55,NULL,'2026-11-30',NULL),
(16,'boot','Privatlager, Platz P-16','Privatlager',56,NULL,'2026-11-30',NULL),
(17,'boot','Privatlager, Platz P-17','Privatlager',57,NULL,'2026-11-30',NULL),
(18,'boot','Privatlager, Platz P-18','Privatlager',58,NULL,'2026-11-30',NULL),
(19,'boot','Privatlager, Platz P-19','Privatlager',59,NULL,'2026-11-30',NULL),
(20,'boot','Privatlager, Platz P-20','Privatlager',60,NULL,'2026-11-30',NULL),
(21,'boot','Privatlager, Platz P-21','Privatlager',61,NULL,'2026-11-30',NULL),
(22,'boot','Privatlager, Platz P-22','Privatlager',62,NULL,'2026-11-30',NULL),
(23,'boot','Privatlager, Platz P-23','Privatlager',63,NULL,'2026-11-30',NULL),
(24,'boot','Privatlager, Platz P-24','Privatlager',64,NULL,'2026-11-30',NULL),
(25,'boot','Privatlager, Platz P-25','Privatlager',65,NULL,'2026-11-30',NULL),
(26,'boot','Privatlager, Platz P-26','Privatlager',66,NULL,'2026-11-30',NULL),
(27,'boot','Privatlager, Platz P-27','Privatlager',67,NULL,'2026-11-30',NULL),
(28,'boot','Privatlager, Platz P-28','Privatlager',68,NULL,'2026-11-30',NULL),
(29,'boot','Privatlager, Platz P-29','Privatlager',69,NULL,'2026-11-30',NULL),
(30,'boot','Privatlager, Platz P-30','Privatlager',70,NULL,'2026-11-30',NULL),
(31,'boot','Privatlager, Platz P-31','Privatlager',71,NULL,'2026-11-30',NULL),
(32,'boot','Privatlager, Platz P-32','Privatlager',72,NULL,'2026-11-30',NULL),
(33,'boot','Privatlager, Platz P-33','Privatlager',73,NULL,'2026-11-30',NULL),
(34,'boot','Privatlager, Platz P-34','Privatlager',74,NULL,'2026-11-30',NULL),
(35,'boot','Privatlager, Platz P-35','Privatlager',75,NULL,'2026-11-30',NULL),
(36,'boot','Privatlager, Platz P-36','Privatlager',76,NULL,'2026-11-30',NULL),
(37,'boot','Privatlager, Platz P-37','Privatlager',77,NULL,'2026-11-30',NULL),
(38,'boot','Privatlager, Platz P-38','Privatlager',78,NULL,'2026-11-30',NULL),
(39,'boot','Privatlager, Platz P-39','Privatlager',79,NULL,'2026-11-30',NULL),
(40,'boot','Privatlager, Platz P-40','Privatlager',80,NULL,'2026-11-30',NULL),
(41,'boot','Privatlager, Platz P-41','Privatlager',81,NULL,'2026-11-30',NULL),
(42,'boot','Privatlager, Platz P-42','Privatlager',82,NULL,'2026-11-30',NULL),
(43,'boot','Privatlager, Platz P-43','Privatlager',83,NULL,'2026-11-30',NULL),
(44,'boot','Privatlager, Platz P-44','Privatlager',84,NULL,'2026-11-30',NULL),
(45,'boot','Privatlager, Platz P-45','Privatlager',85,NULL,'2026-11-30',NULL),
(46,'boot','Privatlager, Platz P-46','Privatlager',86,NULL,'2026-11-30',NULL),
(47,'boot','Privatlager, Platz P-47','Privatlager',87,NULL,'2026-11-30',NULL),
(48,'boot','Privatlager, Platz P-48','Privatlager',88,NULL,'2026-11-30',NULL),
(49,'boot','Privatlager, Platz P-49','Privatlager',89,NULL,'2026-11-30',NULL),
(50,'boot','Privatlager, Platz P-50','Privatlager',90,NULL,'2026-11-30',NULL),
(51,'boot','Privatlager, Platz P-51','Privatlager',91,NULL,'2026-11-30',NULL),
(52,'boot','Privatlager, Platz P-52','Privatlager',92,NULL,'2026-11-30',NULL),
(53,'boot','Privatlager, Platz P-53','Privatlager',93,NULL,'2026-11-30',NULL),
(54,'boot','Privatlager, Platz P-54','Privatlager',94,NULL,'2026-11-30',NULL),
(55,'boot','Privatlager, Platz P-55','Privatlager',95,NULL,'2026-11-30',NULL),
(56,'boot','Privatlager, Platz P-56','Privatlager',96,NULL,'2026-11-30',NULL),
(57,'boot','Privatlager, Platz P-57','Privatlager',97,NULL,'2026-11-30',NULL),
(58,'boot','Privatlager, Platz P-58','Privatlager',98,NULL,'2026-11-30',NULL),
(59,'boot','Privatlager, Platz P-59','Privatlager',99,NULL,'2026-11-30',NULL),
(60,'boot','Privatlager, Platz P-60','Privatlager',100,NULL,'2026-11-30',NULL);
/*!40000 ALTER TABLE `vv_lagerplaetze` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_mahnungen`
--

DROP TABLE IF EXISTS `vv_mahnungen`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_mahnungen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `rechnungsnr` varchar(30) NOT NULL,
  `zahler_id` int(11) NOT NULL,
  `stufe` tinyint(4) NOT NULL,
  `datum` date NOT NULL,
  `betrag_offen` decimal(10,2) NOT NULL,
  `gebuehr` decimal(10,2) NOT NULL DEFAULT 0.00,
  `erstellt_von` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_mahnungen`
--

LOCK TABLES `vv_mahnungen` WRITE;
/*!40000 ALTER TABLE `vv_mahnungen` DISABLE KEYS */;
INSERT INTO `vv_mahnungen` VALUES
(1,'B2026-0011',60,1,'2026-11-30',140.00,0.00,'Anna Vorstand'),
(2,'B2026-0011',60,2,'2026-11-30',152.00,12.00,'Anna Vorstand'),
(3,'B2026-0011',60,3,'2026-11-30',164.00,12.00,'Anna Vorstand');
/*!40000 ALTER TABLE `vv_mahnungen` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_mitglieder`
--

DROP TABLE IF EXISTS `vv_mitglieder`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_mitglieder` (
  `member_id` int(11) NOT NULL COMMENT 'Fahrtenbuch members.id',
  `art` varchar(30) NOT NULL DEFAULT 'erwachsen',
  `geschlecht` enum('m','w','d') DEFAULT NULL,
  `geburtsdatum` date DEFAULT NULL,
  `eintritt` date DEFAULT NULL,
  `austritt` date DEFAULT NULL,
  `kuendigung_eingang` date DEFAULT NULL,
  `austritt_grund` varchar(120) DEFAULT NULL,
  `strasse` varchar(150) DEFAULT NULL,
  `plz` varchar(10) DEFAULT NULL,
  `ort` varchar(100) DEFAULT NULL,
  `land` varchar(2) NOT NULL DEFAULT 'DE',
  `telefon` varchar(50) DEFAULT NULL,
  `familie_id` int(11) DEFAULT NULL,
  `zahlungsart` enum('lastschrift','ueberweisung') NOT NULL DEFAULT 'lastschrift',
  `kontoinhaber` varchar(120) DEFAULT NULL COMMENT 'leer = Mitglied selbst; bei Minderjährigen Erziehungsberechtigte',
  `iban` varchar(34) DEFAULT NULL,
  `bic` varchar(11) DEFAULT NULL,
  `mandatsreferenz` varchar(35) DEFAULT NULL,
  `mandat_datum` date DEFAULT NULL,
  `mandat_erstlastschrift` tinyint(1) NOT NULL DEFAULT 1 COMMENT '1 = noch nie eingezogen (FRST)',
  `befreiung_grund` varchar(80) DEFAULT NULL COMMENT 'Vorstand, Partner Vorstand, Härtefall …',
  `befreiung_bis` date DEFAULT NULL,
  `nachweis_bis` date DEFAULT NULL COMMENT 'Ermäßigung: Nachweis Ausbildung/Studium gültig bis',
  `aufnahme_status` enum('offen','rate1','bezahlt','keine') NOT NULL DEFAULT 'bezahlt',
  `aufnahme_raten` tinyint(4) NOT NULL DEFAULT 1,
  `arbeit_befreit` varchar(80) DEFAULT NULL COMMENT 'Grund für Befreiung von Arbeitsstunden',
  `ehrungen` varchar(255) DEFAULT NULL,
  `notizen` text DEFAULT NULL,
  `geaendert_am` datetime DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `geaendert_von` varchar(120) DEFAULT NULL,
  PRIMARY KEY (`member_id`),
  KEY `familie_id` (`familie_id`),
  KEY `art` (`art`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_mitglieder`
--

LOCK TABLES `vv_mitglieder` WRITE;
/*!40000 ALTER TABLE `vv_mitglieder` DISABLE KEYS */;
INSERT INTO `vv_mitglieder` VALUES
(1,'erwachsen','w','1961-11-04','2009-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 142 1924',1,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1001','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(2,'erwachsen','m','1952-10-01','1992-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 472 0356',1,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1002','2024-01-15',1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(3,'erwachsen','w','1977-10-10','2015-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 186 5521',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1003','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(4,'erwachsen','m','1956-01-17','1998-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 722 5207',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1004','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(5,'erwachsen','w','1967-09-08','2021-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 781 4724',NULL,'lastschrift',NULL,NULL,NULL,'MV-1005',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(6,'erwachsen','m','1967-10-23','2004-06-01','2027-12-31','2026-10-15','Kündigung',NULL,NULL,NULL,'DE','0151 699 2463',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1006','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(7,'jugend','w','2014-02-03','1987-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 679 7439',1,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1007','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(8,'erwachsen','m','1952-05-06','2010-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 353 0063',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1008','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(9,'passiv','w','1982-08-06','1993-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 809 6071',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1009','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(10,'erwachsen','m','1990-06-03','2016-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 340 1357',NULL,'lastschrift',NULL,NULL,NULL,'MV-1010',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(11,'erwachsen','w','1993-08-02','1999-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 270 6231',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1011','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(12,'erwachsen','m','1987-09-12','2022-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 749 9280',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1012','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(13,'erwachsen','w','1988-09-28','2005-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 137 5317',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1013','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(14,'erwachsen','m','1963-07-23','1988-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 499 3823',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1014','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(15,'erwachsen','w','1959-06-02','2011-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 883 8487',NULL,'lastschrift',NULL,NULL,NULL,'MV-1015',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(16,'jugend','m','2008-08-07','1994-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 562 8850',1,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1016','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(17,'erwachsen','w','1996-06-20','2017-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 680 3186',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1017','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(18,'erwachsen','m','1967-11-20','2000-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 375 7196',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1018','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(19,'passiv','w','1984-10-18','2023-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 654 4998',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1019','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(20,'ermaessigt','m','1967-03-06','2006-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 171 8510',NULL,'lastschrift',NULL,NULL,NULL,'MV-1020',NULL,1,NULL,NULL,'2027-09-30','bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(21,'ermaessigt','w','1997-04-25','1989-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 485 3547',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1021','2024-01-15',0,NULL,NULL,'2027-09-30','bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(22,'erwachsen','m','1997-05-06','2012-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 841 8471',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1022','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(23,'passiv','w','1959-10-28','1995-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 873 6170',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1023','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(24,'erwachsen','m','1992-08-28','2018-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 595 6160',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1024','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(25,'erwachsen','w','1997-12-26','2001-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 269 7847',NULL,'lastschrift',NULL,NULL,NULL,'MV-1025',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(26,'erwachsen','m','1993-09-04','2024-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 556 9632',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1026','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(27,'erwachsen','w','1961-06-23','2007-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 944 9200',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1027','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(28,'erwachsen','m','1980-01-26','1990-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 520 5540',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1028','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(29,'erwachsen','w','1976-03-02','2013-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 510 3816',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1029','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(30,'erwachsen','m','1972-12-21','2026-05-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 177 9668',NULL,'lastschrift',NULL,NULL,NULL,'MV-1030',NULL,1,NULL,NULL,NULL,'rate1',2,NULL,NULL,NULL,'2026-11-30 22:20:18',NULL),
(31,'erwachsen','w','1960-03-05','2019-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 236 0602',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1031','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(32,'erwachsen','m','2000-10-03','2002-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 599 1472',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1032','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(33,'erwachsen','w','1999-03-24','2025-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 806 4619',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1033','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(34,'erwachsen','m','1971-11-02','2008-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 705 1398',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1034','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(35,'erwachsen','w','1999-05-17','1991-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 821 1592',NULL,'lastschrift',NULL,NULL,NULL,'MV-1035',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(36,'erwachsen','m','1989-03-01','2014-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 337 9416',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1036','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(37,'erwachsen','w','1967-12-17','1997-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 946 6110',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1037','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(38,'gast','m','1956-03-04','2020-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 925 7431',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1038','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(39,'erwachsen','w','1957-09-01','2003-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 740 3629',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1039','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(40,'ehren','m','1967-10-24','2026-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 261 3069',NULL,'lastschrift',NULL,NULL,NULL,'MV-1040',NULL,1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(41,'jugend','w','2010-04-03','2009-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 907 5496',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1041','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(42,'erwachsen','m','1962-03-09','1992-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 647 6464',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1042','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(43,'erwachsen','w','1992-05-07','2015-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 320 4810',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1043','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(44,'jugend','m','2010-08-25','1998-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 783 1361',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1044','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(45,'jugend','w','2014-01-13','2021-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 504 5010',NULL,'lastschrift',NULL,NULL,NULL,'MV-1045',NULL,1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(46,'erwachsen','m','1989-11-16','2004-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 916 3422',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1046','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(47,'passiv','w','1955-06-21','1987-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 593 0585',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1047','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(48,'gast','m','1999-08-03','2010-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 652 3687',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1048','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(49,'erwachsen','w','1961-10-19','1993-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 366 8366',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1049','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(50,'jugend','m','2008-04-08','2016-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 343 8903',NULL,'lastschrift',NULL,NULL,NULL,'MV-1050',NULL,1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(51,'erwachsen','w','1972-07-13','1999-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 958 3903',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1051','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(52,'jugend','m','2010-05-26','2022-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 126 9505',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1052','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(53,'erwachsen','w','1979-02-11','2005-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 611 9330',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1053','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(54,'erwachsen','m','1959-02-14','1988-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 416 8336',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1054','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(55,'jugend','w','2012-12-18','2011-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 988 0829',NULL,'lastschrift',NULL,NULL,NULL,'MV-1055',NULL,1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(56,'passiv','m','1996-11-05','1994-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 470 2877',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1056','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(57,'erwachsen','w','1976-10-01','2017-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 506 2842',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1057','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(58,'erwachsen','m','2003-09-17','2000-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 116 6608',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1058','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(59,'erwachsen','w','1999-07-14','2023-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 689 2397',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1059','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(60,'erwachsen','m','1989-11-08','2006-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 386 2664',NULL,'lastschrift',NULL,NULL,NULL,'MV-1060',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(61,'erwachsen','w','1965-04-09','1989-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 854 1911',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1061','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(62,'erwachsen','m','1984-12-12','2012-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 423 5090',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1062','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(63,'jugend','w','2014-12-24','1995-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 194 8401',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1063','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(64,'erwachsen','m','1970-08-19','2018-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 254 5127',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1064','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(65,'erwachsen','w','1965-02-22','2001-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 315 3430',NULL,'lastschrift',NULL,NULL,NULL,'MV-1065',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(66,'erwachsen','m','1992-06-12','2024-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 943 8854',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1066','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(67,'jugend','w','2012-04-28','2007-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 978 8951',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1067','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(68,'jugend','m','2012-11-25','1990-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 567 4071',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1068','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(69,'jugend','w','2014-06-13','2013-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 106 4290',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1069','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(70,'erwachsen','m','1963-11-07','1996-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 838 0949',NULL,'lastschrift',NULL,NULL,NULL,'MV-1070',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(71,'erwachsen','w','1973-09-15','2019-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 749 6486',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1071','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(72,'ehren','m','1988-10-13','2002-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 343 9058',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1072','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(73,'erwachsen','w','2000-12-18','2025-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 968 0423',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1073','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(74,'erwachsen','m','1997-02-25','2008-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 559 9432',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1074','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(75,'erwachsen','w','1969-08-08','1991-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 550 7685',NULL,'lastschrift',NULL,NULL,NULL,'MV-1075',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(76,'jugend','m','2011-07-14','2014-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 990 2781',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1076','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(77,'passiv','w','1959-05-04','1997-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 897 7625',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1077','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(78,'erwachsen','m','1984-10-27','2020-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 983 0211',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1078','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(79,'erwachsen','w','1981-07-11','2003-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 197 1704',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1079','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(80,'erwachsen','m','1965-05-15','2026-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 270 2535',NULL,'lastschrift',NULL,NULL,NULL,'MV-1080',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(81,'ehren','w','1998-11-23','2009-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 913 1956',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1081','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(82,'jugend','m','2008-11-14','1992-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 373 3912',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1082','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(83,'erwachsen','w','1997-11-07','2015-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 999 5588',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1083','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(84,'erwachsen','m','1965-11-25','1998-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 848 2980',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1084','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(85,'erwachsen','w','1957-02-22','2021-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 200 4035',NULL,'lastschrift',NULL,NULL,NULL,'MV-1085',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(86,'erwachsen','m','1975-09-17','2004-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 834 6207',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1086','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(87,'erwachsen','w','1958-10-07','1987-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 870 8958',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1087','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(88,'erwachsen','m','1985-03-22','2010-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 683 7492',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1088','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(89,'erwachsen','w','1979-03-04','1993-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 227 9687',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1089','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(90,'passiv','m','1981-09-28','2016-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 323 0511',NULL,'lastschrift',NULL,NULL,NULL,'MV-1090',NULL,1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(91,'gast','w','1979-05-27','1999-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 421 2157',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1091','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(92,'passiv','m','1991-05-05','2022-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 522 3316',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1092','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(93,'gast','w','1962-12-02','2005-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 962 9827',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1093','2024-01-15',1,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(94,'jugend','m','2011-07-06','1988-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 592 7813',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1094','2024-01-15',0,NULL,NULL,NULL,'keine',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(95,'erwachsen','w','1951-12-21','2011-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 177 5462',NULL,'lastschrift',NULL,NULL,NULL,'MV-1095',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(96,'erwachsen','m','2002-08-11','1994-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 133 2781',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1096','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(97,'erwachsen','w','1986-03-25','2017-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 479 3420',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1097','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(98,'erwachsen','m','1981-08-25','2000-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 290 5254',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1098','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(99,'erwachsen','w','1966-04-27','2023-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 688 0002',NULL,'lastschrift',NULL,'DE02120300000000202051','BYLADEM1001','MV-1099','2024-01-15',0,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(100,'erwachsen','m','1997-07-01','2006-06-01',NULL,NULL,NULL,NULL,NULL,NULL,'DE','0151 493 2571',NULL,'lastschrift',NULL,NULL,NULL,'MV-1100',NULL,1,NULL,NULL,NULL,'bezahlt',1,NULL,NULL,NULL,'2026-11-30 22:21:04',NULL),
(101,'erwachsen','w','1990-05-05','2026-11-30',NULL,NULL,NULL,NULL,NULL,NULL,'DE',NULL,NULL,'lastschrift',NULL,NULL,NULL,'MV-1101',NULL,1,NULL,NULL,NULL,'offen',2,NULL,NULL,NULL,'2026-11-30 22:20:48',NULL);
/*!40000 ALTER TABLE `vv_mitglieder` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_mitgliedsarten`
--

DROP TABLE IF EXISTS `vv_mitgliedsarten`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_mitgliedsarten` (
  `schluessel` varchar(30) NOT NULL,
  `name` varchar(80) NOT NULL,
  `beschreibung` varchar(255) DEFAULT NULL,
  `ist_mitglied` tinyint(1) NOT NULL DEFAULT 1,
  `nach_alter` tinyint(1) NOT NULL DEFAULT 0 COMMENT '1 = Kind/Jugend/Erwachsen wird automatisch aus dem Alter bestimmt',
  `stimmrecht` enum('ja','ab16','nein') NOT NULL DEFAULT 'ja',
  `bootsnutzung` tinyint(1) NOT NULL DEFAULT 1,
  `arbeitspflicht` tinyint(1) NOT NULL DEFAULT 1,
  `sortierung` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`schluessel`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_mitgliedsarten`
--

LOCK TABLES `vv_mitgliedsarten` WRITE;
/*!40000 ALTER TABLE `vv_mitgliedsarten` DISABLE KEYS */;
INSERT INTO `vv_mitgliedsarten` VALUES
('ausserord','Außerordentlich','Förderer, natürliche/juristische Person (§ 4 Nr. 4)',1,0,'nein',0,0,60),
('ehren','Ehrenmitglied','durch Beschluss der MV, beitragsfrei (§ 4 Nr. 5)',1,0,'ja',1,0,70),
('ermaessigt','Ermäßigt','über 18, in Ausbildung/Studium – Nachweis bis 1.3.',1,0,'ja',1,1,20),
('erwachsen','Erwachsener','ab 18 Jahren (Satzung § 4 Nr. 1)',1,1,'ja',1,1,10),
('gast','Gast / Interessent','kein Mitglied (Schnupperpaddler, Kontakt)',0,0,'nein',0,0,90),
('jugend','Jugendmitglied','10 bis 18 Jahre (Satzung § 4 Nr. 2)',1,1,'ab16',1,1,30),
('kind','Kind','unter 10 Jahren, beitragsfrei (BGO § 4)',1,1,'nein',1,0,40),
('passiv','Passives Mitglied','fördernd, keine Bootsnutzung (Satzung § 4 Nr. 3)',1,0,'nein',0,0,50);
/*!40000 ALTER TABLE `vv_mitgliedsarten` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Table structure for table `vv_warteliste`
--

DROP TABLE IF EXISTS `vv_warteliste`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `vv_warteliste` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `typ` enum('boot','spind') NOT NULL DEFAULT 'boot',
  `member_id` int(11) NOT NULL,
  `eingetragen` date NOT NULL,
  `notiz` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping data for table `vv_warteliste`
--

LOCK TABLES `vv_warteliste` WRITE;
/*!40000 ALTER TABLE `vv_warteliste` DISABLE KEYS */;
/*!40000 ALTER TABLE `vv_warteliste` ENABLE KEYS */;
UNLOCK TABLES;

--
-- Dumping routines for database 'kanuhub_app'
--
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed
