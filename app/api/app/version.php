<?php
/**
 * App-Versions-Endpoint — liefert die aktuell ausgelieferte Version + die vom
 * Admin gesetzte Mindest-Version + Zwangsupdate-Flag.
 *
 * Bewusst OHNE require_auth — die App fragt das schon vor/ohne Login ab.
 * Wird vom Service Worker nicht gecached (liegt unter /api/).
 *
 * GET → { running, required, force }
 *   running  = APP_VERSION (was der Server-Code gerade ausliefert)
 *   required = vom Admin gesetzte Mindest-Version (leer ⇒ = running)
 *   force    = true ⇒ veraltete Clients müssen zwingend updaten
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/settings.php';
require_once __DIR__ . '/../lib/app_version.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$running  = app_version();
$required = trim((string) app_setting('app_required_version', ''));
if ($required === '') {
    $required = $running;
}
$force = app_setting_bool('app_force_update', false);

echo json_encode([
    'running'  => $running,
    'required' => $required,
    'force'    => $force,
], JSON_UNESCAPED_UNICODE);
