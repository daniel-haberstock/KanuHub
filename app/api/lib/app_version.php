<?php
/**
 * Ausgelieferte App-Version: aus config/version.php (wird mit dem Code hochgeladen),
 * Fallback auf die Konstante APP_VERSION aus config/config.php (Altbestand).
 * Bewusst keine zweite Konstante — die würde mit APP_VERSION in config.php kollidieren.
 */
function app_version(): string {
    static $v = null;
    if ($v !== null) return $v;
    $datei = __DIR__ . '/../../config/version.php';
    $wert  = is_file($datei) ? include $datei : null;
    return $v = (is_string($wert) && $wert !== '') ? $wert : (defined('APP_VERSION') ? APP_VERSION : '0.0.0');
}
