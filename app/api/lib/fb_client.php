<?php
/**
 * HTTP-Client für schreibende Aufrufe an die Fahrtenbuch-API.
 *
 * Schreiben läuft IMMER über die FB-API (nicht per SQL über fb_db()), damit
 * Badges, Überschneidungsprüfung, Tracker, Mails usw. an einer Stelle bleiben.
 * Lesen per fb_db() ist erlaubt.
 * Wird vom Proxy fuer Reservieren/Stornieren benoetigt.
 */
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/db.php';

/**
 * POST an die Fahrtenbuch-API (form-urlencoded bzw. multipart bei Dateien).
 * Arrays werden als key[]=… kodiert (z.B. trip_experiences[]).
 *
 * @param array $files  ['feldname' => CURLFile]
 * @return array{0:int,1:?array}  [HTTP-Code (0 = nicht erreichbar), JSON-Antwort]
 */
function fb_post(string $path, array $fields, array $files = []): array {
    $url = rtrim(FAHRTENBUCH_API_URL, '/') . '/' . ltrim($path, '/');
    $headers = ['Accept: application/json'];
    if (defined('FAHRTENBUCH_API_KEY') && FAHRTENBUCH_API_KEY) {
        $headers[] = 'Authorization: Bearer ' . FAHRTENBUCH_API_KEY;
    }

    if ($files) {
        // multipart: verschachtelte Arrays manuell flach machen
        $post = [];
        foreach ($fields as $k => $v) {
            if (is_array($v)) {
                foreach (array_values($v) as $i => $item) $post[$k . '[' . $i . ']'] = (string)$item;
            } elseif ($v !== null) {
                $post[$k] = (string)$v;
            }
        }
        foreach ($files as $k => $f) $post[$k] = $f;
    } else {
        $post = http_build_query(array_filter($fields, fn($v) => $v !== null));
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $post,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_USERAGENT      => 'Kanuhub-App/1.0',
    ]);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($raw === false) return [0, null];
    $json = json_decode($raw, true);
    return [$code, is_array($json) ? $json : null];
}

/** GET an die Fahrtenbuch-API, liefert dekodiertes JSON oder null */
function fb_get(string $path, array $query = []): ?array {
    $url = rtrim(FAHRTENBUCH_API_URL, '/') . '/' . ltrim($path, '/');
    if ($query) $url .= (strpos($url, '?') !== false ? '&' : '?') . http_build_query($query);
    $headers = ['Accept: application/json'];
    if (defined('FAHRTENBUCH_API_KEY') && FAHRTENBUCH_API_KEY) {
        $headers[] = 'Authorization: Bearer ' . FAHRTENBUCH_API_KEY;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_USERAGENT      => 'Kanuhub-App/1.0',
    ]);
    $raw  = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($raw === false || $code !== 200) return null;
    $json = json_decode($raw, true);
    return is_array($json) ? $json : null;
}

/**
 * Leitet eine FB-Antwort an den App-Client weiter: Erfolg → json_ok, sonst Fehler
 * mit der (nutzerfreundlichen) Meldung des Fahrtenbuchs.
 */
function fb_forward(array $result, string $fallbackMsg): void {
    [$code, $resp] = $result;
    if ($code === 0) json_error(502, 'Fahrtenbuch nicht erreichbar');
    if ($code >= 200 && $code < 300 && !empty($resp['success'])) json_ok($resp);
    $status = ($code >= 400 && $code < 600) ? $code : 502;
    $extra  = isset($resp['conflicts']) ? ['conflicts' => $resp['conflicts']] : [];
    json_error($status, $resp['message'] ?? $resp['error'] ?? $fallbackMsg, $extra);
}

/**
 * Fahrtenbuch-members.id des angemeldeten Users.
 * Primär über membership_no (wie api/fahrt/*), Fallback Session-user_id
 * (die beim Login = members.id gesetzt wird).
 */
function fb_member_id(?array $user = null): ?int {
    static $cache = null;
    if ($cache !== null) return $cache ?: null;
    $user = $user ?? (function_exists('current_user') ? current_user() : []);
    $mn = $user['membership_no'] ?? ($_SESSION['membership_no'] ?? null);
    if ($mn) {
        try {
            $st = fb_db()->prepare('SELECT id FROM members WHERE membership_no = ? LIMIT 1');
            $st->execute([$mn]);
            $id = (int)$st->fetchColumn();
            if ($id) return $cache = $id;
        } catch (Throwable $e) {
            error_log('[fb_member_id] ' . $e->getMessage());
        }
    }
    $cache = (int)($_SESSION['user_id'] ?? 0);
    return $cache ?: null;
}

/**
 * Ist das Boot ein Vereinsboot? (gleiche Kennung wie die Bootsliste: is_club_boat aus api/boats/all.php)
 * Reservierungen und Schadensmeldungen gibt es nur für Vereinsboote.
 * @return bool|null  null = Boot unbekannt / Fahrtenbuch nicht erreichbar
 */
function fb_ist_vereinsboot(int $boatId): ?bool {
    $all = fb_get('/api/boats/all.php');
    if ($all === null) return null;
    foreach ($all['boats'] ?? [] as $b) {
        if ((int)$b['id'] === $boatId) return !empty($b['is_club_boat']);
    }
    return null;
}

/** Proxy-Cache für Boots-/Reservierungslisten leeren (gleiche Keys wie proxy/fahrtenbuch.php) */
function fb_invalidate_proxy_cache(): void {
    foreach (['reservierungen_', 'boote_', 'alle_boote_'] as $k) {
        @unlink(sys_get_temp_dir() . '/kh_proxy_' . md5($k) . '.json');
    }
}
