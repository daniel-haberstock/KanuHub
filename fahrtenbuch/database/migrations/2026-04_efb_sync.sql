-- eFB-Integration: Nutzer-ID und Sync-Zeitstempel
ALTER TABLE members ADD COLUMN efb_id INT DEFAULT NULL COMMENT 'DKV eFB Nutzer-ID';
ALTER TABLE trips   ADD COLUMN efb_sync_at BIGINT DEFAULT NULL COMMENT 'Unix-Timestamp der letzten eFB-Synchronisierung';
