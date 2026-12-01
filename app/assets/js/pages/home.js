import { state } from '../app.js';
import { navigate } from '../router.js';
import { get } from '../api.js';
import { openDrawer } from '../components/drawer.js';
import { maybeShowVisibilityOnboarding } from '../components/visibility-onboarding.js';
import { esc as escH, initials, dauerSeit } from '../components/sheet.js';
import { openFahrtBeendenSheet } from '../components/fahrt-beenden-sheet.js';
import { gruppiere, gruppenNamen, gruppenTitel, anschliessen } from '../components/wasser-gruppen.js';
import { openWetterSheet } from '../components/wetter-sheet.js';

export async function render(container) {
  const firstName = (state.user?.name ?? '').split(' ')[0];

  // Header einrichten
  const header = document.getElementById('screen-header');
  if (header) {
    header.style.display = '';
    header.innerHTML = `
      <button class="btn-icon" id="burger-btn" aria-label="Menü">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
          <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
        </svg>
      </button>
      <span class="header-title">${window.KH_CONFIG?.clubShort ?? 'KH'}</span>
      <button class="btn-icon" aria-label="Benachrichtigungen">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
          <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/>
          <path d="M13.73 21a2 2 0 0 1-3.46 0"/>
        </svg>
      </button>
    `;
    header.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
  }
  document.getElementById('page-container')?.classList.remove('no-header');

  container.innerHTML = `
    <div style="background:var(--river);padding:20px 16px 50px;color:white">
      <div style="font-family:var(--font-display);font-size:1.3rem;font-weight:700">
        Servus, ${firstName}! 👋
      </div>
      <div style="font-size:.85rem;opacity:.7;margin-top:4px">Was machst du heute?</div>
    </div>

    <!-- Pegelstand: zieht sich mit negativem Margin in den Hero hoch -->
    <div style="margin:-32px 16px 0;margin-bottom:16px" id="pegel-section">
      <div class="card" id="pegel-card" role="button" tabindex="0" aria-label="Wetter, Wassertemperatur und Pegel anzeigen"
           style="display:flex;align-items:center;gap:16px;box-shadow:0 4px 16px rgba(0,0,0,.1)">
        <div style="flex:1;min-width:0">
          <div class="section-label" id="pegel-label">${window.KH_CONFIG?.pegelName ?? 'Pegelstand'}</div>
          <div style="font-size:1.5rem;font-weight:700;color:var(--river)" id="pegel-value">–</div>
          <div style="font-size:.8rem;color:var(--ink3)" id="pegel-trend">Wird geladen…</div>
        </div>
        <div style="margin-left:auto;opacity:.6">
          <svg id="pegel-sparkline" width="60" height="30" viewBox="0 0 60 30"></svg>
          <div style="font-size:.7rem;color:var(--ink3);text-align:right">Details ›</div>
        </div>
      </div>
    </div>

    <div id="home-banners" style="margin:0 16px"></div>
    <div id="home-abstimmung" style="margin:0 16px"></div>

    <!-- Fahrt starten -->
    <div style="margin:14px 16px 0">
      <button class="cta-start" onclick="window.location.hash='#/fahrt-starten'">
        <span class="ico">▶</span>
        <span><span class="t" style="display:block">Fahrt starten</span><span class="s">Boot wählen und ab aufs Wasser</span></span>
      </button>
    </div>

    <!-- Auf dem Wasser -->
    <div id="home-wasser" style="margin:18px 16px 0"></div>

    <div id="home-challenge" style="margin:14px 16px 0"></div>

    <!-- Schnellzugriff -->
    <div style="padding:0 16px 16px">
      <div class="section-label" style="margin-bottom:10px">Schnellzugriff</div>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        ${quickCard('/boote',    '🛶', 'Boote',    'Fahrten &amp; Reservierungen')}
        ${quickCard('/termine',  '📅', 'Termine',  'Nächste Events')}
        ${quickCard('/brett',    '📋', 'Brett',    'Angebote')}
        ${quickCard('/statistik','📊', 'Statistik','Meine km')}
      </div>
    </div>

    <!-- Nächstes Highlight -->
    <div style="padding:0 16px 16px" id="next-event-section">
      <div class="section-label" style="margin-bottom:10px">Nächstes Highlight</div>
      <div id="next-event-card" class="card" style="background:linear-gradient(135deg,var(--river),var(--current));color:white;border:none">
        <div style="opacity:.7;font-size:.82rem">Lädt…</div>
      </div>
    </div>

    <!-- Letzte Erfolge im Verein -->
    <div id="home-achievements" style="padding:0 16px 16px"></div>

    <!-- Aktuelle News -->
    <div style="padding:0 16px 16px">
      <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
        <span class="section-label">Aus dem Verein</span>
        <a href="#/news" style="font-size:.82rem;color:var(--current)">Alle News →</a>
      </div>
      <div id="news-cards">
        ${skeletonCard()}${skeletonCard()}
      </div>
    </div>
  `;

  // Daten laden (parallel)
  loadPegel();
  loadTermine();
  loadNews();
  loadAktiveFahrt();
  loadChallenge();
  loadAchievements();
  loadAbstimmungen();

  // Sichtbarkeits-Onboarding bei Bedarf nach kurzem Delay einblenden,
  // damit der Hero erst sichtbar ist und der Modal nicht „springt".
  setTimeout(maybeShowVisibilityOnboarding, 600);
}

