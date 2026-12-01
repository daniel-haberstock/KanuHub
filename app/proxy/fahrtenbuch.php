<?php
require_once __DIR__ . '/../api/lib/response.php';
require_once __DIR__ . '/../api/lib/auth.php';
require_once __DIR__ . '/../config/config.php';

require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error(405, 'Nur GET und POST erlaubt');
}

$resource = $_GET['resource'] ?? '';

// Statistik-Sichtbarkeit togglen (POST direkt an Fahrtenbuch weiterleiten)
if ($resource === 'statistik_visibility' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $base  = rtrim(FAHRTENBUCH_API_URL, '/');
    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $resp  = proxy_post($base . '/api/statistics/visibility.php', $body, true);
    if ($resp === null) json_error(502, 'Fahrtenbuch nicht erreichbar');
    // Session-Wert aktualisieren
    if (isset($resp['hide_statistics'])) {
        $_SESSION['hide_statistics']                  = $resp['hide_statistics'];
        $_SESSION['hide_statistics_locked']           = !empty($resp['locked'])           ? 1 : 0;
        $_SESSION['hide_statistics_returned_visible'] = !empty($resp['returned_visible']) ? 1 : 0;
    }
    json_ok($resp);
}

$base = rtrim(FAHRTENBUCH_API_URL, '/');

// POST-Handler (Reservieren/Stornieren) MÜSSEN vor der GET-Whitelist stehen,
// sonst antwortet der Proxy mit 400 "Unbekannte Ressource".

// POST für Reservierungen — Fahrtenbuch erwartet form-urlencoded $_POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $resource === 'reservierung') {
    csrf_check();
    require_once __DIR__ . '/../api/lib/fb_client.php';
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    // 14-Tage-Limit (Kalendertag, deutsche Zeit) — gleiche Regel wie im Fahrtenbuch
    $startDate = trim($body['start_date'] ?? '');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) json_error(400, 'Ungültiges Startdatum');
    $tz = new DateTimeZone('Europe/Berlin');
    if (new DateTime($startDate, $tz) > new DateTime('today +14 days', $tz)) {
        json_error(400, 'Reservierung nur bis 14 Tage im Voraus möglich');
    }

    // Nur Vereinsboote sind reservierbar (Privatboote: nicht Zuständigkeit des Vereins)
    $resBoatId = (int)($body['boat'] ?? $body['boat_id'] ?? 0);
    $istVerein = $resBoatId ? fb_ist_vereinsboot($resBoatId) : null;
    if ($istVerein === null) json_error(400, 'Boot nicht gefunden');
    if (!$istVerein)         json_error(403, 'Nur Vereinsboote können reserviert werden');

    // Reserviert wird immer für den angemeldeten User
    $body['member_name'] = $_SESSION['name'] ?? ($body['member_name'] ?? '');
    $body['member_id']   = fb_member_id();
    unset($body['admin_override']);

    $result = fb_post('/api/reservations/create.php', $body);
    if ($result[0] === 200 && !empty($result[1]['success'])) invalidate_boat_caches();
    fb_forward($result, 'Reservierung fehlgeschlagen');
}

// POST für Reservierung stornieren
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $resource === 'reservierung_cancel') {
    csrf_check();
    require_once __DIR__ . '/../api/lib/fb_client.php';
    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $rid  = (int)($body['reservation_id'] ?? 0);
    if (!$rid) json_error(400, 'reservation_id erforderlich');

    // Sicherheits-Check: nur eigene Reservierung darf storniert werden (oder Vorstand)
    $isVorstand = (($_SESSION['rolle'] ?? '') === 'vorstand');
    if (!$isVorstand) {
        try {
            $st = fb_db()->prepare('SELECT member_id FROM boat_reservations WHERE id = ?');
            $st->execute([$rid]);
            $owner = $st->fetchColumn();
        } catch (Throwable $e) {
            error_log('[proxy reservierung_cancel] ' . $e->getMessage());
            json_error(503, 'Fahrtenbuch momentan nicht erreichbar');
        }
        if ($owner === false) json_error(404, 'Reservierung nicht gefunden');
        if ((int)$owner !== (int)fb_member_id()) json_error(403, 'Nur eigene Reservierungen können storniert werden');
    }

    $result = fb_post('/api/reservations/cancel.php', ['reservation_id' => $rid, 'acting_member_id' => fb_member_id()]);
    if ($result[0] === 200 && !empty($result[1]['success'])) invalidate_boat_caches();
    fb_forward($result, 'Stornierung fehlgeschlagen');
}

