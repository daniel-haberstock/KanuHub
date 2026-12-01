/**
 * Sheet "Fahrt beenden — <Boot>" (Mockup G).
 * Beenden darf, wer in der Crew sitzt oder in derselben Ausfahrt ist (Server prüft, fahrt.can_end).
 * Abbrechen (löschen) nur die eigene Fahrt.
 *
 *   openFahrtBeendenSheet(fahrt, { onDone, gruppe })
 *   fahrt  = Eintrag aus /api/fahrt/auf_dem_wasser.php
 *   gruppe = weitere offene Boote derselben Ausfahrt — können mit gleichen Werten mitbeendet werden
 */
import { get, post } from '../api.js';
import { toast } from './toast.js';
import { openSheet, confirmDialog, esc, dauerSeit } from './sheet.js';
import { gruppenTitel } from './wasser-gruppen.js';

// Gleiche Keys wie im Fahrtenbuch (fahrtenbuch_2/assets/js/end-trip.js)
const ERLEBNISSE = [
  ['alles-super', '⭐', 'Alles super'],
  ['wind', '💨', 'Starker Wind'],
  ['wellen', '🌊', 'Starke Wellen'],
  ['sonnenbrand', '☀️', 'Sonnenbrand'],
  ['regen', '🌧️', 'Nass durch Regen'],
  ['gekentert', '🛶', 'Gekentert'],
  ['stechmuecke', '🦟', 'Mückenstiche'],
  ['nebel', '🌫️', 'Nebel / Niesel'],
  ['gegenwind', '🌬️', 'Gegenwind'],
  ['neue-strecke', '🗺️', 'Neue Strecke'],
  ['sehr-anstrengend', '💪', 'Sehr anstrengend'],
];
const KM_CHIPS = [5, 8, 12, 18, 22, 34];