async function loadAktiveFahrt() {
  let fahrten = [], meine = null;
  try {
    const d = await get('/api/fahrt/auf_dem_wasser.php');
    fahrten = d.fahrten || [];
    meine = d.meine || null;
  } catch {}

  const banner = document.getElementById('home-banners');
  if (banner && meine) {
    banner.innerHTML = `
      <div class="water-banner" style="margin-top:14px">
        <span class="pulse"></span>
        <div style="flex:1;min-width:0">
          <div style="font-weight:700;color:#14513a">Du bist auf dem Wasser</div>
          <div style="font-size:.8rem;color:#1f7a4e">${escH(meine.boat)} · seit ${escH(meine.since)} · ${dauerSeit(meine.since_ts)}</div>
          ${meine.group_id ? `<div style="font-size:.78rem;color:#1f7a4e">👥 ${escH(gruppenTitel(meine.group_name, meine.route_label))}</div>` : ''}
        </div>
        <button class="btn btn-sm btn-river" id="home-end-own">Beenden</button>
      </div>`;
    const gruppe = meine.group_id ? fahrten.filter(f => f.group_id === meine.group_id) : [];
    banner.querySelector('#home-end-own').addEventListener('click',
      () => openFahrtBeendenSheet(meine, { gruppe, onDone: loadAktiveFahrt }));
  } else if (banner) {
    banner.innerHTML = '';
    loadReservierungsBanner();
  }

  const el = document.getElementById('home-wasser');
  if (!el) return;
  const eintraege = gruppiere(fahrten);
  el.innerHTML = `
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
      <span class="section-label">Auf dem Wasser · ${fahrten.length}</span>
      ${fahrten.length ? `<a href="#/auf-dem-wasser" style="font-size:.82rem;color:var(--current)">Alle anzeigen →</a>` : ''}
    </div>
    ${eintraege.length ? eintraege.slice(0, 3).map((e, i) => e.typ === 'gruppe' ? `
      <div class="row-card" style="border:2px solid var(--current)">
        <a href="#/auf-dem-wasser" class="main" style="display:flex;align-items:center;gap:12px;text-decoration:none;color:inherit">
          <span class="avatar" style="background:var(--foam);font-size:1.15rem">👥</span>
          <span style="min-width:0">
            <span class="t" style="display:block">${escH(e.name)} · ${e.fahrten.length} ${e.fahrten.length === 1 ? 'Boot' : 'Boote'}</span>
            <span class="s" style="display:block">${escH(gruppenNamen(e))} · seit ${escH(e.since)}</span>
          </span>
        </a>
        ${e.can_join ? `<button class="btn btn-go btn-sm" data-join="${i}">Anschließen</button>`
          : `<span style="font-size:.8rem;font-weight:700;color:var(--ink2)">${dauerSeit(e.since_ts)}</span>`}
      </div>` : `
      <button class="row-card" data-fahrt="${e.fahrt.trip_id}">
        <span class="avatar${e.fahrt.crew[0]?.is_guest ? ' guest' : ''}">${initials(e.fahrt.crew[0]?.name)}</span>
        <span class="main">
          <span class="t" style="display:block">${escH(e.fahrt.crew.map(c => c.name).join(', ') || '—')}</span>
          <span class="s">${escH(e.fahrt.boat)} · seit ${escH(e.fahrt.since)}${e.fahrt.is_overdue ? ' · <span class="overdue">überfällig</span>' : ''}</span>
        </span>
        <span style="font-size:.8rem;font-weight:700;color:var(--ink2)">${dauerSeit(e.fahrt.since_ts)}</span>
      </button>`).join('')
    : `<div class="card card-sm" style="color:var(--ink3);font-size:.86rem">🌊 Gerade ist niemand auf dem Wasser.</div>`}`;
  el.querySelectorAll('[data-join]').forEach(b => b.addEventListener('click', () => anschliessen(eintraege[+b.dataset.join])));
  // Eigene Fahrt → Beenden-Sheet, fremde → Übersicht (dort Anschließen)
  el.querySelectorAll('[data-fahrt]').forEach(b => b.addEventListener('click', () => {
    const f = fahrten.find(x => x.trip_id === +b.dataset.fahrt);
    if (f?.can_end) openFahrtBeendenSheet(f, { onDone: loadAktiveFahrt });
    else location.hash = '#/auf-dem-wasser';
  }));
}

