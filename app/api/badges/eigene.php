<?php
/**
 * Badges des eingeloggten Users laden — leitet zum Fahrtenbuch-Endpoint.
 * Nutzt die membership_no aus der Session.
 */
require_once __DIR__ . '/../../api/lib/auth.php';
require_once __DIR__ . '/../../api/lib/response.php';
require_once __DIR__ . '/../../config/config.php';

require_auth();
$user = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_error(405, 'Nur GET');

$mn = $user['membership_no'] ?? null;
if (!$mn) json_error(400, 'Mitgliedsnummer fehlt in Session — bitte neu anmelden');
if (!defined('FAHRTENBUCH_API_KEY') || !FAHRTENBUCH_API_KEY) {
    json_error(500, 'FAHRTENBUCH_API_KEY nicht konfiguriert');
}

$url = rtrim(FAHRTENBUCH_API_URL, '/')
     . '/api/badges/get-by-membership.php?membership_no=' . urlencode((string)$mn);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 8,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . FAHRTENBUCH_API_KEY],
    CURLOPT_USERAGENT      => 'Kanuhub-App/1.0',
]);
$raw  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err  = curl_error($ch);
curl_close($ch);

if ($err) json_error(502, 'Verbindung zum Fahrtenbuch fehlgeschlagen: ' . $err);
if ($code !== 200) {
    $body = json_decode($raw, true);
    json_error($code, $body['message'] ?? "Fahrtenbuch antwortet $code");
}

$data = json_decode($raw, true);
if (!is_array($data)) json_error(502, 'Ungültige Antwort vom Fahrtenbuch');

// "new"-Flag aus FB respektieren, plus eigene seen-Logik:
// FB-Endpoint "mark-seen" rufen wir vom Frontend gezielt auf wenn User die Page öffnet.
json_ok([
    'earned_count' => $data['earned_count'] ?? 0,
    'total_count'  => $data['total_count']  ?? 0,
    'new_count'    => $data['new_count']    ?? 0,
    'almost'       => $data['almost_badges'] ?? [],
    'badges'       => $data['badges']        ?? [],
    'grid_html'    => $data['badge_grid_html'] ?? null,
]);
