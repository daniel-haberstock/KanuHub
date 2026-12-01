import { state } from '../app.js';
import { get, post } from '../api.js';
import { toast } from '../components/toast.js';
import { navigate } from '../router.js';
import { openDrawer } from '../components/drawer.js';

let allNews = [];
let activeFilter = 'alle';

export async function render(container) {
  setupHeader('News');

  container.innerHTML = `
    <div id="news-list-view">
      <div class="chip-scroll" id="news-filters">
        <button class="chip active" data-filter="alle">Alle</button>
      </div>
      <div id="news-items" style="padding:0 16px 16px"></div>
    </div>
    <div id="news-detail-view" style="display:none;padding:16px"></div>
  `;

  // News werden in REDAXO erstellt — kein App-interner Composer mehr.
  // Vorstand bekommt einen Hinweis-Link statt eines + Buttons.
  if (state.user?.rolle === 'vorstand' && window.KH_CONFIG?.redaxoBackendUrl) {
    const hdr = document.getElementById('screen-header');
    const existing = hdr?.querySelector('#redaxo-news-link');
    if (!existing && hdr) {
      const a = document.createElement('a');
      a.id = 'redaxo-news-link';
      a.className = 'btn-icon';
      a.title = 'Neue News in REDAXO erstellen';
      a.href = window.KH_CONFIG.redaxoBackendUrl;
      a.target = '_blank';
      a.rel   = 'noopener';
      a.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>`;
      hdr.appendChild(a);
    }
  }

  container.querySelector('#news-filters').addEventListener('click', e => {
    const chip = e.target.closest('.chip');
    if (!chip) return;
    activeFilter = chip.dataset.filter;
    container.querySelectorAll('.chip').forEach(c => c.classList.toggle('active', c === chip));
    renderList();
  });

  await loadNews(container);
}

async function loadNews(container) {
  const el = document.getElementById('news-items');
  el.innerHTML = `<div style="color:var(--ink3);padding:16px 0">Lädt…</div>`;
  try {
    const data = await get('/api/news/');
    allNews = Array.isArray(data) ? data : [];
    renderList();
  } catch {
    el.innerHTML = `<div style="color:var(--warn);padding:8px 0">Fehler beim Laden.</div>`;
  }
}

function renderList() {
  const el = document.getElementById('news-items');
  const items = activeFilter === 'alle' ? allNews : allNews.filter(n => n.tag === activeFilter);

  if (!items.length) {
    el.innerHTML = `<div style="color:var(--ink3);padding:8px 0">Keine News vorhanden.</div>`;
    return;
  }

  el.innerHTML = items.map(n => `
    <div class="card" style="margin-bottom:12px;cursor:pointer;${n.sticky ? 'border-left:3px solid var(--buoy)' : ''}" data-news-id="${n.id}">
      ${n.bild_url ? `<img src="${escapeHtml(n.bild_url)}" alt="" style="width:100%;max-height:160px;object-fit:cover;border-radius:8px;margin:-4px -4px 10px -4px" loading="lazy" onerror="this.style.display='none'">` : ''}
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:6px;gap:6px">
        <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
          <span class="badge badge-river" style="font-size:.7rem">NEWS</span>
          ${n.sticky ? `<span class="badge" style="background:var(--buoy);color:#fff;font-size:.7rem">📌 Wichtig</span>` : ''}
        </div>
        ${n.lesebestaetigung && !n.bereits_bestaetigt
          ? `<span style="color:var(--buoy);font-size:.8rem;font-weight:600">⚠️ Bestätigung nötig</span>`
          : ''}
      </div>
      <div style="font-weight:700;font-size:1rem;margin-bottom:4px">${escapeHtml(n.titel)}</div>
      <div style="font-size:.85rem;color:var(--ink2);margin-bottom:8px">${escapeHtml(n.vorschau ?? '')}${n.hat_langtext === false ? '' : '…'}</div>
      <div style="display:flex;justify-content:space-between;align-items:center">
        <div style="font-size:.75rem;color:var(--ink3)">${formatDate(n.erstellt_am)}</div>
        ${n.hat_langtext === false && n.web_url
          ? `<div style="font-size:.72rem;color:var(--current);font-weight:600">↗ Mehr erfahren</div>`
          : ''}
      </div>
    </div>
  `).join('');

  el.addEventListener('click', e => {
    const card = e.target.closest('[data-news-id]');
    if (card) openNews(parseInt(card.dataset.newsId));
  });
}

async function openNews(id) {
  const listView   = document.getElementById('news-list-view');
  const detailView = document.getElementById('news-detail-view');

  detailView.innerHTML = `<div style="color:var(--ink3)">Lädt…</div>`;
  listView.style.display   = 'none';
  detailView.style.display = '';
  setupBackHeader('News', () => {
    listView.style.display   = '';
    detailView.style.display = 'none';
    setupHeader('News');
  });

  try {
    const data = await get(`/api/news/detail.php?id=${id}`);

    if (data.requires_confirmation) {
      detailView.innerHTML = `
        <div class="card" style="text-align:center;padding:24px">
          <div style="font-size:2rem;margin-bottom:12px">📋</div>
          <div style="font-weight:700;font-size:1rem;margin-bottom:8px">${data.titel}</div>
          <div style="font-size:.85rem;color:var(--ink2);margin-bottom:20px">
            Diese Nachricht erfordert deine Lesebestätigung.
          </div>
          <button class="btn btn-river btn-full" id="confirm-btn">Verstanden & Lesen</button>
        </div>
      `;
      detailView.querySelector('#confirm-btn')?.addEventListener('click', async () => {
        await post('/api/news/bestaetigen.php', { news_id: id });
        openNews(id);
      });
      return;
    }

    const hatLangtext = !!data.hat_langtext;
    const buttonLabel = (data.button_label || '').trim() || 'Mehr erfahren';

    detailView.innerHTML = `
      ${data.bild_url ? `<img src="${escapeHtml(data.bild_url)}" data-lightbox="${escapeHtml(data.bild_url)}" alt="" style="width:100%;max-height:280px;object-fit:cover;border-radius:12px;margin-bottom:14px;cursor:zoom-in" onerror="this.style.display='none'">` : ''}
      <div style="margin-bottom:14px;display:flex;gap:6px;align-items:center;flex-wrap:wrap">
        <span class="badge badge-river">NEWS</span>
        ${data.sticky ? `<span class="badge" style="background:var(--buoy);color:#fff">📌 Wichtig</span>` : ''}
        <span style="font-size:.78rem;color:var(--ink3)">${formatDate(data.erstellt_am)}</span>
      </div>
      <h1 style="font-family:var(--font-display);font-size:1.4rem;font-weight:700;margin-bottom:16px">${escapeHtml(data.titel)}</h1>
      ${hatLangtext ? `
        <div style="font-size:.95rem;line-height:1.7;color:var(--ink2);margin-bottom:16px">${sanitize(data.inhalt)}</div>
        ${data.web_url ? `
          <a href="${escapeHtml(data.web_url)}" target="_blank" rel="noopener noreferrer"
             style="display:inline-block;font-size:.85rem;color:var(--current);text-decoration:none;margin-bottom:8px">
            Auf der Website lesen ↗
          </a>
        ` : ''}
      ` : `
        ${data.web_url ? `
          <a href="${escapeHtml(data.web_url)}" target="_blank" rel="noopener noreferrer"
             class="btn btn-river btn-full" style="margin-bottom:8px">
            ${escapeHtml(buttonLabel)} ↗
          </a>
          <div style="font-size:.78rem;color:var(--ink3);text-align:center;margin-top:6px">
            Öffnet die Vereins-Website
          </div>
        ` : `
          <div style="color:var(--ink3);font-style:italic;font-size:.9rem">Kein Inhalt vorhanden.</div>
        `}
      `}
    `;
  } catch (e) {
    detailView.innerHTML = `<div style="color:var(--warn)">Fehler beim Laden.</div>`;
  }
}

// showCreateForm wurde entfernt — News werden ausschließlich in REDAXO erstellt
// und per Cron-Sync (cron/news_sync.php) in die App-DB übernommen.

function setupHeader(title) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
    <span class="header-title">${title}</span>
  `;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}

function setupBackHeader(title, onBack) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="back-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="15,18 9,12 15,6"/></svg></button>
    <span class="header-title">${title}</span>
  `;
  hdr.querySelector('#back-btn')?.addEventListener('click', onBack);
}

function formatDate(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString('de-DE', { day: 'numeric', month: 'short', year: 'numeric' });
}

function escapeHtml(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function sanitize(html) {
  const div = document.createElement('div');
  div.innerHTML = html;
  div.querySelectorAll('script,style,iframe,object,embed').forEach(el => el.remove());
  return div.innerHTML;
}
