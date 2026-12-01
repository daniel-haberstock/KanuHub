<?php
require_once __DIR__ . '/config/config.php';
header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: public, max-age=86400');
echo json_encode([
    'name'             => CLUB_NAME . ' App',
    'short_name'       => CLUB_SHORT_NAME,
    'description'      => CLUB_NAME . ' — Vereins-App fuer Mitglieder',
    'start_url'        => '/',
    'scope'            => '/',
    'id'               => '/',
    'display'          => 'standalone',
    'display_override' => ['standalone', 'minimal-ui'],
    'background_color' => '#ffffff',
    'theme_color'      => CLUB_COLOR_PRIMARY,
    'orientation'      => 'portrait',
    'lang'             => 'de',
    'categories'       => ['sports', 'lifestyle'],
    'prefer_related_applications' => false,
    'icons'            => [
        ['src' => 'assets/img/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'assets/img/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
