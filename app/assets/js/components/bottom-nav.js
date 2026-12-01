import { navigate, currentPath } from '../router.js';

const TABS = [
  {
    path: '/home', label: 'Start',
    icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9.5L12 3l9 6.5V20a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9.5z"/><polyline points="9,21 9,12 15,12 15,21"/></svg>`,
  },
  {
    path: '/news', label: 'News', badgeKey: 'newsBadge',
    icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16v12H4z"/><path d="M4 4l8 8 8-8"/></svg>`,
  },
  {
    path: '/chat', label: 'Chat', badgeKey: 'chatBadge',
    icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>`,
  },
  {
    path: '/boote', label: 'Boote',
    icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 20h20M6 20l2-8h8l2 8M12 4v8"/><circle cx="12" cy="4" r="2"/></svg>`,
  },
  {
    path: '/termine', label: 'Termine',
    icon: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>`,
  },
];

export function renderBottomNav() {
  const nav = document.getElementById('bottom-nav');
  if (!nav) return;

  const active = currentPath();
  nav.innerHTML = TABS.map(tab => `
    <button class="nav-tab${active === tab.path ? ' active' : ''}" data-path="${tab.path}" aria-label="${tab.label}">
      ${tab.icon}
      <span>${tab.label}</span>
    </button>
  `).join('');

  nav.addEventListener('click', e => {
    const tab = e.target.closest('.nav-tab');
    if (tab) navigate(tab.dataset.path);
  });
}

export function updateNavBadge(tabPath, count) {
  const tab = document.querySelector(`.nav-tab[data-path="${tabPath}"]`);
  if (!tab) return;
  let badge = tab.querySelector('.nav-badge');
  if (count > 0) {
    if (!badge) {
      badge = document.createElement('span');
      badge.className = 'nav-badge';
      tab.prepend(badge);
    }
    badge.textContent = count > 99 ? '99+' : count;
  } else if (badge) {
    badge.remove();
  }
}
