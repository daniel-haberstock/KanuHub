<?php
/**
 * POST multipart: Schaden an einem Boot aus der App melden.
 * Felder: boat_id, category (Rumpf|Cockpit|Sitz|Steuer|Paddel|Sonstiges),
 *         description, unusable (0/1), photo (optional, Bild)
 * Leitet an Fahrtenbuch api/damages/create.php weiter.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../api/lib/fb_client.php';

require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur POST');
csrf_check();

$boatId   = (int)($_POST['boat_id'] ?? 0);
$category = trim($_POST['category'] ?? '');
$desc     = trim($_POST['description'] ?? '');
$unusable = !empty($_POST['unusable']) && $_POST['unusable'] !== '0';

if (!$boatId)  json_error(400, 'Boot fehlt');
// Schadensmeldungen nur für Vereinsboote — Privatboote sind nicht Zuständigkeit des Vereins
$istVerein = fb_ist_vereinsboot($boatId);
if ($istVerein === null) json_error(400, 'Boot nicht gefunden');
if (!$istVerein)         json_error(403, 'Schäden können nur für Vereinsboote gemeldet werden');
if (!in_array($category, ['Rumpf', 'Cockpit', 'Sitz', 'Steuer', 'Paddel', 'Sonstiges'], true)) {
    json_error(400, 'Bitte auswählen, was betroffen ist');
}
if ($desc === '') json_error(400, 'Bitte den Schaden kurz beschreiben');

$files = [];
if (!empty($_FILES['photo']) && $_FILES['photo']['error'] !== UPLOAD_ERR_NO_FILE) {
    $f = $_FILES['photo'];
    if ($f['error'] !== UPLOAD_ERR_OK) json_error(400, 'Foto konnte nicht hochgeladen werden');
    if ($f['size'] > 8 * 1024 * 1024) json_error(400, 'Foto ist zu groß (max. 8 MB)');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        json_error(400, 'Nur JPG-, PNG- oder WebP-Fotos sind erlaubt');
    }
    $files['photo'] = new CURLFile($f['tmp_name'], $mime, 'schaden.' . explode('/', $mime)[1]);
}

$result = fb_post('/api/damages/create.php', [
    'boat'               => $boatId,
    'damage_category'    => $category,
    'damage_type'        => $unusable ? 'Boot nicht nutzbar' : 'Boot eingeschränkt nutzbar',
    'damage_description' => mb_substr($desc, 0, 5000),
    'reporter_id'        => fb_member_id(),
    'reporter_name'      => $_SESSION['name'] ?? null,
], $files);

[$code, $resp] = $result;
if ($code === 200 && !empty($resp['success'])) {
    audit_log('schaden_melden_app', 'boat_damages', $resp['damage_id'] ?? null, ['boat_id' => $boatId, 'category' => $category]);
    fb_invalidate_proxy_cache();
}
fb_forward($result, 'Schaden konnte nicht gemeldet werden');

