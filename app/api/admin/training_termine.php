<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../config/config.php';

require_vorstand();
$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'];

// GET: Liste aller wiederkehrenden Termine (optional pro Trainingsgruppe)
if ($method === 'GET') {
    $gid = isset($_GET['trainingsgruppe_id']) ? (int)$_GET['trainingsgruppe_id'] : 0;
    if ($gid) {
        $stmt = $pdo->prepare("SELECT * FROM trainingsgruppe_termine WHERE trainingsgruppe_id = ? ORDER BY wochentag, uhrzeit");
        $stmt->execute([$gid]);
    } else {
        $stmt = $pdo->query("SELECT * FROM trainingsgruppe_termine ORDER BY trainingsgruppe_id, wochentag, uhrzeit");
    }
    json_ok($stmt->fetchAll(PDO::FETCH_ASSOC));
}

if (!in_array($method, ['POST','PUT','DELETE'])) json_error(405, 'Methode nicht erlaubt');
csrf_check();

$body = json_decode(file_get_contents('php://input'), true) ?? [];

if ($method === 'POST') {
    $gid          = (int)($body['trainingsgruppe_id'] ?? 0);
    $bez          = trim($body['bezeichnung'] ?? '');
    $wochentag    = (int)($body['wochentag'] ?? 0);
    $uhrzeit      = trim($body['uhrzeit'] ?? '');
    $dauer        = (int)($body['dauer_minuten'] ?? 90);
    $ort          = trim($body['ort'] ?? '') ?: null;
    $beschr       = trim($body['beschreibung'] ?? '') ?: null;
    $modus        = ($body['anmeldemodus'] ?? 'opt_out') === 'opt_in' ? 'opt_in' : 'opt_out';

    if ($gid <= 0)               json_error(400, 'trainingsgruppe_id erforderlich');
    if ($bez === '')             json_error(400, 'Bezeichnung erforderlich');
    if ($wochentag < 1 || $wochentag > 7) json_error(400, 'Wochentag 1-7 erforderlich');
    if (!preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $uhrzeit)) json_error(400, 'Ungültige Uhrzeit (HH:MM)');

    // Plausibilitaet: Trainingsgruppe muss existieren + training_gruppe=1
    $check = $pdo->prepare("SELECT 1 FROM redaxo_gruppen WHERE id = ? AND training_gruppe = 1");
    $check->execute([$gid]);
    if (!$check->fetch()) json_error(400, 'Trainingsgruppe ungültig oder nicht als training_gruppe=1 markiert');

    $stmt = $pdo->prepare("
        INSERT INTO trainingsgruppe_termine
            (trainingsgruppe_id, bezeichnung, wochentag, uhrzeit, dauer_minuten, ort, beschreibung, anmeldemodus)
        VALUES (?,?,?,?,?,?,?,?)
    ");
    $stmt->execute([$gid, $bez, $wochentag, $uhrzeit, $dauer, $ort, $beschr, $modus]);
    $newId = (int)$pdo->lastInsertId();

    // Optional: Push an alle Mitglieder der Trainingsgruppe (Default: ja)
    $sendPush = !isset($body['send_push']) || !empty($body['send_push']);
    if ($sendPush) {
        try {
            require_once __DIR__ . '/../lib/push.php';
            // Mitglieder der Gruppe ermitteln
            $stmtU = $pdo->prepare("SELECT user_id FROM bekannte_nutzer_gruppen WHERE gruppe_id = ?");
            $stmtU->execute([$gid]);
            $userIds = array_map('intval', $stmtU->fetchAll(PDO::FETCH_COLUMN));

            if ($userIds) {
                $tageDe = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
                $kurz = preg_replace('/:00$/', '', $uhrzeit);
                // Tagesgrenze: max. 1 "Neuer-Termin"-Push pro User pro Tag
                send_push_daily(
                    'neuer_termin',
                    "Neues Training: $bez",
                    "$tageDe[$wochentag] um $kurz" . ($ort ? " · $ort" : ''),
                    '#/trainingsgruppe',
                    $userIds
                );
            }
        } catch (Throwable $e) { /* fail-silent */ }
    }

    json_ok(['id' => $newId], 201);
}

if ($method === 'PUT') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_error(400, 'id erforderlich');

    $felder = [];
    $params = [];
    foreach (['bezeichnung','wochentag','uhrzeit','dauer_minuten','ort','beschreibung','anmeldemodus','aktiv'] as $f) {
        if (array_key_exists($f, $body)) {
            $felder[] = "`$f` = ?";
            $params[] = $f === 'anmeldemodus'
                ? (($body[$f] === 'opt_in') ? 'opt_in' : 'opt_out')
                : $body[$f];
        }
    }
    if (!$felder) json_error(400, 'Keine Felder zum Aktualisieren');
    $params[] = $id;
    $pdo->prepare("UPDATE trainingsgruppe_termine SET " . implode(',', $felder) . " WHERE id = ?")->execute($params);
    json_ok(['ok' => true]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) json_error(400, 'id erforderlich');
    $pdo->prepare("DELETE FROM trainingsgruppe_termine WHERE id = ?")->execute([$id]);
    json_ok(['ok' => true]);
}
