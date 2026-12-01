<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/audit.php';
require_once __DIR__ . '/../../config/config.php';

require_auth();
$user = current_user();

$method = $_SERVER['REQUEST_METHOD'];
// Method-Override für FormData (Browser können kein multipart-PUT)
if ($method === 'POST' && !empty($_POST['_method'])) {
    $override = strtoupper(trim($_POST['_method']));
    if (in_array($override, ['PUT','DELETE'], true)) $method = $override;
}

// ── GET ──────────────────────────────────────────────────────────────────
if ($method === 'GET') {
    $pdo = db();
    $where = ['e.aktiv = 1'];
    $params = [];

    if (!empty($_GET['kategorie_id'])) {
        $where[] = 'e.kategorie_id = ?';
        $params[] = (int)$_GET['kategorie_id'];
    }

    $sql = 'SELECT e.*, k.name AS kategorie_name, k.typ AS kategorie_typ
            FROM brett_eintraege e
            JOIN brett_kategorien k ON e.kategorie_id = k.id
            WHERE ' . implode(' AND ', $where) . '
            ORDER BY e.erstellt_am DESC LIMIT 100';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    json_ok($stmt->fetchAll());
}

// ── POST – Erstellen ─────────────────────────────────────────────────────
if ($method === 'POST') {
    csrf_check();

    $kategorie_id = (int)($_POST['kategorie_id'] ?? 0);
    $titel        = trim($_POST['titel'] ?? '');
    $beschreibung = trim($_POST['beschreibung'] ?? '');
    $preis        = isset($_POST['preis']) && $_POST['preis'] !== '' ? (float)$_POST['preis'] : null;
    $zustand      = trim($_POST['zustand'] ?? '') ?: null;

    if (!$kategorie_id || !$titel) json_error(400, 'kategorie_id und Titel erforderlich');
    if (mb_strlen($titel) > 255) json_error(400, 'Titel zu lang');

    $bild_pfad = null;
    if (!empty($_FILES['bild']['tmp_name'])) {
        $bild_pfad = handleUpload($_FILES['bild'], $user['user_id']);
    }

    $pdo  = db();
    $stmt = $pdo->prepare("
        INSERT INTO brett_eintraege (kategorie_id, user_id, titel, beschreibung, preis, zustand, bild_pfad)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$kategorie_id, $user['user_id'], $titel, $beschreibung, $preis, $zustand, $bild_pfad]);

    // Auto-Push an Brett-Abonnenten (fail-silent)
    require_once __DIR__ . '/../lib/push.php';
    $kn = $pdo->prepare("SELECT name FROM brett_kategorien WHERE id = ?");
    $kn->execute([$kategorie_id]);
    $katName = $kn->fetchColumn() ?: 'Brett';
    $autorName = $user['name'] ?? 'Jemand';
    send_push("Brett — $katName", "$autorName: $titel", '#/brett', 'brett', $kategorie_id);

    json_ok(['id' => (int)$pdo->lastInsertId()], 201);
}

