import { get, post } from '../api.js';
import { toast } from '../components/toast.js';
import { openDrawer } from '../components/drawer.js';
import { openFahrtBeendenSheet } from '../components/fahrt-beenden-sheet.js';

export async function render(container) {
  setupHeader('Meine Fahrt');
  container.innerHTML = `<div style="color:var(--ink3);text-align:center;padding:24px">Lädt…</div>`;

  try {
    const fahrten = await get('/api/fahrt/aktive.php');
    if (!fahrten.length) {
      container.innerHTML = `
        <div style="padding:32px 24px;text-align:center">
          <div style="font-size:2.5rem;margin-bottom:12px">🚣</div>
          <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;margin-bottom:8px">Keine offene Fahrt</div>
          <p style="font-size:.88rem;color:var(--ink2);line-height:1.5">
            Du bist gerade nicht auf einer Fahrt.
          </p>
          <a href="#/fahrt-starten" class="btn btn-go" style="margin-top:16px;display:inline-flex">▶ Fahrt starten</a>
        </div>`;
      return;
    }
    container.innerHTML = fahrten.map(renderFahrt).join('');
    container.querySelectorAll('[data-end-trip]').forEach(btn => {
      const f = fahrten.find(x => +x.id === +btn.dataset.endTrip);
      btn.addEventListener('click', () => openFahrtBeendenSheet({
        trip_id:      f.id,
        boat:         f.boat,
        crew:         String(f.crew_namen || '').split(', ').filter(Boolean).map(name => ({ name })),
        since:        new Date(f.startTs * 1000).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }),
        since_ts:     f.startTs,
        route_id:     f.route_id,
        route_custom: f.route_custom,
        route_label:  f.route_label || f.route_custom,
        route_km:     f.distance ? +f.distance : (f.route_distance ? +f.route_distance : 0),
      }, { onDone: () => { location.hash = '#/home'; } }));
    });

    // Wanderfahrt-Aktionen: "Etappe beenden" + "Wanderfahrt beenden" — nur
    // bei Trips die zu einer session_group gehoeren (is_tour=true).
    container.querySelectorAll('[data-tour-leg-finish]').forEach(btn => {
      btn.addEventListener('click', () => openTourActionSheet(
        'leg_finish', btn.dataset.sgid, btn.dataset.tripDistance,
        container, btn.dataset.tripId, btn.dataset.startDate, btn.dataset.startTime, btn.dataset.tourStart
      ));
    });
    container.querySelectorAll('[data-tour-finish]').forEach(btn => {
      btn.addEventListener('click', () => openTourActionSheet(
        'finish_tour', btn.dataset.sgid, btn.dataset.tripDistance,
        container, btn.dataset.tripId, btn.dataset.startDate, btn.dataset.startTime, btn.dataset.tourStart
      ));
    });
  } catch (err) {
    container.innerHTML = `<div style="color:var(--warn);text-align:center;padding:24px">Fehler: ${escape(err.message ?? '')}</div>`;
  }
}

function renderFahrt(f) {
  const start = new Date(f.startTs * 1000);
  const dauer = Math.round((Date.now() - start.getTime()) / 60000);
  const dauerStr = dauer >= 60 ? `${Math.floor(dauer/60)}h ${dauer%60}min` : `${dauer} min`;
  const defaultKm = f.distance ?? f.route_distance ?? '';

  return `
    <div style="padding:16px">
      <div class="card" style="margin-bottom:14px">
        <div style="font-family:var(--font-display);font-size:1.2rem;font-weight:700">${escape(f.boat ?? 'Boot')}</div>
        <div style="font-size:.85rem;color:var(--ink3);margin-top:4px">
          Start: ${start.toLocaleString('de-DE', { weekday:'short', day:'numeric', month:'short', hour:'2-digit', minute:'2-digit' })}
        </div>
        <div style="font-size:.85rem;color:var(--ink2);margin-top:2px">Unterwegs seit <strong>${dauerStr}</strong></div>
        ${f.route_label ? `<div style="font-size:.78rem;color:var(--ink3);margin-top:4px">📍 ${escape(f.route_label)}</div>` : ''}
        ${f.route_custom ? `<div style="font-size:.78rem;color:var(--ink3);margin-top:2px">📍 ${escape(f.route_custom)}</div>` : ''}
      </div>

      ${renderActionBlock(f, defaultKm)}
    </div>
  `;
}

