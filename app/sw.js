const CACHE_NAME = 'kh-app-v12';
const SHELL_FILES = [
  '/',
  '/assets/css/app.css',
  '/assets/js/app.js',
  '/assets/js/router.js',
  '/assets/js/api.js',
  '/assets/img/icons/icon-192.png',
  '/assets/img/icons/icon-512.png',
];

// Install: App-Shell cachen und sofort aktivieren.
// skipWaiting ist unkritisch: es tauscht nur den Worker, laufende Seiten
// behalten ihren geladenen Code. Ohne skipWaiting blieben installierte PWAs
// tagelang auf dem alten Worker (App wird selten komplett geschlossen).
self.addEventListener('install', event => {
  self.skipWaiting();
  event.waitUntil(
    caches.open(CACHE_NAME).then(cache => cache.addAll(SHELL_FILES.map(u => new Request(u, { cache: 'reload' }))))
  );
});

// Activate: alte Caches löschen, Kontrolle übernehmen. War vorher ein älterer
// Worker aktiv (= Update, nicht Erstinstallation), offene App-Fenster einmal neu
// laden — sonst laufen sie weiter mit dem alten, evtl. heuristisch gecachten Code.
self.addEventListener('activate', event => {
  // WICHTIG: In waitUntil nur Aufräumen + claim. Das Neuladen der Fenster darf
  // NICHT abgewartet werden — die Navigation wartet selbst auf die Aktivierung
  // (Deadlock, alle Seiten hängen). Daher erst nach dem Aktivieren anstoßen.
  const fertig = (async () => {
    const keys = await caches.keys();
    const altVorhanden = keys.some(k => k !== CACHE_NAME);
    await Promise.all(keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k)));
    await self.clients.claim();
    return altVorhanden;
  })();
  event.waitUntil(fertig.then(() => {}));
  fertig.then(altVorhanden => {
    if (!altVorhanden) return;
    setTimeout(async () => {
      const fenster = await self.clients.matchAll({ type: 'window' });
      for (const c of fenster) {
        // Gleiche URL mit #hash wäre nur eine Fragment-Navigation (kein Reload) → Query-Param
        const ziel = new URL(c.url);
        if (ziel.searchParams.get('_sw') === CACHE_NAME) continue;
        ziel.searchParams.set('_sw', CACHE_NAME);
        c.navigate(ziel.href).catch(() => {});
      }
    }, 500);
  });
});

// Kompatibilität: ältere Frontends schicken SKIP_WAITING
self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'SKIP_WAITING') {
    self.skipWaiting();
  }
});

// Fetch: Netzwerk-first, Cache-Fallback für App-Shell (offline)
self.addEventListener('fetch', event => {
  const { request } = event;
  const url = new URL(request.url);

  // API-Anfragen nie cachen
  if (url.pathname.startsWith('/api/') || url.pathname.startsWith('/proxy/')) {
    return;
  }

  // Cross-Origin (z.B. Badge-Bilder von externer Website) NICHT abfangen.
  // Sonst gibt's NS_BINDING_ABORTED weil opaque Responses nicht cachebar sind
  // und der CORS-Klon fehlschlägt.
  if (url.origin !== self.location.origin) {
    return;
  }

  // GET only — andere Methoden direkt durchreichen
  if (request.method !== 'GET') return;

  // App-Dateien immer beim Server revalidieren (ETag → 304), nie blind aus dem
  // Browser-HTTP-Cache. Navigations-Requests lassen sich nicht umkonfigurieren.
  const netz = request.mode === 'navigate' ? fetch(request) : fetch(request, { cache: 'no-cache' });

  event.respondWith(
    netz
      .then(resp => {
        if (resp.ok) {
          const clone = resp.clone();
          caches.open(CACHE_NAME).then(cache => cache.put(request, clone));
        }
        return resp;
      })
      .catch(() => caches.match(request))
  );
});

// Push: Notification anzeigen
self.addEventListener('push', event => {
  const data = event.data?.json() ?? {};
  event.waitUntil(
    self.registration.showNotification(data.title ?? 'Neue Nachricht', {
      body:    data.body ?? '',
      icon:    '/assets/img/icons/icon-192.png',
      badge:   '/assets/img/icons/icon-192.png',
      vibrate: [200, 100, 200],
      data:    { url: data.url ?? '/' },
    })
  );
});

// Notification click: App öffnen / zur Ziel-URL navigieren
self.addEventListener('notificationclick', event => {
  event.notification.close();
  // target ist ein Hash-Path wie '#/news' — wir bauen die volle URL mit der Origin des SW
  const rawTarget = event.notification.data?.url ?? '#/home';
  const fullUrl = new URL(rawTarget, self.registration.scope).href;

  event.waitUntil((async () => {
    const list = await clients.matchAll({ type: 'window', includeUncontrolled: true });
    // Bevorzugt eine bestehende Instanz fokussieren + per postMessage navigieren
    for (const c of list) {
      if ('focus' in c) {
        try { c.postMessage({ type: 'navigate', url: rawTarget }); } catch {}
        return c.focus();
      }
    }
    // Sonst neuen Tab öffnen
    return clients.openWindow(fullUrl);
  })());
});

