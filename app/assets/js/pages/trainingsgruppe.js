import { state } from '../app.js';
import { get, post, del } from '../api.js';
import { toast } from '../components/toast.js';
import { openDrawer } from '../components/drawer.js';

export async function render(container) {
  setupHeader('Trainingsgruppe');

  const myGroups = state.user?.trainingsgruppen ?? [];
  if (myGroups.length === 0) {
    container.innerHTML = `
      <div style="padding:32px 24px;text-align:center">
        <div style="font-size:2.5rem;margin-bottom:12px">🚣</div>
        <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;margin-bottom:8px">Keine Trainingsgruppe</div>
        <p style="font-size:.88rem;color:var(--ink2);line-height:1.5">
          Du bist aktuell keiner Trainingsgruppe zugeordnet.<br>
          Wende dich an den Vorstand, falls das nicht stimmt.
        </p>
      </div>
    `;
    return;
  }

  container.innerHTML = `
    <div style="background:var(--river);padding:14px 16px;color:#fff">
      <div style="font-size:.78rem;opacity:.75">Meine Trainingsgruppe${myGroups.length > 1 ? 'n' : ''}</div>
      <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;margin-top:2px">
        ${myGroups.map(g => escape(g.name)).join(' · ')}
      </div>
    </div>

    <div id="tg-info" style="padding:12px 16px;font-size:.85rem;color:var(--ink2);background:var(--foam)">
      Lädt…
    </div>

    <div id="tg-list" style="padding:0 16px 16px">
      <div style="color:var(--ink3);padding:16px 0">Lädt…</div>
    </div>
  `;

  await loadTrainings();
}

async function loadTrainings() {
  const myGroups = state.user?.trainingsgruppen ?? [];
  const myGroupIds = new Set(myGroups.map(g => +g.id));

  let allTermine = [];
  try {
    const data = await get('/api/termine/');
    allTermine = Array.isArray(data) ? data : [];
  } catch (err) {
    document.getElementById('tg-list').innerHTML =
      `<div style="color:var(--warn);padding:16px">Fehler beim Laden: ${escape(err.message ?? '')}</div>`;
    return;
  }

  // Nur Trainings für die eigene(n) Gruppe(n)
  const trainings = allTermine.filter(t =>
    t.zielgruppe === 'trainingsgruppe' &&
    myGroupIds.has(+t.trainingsgruppe_id)
  );

  // Info-Bar
  const optOutCount = trainings.filter(t => t.anmeldemodus === 'opt_out' && !t.training_abgemeldet).length;
  const optInCount  = trainings.filter(t => t.anmeldemodus === 'opt_in' && t.anmeldestatus === 'angemeldet').length;
  document.getElementById('tg-info').innerHTML = `
    <strong>${trainings.length}</strong> kommende Trainings ·
    <span style="color:var(--ok)">${optOutCount + optInCount} eingeplant</span>
  `;

  if (trainings.length === 0) {
    document.getElementById('tg-list').innerHTML =
      `<div style="color:var(--ink3);padding:16px;text-align:center">Keine kommenden Trainings.</div>`;
    return;
  }

  document.getElementById('tg-list').innerHTML = trainings.map(t => renderTrainingCard(t, myGroups)).join('');

  // Action-Handler
  document.querySelectorAll('[data-tg-action]').forEach(btn => {
    btn.addEventListener('click', () => handleTgAction(btn));
  });

  // "Wer kommt?"-Toggle pro Karte
  document.querySelectorAll('.tg-toggle-teil').forEach(btn => {
    btn.addEventListener('click', () => toggleTeilnehmer(btn));
  });
}

