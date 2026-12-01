/**
 * Kanuhub Fahrtenbuch — Service Worker
 *
 * Zweck: Den Kiosk gegen kurze Internet-Aussetzer (geteiltes DSL) robust machen.
 *  - Navigationen (HTML-Shell): network-first, bei Ausfall letzte gecachte Seite →
 *    NIE wieder eine weiße Seite.
 *  - Statische Assets (CSS/JS/Fonts/Bilder/Vendor): stale-while-revalidate →
 *    laden sofort aus dem Cache, werden im Hintergrund erneuert.
 *  - /api/-Aufrufe: NICHT vom SW gecacht — das übernimmt die App selbst
 *    (KH.api GET-Cache in localStorage, sauberer für "Stand HH:MM").
 *
 * Strato bleibt die einzige Datenquelle. Der SW ist reiner Anzeige-Cache.
 */
'use strict';

const CACHE = 'kh-fahrtenbuch-v1';
const ASSET_RE = /\.(?:css|js|mjs|woff2?|ttf|otf|eot|png|jpe?g|gif|svg|webp|ico)(?:\?.*)?$/i;

self.addEventListener('install', function (event) {
    // Sofort aktiv werden, nicht erst nach Tab-Neustart.
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil((async function () {
        // Alte Cache-Versionen aufräumen.
        const keys = await caches.keys();
        await Promise.all(keys.filter(function (k) { return k !== CACHE; })
                              .map(function (k) { return caches.delete(k); }));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', function (event) {
    const req = event.request;
    if (req.method !== 'GET') return;             // Schreibvorgänge durchreichen
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return; // nur eigene Domain
    if (url.pathname.indexOf('/api/') !== -1) return; // API macht die App selbst

    if (req.mode === 'navigate') {
        event.respondWith(networkFirst(req));
    } else if (ASSET_RE.test(url.pathname)) {
        event.respondWith(staleWhileRevalidate(req));
    }
});

// Navigationen: erst Netz, bei Fehler letzter gecachter Stand, sonst Mini-Fallback.
async function networkFirst(req) {
    const cache = await caches.open(CACHE);
    try {
        const res = await fetch(req);
        if (res && res.ok) cache.put(req, res.clone());
        return res;
    } catch (e) {
        const cached = await cache.match(req, { ignoreSearch: true });
        if (cached) return cached;
        // Letzte gecachte Navigation überhaupt (z.B. Startseite) als Fallback.
        const any = (await cache.keys()).find(function (r) {
            return new URL(r.url).pathname.indexOf('/api/') === -1;
        });
        if (any) {
            const fb = await cache.match(any);
            if (fb) return fb;
        }
        return new Response(
            '<!doctype html><meta charset="utf-8"><meta http-equiv="refresh" content="8">' +
            '<title>Verbindung</title><body style="font-family:sans-serif;text-align:center;padding:18vh 1rem;background:#0b1f33;color:#fff">' +
            '<h2>Verbindung kurz unterbrochen</h2><p>Die Seite lädt automatisch neu, sobald das Netz zurück ist.</p></body>',
            { headers: { 'Content-Type': 'text/html; charset=utf-8' }, status: 503 }
        );
    }
}

// Assets: sofort aus Cache liefern, parallel im Hintergrund erneuern.
async function staleWhileRevalidate(req) {
    const cache  = await caches.open(CACHE);
    const cached = await cache.match(req);
    const network = fetch(req).then(function (res) {
        if (res && res.ok) cache.put(req, res.clone());
        return res;
    }).catch(function () { return null; });
    return cached || (await network) || new Response('', { status: 504 });
}
