-- Rollback der hwid-Enrollment-Migration
DELETE FROM app_config WHERE k = 'enrollment_secret';
ALTER TABLE tracker
  DROP KEY uq_hwid,
  DROP COLUMN hwid,
  MODIFY nummer VARCHAR(32) NOT NULL,
  MODIFY aktiv TINYINT(1) NOT NULL DEFAULT 1;