// ── PUT – Bearbeiten ─────────────────────────────────────────────────────
if ($method === 'PUT') {
    csrf_check();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_error(400, 'ID erforderlich');

    $pdo  = db();
    $stmt = $pdo->prepare('SELECT * FROM brett_eintraege WHERE id = ?');
    $stmt->execute([$id]);
    $entry = $stmt->fetch();
    if (!$entry) json_error(404, 'Nicht gefunden');
    if ($entry['user_id'] !== $user['user_id'] && $user['rolle'] !== 'vorstand') {
        json_error(403, 'Kein Zugriff');
    }

    // Quelle der Felder: bei multipart aus $_POST, sonst JSON-Body
    $isMultipart = $_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_POST['_method']);
    if ($isMultipart) {
        $src = $_POST;
    } else {
        $src = json_decode(file_get_contents('php://input'), true) ?? [];
    }

    $titel = trim($src['titel'] ?? $entry['titel']);
    $beschreibung = trim($src['beschreibung'] ?? $entry['beschreibung'] ?? '');
    $preis = isset($src['preis']) && $src['preis'] !== '' ? (float)$src['preis'] : $entry['preis'];
    $zustand = $src['zustand'] ?? $entry['zustand'];
    $bildLoeschen = !empty($src['bild_loeschen']);

    $bild_pfad = $entry['bild_pfad'];
    if ($isMultipart && !empty($_FILES['bild']['tmp_name'])) {
        // Neues Bild ersetzt altes
        $neu = handleUpload($_FILES['bild'], $user['user_id']);
        if ($neu) {
            if (!empty($entry['bild_pfad'])) {
                $alt = __DIR__ . '/../../uploads/brett/' . basename($entry['bild_pfad']);
                if (is_file($alt)) @unlink($alt);
            }
            $bild_pfad = $neu;
        }
    } elseif ($bildLoeschen && !empty($entry['bild_pfad'])) {
        $alt = __DIR__ . '/../../uploads/brett/' . basename($entry['bild_pfad']);
        if (is_file($alt)) @unlink($alt);
        $bild_pfad = null;
    }

    $upd = $pdo->prepare("UPDATE brett_eintraege SET titel=?,beschreibung=?,preis=?,zustand=?,bild_pfad=? WHERE id=?");
    $upd->execute([$titel, $beschreibung, $preis, $zustand, $bild_pfad, $id]);
    json_ok(['ok' => true]);
}

// ── DELETE ───────────────────────────────────────────────────────────────
if ($method === 'DELETE') {
    csrf_check();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_error(400, 'ID erforderlich');

    $pdo  = db();
    $stmt = $pdo->prepare('SELECT user_id FROM brett_eintraege WHERE id = ?');
    $stmt->execute([$id]);
    $entry = $stmt->fetch();
    if (!$entry) json_error(404, 'Nicht gefunden');
    if ($entry['user_id'] !== $user['user_id'] && $user['rolle'] !== 'vorstand') {
        json_error(403, 'Kein Zugriff');
    }

    // Soft-Delete mit Forensik-Metadaten — Inhalt bleibt unveraendert.
    $pdo->prepare('UPDATE brett_eintraege SET aktiv = 0, geloescht_am = NOW(), geloescht_von = ? WHERE id = ?')
        ->execute([$user['user_id'], $id]);
    audit_log('brett_eintrag_loeschen', 'brett_eintraege', $id, [
        'fremd' => $entry['user_id'] !== $user['user_id'],
    ]);
    json_ok(['ok' => true]);
}

json_error(405, 'Methode nicht erlaubt');

// ── Bild-Upload ───────────────────────────────────────────────────────────
function handleUpload(array $file, int $userId): string {
    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    $finfo   = new finfo(FILEINFO_MIME_TYPE);
    $mime    = $finfo->file($file['tmp_name']);

    if (!in_array($mime, $allowed, true)) json_error(400, 'Nur Bilder erlaubt (JPEG, PNG, GIF, WebP)');
    if ($file['size'] > 5 * 1024 * 1024) json_error(400, 'Datei zu groß (max. 5 MB)');

    $filename = $userId . '_' . time() . '_' . bin2hex(random_bytes(3)) . '.jpg';
    $dir      = __DIR__ . '/../../uploads/brett/';
    $destPath = $dir . $filename;

    // Bild skalieren mit GD
    $src = match($mime) {
        'image/jpeg' => imagecreatefromjpeg($file['tmp_name']),
        'image/png'  => imagecreatefrompng($file['tmp_name']),
        'image/gif'  => imagecreatefromgif($file['tmp_name']),
        'image/webp' => imagecreatefromwebp($file['tmp_name']),
        default      => null,
    };

    if ($src) {
        $w = imagesx($src);
        $h = imagesy($src);
        if ($w > 800) {
            $nh  = (int)($h * (800 / $w));
            $dst = imagecreatetruecolor(800, $nh);
            imagecopyresampled($dst, $src, 0, 0, 0, 0, 800, $nh, $w, $h);
            imagejpeg($dst, $destPath, 85);
            imagedestroy($dst);
        } else {
            imagejpeg($src, $destPath, 85);
        }
        imagedestroy($src);
    }

    return 'brett/' . $filename;
}
