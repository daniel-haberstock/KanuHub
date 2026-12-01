import { initRouter, navigate, renderRoute, currentPath } from './router.js';
import { renderBottomNav } from './components/bottom-nav.js';
import { renderDrawer } from './components/drawer.js';
import { initLightbox } from './components/lightbox.js';
import { initSosFloating } from './components/sos-floating.js';

export const state = {
  user:           null,
  csrfToken:      null,
  currentPage:    null,
  installPrompt:  null,  // beforeinstallprompt Event (Android/Desktop Chrome)
};

// PWA-Install-Prompt einfangen (Android Chrome / Desktop)
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault();
  state.installPrompt = e;
});

window.addEventListener('appinstalled', () => {
  state.installPrompt = null;
});

async function checkAuth() {
  try {
    const res = await fetch('/api/auth/me.php', { credentials: 'include' });
    if (!res.ok) return null;
    const data = await res.json();
    return data;
  } catch {
    return null;
  }
}

function buildShell() {
  document.body.innerHTML = `
    <div id="app">
      <div id="loading-screen" class="hidden"></div>
      <header class="screen-header" id="screen-header" style="display:none"></header>
      <main id="page-container"></main>
      <nav id="bottom-nav"></nav>
      <div id="drawer-overlay"></div>
      <aside id="drawer"></aside>
      <div id="toast-container"></div>
    </div>
  `;
}

/**
 * Versions-Vergleich "0.5.0" vs "0.6.0". Liefert -1, 0, 1.
 */
function compareVersions(a, b) {
  const pa = String(a || '0').split('.').map(n => parseInt(n, 10) || 0);
  const pb = String(b || '0').split('.').map(n => parseInt(n, 10) || 0);
  const len = Math.max(pa.length, pb.length);
  for (let i = 0; i < len; i++) {
    const x = pa[i] || 0, y = pb[i] || 0;
    if (x < y) return -1;
    if (x > y) return 1;
  }
  return 0;
}

/**
 * Hartes Update: alle Caches leeren, Service Worker entregistrieren, dann
 * harter Reload mit Cache-Bust. Zuverlaessiger als nur SW-skipWaiting (das
 * mobil — v.a. iOS-PWA — oft nicht durchgreift).
 */
// Global verfuegbar machen, damit die Einstellungen-Seite (ES-Module) sie
// ohne Import-Verflechtung nutzen kann.
window.khHardUpdate = hardUpdate;

async function hardUpdate() {
  try {
    if ('serviceWorker' in navigator) {
      const regs = await navigator.serviceWorker.getRegistrations();
      await Promise.all(regs.map(r => r.unregister().catch(() => {})));
    }
    if (window.caches) {
      const keys = await caches.keys();
      await Promise.all(keys.map(k => caches.delete(k)));
    }
  } catch (e) {
    console.warn('[update] cache clear failed', e);
  }
  // Cache-Bust-Reload: Query-Param zwingt einen frischen Dokument-Fetch
  const url = new URL(window.location.href);
  url.searchParams.set('_v', Date.now().toString());
  window.location.replace(url.toString());
}

/**
 * Versionsbasierte Update-Pruefung gegen /api/app/version.php (nie gecached).
 * - geladene Version < required  → Update noetig
 *   - force ⇒ blockierendes Vollbild-Overlay (kein Weiterarbeiten)
 *   - sonst ⇒ schliessbarer Toast
 */
async function checkAppVersion() {
  const loaded = (window.KH_CONFIG && window.KH_CONFIG.appVersion) || '0.0.0';
  let info;
  try {
    const res = await fetch('/api/app/version.php', { cache: 'no-store', credentials: 'include' });
    if (!res.ok) return;
    info = await res.json();
  } catch (_) { return; }

  const required = info.required || info.running || '0.0.0';
  const outdated = compareVersions(loaded, required) < 0;
  if (!outdated) return;

  if (info.force) {
    showForcedUpdateOverlay(loaded, required);
  } else {
    showUpdateToast();
  }
}

function showUpdateToast() {
  if (document.getElementById('kh-update-toast')) return;
  const toast = document.createElement('div');
  toast.id = 'kh-update-toast';
  toast.style.cssText = 'position:fixed;left:50%;bottom:20px;transform:translateX(-50%);z-index:9999;background:#0d4d4a;color:#fff;padding:12px 16px;border-radius:10px;box-shadow:0 4px 16px rgba(0,0,0,.3);font-size:.92rem;display:flex;align-items:center;gap:12px;max-width:90vw';
  toast.innerHTML = `
    <span>🚀 Neue Version verfügbar</span>
    <button style="background:#fff;color:#0d4d4a;border:0;border-radius:6px;padding:6px 12px;font-weight:600;cursor:pointer" id="kh-update-reload">Aktualisieren</button>
    <button style="background:transparent;color:#fff;border:0;cursor:pointer;font-size:1.2rem;line-height:1;padding:0 4px" id="kh-update-dismiss" aria-label="Schließen">×</button>
  `;
  document.body.appendChild(toast);
  document.getElementById('kh-update-reload').onclick = hardUpdate;
  document.getElementById('kh-update-dismiss').onclick = () => toast.remove();
}

