<?php
/**
 * GET: Alle laufenden Fahrten im Verein ("Auf dem Wasser").
 * Antwort: { fahrten: [...], meine: <trip|null> }
 * Jede Fahrt trägt group_id/group_name (gemeinsame Ausfahrt) und die Rechte
 * can_end / can_join (siehe fb_fahrt_rechte).
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';
require_once __DIR__ . '/../../api/lib/fahrt_helpers.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

try {
    $me      = fb_member_id();
    $fahrten = fb_laufende_fahrten(fb_db(), $me);
    fb_fahrt_rechte($fahrten, $me);
    $meine   = null;
    foreach ($fahrten as $f) {
        if ($f['mine']) { $meine = $f; break; }
    }
    json_ok(['fahrten' => $fahrten, 'meine' => $meine]);
} catch (Throwable $e) {
    error_log('[api/fahrt/auf_dem_wasser] ' . $e->getMessage());
    json_error(503, 'Fahrtenbuch momentan nicht erreichbar');
}