// Abstimmungen/Fotowettbewerbe, bei denen ich noch nicht mitgemacht habe — nur dann sichtbar
async function loadAbstimmungen() {
  let liste = [];
  try { liste = ((await get('/api/abstimmungen/index.php')).abstimmungen || []).filter(a => a.offen); } catch { return; }
  const el = document.getElementById('home-abstimmung');
  if (!el || !liste.length) return;
  el.innerHTML = liste.slice(0, 2).map(a => `
    <a href="#/abstimmungen?id=${a.id}" class="card" style="display:flex;gap:12px;align-items:center;text-decoration:none;color:#fff;background:linear-gradient(135deg,var(--river),var(--current));border:none;margin-top:14px">
      <div style="font-size:1.6rem">${a.typ === 'foto' ? '📸' : '🗳️'}</div>
      <div style="flex:1;min-width:0">
        <div style="font-weight:700">${a.phase === 'einreichen' ? 'Fotowettbewerb – mach mit!' : 'Deine Stimme ist gefragt'}</div>
        <div style="font-size:.84rem;opacity:.9;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${escH(a.titel)}</div>
        <div style="font-size:.74rem;opacity:.8">bis ${new Date((a.phase === 'einreichen' ? a.abstimmung_ab : a.ende_at).replace(' ', 'T')).toLocaleString('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })} Uhr</div>
      </div>
      <div style="font-weight:700;background:rgba(255,255,255,.2);border-radius:999px;padding:6px 12px;font-size:.82rem">${a.phase === 'einreichen' ? 'Foto' : 'Abstimmen'} →</div>
    </a>`).join('') + (liste.length > 2 ? `<a href="#/abstimmungen" style="display:block;font-size:.8rem;color:var(--current);margin-top:6px">+ ${liste.length - 2} weitere</a>` : '');
}

// Laufende eigene Reservierung (ohne gestartete Fahrt) — bisheriger Banner
async function loadReservierungsBanner() {
  try {
    const r = await get('/api/fahrt/auf_fahrt.php');
    const el = document.getElementById('home-banners');
    if (!el || !r?.aktiv || r.typ === 'trip') return;
    el.innerHTML = `
      <a href="#/aktive-fahrt" class="card" style="display:flex;gap:12px;align-items:center;text-decoration:none;color:#fff;background:linear-gradient(135deg,var(--current),var(--river));border:none;margin-top:14px">
        <div style="font-size:1.5rem">🚣</div>
        <div style="flex:1">
          <div style="font-weight:700">Du bist auf Fahrt</div>
          <div style="font-size:.8rem;opacity:.85">${escape(r.kontext ?? '')}</div>
        </div>
        <div style="opacity:.7">→</div>
      </a>
    `;
  } catch {}
}

