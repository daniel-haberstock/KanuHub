import { state } from '../app.js';
import { get, post, del } from '../api.js';
import { toast } from '../components/toast.js';
import { openDrawer } from '../components/drawer.js';

export async function render(container) {
  setupHeader('Termine');

  container.innerHTML = `
    <div class="chip-scroll" id="termin-filters">
      <button class="chip active" data-filter="alle">Alle</button>
      <button class="chip" data-filter="meine">Meine</button>
      <button class="chip" data-filter="ausfahrt">Ausfahrten</button>
      <button class="chip" data-filter="training">Training</button>
    </div>
    <div id="termine-list" style="padding:0 16px 16px">
      <div style="color:var(--ink3);padding:16px 0">Lädt…</div>
    </div>
    <div id="termin-detail" style="display:none;padding:16px"></div>
  `;

  let allTermine = [];
  let activeFilter = 'alle';

  document.getElementById('termin-filters')?.addEventListener('click', e => {
    const chip = e.target.closest('.chip');
    if (!chip) return;
    activeFilter = chip.dataset.filter;
    document.querySelectorAll('#termin-filters .chip').forEach(c => c.classList.toggle('active', c === chip));
    renderList();
  });

  function renderList() {
    const el = document.getElementById('termine-list');
    let items = allTermine;
    if (activeFilter === 'meine') {
      // "Meine": angemeldete Termine + opt_out-Trainings (eigentlich dabei, ausser explizit abgemeldet)
      items = items.filter(t =>
        t.anmeldestatus === 'angemeldet' ||
        (t.zielgruppe === 'trainingsgruppe' && t.anmeldemodus === 'opt_out' && !t.training_abgemeldet)
      );
    }
    // "Ausfahrten" = REDAXO-kategorie enthält "Ausfahrt"/"Tour" oder REDAXO-Quelle
    if (activeFilter === 'ausfahrt') items = items.filter(t => {
      const k = String(t.kategorie ?? t.kategorie_titel ?? '').toLowerCase();
      return k.includes('ausfahrt') || k.includes('tour') || t.quelle === 'redaxo';
    });
    if (activeFilter === 'training') items = items.filter(t => t.zielgruppe === 'trainingsgruppe');

    if (!items.length) {
      el.innerHTML = `<div style="color:var(--ink3);padding:8px 0">Keine Termine vorhanden.</div>`;
      return;
    }

    el.innerHTML = items.map(t => {
      const dStr = t.date_time ?? t.date_start ?? t.date ?? null;
      const d = dStr ? new Date(dStr) : null;
      const day   = d && !isNaN(d) ? d.toLocaleDateString('de-DE', { day: 'numeric' })   : '–';
      const month = d && !isNaN(d) ? d.toLocaleDateString('de-DE', { month: 'short' }).toUpperCase() : '';
      const titel = t.name ?? t.title ?? t.titel ?? '(ohne Titel)';
      const cardStyle = t.abgesagt
        ? 'margin-bottom:10px;cursor:pointer;display:flex;gap:14px;opacity:.55;background:#f6f6f6'
        : 'margin-bottom:10px;cursor:pointer;display:flex;gap:14px';
      const titelStyle = t.abgesagt
        ? 'font-weight:600;font-size:.95rem;text-decoration:line-through;color:var(--ink3)'
        : 'font-weight:600;font-size:.95rem';
      const dayColor = t.abgesagt ? 'var(--ink3)' : 'var(--river)';
      return `
        <div class="card" style="${cardStyle}" data-termin-id="${t.id ?? ''}">
          <div style="text-align:center;min-width:40px;padding-top:2px">
            <div style="font-family:var(--font-display);font-size:1.4rem;font-weight:700;color:${dayColor};line-height:1${t.abgesagt ? ';text-decoration:line-through' : ''}">${day}</div>
            <div style="font-size:.65rem;color:var(--ink3);font-weight:600">${month}</div>
          </div>
          <div style="flex:1">
            <div style="${titelStyle}">${titel}</div>
            <div style="font-size:.8rem;color:var(--ink3);margin-top:2px">${t.time ?? ''}${t.location ? ' · ' + escapeHtml(t.location) : ''}</div>
            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:6px;align-items:center">
              ${t.abgesagt ? `<span class="badge" style="background:#b71c1c;color:#fff;font-size:.7rem">⚠ ABGESAGT</span>` : ''}
              ${!t.abgesagt && t.extern ? `<span class="badge" style="background:var(--foam);color:var(--ink2);font-size:.7rem">🌐 EXTERN</span>` : ''}
              ${!t.abgesagt && t.zielgruppe === 'trainingsgruppe' && t.gruppe_name
                ? `<span class="badge" style="background:var(--foam);color:var(--river);font-size:.7rem">👥 ${escapeHtml(t.gruppe_name)}</span>` : ''}
              ${!t.abgesagt && t.zielgruppe === 'trainingsgruppe' && t.anmeldemodus === 'opt_out' && !t.training_abgemeldet
                ? `<span class="badge badge-ok">✓ Du bist dabei</span>` : ''}
              ${!t.abgesagt && t.anmeldestatus === 'angemeldet' ? `<span class="badge badge-ok">✓ Angemeldet</span>` : ''}
              ${!t.abgesagt && t.training_abgemeldet ? `<span class="badge badge-warn">Abgemeldet</span>` : ''}
              ${!t.abgesagt && (t.anmeldungen_count ?? 0) > 0 ? `<span style="font-size:.72rem;color:var(--ink3)">👥 ${t.anmeldungen_count}${Number.isInteger(t.max_teilnehmer) && t.max_teilnehmer > 0 ? `/${t.max_teilnehmer}` : ''}</span>` : ''}
              ${!t.abgesagt && Number.isInteger(t.max_teilnehmer) && t.max_teilnehmer > 0 && (t.anmeldungen_count ?? 0) >= t.max_teilnehmer
                ? `<span class="badge badge-warn" style="font-size:.7rem">Ausgebucht</span>` : ''}
            </div>
          </div>
        </div>
      `;
    }).join('');
  }

  // Click-Handler EINMAL setzen (nicht in renderList — sonst stapelt sich mit jedem Filter-Klick)
  document.getElementById('termine-list')?.addEventListener('click', e => {
    const card = e.target.closest('[data-termin-id]');
    if (!card) return;
    const id = card.dataset.terminId;
    const t  = allTermine.find(t => String(t.id) === id);
    if (t) openDetail(t);
    else console.warn('[termine] Kein Termin gefunden für ID', id, allTermine);
  });

  try {
    const data = await get('/api/termine/');
    allTermine = Array.isArray(data) ? data : [];
    renderList();
  } catch (err) {
    const el = document.getElementById('termine-list');
    if (el) el.innerHTML = `<div style="color:var(--warn)">Fehler beim Laden: ${err.message ?? ''}</div>`;
  }

  function openDetail(termin) {
    if (!termin) return;
    const list    = document.getElementById('termine-list');
    const detail  = document.getElementById('termin-detail');
    const filters = document.getElementById('termin-filters');
    if (!list || !detail || !filters) {
      console.error('[termine] DOM elements missing', { list, detail, filters });
      return;
    }
    filters.style.display = 'none';
    list.style.display    = 'none';
    detail.style.display  = '';

    const closeDetail = () => {
      filters.style.display = '';
      list.style.display    = '';
      detail.style.display  = 'none';
      setupHeader('Termine');
      window.removeEventListener('popstate', popstateHandler);
    };
    const popstateHandler = (e) => {
      // Browser-Back (Swipe-Back, Hardware-Back) → Detail schließen
      if (detail.style.display !== 'none') closeDetail();
    };

    setupBackHeader('Termin', () => {
      // Wenn Detail-State im History noch da ist → "zurück" simulieren, was popstate auslöst
      if (history.state && history.state.terminDetail) {
        history.back();
      } else {
        closeDetail();
      }
    });

    // History-State pushen — bei Browser-Back wird popstate gefeuert
    history.pushState({ terminDetail: true }, '', location.href);
    window.addEventListener('popstate', popstateHandler);

    renderDetail(termin, detail);
  }
}

