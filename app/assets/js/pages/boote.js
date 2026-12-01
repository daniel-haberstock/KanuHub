import { state } from '../app.js';
import { get, post } from '../api.js';
import { openDrawer } from '../components/drawer.js';
import { toast } from '../components/toast.js';
import { esc, initials, plaetze, dauerSeit, confirmDialog } from '../components/sheet.js';
import { openBootDetailSheet } from '../components/boot-detail-sheet.js';
import { openFahrtBeendenSheet } from '../components/fahrt-beenden-sheet.js';
import { gruppiere, anschliessen } from '../components/wasser-gruppen.js';

const STATUS = {
  available: { dot: 'dot-free',   tag: 'tag-free',   label: 'Frei' },
  onWater:   { dot: 'dot-busy',   tag: 'tag-busy',   label: 'Belegt' },
  reserved:  { dot: 'dot-busy',   tag: 'tag-busy',   label: 'Reserviert' },
  damaged:   { dot: 'dot-locked', tag: 'tag-locked', label: 'Gesperrt' },
};

export async function render(container, opts = {}) {
  setupHeader('Boote');
  let tab = opts.tab || (location.hash.includes('auf-dem-wasser') ? 'wasser' : 'liste');

  container.innerHTML = `
    <div style="padding:12px 16px 4px">
      <div class="segment" id="boote-tabs">
        <button data-tab="liste">Bootsliste</button>
        <button data-tab="wasser">Auf dem Wasser · <span id="wasser-count">–</span></button>
      </div>
    </div>
    <div id="boote-tab-liste">
      <div style="padding:10px 16px 4px">
        <button class="cta-start" id="cta-start">
          <span class="ico">▶</span>
          <span><span class="t" style="display:block">Fahrt starten</span><span class="s">Boot wählen und ab aufs Wasser</span></span>
        </button>
      </div>
      <div class="chip-scroll" id="seats-filter">
        <button class="chip active" data-seats="alle">Alle</button>
        <button class="chip" data-seats="1">1</button>
        <button class="chip" data-seats="2">2</button>
        <button class="chip" data-seats="3-4">3–4</button>
        <button class="chip" data-seats="5+">5+</button>
      </div>
      <div class="chip-scroll" id="status-filter">
        <button class="chip active" data-status="alle">Alle</button>
        <button class="chip" data-status="frei">Frei</button>
        <button class="chip" data-status="belegt">Belegt</button>
        <button class="chip" data-status="gesperrt">Gesperrt</button>
      </div>
      <div id="boote-summary" style="padding:12px 16px">
        <div class="card card-sm" style="display:flex;gap:16px;align-items:center">
          <span style="font-size:1.5rem">🛶</span>
          <div>
            <div style="font-weight:600" id="boote-count">Lädt…</div>
            <div style="font-size:.78rem;color:var(--ink3)">Vereinsboote</div>
          </div>
        </div>
      </div>
      <div id="meine-reservierungen" style="padding:0 16px"></div>
      <div id="boote-list" style="padding:0 16px 16px"></div>
    </div>
    <div id="boote-tab-wasser" style="padding:12px 16px 16px" hidden></div>
  `;

  let allBoote = [];
  let fahrten = [];
  let activeSeats  = 'alle';
  let activeStatus = 'alle';

  const showTab = t => {
    tab = t;
    container.querySelectorAll('#boote-tabs button').forEach(b => b.classList.toggle('active', b.dataset.tab === t));
    container.querySelector('#boote-tab-liste').hidden = t !== 'liste';
    container.querySelector('#boote-tab-wasser').hidden = t !== 'wasser';
  };
  container.querySelector('#boote-tabs').addEventListener('click', e => {
    const b = e.target.closest('button[data-tab]');
    if (b) showTab(b.dataset.tab);
  });
  showTab(tab);
  container.querySelector('#cta-start').addEventListener('click', () => { location.hash = '#/fahrt-starten'; });

  container.querySelector('#seats-filter').addEventListener('click', e => {
    const chip = e.target.closest('.chip');
    if (!chip) return;
    activeSeats = chip.dataset.seats;
    container.querySelectorAll('#seats-filter .chip').forEach(c => c.classList.toggle('active', c === chip));
    renderList();
  });
  container.querySelector('#status-filter').addEventListener('click', e => {
    const chip = e.target.closest('.chip');
    if (!chip) return;
    activeStatus = chip.dataset.status;
    container.querySelectorAll('#status-filter .chip').forEach(c => c.classList.toggle('active', c === chip));
    renderList();
  });

  function seatsMatch(b) {
    const n = +b.seats || 0;
    if (activeSeats === '1')   return n === 1;
    if (activeSeats === '2')   return n === 2;
    if (activeSeats === '3-4') return n === 3 || n === 4;
    if (activeSeats === '5+')  return n >= 5;
    return true;
  }

  function renderList() {
    const el = document.getElementById('boote-list');
    if (!el) return;
    let items = allBoote.filter(seatsMatch);
    if (activeStatus === 'frei')     items = items.filter(b => b.status === 'available');
    if (activeStatus === 'belegt')   items = items.filter(b => b.status === 'onWater' || b.status === 'reserved');
    if (activeStatus === 'gesperrt') items = items.filter(b => b.status === 'damaged');

    const hatEigene = items.some(b => b.is_own);
    el.innerHTML = items.map((b, i) => {
      const s = STATUS[b.status] || STATUS.available;
      const kopf = !hatEigene ? ''
        : i === 0 && b.is_own ? `<div class="section-label" style="margin:4px 0 8px">Meine Boote</div>`
        : !b.is_own && (i === 0 || items[i - 1].is_own) ? `<div class="section-label" style="margin:14px 0 8px">Vereinsboote</div>`
        : '';
      const tag = b.status === 'available' && b.damage_reported
        ? `<span class="tag tag-dmg">Schaden gemeldet</span>`
        : `<span class="tag ${s.tag}">${s.label}</span>`;
      return `${kopf}
        <button class="card boot-card" data-boat-id="${b.id}" style="margin-bottom:10px;width:100%;text-align:left;display:block;${b.status === 'damaged' ? 'opacity:.6' : ''}">
          <div style="display:flex;align-items:center;gap:12px">
            <span class="dot ${s.dot}"></span>
            <div style="flex:1;min-width:0">
              <div style="font-weight:600">${esc(b.name)}</div>
              <div style="font-size:.8rem;color:var(--ink3)">${esc(b.type_full ?? '')} · ${plaetze(b.seats)}</div>
            </div>
            ${tag}
          </div>
        </button>`;
    }).join('') || `<div style="color:var(--ink3);padding:8px 0">Keine Boote in dieser Auswahl.</div>`;

    el.querySelectorAll('.boot-card').forEach(card => {
      const boat = allBoote.find(b => +b.id === +card.dataset.boatId);
      card.addEventListener('click', () => openBootDetailSheet(boat, {
        onReserve: b => openReservierungModal(asLegacyBoat(b)),
        onChanged: () => loadBoote(),
      }));
    });
  }

  function renderWasser() {
    const el = document.getElementById('boote-tab-wasser');
    const cnt = document.getElementById('wasser-count');
    if (cnt) cnt.textContent = fahrten.length;
    if (!el) return;
    const eintraege = gruppiere(fahrten);
    el.innerHTML = `
      <div style="font-size:.82rem;color:var(--ink3);margin-bottom:12px;line-height:1.45">
        Beenden kannst du deine eigene Fahrt und die Boote deiner Ausfahrt. Bei einer laufenden Ausfahrt kannst du dich mit deinem Boot anschließen.
      </div>
      ${eintraege.length ? eintraege.map((e, i) => e.typ === 'gruppe' ? gruppenKarte(e, i) : soloKarte(e, i)).join('')
        : `<div style="color:var(--ink3);text-align:center;padding:24px 0">🌊 Gerade ist niemand auf dem Wasser.</div>`}
    `;
    el.querySelectorAll('[data-end]').forEach(b => b.addEventListener('click', () => {
      const f = fahrten.find(x => x.trip_id === +b.dataset.end);
      const gruppe = f.group_id ? fahrten.filter(x => x.group_id === f.group_id) : [];
      openFahrtBeendenSheet(f, { gruppe, onDone: () => { loadWasser(); loadBoote(); } });
    }));
    el.querySelectorAll('[data-join]').forEach(b => b.addEventListener('click', () => anschliessen(eintraege[+b.dataset.join])));
  }

  function bootZeile(f) {
    const names = f.crew.map(c => c.name).join(', ') || '—';
    const art = f.is_foreign ? 'Fremdboot' : (f.is_private ? 'privat' : 'Vereinsboot');
    return `
      <div style="display:flex;gap:12px;align-items:flex-start">
        <div class="avatar${f.crew[0]?.is_guest ? ' guest' : ''}">${initials(f.crew[0]?.name)}</div>
        <div style="flex:1;min-width:0">
          <div style="font-weight:700;font-size:.92rem">${esc(names)} ${f.mine ? '<span class="tag tag-me">Du</span>' : ''}</div>
          <div style="font-size:.8rem;color:var(--ink3)">${esc(f.boat)} · ${[f.boat_type, f.is_club_boat ? '' : art].filter(Boolean).map(esc).join(' · ') || 'Vereinsboot'}</div>
        </div>
        <div style="text-align:right;flex-shrink:0">
          <div style="font-weight:700;font-size:.9rem">${dauerSeit(f.since_ts)}</div>
          <div style="font-size:.74rem;color:var(--ink3)">seit ${esc(f.since)}</div>
        </div>
      </div>`;
  }
  const streckeZeile = f => (f.route_label || f.planned_end) ? `
    <div style="font-size:.82rem;color:var(--ink2);margin-top:8px">⚑ ${esc(f.route_label || 'Strecke offen')}${f.planned_end ? ` · <span class="${f.is_overdue ? 'overdue' : ''}">zurück ca. ${esc(f.planned_end)}${f.is_overdue ? ' (überfällig)' : ''}</span>` : ''}</div>` : '';

  function soloKarte(e, i) {
    const f = e.fahrt;
    return `
      <div class="card" style="margin-bottom:10px">
        ${bootZeile(f)}
        ${streckeZeile(f)}
        ${f.can_end ? `<button class="btn btn-ghost btn-full btn-sm" data-end="${f.trip_id}" style="margin-top:10px">Fahrt beenden</button>` : ''}
        ${f.can_join ? `<button class="btn btn-ghost btn-full btn-sm" data-join="${i}" style="margin-top:10px">👥 Anschließen</button>` : ''}
      </div>`;
  }

  function gruppenKarte(g, i) {
    const meine = g.fahrten.find(f => f.mine);
    return `
      <div class="card" style="margin-bottom:10px;border:2px solid var(--current)">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:10px">
          <span style="font-size:1.2rem">👥</span>
          <div style="flex:1;min-width:0">
            <div style="font-weight:700">${esc(g.name)}</div>
            <div style="font-size:.78rem;color:var(--ink3)">${g.fahrten.length} ${g.fahrten.length === 1 ? 'Boot' : 'Boote'} · gemeinsam seit ${esc(g.since)}${g.route_label && g.route_label !== g.name ? ' · ⚑ ' + esc(g.route_label) : ''}</div>
          </div>
        </div>
        ${g.fahrten.map(f => `<div style="padding:8px 0;border-top:1px solid var(--line)">${bootZeile(f)}</div>`).join('')}
        ${meine ? `<button class="btn btn-river btn-full btn-sm" data-end="${meine.trip_id}" style="margin-top:10px">Beenden …</button>` : ''}
        ${g.can_join ? `<button class="btn btn-go btn-full btn-sm" data-join="${i}" style="margin-top:10px">👥 Anschließen</button>` : ''}
      </div>`;
  }

  async function loadBoote() {
    try {
      const data = await get('/proxy/fahrtenbuch.php?resource=boote');
      const raw = Array.isArray(data) ? data : (data.boats ?? []);
      // Server liefert nur eigene Boote (is_own) + Vereinsboote — eigene zuerst
      allBoote = raw
        .filter(b => (b.type_full ?? '') !== 'Anhänger')
        .filter(b => b.is_own || b.is_club_boat)
        .sort((a, b) => (+!!b.is_own - +!!a.is_own)
          || ((+a.seats || 0) - (+b.seats || 0)) || (a.name ?? '').localeCompare(b.name ?? '', 'de'));
      const verein = allBoote.filter(b => !b.is_own);
      const frei = verein.filter(b => b.status === 'available').length;
      const countEl = document.getElementById('boote-count');
      if (countEl) countEl.textContent = `${frei} von ${verein.length} frei`;
      renderList();
    } catch {
      const el = document.getElementById('boote-list');
      if (el) el.innerHTML = `<div style="color:var(--warn)">Fehler beim Laden.</div>`;
    }
  }

  async function loadWasser() {
    try {
      const d = await get('/api/fahrt/auf_dem_wasser.php');
      fahrten = d.fahrten || [];
    } catch { fahrten = []; }
    renderWasser();
  }

  await Promise.all([loadBoote(), loadWasser(), loadMeineReservierungen()]);
}