async function loadChallenge() {
  // Modul deaktiviert? → Hero-Karte komplett überspringen
  if (state.user?.app_modules?.challenge === false) return;
  try {
    const c = await get('/api/challenge/aktuelle.php');
    const el = document.getElementById('home-challenge');
    if (!el || !c.active) return;
    const farbe = c.prozent >= 100 ? 'var(--ok)' : (c.prozent >= 75 ? 'var(--buoy)' : 'var(--current)');
    const einheit = c.metric === 'km' ? 'km' : (c.metric === 'fahrten' ? 'Fahrten' : 'Teilnehmer');
    el.innerHTML = `
      <a href="#/challenge" class="card" style="text-decoration:none;color:inherit;display:block">
        <div style="display:flex;justify-content:space-between;align-items:baseline">
          <div>
            <div style="font-size:.7rem;color:var(--ink3);text-transform:uppercase;letter-spacing:.06em">Saison-Challenge</div>
            <div style="font-weight:700;font-size:.95rem">${escape(c.icon ?? '🏆')} ${escape(c.titel)}</div>
          </div>
          <div style="font-family:var(--font-display);font-weight:700;color:${farbe}">${c.prozent}%</div>
        </div>
        <div style="height:8px;background:var(--line);border-radius:4px;margin-top:8px;overflow:hidden">
          <div style="height:100%;width:${Math.min(100,c.prozent)}%;background:${farbe}"></div>
        </div>
        <div style="font-size:.78rem;color:var(--ink3);margin-top:4px">${fmt(c.akt_wert)} / ${fmt(c.ziel_wert)} ${einheit}</div>
      </a>
    `;
  } catch {}
}

async function loadAchievements() {
  try {
    const feed = await get('/api/badges/feed.php?limit=5');
    const el = document.getElementById('home-achievements');
    if (!el || !feed?.length) return;
    el.innerHTML = `
      <div class="card">
        <div style="font-size:.7rem;color:var(--ink3);text-transform:uppercase;letter-spacing:.06em;margin-bottom:8px">🏅 Letzte Erfolge</div>
        ${feed.slice(0,3).map(f => `
          <div style="display:flex;gap:10px;align-items:center;padding:6px 0;font-size:.85rem">
            <div style="width:30px;height:30px;background:var(--current);border-radius:50%;color:#fff;display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700">🏅</div>
            <div style="flex:1;min-width:0"><strong>${escape(f.name)}</strong> — ${escape(f.badge_name ?? f.badge_key)}</div>
            <div style="font-size:.7rem;color:var(--ink3)">${new Date(f.earned_at).toLocaleDateString('de-DE')}</div>
          </div>
        `).join('')}
      </div>
    `;
  } catch {}
}