async function renderDetail(t, el) {
  const dStr = t.date_time ?? t.date_start ?? t.date ?? null;
  const d    = dStr ? new Date(dStr) : null;
  const fmt  = d && !isNaN(d) ? d.toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : '–';
  const isTraining = t.zielgruppe === 'trainingsgruppe';
  const hatAnmeldung = t.anmeldung === 'bitte';
  const titel = t.name ?? t.title ?? t.titel ?? '(ohne Titel)';
  const beschreibung = t.description ?? t.beschreibung ?? '';
  const tid = String(t.extern_id ?? t.id);

  // Teilnehmer parallel laden (mit termin_datum für wiederkehrende Termine,
  // plus gruppe_id/anmeldemodus als Hint — das Listen-Endpoint kennt die korrekte Auflösung schon)
  let detail = null;
  try {
    const params = new URLSearchParams({ termin_id: tid });
    if (t.termin_datum)        params.set('termin_datum', t.termin_datum);
    if (t.trainingsgruppe_id)  params.set('gruppe_id',    String(t.trainingsgruppe_id));
    if (t.anmeldemodus)        params.set('anmeldemodus', t.anmeldemodus);
    detail = await get('/api/termine/detail.php?' + params.toString());
  } catch (err) { console.warn('[termine] detail load failed', err); }

  el.innerHTML = `
    ${t.abgesagt ? `
      <div class="card" style="margin-bottom:14px;background:#fdecea;border-left:4px solid #b71c1c">
        <div style="font-weight:700;color:#b71c1c;font-size:1rem">⚠ Dieser Termin wurde abgesagt</div>
        ${t.abgesagt_grund ? `<div style="font-size:.85rem;color:var(--ink2);margin-top:4px"><em>Grund:</em> ${escapeHtml(t.abgesagt_grund)}</div>` : ''}
      </div>
    ` : ''}
    <div class="card-hero" style="margin-bottom:16px;border-radius:16px;${t.abgesagt ? 'opacity:.6' : ''}">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:8px">
        <div style="font-size:.78rem;opacity:.7;text-transform:uppercase;letter-spacing:.06em">Termin</div>
        ${isTraining && t.gruppe_name ? `<span class="badge" style="background:rgba(255,255,255,.2);color:#fff;font-size:.7rem">👥 ${escapeHtml(t.gruppe_name)}</span>` : ''}
      </div>
      <div style="font-family:var(--font-display);font-size:1.3rem;font-weight:700;margin:4px 0;${t.abgesagt ? 'text-decoration:line-through' : ''}">${titel}</div>
      <div style="font-size:.85rem;opacity:.8">${fmt}${t.time ? ' · ' + t.time : ''}</div>
      ${t.location ? `<div style="font-size:.82rem;opacity:.75;margin-top:4px">📍 ${escapeHtml(t.location)}</div>` : ''}
      ${!t.abgesagt && isTraining && t.anmeldemodus === 'opt_out' ? `<div style="font-size:.78rem;opacity:.85;margin-top:6px;font-style:italic">Du gilst als angemeldet — bitte abmelden, falls du nicht kommen kannst.</div>` : ''}
    </div>

    ${beschreibung ? `<p style="font-size:.9rem;color:var(--ink2);margin-bottom:16px;white-space:pre-wrap">${escapeHtml(beschreibung)}</p>` : ''}

    ${t.chat_kanal_id ? `
      <a href="#/chat?kanal=${t.chat_kanal_id}" class="card" style="display:flex;align-items:center;gap:12px;text-decoration:none;color:#fff;background:linear-gradient(135deg,var(--river),var(--current));border:none;margin-bottom:16px">
        <div style="width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:1.1rem">💬</div>
        <div style="flex:1">
          <div style="font-weight:600;font-size:.9rem">Chat zu diesem Termin</div>
          <div style="font-size:.75rem;opacity:.85">Mit Teilnehmern austauschen</div>
        </div>
        <div style="opacity:.7">→</div>
      </a>
    ` : ''}

    ${renderTeilnehmer(detail)}

    ${t.extern ? renderExternAnmeldung(t) : ''}

    ${!t.abgesagt && !t.extern ? `
      ${hatAnmeldung ? renderAnmeldungButtons(t) : ''}
      ${!hatAnmeldung && !isTraining ? renderMerkenButton(t) : ''}
      ${isTraining ? renderAbmeldungSection(t) : ''}
    ` : ''}

    ${renderAdminActions(t)}
  `;

  el.querySelectorAll('[data-action]').forEach(btn => {
    btn.addEventListener('click', () => handleAction(btn.dataset.action, t, el));
  });

  const abmForm = el.querySelector('#abmeldung-form');
  if (abmForm) {
    abmForm.addEventListener('submit', async e => {
      e.preventDefault();
      const grund = abmForm.querySelector('textarea').value.trim();
      if (grund.length < 3) { toast('Bitte einen Grund angeben', 'error'); return; }
      const tid   = String(t.extern_id ?? t.id);
      const datum = String(t.termin_datum ?? (t.date_time ? String(t.date_time).slice(0,10) : ''));
      try {
        await post('/api/termine/abmelden.php', { termin_id: tid, termin_datum: datum, grund });
        t.training_abgemeldet = true;
        renderDetail(t, el);
        toast('Abmeldung eingetragen', 'success');
      } catch (err) { toast(err.message, 'error'); }
    });
  }
}