function renderTrainingCard(t, myGroups) {
  const dStr = t.date_time ?? null;
  const d = dStr ? new Date(dStr) : null;
  const datum = d && !isNaN(d) ? d.toLocaleDateString('de-DE', { weekday: 'short', day: 'numeric', month: 'short' }) : '–';
  const zeit  = t.time ?? (d && !isNaN(d) ? d.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) : '');
  const tid   = String(t.extern_id ?? t.id);
  const datum_iso = String(t.termin_datum ?? (dStr ? String(dStr).slice(0,10) : ''));

  // Status & Action
  let statusBadge = '';
  let actionBtn   = '';
  if (t.anmeldemodus === 'opt_out') {
    if (t.training_abgemeldet) {
      statusBadge = `<span class="badge badge-warn">Abgemeldet</span>`;
      actionBtn   = `<button class="btn btn-ghost btn-sm" data-tg-action="anmelden_opt_out" data-tid="${tid}" data-datum="${datum_iso}">Doch dabei</button>`;
    } else {
      statusBadge = `<span class="badge badge-ok">✓ Du bist dabei</span>`;
      actionBtn   = `<button class="btn btn-ghost btn-sm" data-tg-action="abmelden_opt_out" data-tid="${tid}" data-datum="${datum_iso}" style="color:var(--warn)">Abmelden</button>`;
    }
  } else { // opt_in
    if (t.anmeldestatus === 'angemeldet') {
      statusBadge = `<span class="badge badge-ok">✓ Angemeldet</span>`;
      actionBtn   = `<button class="btn btn-ghost btn-sm" data-tg-action="abmelden_opt_in" data-tid="${tid}" data-datum="${datum_iso}" style="color:var(--warn)">Abmelden</button>`;
    } else {
      statusBadge = `<span class="badge" style="background:#fff4d6;color:#8a6100">Anmeldung erforderlich</span>`;
      actionBtn   = `<button class="btn btn-river btn-sm" data-tg-action="anmelden_opt_in" data-tid="${tid}" data-datum="${datum_iso}">Anmelden</button>`;
    }
  }

  // Bei mehreren Trainingsgruppen: Gruppen-Badge
  const showGruppe = myGroups.length > 1 && t.gruppe_name;

  return `
    <div class="card" style="margin-bottom:10px" data-card-tid="${tid}" data-card-datum="${datum_iso}">
      <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;margin-bottom:8px">
        <div style="flex:1;min-width:0">
          <div style="font-weight:600;font-size:.95rem">${escape(t.name ?? '')}</div>
          <div style="font-size:.8rem;color:var(--ink3);margin-top:2px">
            ${datum}${zeit ? ' · ' + zeit : ''}${t.location ? ' · 📍 ' + escape(t.location) : ''}
          </div>
          <div style="margin-top:6px;display:flex;gap:6px;flex-wrap:wrap;align-items:center">
            ${statusBadge}
            ${showGruppe ? `<span style="font-size:.7rem;color:var(--ink3)">👥 ${escape(t.gruppe_name)}</span>` : ''}
            <button class="btn-link tg-toggle-teil" data-tid="${tid}" data-datum="${datum_iso}"
                    style="background:none;border:none;color:var(--current);cursor:pointer;font-size:.78rem;padding:0;font-weight:600">
              👥 Wer kommt? ${(t.anmeldungen_count ?? 0) > 0 ? `(${t.anmeldungen_count})` : ''} ▾
            </button>
          </div>
        </div>
      </div>
      <div class="tg-teil-content" style="display:none;margin:8px 0;padding:10px;background:var(--foam);border-radius:8px;font-size:.82rem">
        <div style="color:var(--ink3)">Lädt…</div>
      </div>
      <div style="display:flex;justify-content:flex-end">
        ${actionBtn}
      </div>
    </div>
  `;
}

