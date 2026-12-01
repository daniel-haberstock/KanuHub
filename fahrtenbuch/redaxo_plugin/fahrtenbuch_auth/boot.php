<?php
/**
 * Fahrtenbuch API Plugin
 *
 * Stellt APIs für das Fahrtenbuch bereit:
 * - POST /api/fahrtenbuch/auth     → Mitglieder-Authentifizierung (YCom)
 * - GET  /api/fahrtenbuch/termine  → Kommende Vereinstermine (rex_termine)
 * - GET  /api/fahrtenbuch/members  → Alle Mitglieder mit YCom-Gruppen (Kanuhub-App)
 */

// API-Routen registrieren
if (rex::isBackend() || rex::isFrontend()) {
    rex_extension::register('PACKAGES_INCLUDED', function() {
        // API nur im Frontend verfügbar machen
        if (!rex::isBackend()) {
            $uri = $_SERVER['REQUEST_URI'] ?? '';

            // Auth-API: POST /api/fahrtenbuch/auth
            if (strpos($uri, '/api/fahrtenbuch/auth') !== false) {
                require_once __DIR__ . '/lib/api_auth.php';
                exit;
            }

            // Termine-API: GET /api/fahrtenbuch/termine
            if (strpos($uri, '/api/fahrtenbuch/termine') !== false) {
                require_once __DIR__ . '/lib/api_termine.php';
                exit;
            }

            // Members-API: GET /api/fahrtenbuch/members  (Bearer-Auth)
            if (strpos($uri, '/api/fahrtenbuch/members') !== false) {
                require_once __DIR__ . '/lib/api_members.php';
                exit;
            }
        }
    });
}