// Whitelist: resource → [url, ttl_seconds, needs_auth_header]
$routes = [
    'wetter'        => [$base . '/api/weather/data.php',                      300, false],
    'pegelstand'    => [$base . '/api/weather/data.php',                      300, false],  // alias, gleiche API
    'termine'       => [$base . '/api/events/upcoming.php?days=60',           300, false],
    'boote'         => [$base . '/api/boats/all.php',                         30,  false],  // inkl. Status (frei/belegt/gesperrt)
    'alle_boote'    => [$base . '/api/boats/all.php',                         120, false],
    'reservierungen'=> [$base . '/api/boats/reserved.php',                    60,  false],
    'statistik'     => [$base . '/api/statistics/club.php',                   300, true],
    'dashboard'     => [$base . '/api/statistics/dashboard.php',              300, true],
];

if (!isset($routes[$resource])) {
    json_error(400, 'Unbekannte Ressource');
}

// Statistik nur für sichtbare Mitglieder (hide_statistics = 0 oder null = noch nicht entschieden)
if (($resource === 'statistik' || $resource === 'dashboard') && isset($_SESSION['hide_statistics']) && $_SESSION['hide_statistics'] === 1) {
    json_error(403, 'Statistik nicht verfügbar — du bist in der Rangliste unsichtbar geschaltet');
}

[$url, $ttl, $needsAuth] = $routes[$resource];

// Dashboard: membership_no automatisch ermitteln, falls nicht uebergeben.
// Erst Session, dann live aus bekannte_nutzer (falls User Login VOR Migration 012 war).
if ($resource === 'dashboard' && empty($_GET['membership_no'])) {
    if (!empty($_SESSION['membership_no'])) {
        $_GET['membership_no'] = $_SESSION['membership_no'];
    } elseif (!empty($_SESSION['user_id'])) {
        try {
            require_once __DIR__ . '/../api/lib/db.php';
            $stmt = db()->prepare('SELECT membership_no FROM bekannte_nutzer WHERE user_id = ?');
            $stmt->execute([$_SESSION['user_id']]);
            $mn = $stmt->fetchColumn();
            if ($mn) {
                $_GET['membership_no']      = $mn;
                $_SESSION['membership_no']  = $mn; // Cache in Session
            }
        } catch (Throwable $e) { /* ignore — kommt unten als 400 zurueck */ }
    }
}


// Cache prüfen
// Saison gehoert in den Key — sonst liefert die Saison-Auswahl immer die gecachte aktuelle Saison
$cacheKey = $resource . '_' . (isset($_GET['membership_no']) ? $_GET['membership_no'] : '')
          . (isset($_GET['saison']) ? '_' . preg_replace('/[^0-9-]/', '', (string)$_GET['saison']) : '');
$cached   = cache_get($cacheKey);
if ($cached !== null) {
    header('X-Cache: hit');
    json_ok(fuer_user($resource, $cached));
}

// API-Aufruf
if (isset($_GET['membership_no'])) {
    $url .= (strpos($url, '?') !== false ? '&' : '?') . 'membership_no=' . urlencode($_GET['membership_no']);
}
if (isset($_GET['saison'])) {
    $url .= (strpos($url, '?') !== false ? '&' : '?') . 'saison=' . urlencode($_GET['saison']);
}

$headers = ['Accept: application/json'];
if ($needsAuth && FAHRTENBUCH_API_KEY) {
    $headers[] = 'Authorization: Bearer ' . FAHRTENBUCH_API_KEY;
}

$data = proxy_get($url, $headers);

if ($data === null) {
    // Stale cache als Fallback
    $stale = cache_get_stale($cacheKey);
    if ($stale !== null) {
        header('X-Cache: stale');
        json_ok($stale);
    }
    $msg = 'Daten momentan nicht verfügbar';
    if (defined('DEBUG') && DEBUG && isset($LAST_PROXY_DEBUG)) {
        http_response_code(503);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'error'   => $msg,
            '_debug'  => $LAST_PROXY_DEBUG,
            'resource'=> $resource,
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }
    json_error(503, $msg);
}

// Pegel-Werte mit Delta korrigieren (vor dem Cache speichern, sonst landet Roh-Wert im Cache)
if ($resource === 'pegelstand' || $resource === 'wetter') {
    $data = wetter_apply_delta($data);
}

cache_set($cacheKey, $data, $ttl);
header('X-Cache: miss');
json_ok(fuer_user($resource, $data));

/**
 * Nachbearbeitung pro Request (der Cache bleibt ungefiltert und geteilt):
 * Bootsliste filtern, Reservierungen als "meine" markieren.
 */
