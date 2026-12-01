import { state } from '../app.js';
import { get, post } from '../api.js';
import { openDrawer } from '../components/drawer.js';

export async function render(container) {
  setupHeader('Statistik');

  container.innerHTML = `
    <div style="background:var(--river);padding:14px 16px;color:#fff">
      <div style="display:flex;align-items:center;gap:8px">
        <div style="font-size:.78rem;opacity:.7">Saison</div>
        <select id="saison-select" style="background:rgba(255,255,255,.18);color:#fff;border:1px solid rgba(255,255,255,.3);border-radius:8px;padding:4px 10px;font-size:.85rem">
          <option value="">Lädt…</option>
        </select>
      </div>
    </div>

    <div style="display:flex;border-bottom:1px solid var(--line);background:white;overflow-x:auto">
      <button class="nav-tab active" style="flex:1;min-width:90px;padding:12px 0;font-size:.85rem;font-weight:600" data-tab="ich">Meine Saison</button>
      <button class="nav-tab" style="flex:1;min-width:90px;padding:12px 0;font-size:.85rem;font-weight:600" data-tab="rangliste">Rangliste</button>
      <button class="nav-tab" style="flex:1;min-width:90px;padding:12px 0;font-size:.85rem;font-weight:600" data-tab="fahrten">Fahrten</button>
      <button class="nav-tab" style="flex:1;min-width:90px;padding:12px 0;font-size:.85rem;font-weight:600" data-tab="badges">
        Auszeichnungen <span id="badges-new-dot" style="display:none;width:8px;height:8px;background:var(--buoy);border-radius:50%;margin-left:3px;vertical-align:top"></span>
      </button>
    </div>

    <div id="stats-ich"       style="padding:16px"></div>
    <div id="stats-rangliste" style="display:none;padding:16px"></div>
    <div id="stats-fahrten"   style="display:none;padding:16px"></div>
    <div id="stats-badges"    style="display:none;padding:16px"></div>
  `;

  // Tabs verdrahten
  const tabs = container.querySelectorAll('[data-tab]');
  tabs.forEach(tab => {
    tab.addEventListener('click', () => {
      tabs.forEach(t => t.classList.toggle('active', t === tab));
      ['ich','rangliste','fahrten','badges'].forEach(id => {
        const el = document.getElementById(`stats-${id}`);
        if (el) el.style.display = id === tab.dataset.tab ? '' : 'none';
      });
      if (tab.dataset.tab === 'badges') loadBadges();
    });
  });

  document.getElementById('saison-select').addEventListener('change', e => {
    loadDashboard(e.target.value);
  });

  // Deep-Link z.B. aus dem Badge-Push: #/statistik?tab=badges
  const startTab = (location.hash.match(/[?&]tab=(\w+)/) || [])[1];
  if (startTab) container.querySelector(`[data-tab="${startTab}"]`)?.click();

  await loadDashboard();
}

let dashboardData = null;

async function loadDashboard(saison) {
  const url = saison
    ? `/proxy/fahrtenbuch.php?resource=dashboard&saison=${encodeURIComponent(saison)}`
    : `/proxy/fahrtenbuch.php?resource=dashboard`;

  const ich = document.getElementById('stats-ich');
  const rangliste = document.getElementById('stats-rangliste');
  const fahrten = document.getElementById('stats-fahrten');
  ich.innerHTML = `<div style="color:var(--ink3);text-align:center;padding:24px">Lädt…</div>`;
  rangliste.innerHTML = '';
  fahrten.innerHTML = '';

  try {
    const data = await get(url);
    if (!data || data.success === false) {
      ich.innerHTML = `<div style="color:var(--warn)">${data?.message ?? 'Statistik konnte nicht geladen werden.'}</div>`;
      return;
    }
    dashboardData = data;

    const dot = document.getElementById('badges-new-dot');
    if (dot && !badgesLoaded) dot.style.display = (data.badges?.new?.length) ? 'inline-block' : 'none';

    fillSaisonSelect(data);
    renderIch(data);
    loadBestmarken();
    bindMonthChart(data);
    renderRangliste(data);
    renderFahrten(data);
  } catch (err) {
    ich.innerHTML = `<div style="color:var(--warn)">${err.message ?? 'Fehler beim Laden.'}</div>`;
  }
}