function renderActionBlock(f, defaultKm) {
  // 1) Wanderfahrt / Regatta / Trainingslager → spezielle Tour-Aktionen
  if (f.is_tour) {
    const typeIcon = { 'Wanderfahrt':'🗺️', 'Regatta':'🏁', 'Trainingslager':'🚣' }[f.tour_type] || '📍';
    // Hinweis falls die Etappe ein Nachtrag ist (Vortag oder älter offen geblieben)
    const startStr = (f.start_date || '').substring(0, 10);
    const todayStr = new Date().toISOString().slice(0, 10);
    const isBacklog = startStr && startStr < todayStr;
    return `
      <div class="card" style="background:#e7f5ff;border-left:4px solid var(--river)">
        <div style="font-weight:700;margin-bottom:4px">${typeIcon} ${escape(f.tour_type || 'Tour')}: ${escape(f.session_group_name || '')}</div>
        ${isBacklog ? `<div style="background:#fef3c7;color:#92400e;padding:6px 10px;border-radius:6px;font-size:.82rem;font-weight:600;margin-bottom:10px">⚠️ Nachtrag: Diese Etappe ist seit ${escape(startStr)} offen.</div>` : ''}
        <div style="font-size:.85rem;color:var(--ink2);line-height:1.5;margin-bottom:12px">
          ${isBacklog
            ? 'Trag die Etappe für den jeweiligen Tag nach. Du kannst Datum/Distanz im nächsten Schritt anpassen.'
            : 'Du kannst die heutige Etappe für die ganze Crew abschließen, oder die gesamte Tour beenden.'}
        </div>
        <div style="display:flex;flex-direction:column;gap:8px">
          <button type="button" class="btn btn-river btn-full" data-tour-leg-finish
                  data-sgid="${f.session_group_id}" data-trip-id="${f.id}"
                  data-trip-distance="${defaultKm}" data-start-date="${startStr}"
                  data-start-time="${(f.start_time || '').substring(0,5)}"
                  data-tour-start="${(f.tour_start || '').substring(0,10)}">
            ✓ Etappe ${isBacklog ? 'nachtragen' : 'beenden (für alle)'}
          </button>
          <button type="button" class="btn btn-full" style="background:#dc2626;color:#fff" data-tour-finish
                  data-sgid="${f.session_group_id}" data-trip-id="${f.id}"
                  data-trip-distance="${defaultKm}" data-start-date="${startStr}"
                  data-tour-start="${(f.tour_start || '').substring(0,10)}">
            🏁 Wanderfahrt beenden
          </button>
          <a href="#/wanderfahrt" class="btn btn-full" style="background:transparent;border:1px solid var(--river);color:var(--river)">
            📋 Alle Etappen ansehen &amp; bearbeiten
          </a>
        </div>
        ${f.crew_namen ? `<div style="font-size:.78rem;color:var(--ink3);margin-top:10px">Crew: ${escape(f.crew_namen)}</div>` : ''}
      </div>`;
  }
  // 2) Normale Fahrt (allein oder mit Crew) → Beenden-Sheet
  const raceNote = f.is_race
    ? `<div style="background:#e7f5ff;border-left:4px solid var(--river);padding:8px 10px;border-radius:6px;font-size:.82rem;margin-bottom:12px">
         🏁 <strong>${escape(f.session_group_name || 'Rennveranstaltung')}</strong> – trag beim Beenden die gefahrenen km ein.
         Platzierung, Bootsklasse und Renn-Zeit erfasst du anschließend am Fahrtenbuch-PC oder in deiner Statistik („Ergebnis eintragen").
       </div>`
    : '';
  return `
    <div class="card">
      ${raceNote}
      ${f.crew_namen && !f.is_solo ? `<div style="font-size:.82rem;color:var(--ink2);margin-bottom:10px">Crew: ${escape(f.crew_namen)}</div>` : ''}
      <button type="button" class="btn btn-river btn-full" data-end-trip="${f.id}">✓ Fahrt beenden</button>
    </div>`;
}