function renderExternAnmeldung(t) {
  const link = t.anmeldung_email ?? '';
  const isUrl = /^https?:\/\//i.test(link);
  const isMail = link && /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(link);
  const verant = t.verantwortlich_extern_display || t.verantwortlich_extern || t.verantwortlich || '';

  return `
    <div class="card" style="margin-bottom:14px;background:var(--foam);border-left:4px solid var(--current)">
      <div style="font-weight:700;font-size:.95rem;margin-bottom:6px">🌐 Externe Veranstaltung</div>
      <div style="font-size:.85rem;color:var(--ink2)">
        Diese Veranstaltung wird nicht vom Kanuhub organisiert. Die Anmeldung läuft direkt beim Veranstalter.
      </div>
      ${verant ? `<div style="font-size:.82rem;color:var(--ink3);margin-top:8px">Kontakt: ${escapeHtml(verant)}</div>` : ''}
      ${link ? `
        <a href="${isMail ? 'mailto:' + escapeHtml(link) : (isUrl ? escapeHtml(link) : '#')}"
           ${isUrl ? 'target="_blank" rel="noopener"' : ''}
           class="btn btn-river btn-full" style="margin-top:10px">
          ${isMail ? '✉ Anmeldung per E-Mail' : '🔗 Zur externen Anmeldung'} ↗
        </a>
      ` : ''}
    </div>
  `;
}