function fmt(n) {
  if (n === null || n === undefined) return '–';
  return new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 }).format(Math.round(+n));
}
function escape(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function quickCard(path, icon, title, sub) {
  return `
    <button class="card" onclick="window.location.hash='#${path}'"
      style="text-align:left;width:100%;cursor:pointer">
      <div style="font-size:1.5rem;margin-bottom:6px">${icon}</div>
      <div style="font-weight:600;font-size:.95rem">${title}</div>
      <div style="font-size:.75rem;color:var(--ink3)">${sub}</div>
    </button>
  `;
}

function skeletonCard() {
  return `<div class="card card-sm" style="margin-bottom:8px;min-height:60px;background:var(--line);border:none;animation:pulse 1.5s ease-in-out infinite"></div>`;
}

async function loadPegel() {
  try {
    const data = await get('/proxy/fahrtenbuch.php?resource=wetter');

    // Tipp auf die Karte → Wetter-Sheet (Wind, Wassertemperatur, Pegel) wie im Fahrtenbuch
    const card = document.getElementById('pegel-card');
    if (card && data) {
      const oeffnen = () => openWetterSheet(data);
      card.addEventListener('click', oeffnen);
      card.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); oeffnen(); } });
    }

    const pegel = data?.pegel ?? null;
    if (!pegel) return;

    const valueEl = document.getElementById('pegel-value');
    const trendEl = document.getElementById('pegel-trend');
    const lblEl   = document.getElementById('pegel-label');

    if (lblEl && pegel.name) lblEl.textContent = pegel.name;

    const current = Math.round(+pegel.current_cm || 0);
    if (valueEl) valueEl.textContent = `${current} cm`;

    // history ist nach DESC sortiert; first = aktuell, [1] = gestern
    const history = Array.isArray(pegel.history) ? pegel.history : [];
    const yesterday = history[1] ?? history[0];
    const delta = yesterday ? (+pegel.current_cm - +yesterday.value) : 0;
    const sign  = delta > 0 ? '+' : '';
    const arrow = delta > 0.5 ? '↑' : delta < -0.5 ? '↓' : '→';
    if (trendEl) {
      trendEl.innerHTML = `
        <span style="color:${delta > 0.5 ? 'var(--current)' : delta < -0.5 ? 'var(--buoy)' : 'var(--ink3)'}">
          ${arrow} ${sign}${Math.round(delta)} cm
        </span>
        <span style="color:var(--ink3);margin-left:6px">vs. gestern</span>
      `;
    }

    // Mini-Sparkline aus history (letzte 10 Tage, chronologisch)
    const sparkline = document.getElementById('pegel-sparkline');
    if (sparkline && history.length) {
      const vals = history.slice(0, 10).reverse().map(h => +h.value);
      if (vals.length >= 2) {
        const min = Math.min(...vals), max = Math.max(...vals), range = max - min || 1;
        const pts = vals.map((v, i) => {
          const x = (i / (vals.length - 1)) * 58 + 1;
          const y = 28 - ((v - min) / range) * 26;
          return `${x},${y}`;
        }).join(' ');
        sparkline.innerHTML = `<polyline points="${pts}" fill="none" stroke="var(--current)" stroke-width="2"/>`;
      }
    }
  } catch (e) {
    const pegelTrend = document.getElementById('pegel-trend');
    if (pegelTrend) pegelTrend.textContent = 'Nicht verfügbar';
  }
}

async function loadTermine() {
  try {
    const data = await get('/proxy/fahrtenbuch.php?resource=termine');
    const events = Array.isArray(data) ? data : (data.events ?? []);
    const next = events[0];

    const card = document.getElementById('next-event-card');
    if (!card) return;

    if (!next) {
      card.innerHTML = `<div style="opacity:.7;font-size:.85rem">Keine bevorstehenden Termine.</div>`;
      return;
    }

    const date = new Date(next.date_time ?? next.date);
    const fmt  = date.toLocaleDateString('de-DE', { weekday: 'short', day: 'numeric', month: 'long' });

    card.innerHTML = `
      <div style="font-size:.75rem;opacity:.7;text-transform:uppercase;letter-spacing:.06em">${fmt}</div>
      <div style="font-family:var(--font-display);font-size:1.1rem;font-weight:700;margin:4px 0">${next.name ?? next.title ?? ''}</div>
      <div style="font-size:.82rem;opacity:.8">${next.time ?? ''} ${next.location ?? ''}</div>
      <button class="btn btn-sm" onclick="window.location.hash='#/termine'"
        style="margin-top:12px;background:rgba(255,255,255,.2);color:white;border:1px solid rgba(255,255,255,.3)">
        Details →
      </button>
    `;
  } catch {}
}

async function loadNews() {
  const el = document.getElementById('news-cards');
  try {
    const data = await get('/api/news/');
    const items = Array.isArray(data) ? data.slice(0, 3) : (data.items ?? []).slice(0, 3);

    if (!items.length) {
      el.innerHTML = `<div style="color:var(--ink3);font-size:.85rem;padding:8px 0">Noch keine News vorhanden.</div>`;
      return;
    }

    el.innerHTML = items.map(n => `
      <div class="card card-sm" style="margin-bottom:8px;cursor:pointer" onclick="window.location.hash='#/news'">
        <div style="font-size:.7rem;color:var(--current);font-weight:600;margin-bottom:3px">NEWS</div>
        <div style="font-weight:600;font-size:.9rem">${n.titel ?? n.title ?? ''}</div>
        <div style="font-size:.75rem;color:var(--ink3);margin-top:3px">${formatDate(n.erstellt_am ?? n.created_at)}</div>
      </div>
    `).join('');
  } catch {
    if (el) el.innerHTML = `<div style="color:var(--ink3);font-size:.85rem">News konnten nicht geladen werden.</div>`;
  }
}

function formatDate(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString('de-DE', { day: 'numeric', month: 'short' });
}

