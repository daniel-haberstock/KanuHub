-- 043: Modul-Toggle für Vereins-Challenge
-- Aktiviert/deaktiviert die Vereins-Challenge in der App und blendet die
-- Admin-Sidebar-Einträge sowie die Home-Hero-Karte entsprechend aus.

INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES
    ('module_challenge_aktiv', '1');
