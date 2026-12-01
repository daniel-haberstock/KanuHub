<?php
/**
 * Schreib-Autorisierung für API-Endpunkte (POST).
 *
 * Akzeptiert:
 *   1. Bearer REDAXO_API_TOKEN       → Server-zu-Server (Vereins-App, REDAXO)
 *   2. Header X-FB-UI-Token          → eigene Oberflächen (V2/Classic, siehe includes/ui_token.php)
 *   3. Basic-Auth gegen .htpasswd    → Fallback, falls der Browser die Zugangsdaten mitschickt
 *
 * FB_WRITE_AUTH_ENFORCE (config.php) = false → nur protokollieren (logs/write_auth.log),
 * nichts blockieren. Nach Beobachtungsphase auf true stellen.
 *
 * Nutzung (direkt nach den require_once-Zeilen):
 *   require_once __DIR__ . '/../_auth_write.php';
 *   $auth = requireWriteAuth();   // ['via' => 'bearer'|'ui'|'basic'|'none']
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../includes/ui_token.php';

if (!defined('FB_WRITE_AUTH_ENFORCE')) define('FB_WRITE_AUTH_ENFORCE', false);
if (!defined('FB_HTPASSWD_PATH'))      define('FB_HTPASSWD_PATH', '');

function fb_auth_header(): string {
    return $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
}

function fb_is_bearer_request(): bool {
    $h = fb_auth_header();
    return defined('REDAXO_API_TOKEN') && REDAXO_API_TOKEN !== ''
        && preg_match('/^Bearer\s+(.+)$/i', $h, $m)
        && hash_equals(REDAXO_API_TOKEN, trim($m[1]));
}

function fb_basic_auth_valid(): bool {
    $user = $_SERVER['PHP_AUTH_USER'] ?? null;
    $pass = $_SERVER['PHP_AUTH_PW'] ?? null;
    if ($user === null && preg_match('/^Basic\s+(.+)$/i', fb_auth_header(), $m)) {
        $dec = base64_decode(trim($m[1]), true);
        if ($dec !== false && strpos($dec, ':') !== false) [$user, $pass] = explode(':', $dec, 2);
    }
    if ($user === null || FB_HTPASSWD_PATH === '' || !is_readable(FB_HTPASSWD_PATH)) return false;

    foreach (file(FB_HTPASSWD_PATH, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        [$u, $hash] = array_pad(explode(':', trim($line), 2), 2, '');
        if ($u !== $user || $hash === '') continue;
        if (strpos($hash, '$apr1$') === 0) return hash_equals($hash, fb_apr1_md5($pass, $hash));
        if (strpos($hash, '{SHA}') === 0)  return hash_equals($hash, '{SHA}' . base64_encode(sha1($pass, true)));
        return password_verify($pass, $hash) || hash_equals($hash, crypt($pass, $hash));
    }
    return false;
}

/** Apache-APR1-MD5 (htpasswd -m) */
function fb_apr1_md5(string $pw, string $hash): string {
    $parts = explode('$', $hash);
    $salt  = substr($parts[2] ?? '', 0, 8);
    $len   = strlen($pw);
    $text  = $pw . '$apr1$' . $salt;
    $bin   = md5($pw . $salt . $pw, true);
    for ($i = $len; $i > 0; $i -= 16) $text .= substr($bin, 0, min(16, $i));
    for ($i = $len; $i > 0; $i >>= 1)  $text .= ($i & 1) ? chr(0) : $pw[0];
    $bin = md5($text, true);
    for ($i = 0; $i < 1000; $i++) {
        $new = ($i & 1) ? $pw : $bin;
        if ($i % 3) $new .= $salt;
        if ($i % 7) $new .= $pw;
        $new .= ($i & 1) ? $bin : $pw;
        $bin = md5($new, true);
    }
    $tmp = '';
    foreach ([[0, 6, 12], [1, 7, 13], [2, 8, 14], [3, 9, 15], [4, 10, 5]] as [$a, $b, $c]) {
        $tmp = $bin[$a] . $bin[$b] . $bin[$c] . $tmp;
    }
    $tmp = chr(0) . chr(0) . $bin[11] . $tmp;
    $b64 = strtr(strrev(substr(base64_encode($tmp), 2)),
        'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789+/',
        './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz');
    return '$apr1$' . $salt . '$' . $b64;
}

function requireWriteAuth(): array {
    // Nur schreibende Methoden schützen — GET bleibt offen (Lese-Endpunkte/Kombi-Endpunkte)
    if (in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'OPTIONS'], true)) {
        return ['via' => 'read'];
    }
    $via = 'none';
    if (fb_is_bearer_request()) {
        $via = 'bearer';
    } elseif (fb_ui_token_valid($_SERVER['HTTP_X_FB_UI_TOKEN'] ?? '')) {
        $via = 'ui';
    } elseif (fb_basic_auth_valid()) {
        $via = 'basic';
    }

    $logLine = sprintf("%s\t%s\t%s\t%s\t%s\n",
        date('Y-m-d H:i:s'),
        $via === 'none' ? 'FAIL' : 'ok',
        $via,
        $_SERVER['SCRIPT_NAME'] ?? '?',
        $_SERVER['REMOTE_ADDR'] ?? '?'
    );
    @file_put_contents(__DIR__ . '/../logs/write_auth.log', $logLine, FILE_APPEND | LOCK_EX);

    if ($via === 'none' && FB_WRITE_AUTH_ENFORCE) {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'message' => 'Nicht autorisiert'], JSON_UNESCAPED_UNICODE);
        exit;
    }
    return ['via' => $via];
}
