// SOS-Floating-Button (unten rechts auf allen Seiten, nur wenn aktiv auf Fahrt)
let pollTimer = null;
let aktivCache = false;

export function initSosFloating() {
  // Admin-Toggle: wenn SOS-Modul deaktiviert ist, keinen Button initialisieren
  if (window.KH_CONFIG && window.KH_CONFIG.sosEnabled === false) return;
  // Container im body anlegen
  if (document.getElementById('sos-fab')) return;
  const fab = document.createElement('a');
  fab.id = 'sos-fab';
  fab.href = '#/sos';
  fab.title = 'SOS — nur auf Fahrt';
  fab.style.cssText = `
    position: fixed; bottom: calc(var(--nav-h) + 16px); right: 16px;
    width: 56px; height: 56px; border-radius: 50%;
    background: #b71c1c; color: #fff; display: none;
    align-items: center; justify-content: center;
    box-shadow: 0 4px 14px rgba(183,28,28,.4);
    z-index: 90; text-decoration: none;
    font-size: 1.3rem; font-weight: 700;
  `;
  fab.innerHTML = '🚨';
  document.body.appendChild(fab);

  poll();
  pollTimer = setInterval(() => {
    // Nur pollen wenn Tab sichtbar
    if (document.visibilityState === 'visible') poll();
  }, 60_000);

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible') poll();
  });
}

async function poll() {
  try {
    const r = await fetch('/api/fahrt/auf_fahrt.php', { credentials: 'include' });
    if (!r.ok) { setVisible(false); return; }
    const data = await r.json();
    const d = data?.data ?? data;
    setVisible(!!d?.aktiv);
  } catch {
    setVisible(false);
  }
}

function setVisible(v) {
  if (v === aktivCache) return;
  aktivCache = v;
  const fab = document.getElementById('sos-fab');
  if (fab) fab.style.display = v ? 'flex' : 'none';
}
