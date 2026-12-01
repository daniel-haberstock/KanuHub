import { state } from './app.js';

const routes = {
  '/login':        () => import('./pages/login.js'),
  '/home':         () => import('./pages/home.js'),
  '/news':         () => import('./pages/news.js'),
  '/termine':      () => import('./pages/termine.js'),
  '/chat':         () => import('./pages/chat.js'),
  '/brett':        () => import('./pages/brett.js'),
  '/boote':        () => import('./pages/boote.js'),
  '/statistik':    () => import('./pages/statistik.js'),
  '/mitglieder':   () => import('./pages/mitglieder.js'),
  '/trainingsgruppe': () => import('./pages/trainingsgruppe.js'),
  '/einstellungen':() => import('./pages/einstellungen.js'),
  '/challenge':    () => import('./pages/challenge.js'),
  '/arbeitsstunden': () => import('./pages/arbeitsstunden.js'),
  '/aktive-fahrt': () => import('./pages/aktive-fahrt.js'),
  '/wanderfahrt':  () => import('./pages/wanderfahrt.js'),
  '/sos':          () => import('./pages/sos.js'),
  '/fahrt-starten':  () => import('./pages/fahrt-starten.js'),
  '/auf-dem-wasser': () => import('./pages/boote.js'),   // Boote-Seite, Tab "Auf dem Wasser"
  '/medien':       () => import('./pages/medien.js'),
  '/abstimmungen': () => import('./pages/abstimmungen.js'),
};

export function navigate(path) {
  location.hash = '#' + path;
}

export function currentPath() {
  return location.hash.replace('#', '') || '/login';
}

export async function renderRoute(path) {
  // Query-Teil abschneiden, damit /chat?kanal=5 als /chat aufgeloest wird
  const cleanPath = String(path).split('?')[0];
  const loader = routes[cleanPath] ?? routes['/home'];

  const container = document.getElementById('page-container');
  if (!container) return;

  container.innerHTML = '<div class="p-lg" style="color:var(--ink3)">Lädt…</div>';

  // UI-Resets, falls eine vorherige Seite globale Anpassungen hinterlassen hat
  resetGlobalUI();

  try {
    const mod = await loader();
    await mod.render(container);
  } catch (e) {
    console.error('[router] Fehler beim Laden:', path, e);
    container.innerHTML = `<div class="p-lg" style="color:var(--warn)">Fehler beim Laden der Seite.</div>`;
  }

  updateNavActive(path);
  container.scrollTop = 0;
}

function resetGlobalUI() {
  // Bottom-Nav wieder einblenden falls eine Seite sie ausgeblendet hat (z.B. Chat-Channel)
  const nav = document.getElementById('bottom-nav');
  if (nav && nav.style.display === 'none') nav.style.display = '';
  // Header IMMER wieder einblenden — wird sonst bei Navigation aus dem Login-Screen
  // oder einem zwischenzeitlich versteckenden View (Detail-Modus) nicht zurückgesetzt
  const hdr = document.getElementById('screen-header');
  if (hdr && hdr.style.display === 'none') hdr.style.display = '';
  // Page-Container-Anpassungen vom Login zurücksetzen
  const page = document.getElementById('page-container');
  if (page) {
    page.classList.remove('no-header');
    page.style.removeProperty('padding-bottom');
  }
  // Chat-Viewport-Variable entfernen
  document.documentElement.style.removeProperty('--chat-vh');
  document.body.style.overscrollBehavior = '';
}

function updateNavActive(path) {
  document.querySelectorAll('.nav-tab').forEach(tab => {
    tab.classList.toggle('active', tab.dataset.path === path);
  });
}

export function initRouter() {
  window.addEventListener('hashchange', () => {
    const path = currentPath();
    state.currentPage = path;
    renderRoute(path);
  });
}