function renderAdminActions(t) {
  const u = state.user;
  if (!u) return '';
  const isVorstand   = u.rolle === 'vorstand';
  const isSuperAdmin = !!u.is_super_admin;

  // Reaktivieren — nur Super-Admin, nur bei abgesagten Terminen
  if (t.abgesagt && isSuperAdmin) {
    return `
      <div class="card" style="margin-top:14px;background:#fff8e1;border-left:4px solid var(--buoy)">
        <div style="font-size:.85rem;color:var(--ink2);margin-bottom:8px">Super-Admin-Aktion</div>
        <button class="btn btn-ghost btn-full" data-action="reaktivieren" style="color:var(--ok);border-color:var(--ok)">↺ Termin reaktivieren</button>
        <div style="font-size:.72rem;color:var(--ink3);margin-top:6px;text-align:center">Die Absage wird zurückgenommen — kein Push.</div>
      </div>
    `;
  }

  // Absagen — nur Vorstand, nur bei nicht-abgesagten Terminen
  if (!t.abgesagt && isVorstand) {
    return `
      <div class="card" style="margin-top:14px;border-left:4px solid var(--warn)">
        <details>
          <summary style="cursor:pointer;color:var(--warn);font-weight:600;font-size:.9rem">⚠ Termin absagen (Vorstand)</summary>
          <div style="margin-top:10px">
            <input type="text" id="absage-grund" placeholder="Grund (Pflicht, mind. 3 Zeichen)"
                   class="form-input" maxlength="500" style="margin-bottom:8px">
            <button class="btn btn-full" data-action="absagen"
                    style="background:var(--warn);color:#fff">Termin absagen + Push senden</button>
            <div style="font-size:.72rem;color:var(--ink3);margin-top:6px;text-align:center">
              Alle Angemeldeten + Trainingsgruppen-Mitglieder + Vormerker bekommen einen Push.
            </div>
          </div>
        </details>
      </div>
    `;
  }
  return '';
}

function renderMerkenButton(t) {
  if (t.gemerkt) {
    return `
      <div class="badge badge-ok" style="margin-bottom:8px">🔖 Vorgemerkt — Push 1 Woche + 1 Tag vorher</div>
      <button class="btn btn-ghost btn-full" style="margin-bottom:12px" data-action="merken-aus">Vormerkung entfernen</button>
    `;
  }
  return `<button class="btn btn-river btn-full" style="margin-bottom:12px" data-action="merken-an">🔖 Vormerken (Push 1W + 1T vorher)</button>`;
}

