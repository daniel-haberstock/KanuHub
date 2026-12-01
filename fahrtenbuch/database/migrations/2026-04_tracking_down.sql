-- ============================================================
-- Rollback: GPS-Tracking
-- ============================================================

DROP TABLE IF EXISTS tracker_nonces;
DROP TABLE IF EXISTS tracker_stats;
DROP TABLE IF EXISTS tracker_points;
DROP TABLE IF EXISTS tracker_sessions;
DROP TABLE IF EXISTS tracker;

DELETE FROM app_config WHERE k IN (
    'geofence_lat',
    'geofence_lon',
    'geofence_radius_m',
    'tracker_min_battery_pct',
    'tracker_heartbeat_timeout_s'
);

ALTER TABLE members DROP COLUMN tracker_allowed;