// Teilnehmer-Liste pro Karte ein/ausklappen (Lazy-Load)
async function toggleTeilnehmer(btn) {
  const card = btn.closest('[data-card-tid]');
  const box  = card?.querySelector('.tg-teil-content');
  if (!box) return;
  const isOpen = box.style.display !== 'none';
  if (isOpen) {
    box.style.display = 'none';
    btn.innerHTML = btn.innerHTML.replace('▴', '▾');
    return;
  }
  box.style.display = '';
  btn.innerHTML = btn.innerHTML.replace('▾', '▴');

  // Bereits geladen?
  if (box.dataset.loaded === '1') return;

  const tid   = btn.dataset.tid;
  const datum = btn.dataset.datum;
  try {
    const detail = await get(`/api/termine/detail.php?termin_id=${encodeURIComponent(tid)}&termin_datum=${encodeURIComponent(datum)}`);
    box.dataset.loaded = '1';
    const teil = Array.isArray(detail.teilnehmer) ? detail.teilnehmer : [];
    const ab   = Array.isArray(detail.abmeldungen) ? detail.abmeldungen : [];

    let html = '';
    if (detail.ich_sichtbar === false) {
      html += `<div style="background:#fff;padding:6px 8px;border-radius:6px;font-size:.75rem;color:var(--ink2);margin-bottom:8px;border:1px solid var(--line)">
        🔒 Du bist im Mitgliederverzeichnis ausgeblendet — deshalb siehst du andere nur anonym.
      </div>`;
    }
    if (teil.length === 0 && ab.length === 0) {
      html += `<div style="color:var(--ink3);font-style:italic">Noch keine Anmeldungen.</div>`;
    } else {
      if (teil.length) {
        html += `<div style="font-weight:600;color:var(--ok);margin-bottom:6px">✓ Dabei (${teil.length})</div>`;
        html += `<div style="display:flex;flex-direction:column;gap:4px">`;
        html += teil.map(p => `
          <div style="display:flex;align-items:center;gap:8px;${p.is_self ? 'font-weight:700' : ''}">
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:${p.sichtbar ? 'var(--current)' : 'var(--ink3)'};flex-shrink:0"></span>
            <span>${escape(p.name)}${p.is_self ? ' (Du)' : ''}</span>
          </div>
        `).join('');
        html += `</div>`;
      }
      if (ab.length) {
        html += `<div style="font-weight:600;color:var(--warn);margin:10px 0 6px 0">✗ Abgemeldet (${ab.length})</div>`;
        html += `<div style="display:flex;flex-direction:column;gap:4px">`;
        html += ab.map(a => `
          <div style="display:flex;align-items:flex-start;gap:8px;color:var(--ink2)">
            <span style="display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--warn);flex-shrink:0;margin-top:5px"></span>
            <div style="flex:1;min-width:0">
              <div>${escape(a.name)}</div>
              ${a.grund ? `<div style="font-size:.75rem;color:var(--ink3);font-style:italic">„${escape(a.grund)}"</div>` : ''}
            </div>
          </div>
        `).join('');
        html += `</div>`;
      }
    }
    box.innerHTML = html;
  } catch (err) {
    box.innerHTML = `<div style="color:var(--warn)">Fehler beim Laden.</div>`;
  }
}

async function handleTgAction(btn) {
  const action = btn.dataset.tgAction;
  const tid    = btn.dataset.tid;
  const datum  = btn.dataset.datum;
  const qs     = `termin_id=${encodeURIComponent(tid)}&termin_datum=${encodeURIComponent(datum)}`;

  btn.disabled = true;
  try {
    if (action === 'anmelden_opt_in') {
      await post('/api/termine/anmelden.php', { termin_id: tid, termin_datum: datum });
      toast('Angemeldet', 'success');
    } else if (action === 'abmelden_opt_in') {
      await del('/api/termine/anmelden.php?' + qs);
      toast('Abgemeldet', 'success');
    } else if (action === 'abmelden_opt_out') {
      // Pflicht-Grund über Prompt erfragen (mind. 3 Zeichen)
      const grund = prompt('Grund für Abmeldung (mind. 3 Zeichen):');
      if (!grund || grund.trim().length < 3) {
        toast('Bitte einen Grund angeben (mind. 3 Zeichen)', 'error');
        btn.disabled = false;
        return;
      }
      await post('/api/termine/abmelden.php', { termin_id: tid, termin_datum: datum, grund: grund.trim() });
      toast('Abmeldung eingetragen', 'success');
    } else if (action === 'anmelden_opt_out') {
      await del('/api/termine/abmelden.php?' + qs);
      toast('Du bist wieder dabei', 'success');
    }
    await loadTrainings();
  } catch (err) {
    toast(err.message ?? 'Fehler', 'error');
    btn.disabled = false;
  }
}

function escape(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function setupHeader(title) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.style.display = '';
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
        <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
      </svg>
    </button>
    <span class="header-title">${title}</span>
  `;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}
