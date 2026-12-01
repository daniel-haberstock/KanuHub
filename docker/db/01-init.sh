#!/bin/bash
# Legt beim ersten Start beide Datenbanken an und füllt sie.
# (Läuft nur, wenn das DB-Volume leer ist.)
#
#  1. Gibt es docker/db/dumps/*.sql  → diese laden (Schema + Demo-Daten, sofort startklar)
#  2. sonst                          → leeres Schema aus fahrtenbuch/database + app/database/migrations
set -e
MYSQL="mariadb -uroot -p${MARIADB_ROOT_PASSWORD}"

echo "[kanuhub] Datenbanken + Benutzer anlegen"
$MYSQL <<SQL
CREATE DATABASE IF NOT EXISTS \`${FB_DB_NAME}\`  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`${APP_DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS '${DB_USER}'@'%' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON \`${FB_DB_NAME}\`.*  TO '${DB_USER}'@'%';
GRANT ALL PRIVILEGES ON \`${APP_DB_NAME}\`.* TO '${DB_USER}'@'%';
FLUSH PRIVILEGES;
SQL

if [ -f /dumps/fahrtenbuch.sql ] && [ -f /dumps/app.sql ]; then
  echo "[kanuhub] Lade Dumps mit Demo-Daten"
  $MYSQL "${FB_DB_NAME}"  < /dumps/fahrtenbuch.sql
  $MYSQL "${APP_DB_NAME}" < /dumps/app.sql
  echo "[kanuhub] Init fertig (Demo-Daten geladen)"
  exit 0
fi

echo "[kanuhub] Fahrtenbuch-Schema"
$MYSQL "${FB_DB_NAME}" < /schemas/fahrtenbuch/schema_current.sql

echo "[kanuhub] App-Migrationen"
for f in $(ls /schemas/app/migrations/*.sql | sort); do
  name=$(basename "$f")
  # --force: einzelne Statements dürfen scheitern (z.B. doppelte Spalten), wie im Web-Loader
  $MYSQL --force "${APP_DB_NAME}" < "$f" 2>/tmp/err.txt || true
  if [ -s /tmp/err.txt ]; then echo "  (Hinweis) $name: $(head -c 300 /tmp/err.txt | tr '\n' ' ')"; fi
  $MYSQL "${APP_DB_NAME}" -e "CREATE TABLE IF NOT EXISTS schema_migrations (id INT AUTO_INCREMENT PRIMARY KEY, dateiname VARCHAR(255) NOT NULL UNIQUE, ausgefuehrt_am DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4; INSERT IGNORE INTO schema_migrations (dateiname) VALUES ('$name');"
done
# 021 setzt sos_enabled, bevor 034 app_settings anlegt -> hier nachholen
$MYSQL "${APP_DB_NAME}" -e "INSERT INTO app_settings (setting_key, setting_value) VALUES ('sos_enabled', '1') ON DUPLICATE KEY UPDATE setting_value = setting_value;"
echo "[kanuhub] Init fertig (leeres Schema – Demo-Daten mit seed/seed.php)"
