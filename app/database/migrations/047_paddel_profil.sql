-- 047: Paddel-Profil + "Paddelpartner finden"
--
-- Ein Profil pro App-Nutzer (user_id = bekannte_nutzer.user_id = Fahrtenbuch members.id).
-- Telefon/E-Mail selbst stehen in bekannte_nutzer; hier nur, ob sie für
-- Paddelpartner sichtbar sein sollen (unabhängig von der Mitgliederliste).
--
-- Teilnahme ist Opt-out: aktive Mitglieder mit Fahrten erscheinen in der Liste,
-- solange sie sich nicht ausgeblendet haben (ausgeblendet = 1). Wieder
-- einblenden kann nur ein Admin (admin → Paddelpartner).

CREATE TABLE IF NOT EXISTS paddel_profile (
    user_id                  INT          NOT NULL PRIMARY KEY,
    paddelt_seit             SMALLINT     NULL,
    verein_seit              SMALLINT     NULL,
    verein_seit_sichtbar     TINYINT(1)   NOT NULL DEFAULT 1,
    telefon_fuer_partner     TINYINT(1)   NOT NULL DEFAULT 0,
    email_fuer_partner       TINYINT(1)   NOT NULL DEFAULT 0,
    zeit_woche               CHAR(5)      NULL COMMENT 'HH:MM, NULL = unter der Woche selten',
    zeit_wochenende          CHAR(5)      NULL COMMENT 'HH:MM, NULL = am Wochenende selten',
    ziele                    TEXT         NULL COMMENT 'JSON-Array: training, fun, touren, wettkampf, technik, gesellig',
    tempo                    ENUM('gemuetlich','zuegig','sportlich') NULL,
    bootsklassen             TEXT         NULL COMMENT 'JSON-Array der Lieblings-Bootsklassen',
    bio                      VARCHAR(500) NULL,
    ausgeblendet             TINYINT(1)   NOT NULL DEFAULT 0,
    ausgeblendet_am          DATETIME     NULL,
    aktualisiert_am          DATETIME     NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ausgeblendet (ausgeblendet)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
