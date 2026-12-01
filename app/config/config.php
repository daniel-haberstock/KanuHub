<?php
/**
 * Kanuhub Vereins-App – Konfiguration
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

// Zeitzone — PHP-date() und MySQL-NOW() konsistent halten.
date_default_timezone_set(kh_env('TZ', 'Europe/Berlin'));

// ── Datenbank (App) ────────────────────────────────────────────────────
define('DB_HOST',    kh_env('APP_DB_HOST', 'db'));
define('DB_NAME',    kh_env('APP_DB_NAME', 'kanuhub_app'));
define('DB_USER',    kh_env('APP_DB_USER', 'kanuhub'));
define('DB_PASS',    kh_env('APP_DB_PASS', ''));
define('DB_CHARSET', 'utf8mb4');

// App-Version — Patch +1 pro Release, Minor bei Features.
if (!defined('APP_VERSION')) define('APP_VERSION', '0.5.0');

// ── Fahrtenbuch ────────────────────────────────────────────────────────
// URL wird sowohl serverseitig (cURL) als auch im Browser (Links) genutzt.
define('FAHRTENBUCH_API_URL', kh_env('FAHRTENBUCH_API_URL', 'http://localhost:8091'));
define('FAHRTENBUCH_API_KEY', kh_env('FAHRTENBUCH_API_KEY', ''));   // = API_TOKEN des Fahrtenbuchs

// Fahrtenbuch-DB — direkter Lesezugriff für die integrierte Verwaltung im Admin
define('FB_DB_HOST', kh_env('FB_DB_HOST', 'db'));
define('FB_DB_NAME', kh_env('FB_DB_NAME', 'kanuhub_fahrtenbuch'));
define('FB_DB_USER', kh_env('FB_DB_USER', 'kanuhub'));
define('FB_DB_PASS', kh_env('FB_DB_PASS', ''));

// ── REDAXO YCom (optional) ─────────────────────────────────────────────
// Nur nötig, wenn Mitglieder aus einer REDAXO-Website synchronisiert werden.
// Leer = Sync deaktiviert, Mitglieder werden lokal gepflegt.
define('YCOM_DB_HOST', kh_env('YCOM_DB_HOST', ''));
define('YCOM_DB_NAME', kh_env('YCOM_DB_NAME', ''));
define('YCOM_DB_USER', kh_env('YCOM_DB_USER', ''));
define('YCOM_DB_PASS', kh_env('YCOM_DB_PASS', ''));

// REDAXO-Termine-API (optional, leer = deaktiviert)
define('REDAXO_TERMINE_API_URL', kh_env('REDAXO_TERMINE_API_URL', ''));

// ── Pegelstand (PEGELONLINE WSV REST API) ──────────────────────────────
// Station-Liste: https://www.pegelonline.wsv.de/webservices/rest-api/v2/stations.json
define('PEGEL_WSV_STATION', kh_env('PEGEL_WSV_STATION', 'KONSTANZ'));
define('PEGEL_NAME',        kh_env('PEGEL_NAME', 'Bodensee Konstanz'));
define('PEGEL_DELTA_CM',    kh_env('PEGEL_DELTA_CM', 0));
define('PEGELSTAND_URL',
    'https://www.pegelonline.wsv.de/webservices/rest-api/v2/stations/'
    . urlencode(PEGEL_WSV_STATION) . '/W/measurements.json?start=P1D');

// ── App ────────────────────────────────────────────────────────────────
define('APP_BASE_URL',     kh_env('APP_BASE_URL', 'http://localhost:8090'));
define('SESSION_LIFETIME', 2592000); // 30 Tage

// DB-Loader-Passwort (database/loader.php). Leer = Loader gesperrt.
define('LOADER_PASSWORD', kh_env('LOADER_PASSWORD', ''));

// Cron-Sync-Token (cron/*.php ohne Login). Leer = nur per CLI.
define('SYNC_SECRET_TOKEN', kh_env('SYNC_SECRET_TOKEN', ''));

// Kiosk-Auth-Token (Bootshaus-PC → Heartbeat-API, Bearer-Token)
define('KIOSK_AUTH_TOKEN', kh_env('KIOSK_AUTH_TOKEN', ''));

// Mitgliedsnummern, die IMMER als Vorstand gelten (Komma-Liste, z.B. '1001,1002')
define('FORCE_VORSTAND_MEMBER_NOS', kh_env('FORCE_VORSTAND_MEMBER_NOS', ''));

// Super-Admins per Mitgliedsnummer (dürfen Kanäle/Kategorien löschen)
define('SUPER_ADMIN_MEMBER_NOS', kh_env('SUPER_ADMIN_MEMBER_NOS', ''));

// ── Web Push (VAPID) ───────────────────────────────────────────────────
// Eigene Schlüssel erzeugen (siehe lib/composer.md). Leer = Push deaktiviert.
define('VAPID_PUBLIC_KEY',  kh_env('VAPID_PUBLIC_KEY', ''));
define('VAPID_PRIVATE_KEY', kh_env('VAPID_PRIVATE_KEY', ''));
define('VAPID_SUBJECT',     kh_env('VAPID_SUBJECT', 'mailto:admin@example.org'));

// ── Vereins-Website (optional) ─────────────────────────────────────────
define('CLUB_WEBSITE_URL',       kh_env('CLUB_WEBSITE_URL', 'https://example.org'));
define('REDAXO_MEDIA_URL',       kh_env('REDAXO_MEDIA_URL', ''));
define('REDAXO_NEWS_DETAIL_URL', kh_env('REDAXO_NEWS_DETAIL_URL', ''));
define('REDAXO_BACKEND_URL',     kh_env('REDAXO_BACKEND_URL', ''));
// Tabelle des REDAXO-News-Addons (für cron/news_sync.php)
define('REDAXO_NEWS_TABLE',      kh_env('REDAXO_NEWS_TABLE', 'rex_news'));

// Badge-Bilder: Basis-URL (leer = Bilder vom Fahrtenbuch unter /assets/badges/)
define('BADGE_BASE_URL', kh_env('BADGE_BASE_URL', ''));

// ── Verein ─────────────────────────────────────────────────────────────
define('VEREIN_NAME',        kh_env('CLUB_NAME', 'Kanuhub Demo-Verein e.V.'));
define('VEREIN_KURZ',        kh_env('CLUB_SHORT_NAME', 'KH'));
define('CLUB_NAME',          VEREIN_NAME);
define('CLUB_SHORT_NAME',    VEREIN_KURZ);
define('CLUB_COLOR_PRIMARY', kh_env('CLUB_COLOR_PRIMARY', '#0d4d4a'));
define('CLUB_COLOR_ACCENT',  kh_env('CLUB_COLOR_ACCENT', '#18a59a'));
define('CLUB_LOGO_URL',      kh_env('CLUB_LOGO_URL', '/favicon.png'));

// ── Umgebung ───────────────────────────────────────────────────────────
define('DEBUG', kh_env('APP_DEBUG', false));
