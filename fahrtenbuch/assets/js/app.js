/**
 * Kanuhub Fahrtenbuch Beta — app.js
 * Initialisierung, globale Helpers, AJAX-Basis, Toast-System, Polling
 */
(function () {
    'use strict';

    // ── App-Daten aus PHP-Bootstrap ──────────────────────────────
    const appEl = document.getElementById('app-data');
    const Kanuhub = window.KH = JSON.parse(appEl ? appEl.textContent : '{}');
    KH.modal = {}; // Bootstrap-Modal-Instanzen Cache

    // ── Konfiguration Resilienz ──────────────────────────────────
    KH.config = Object.assign({
        apiTimeoutMs: 10000,  // Einzel-Request-Timeout (AbortController) — großzügig für langsame DSL
        apiRetries:   2,       // zusätzliche GET-Versuche bei Netz-/5xx-Fehler
        offlineStreak: 3,      // so viele Fehlschläge in Folge → erst dann "offline"-Banner
        pollBaseMs:   60000,   // Basis-Poll-Intervall (lang, da ~99% Einzelplatz am ThinClient)
        pollJitter:   0.2,     // ±20% Streuung gegen "Thundering Herd"
    }, KH.config || {});

    // ── GET-Cache (localStorage) ─────────────────────────────────
    // Letzter erfolgreicher Stand jedes GET-Endpunkts. Dient bei kurzem
    // Internet-Aussetzer als Fallback, damit die Oberfläche nicht "steht".
    const CACHE_PREFIX = 'kh:cache:';
    function cacheSet(endpoint, data) {
        try {
            localStorage.setItem(CACHE_PREFIX + endpoint,
                JSON.stringify({ t: Date.now(), d: data }));
        } catch (e) { /* Quota/Private-Mode: ignorieren */ }
    }
    function cacheGet(endpoint) {
        try {
            const raw = localStorage.getItem(CACHE_PREFIX + endpoint);
            return raw ? JSON.parse(raw) : null; // { t, d } | null
        } catch (e) { return null; }
    }
    KH._cacheGet = cacheGet;

    // ── Verbindungsstatus + Offline-Banner ───────────────────────
    KH.isOffline = false;
    KH.lastSyncAt = null;
    let _apiFailStreak = 0;  // aufeinanderfolgende API-Fehlschläge
    function setConnection(offline, since) {
        const changed = offline !== KH.isOffline;
        KH.isOffline = offline;
        if (!offline) KH.lastSyncAt = Date.now();
        updateOfflineBanner(since);
        if (changed) {
            document.dispatchEvent(new CustomEvent(offline ? 'kh:offline' : 'kh:online'));
        }
    }
    function fmtTime(ts) {
        if (!ts) return '';
        const d = new Date(ts);
        return ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2);
    }
    let _bannerEl = null;
    function updateOfflineBanner(sinceTs) {
        if (KH.isOffline) {
            if (!_bannerEl) {
                _bannerEl = document.createElement('div');
                _bannerEl.id = 'khOfflineBanner';
                _bannerEl.style.cssText =
                    'position:fixed;left:0;right:0;bottom:0;z-index:9999;' +
                    'background:#b45309;color:#fff;font-size:.85rem;text-align:center;' +
                    'padding:6px 12px;box-shadow:0 -2px 8px rgba(0,0,0,.2)';
                document.body.appendChild(_bannerEl);
            }
            const stand = fmtTime(sinceTs || KH.lastSyncAt);
            _bannerEl.innerHTML = '<i class="bi bi-wifi-off"></i> Keine Verbindung — ' +
                (stand ? 'angezeigter Stand ' + stand : 'warte auf Netz') +
                '. Aktualisiert automatisch.';
        } else if (_bannerEl) {
            _bannerEl.remove();
            _bannerEl = null;
        }
    }

    // ── AJAX-Helper ──────────────────────────────────────────────
    /**
     * Führt einen API-Request durch — ausfalltolerant:
     *  - AbortController-Timeout (kein unendliches Hängen bei Netz-Aussetzer)
     *  - Retry mit Backoff + Jitter bei Netzwerk-/5xx-Fehler (nur GET)
     *  - bei endgültigem GET-Fehler: letzter Cache-Stand statt Exception
     * @param {string} endpoint  Pfad relativ zu apiBase, z.B. '/boats/available.php'
     * @param {object} [options] fetch-Options
     * @returns {Promise<any>}
     */
    KH.api = async function (endpoint, options = {}) {
        const url    = KH.apiBase + endpoint;
        const method = (options.method || 'GET').toUpperCase();
        const isGet  = method === 'GET';
        const defaults = {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        };
        // GET wird wiederholt; Schreibvorgänge NICHT automatisch (Doppel-Insert-Gefahr;
        // echte Offline-Warteschlange folgt in Stufe 3).
        const maxAttempts = isGet ? (1 + KH.config.apiRetries) : 1;
        let lastErr;

        for (let attempt = 1; attempt <= maxAttempts; attempt++) {
            const ctrl  = new AbortController();
            const timer = setTimeout(() => ctrl.abort(), KH.config.apiTimeoutMs);
            try {
                const res = await fetch(url, Object.assign({}, defaults, options, { signal: ctrl.signal }));
                clearTimeout(timer);

                if (res.status === 401) {
                    document.dispatchEvent(new CustomEvent('kh:need-login'));
                    throw new Error('Nicht angemeldet');
                }
                if (!res.ok) {
                    // 5xx ist oft transient (Server/Proxy kurz weg) → retry
                    if (res.status >= 500 && attempt < maxAttempts) { lastErr = new Error('HTTP ' + res.status); }
                    else {
                        const text = await res.text().catch(() => '');
                        throw new Error('API-Fehler ' + res.status + ': ' + text.slice(0, 200));
                    }
                } else {
                    const data = await res.json();
                    if (isGet) cacheSet(endpoint, data);
                    _apiFailStreak = 0;     // Erfolg → Fehlerzähler zurücksetzen
                    setConnection(false);
                    return data;
                }
            } catch (e) {
                clearTimeout(timer);
                if (e && e.message === 'Nicht angemeldet') throw e; // Auth: nicht wiederholen
                lastErr = e;
            }

            // Backoff + Jitter vor dem nächsten Versuch
            if (attempt < maxAttempts) {
                const backoff = 400 * Math.pow(2, attempt - 1);
                const jitter  = backoff * (0.75 + Math.random() * 0.5);
                await new Promise(r => setTimeout(r, jitter));
            }
        }

        // Alle Versuche fehlgeschlagen.
        _apiFailStreak++;
        // "Offline" nur, wenn das OS offline meldet ODER mehrere Requests in Folge
        // scheitern. Ein einzelner langsamer/fehlerhafter Endpunkt soll NICHT die
        // ganze App als offline markieren (sonst Fehlalarm trotz Internet).
        const reallyOffline = (navigator.onLine === false) || (_apiFailStreak >= KH.config.offlineStreak);
        console.warn('[Kanuhub] API-Fehler bei ' + endpoint + ' (Fehler in Folge: ' + _apiFailStreak +
                     ', onLine=' + navigator.onLine + '):', lastErr && lastErr.message);

        // Bei GET letzten Stand liefern (Banner nur, wenn wirklich offline)
        if (isGet) {
            const cached = cacheGet(endpoint);
            if (cached) {
                if (reallyOffline) setConnection(true, cached.t);
                return cached.d;
            }
        }
        if (reallyOffline) setConnection(true);
        throw lastErr || new Error('Netzwerkfehler');
    };

    KH.post = function (endpoint, data) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => {
            if (v !== null && v !== undefined) body.append(k, v);
        });
        return KH.api(endpoint, { method: 'POST', body });
    };

    // ── Toast-System ─────────────────────────────────────────────
    KH.toast = function (msg, type = '') {
        const el = document.createElement('div');
        el.className = 'kh-toast' + (type ? ' kh-toast--' + type : '');
        el.textContent = msg;
        document.body.appendChild(el);
        setTimeout(() => el.remove(), 3500);
    };

    // ── Modal-Helper ─────────────────────────────────────────────
    KH.openModal = function (id) {
        if (!KH.modal[id]) {
            KH.modal[id] = new bootstrap.Modal(document.getElementById(id));
        }
        KH.modal[id].show();
    };
    KH.closeModal = function (id) {
        if (KH.modal[id]) KH.modal[id].hide();
    };

    // ── Login-Redirect bei 401 ────────────────────────────────────
    document.addEventListener('kh:need-login', function () {
        KH.openModal('loginModal');
    });

    // ── Polling ──────────────────────────────────────────────────
    // setTimeout-Rekursion statt setInterval: erlaubt Jitter pro Tick,
    // pausiert wenn die Seite versteckt ist (Kiosk im Standby/anderer Tab)
    // und macht Backoff, solange offline. Senkt die Dauerlast der DSL-Leitung.
    let _pollTimer = null;
    function scheduleNextPoll() {
        clearTimeout(_pollTimer);
        let base = KH.config.pollBaseMs;
        if (KH.isOffline) base = Math.min(base * 2, 180000); // offline: langsamer pollen
        const j     = KH.config.pollJitter;
        const delay = base * (1 - j + Math.random() * 2 * j);
        _pollTimer = setTimeout(function () {
            if (!document.hidden) {
                document.dispatchEvent(new CustomEvent('kh:poll'));
            }
            scheduleNextPoll();
        }, delay);
    }
    KH.startPolling = function (intervalMs) {
        if (intervalMs) KH.config.pollBaseMs = intervalMs;
        scheduleNextPoll();
    };
    KH.stopPolling = function () { clearTimeout(_pollTimer); };

    // Sofort aktualisieren, wenn die Seite wieder sichtbar wird oder das
    // Betriebssystem "online" meldet — dann nicht bis zum nächsten Tick warten.
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) document.dispatchEvent(new CustomEvent('kh:poll'));
    });
    window.addEventListener('online', function () {
        document.dispatchEvent(new CustomEvent('kh:poll'));
    });
    window.addEventListener('offline', function () { setConnection(true); });

    // ── Feedback ─────────────────────────────────────────────────
    document.addEventListener('click', function (e) {
        if (!e.target.closest('#sendFeedbackBtn')) return;
        const msg  = document.getElementById('feedbackMessage');
        const name = document.getElementById('feedbackMemberName');
        const res  = document.getElementById('feedbackResult');
        if (!msg || !msg.value.trim()) { if (msg) msg.focus(); return; }
        const btn = e.target.closest('#sendFeedbackBtn');
        btn.disabled = true;
        btn.innerHTML = '<i class="bi bi-hourglass-split"></i> Senden…';
        KH.post('/feedback/send.php', {
            message: msg.value.trim(),
            member_name: name ? name.value.trim() : '',
        }).then(() => {
            if (res) res.innerHTML = '<div class="kh-success"><i class="bi bi-check-circle-fill"></i> Danke für dein Feedback!</div>';
            msg.value = '';
            setTimeout(() => bootstrap.Modal.getInstance(document.getElementById('feedbackModal'))?.hide(), 1800);
        }).catch(() => {
            if (res) res.innerHTML = '<div class="kh-error">Senden fehlgeschlagen — bitte erneut versuchen.</div>';
        }).finally(() => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-send"></i> Senden';
        });
    });

    // ── Service Worker (App-Shell-Cache → keine weiße Seite mehr) ─
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register((KH.basePath || '') + '/service-worker.js')
                .catch(function (e) { console.warn('[Kanuhub] SW-Registrierung fehlgeschlagen:', e); });
        });
    }

    // ── DOM Ready ────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', function () {
        KH.startPolling(); // Basis-Intervall aus KH.config.pollBaseMs (60s)

        // Delegation: Modals öffnen via data-kh-modal
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-kh-modal]');
            if (btn) KH.openModal(btn.dataset.khModal);
        });

        // Delegation: Boot-Detail via data-boat-id
        document.addEventListener('click', function (e) {
            const row = e.target.closest('[data-boat-detail]');
            if (row) {
                const boatId = row.dataset.boatDetail;
                document.dispatchEvent(new CustomEvent('kh:open-boat-detail', { detail: { boatId } }));
            }
        });
    });

})();