function fillSaisonSelect(data) {
  const sel = document.getElementById('saison-select');
  if (!sel) return;
  const all = data.saison?.all?.length ? data.saison.all : [data.saison.selected];
  sel.innerHTML = all.map(s => `<option value="${s}" ${s === data.saison.selected ? 'selected' : ''}>${s}</option>`).join('');
}

function renderIch(data) {
  const el = document.getElementById('stats-ich');
  const m = data.member ?? {};
  const s = data.stats ?? {};
  const sv = data.stats_vj ?? {};
  const r = data.rang;
  const rv = data.rang_vj;

  const km = +s.km || 0;
  const fahrten = +s.fahrten || 0;
  const kmDelta = km - (+sv.km || 0);
  const fahrtenDelta = fahrten - (+sv.fahrten || 0);

  el.innerHTML = `
    <!-- Hero: Saison-km -->
    <div class="card-hero" style="border-radius:16px;margin-bottom:16px;background:linear-gradient(135deg,var(--river),var(--current));color:#fff">
      <div style="font-size:.78rem;opacity:.75;text-transform:uppercase;letter-spacing:.06em">Saison-Kilometer</div>
      <div style="font-family:var(--font-display);font-size:2.5rem;font-weight:700;margin:6px 0;line-height:1">
        ${km.toLocaleString('de-DE', {maximumFractionDigits: 1})}
        <span style="font-size:1rem;opacity:.7">km</span>
      </div>
      <div style="font-size:.78rem;opacity:.8">
        ${kmDelta >= 0 ? '↑' : '↓'} ${Math.abs(kmDelta).toFixed(1)} km vs. Vorsaison (${(+sv.km||0).toFixed(1)})
      </div>
    </div>

    <!-- Quick Stats Grid -->
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:16px">
      ${statCard('Fahrten', fahrten, fahrtenDelta >= 0 ? `+${fahrtenDelta}` : `${fahrtenDelta}`, fahrtenDelta >= 0 ? 'var(--ok)' : 'var(--warn)')}
      ${statCard('Ø km/Fahrt', (+s.avg_km || 0).toFixed(1), null)}
      ${statCard('Mein Rang', r ? `#${r}` : '–', rv ? `vorher #${rv}` : null)}
      ${statCard('Saison-Tage', daysSinceSeasonStart(data.saison.selected), null)}
    </div>

    <!-- Monatschart -->
    ${renderMonthChart(data)}

    <!-- Saison-Übersicht -->
    ${renderSeasonOverview(data)}

    <!-- Badges -->
    ${renderBadges(data)}

    <!-- Arbeitsdienst -->
    ${renderArbeitsdienst(data)}
  `;
}

function renderRangliste(data) {
  const el = document.getElementById('stats-rangliste');
  const list = data.rangliste ?? [];
  if (!list.length) { el.innerHTML = `<div style="color:var(--ink3)">Keine Daten.</div>`; return; }
  const myId = data.member?.id;
  el.innerHTML = list.map((entry, i) => {
    const isMe = +entry.id === +myId;
    return `
      <div style="display:flex;align-items:center;gap:12px;padding:10px 8px;border-bottom:1px solid var(--line);${isMe ? 'background:var(--foam);border-radius:10px;margin:0 -8px' : ''}">
        <div style="width:30px;text-align:center;font-weight:700;color:${i < 3 ? 'var(--buoy)' : 'var(--ink3)'}">${i + 1}</div>
        <div style="flex:1">
          <div style="font-weight:${isMe ? '700' : '600'};font-size:.92rem">${entry.name}${isMe ? ' (Du)' : ''}</div>
          <div style="font-size:.75rem;color:var(--ink3)">${(+entry.fahrten || 0)} Fahrten</div>
        </div>
        <div style="font-family:var(--font-display);font-weight:700;color:var(--river)">${(+entry.km).toFixed(1)} km</div>
      </div>
    `;
  }).join('');
}

function renderFahrten(data) {
  const el = document.getElementById('stats-fahrten');
  const list = data.fahrten ?? [];
  if (!list.length) { el.innerHTML = `<div style="color:var(--ink3)">Keine Fahrten in dieser Saison.</div>`; return; }

  // Wanderfahrt-/Regatta-Etappen (session_group_id gesetzt) werden zu EINER
  // Tour-Karte gebuendelt: Gesamt-km = Summe der Etappen, aufklappbar zeigt sie
  // die einzelnen Etappen. Sonst waere eine 5-Tage-Tour 5 separate Eintraege —
  // teils mit 0 km, weil eine Etappe (z.B. die laufende) noch keine Distanz hat.
  const items = [];          // gemischte Liste in chronologischer Reihenfolge
  const tourIndex = {};      // session_group_id → Position in items
  for (const f of list) {
    const gid = f.session_group_id;
    if (gid) {
      if (tourIndex[gid] === undefined) {
        tourIndex[gid] = items.length;
        items.push({ type: 'tour', gid, name: f.tour_name, eventType: f.tour_event_type,
                     tourCompleted: +f.tour_completed === 1, legs: [] });
      }
      items[tourIndex[gid]].legs.push(f);
    } else {
      items.push({ type: 'trip', trip: f });
    }
  }

  el.innerHTML = items.map(it =>
    it.type === 'tour' ? renderTourCard(it) : renderTripCard(it.trip)
  ).join('');

  // Aufklapp-Verhalten der Tour-Karten
  el.querySelectorAll('[data-tour-toggle]').forEach(head => {
    head.addEventListener('click', () => {
      const body = head.nextElementSibling;
      const chev = head.querySelector('[data-chev]');
      const open = body.style.display !== 'none';
      body.style.display = open ? 'none' : '';
      if (chev) chev.style.transform = open ? '' : 'rotate(90deg)';
    });
  });
}

function renderTripCard(f) {
  return `
    <div class="card" style="margin-bottom:8px">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px">
        <div style="flex:1">
          <div style="font-weight:600;font-size:.9rem">${escape(f.boot_name ?? '')}</div>
          <div style="font-size:.78rem;color:var(--ink3);margin-top:2px">${escape(stripKm(f.route_custom ?? ''))}</div>
          <div style="font-size:.72rem;color:var(--ink3);margin-top:4px">${escape(f.datum_fmt ?? '')}${f.start_time ? ' · ' + f.start_time.substr(0,5) : ''}</div>
        </div>
        <div style="text-align:right">
          <div style="font-family:var(--font-display);font-weight:700;color:var(--river);font-size:1.1rem">${(+f.distance || 0).toFixed(1)} km</div>
          ${f.has_track ? '<div style="font-size:.7rem;color:var(--current);margin-top:2px">📍 Track</div>' : ''}
        </div>
      </div>
    </div>`;
}

function renderTourCard(t) {
  const totalKm = t.legs.reduce((s, l) => s + (+l.distance || 0), 0);
  const icon = t.eventType === 'Regatta' ? '🏁' : (t.eventType === 'Trainingslager' ? '🎯' : '🏕');
  const typeLabel = escape(t.eventType === 'Regatta' ? 'Rennveranstaltung' : (t.eventType || 'Wanderfahrt'));
  const title = escape(t.name || typeLabel);
  // Datumsspanne der Etappen (Liste kommt absteigend → letzte = frueheste)
  const dates = t.legs.map(l => l.datum_fmt).filter(Boolean);
  const span = dates.length > 1 ? `${dates[dates.length - 1]} – ${dates[0]}` : (dates[0] ?? '');
  const statusBadge = t.tourCompleted
    ? ''
    : '<span style="font-size:.62rem;background:var(--current,#0a84ff);color:#fff;padding:1px 6px;border-radius:6px;margin-left:6px">läuft</span>';

  const legRows = t.legs.map(l => `
    <div style="display:flex;justify-content:space-between;gap:10px;padding:7px 0;border-top:1px solid var(--line)">
      <div style="flex:1;min-width:0">
        <div style="font-size:.78rem;font-weight:500">${escape(l.boot_name ?? '')}</div>
        <div style="font-size:.72rem;color:var(--ink3)">${escape(l.datum_fmt ?? '')}${escape(stripKm(l.route_custom ?? '') ? ' · ' + stripKm(l.route_custom) : '')}</div>
      </div>
      <div style="font-family:var(--font-display);font-weight:600;color:var(--river);font-size:.92rem;white-space:nowrap">${(+l.distance || 0).toFixed(1)} km</div>
    </div>`).join('');

  return `
    <div class="card" style="margin-bottom:8px;padding:0;overflow:hidden">
      <div data-tour-toggle style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;padding:12px;cursor:pointer">
        <div style="flex:1;min-width:0">
          <div style="font-weight:600;font-size:.9rem">${icon} ${title}${statusBadge}</div>
          <div style="font-size:.72rem;color:var(--ink3);margin-top:2px">${typeLabel} · ${t.legs.length} Etappe${t.legs.length === 1 ? '' : 'n'}${span ? ' · ' + escape(span) : ''}</div>
        </div>
        <div style="text-align:right;display:flex;align-items:center;gap:6px">
          <div>
            <div style="font-family:var(--font-display);font-weight:700;color:var(--river);font-size:1.1rem">${totalKm.toFixed(1)} km</div>
            <div style="font-size:.62rem;color:var(--ink3)">gesamt</div>
          </div>
          <span data-chev style="color:var(--ink3);transition:transform .15s;font-size:1rem;transform:rotate(90deg)">›</span>
        </div>
      </div>
      <div style="padding:0 12px 10px">
        ${legRows}
      </div>
    </div>`;
}

// Entfernt km-Angaben aus route_custom — diese sind nur Vorauswahl-Schätzwerte,
// die echten gefahrenen Kilometer stehen rechts (f.distance).
function stripKm(text) {
  if (!text) return '';
  let s = String(text);
  // Matcht: "12 km", "12km", "ca. 12 km", "12,5 km", "(12 km)", "[12.5 km]" etc.
  s = s.replace(/[\(\[]?\s*(?:ca\.?\s*|ungefähr\s*|~\s*)?\d+(?:[.,]\d+)?\s*km\b\s*[\)\]]?/gi, '');
  // Mehrfach-Whitespace und übrig gebliebene Trenner aufräumen
  s = s.replace(/\s{2,}/g, ' ').replace(/\s*[·,;\-–]\s*$/g, '').trim();
  return s;
}

// ── Sub-Renderer ──────────────────────────────────────────

function statCard(label, value, sub, subColor) {
  return `
    <div class="card card-sm" style="text-align:center">
      <div style="font-family:var(--font-display);font-size:1.4rem;font-weight:700;color:var(--river)">${value}</div>
      <div style="font-size:.72rem;color:var(--ink3)">${label}</div>
      ${sub ? `<div style="font-size:.65rem;color:${subColor || 'var(--ink3)'};margin-top:2px">${sub}</div>` : ''}
    </div>
  `;
}

function renderMonthChart(data) {
  const allSeries = data.chart_monthly ?? {};
  const labels = ['Okt','Nov','Dez','Jan','Feb','Mär','Apr','Mai','Jun','Jul','Aug','Sep'];
  const seasons = Object.keys(allSeries);
  if (!seasons.length) return '';

  // Default-aktiv: aktuelle Saison + (falls vorhanden) Vorsaison
  const sel = data.saison.selected;
  const sIdx = seasons.indexOf(sel);
  const initialActive = new Set([sel]);
  if (sIdx > 0) initialActive.add(seasons[sIdx - 1]);
  // localStorage: gespeicherte Auswahl pro User wiederverwenden
  try {
    const saved = JSON.parse(localStorage.getItem('stat_chart_seasons') || '[]');
    if (Array.isArray(saved) && saved.length) {
      initialActive.clear();
      saved.forEach(s => seasons.includes(s) && initialActive.add(s));
    }
  } catch {}
  if (initialActive.size === 0) initialActive.add(sel);

  // window-Variable für Toggle-Click
  window.__statSeriesActive = window.__statSeriesActive || new Set();
  window.__statSeriesActive.clear();
  initialActive.forEach(s => window.__statSeriesActive.add(s));

  const colors = ['var(--current)', 'var(--river)', 'var(--buoy)', '#9e9e9e', '#b0bec5'];
  const colorOf = (sIdx) => colors[sIdx % colors.length];

  return `
    <div class="card" style="margin-bottom:16px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;flex-wrap:wrap;gap:8px">
        <div class="section-label">Monatsverlauf</div>
        <div style="display:flex;gap:6px;flex-wrap:wrap">
          ${seasons.slice(0, 5).map((s, i) => `
            <button class="chip stat-season-chip ${initialActive.has(s) ? 'active' : ''}"
                    data-season="${s}"
                    style="font-size:.72rem;padding:2px 8px;border:1px solid ${colorOf(i)};${initialActive.has(s) ? `background:${colorOf(i)};color:#fff` : `color:${colorOf(i)};background:#fff`}">
              ${s}
            </button>
          `).join('')}
        </div>
      </div>
      <div id="stat-chart-area" style="position:relative;height:110px"></div>
      <div style="display:flex;gap:2px">
        ${labels.map(l => `<div style="flex:1;text-align:center;font-size:.6rem;color:var(--ink3)">${l}</div>`).join('')}
      </div>
    </div>
  `;
}

// nach renderIch wird DOM rendered — verdrahten
function bindMonthChart(data) {
  const allSeries = data.chart_monthly ?? {};
  const labels = ['Okt','Nov','Dez','Jan','Feb','Mär','Apr','Mai','Jun','Jul','Aug','Sep'];
  const seasons = Object.keys(allSeries);
  const colors = ['var(--current)', 'var(--river)', 'var(--buoy)', '#9e9e9e', '#b0bec5'];
  const colorOf = (sIdx) => colors[sIdx % colors.length];
  const area = document.getElementById('stat-chart-area');
  if (!area) return;

  function paint() {
    const active = window.__statSeriesActive;
    const activeSeries = seasons.filter(s => active.has(s));
    if (!activeSeries.length) { area.innerHTML = '<div style="color:var(--ink3);text-align:center;padding-top:30px">Keine Saison ausgewählt.</div>'; return; }
    // Max über alle aktiven Series finden
    let max = 1;
    activeSeries.forEach(s => { (allSeries[s] ?? []).forEach(v => { if (v > max) max = v; }); });

    // Gruppierte Bars pro Monat
    area.innerHTML = `
      <div style="display:flex;align-items:flex-end;gap:2px;height:100%">
        ${labels.map((_, mi) => `
          <div style="flex:1;display:flex;flex-direction:row;align-items:flex-end;justify-content:center;gap:1px;height:100%">
            ${activeSeries.map((s, sIdx) => {
              const km = (allSeries[s] ?? [])[mi] ?? 0;
              const h = Math.max(1, Math.round((km / max) * 95));
              return `<div title="${s}: ${km} km" style="width:${Math.max(2, 100/activeSeries.length - 1)}%;background:${colorOf(seasons.indexOf(s))};border-radius:2px 2px 0 0;height:${h}px"></div>`;
            }).join('')}
          </div>
        `).join('')}
      </div>
    `;
  }
  paint();

  document.querySelectorAll('.stat-season-chip').forEach(chip => {
    chip.addEventListener('click', () => {
      const s = chip.dataset.season;
      const active = window.__statSeriesActive;
      if (active.has(s)) active.delete(s); else active.add(s);
      try { localStorage.setItem('stat_chart_seasons', JSON.stringify([...active])); } catch {}
      // Chip-Look toggeln
      const sIdx = seasons.indexOf(s);
      const c = colorOf(sIdx);
      chip.classList.toggle('active');
      if (active.has(s)) { chip.style.background = c; chip.style.color = '#fff'; }
      else { chip.style.background = '#fff'; chip.style.color = c; }
      paint();
    });
  });
}

function renderSeasonOverview(data) {
  const overview = data.season_overview ?? [];
  if (!overview.length || overview.length < 2) return '';
  return `
    <div class="card" style="margin-bottom:16px">
      <div class="section-label" style="margin-bottom:10px">Alle Saisonen</div>
      <table style="width:100%;font-size:.85rem">
        <thead style="font-size:.7rem;color:var(--ink3);text-transform:uppercase">
          <tr><th style="text-align:left;padding:4px 0">Saison</th><th style="text-align:right">Fahrten</th><th style="text-align:right">km</th><th style="text-align:right">Ø</th></tr>
        </thead>
        <tbody>
          ${overview.map(s => `
            <tr style="border-top:1px solid var(--line)">
              <td style="padding:6px 0;font-weight:600">${s.saison}</td>
              <td style="text-align:right">${s.fahrten}</td>
              <td style="text-align:right;font-weight:600;color:var(--river)">${(+s.km).toFixed(1)}</td>
              <td style="text-align:right;color:var(--ink3)">${(+s.avg_km).toFixed(1)}</td>
            </tr>
          `).join('')}
        </tbody>
      </table>
    </div>
  `;
}

function renderBadges(data) {
  const earned = data.badges?.earned ?? [];
  const almost = data.almost_badges ?? [];
  if (!earned.length && !almost.length) return '';
  const details = data.badge_details ?? {};

  const earnedHtml = earned.map(b => {
    const key = b.key ?? b;
    const d = details[key] ?? {};
    return `
      <div style="text-align:center;width:80px">
        ${d.image_url ? `<img src="${d.image_url}" style="width:56px;height:56px;object-fit:contain" alt="${escape(d.label || key)}">` : '<div style="width:56px;height:56px;background:var(--foam);border-radius:50%;margin:0 auto"></div>'}
        <div style="font-size:.7rem;margin-top:4px;color:var(--ink2)">${escape(d.label || key)}</div>
      </div>
    `;
  }).join('');

  const almostHtml = almost.slice(0, 3).map(b => {
    const key = b.key ?? b;
    const d = details[key] ?? {};
    const pct = b.progress ? Math.min(100, Math.round((b.progress / b.target) * 100)) : 0;
    return `
      <div style="display:flex;gap:10px;padding:8px 0;border-bottom:1px solid var(--line);align-items:center">
        ${d.image_url ? `<img src="${d.image_url}" style="width:36px;height:36px;object-fit:contain;opacity:.5">` : ''}
        <div style="flex:1">
          <div style="font-size:.8rem;font-weight:600">${escape(d.label || key)}</div>
          <div style="background:var(--line);border-radius:100px;height:6px;margin-top:4px;overflow:hidden">
            <div style="background:var(--buoy);height:6px;width:${pct}%"></div>
          </div>
          <div style="font-size:.7rem;color:var(--ink3);margin-top:2px">${b.progress ?? 0} / ${b.target ?? '?'}</div>
        </div>
      </div>
    `;
  }).join('');

  return `
    <div class="card" style="margin-bottom:16px">
      <div class="section-label" style="margin-bottom:10px">Auszeichnungen</div>
      ${earned.length ? `<div style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:${almost.length ? '14px' : '0'}">${earnedHtml}</div>` : ''}
      ${almost.length ? `
        <div style="font-size:.75rem;color:var(--ink3);font-weight:600;margin-bottom:4px">Fast geschafft</div>
        ${almostHtml}
      ` : ''}
    </div>
  `;
}

// ── Persönliche Bestmarken ───────────────────────────────────────────────
async function loadBestmarken() {
  try {
    const b = await get('/api/statistik/bestmarken.php');
    const el = document.getElementById('stats-ich');
    if (!el) return;
    const html = `
      <div class="card" style="margin-bottom:16px">
        <div class="section-label" style="margin-bottom:10px">🏆 Bestmarken</div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          ${bestCard('Längste Tour', b.laengste_tour, 'km')}
          ${bestCard('Bester Monat', b.bester_monat?.km ?? 0, 'km',
                    b.bester_monat?.monat ? new Date(b.bester_monat.monat + '-01').toLocaleDateString('de-DE', {month:'long', year:'numeric'}) : null)}
          ${bestCard('Aktuelle Streak', b.aktuelle_streak, 'Tage')}
          ${bestCard('Längste Streak', b.laengste_streak, 'Tage')}
          ${bestCard('Boote gepaddelt', b.verschiedene_boote, '', `von ${b.alle_boote}`)}
          ${bestCard('Gesamt', b.gesamt_km, 'km', `${b.gesamt_fahrten} Fahrten`)}
        </div>
        ${b.erste_fahrt ? `<div style="font-size:.72rem;color:var(--ink3);margin-top:10px;text-align:center">Aktiv seit ${new Date(b.erste_fahrt).toLocaleDateString('de-DE')}</div>` : ''}
      </div>
    `;
    // Vor den bestehenden Inhalt einfügen
    el.insertAdjacentHTML('afterbegin', html);
  } catch (err) {
    // fail-silent — Bestmarken sind optional
    console.warn('[bestmarken]', err);
  }
}

function bestCard(label, value, unit, sub) {
  return `
    <div style="background:var(--foam);border-radius:8px;padding:10px;text-align:center">
      <div style="font-family:var(--font-display);font-size:1.4rem;font-weight:700;color:var(--river);line-height:1">
        ${value != null ? new Intl.NumberFormat('de-DE', {maximumFractionDigits: 1}).format(value) : '–'}
        ${unit ? `<span style="font-size:.7rem;color:var(--ink3)"> ${unit}</span>` : ''}
      </div>
      <div style="font-size:.7rem;color:var(--ink3);margin-top:2px">${label}</div>
      ${sub ? `<div style="font-size:.65rem;color:var(--ink3);margin-top:2px">${escape(sub)}</div>` : ''}
    </div>
  `;
}

// ── Badge-Wall (Tab "Auszeichnungen") ───────────────────────────────────
let badgesLoaded = false;
async function loadBadges() {
  if (badgesLoaded) return;
  badgesLoaded = true;
  const el = document.getElementById('stats-badges');
  if (!el) return;
  el.innerHTML = `<div style="color:var(--ink3);text-align:center;padding:24px">Lädt…</div>`;

  try {
    const d = await get('/api/badges/eigene.php');
    const earned = (d.badges ?? []).filter(b => b.earned);
    const offen  = (d.badges ?? []).filter(b => !b.earned);
    const almost = d.almost ?? [];
    const totalK = d.total_count ?? earned.length;
    const newOnes = earned.filter(b => b.is_new);

    el.innerHTML = `
      <div class="card" style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:baseline">
          <div>
            <div style="font-family:var(--font-display);font-size:1.5rem;font-weight:700;color:var(--river)">
              ${earned.length} <span style="font-size:1rem;color:var(--ink3)">/ ${totalK}</span>
            </div>
            <div style="font-size:.78rem;color:var(--ink3)">Auszeichnungen verdient</div>
          </div>
          ${newOnes.length ? `<span class="badge badge-buoy" style="background:var(--buoy);color:#fff">🎉 ${newOnes.length} neu!</span>` : ''}
        </div>
        <div style="height:6px;background:var(--line);border-radius:3px;margin-top:10px;overflow:hidden">
          <div style="height:100%;width:${Math.round(earned.length/totalK*100)}%;background:var(--current)"></div>
        </div>
      </div>

      ${earned.length ? `
        <div class="card" style="margin-bottom:16px">
          <div class="section-label" style="margin-bottom:10px">Verdient (${earned.length})</div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(80px,1fr));gap:14px">
            ${earned.map(b => `
              <div style="text-align:center;${b.is_new ? 'position:relative' : ''}" title="${escape(b.label)}${b.awarded_at ? '\nVerdient: ' + new Date(b.awarded_at).toLocaleDateString('de-DE') : ''}">
                <div style="width:56px;height:56px;margin:0 auto;background:var(--current);border-radius:50%;display:flex;align-items:center;justify-content:center;color:#fff;font-weight:700;font-size:.75rem;${b.is_new ? 'box-shadow:0 0 0 3px var(--buoy)' : ''}">
                  ${escape(b.label.split(' ')[0] || '🏅')}
                </div>
                <div style="font-size:.7rem;margin-top:4px;color:var(--ink2);line-height:1.2">${escape(b.label)}</div>
                ${b.is_new ? '<div style="position:absolute;top:-4px;right:-4px;width:14px;height:14px;background:var(--buoy);border-radius:50%;color:#fff;font-size:.6rem;display:flex;align-items:center;justify-content:center;font-weight:700">!</div>' : ''}
              </div>
            `).join('')}
          </div>
        </div>
      ` : ''}

      ${almost.length ? `
        <div class="card" style="margin-bottom:16px">
          <div class="section-label" style="margin-bottom:10px">Fast geschafft</div>
          ${almost.slice(0, 5).map(b => {
            const pct = b.progress && b.target ? Math.min(100, Math.round(b.progress / b.target * 100)) : 0;
            return `
              <div style="padding:8px 0;border-bottom:1px solid var(--line)">
                <div style="display:flex;justify-content:space-between;font-size:.85rem;font-weight:600">
                  <span>${escape(b.label ?? b.key)}</span>
                  <span style="color:var(--ink3);font-size:.78rem">${b.progress ?? 0} / ${b.target ?? '?'}</span>
                </div>
                <div style="height:6px;background:var(--line);border-radius:3px;margin-top:6px;overflow:hidden">
                  <div style="height:100%;width:${pct}%;background:var(--buoy)"></div>
                </div>
                ${b.remaining ? `<div style="font-size:.72rem;color:var(--ink3);margin-top:3px">Noch ${b.remaining}</div>` : ''}
              </div>
            `;
          }).join('')}
        </div>
      ` : ''}

      ${offen.length && !almost.length ? `
        <div class="card">
          <div class="section-label" style="margin-bottom:10px">Noch offen</div>
          <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(80px,1fr));gap:14px;opacity:.4">
            ${offen.slice(0, 12).map(b => `
              <div style="text-align:center">
                <div style="width:56px;height:56px;margin:0 auto;background:var(--line);border-radius:50%"></div>
                <div style="font-size:.7rem;margin-top:4px;color:var(--ink3);line-height:1.2">${escape(b.label)}</div>
              </div>
            `).join('')}
          </div>
        </div>
      ` : ''}
    `;

    // Wenn neue Badges da sind: alle als seen markieren
    if (newOnes.length) {
      try {
        await post('/api/badges/seen.php', { alle: true });
        const dot = document.getElementById('badges-new-dot');
        if (dot) dot.style.display = 'none';
      } catch {}
    }
  } catch (err) {
    el.innerHTML = `<div style="color:var(--warn);text-align:center;padding:24px">Fehler beim Laden der Badges: ${escape(err.message ?? '')}</div>`;
  }
}

function renderArbeitsdienst(data) {
  const w = data.work;
  if (!w || w.total === 0) return '';
  return `
    <div class="card" style="margin-bottom:16px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
        <div class="section-label">Arbeitsdienst ${w.year}</div>
        <div style="font-family:var(--font-display);font-weight:700;color:var(--river)">${w.total} h</div>
      </div>
      ${(w.entries ?? []).slice(0, 3).map(e => `
        <div style="font-size:.78rem;color:var(--ink2);padding:4px 0;border-top:1px solid var(--line)">
          <strong>${(+e.hours).toFixed(1)} h</strong> · ${escape(e.description ?? '')}
          <span style="color:var(--ink3);font-size:.7rem">${formatDate(e.work_date)}</span>
        </div>
      `).join('')}
    </div>
  `;
}

// ── Helpers ──────────────────────────────────────────

function daysSinceSeasonStart(saison) {
  if (!saison || !/^\d{4}-\d{4}$/.test(saison)) return '–';
  const [y1] = saison.split('-');
  const start = new Date(`${y1}-10-01`);
  const now = new Date();
  if (now < start) return 0;
  return Math.floor((now - start) / 86400000);
}

function escape(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function formatDate(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString('de-DE', { day:'numeric', month:'short' });
}

function setupHeader(title) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
    <span class="header-title">${title}</span>
  `;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}
