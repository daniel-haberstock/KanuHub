import { state } from '../app.js';
import { navigate } from '../router.js';
import { post } from '../api.js';
import { toast } from './toast.js';

const MENU_FIXED = [
  { path: '/home',      label: 'Start',         icon: '🏠' },
  { path: '/news',      label: 'News',           icon: '📰' },
  { path: '/termine',   label: 'Termine',        icon: '📅' },
  { path: '/chat',      label: 'Chat',           icon: '💬' },
  { path: '/brett',     label: 'Schwarzes Brett',icon: '📋' },
  { path: '/boote',     label: 'Boote',          icon: '🛶' },
];

export function renderDrawer() {
  const u = state.user;
  const initials = u ? (u.name.split(' ').map(n => n[0]).join('').toUpperCase().slice(0, 2)) : '?';

  const overlay = document.getElementById('drawer-overlay');
  const drawer  = document.getElementById('drawer');
  if (!overlay || !drawer) return;

  const hideStats    = u?.hide_statistics;
  const tg           = Array.isArray(u?.trainingsgruppen) ? u.trainingsgruppen : [];
  const extraMenu = [];
  // Mitgliederliste ist immer im Menue sichtbar — Zugriff regelt der Server
  extraMenu.push({ path: '/mitglieder', label: 'Mitglieder', icon: '👥' });
  if (tg.length > 0) {
    extraMenu.push({ path: '/trainingsgruppe', label: 'Trainingsgruppe', icon: '🚣' });
  }
  if (hideStats !== 1) extraMenu.push({ path: '/statistik', label: 'Statistik', icon: '📊' });
  else extraMenu.push({ path: '/statistik', label: 'Statistik (unsichtbar)', icon: '📊' });

  extraMenu.push({ path: '/aktive-fahrt', label: 'Meine Fahrt', icon: '🚣' });
  extraMenu.push({ path: '/auf-dem-wasser', label: 'Auf dem Wasser', icon: '🌊' });
  extraMenu.push({ path: '/medien', label: 'Medien teilen', icon: '📷' });
  extraMenu.push({ path: '/abstimmungen', label: 'Abstimmungen', icon: '🗳️' });

  // Module-Toggles aus current_user — vom Vorstand im Admin steuerbar
  const mods = u?.app_modules ?? {};
  if (mods.challenge !== false) {
    extraMenu.push({ path: '/challenge', label: 'Vereins-Challenge', icon: '🏆' });
  }
  if (mods.arbeitsstunden !== false) {
    extraMenu.push({ path: '/arbeitsstunden', label: 'Arbeitsstunden', icon: '🛠️' });
  }

  const allMenu = [...MENU_FIXED, ...extraMenu];

  drawer.innerHTML = `
    <div class="drawer-header">
      <div class="drawer-avatar">${initials}</div>
      <div class="drawer-name">${u?.name ?? ''}</div>
      <div class="drawer-role">${u?.rolle === 'vorstand' ? 'Vorstand' : 'Mitglied'}</div>
    </div>
    <nav class="drawer-nav">
      ${allMenu.map(item => `
        <a href="#${item.path}" class="drawer-item">
          <span>${item.icon}</span>
          <span>${item.label}</span>
          ${item.badge ? `<span class="tag tag-me" style="margin-left:auto;font-size:.62rem">${item.badge}</span>` : ''}
        </a>
      `).join('')}
      <div class="divider" style="margin: 8px 0;"></div>
      <a href="#/einstellungen" class="drawer-item">
        <span>⚙️</span>
        <span>Einstellungen</span>
      </a>
      <button class="drawer-item" id="drawer-logout">
        <span>🚪</span>
        <span>Abmelden</span>
      </button>
    </nav>
  `;

  overlay.addEventListener('click', closeDrawer);

  document.getElementById('drawer-logout')?.addEventListener('click', async () => {
    try {
      await post('/api/auth/logout.php');
    } catch {}
    state.user = null;
    state.csrfToken = null;
    closeDrawer();
    navigate('/login');
  });

  document.querySelectorAll('.drawer-item[href]').forEach(a => {
    a.addEventListener('click', () => closeDrawer());
  });
}

export function openDrawer() {
  document.getElementById('drawer-overlay')?.classList.add('open');
  document.getElementById('drawer')?.classList.add('open');
}

export function closeDrawer() {
  document.getElementById('drawer-overlay')?.classList.remove('open');
  document.getElementById('drawer')?.classList.remove('open');
}
