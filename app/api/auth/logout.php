<?php
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../api/lib/auth.php';

$method = $_SERVER['REQUEST_METHOD'];

// Beide Methoden erlaubt:
// - POST: für SPA/App (mit CSRF-Token, gibt JSON zurück)
// - GET:  für Admin-Backend-Link (idempotent, ohne CSRF, redirect zum Login)
if (!in_array($method, ['POST', 'GET'], true)) {
    json_error(405, 'Nur POST/GET erlaubt');
}

session_init();

if ($method === 'POST' && !empty($_SESSION['user_id'])) {
    csrf_check();
}

$_SESSION = [];

if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(
        session_name(), '', time() - 3600,
        $p['path'], $p['domain'],
        $p['secure'], $p['httponly']
    );
}

session_destroy();

if ($method === 'GET') {
    // Admin-Backend-Logout: Redirect zur Admin-Login-Seite
    header('Location: /admin/');
    exit;
}

json_ok(['ok' => true]);
