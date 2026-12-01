/**
 * Wizard "Fahrt starten" (Mockup E/F) — Vollbild.
 * Schritte: Bootsart → Boot → Bootsinfo (nicht bei Fremdboot) → Mannschaft → Strecke → Prüfen → "Gute Fahrt!"
 * Daten: /api/fahrt/start_daten.php · Start: /api/fahrt/starten.php
 * Anschließen (Prefill join): ohne Strecken-Schritt — Startzeit und Strecke kommen von der Ausfahrt.
 */
import { get, post } from '../api.js';
import { navigate } from '../router.js';
import { toast } from '../components/toast.js';
import { esc, initials, plaetze } from '../components/sheet.js';
import { stabBar } from '../components/boot-detail-sheet.js';

const STEP_NAMES = { art: 'Bootsart', boot: 'Boot', info: 'Bootsinfo', crew: 'Mannschaft', strecke: 'Strecke', pruefen: 'Prüfen' };
const FAHRTARTEN = [
  ['Normal', 'Normal'], ['Wanderfahrt', 'Wanderfahrt'], ['Trainingslager', 'Trainingslager'],
  ['Regatta', 'Rennveranstaltung'], ['Schulung', 'Schulung'],
];
const RUECKKEHR = [['open', 'Offen'], ['1h', '1 h'], ['2h', '2 h'], ['3h', '3 h'], ['evening', 'Abends']];
const FREMD_TYPEN = ['Kajak', 'Seekajak', 'Canadier', 'SUP', 'Sonstiges'];