/** all.php-Boot → Felder, die das (ältere) Reservierungs-Modal erwartet */
function asLegacyBoat(b) {
  return { ...b, boat_name: b.name, boat_type: b.type_full };
}

/** Fahrt aus einer Reservierung starten: ab 60 min vor Beginn bis zum Ende */
function startbar(r) {
  const start = r.start_iso ? new Date(r.start_iso.replace(' ', 'T')).getTime() : NaN;
  const ende  = r.end_iso   ? new Date(r.end_iso.replace(' ', 'T')).getTime()   : NaN;
  const now = Date.now();
  return !isNaN(start) && !isNaN(ende) && now >= start - 60 * 60000 && now < ende;
}

async function loadMeineReservierungen() {
  const el = document.getElementById('meine-reservierungen');
  if (!el) return;
  try {
    const data = await get('/proxy/fahrtenbuch.php?resource=reservierungen');
    const all  = data?.reservations ?? (Array.isArray(data) ? data : []);
    const mine = all.filter(r => r.is_mine);   // Server markiert per Fahrtenbuch-member_id
    if (!mine.length) { el.innerHTML = ''; return; }

    el.innerHTML = `
      <div class="card" style="margin-bottom:14px;background:var(--foam);border:none">
        <div style="font-weight:600;font-size:.9rem;margin-bottom:8px">Meine Reservierungen</div>
        ${mine.map(r => `
          <div style="display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-top:1px solid var(--line)">
            <div style="flex:1;min-width:0">
              <div style="font-weight:600;font-size:.88rem">${escape(r.boat_name)}</div>
              <div style="font-size:.78rem;color:var(--ink3)">${r.start_datetime} – ${r.end_datetime}</div>
              ${r.reason ? `<div style="font-size:.75rem;color:var(--ink3);font-style:italic">${escape(r.reason)}</div>` : ''}
            </div>
            ${startbar(r) ? `<button class="btn btn-go btn-sm start-res-btn" data-boat-id="${r.boat_id}" style="margin-right:6px">▶ Fahrt starten</button>` : ''}
            <button class="btn btn-ghost btn-sm cancel-res-btn" data-res-id="${r.id}" title="Stornieren"
              style="color:var(--warn);font-size:.8rem">✕</button>
          </div>
        `).join('')}
      </div>
    `;

    el.querySelectorAll('.start-res-btn').forEach(btn => btn.addEventListener('click', () => {
      // Wizard mit dem reservierten Boot vorbelegen (eigene Reservierung erlaubt Status "reserviert")
      try { sessionStorage.setItem('kh_wizard_prefill', JSON.stringify({ boat_kind: 'club', boat_id: +btn.dataset.boatId, reservation: true })); } catch {}
      location.hash = '#/fahrt-starten';
    }));

    el.querySelectorAll('.cancel-res-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const ok = await confirmDialog({ title: 'Reservierung stornieren?', confirmLabel: 'Ja, stornieren' });
        if (!ok) return;
        btn.disabled = true;
        try {
          await post('/proxy/fahrtenbuch.php?resource=reservierung_cancel',
            { reservation_id: parseInt(btn.dataset.resId, 10) });
          toast('Reservierung storniert', 'success');
          await loadMeineReservierungen();
        } catch (err) {
          toast(err.message ?? 'Fehler', 'error');
          btn.disabled = false;
        }
      });
    });
  } catch (err) {
    el.innerHTML = '';
  }
}

