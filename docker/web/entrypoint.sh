#!/bin/sh
set -e
# Hinweis: mod_php liest die Container-Umgebung direkt per getenv() –
# config.php beider Anwendungen holt sich alle Zugangsdaten daraus.

# Basic-Auth für das Fahrtenbuch (Kiosk/Admin) – nur anlegen, wenn nicht vorhanden
HT=/var/www/fahrtenbuch/admin/.htpasswd
if [ ! -f "$HT" ]; then
  htpasswd -cbB "$HT" "${FB_BASIC_USER:-kiosk}" "${FB_BASIC_PASS:-kiosk}"
fi

# Schreibbare Verzeichnisse
for d in /var/www/app/uploads /var/www/fahrtenbuch/uploads /var/www/fahrtenbuch/logs /var/www/fahrtenbuch/data /var/www/sessions; do
  mkdir -p "$d"; chown -R www-data:www-data "$d" 2>/dev/null || true
done

exec docker-php-entrypoint "$@"
