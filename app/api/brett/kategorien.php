<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();
$user = current_user();

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $pdo  = db();
    $stmt = $pdo->query('SELECT * FROM brett_kategorien WHERE aktiv = 1
                          ORDER BY COALESCE(sort_order, 0) ASC, name ASC');
    json_ok($stmt->fetchAll());
}

if ($method === 'POST') {
    if ($user['rolle'] !== 'vorstand') json_error(403, 'Nur für Vorstand');
    csrf_check();

    $body = json_decode(file_get_contents('php://input'), true);
    $name = trim($body['name'] ?? '');
    $typ  = $body['typ'] ?? 'text';

    if (!$name) json_error(400, 'Name erforderlich');
    if (!in_array($typ, ['text', 'verkauf'])) json_error(400, 'Ungültiger Typ');

    $pdo  = db();
    $stmt = $pdo->prepare('INSERT INTO brett_kategorien (name, typ, erstellt_von) VALUES (?,?,?)');
    $stmt->execute([$name, $typ, $user['user_id']]);
    json_ok(['id' => (int)$pdo->lastInsertId()], 201);
}

json_error(405, 'Methode nicht erlaubt');
