<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $st = $pdo->prepare("SELECT prio, name, telefon, beziehung FROM notfall_kontakte
                         WHERE user_id = ? ORDER BY prio ASC");
    $st->execute([$user['user_id']]);
    json_ok($st->fetchAll(PDO::FETCH_ASSOC));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur GET/POST');
csrf_check();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$kontakte = $body['kontakte'] ?? [];
if (!is_array($kontakte)) json_error(400, 'kontakte muss Array sein');

// Slots 1-3 verarbeiten
$pdo->beginTransaction();
try {
    $pdo->prepare("DELETE FROM notfall_kontakte WHERE user_id = ?")->execute([$user['user_id']]);

    $ins = $pdo->prepare("INSERT INTO notfall_kontakte (user_id, prio, name, telefon, beziehung)
                          VALUES (?,?,?,?,?)");
    foreach ($kontakte as $i => $k) {
        $prio = $i + 1;
        if ($prio > 3) break;
        $name = trim((string)($k['name'] ?? ''));
        $tel  = trim((string)($k['telefon'] ?? ''));
        $bez  = trim((string)($k['beziehung'] ?? '')) ?: null;
        if ($name === '' || $tel === '') continue;  // leere Slots überspringen
        $ins->execute([$user['user_id'], $prio, mb_substr($name, 0, 120), mb_substr($tel, 0, 50), $bez ? mb_substr($bez, 0, 60) : null]);
    }
    $pdo->commit();
    json_ok(['ok' => true]);
} catch (Throwable $e) {
    $pdo->rollBack();
    json_error(500, $e->getMessage());
}