// ── Tour-Action-Sheet: Etappe / Tour beenden ──────────────────────
function openTourActionSheet(action, sgid, defaultKm, container, tripId, startDate, startTime, tourStart) {
  const isFinish = action === 'finish_tour';
  const title = isFinish ? 'Wanderfahrt beenden' : 'Etappe für ALLE abschließen';
  const today = new Date();
  // Default-End-Datum: bei nachzutragenden Etappen das Start-Datum der Etappe,
  // sonst heute. So muss der User es nicht manuell zurücksetzen.
  const todayStr = today.toISOString().slice(0, 10);
  const isBacklog = startDate && startDate < todayStr;
  const dStr = isBacklog ? startDate : todayStr;
  const tStr = `${String(today.getHours()).padStart(2,'0')}:${String(today.getMinutes()).padStart(2,'0')}`;
  const sStr = startDate || todayStr;          // Etappen-Start-Datum
  const stStr = (startTime || '08:00');         // Etappen-Start-Zeit
  // Datums-Grenzen: ab Tour-Start, bis heute + 10 Tage
  const minDate = tourStart || '';
  const plus10 = new Date(today.getTime() + 10 * 86400000).toISOString().slice(0, 10);
  const dateAttrs = (minDate ? `min="${minDate}" ` : '') + `max="${plus10}"`;
  const html = `
    <div class="wf-sheet-backdrop" style="position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;display:flex;align-items:flex-end;justify-content:center">
      <div style="background:var(--bg2,#fff);width:100%;max-width:480px;border-radius:16px 16px 0 0;padding:18px 16px;max-height:85vh;overflow:auto">
        <div style="font-family:var(--font-display);font-size:1.05rem;font-weight:700;margin-bottom:12px">${title}</div>
        ${isFinish
          ? '<p style="font-size:.85rem;color:var(--ink2);margin-bottom:12px">Schließt die gesamte Tour ab. Distanz eintragen, falls gerade noch eine Etappe läuft — sonst wird die automatisch geöffnete (noch nicht gefahrene) Etappe verworfen.</p>'
          : isBacklog
            ? '<p style="font-size:.85rem;color:var(--ink2);margin-bottom:12px"><strong>Nachtrag</strong>: Trag die Distanz für diesen Tag ein. Datum und Zeit kannst du anpassen.</p>'
            : '<p style="font-size:.85rem;color:var(--ink2);margin-bottom:12px">Schließt die Etappe für ALLE Crew-Mitglieder mit dieser Distanz ab.</p>'}
        <div class="form-group" style="margin-bottom:10px">
          <label class="form-label">${isFinish ? 'Distanz der letzten Etappe (km)' : 'Distanz Etappe (km)'}</label>
          <input class="form-input" id="ts_distance" type="number" step="0.1" min="0" value="${defaultKm ?? ''}" placeholder="z.B. 22.5">
        </div>
        ${!isFinish ? `
          <div class="form-group" style="margin-bottom:10px;display:flex;gap:8px">
            <div style="flex:1"><label class="form-label">Start-Datum</label><input class="form-input" id="ts_start_date" type="date" value="${sStr}" ${dateAttrs}></div>
            <div style="flex:1"><label class="form-label">Start-Zeit</label><input class="form-input" id="ts_start_time" type="time" value="${stStr}"></div>
          </div>
          <div class="form-group" style="margin-bottom:10px;display:flex;gap:8px">
            <div style="flex:1"><label class="form-label">Ende-Datum</label><input class="form-input" id="ts_end_date" type="date" value="${dStr}" ${dateAttrs}></div>
            <div style="flex:1"><label class="form-label">Ende-Zeit</label><input class="form-input" id="ts_end_time" type="time" value="${tStr}"></div>
          </div>
          <div style="font-size:.75rem;color:var(--ink3);margin:-4px 0 10px">Bei Etappen über Mitternacht: Start-Datum auf den Vortag setzen.</div>
          <div class="form-group" style="margin-bottom:10px">
            <label class="form-label">Strecke (optional)</label>
            <input class="form-input" id="ts_route" type="text" placeholder="z.B. Passau – Linz">
          </div>
          <div style="font-size:.78rem;color:var(--ink3);background:#f0f9ff;padding:8px;border-radius:6px">
            ℹ️ Die nächste Tages-Etappe wird automatisch geöffnet, solange die Tour läuft. Erst über „Wanderfahrt beenden" wird die Tour komplett abgeschlossen.
          </div>
        ` : ''}
        <div style="display:flex;gap:8px;margin-top:14px;justify-content:flex-end">
          <button type="button" class="btn" id="ts_cancel" style="background:#e5e7eb">Abbrechen</button>
          <button type="button" class="btn btn-river" id="ts_submit">${isFinish ? 'Tour beenden' : 'Etappe abschließen'}</button>
        </div>
        <div id="ts_result" style="margin-top:10px"></div>
      </div>
    </div>`;
  const sheet = document.createElement('div');
  sheet.innerHTML = html;
  document.body.appendChild(sheet);

  const close = () => sheet.remove();
  document.getElementById('ts_cancel').onclick = close;
  document.getElementById('ts_submit').onclick = async () => {
    const dist = document.getElementById('ts_distance').value;
    if (!isFinish && !dist) {
      document.getElementById('ts_result').innerHTML = '<div style="color:var(--warn);font-size:.85rem">Distanz erforderlich.</div>';
      return;
    }
    const payload = {
      session_group_id: sgid,
      distance: dist,
    };
    if (tripId) payload.trip_id = tripId;  // nur diese eine Etappe (Nachtrag-Support)
    if (!isFinish) {
      payload.end_date = document.getElementById('ts_end_date').value || dStr;
      payload.end_time = document.getElementById('ts_end_time').value || tStr;
      payload.route_custom = document.getElementById('ts_route').value;
      // open_next_leg wird nicht mehr gesendet — das Backend oeffnet die naechste
      // Etappe automatisch, wenn nach dem Schliessen keine andere offen ist.
    } else {
      payload.end_date = dStr;
      payload.end_time = tStr;
    }
    try {
      await post('/api/fahrt/wanderfahrt.php?action=' + action, payload);
      toast(isFinish ? 'Tour beendet' : 'Etappe abgeschlossen', 'success');
      close();
      if (isFinish) {
        location.hash = '#/home';
      } else {
        // Liste neu laden — vielleicht ist die neue Etappe schon offen
        render(container);
      }
    } catch (err) {
      document.getElementById('ts_result').innerHTML = `<div style="color:var(--warn);font-size:.85rem">${escape(err.message || 'Fehler')}</div>`;
    }
  };
}

function escape(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function setupHeader(title) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.style.display = '';
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
    <span class="header-title">${title}</span>`;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}

