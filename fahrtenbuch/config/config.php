<?php
/**
 * Kanuhub Fahrtenbuch – Konfiguration
 *
 * Alle Zugangsdaten werden aus Umgebungsvariablen gelesen (Docker: siehe .env /
 * docker-compose.yml). Ohne gesetzte Variable greift der neutrale Default.
 * Auf klassischem Webhosting ohne Env-Variablen: Defaults hier direkt anpassen
 * (und die Datei dann NICHT mit Zugangsdaten committen).
 */

if (!function_exists('kh_env')) {
    function kh_env(string $key, $default = '') {
        $v = getenv($key);
        if ($v === false || $v === '') return $default;
        if (is_bool($default)) return in_array(strtolower($v), ['1', 'true', 'yes', 'on'], true);
        if (is_int($default))  return (int)$v;
        return $v;
    }
}

// ── Verein ──────────────────────────────────────────────────────────────
define('CLUB_NAME',        kh_env('CLUB_SHORT_NAME', 'KH'));                       // Kurzname
define('CLUB_FULL_NAME',   kh_env('CLUB_NAME', 'Kanuhub Demo-Verein e.V.'));        // Voller Name
define('CLUB_BOAT_PREFIX', kh_env('CLUB_BOAT_PREFIX', kh_env('CLUB_SHORT_NAME', 'KH'))); // Prefix Vereinsboote
define('CLUB_LOGO_URL',    kh_env('CLUB_LOGO_URL_FB', '/assets/kanuhub-logo.png'));
define('CLUB_EMAIL',       kh_env('CLUB_EMAIL', 'noreply@example.org'));

