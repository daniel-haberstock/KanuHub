-- Letzte bekannte Position des Trackers (vom Heartbeat).
-- Macht im Admin sichtbar, wo sich das Geraet zuletzt gemeldet hat -
-- auch ohne dass aktuell eine Session laeuft.
ALTER TABLE tracker
  ADD COLUMN last_lat     DECIMAL(10,7) NULL AFTER last_seen,
  ADD COLUMN last_lon     DECIMAL(10,7) NULL AFTER last_lat,
  ADD COLUMN last_loc_at  DATETIME      NULL AFTER last_lon;