function escape(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function bootBildSrc(boat) {
  const raw = boat.boat_image || boat.image || boat.picture || boat.foto || null;
  if (!raw) return null;
  const s = String(raw).trim();
  if (!s) return null;
  // Absolute URL durchreichen, sonst über Fahrtenbuch-Proxy auflösen
  if (/^https?:\/\//i.test(s)) return s;
  const base = (window.KH_CONFIG?.fahrtenbuchUrl || '').replace(/\/$/, '');
  if (base) return base + '/' + s.replace(/^\//, '');
  return s;
}

function parseBoatDetails(d) {
  if (!d) return null;
  if (typeof d === 'object') return d;
  try { return JSON.parse(d); } catch { return null; }
}

function formatDetailKey(k) {
  // snake_case → "Snake Case"
  return String(k).replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
}
function formatDetailVal(v) {
  if (v === null || v === undefined || v === '') return '–';
  if (typeof v === 'boolean') return v ? 'Ja' : 'Nein';
  if (Array.isArray(v)) return v.join(', ');
  if (typeof v === 'object') return JSON.stringify(v);
  return String(v);
}

// Lokales Datum (YYYY-MM-DD) — toISOString() liefert UTC und ist nachts um einen Tag versetzt
const pad2 = n => String(n).padStart(2, '0');
export const ymdLocal = d => `${d.getFullYear()}-${pad2(d.getMonth() + 1)}-${pad2(d.getDate())}`;
const hmLocal = d => `${pad2(d.getHours())}:${pad2(d.getMinutes())}`;

export function openReservierungModal(boat) {
  const today = ymdLocal(new Date());
  // 14-Tage-Limit: max-Datum = heute + 14 (gleiche Regel wie Proxy und Fahrtenbuch)
  const max = new Date(); max.setDate(max.getDate() + 14);
  const maxDate = ymdLocal(max);
  // Start auf die nächste Viertelstunde aufrunden (setMinutes(60) rollt die Stunde weiter)
  const startD = new Date(); startD.setMinutes(Math.ceil(startD.getMinutes() / 15) * 15, 0, 0);
  const startDate = ymdLocal(startD);
  const startTime = hmLocal(startD);
  const overlay = document.createElement('div');
  overlay.id = 'res-modal';
  overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:1000;display:flex;align-items:flex-end;justify-content:center';
  // Boot-Foto: Pfad ermitteln (boat_image kann verschiedene Felder haben)
  const bildSrc = bootBildSrc(boat);
  // Boot-Details: kann String (JSON) oder Object sein
  const details = parseBoatDetails(boat.boat_details);

  overlay.innerHTML = `
    <div style="background:#fff;width:100%;max-width:520px;border-radius:16px 16px 0 0;padding:18px;max-height:90vh;overflow-y:auto" id="res-sheet">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;margin-bottom:14px;gap:12px">
        <div style="flex:1;min-width:0">
          <div style="font-family:var(--font-display);font-weight:700;font-size:1.15rem">${escape(boat.boat_name)}</div>
          <div style="font-size:.8rem;color:var(--ink3)">${escape(boat.boat_type ?? '')} · ${plaetze(boat.seats)}</div>
        </div>
        <button id="res-close" style="background:none;border:none;font-size:1.4rem;cursor:pointer;color:var(--ink3)">✕</button>
      </div>

      ${bildSrc ? `
        <img src="${escape(bildSrc)}"
             data-lightbox="${escape(bildSrc)}"
             style="width:100%;max-height:200px;object-fit:cover;border-radius:12px;margin-bottom:10px;cursor:zoom-in"
             onerror="this.style.display='none'">
      ` : ''}

      ${details && Object.keys(details).length ? `
        <details style="margin-bottom:14px;border:1px solid var(--line);border-radius:8px;background:var(--foam)">
          <summary style="padding:10px 12px;cursor:pointer;font-weight:600;font-size:.9rem">Steckbrief</summary>
          <div style="padding:0 12px 12px 12px">
            <table style="width:100%;font-size:.85rem">
              <tbody>
                ${Object.entries(details).map(([k, v]) => `
                  <tr>
                    <td style="padding:4px 8px 4px 0;color:var(--ink3);vertical-align:top;width:42%">${escape(formatDetailKey(k))}</td>
                    <td style="padding:4px 0">${escape(formatDetailVal(v))}</td>
                  </tr>
                `).join('')}
              </tbody>
            </table>
          </div>
        </details>
      ` : ''}

      <form id="res-form" style="display:flex;flex-direction:column;gap:12px">
        <input type="hidden" name="boat" value="${boat.id}">

        <div class="chip-scroll" id="res-quick" style="margin:0 -2px">
          <button type="button" class="chip" data-quick="now">Jetzt 2h</button>
          <button type="button" class="chip" data-quick="evening">Heute Abend</button>
          <button type="button" class="chip" data-quick="tomorrow_am">Morgen früh</button>
          <button type="button" class="chip" data-quick="tomorrow_pm">Morgen 14h</button>
          <button type="button" class="chip" data-quick="weekend">Wochenende</button>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div>
            <label class="form-label">Datum (Start)</label>
            <input type="date" name="start_date" value="${startDate}" min="${today}" max="${maxDate}" required class="form-input">
          </div>
          <div>
            <label class="form-label">Uhrzeit (Start)</label>
            <input type="time" name="start_time" value="${startTime}" required class="form-input" step="900">
          </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div>
            <label class="form-label">Datum (Ende)</label>
            <input type="date" name="end_date" value="${startDate}" min="${today}" max="${maxDate}" required class="form-input">
          </div>
          <div>
            <label class="form-label">Uhrzeit (Ende)</label>
            <input type="time" name="end_time" value="" required class="form-input" step="900">
          </div>
        </div>

        <div>
          <label class="form-label">Grund / Tour</label>
          <input type="text" name="reason" required class="form-input" placeholder="z.B. Training, Bodensee-Tour, Wandern">
        </div>

        <div>
          <label class="form-label">Telefon (optional, für Rückfragen)</label>
          <input type="tel" name="phone" class="form-input" placeholder="+49 …">
        </div>

        <div style="font-size:.78rem;color:var(--ink3)">
          Reservierungen sind bis maximal 14 Tage im Voraus möglich.
        </div>

        <button type="submit" id="res-submit" class="btn btn-river btn-full" style="margin-top:6px">Jetzt reservieren</button>
      </form>
    </div>
  `;
  document.body.appendChild(overlay);

  const close = () => overlay.remove();
  overlay.querySelector('#res-close').addEventListener('click', close);
  overlay.addEventListener('click', e => { if (e.target === overlay) close(); });

  // End-Datum/Zeit auto: 2h später
  const startDateIn = overlay.querySelector('input[name="start_date"]');
  const startTimeIn = overlay.querySelector('input[name="start_time"]');
  const endDateIn   = overlay.querySelector('input[name="end_date"]');
  const endTimeIn   = overlay.querySelector('input[name="end_time"]');
  const startDT = () => new Date(`${startDateIn.value}T${startTimeIn.value || '12:00'}`);
  const endDT   = () => new Date(`${endDateIn.value}T${endTimeIn.value || '00:00'}`);
  // Ende = Start + 2h — setzt Datum UND Zeit, damit 23:00 → 01:00 am Folgetag landet
  const setEndDefault = () => {
    const s = startDT();
    if (isNaN(s)) return;
    const end = new Date(s.getTime() + 2 * 3600 * 1000);
    endDateIn.value = ymdLocal(end);
    endTimeIn.value = hmLocal(end);
  };
  setEndDefault();
  startTimeIn.addEventListener('change', setEndDefault);
  startDateIn.addEventListener('change', setEndDefault);

  // Quick-Filter-Chips
  const ymd = ymdLocal;
  const hm  = hmLocal;
  const setSlot = (sd, st, ed, et) => {
    startDateIn.value = ymd(sd); startTimeIn.value = hm(st);
    endDateIn.value = ymd(ed); endTimeIn.value = hm(et);
  };
  overlay.querySelectorAll('#res-quick .chip').forEach(chip => {
    chip.addEventListener('click', () => {
      overlay.querySelectorAll('#res-quick .chip').forEach(c => c.classList.remove('active'));
      chip.classList.add('active');
      const now = new Date();
      const startD = new Date(now); const endD = new Date(now);
      const startT = new Date(now); const endT = new Date(now);
      switch (chip.dataset.quick) {
        case 'now': {
          // auf nächste Viertelstunde aufrunden, +2h
          startT.setMinutes(Math.ceil(startT.getMinutes()/15)*15, 0, 0);
          endT.setTime(startT.getTime() + 2*3600*1000);
          setSlot(startT, startT, endT, endT); break;
        }
        case 'evening': {
          startT.setHours(18, 0, 0, 0); endT.setHours(20, 0, 0, 0);
          setSlot(startT, startT, endT, endT); break;
        }
        case 'tomorrow_am': {
          startT.setDate(startT.getDate()+1); startT.setHours(9, 0, 0, 0);
          endT.setDate(endT.getDate()+1); endT.setHours(11, 0, 0, 0);
          setSlot(startT, startT, endT, endT); break;
        }
        case 'tomorrow_pm': {
          startT.setDate(startT.getDate()+1); startT.setHours(14, 0, 0, 0);
          endT.setDate(endT.getDate()+1); endT.setHours(16, 0, 0, 0);
          setSlot(startT, startT, endT, endT); break;
        }
        case 'weekend': {
          // Nächsten Samstag finden
          const dow = startT.getDay(); // 0=So .. 6=Sa
          const daysToSat = (6 - dow + 7) % 7 || 7;
          startT.setDate(startT.getDate() + daysToSat);
          startT.setHours(10, 0, 0, 0);
          endT.setTime(startT.getTime()); endT.setHours(13, 0, 0, 0);
          setSlot(startT, startT, endT, endT); break;
        }
      }
    });
  });

  overlay.querySelector('#res-form').addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    const body = Object.fromEntries(fd);
    if (!(endDT() > startDT())) { toast('Das Ende muss nach dem Beginn liegen', 'error'); return; }
    const btn = overlay.querySelector('#res-submit');
    btn.disabled = true;
    btn.textContent = 'Reserviere…';
    try {
      await post('/proxy/fahrtenbuch.php?resource=reservierung', body);
      toast('Reservierung erstellt', 'success');
      close();
      // "Meine Reservierungen" neu laden, ohne Page-Reload
      await loadMeineReservierungen();
    } catch (err) {
      toast(err.message ?? 'Fehler', 'error');
      btn.disabled = false;
      btn.textContent = 'Jetzt reservieren';
    }
  });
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
