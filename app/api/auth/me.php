<?php
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error(405, 'Nur GET erlaubt');
}

require_auth();

// Session-Lifetime verlängern
session_regenerate_id(false);

json_ok([
    'user'       => current_user(),
    'csrf_token' => csrf_token(),
]);
