<?php
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/db.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/settings.php';
require_once __DIR__ . '/../../api/lib/audit.php';

require_vorstand();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $rows = db()->query("SELECT setting_key, setting_value FROM app_settings ORDER BY setting_key")
                ->fetchAll(PDO::FETCH_KEY_PAIR);
    json_ok($rows);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_error(405, 'Nur GET/POST');
csrf_check();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
if (!is_array($body) || !$body) json_error(400, 'Body leer');

foreach ($body as $k => $v) {
    $k = preg_replace('/[^a-z0-9_]/i', '', (string)$k);
    if ($k === '') continue;
    set_app_setting($k, $v === null ? null : (string)$v);
    audit_log('app_setting', 'app_settings', $k, ['neu' => $v]);
}

json_ok(['ok' => true]);