function showForcedUpdateOverlay(loaded, required) {
  if (document.getElementById('kh-update-overlay')) return;
  const ov = document.createElement('div');
  ov.id = 'kh-update-overlay';
  ov.style.cssText = 'position:fixed;inset:0;z-index:10000;background:rgba(13,77,74,.97);color:#fff;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;padding:32px;gap:16px';
  ov.innerHTML = `
    <div style="font-size:3rem">🚀</div>
    <div style="font-family:var(--font-display,sans-serif);font-size:1.4rem;font-weight:700">Update erforderlich</div>
    <p style="font-size:.95rem;max-width:340px;line-height:1.5;opacity:.9">
      Es gibt eine neue Pflicht-Version der App. Um fortzufahren, musst du jetzt aktualisieren.
    </p>
    <button id="kh-forced-update-btn" style="background:#fff;color:#0d4d4a;border:0;border-radius:10px;padding:14px 28px;font-weight:700;font-size:1rem;cursor:pointer">
      Jetzt aktualisieren
    </button>
    <div style="font-size:.72rem;opacity:.6">Version ${loaded} → ${required}</div>
  `;
  document.body.appendChild(ov);
  document.getElementById('kh-forced-update-btn').onclick = hardUpdate;
}

async function init() {
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(e => console.warn('[SW]', e));
    // SW-Nachrichten empfangen (z.B. Navigation aus Push-Click)
    navigator.serviceWorker.addEventListener('message', (event) => {
      const data = event.data;
      if (!data || data.type !== 'navigate' || !data.url) return;
      const hash = String(data.url).startsWith('#') ? String(data.url) : '#' + String(data.url);
      if (location.hash !== hash) location.hash = hash;
      window.focus();
    });
  }

  // Versionsbasierte Update-Pruefung (zuverlaessiger als SW-controllerchange):
  // beim Start + alle 15 Minuten + wenn die App wieder in den Vordergrund kommt.
  checkAppVersion();
  setInterval(checkAppVersion, 15 * 60 * 1000);
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') checkAppVersion();
  });

  const splash = document.getElementById('loading-screen');
  const authData = await checkAuth();

  if (!authData?.user) {
    splash?.classList.add('hidden');
    buildShell();
    initRouter();
    renderRoute('/login');
    return;
  }

  state.user      = authData.user;
  state.csrfToken = authData.csrf_token;

  buildShell();
  renderBottomNav();
  renderDrawer();
  initLightbox();
  initSosFloating();
  initRouter();

  splash?.classList.add('hidden');

  const path = currentPath();
  const startPath = (path === '/login' || path === '') ? '/home' : path;
  state.currentPage = startPath;
  renderRoute(startPath);

  // Push-Benachrichtigungen nach 3s anbieten
  setTimeout(() => setupPush(), 3000);
}

async function subscribePush(vapidPublicKey) {
  const reg = await navigator.serviceWorker.ready;
  const sub = await reg.pushManager.subscribe({
    userVisibleOnly: true,
    applicationServerKey: urlBase64ToUint8Array(vapidPublicKey),
  });
  const { post } = await import('./api.js');
  await post('/api/push/subscribe.php', sub.toJSON());
}

function urlBase64ToUint8Array(base64String) {
  const padding = '='.repeat((4 - base64String.length % 4) % 4);
  const base64  = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
  const raw     = atob(base64);
  return Uint8Array.from([...raw].map(c => c.charCodeAt(0)));
}

async function setupPush() {
  if (!('PushManager' in window) || !('Notification' in window)) return;
  if (Notification.permission === 'denied') return;

  const config = window.KH_CONFIG;
  if (!config?.vapidPublicKey) return;

  const isIOS = /iP(hone|od|ad)/.test(navigator.userAgent);
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;

  if (isIOS && !isStandalone) {
    // iOS only works when installed as PWA — show hint instead
    showPushHint('ios');
    return;
  }

  if (Notification.permission === 'granted') {
    subscribePush(config.vapidPublicKey).catch(() => {});
    return;
  }

  showPushHint('ask');
}

function showPushHint(type) {
  const existing = document.getElementById('push-hint');
  if (existing) return;

  const hint = document.createElement('div');
  hint.id = 'push-hint';
  hint.style.cssText = 'position:fixed;bottom:72px;left:16px;right:16px;background:var(--river);color:#fff;border-radius:14px;padding:14px 16px;z-index:900;display:flex;gap:12px;align-items:center;box-shadow:0 4px 16px rgba(0,0,0,.25)';

  if (type === 'ios') {
    hint.innerHTML = `
      <div style="flex:1;font-size:.85rem">Installiere die App für Push-Benachrichtigungen: Teilen → "Zum Home-Bildschirm"</div>
      <button id="push-hint-close" style="background:none;border:none;color:#fff;font-size:1.2rem;cursor:pointer;padding:0 4px">✕</button>
    `;
  } else {
    hint.innerHTML = `
      <div style="flex:1;font-size:.85rem">Benachrichtigungen über neue News und Nachrichten aktivieren?</div>
      <button id="push-hint-yes" style="background:rgba(255,255,255,.2);border:none;color:#fff;padding:6px 12px;border-radius:8px;cursor:pointer;font-size:.85rem;font-weight:600">Ja</button>
      <button id="push-hint-close" style="background:none;border:none;color:#fff;font-size:1.2rem;cursor:pointer;padding:0 4px">✕</button>
    `;
  }

  document.body.appendChild(hint);
  document.getElementById('push-hint-close')?.addEventListener('click', () => hint.remove());

  document.getElementById('push-hint-yes')?.addEventListener('click', async () => {
    hint.remove();
    const permission = await Notification.requestPermission();
    if (permission === 'granted') {
      subscribePush(window.KH_CONFIG.vapidPublicKey).catch(() => {});
    }
  });
}

init();
