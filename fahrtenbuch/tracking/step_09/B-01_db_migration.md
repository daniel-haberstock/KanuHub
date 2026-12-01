# B-01 · DB-Migration Privat-Tracker

**Modell**: Sonnet
**Abhängigkeiten**: keine
**Folgeschritte**: B-02, B-03, B-04, B-09, B-13

## Ziel
Schema-Erweiterungen für Ownership, Slaves, Multi-Location und Device-Sessions.

## Datei
`database/migrations/2026-04_tracker_ownership.sql`

## SQL
```sql
ALTER TABLE tracker
  ADD COLUMN ownership        ENUM('club','private') NOT NULL DEFAULT 'club',
  ADD COLUMN owner_member_id  INT NULL,
  ADD COLUMN display_name     VARCHAR(64) NULL,
  ADD COLUMN internal_name    VARCHAR(64) NULL,
  ADD COLUMN last_low_battery_alert_at DATETIME NULL,
  ADD CONSTRAINT fk_tracker_owner FOREIGN KEY (owner_member_id) REFERENCES members(id);

CREATE TABLE tracker_access (
  tracker_id INT NOT NULL,
  member_id  INT NOT NULL,
  role       ENUM('slave') NOT NULL DEFAULT 'slave',
  granted_by INT NOT NULL,
  granted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tracker_id, member_id),
  FOREIGN KEY (tracker_id) REFERENCES tracker(id)  ON DELETE CASCADE,
  FOREIGN KEY (member_id)  REFERENCES members(id)  ON DELETE CASCADE
);

CREATE TABLE tracker_locations (
  id                 INT AUTO_INCREMENT PRIMARY KEY,
  tracker_id         INT NOT NULL,
  slot               TINYINT NOT NULL,
  label              VARCHAR(64),
  geofence_lat       DECIMAL(10,7) NOT NULL,
  geofence_lon       DECIMAL(10,7) NOT NULL,
  geofence_radius_m  INT NOT NULL DEFAULT 50,
  wifi_ssid          VARCHAR(64),
  wifi_pass_enc      VARBINARY(128),
  speed_threshold_ms FLOAT DEFAULT 1.5,
  UNIQUE KEY (tracker_id, slot),
  FOREIGN KEY (tracker_id) REFERENCES tracker(id) ON DELETE CASCADE
);

ALTER TABLE tracker_sessions
  ADD COLUMN source     ENUM('web','device') NOT NULL DEFAULT 'web',
  ADD COLUMN unclaimed  TINYINT(1) NOT NULL DEFAULT 0,
  MODIFY COLUMN trip_id INT NULL;

-- Optional für externe Fahrten
ALTER TABLE trips ADD COLUMN extern TINYINT(1) NOT NULL DEFAULT 0;
```

## Hinweise
- `trip_id` wird NULL-fähig; bestehender UNIQUE-Index auf `trip_id` muss NULL-Werte zulassen (MySQL erlaubt mehrere NULLs in UNIQUE automatisch).
- Bestehende Zeilen behalten `ownership='club'`, `source='web'`, `unclaimed=0`.
- Migration muss idempotent sein (Checks für bereits existierende Spalten).

## Rollback
`tracking/step_09/B-01_rollback.sql` mit DROP/ALTER-Reverse-Statements erzeugen.

## Test
`mysql < 2026-04_tracker_ownership.sql` auf Test-DB, dann SELECT auf neue Spalten.