// ── Datenbank ───────────────────────────────────────────────────────────
define('DB_HOST',    kh_env('FB_DB_HOST', 'db'));
define('DB_NAME',    kh_env('FB_DB_NAME', 'kanuhub_fahrtenbuch'));
define('DB_USER',    kh_env('FB_DB_USER', 'kanuhub'));
define('DB_PASS',    kh_env('FB_DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');

// DB-Loader-Passwort (database/loader.php). Leer = Loader gesperrt.
define('LOADER_PASSWORD', kh_env('LOADER_PASSWORD', ''));

// ── Allgemein ───────────────────────────────────────────────────────────
date_default_timezone_set(kh_env('TZ', 'Europe/Berlin'));
define('BASE_URL', '/');
define('ADMIN_SESSION_TIMEOUT', 1800); // 30 Minuten

// Stichtag für Saison (1. Oktober)
define('SEASON_START_MONTH', 10);
define('SEASON_START_DAY', 1);

// ── Wetter & Sturmwarnung ───────────────────────────────────────────────
// Windfinder-Slug, siehe https://de.windfinder.com/forecast/DEIN_ORT
define('WINDFINDER_LOCATION', kh_env('WINDFINDER_LOCATION', 'iznang_bodensee'));
define('WINDFINDER_LABEL',    kh_env('WINDFINDER_LABEL', 'Iznang/Bodensee'));

define('STORM_WARNING_ENABLED', kh_env('STORM_WARNING_ENABLED', true));
define('STORM_WARNING_URL',     kh_env('STORM_WARNING_URL', 'https://www.kttg.ch/kapo/htm/stwarn.shtml'));
define('STORM_WARNING_LABEL',   kh_env('STORM_WARNING_LABEL', 'KTTG'));

// ── Wetterdaten (Pegel, Wassertemperatur, Wind) ─────────────────────────
define('WEATHER_LAT', kh_env('WEATHER_LAT', '47.7735'));
define('WEATHER_LON', kh_env('WEATHER_LON', '8.9993'));

// Driver für Pegel + Wassertemperatur (admin/pegel-drivers/<name>.php), leer = aus
define('PEGEL_DRIVER',   kh_env('PEGEL_DRIVER', 'bodensee'));
define('PEGEL_HVZ_ID',   kh_env('PEGEL_HVZ_ID', '00215'));   // HVZ BW Stations-ID
define('PEGEL_DELTA_CM', kh_env('PEGEL_DELTA_CM', 0));

define('WEATHER_WATERTEMP_WARM', 17);   // °C
define('WEATHER_WIND_WARN',      25);   // km/h
define('WEATHER_WIND_DANGER',    35);   // km/h
define('WEATHER_PEGEL_LOW',     290);   // cm

define('WATERTEMP_URL', kh_env('WATERTEMP_URL', 'https://vowis.vorarlberg.at/stationswrapper/bodensee'));

// ── Session-Sicherheit ──────────────────────────────────────────────────
if (PHP_SAPI !== 'cli' && !empty($_SERVER['REQUEST_METHOD'])) {
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', kh_env('SESSION_COOKIE_SECURE', true) ? 1 : 0);
    ini_set('session.cookie_samesite', 'Lax');
}

// ── Layout ─────────────────────────────────────────────────────────────
define('BETA_MODE', true);
define('APP_BASE_PATH', kh_env('APP_BASE_PATH', ''));  // Leer = Domain-Root

// ── Fehlerbehandlung ────────────────────────────────────────────────────
error_reporting(E_ALL);
ini_set('display_errors', kh_env('APP_DEBUG', false) ? 1 : 0);
ini_set('log_errors', 1);

// ── Authentifizierung ──────────────────────────────────────────────────
// AUTH_MODE = 'local'  → Login gegen members.password (password_hash), kein REDAXO nötig
// AUTH_MODE = 'redaxo' → Login über REDAXO_AUTH_API_URL (YCom)
define('AUTH_MODE', kh_env('AUTH_MODE', 'local'));

// Gemeinsamer Token für Server-zu-Server-Aufrufe (App → Fahrtenbuch, REDAXO → Fahrtenbuch).
// Name historisch REDAXO_API_TOKEN. Mindestens 32 Zeichen, leer = Token-Endpunkte gesperrt.
define('REDAXO_API_TOKEN',       kh_env('FAHRTENBUCH_API_KEY', ''));
define('REDAXO_AUTH_API_URL',    kh_env('REDAXO_AUTH_API_URL', ''));
define('REDAXO_TERMINE_API_URL', kh_env('REDAXO_TERMINE_API_URL', ''));

// Badge-Bilder: Basis-URL. Leer → lokale Bilder unter /assets/badges/
define('REDAXO_BADGE_BASE_URL', kh_env('BADGE_BASE_URL', ''));

// REDAXO-YCom-DB für Mitglieder-Sync (optional, leer = Sync aus)
define('YCOM_DB_HOST', kh_env('YCOM_DB_HOST', ''));
define('YCOM_DB_NAME', kh_env('YCOM_DB_NAME', ''));
define('YCOM_DB_USER', kh_env('YCOM_DB_USER', ''));
define('YCOM_DB_PASS', kh_env('YCOM_DB_PASS', ''));

// ── Schreib-Schutz der API (api/_auth_write.php) ───────────────────────
// false = nur protokollieren (logs/write_auth.log), true = unautorisierte POSTs → 401
define('FB_WRITE_AUTH_ENFORCE', kh_env('FB_WRITE_AUTH_ENFORCE', false));
// Absoluter Pfad zur .htpasswd (Basic-Auth-Fallback für Terminals)
define('FB_HTPASSWD_PATH', kh_env('FB_HTPASSWD_PATH', __DIR__ . '/../admin/.htpasswd'));

// ── E-Mail (SMTP) ──────────────────────────────────────────────────────
define('EMAIL_SERVER',     kh_env('SMTP_HOST', ''));
define('EMAIL_PORT',       kh_env('SMTP_PORT', 587));
define('EMAIL_ABSENDER',   kh_env('SMTP_USER', 'noreply@example.org'));
define('EMAIL_PASSWORT',   kh_env('SMTP_PASS', ''));
define('EMAIL_EMPFAENGER', kh_env('ADMIN_EMAIL', 'admin@example.org'));

define('NOTIFY_MAIL_FROM',      kh_env('NOTIFY_MAIL_FROM', 'fahrtenbuch@example.org'));
define('NOTIFY_MAIL_PASSWORD',  kh_env('NOTIFY_MAIL_PASSWORD', ''));
define('NOTIFY_MAIL_FROM_NAME', kh_env('NOTIFY_MAIL_FROM_NAME', 'Kanuhub Fahrtenbuch'));

// ── Cron-/Sync-Token ───────────────────────────────────────────────────
// Aufruf: https://DEINE-DOMAIN/admin/ycom-sync.php?token=<SYNC_SECRET_TOKEN>
// Leer = Token-Zugang deaktiviert (nur CLI).
define('SYNC_SECRET_TOKEN', kh_env('SYNC_SECRET_TOKEN', ''));

// ── EFB-Integration (DKV elektronisches Fahrtenbuch) ───────────────────
define('EFB_ENABLED',         kh_env('EFB_ENABLED', false));
define('EFB_URL_LOGIN',       kh_env('EFB_URL_LOGIN', 'https://schulung.kanu-efb.de/services/login'));
define('EFB_URL_REQUEST',     kh_env('EFB_URL_REQUEST', 'https://schulung.kanu-efb.de/services'));
define('EFB_USERNAME',        kh_env('EFB_USERNAME', ''));
define('EFB_PASSWORD',        kh_env('EFB_PASSWORD', ''));
define('EFB_CLUB_NAME',       kh_env('EFB_CLUB_NAME', ''));
define('EFB_SYNC_START_DATE', kh_env('EFB_SYNC_START_DATE', '2024-01-01'));

// ── MCP-Server (Claude-Datenzugriff, nur lesend) ───────────────────────
// Endpunkt: https://DEINE-DOMAIN/<MCP_DIR>/  (Header: Authorization: Bearer <MCP_TOKEN>)
// Leerer Token = MCP-Server komplett deaktiviert. Mindestens 32 Zeichen.
// Auf Produktion den Ordner umbenennen (nicht erratbar) und MCP_DIR anpassen.
define('MCP_DIR',          kh_env('MCP_DIR', 'mcp'));
define('MCP_TOKEN',        kh_env('MCP_TOKEN', ''));
define('MCP_ACTIVE_HOURS', 6);
define('MCP_MAX_ROWS',     5000);