function fuer_user(string $resource, array $data): array {
    if ($resource === 'boote' || $resource === 'alle_boote') return boote_fuer_user($data);
    if ($resource === 'reservierungen') {
        require_once __DIR__ . '/../api/lib/fb_client.php';
        $me = (int)(fb_member_id() ?? 0);
        foreach ($data['reservations'] ?? [] as $i => $r) {
            // Fahrtenbuch-member_id, nicht App-user_id
            $data['reservations'][$i]['is_mine'] = $me && (int)($r['member_id'] ?? 0) === $me;
        }
    }
    return $data;
}

/**
 * Bootsliste fuer den angemeldeten User: eigene Boote zuerst (is_own), dann Vereinsboote.
 * Fremde Privatboote werden nicht ausgeliefert. Der Cache bleibt ungefiltert (geteilt),
 * gefiltert wird pro Request.
 */
function boote_fuer_user(array $data): array {
    require_once __DIR__ . '/../api/lib/fb_client.php';
    $me = (int)(fb_member_id() ?? 0);
    $eigene = []; $verein = [];
    foreach ($data['boats'] ?? [] as $b) {
        $owner = (int)($b['owner_member_id'] ?? 0);
        $istEigenes = $me && ($owner
            ? $owner === $me
            : in_array($me, [(int)($b['default_crew_1'] ?? 0), (int)($b['default_crew_2'] ?? 0)], true));
        if ($istEigenes)                   $eigene[] = $b + ['is_own' => true];
        elseif (!empty($b['is_club_boat'])) $verein[] = $b + ['is_own' => false];
    }
    $data['boats'] = array_merge($eigene, $verein);
    return $data;
}

/**
 * Wendet PEGEL_DELTA_CM auf die Beta-API-Antwort an
 * und packt den konfigurierten Anzeigenamen rein.
 * Beta-Antwort: { wind, pegel: {current_cm, history[]}, watertemp }
 */
function wetter_apply_delta(array $data): array {
    $delta = defined('PEGEL_DELTA_CM') ? (int)PEGEL_DELTA_CM : 0;
    $name  = defined('PEGEL_NAME') ? PEGEL_NAME : '';

    if (!empty($data['pegel']) && is_array($data['pegel'])) {
        if (isset($data['pegel']['current_cm']) && is_numeric($data['pegel']['current_cm'])) {
            $data['pegel']['current_cm'] = (float)$data['pegel']['current_cm'] + $delta;
        }
        if (!empty($data['pegel']['history']) && is_array($data['pegel']['history'])) {
            foreach ($data['pegel']['history'] as &$h) {
                if (isset($h['value']) && is_numeric($h['value'])) {
                    $h['value'] = (float)$h['value'] + $delta;
                }
            }
            unset($h);
        }
        $data['pegel']['name']     = $name;
        $data['pegel']['delta_cm'] = $delta;
    }
    return $data;
}

// ── Hilfsfunktionen ──────────────────────────────────────────────────────

function proxy_get(string $url, array $headers = []): ?array {
    global $LAST_PROXY_DEBUG;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_USERAGENT      => 'Kanuhub-App/1.0',
    ]);
    $raw      = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err      = curl_error($ch);
    curl_close($ch);

    $LAST_PROXY_DEBUG = [
        'url'       => $url,
        'http_code' => $httpCode,
        'curl_err'  => $err,
        'body_preview' => $raw === false ? null : substr((string)$raw, 0, 500),
    ];

    if ($httpCode !== 200 || $raw === false) {
        return null;
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function proxy_post(string $url, array $body, bool $needsAuth): ?array {
    $ch = curl_init($url);
    $headers = ['Content-Type: application/json'];
    if ($needsAuth && FAHRTENBUCH_API_KEY) {
        $headers[] = 'Authorization: Bearer ' . FAHRTENBUCH_API_KEY;
    }
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_HTTPHEADER     => $headers,
    ]);
    $raw      = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) return null;
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : null;
}

function invalidate_boat_caches(): void {
    foreach (['reservierungen_', 'boote_', 'alle_boote_'] as $k) {
        @unlink(cache_path($k));
    }
}

function cache_path(string $key): string {
    return sys_get_temp_dir() . '/kh_proxy_' . md5($key) . '.json';
}

function cache_get(string $key): ?array {
    $file = cache_path($key);
    if (!file_exists($file)) return null;
    $data = json_decode(file_get_contents($file), true);
    if (!$data || time() > $data['expires']) {
        return null;
    }
    return $data['payload'];
}

function cache_get_stale(string $key): ?array {
    $file = cache_path($key);
    if (!file_exists($file)) return null;
    $data = json_decode(file_get_contents($file), true);
    return $data['payload'] ?? null;
}

function cache_set(string $key, array $payload, int $ttl): void {
    $file = cache_path($key);
    file_put_contents($file, json_encode([
        'expires' => time() + $ttl,
        'payload' => $payload,
    ], JSON_UNESCAPED_UNICODE));
}
