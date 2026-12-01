<?php
/**
 * UI-Token für schreibende API-Aufrufe aus den eigenen Oberflächen (V2, Classic).
 *
 * Die Seiten (index.php → layouts/*) liegen hinter Basic Auth, die API (/api/*)
 * nicht. Damit die API trotzdem nur von berechtigten Oberflächen beschrieben
 * werden kann, bettet die Seite ein signiertes, zeitlich begrenztes Token ein,
 * das ein kleines Inline-Script automatisch an alle /api/-Requests hängt
 * (Header X-FB-UI-Token). Geprüft wird es in api/_auth_write.php.
 */

require_once __DIR__ . '/../config/config.php';

const FB_UI_TOKEN_TTL = 45 * 86400; // 45 Tage — Kiosk-Terminals laden selten neu

function fb_ui_secret(): string {
    return hash('sha256', 'fb-ui-token|' . (defined('DB_PASS') ? DB_PASS : '') . '|' . (defined('REDAXO_API_TOKEN') ? REDAXO_API_TOKEN : ''));
}

function fb_ui_token(): string {
    $ts = (string)time();
    return $ts . '.' . hash_hmac('sha256', $ts, fb_ui_secret());
}

function fb_ui_token_valid(string $token): bool {
    if (!preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $token, $m)) return false;
    $ts = (int)$m[1];
    if ($ts > time() + 300 || $ts < time() - FB_UI_TOKEN_TTL) return false;
    return hash_equals(hash_hmac('sha256', $m[1], fb_ui_secret()), $m[2]);
}

/**
 * Gibt Meta-Tag + Inline-Script aus, das fetch() und XMLHttpRequest (jQuery)
 * für gleiche-Origin-Requests auf /api/ um den Header ergänzt.
 * Im <head> VOR allen anderen Scripts einbinden.
 */
function fb_ui_token_head(): void {
    $t = htmlspecialchars(fb_ui_token(), ENT_QUOTES);
    echo <<<HTML
<meta name="fb-ui-token" content="{$t}">
<script>
(function () {
    var tok = document.querySelector('meta[name="fb-ui-token"]').content;
    function isApi(url) {
        try { var u = new URL(url, location.href); return u.origin === location.origin && u.pathname.indexOf('/api/') !== -1; }
        catch (e) { return false; }
    }
    var origFetch = window.fetch;
    if (origFetch) {
        window.fetch = function (input, init) {
            var url = (typeof input === 'string') ? input : (input && input.url) || '';
            if (isApi(url)) {
                init = init || {};
                var h = new Headers(init.headers || (typeof input !== 'string' && input.headers) || {});
                h.set('X-FB-UI-Token', tok);
                init.headers = h;
            }
            return origFetch.call(this, input, init);
        };
    }
    var origOpen = XMLHttpRequest.prototype.open, origSend = XMLHttpRequest.prototype.send;
    XMLHttpRequest.prototype.open = function (m, url) { this._fbApi = isApi(url); return origOpen.apply(this, arguments); };
    XMLHttpRequest.prototype.send = function () { if (this._fbApi) { try { this.setRequestHeader('X-FB-UI-Token', tok); } catch (e) {} } return origSend.apply(this, arguments); };
})();
</script>

HTML;
}