export async function render(container) {
  const header = document.getElementById('screen-header');
  if (header) header.style.display = 'none';
  const nav = document.getElementById('bottom-nav');
  if (nav) nav.style.display = 'none';

  container.innerHTML = `<div class="wiz"><div class="wiz-body" style="display:flex;align-items:center;justify-content:center;color:var(--ink3)">Lädt…</div></div>`;

  let D;
  try {
    D = await get('/api/fahrt/start_daten.php');
  } catch (err) {
    container.innerHTML = `<div class="wiz"><div class="wiz-body">
      <div class="wiz-h">Fahrt starten</div>
      <p class="wiz-p" style="color:var(--warn)">${esc(err.message || 'Daten konnten nicht geladen werden.')}</p>
      <button class="btn btn-ghost" id="wz-x">Zurück</button></div></div>`;
    container.querySelector('#wz-x').addEventListener('click', leave);
    return;
  }

  const S = {
    step: 'art',
    kind: null,             // club | own | foreign
    boat: null,             // Boot-Objekt (club/own)
    foreign: { name: '', type: '', seats: 1 },
    foreignHits: [],        // Treffer der Bestandssuche im Fremdboot-Schritt
    self: true,             // "Ich fahre selbst"
    crew: [],               // [{member_id|null, name, guest}]
    search: '', seatFilter: 'alle',
    routeId: null, routeText: '',
    sessionType: 'Normal', eventName: '',
    ret: 'open',
    trackerId: null,
    join: null,             // {group_id|trip_id, label, crew, since, route_label} — einer Ausfahrt anschließen
  };
  const me = { member_id: D.me.id, name: D.me.name, guest: false };
  const onWater = new Set(D.members_on_water || []);

  // Vorbelegung aus Boot-Detail ("Fahrt starten" bei einem Boot)
  try {
    const pre = JSON.parse(sessionStorage.getItem('kh_wizard_prefill') || 'null');
    sessionStorage.removeItem('kh_wizard_prefill');
    if (pre?.join && (pre.join.group_id || pre.join.trip_id)) S.join = pre.join;
    if (pre?.boat_id) {
      const list = pre.boat_kind === 'own' ? D.own_boats : D.boats;
      const b = list.find(x => x.id === +pre.boat_id);
      // Aus eigener Reservierung gestartet: Boot steht dann auf "reserviert" — trotzdem erlaubt
      const frei = b && (b.status === 'available' || (pre.reservation && b.status === 'reserved'));
      if (frei) { S.kind = pre.boat_kind; S.boat = b; S.step = 'info'; }
    }
  } catch { /* sessionStorage nicht verfügbar */ }

  // Fremdboot: entweder aus dem Bestand gewaehlt (S.boat) oder frei eingetragen (S.foreign)
  const seats = () => S.kind === 'foreign' && !S.boat ? S.foreign.seats : (S.boat?.seats || 1);
  const boatName = () => S.kind === 'foreign' && !S.boat ? S.foreign.name.trim() : (S.boat?.name || '');
  const steps = () => (S.kind === 'foreign' ? ['art', 'boot', 'crew', 'strecke', 'pruefen'] : ['art', 'boot', 'info', 'crew', 'strecke', 'pruefen'])
    .filter(s => !(S.join && s === 'strecke'));
  const isTour = () => ['Wanderfahrt', 'Trainingslager', 'Regatta'].includes(S.sessionType);

  function syncCrew() {
    if (S.self) {
      S.crew = S.crew.filter(c => c.member_id !== me.member_id);
      S.crew.unshift({ ...me });
    }
    S.crew = S.crew.slice(0, seats());
  }

  function valid() {
    switch (S.step) {
      case 'art':  return !!S.kind;
      case 'boot': return S.kind === 'foreign' ? (!!S.boat || S.foreign.name.trim().length > 1) : !!S.boat;
      case 'info': return true;
      case 'crew': return S.crew.length > 0 && !!S.crew[0]?.name;
      case 'strecke': return !isTour() || S.eventName.trim().length > 1;
      default: return true;
    }
  }

  function go(step) { S.step = step; draw(); container.querySelector('.wiz-body')?.scrollTo(0, 0); }
  function next() {
    if (!valid()) return;
    const st = steps(); const i = st.indexOf(S.step);
    if (S.step === 'pruefen') return submit();
    if (st[i + 1] === 'crew') syncCrew();
    go(st[i + 1]);
  }
  function back() {
    const st = steps(); const i = st.indexOf(S.step);
    if (i <= 0) return leave();
    go(st[i - 1]);
  }

  // ── Rendering ─────────────────────────────────────────────────
  function draw() {
    const st = steps(); const idx = st.indexOf(S.step);
    container.innerHTML = `
      <div class="wiz">
        <div class="wiz-head">
          <div class="wiz-top">
            <button class="btn-icon" id="wz-x" aria-label="Schließen">✕</button>
            <span class="wiz-title">${S.join ? 'Fahrt anschließen' : 'Fahrt starten'}</span>
            <span class="wiz-count">Schritt ${idx + 1} von ${st.length}</span>
          </div>
          <div class="wiz-progress">${st.map((_, i) => `<i class="${i <= idx ? 'on' : ''}"></i>`).join('')}</div>
          <div class="wiz-step">${STEP_NAMES[S.step]}</div>
        </div>
        <div class="wiz-body">${body()}</div>
        <div class="wiz-foot">
          ${idx > 0 ? `<button class="btn btn-ghost" id="wz-back">Zurück</button>` : ''}
          <button class="btn ${S.step === 'pruefen' ? 'btn-go' : 'btn-river'} btn-next" id="wz-next" ${valid() ? '' : 'disabled'}>
            ${S.step === 'pruefen' ? (S.join ? '▶ Anschließen' : '▶ Fahrt starten') : 'Weiter'}
          </button>
        </div>
      </div>`;
    container.querySelector('#wz-x').addEventListener('click', leave);
    container.querySelector('#wz-back')?.addEventListener('click', back);
    container.querySelector('#wz-next').addEventListener('click', next);
    bind();
  }
  const refreshNext = () => { const b = container.querySelector('#wz-next'); if (b) b.disabled = !valid(); };

  function body() {
    switch (S.step) {
      case 'art': return `
        ${joinBox()}
        <div class="wiz-h">Mit welchem Boot fährst du?</div><p class="wiz-p">&nbsp;</p>
        ${choice('club', '🛶', 'Vereinsboot', 'Aus dem Bootshaus – für alle Mitglieder')}
        ${choice('own', '🏠', 'Eigenes Boot', D.own_boats.length ? 'Eines deiner Privatboote aus dem Profil' : 'Kein Privatboot im Fahrtenbuch hinterlegt', !D.own_boats.length)}
        ${choice('foreign', '🤝', 'Fremdboot', 'Geliehen oder von Gästen')}`;
      case 'boot': return S.kind === 'foreign' ? fremdBoot() : bootListe();
      case 'info': return bootInfo();
      case 'crew': return crewStep();
      case 'strecke': return streckeStep();
      case 'pruefen': return pruefenStep();
    }
    return '';
  }

  function joinBox() {
    if (!S.join) return '';
    return `<div class="status-box ok" style="display:block;margin-bottom:16px">
      <div style="font-weight:700">👥 Du schließt dich an: ${esc(S.join.label)}</div>
      <div style="font-size:.82rem;margin-top:4px">${esc(S.join.crew || '')}${S.join.since ? ' · seit ' + esc(S.join.since) : ''}${S.join.route_label ? ' · ⚑ ' + esc(S.join.route_label) : ''}</div>
    </div>`;
  }

  function choice(kind, ico, t, s, disabled) {
    return `<button class="choice${S.kind === kind ? ' active' : ''}" data-kind="${kind}" ${disabled ? 'disabled style="opacity:.5"' : ''}>
      <span class="ico">${ico}</span><span><span class="t" style="display:block">${t}</span><span class="s">${s}</span></span><span class="chk">✓</span></button>`;
  }

  function bootListe() {
    const list = S.kind === 'own' ? D.own_boats : D.boats;
    const q = S.search.trim().toLowerCase();
    const seatOk = b => S.seatFilter === 'alle' || (S.seatFilter === '5+' ? b.seats >= 5 : S.seatFilter === '3-4' ? (b.seats === 3 || b.seats === 4) : b.seats === +S.seatFilter);
    const shown = list.filter(b => b.status !== 'damaged')
      .filter(b => !q || `${b.name} ${b.type}`.toLowerCase().includes(q))
      .filter(seatOk)
      .sort((a, b) => (a.status !== 'available') - (b.status !== 'available') || a.seats - b.seats || a.name.localeCompare(b.name, 'de'));
    const lockedCount = list.filter(b => b.status === 'damaged').length;
    return `
      <div class="wiz-h">${S.kind === 'own' ? 'Welches deiner Boote?' : 'Welches Vereinsboot?'}</div><p class="wiz-p">Nur fahrbereite Boote werden angezeigt.</p>
      <input class="form-input" id="wz-search" placeholder="Boot suchen …" value="${esc(S.search)}" style="margin-bottom:10px">
      ${S.kind === 'club' ? `<div class="pill-row" style="margin-bottom:12px">
        ${['alle', '1', '2', '3-4', '5+'].map(v => `<button class="pill${S.seatFilter === v ? ' active' : ''}" data-seat="${v}">${v === 'alle' ? 'Alle' : v === '3-4' ? '3–4' : v}</button>`).join('')}
      </div>` : ''}
      <div id="wz-boats">${shown.map(b => {
        const free = b.status === 'available';
        return `<button class="row-card${free ? '' : ' dim'}${S.boat?.id === b.id ? ' active' : ''}" data-boat="${b.id}" ${free ? '' : 'disabled'}
                  style="${S.boat?.id === b.id ? 'border:2px solid var(--current)' : ''}">
          <span class="seat-tile">${b.seats}</span>
          <span class="main"><span class="t" style="display:block">${esc(b.name)}</span>
            <span class="s">${esc(b.type || '')}${b.stability ? ' · Stabilität: ' + ({ 1: 'Sehr kippelig', 2: 'Kippelig', 3: 'Mittel', 4: 'Stabil', 5: 'Sehr stabil' })[b.stability] : ''}</span></span>
          ${free ? (b.damage_reported ? '<span class="tag tag-dmg">Schaden gemeldet</span>' : '') : `<span class="tag tag-busy">${b.status === 'onWater' ? 'Belegt' : 'Reserviert'}</span>`}
        </button>`;
      }).join('') || '<div style="color:var(--ink3);padding:16px 0;text-align:center">Kein freies Boot passt zu deinem Filter.</div>'}</div>
      ${lockedCount ? `<div style="font-size:.78rem;color:var(--ink3);margin-top:8px">🔒 ${lockedCount} ${lockedCount === 1 ? 'Boot ist' : 'Boote sind'} wegen Schäden gesperrt und ${lockedCount === 1 ? 'wird' : 'werden'} hier nicht angezeigt.</div>` : ''}`;
  }

  function fremdBoot() {
    if (S.boat) {
      const b = S.boat;
      return `
        <div class="wiz-h">Welches Boot?</div><p class="wiz-p">Aus unserem Bestand gewählt.</p>
        <div class="row-card" style="border:2px solid var(--current)">
          <span class="seat-tile">${b.seats}</span>
          <span class="main"><span class="t" style="display:block">${esc(b.name)}</span>
            <span class="s">${esc(b.type || '')} · ${plaetze(b.seats)}</span></span>
          ${b.damage_reported ? '<span class="tag tag-dmg">Schaden gemeldet</span>' : ''}
        </div>
        <button class="btn btn-ghost btn-sm" id="wz-fclear" style="margin-top:10px">Anderes Boot / frei eintragen</button>`;
    }
    return `
      <div class="wiz-h">Welches Boot?</div><p class="wiz-p">Namen eingeben – wir suchen zuerst in unserem Bootsbestand. Nicht dabei? Dann einfach frei eintragen.</p>
      <div class="form-group" style="margin-bottom:8px">
        <label class="form-label" for="wz-fname">Bootsname *</label>
        <input class="form-input" id="wz-fname" value="${esc(S.foreign.name)}" placeholder="Prijon Seayak (geliehen von Max)" autocomplete="off">
      </div>
      <div id="wz-fhits" style="margin-bottom:14px">${fremdTreffer()}</div>
      <div class="section-label" style="margin-bottom:8px">Bootstyp (optional)</div>
      <div class="pill-row" style="margin-bottom:16px">${FREMD_TYPEN.map(t => `<button class="pill${S.foreign.type === t ? ' active' : ''}" data-ftype="${t}">${t}</button>`).join('')}</div>
      <div class="section-label" style="margin-bottom:8px">Sitzplätze</div>
      <div class="stepper" style="max-width:200px">
        <button data-fseat="-1">−</button><input class="form-input" value="${S.foreign.seats}" readonly><button data-fseat="1">+</button>
      </div>
      <div style="font-size:.78rem;color:var(--ink3);margin-top:6px">bestimmt, wie viele Personen du eintragen kannst</div>`;
  }

  function fremdTreffer() {
    if (!S.foreignHits.length) return '';
    return `<div class="section-label" style="margin:4px 0 6px">In unserem Bestand gefunden</div>` +
      S.foreignHits.map(b => {
        const free = b.status === 'available';
        const label = b.status === 'damaged' ? 'Gesperrt' : b.status === 'onWater' ? 'Belegt' : b.status === 'reserved' ? 'Reserviert' : '';
        return `<button class="row-card${free ? '' : ' dim'}" data-fhit="${b.id}" ${free ? '' : 'disabled'} style="margin-bottom:6px">
          <span class="seat-tile">${b.seats}</span>
          <span class="main"><span class="t" style="display:block">${esc(b.name)}</span>
            <span class="s">${esc(b.type || '')}${b.is_club_boat ? ' · Vereinsboot' : ''}</span></span>
          ${free ? '' : `<span class="tag tag-busy">${label}</span>`}
        </button>`;
      }).join('');
  }

  // Bestandssuche (debounced) — fuellt nur die Trefferliste, kein Neuzeichnen des Eingabefelds
  let suchTimer = null, suchNr = 0;
  function sucheFremdboot(q) {
    clearTimeout(suchTimer);
    if (q.trim().length < 2) { S.foreignHits = []; zeigeTreffer(); return; }
    suchTimer = setTimeout(async () => {
      const nr = ++suchNr;
      try {
        const r = await get('/api/fahrt/boot_suche.php?q=' + encodeURIComponent(q.trim()));
        if (nr !== suchNr) return;
        S.foreignHits = r.boats || [];
      } catch { S.foreignHits = []; }
      zeigeTreffer();
    }, 250);
  }
  function zeigeTreffer() {
    const el = container.querySelector('#wz-fhits');
    if (!el) return;
    el.innerHTML = fremdTreffer();
    el.querySelectorAll('[data-fhit]').forEach(btn => btn.addEventListener('click', () => waehleTreffer(+btn.dataset.fhit)));
  }
  function waehleTreffer(id) {
    const hit = S.foreignHits.find(b => b.id === id);
    if (!hit || hit.status !== 'available') return;
    // Vereins-/eigenes Boot → regulaere Bootsart (gleiche Regeln wie in der Liste)
    const club = D.boats.find(b => b.id === id);
    const own  = D.own_boats.find(b => b.id === id);
    if (club || own) {
      S.kind = club ? 'club' : 'own';
      S.boat = club || own;
      S.foreignHits = [];
      return go('info');
    }
    S.boat = hit;
    S.foreignHits = [];
    next();
  }

  function bootInfo() {
    const b = S.boat;
    return `
      <div class="wiz-h">Kurz zum Boot</div><p class="wiz-p">Passt das Boot zu dir und den Bedingungen heute?</p>
      <div class="card" style="margin-bottom:12px">
        <div style="font-size:.66rem;font-weight:700;letter-spacing:.1em;color:var(--current)">${S.kind === 'own' ? 'EIGENES BOOT' : 'VEREINSBOOT'}</div>
        <div style="font-family:var(--font-display);font-weight:800;font-size:1.2rem;margin-top:2px">${esc(b.name)}</div>
      </div>
      <div class="info-tiles">
        <div class="info-tile"><div class="k">Bootsklasse</div><div class="v">${esc(b.type || '–')}</div></div>
        <div class="info-tile"><div class="k">Sitzplätze</div><div class="v">${plaetze(b.seats)}</div></div>
        <div class="info-tile"><div class="k">Stabilität</div>${stabBar(b.stability)}</div>
        <div class="info-tile"><div class="k">Paddlergewicht</div><div class="v">${esc(b.paddler_weight || '–')}</div></div>
      </div>
      ${b.damage_reported ? `<div class="status-box dmg">⚠ <div>Für dieses Boot ist ein Schaden gemeldet – bitte vor dem Start kurz prüfen.</div></div>` : ''}
      ${(b.handling_notes || b.note_start) ? `<div class="hint-box"><strong>Hinweise zur Handhabung</strong>\n${esc([b.handling_notes, stripTags(b.note_start)].filter(Boolean).join('\n'))}</div>` : ''}`;
  }

  function crewStep() {
    const n = seats();
    const filled = S.crew.length;
    return `
      <div class="wiz-h">Wer sitzt im Boot?</div><p class="wiz-p">${esc(boatName())} hat ${plaetze(n)}.</p>
      <div class="card card-sm" style="display:flex;align-items:center;gap:10px;margin-bottom:12px">
        <strong style="flex:1;min-width:0">${esc(boatName())}</strong>
        <span style="display:flex;gap:3px">${Array.from({ length: n }, (_, i) => `<i style="width:12px;height:12px;border-radius:3px;background:${i < filled ? 'var(--current)' : 'var(--line)'}"></i>`).join('')}</span>
        <span style="font-size:.78rem;color:var(--ink3)">${filled}/${n} belegt</span>
      </div>
      <div class="segment" style="margin-bottom:12px">
        <button data-self="1" class="${S.self ? 'active' : ''}">Ich fahre selbst</button>
        <button data-self="0" class="${!S.self ? 'active' : ''}">Andere Person</button>
      </div>
      ${Array.from({ length: Math.min(n, filled + 1) }, (_, i) => slot(i, n)).join('')}
      ${filled >= n ? `<div style="font-size:.8rem;color:var(--ink3);text-align:center;padding:6px">Alle Sitzplätze sind belegt.</div>` : ''}`;
  }

  function slot(i, n) {
    const c = S.crew[i];
    const label = n === 1 ? 'Fahrer/in' : (i === 0 ? 'Platz 1 · Fahrer/in' : `Platz ${i + 1}`);
    if (c) {
      const isMe = c.member_id === me.member_id;
      return `<div class="slot"><div class="slot-label">${label}</div>
        <div style="display:flex;align-items:center;gap:10px">
          <span class="avatar${c.guest ? ' guest' : ''}">${initials(c.name)}</span>
          <span style="flex:1;min-width:0"><strong>${esc(c.name)}</strong><br><span style="font-size:.76rem;color:var(--ink3)">${isMe ? 'Du' : c.guest ? 'Gast' : 'Mitglied'}</span></span>
          ${isMe && S.self && i === 0 ? '' : `<button class="btn-icon" data-clear="${i}" aria-label="Entfernen">✕</button>`}
        </div></div>`;
    }
    return `<div class="slot"><div class="slot-label">${label}</div>
      <div class="ac-wrap">
        <input class="form-input" id="wz-ac" placeholder="Mitglied suchen oder Gast eintragen" autocomplete="off">
        <div class="ac-list" id="wz-ac-list" hidden></div>
      </div></div>`;
  }

  function streckeStep() {
    return `
      <div class="wiz-h">Wohin geht's?</div><p class="wiz-p">Hilft im Notfall und für die km-Statistik.</p>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label" for="wz-route">Strecke / Ziel (optional)</label>
        <input class="form-input" id="wz-route" value="${esc(S.routeText)}" placeholder="z.B. Zellerseerunde">
      </div>
      <div style="margin-bottom:16px">${(D.recent_routes.length ? D.recent_routes : D.routes.slice(0, 6)).map(r => {
        const id = r.route_id ?? r.id;
        const on = (id && S.routeId === id) || (!id && S.routeText === r.label);
        return `<button class="row-card" data-route="${esc(JSON.stringify({ id, label: r.label }))}" style="padding:10px 12px;${on ? 'border:2px solid var(--current)' : ''}">
          <span>📍</span><span class="main"><span class="t">${esc(r.label)}</span></span><span class="tag tag-free">ca. ${String(r.km).replace('.', ',')} km</span></button>`;
      }).join('')}</div>
      <div class="section-label" style="margin-bottom:8px">Fahrtart</div>
      <div class="pill-row" style="margin-bottom:12px">${FAHRTARTEN.map(([v, l]) => `<button class="pill${S.sessionType === v ? ' active' : ''}" data-stype="${v}">${l}</button>`).join('')}</div>
      ${isTour() ? `<div class="form-group" style="margin-bottom:14px">
        <label class="form-label" for="wz-event">Name der Veranstaltung *</label>
        <input class="form-input" id="wz-event" value="${esc(S.eventName)}" placeholder="z.B. Donautour 2026">
      </div>` : ''}
      ${!isTour() ? `<div class="section-label" style="margin-bottom:8px">Geplante Rückkehr</div>
      <div class="pill-row">${RUECKKEHR.map(([v, l]) => `<button class="pill${S.ret === v ? ' active' : ''}" data-ret="${v}">${l}</button>`).join('')}</div>
      <div style="font-size:.8rem;color:var(--ink3);margin-top:6px" id="wz-ret-hint">${retHint()}</div>` : ''}`;
  }

  function retHint() {
    const d = new Date();
    if (S.ret === 'open') return 'Ohne geplante Rückkehr';
    if (S.ret === 'evening') d.setHours(20, 0, 0, 0);
    else d.setTime(d.getTime() + parseInt(S.ret, 10) * 3600000);
    return `Rückkehr ca. ${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')} Uhr`;
  }

  function pruefenStep() {
    const typ = FAHRTARTEN.find(([v]) => v === S.sessionType)?.[1] || S.sessionType;
    const art = { club: 'Vereinsboot', own: 'Eigenes Boot', foreign: 'Fremdboot' }[S.kind];
    const bTyp = S.kind === 'foreign' && !S.boat ? S.foreign.type : S.boat?.type;
    const now = new Date();
    const tr = D.tracker;
    return `
      <div class="wiz-h">Alles korrekt?</div><p class="wiz-p">&nbsp;</p>
      <div class="status-box ok" style="font-weight:700">✓ Fahrt bereit zum Start</div>
      <div class="card">
        ${row('Boot', esc(boatName()), [art, bTyp, plaetze(seats())].filter(Boolean).join(' · '), 'boot')}
        ${row('Mannschaft', S.crew.map(c => esc(c.name) + (c.guest ? ' (Gast)' : '')).join(', '), `${S.crew.length} von ${plaetze(seats())}`, 'crew')}
        ${S.join
          ? row('Ausfahrt', '👥 ' + esc(S.join.label), [S.join.route_label ? '⚑ ' + esc(S.join.route_label) : '', S.join.since ? 'gemeinsamer Start ' + esc(S.join.since) + ' Uhr' : ''].filter(Boolean).join(' · '), null)
          : `${row('Strecke', esc(S.routeText || '—'), typ + (isTour() ? ' · ' + esc(S.eventName) : ''), 'strecke')}
        ${row('Start', `Jetzt · ${String(now.getHours()).padStart(2, '0')}:${String(now.getMinutes()).padStart(2, '0')} Uhr`, isTour() ? '' : retHint(), null)}`}
      </div>
      ${tr?.allowed && S.crew[0]?.member_id === me.member_id ? `
        <div class="section-label" style="margin:16px 0 8px">📍 GPS-Tracker</div>
        ${tr.trackers.length ? `<div class="pill-row">
          <button class="pill${!S.trackerId ? ' active' : ''}" data-tracker="">Kein Tracker</button>
          ${tr.trackers.map(t => `<button class="pill${S.trackerId === t.id ? ' active' : ''}" data-tracker="${t.id}">Tracker ${esc(t.nummer)}${t.battery_pct != null ? ' · ' + t.battery_pct + ' %' : ''}</button>`).join('')}
        </div>` : `<div style="font-size:.82rem;color:var(--ink3)">Kein Tracker verfügbar (alle in Benutzung, offline oder Akku zu niedrig).</div>`}` : ''}
      <div style="font-size:.8rem;color:var(--ink3);margin-top:14px;line-height:1.45">
        ${S.join
          ? 'Dein Boot erscheint in der Ausfahrt im Fahrtenbuch und unter „Auf dem Wasser“. Beim Beenden kann einer für die ganze Gruppe beenden.'
          : 'Mit dem Start erscheint die Fahrt im Fahrtenbuch und unter „Auf dem Wasser“. Bitte beende sie nach deiner Rückkehr.'}
      </div>`;
  }
  function row(k, v, sub, step) {
    return `<div class="review-row"><div style="min-width:0"><div class="k">${k}</div><div class="v">${v}</div>${sub ? `<div style="font-size:.78rem;color:var(--ink3)">${sub}</div>` : ''}</div>
      ${step ? `<button class="edit" data-goto="${step}">Ändern</button>` : ''}</div>`;
  }

  // ── Events ────────────────────────────────────────────────────
  function bind() {
    const $ = s => container.querySelector(s);
    const $$ = s => container.querySelectorAll(s);

    $$('[data-kind]').forEach(b => b.addEventListener('click', () => {
      if (b.disabled) return;
      if (S.kind !== b.dataset.kind) { S.kind = b.dataset.kind; S.boat = null; }
      draw();
      if (S.kind) setTimeout(next, 180);
    }));
    $$('[data-boat]').forEach(b => b.addEventListener('click', () => {
      const list = S.kind === 'own' ? D.own_boats : D.boats;
      S.boat = list.find(x => x.id === +b.dataset.boat);
      setTimeout(next, 120);
    }));
    $('#wz-search')?.addEventListener('input', e => {
      S.search = e.target.value;
      const pos = e.target.selectionStart;
      draw();
      const inp = $('#wz-search'); inp.focus(); inp.setSelectionRange(pos, pos);
    });
    $$('[data-seat]').forEach(b => b.addEventListener('click', () => { S.seatFilter = b.dataset.seat; draw(); }));

    $('#wz-fname')?.addEventListener('input', e => { S.foreign.name = e.target.value; refreshNext(); sucheFremdboot(e.target.value); });
    $$('[data-fhit]').forEach(btn => btn.addEventListener('click', () => waehleTreffer(+btn.dataset.fhit)));
    $('#wz-fclear')?.addEventListener('click', () => { S.boat = null; draw(); });
    $$('[data-ftype]').forEach(b => b.addEventListener('click', () => { S.foreign.type = S.foreign.type === b.dataset.ftype ? '' : b.dataset.ftype; draw(); }));
    $$('[data-fseat]').forEach(b => b.addEventListener('click', () => { S.foreign.seats = Math.max(1, Math.min(10, S.foreign.seats + (+b.dataset.fseat))); draw(); }));

    $$('[data-self]').forEach(b => b.addEventListener('click', () => {
      S.self = b.dataset.self === '1';
      if (!S.self) S.crew = S.crew.filter(c => c.member_id !== me.member_id);
      syncCrew(); draw();
    }));
    $$('[data-clear]').forEach(b => b.addEventListener('click', () => {
      const removed = S.crew.splice(+b.dataset.clear, 1)[0];
      if (removed?.member_id === me.member_id) S.self = false;
      draw();
    }));
    const ac = $('#wz-ac');
    if (ac) {
      const list = $('#wz-ac-list');
      ac.addEventListener('input', () => {
        const q = ac.value.trim().toLowerCase();
        if (q.length < 2) { list.hidden = true; return; }
        const taken = new Set(S.crew.map(c => c.member_id).filter(Boolean));
        const hits = D.members.filter(m => !taken.has(m.id) && m.name.toLowerCase().includes(q)).slice(0, 5);
        list.innerHTML = hits.map(m => {
          const busy = onWater.has(m.id);
          return `<button class="ac-item" data-mid="${m.id}" ${busy ? 'disabled' : ''}>${esc(m.name)}${busy ? ' · auf dem Wasser' : ''}</button>`;
        }).join('') + `<button class="ac-item guest" data-guest="1">„${esc(ac.value.trim())}“ als Gast eintragen</button>`;
        list.hidden = false;
        list.querySelectorAll('[data-mid]').forEach(it => it.addEventListener('click', () => {
          const m = D.members.find(x => x.id === +it.dataset.mid);
          S.crew.push({ member_id: m.id, name: m.name, guest: false });
          if (m.id === me.member_id) S.self = true;
          draw();
        }));
        list.querySelector('[data-guest]').addEventListener('click', () => {
          S.crew.push({ member_id: null, name: ac.value.trim(), guest: true });
          draw();
        });
      });
      if (S.crew.length > 0) ac.blur(); else ac.focus();
    }

    $('#wz-route')?.addEventListener('input', e => {
      S.routeText = e.target.value;
      const m = D.routes.find(r => r.label === S.routeText);
      S.routeId = m ? m.id : null;
    });
    $$('[data-route]').forEach(b => b.addEventListener('click', () => {
      const r = JSON.parse(b.dataset.route);
      const same = (r.id && S.routeId === r.id) || (!r.id && S.routeText === r.label);
      S.routeId = same ? null : r.id; S.routeText = same ? '' : r.label;
      draw();
    }));
    $$('[data-stype]').forEach(b => b.addEventListener('click', () => { S.sessionType = b.dataset.stype; draw(); }));
    $('#wz-event')?.addEventListener('input', e => { S.eventName = e.target.value; refreshNext(); });
    $$('[data-ret]').forEach(b => b.addEventListener('click', () => { S.ret = b.dataset.ret; draw(); }));
    $$('[data-tracker]').forEach(b => b.addEventListener('click', () => { S.trackerId = b.dataset.tracker ? +b.dataset.tracker : null; draw(); }));
    $$('[data-goto]').forEach(b => b.addEventListener('click', () => go(b.dataset.goto)));
  }

  // ── Start ─────────────────────────────────────────────────────
  async function submit() {
    const btn = container.querySelector('#wz-next');
    btn.disabled = true; btn.textContent = 'Starte…';
    try {
      const r = await post('/api/fahrt/starten.php', {
        boat_kind: S.kind,
        boat_id: S.boat?.id ?? null,
        foreign: S.kind === 'foreign' ? S.foreign : null,
        crew: S.crew.map(c => ({ member_id: c.member_id, name: c.name })),
        route_id: S.routeId,
        route_custom: S.routeId ? null : S.routeText.trim(),
        session_type: S.sessionType,
        event_name: S.eventName.trim(),
        planned_return: S.ret,
        tracker_id: S.trackerId,
        join: S.join ? { group_id: S.join.group_id || null, trip_id: S.join.trip_id || null } : null,
      });
      success(r);
    } catch (err) {
      toast(err.message ?? 'Fahrt konnte nicht gestartet werden', 'error', 5000);
      btn.disabled = false; btn.textContent = S.join ? '▶ Anschließen' : '▶ Fahrt starten';
    }
  }

  function success(r) {
    container.innerHTML = `
      <div class="success-screen">
        <div class="success-check">✓</div>
        <div style="font-family:var(--font-display);font-weight:800;font-size:1.8rem">Gute Fahrt!</div>
        <div style="opacity:.85;margin-top:8px">${esc(r.boat)} · ${esc((r.crew || []).join(', '))} · ${r.joined ? 'angeschlossen' : 'gestartet'} ${esc(r.started_at)} Uhr</div>
        ${r.joined && S.join ? `<div style="opacity:.85;margin-top:6px">👥 ${esc(S.join.label)}</div>` : ''}
        ${r.tracker_assigned ? `<div style="opacity:.85;margin-top:6px">📍 GPS-Tracker zugeordnet</div>` : ''}
        <div style="background:rgba(255,255,255,.12);border-radius:16px;padding:12px 16px;margin:24px 0;font-size:.88rem;max-width:340px">
          <strong>Fahrt nach Rückkehr beenden</strong><br>über die Startseite oder „Auf dem Wasser“
        </div>
        <button class="btn" id="wz-home" style="background:#fff;color:var(--river);min-width:220px">Zur Startseite</button>
      </div>`;
    container.querySelector('#wz-home').addEventListener('click', () => navigate('/home'));
  }

  draw();
}

function leave() {
  if (history.length > 1) history.back();
  else navigate('/home');
}

function stripTags(html) {
  if (!html) return '';
  // DOMParser führt keine Skripte aus und lädt keine Bilder (anders als innerHTML)
  const doc = new DOMParser().parseFromString(String(html), 'text/html');
  return (doc.body.textContent || '').trim();
}