function renderAnmeldungButtons(t) {
  if (t.anmeldestatus === 'angemeldet') {
    return `<button class="btn btn-ghost btn-full" style="margin-bottom:12px" data-action="abmelden-ausfahrt">Abmelden</button>`;
  }
  // Ausgebucht-Sperre wenn max_teilnehmer gesetzt und erreicht
  if (Number.isInteger(t.max_teilnehmer) && t.max_teilnehmer > 0
      && (t.anmeldungen_count ?? 0) >= t.max_teilnehmer) {
    return `<button class="btn btn-ghost btn-full" style="margin-bottom:12px;color:var(--warn);border-color:var(--warn);cursor:not-allowed" disabled>Ausgebucht (${t.anmeldungen_count}/${t.max_teilnehmer})</button>`;
  }
  return `<button class="btn btn-river btn-full" style="margin-bottom:12px" data-action="anmelden">Anmelden</button>`;
}

function renderAbmeldungSection(t) {
  if (t.training_abgemeldet) {
    return `
      <div class="badge badge-warn" style="margin-bottom:12px">Du hast dich abgemeldet</div>
      <button class="btn btn-ghost btn-full" data-action="abmeldung-rueckgaengig">Abmeldung rückgängig</button>
    `;
  }
  return `
    <div class="badge badge-ok" style="margin-bottom:12px">Du bist dabei ✓</div>
    <button class="btn btn-ghost btn-sm" data-action="show-abmeldung-form">Abmelden</button>
    <form id="abmeldung-form" style="display:none;margin-top:12px">
      <div class="form-group" style="margin-bottom:10px">
        <label class="form-label">Grund (mind. 3 Zeichen)</label>
        <textarea class="form-textarea" rows="3" placeholder="Grund für Abmeldung…"></textarea>
      </div>
      <button type="submit" class="btn btn-river btn-full">Abmeldung eintragen</button>
    </form>
  `;
}

