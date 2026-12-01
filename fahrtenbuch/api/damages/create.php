<?php
/**
 * API: Schaden melden
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../_auth_write.php';
requireWriteAuth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Nur POST erlaubt'], 405);
}

const DAMAGE_USABILITY  = ['Boot voll nutzbar', 'Boot eingeschränkt nutzbar', 'Boot nicht nutzbar'];
const DAMAGE_CATEGORIES = ['Rumpf', 'Cockpit', 'Sitz', 'Steuer', 'Paddel', 'Sonstiges'];

/**
 * Optionales Foto prüfen, auf max. 1600 px verkleinern und als JPEG speichern.
 * Liefert den Pfad relativ zum Webroot (uploads/damages/…) oder null.
 */
function saveDamagePhoto(int $boatId): ?string {
    if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    $f = $_FILES['photo'];
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        jsonResponse(['success' => false, 'message' => 'Foto konnte nicht hochgeladen werden'], 400);
    }
    if ($f['size'] > 8 * 1024 * 1024) {
        jsonResponse(['success' => false, 'message' => 'Foto ist zu groß (max. 8 MB)'], 400);
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $img = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($f['tmp_name']),
        'image/png'  => @imagecreatefrompng($f['tmp_name']),
        'image/webp' => @imagecreatefromwebp($f['tmp_name']),
        default      => false,
    };
    if (!$img) {
        jsonResponse(['success' => false, 'message' => 'Nur JPG-, PNG- oder WebP-Fotos sind erlaubt'], 400);
    }
    $w = imagesx($img); $h = imagesy($img);
    $scale = min(1, 1600 / max($w, $h));
    $nw = (int)round($w * $scale); $nh = (int)round($h * $scale);
    $dst = imagecreatetruecolor($nw, $nh);
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $dir = __DIR__ . '/../../uploads/damages';
    if (!is_dir($dir)) @mkdir($dir, 0755, true);
    $name = $boatId . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.jpg';
    $ok = imagejpeg($dst, $dir . '/' . $name, 82);
    imagedestroy($img); imagedestroy($dst);
    if (!$ok) jsonResponse(['success' => false, 'message' => 'Foto konnte nicht gespeichert werden'], 500);
    return 'uploads/damages/' . $name;
}

try {
    $db = Database::getInstance()->getConnection();

    $boatId            = (int)($_POST['boat'] ?? 0);
    $damageDescription = trim($_POST['damage_description'] ?? '');
    $damageType        = trim($_POST['damage_type'] ?? '');
    $damageCategory    = trim($_POST['damage_category'] ?? '');
    $reporterName      = trim($_POST['reporter_name'] ?? '') ?: null;
    $reporterId        = (int)($_POST['reporter_id'] ?? 0) ?: null;

    // Abwärtskompatibel: ältere Formulare schicken das Bauteil in damage_type
    if (in_array($damageType, DAMAGE_CATEGORIES, true)) {
        if ($damageCategory === '') $damageCategory = $damageType;
        $damageType = '';
    }
    if (!in_array($damageType, DAMAGE_USABILITY, true)) {
        // Ob das Boot gesperrt wird, entscheidet sonst der Bootswart
        $damageType = 'Boot eingeschränkt nutzbar';
    }
    if (!in_array($damageCategory, DAMAGE_CATEGORIES, true)) $damageCategory = null;

    if (!$boatId || $damageDescription === '') {
        jsonResponse(['success' => false, 'message' => 'Boot und Schadensbeschreibung sind erforderlich'], 400);
    }
    $st = $db->prepare("SELECT id FROM boats WHERE id = :id");
    $st->execute(['id' => $boatId]);
    if (!$st->fetch()) jsonResponse(['success' => false, 'message' => 'Boot nicht gefunden'], 404);

    $photoPath = saveDamagePhoto($boatId);

    $params = [
        'boat_id'            => $boatId,
        'damage_description' => mb_substr($damageDescription, 0, 5000),
        'damage_type'        => $damageType,
        'reporter_id'        => $reporterId,
        'reporter_name'      => $reporterId ? null : $reporterName,
    ];
    try {
        $db->prepare("
            INSERT INTO boat_damages (boat_id, damage_description, damage_type, damage_category, photo_path, reporter_member_id, reporter_name)
            VALUES (:boat_id, :damage_description, :damage_type, :damage_category, :photo_path, :reporter_id, :reporter_name)
        ")->execute($params + ['damage_category' => $damageCategory, 'photo_path' => $photoPath]);
    } catch (\PDOException $e) {
        // Migration 2026-10_app_extension noch nicht ausgeführt → ohne neue Spalten speichern
        if (strpos($e->getMessage(), 'damage_category') === false && strpos($e->getMessage(), 'photo_path') === false) throw $e;
        error_log('[Kanuhub api/damages/create.php] Migration 2026-10 fehlt: ' . $e->getMessage());
        if ($damageCategory) $params['damage_description'] = '[' . $damageCategory . '] ' . $params['damage_description'];
        $db->prepare("
            INSERT INTO boat_damages (boat_id, damage_description, damage_type, reporter_member_id, reporter_name)
            VALUES (:boat_id, :damage_description, :damage_type, :reporter_id, :reporter_name)
        ")->execute($params);
    }

    jsonResponse([
        'success'   => true,
        'message'   => 'Schaden erfolgreich gemeldet',
        'damage_id' => (int)$db->lastInsertId(),
        'locked'    => $damageType === 'Boot nicht nutzbar',
    ]);

} catch (\Throwable $e) {
    error_log('[Kanuhub api/damages/create.php] Fehler: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    jsonResponse(['success' => false, 'message' => 'Schaden konnte nicht gespeichert werden'], 500);
}
