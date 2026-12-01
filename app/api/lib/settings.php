<?php
require_once __DIR__ . '/db.php';

/**
 * Holt einen App-Setting-Wert oder den Default.
 * Cache liegt in einer Datei-globalen Variable, damit set_app_setting() ihn
 * aktualisieren kann. Sonst zeigt eine Seite nach dem Speichern noch alte Werte,
 * wenn der Cache vor dem POST-Handler schon befuellt wurde (z.B. durch
 * is_super_admin() oder Modul-Checks im Header).
 */
function app_setting(string $key, ?string $default = null): ?string {
    global $_APP_SETTINGS_CACHE;
    if (!is_array($_APP_SETTINGS_CACHE)) {
        try {
            $rows = db()->query("SELECT setting_key, setting_value FROM app_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
            $_APP_SETTINGS_CACHE = is_array($rows) ? $rows : [];
        } catch (Throwable $e) {
            $_APP_SETTINGS_CACHE = [];
        }
    }
    return $_APP_SETTINGS_CACHE[$key] ?? $default;
}

function app_setting_bool(string $key, bool $default = false): bool {
    $v = app_setting($key);
    if ($v === null) return $default;
    return $v === '1' || strtolower($v) === 'true' || strtolower($v) === 'yes';
}

function app_setting_int(string $key, int $default = 0): int {
    $v = app_setting($key);
    return $v !== null && is_numeric($v) ? (int)$v : $default;
}

function app_setting_float(string $key, float $default = 0.0): float {
    $v = app_setting($key);
    return $v !== null && is_numeric($v) ? (float)$v : $default;
}

function set_app_setting(string $key, ?string $value): void {
    global $_APP_SETTINGS_CACHE;
    db()->prepare("INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?)
                   ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute([$key, $value]);
    // Cache synchron halten, damit nachfolgende app_setting()-Aufrufe im
    // selben Request den neuen Wert sehen.
    if (is_array($_APP_SETTINGS_CACHE)) {
        $_APP_SETTINGS_CACHE[$key] = $value;
    }
}
