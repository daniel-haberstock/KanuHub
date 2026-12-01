-- Kanuhub Vereins-App – Vollständiges DB-Schema (kombiniert aus Migrations)
-- Für Neuinstallationen: diese Datei einmalig ausführen, dann loader.php nutzen.

SOURCE migrations/001_schema.sql;
SOURCE migrations/002_seed_chat_kanaele.sql;

-- Als ausgeführt markieren
INSERT IGNORE INTO schema_migrations (dateiname) VALUES
('001_schema.sql'),
('002_seed_chat_kanaele.sql');