const kmText  = v => (v ? String(Math.round(v * 10) / 10).replace('.', ',') : '');
const kmParse = s => parseFloat(String(s ?? '').replace(',', '.')) || 0;
const nowHM   = () => { const d = new Date(); return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`; };

export function openFahrtBeendenSheet(fahrt, { onDone, gruppe = [] } = {}) {
  const crew = (fahrt.crew || []).map(c => c.name).join(', ');
  const andere = gruppe.filter(f => f.trip_id !== fahrt.trip_id);
  const st = {
    km: fahrt.route_km || 0,
    routeId: fahrt.route_id || null,
    routeText: fahrt.route_label || fahrt.route_custom || '',
    endTime: nowHM(),
    notes: '',
    exp: new Set(),
    routes: [],
    recent: [],
    mit: new Set(),         // trip_ids der Gruppe, die mitbeendet werden
  };

  const sh = openSheet({
    title: `Fahrt beenden — ${esc(fahrt.boat)}`,
    sub: `${esc(crew)} · seit ${esc(fahrt.since)} · ${dauerSeit(fahrt.since_ts)}`,
    body: '<div style="color:var(--ink3);padding:12px 0">Lädt…</div>',
  });

  get(`/api/fahrt/strecken.php?trip_id=${encodeURIComponent(fahrt.trip_id)}`)
    .then(d => { st.routes = d.routes || []; st.recent = d.recent || []; })
    .catch(() => {})
    .finally(render);

  function render() {
    sh.setBody(`
      ${st.recent.length ? `
        <div class="section-label" style="margin:4px 0 8px">Zuletzt gefahren</div>
        <div style="margin-bottom:14px">
          ${st.recent.map((r, i) => `
            <button type="button" class="row-card" data-recent="${i}" style="padding:10px 12px">
              <span style="font-size:1.1rem">📍</span>
              <span class="main"><span class="t">${esc(r.label)}</span></span>
              <span class="tag tag-free">${kmText(r.km)} km</span>
            </button>`).join('')}
        </div>` : ''}

      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label" for="fb-route">Strecke</label>
        <input id="fb-route" class="form-input" list="fb-route-list" value="${esc(st.routeText)}" placeholder="z.B. Zellerseerunde" autocomplete="off">
        <datalist id="fb-route-list">${st.routes.map(r => `<option value="${esc(r.label)}">`).join('')}</datalist>
      </div>

      <div style="display:grid;grid-template-columns:1fr auto;gap:12px;align-items:end;margin-bottom:8px">
        <div class="form-group">
          <label class="form-label" for="fb-km">Kilometer *</label>
          <div class="stepper">
            <button type="button" data-km-step="-1" aria-label="weniger">−</button>
            <input id="fb-km" class="form-input" inputmode="decimal" value="${kmText(st.km)}" placeholder="0">
            <button type="button" data-km-step="1" aria-label="mehr">+</button>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label" for="fb-end">Ende</label>
          <input id="fb-end" type="time" class="form-input" value="${st.endTime}" style="width:110px">
        </div>
      </div>
      <div class="pill-row" style="margin-bottom:14px">
        ${KM_CHIPS.map(k => `<button type="button" class="pill" data-km="${k}">${k} km</button>`).join('')}
      </div>

      <div class="form-group" style="margin-bottom:14px">
        <label class="form-label" for="fb-notes">Notizen zur Fahrt (optional)</label>
        <textarea id="fb-notes" class="form-textarea" rows="2" placeholder="Sonnenaufgang, Vollmondfahrt …">${esc(st.notes)}</textarea>
      </div>

      ${andere.length ? `
        <div class="section-label" style="margin-bottom:6px">👥 ${esc(gruppenTitel(fahrt.group_name, fahrt.route_label))} — mitbeenden</div>
        <div style="font-size:.78rem;color:var(--ink3);margin-bottom:8px">Gleiche Kilometer, Strecke und Endzeit für die angehakten Boote.</div>
        <div class="card card-sm" style="margin-bottom:14px;padding:4px 12px">
          <label style="display:flex;gap:10px;align-items:center;padding:8px 0;font-weight:600;border-bottom:1px solid var(--line)">
            <input type="checkbox" id="fb-mit-alle" ${st.mit.size === andere.length ? 'checked' : ''}> ${andere.length === 1 ? 'Das andere Boot' : `Alle ${andere.length} anderen Boote`}
          </label>
          ${andere.map(f => `
            <label style="display:flex;gap:10px;align-items:center;padding:8px 0">
              <input type="checkbox" data-mit="${f.trip_id}" ${st.mit.has(f.trip_id) ? 'checked' : ''}>
              <span style="flex:1;min-width:0"><strong>${esc(f.boat)}</strong><br>
                <span style="font-size:.78rem;color:var(--ink3)">${esc(f.crew.map(c => c.name).join(', '))}</span></span>
            </label>`).join('')}
        </div>` : ''}

      <div class="section-label" style="margin-bottom:8px">✨ Wie war's?</div>
      <div class="exp-grid">
        ${ERLEBNISSE.map(([k, ico, l]) => `<button type="button" class="pill${st.exp.has(k) ? ' active' : ''}" data-exp="${k}">${ico} ${l}</button>`).join('')}
      </div>
    `);
    sh.setFoot(`
      ${fahrt.mine ? `<button type="button" class="btn btn-danger-outline" id="fb-abort" style="flex:0 0 auto">⊗ Abbrechen</button>` : ''}
      <button type="button" class="btn btn-river" id="fb-submit">Fahrt beenden</button>
    `);
    bind();
  }

  function bind() {
    const $ = s => sh.el.querySelector(s);
    const kmIn = $('#fb-km');
    const routeIn = $('#fb-route');
    const updateSubmit = () => { $('#fb-submit').disabled = !(st.km > 0); };

    kmIn.addEventListener('input', () => {
      kmIn.value = kmIn.value.replace(/[^0-9.,]/g, '');
      st.km = kmParse(kmIn.value);
      updateSubmit();
    });
    sh.el.querySelectorAll('[data-km-step]').forEach(b => b.addEventListener('click', () => {
      st.km = Math.max(0, Math.round(st.km) + (+b.dataset.kmStep));
      kmIn.value = kmText(st.km);
      updateSubmit();
    }));
    sh.el.querySelectorAll('[data-km]').forEach(b => b.addEventListener('click', () => {
      st.km = +b.dataset.km;
      kmIn.value = kmText(st.km);
      updateSubmit();
    }));
    sh.el.querySelectorAll('[data-recent]').forEach(b => b.addEventListener('click', () => {
      const r = st.recent[+b.dataset.recent];
      st.routeId = r.route_id; st.routeText = r.label; st.km = r.km;
      routeIn.value = r.label; kmIn.value = kmText(r.km);
      updateSubmit();
    }));
    routeIn.addEventListener('input', () => {
      st.routeText = routeIn.value;
      const match = st.routes.find(r => r.label === routeIn.value);
      st.routeId = match ? match.id : null;
      if (match && !st.km) { st.km = match.km; kmIn.value = kmText(match.km); updateSubmit(); }
    });
    $('#fb-end').addEventListener('change', e => { st.endTime = e.target.value; });
    $('#fb-notes').addEventListener('input', e => { st.notes = e.target.value; });
    sh.el.querySelectorAll('[data-exp]').forEach(b => b.addEventListener('click', () => {
      const k = b.dataset.exp;
      st.exp.has(k) ? st.exp.delete(k) : st.exp.add(k);
      b.classList.toggle('active', st.exp.has(k));
    }));

    const alle = $('#fb-mit-alle');
    const mitBoxen = sh.el.querySelectorAll('[data-mit]');
    alle?.addEventListener('change', () => {
      mitBoxen.forEach(cb => { cb.checked = alle.checked; cb.checked ? st.mit.add(+cb.dataset.mit) : st.mit.delete(+cb.dataset.mit); });
    });
    mitBoxen.forEach(cb => cb.addEventListener('change', () => {
      cb.checked ? st.mit.add(+cb.dataset.mit) : st.mit.delete(+cb.dataset.mit);
      if (alle) alle.checked = st.mit.size === andere.length;
    }));

    $('#fb-submit').addEventListener('click', submit);
    $('#fb-abort')?.addEventListener('click', abort);
    updateSubmit();
  }

  async function submit() {
    const btn = sh.el.querySelector('#fb-submit');
    btn.disabled = true; btn.textContent = 'Speichere…';
    try {
      const r = await post('/api/fahrt/beenden.php', {
        trip_id: fahrt.trip_id,
        distance_km: st.km,
        end_time: st.endTime,
        route_id: st.routeId,
        route_custom: st.routeId ? null : st.routeText.trim(),
        experiences: [...st.exp],
        notes: st.notes.trim(),
        group_trip_ids: [...st.mit],
      });
      const names = (fahrt.crew || []).map(c => c.name.split(' ')[0]).join(', ');
      toast(r.group_ended
        ? `Fahrt und ${r.group_ended === 1 ? '1 weiteres Boot' : r.group_ended + ' weitere Boote'} beendet · je ${kmText(st.km)} km`
        : `Fahrt beendet · ${kmText(st.km)} km für ${names} eingetragen`, 'success', 4000);
      sh.close();
      onDone?.('beendet');
    } catch (err) {
      toast(err.message ?? 'Fehler beim Beenden', 'error');
      btn.disabled = false; btn.textContent = 'Fahrt beenden';
    }
  }

  async function abort() {
    const ok = await confirmDialog({
      title: 'Fahrt wirklich abbrechen?',
      text: `Die Fahrt mit <strong>${esc(fahrt.boat)}</strong> wird gelöscht und nicht ins Fahrtenbuch übernommen. Es werden keine Kilometer gutgeschrieben.`,
      note: 'Das lässt sich nicht rückgängig machen.',
      confirmLabel: 'Ja, Fahrt abbrechen',
    });
    if (!ok) return;
    try {
      await post('/api/fahrt/abbrechen.php', { trip_id: fahrt.trip_id });
      toast('Fahrt abgebrochen – nicht ins Fahrtenbuch übernommen.', 'info', 4000);
      sh.close();
      onDone?.('abgebrochen');
    } catch (err) {
      toast(err.message ?? 'Fehler beim Abbrechen', 'error');
    }
  }
}