async function handleAction(action, t, el) {
  // Backend nutzt extern_id (echte Fahrtenbuch-/REDAXO-ID) + termin_datum für wiederkehrende Termine.
  const tid   = String(t.extern_id ?? t.id);
  const datum = String(t.termin_datum ?? (t.date_time ? String(t.date_time).slice(0,10) : ''));
  const qs    = `termin_id=${encodeURIComponent(tid)}&termin_datum=${encodeURIComponent(datum)}`;
  try {
    if (action === 'anmelden') {
      await post('/api/termine/anmelden.php', { termin_id: tid, termin_datum: datum });
      t.anmeldestatus = 'angemeldet';
      toast('Angemeldet', 'success');
    } else if (action === 'abmelden-ausfahrt') {
      await del('/api/termine/anmelden.php?' + qs);
      t.anmeldestatus = null;
      toast('Abgemeldet', 'success');
    } else if (action === 'abmeldung-rueckgaengig') {
      await del('/api/termine/abmelden.php?' + qs);
      t.training_abgemeldet = false;
      toast('Abmeldung rückgängig', 'success');
    } else if (action === 'merken-an') {
      await post('/api/termine/merken.php', { termin_id: tid, termin_datum: datum });
      t.gemerkt = true;
      toast('Vorgemerkt', 'success');
    } else if (action === 'merken-aus') {
      await del('/api/termine/merken.php?' + qs);
      t.gemerkt = false;
      toast('Vormerkung entfernt', 'success');
    } else if (action === 'show-abmeldung-form') {
      el.querySelector('#abmeldung-form').style.display = '';
      return;
    } else if (action === 'absagen') {
      const grund = el.querySelector('#absage-grund')?.value.trim() ?? '';
      if (grund.length < 3) { toast('Bitte einen Grund angeben (mind. 3 Zeichen)', 'error'); return; }
      const datum = t.termin_datum || (t.date_time ? String(t.date_time).slice(0,10) : null);
      if (!datum) { toast('Termin-Datum fehlt — bitte Seite neu laden', 'error'); return; }
      if (!confirm('Termin wirklich absagen? Alle Teilnehmer bekommen einen Push.\n\nNur dieses eine Vorkommen wird abgesagt — bei wiederkehrenden Terminen müssen weitere Termine einzeln abgesagt werden.')) return;
      const r = await post('/api/termine/absagen.php', { termin_id: tid, termin_datum: datum, grund });
      t.abgesagt = true;
      t.abgesagt_grund = grund;
      toast(`Abgesagt — Push an ${r?.empfaenger ?? 0} Empfänger`, 'success');
    } else if (action === 'reaktivieren') {
      const datum = t.termin_datum || (t.date_time ? String(t.date_time).slice(0,10) : null);
      if (!datum) { toast('Termin-Datum fehlt — bitte Seite neu laden', 'error'); return; }
      if (!confirm('Termin reaktivieren? Es wird KEIN Push gesendet.')) return;
      await del('/api/termine/absagen.php?termin_id=' + encodeURIComponent(tid) + '&termin_datum=' + encodeURIComponent(datum));
      t.abgesagt = false;
      t.abgesagt_grund = null;
      toast('Termin reaktiviert', 'success');
    }
    renderDetail(t, el);
  } catch (err) { toast(err.message, 'error'); }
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

function setupBackHeader(title, onBack) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="back-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="15,18 9,12 15,6"/></svg></button>
    <span class="header-title">${title}</span>
  `;
  hdr.querySelector('#back-btn')?.addEventListener('click', onBack);
}

function escapeHtml(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function renderTeilnehmer(detail) {
  if (!detail || !detail.teilnehmer) return '';
  const list = detail.teilnehmer;
  const cnt  = detail.teilnehmer_count ?? list.length;
  const ab   = detail.abmeldungen ?? [];
  const zugriff = detail.teilnehmer_zugriff !== false;
  const max  = Number.isInteger(detail.max_teilnehmer) && detail.max_teilnehmer > 0 ? detail.max_teilnehmer : null;

  // Progress-Bar wenn Kapazität gesetzt
  let progress = '';
  if (max) {
    const pct = Math.min(100, Math.round((cnt / max) * 100));
    const voll = cnt >= max;
    const farbe = voll ? 'var(--warn)' : (pct >= 80 ? 'var(--buoy)' : 'var(--current)');
    progress = `
      <div style="margin:6px 0 12px 0">
        <div style="display:flex;justify-content:space-between;font-size:.78rem;color:var(--ink3);margin-bottom:4px">
          <span>${cnt} / ${max} Plätze</span>
          <span>${voll ? 'Ausgebucht' : `${max - cnt} frei`}</span>
        </div>
        <div style="height:6px;background:var(--line);border-radius:3px;overflow:hidden">
          <div style="height:100%;width:${pct}%;background:${farbe};transition:width .3s"></div>
        </div>
      </div>
    `;
  }
  const ichUnsichtbar = detail.ich_sichtbar === false;
  return `
    <div class="card" style="margin-bottom:16px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px">
        <strong style="font-size:.9rem">Teilnehmer (${cnt}${max ? ` / ${max}` : ''})</strong>
      </div>
      ${progress}
      ${!zugriff ? `<div style="color:var(--ink3);font-size:.8rem;font-style:italic;margin-bottom:8px">Die Teilnehmerliste ist nur für Mitglieder dieser Trainingsgruppe sichtbar.</div>` : ''}
      ${ichUnsichtbar ? `<div style="background:var(--foam);padding:8px 10px;border-radius:6px;font-size:.78rem;color:var(--ink2);margin-bottom:8px">
        🔒 Du bist im Mitgliederverzeichnis ausgeblendet — deshalb siehst du andere Teilnehmer ebenfalls nur anonym.
        <a href="#/einstellungen" style="color:var(--current)">Sichtbarkeit ändern</a>
      </div>` : ''}
      ${list.length === 0 ? `<div style="color:var(--ink3);font-size:.85rem">Noch niemand angemeldet.</div>` : `
        <div style="display:flex;flex-direction:column;gap:6px">
          ${list.map(p => `
            <div style="display:flex;align-items:center;gap:10px;font-size:.85rem;${p.is_self ? 'font-weight:700;color:var(--river)' : ''}">
              <div style="width:28px;height:28px;border-radius:50%;background:${p.sichtbar ? 'var(--current)' : 'var(--line)'};color:#fff;display:flex;align-items:center;justify-content:center;font-size:.7rem;font-weight:700">
                ${p.sichtbar ? initialsOf(p.name) : '?'}
              </div>
              <span>${escapeHtml(p.name)}${p.is_self ? ' (Du)' : ''}</span>
            </div>
          `).join('')}
        </div>
      `}
      ${ab.length ? `
        <div style="border-top:1px solid var(--line);margin-top:10px;padding-top:8px">
          <strong style="font-size:.85rem;color:var(--warn)">Training-Abmeldungen (Vorstand)</strong>
          <div style="margin-top:6px;display:flex;flex-direction:column;gap:6px">
            ${ab.map(a => `
              <div style="font-size:.78rem">
                <strong>${escapeHtml(a.name)}</strong>: ${escapeHtml(a.grund ?? '')}
              </div>
            `).join('')}
          </div>
        </div>
      ` : ''}
    </div>
  `;
}

function initialsOf(name) {
  return (name ?? '').split(' ').map(n => n[0] ?? '').join('').toUpperCase().slice(0, 2);
}
