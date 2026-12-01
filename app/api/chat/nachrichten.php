<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../lib/auth.php';
require_once __DIR__ . '/../lib/db.php';
require_once __DIR__ . '/../lib/response.php';

session_init();
require_auth();
header('Content-Type: application/json');

$userId     = (int)$_SESSION['user_id'];
$isVorstand = is_vorstand();
$pdo        = db();
$method     = $_SERVER['REQUEST_METHOD'];

// ── Helpers ──────────────────────────────────────────────────────────────────

function kanal_zugang(PDO $pdo, int $kanalId, int $userId, bool $isVorstand): void {
    $stmt = $pdo->prepare("SELECT typ, zugang, trainingsgruppe_id FROM chat_kanaele WHERE id=? AND archiviert=0 AND COALESCE(geloescht,0)=0");
    $stmt->execute([$kanalId]);
    $k = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$k) json_error(404, 'Kanal nicht gefunden');

    // Direkt-Chat: Nur Mitglieder des Kanals duerfen schreiben
    if ($k['typ'] === 'direkt') {
        $m = $pdo->prepare("SELECT 1 FROM chat_direkt_mitglieder WHERE kanal_id=? AND user_id=?");
        $m->execute([$kanalId, $userId]);
        if (!$m->fetch()) json_error(403, 'Kein Zugang zu diesem Direkt-Chat');
        return;
    }

    if ($k['zugang'] === 'vorstand' && !$isVorstand) json_error(403, 'Kein Zugang');
    if ($k['zugang'] === 'trainingsgruppe') {
        $m = $pdo->prepare("SELECT 1 FROM bekannte_nutzer_gruppen WHERE gruppe_id=? AND user_id=?");
        $m->execute([$k['trainingsgruppe_id'], $userId]);
        if (!$m->fetch() && !$isVorstand) json_error(403, 'Kein Zugang');
    }
}

function fmt_msg(array $n, int $meId): array {
    $reaktionen = [];
    if (!empty($n['reaktionen_raw'])) {
        foreach ($n['reaktionen_raw'] as $r) {
            $reaktionen[] = [
                'emoji' => $r['emoji'],
                'count' => (int)$r['cnt'],
                'mine'  => (bool)$r['mine'],
            ];
        }
    }
    return [
        'id'          => (int)$n['id'],
        'kanal_id'    => (int)$n['kanal_id'],
        'user_id'     => (int)$n['user_id'],
        'user_name'   => $n['user_name'] ?? '',
        'inhalt'      => $n['geloescht'] ? null : $n['inhalt'],
        'bild_pfad'   => $n['geloescht'] ? null : $n['bild_pfad'],
        'antwort_auf' => $n['antwort_auf'] ? (int)$n['antwort_auf'] : null,
        'erstellt_am' => $n['erstellt_am'],
        'geloescht'   => (bool)$n['geloescht'],
        'geloescht_von' => isset($n['geloescht_von']) && $n['geloescht_von'] !== null ? (int)$n['geloescht_von'] : null,
        'reaktionen'  => $reaktionen,
        'antwort_vorschau' => $n['antwort_id'] ? [
            'id'        => (int)$n['antwort_id'],
            // Zitat einer gelöschten Nachricht: Inhalt nicht mehr ausliefern
            'inhalt'    => !empty($n['antwort_geloescht']) ? null : $n['antwort_inhalt'],
            'geloescht' => !empty($n['antwort_geloescht']),
            'user_name' => $n['antwort_user'],
        ] : null,
    ];
}

function lade_reaktionen(PDO $pdo, array $ids, int $userId): array {
    if (!$ids) return [];
    $ph   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("
        SELECT nachricht_id, emoji, COUNT(*) AS cnt,
               MAX(CASE WHEN user_id=? THEN 1 ELSE 0 END) AS mine
        FROM chat_reaktionen WHERE nachricht_id IN ($ph) GROUP BY nachricht_id, emoji
    ");
    $stmt->execute(array_merge([$userId], $ids));
    $map = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $map[$r['nachricht_id']][] = $r;
    }
    return $map;
}

