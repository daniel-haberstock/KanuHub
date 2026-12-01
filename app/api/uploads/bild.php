<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/response.php';

require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET erlaubt');

$pfad = rawurldecode($_GET['pfad'] ?? '');

// Nur erlaubte Präfixe
if (!preg_match('/^(chat|brett)\//', $pfad)) json_error(400, 'Ungültiger Pfad');

// Pfad-Traversal verhindern
if (strpos($pfad, '..') !== false || strpos($pfad, "\0") !== false) {
    json_error(400, 'Ungültiger Pfad');
}

$fullPath = realpath(__DIR__ . '/../../uploads/' . $pfad);
$uploadDir = realpath(__DIR__ . '/../../uploads/');

if (!$fullPath || !str_starts_with($fullPath, $uploadDir)) {
    json_error(404, 'Datei nicht gefunden');
}

if (!file_exists($fullPath)) json_error(404, 'Datei nicht gefunden');

$mime = mime_content_type($fullPath);
$allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
if (!in_array($mime, $allowed, true)) json_error(403, 'Zugriff verweigert');

header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($fullPath));
header('Cache-Control: private, max-age=86400');
readfile($fullPath);
exit;