function nachrichten_query(PDO $pdo, int $kanalId, string $where, array $params, string $order, int $limit): array {
    // 60-Tage-Filter: ältere Nachrichten werden nicht mehr ausgeliefert (auch nicht in der Verwaltung)
    $cutoff = "AND n.erstellt_am >= DATE_SUB(NOW(), INTERVAL 60 DAY)";
    $stmt = $pdo->prepare("
        SELECT n.id, n.kanal_id, n.user_id, bk.name AS user_name,
               n.inhalt, n.bild_pfad, n.antwort_auf, n.erstellt_am, n.geloescht, n.geloescht_von,
               an.id AS antwort_id, an.inhalt AS antwort_inhalt, an.geloescht AS antwort_geloescht, abk.name AS antwort_user
        FROM chat_nachrichten n
        LEFT JOIN bekannte_nutzer bk  ON bk.user_id = n.user_id
        LEFT JOIN chat_nachrichten an ON an.id = n.antwort_auf
        LEFT JOIN bekannte_nutzer abk ON abk.user_id = an.user_id
        WHERE n.kanal_id = ? $cutoff $where $order LIMIT $limit
    ");
    $stmt->execute(array_merge([$kanalId], $params));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function save_bekannt(PDO $pdo, int $userId): void {
    $name = $_SESSION['name'] ?? $_SESSION['user_name'] ?? '';
    if (!$name) return;
    $pdo->prepare("INSERT INTO bekannte_nutzer (user_id, name) VALUES (?,?) ON DUPLICATE KEY UPDATE name=VALUES(name)")
        ->execute([$userId, $name]);
}

function resize_upload(string $tmpPath, string $mime, string $destPath): void {
    $img = match($mime) {
        'image/jpeg' => imagecreatefromjpeg($tmpPath),
        'image/png'  => imagecreatefrompng($tmpPath),
        'image/gif'  => imagecreatefromgif($tmpPath),
        'image/webp' => imagecreatefromwebp($tmpPath),
        default      => false,
    };
    if (!$img) { move_uploaded_file($tmpPath, $destPath); return; }
    $w = imagesx($img); $h = imagesy($img);
    if ($w > 800) { $h = (int)($h * 800 / $w); $w = 800; }
    $dst = imagecreatetruecolor($w, $h);
    if ($mime === 'image/png') { imagealphablending($dst, false); imagesavealpha($dst, true); }
    imagecopyresampled($dst, $img, 0, 0, 0, 0, $w, $h, imagesx($img), imagesy($img));
    match($mime) {
        'image/png'  => imagepng($dst, $destPath),
        'image/gif'  => imagegif($dst, $destPath),
        'image/webp' => imagewebp($dst, $destPath),
        default      => imagejpeg($dst, $destPath, 85),
    };
    imagedestroy($img); imagedestroy($dst);
}

// ── GET ──────────────────────────────────────────────────────────────────────

if ($method === 'GET') {
    $kanalId = (int)($_GET['kanal_id'] ?? 0);
    if (!$kanalId) json_error(400, 'kanal_id fehlt');
    kanal_zugang($pdo, $kanalId, $userId, $isVorstand);

    $limit  = min((int)($_GET['limit'] ?? 30), 100);
    $after  = isset($_GET['after'])  ? (int)$_GET['after']  : null;
    $before = isset($_GET['before']) ? (int)$_GET['before'] : null;

    if ($after !== null) {
        $rows = nachrichten_query($pdo, $kanalId, 'AND n.id > ?', [$after], 'ORDER BY n.id ASC', $limit);
    } elseif ($before !== null) {
        $rows = nachrichten_query($pdo, $kanalId, 'AND n.id < ?', [$before], 'ORDER BY n.id DESC', $limit);
        $rows = array_reverse($rows);
    } else {
        $rows = nachrichten_query($pdo, $kanalId, '', [], 'ORDER BY n.id DESC', $limit);
        $rows = array_reverse($rows);
    }

    $ids  = array_column($rows, 'id');
    $rMap = lade_reaktionen($pdo, $ids, $userId);
    foreach ($rows as &$row) {
        $row['reaktionen_raw'] = $rMap[$row['id']] ?? [];
    }
    json_ok(array_map(fn($r) => fmt_msg($r, $userId), $rows));
}

// ── POST ─────────────────────────────────────────────────────────────────────

if ($method === 'POST') {
    csrf_check();
    $kanalId = (int)($_POST['kanal_id'] ?? 0);
    if (!$kanalId) json_error(400, 'kanal_id fehlt');
    kanal_zugang($pdo, $kanalId, $userId, $isVorstand);

    $inhalt     = trim($_POST['inhalt'] ?? '');
    $antwortAuf = (int)($_POST['antwort_auf'] ?? 0) ?: null;
    $bildPfad   = null;

    if (!empty($_FILES['bild']['tmp_name'])) {
        $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
        $finfo   = new finfo(FILEINFO_MIME_TYPE);
        $mime    = $finfo->file($_FILES['bild']['tmp_name']);
        if (!in_array($mime, $allowed)) json_error(400, 'Ungültiger Dateityp');
        if ($_FILES['bild']['size'] > 5 * 1024 * 1024) json_error(400, 'Datei zu groß (max 5 MB)');

        $ext  = match($mime) {'image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp',default=>'jpg'};
        $dir  = __DIR__ . '/../../uploads/chat/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        $fname    = uniqid('chat_', true) . '.' . $ext;
        resize_upload($_FILES['bild']['tmp_name'], $mime, $dir . $fname);
        $bildPfad = 'chat/' . $fname;
    }

    if (!$inhalt && !$bildPfad) json_error(400, 'Inhalt oder Bild fehlt');

    $pdo->prepare("INSERT INTO chat_nachrichten (kanal_id, user_id, inhalt, bild_pfad, antwort_auf) VALUES (?,?,?,?,?)")
        ->execute([$kanalId, $userId, $inhalt ?: null, $bildPfad, $antwortAuf]);
    $newId = (int)$pdo->lastInsertId();

    save_bekannt($pdo, $userId);

    $rows = nachrichten_query($pdo, $kanalId, 'AND n.id = ?', [$newId], '', 1);
    if (!$rows) json_error(500, 'Nachricht nicht gefunden');
    $rows[0]['reaktionen_raw'] = [];

    // Auto-Push an Kanal-Abonnenten (fail-silent wenn VAPID/Composer fehlt)
    // Nur an Kanal-Berechtigte (DM: nur Gesprächspartner), nie als Broadcast.
    require_once __DIR__ . '/../lib/push.php';
    require_once __DIR__ . '/../lib/chat_zugang.php';
    $kanalNameStmt = $pdo->prepare("SELECT name, typ FROM chat_kanaele WHERE id = ?");
    $kanalNameStmt->execute([$kanalId]);
    $kanalRow   = $kanalNameStmt->fetch(PDO::FETCH_ASSOC) ?: [];
    $authorName = $_SESSION['name'] ?? 'Jemand';
    $pushTitel  = ($kanalRow['typ'] ?? '') === 'direkt'
                ? $authorName
                : ($kanalRow['name'] ?? 'Chat') . ': ' . $authorName;
    $preview    = $inhalt ? mb_substr($inhalt, 0, 120) : '[Bild]';
    $empfaenger = chat_push_empfaenger($pdo, $kanalId, $userId);
    if ($empfaenger) {
        send_push($pushTitel, $preview, '#/chat?kanal=' . $kanalId, 'chat', $kanalId, $empfaenger);
    }

    json_ok(fmt_msg($rows[0], $userId));
}

// ── DELETE ───────────────────────────────────────────────────────────────────

if ($method === 'DELETE') {
    csrf_check();
    $id = (int)($_GET['id'] ?? 0);
    if (!$id) json_error(400, 'id fehlt');

    $stmt = $pdo->prepare("SELECT n.user_id, n.kanal_id, k.typ AS kanal_typ
                           FROM chat_nachrichten n JOIN chat_kanaele k ON k.id = n.kanal_id
                           WHERE n.id = ?");
    $stmt->execute([$id]);
    $msg = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$msg) json_error(404, 'Nicht gefunden');

    $istAutor    = (int)$msg['user_id'] === $userId;
    $istDirektKanal = ($msg['kanal_typ'] ?? '') === 'direkt';

    // Im 1:1-DM darf jedes Kanal-Mitglied löschen — Berechtigungs-Check über chat_direkt_mitglieder
    $istKanalMitglied = false;
    if ($istDirektKanal) {
        $stCheck = $pdo->prepare("SELECT 1 FROM chat_direkt_mitglieder WHERE kanal_id = ? AND user_id = ?");
        $stCheck->execute([$msg['kanal_id'], $userId]);
        $istKanalMitglied = (bool)$stCheck->fetchColumn();
    }

    if (!$istAutor && !$isVorstand && !($istDirektKanal && $istKanalMitglied)) {
        json_error(403, 'Keine Berechtigung');
    }

    // Soft-Delete: nur Flag setzen. Gelöschte Inhalte werden nirgends mehr
    // ausgeliefert — weder in der App noch in der Verwaltung (auch nicht Super-Admin).
    $pdo->prepare("UPDATE chat_nachrichten SET geloescht=1, geloescht_am=NOW(), geloescht_von=? WHERE id=?")
        ->execute([$userId, $id]);
    json_ok(['ok' => true]);
}

json_error(405, 'Method not allowed');
