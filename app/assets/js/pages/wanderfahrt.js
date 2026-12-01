/**
 * Wanderfahrt-Etappen-Verwaltung (App)
 *
 * Zeigt aktive Wanderfahrt/Regatta/Trainingslager mit allen Etappen.
 * Jedes Crew-Mitglied (kein fester Leiter) kann:
 *   - Etappe fuer ALLE abschliessen (+optional naechste oeffnen)
 *   - Tour beenden
 *   - Plan (planned_distance / end_date) korrigieren
 *   - Seine EIGENE Etappe nachtraeglich korrigieren (Distanz/Strecke/Notiz)
 *
 * Berechtigung: User muss Crew an mind. einer Etappe der Tour sein.
 */
import { get, post } from '../api.js';
import { toast } from '../components/toast.js';

function escHtml(s) {
    return String(s == null ? '' : s)
        .replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function fmtDate(iso) {
    if (!iso) return '';
    const p = iso.substring(0, 10).split('-');
    return p.length === 3 ? `${p[2]}.${p[1]}.${p[0]}` : iso;
}
function fmtTime(t) { return t ? t.substring(0, 5) : ''; }

// Aktuelle Tour (fuer Datums-Grenzen in den Modals)
let _currentTour = null;

// Datums-Grenzen: ab Tour-Start, bis heute + 10 Tage. Liefert HTML-Attribute.
function dateBoundsAttrs() {
    const min = _currentTour && _currentTour.start_date ? _currentTour.start_date.substring(0, 10) : '';
    const max = new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10);
    return (min ? `min="${min}" ` : '') + `max="${max}"`;
}

function setupHeader(title) {
    const header = document.getElementById('screen-header');
    if (header) {
        header.style.display = '';
        header.innerHTML = `
            <button class="btn-icon" onclick="location.hash='#/home'" aria-label="Zurück">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
                    <polyline points="15 18 9 12 15 6"/>
                </svg>
            </button>
            <span class="header-title">${escHtml(title)}</span>
            <div style="width:38px"></div>`;
    }
    document.getElementById('page-container')?.classList.remove('no-header');
}

export async function render(container) {
    setupHeader('Wanderfahrt');
    container.innerHTML = `<div style="padding:24px;text-align:center;color:var(--ink3)">Lädt…</div>`;

    let data;
    try {
        data = await get('/api/fahrt/wanderfahrt.php?action=active');
    } catch (err) {
        container.innerHTML = `<div style="color:var(--warn);padding:24px;text-align:center">Fehler: ${escHtml(err.message ?? '')}</div>`;
        return;
    }

    if (!data || !data.active) {
        container.innerHTML = `
            <div style="padding:32px 24px;text-align:center">
                <div style="font-size:2.5rem;margin-bottom:12px">🗺️</div>
                <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;margin-bottom:8px">Keine aktive Wanderfahrt</div>
                <p style="font-size:.88rem;color:var(--ink2);line-height:1.5">
                    Sobald du an einer Wanderfahrt teilnimmst, erscheinen hier deine Etappen.
                </p>
            </div>`;
        return;
    }

    renderTour(container, data);
}

function renderTour(container, data) {
    const t = data.tour;
    _currentTour = t;   // fuer Datums-Grenzen in den Modals
    const legs = data.legs || [];
    const appUserId = data.app_user_id;

    // Status-Pills fuer Restzeit / Restkilometer
    let statusPills = '';
    if (data.remaining_days !== null) {
        const rd = data.remaining_days;
        const cls = rd < 0 ? 'warn' : rd <= 1 ? 'soon' : 'ok';
        const txt = rd < 0 ? `${Math.abs(rd)} Tag(e) über Plan` : rd === 0 ? 'Heute Endtermin' : `noch ${rd} Tag(e)`;
        statusPills += `<span class="wf-pill wf-pill--${cls}">${txt}</span>`;
    }
    if (data.remaining_km !== null) {
        const km = Math.round(data.remaining_km * 10) / 10;
        statusPills += `<span class="wf-pill wf-pill--ok">noch ${km.toFixed(1).replace('.', ',')} km</span>`;
    } else if (data.over_planned_km !== null && data.over_planned_km > 0) {
        const km = data.over_planned_km.toFixed(1).replace('.', ',');
        statusPills += `<span class="wf-pill wf-pill--warn">${km} km über Plan</span>`;
    }

    const typeIcon = { 'Wanderfahrt': '🗺️', 'Regatta': '🏁', 'Trainingslager': '🚣', 'Anderes': '📍' }[t.event_type] || '📍';

    container.innerHTML = `
        <style>
            .wf-card { background: var(--bg2, #fff); border-radius: 14px; padding: 16px; margin: 12px; box-shadow: 0 1px 4px rgba(0,0,0,.06); }
            .wf-pill { display:inline-block; padding:3px 10px; border-radius:12px; font-size:.75rem; font-weight:600; margin-right:6px; }
            .wf-pill--ok   { background:#dcfce7; color:#166534; }
            .wf-pill--soon { background:#fef3c7; color:#92400e; }
            .wf-pill--warn { background:#fee2e2; color:#991b1b; }
            .wf-leg { display:flex; gap:10px; padding:10px; border-radius:8px; background: var(--bg1, #fafafa); margin-bottom:8px; align-items:start; }
            .wf-leg--open { border-left:3px solid #f59e0b; }
            .wf-leg--done { border-left:3px solid #16a34a; }
            .wf-leg-status { font-size:1.2rem; }
            .wf-leg-body { flex:1; min-width:0; }
            .wf-leg-meta { font-size:.8rem; color:var(--ink2,#666); margin-top:2px; }
            .wf-leg-actions { display:flex; gap:6px; }
            .wf-btn { padding:8px 14px; border-radius:8px; border:0; font-weight:600; font-size:.85rem; cursor:pointer; }
            .wf-btn--primary { background: var(--river,#0d6efd); color:#fff; }
            .wf-btn--success { background: #16a34a; color:#fff; }
            .wf-btn--danger  { background:#dc2626; color:#fff; }
            .wf-btn--ghost   { background:transparent; border:1px solid #ccc; color:var(--ink,#333); }
            .wf-input { width:100%; padding:8px 10px; border:1px solid #ccc; border-radius:6px; font-size:.95rem; box-sizing:border-box; }
            .wf-row { margin-bottom:10px; }
            .wf-row label { display:block; font-size:.8rem; color:var(--ink2,#666); margin-bottom:4px; }
            .wf-section-title { font-size:.78rem; text-transform:uppercase; letter-spacing:.05em; color:var(--ink2,#666); margin: 14px 12px 6px; font-weight:600; }
        </style>

        <div class="wf-card">
            <div style="display:flex;align-items:start;gap:10px">
                <div style="font-size:2rem">${typeIcon}</div>
                <div style="flex:1;min-width:0">
                    <div style="font-family:var(--font-display);font-weight:700;font-size:1.1rem;line-height:1.3;word-wrap:break-word">${escHtml(t.name)}</div>
                    <div style="font-size:.82rem;color:var(--ink2,#666);margin-top:2px">
                        ${escHtml(t.event_type || '')}${t.location ? ' · ' + escHtml(t.location) : ''}
                    </div>
                </div>
            </div>
            <div style="margin-top:10px">${statusPills}</div>
            <div style="margin-top:10px;font-size:.85rem">
                Etappen: <strong>${legs.length}</strong> · Bisher: <strong>${data.total_km.toFixed(1).replace('.', ',')} km</strong>
                ${t.planned_distance ? ` von ${Number(t.planned_distance).toFixed(1).replace('.', ',')} km geplant` : ''}
            </div>
            <div style="margin-top:12px;display:flex;gap:6px;flex-wrap:wrap">
                <button class="wf-btn wf-btn--success" id="wfBtnLegFinish">Etappe abschließen</button>
                <button class="wf-btn wf-btn--danger" id="wfBtnFinishTour">Tour beenden</button>
                <button class="wf-btn wf-btn--ghost" id="wfBtnPlanUpdate">Plan ändern</button>
            </div>
        </div>

        <div class="wf-section-title">Etappen</div>
        <div class="wf-card">
            ${legs.length === 0 ? '<div style="color:var(--ink3,#999)">Noch keine Etappe vorhanden.</div>' : legs.map((leg, idx) => renderLeg(leg, idx, appUserId)).join('')}
        </div>

        <div id="wfModalContainer"></div>
    `;

    // Listener
    document.getElementById('wfBtnLegFinish').addEventListener('click', () => openLegFinishModal(t, data));
    document.getElementById('wfBtnFinishTour').addEventListener('click', () => openFinishTourModal(t, data));
    document.getElementById('wfBtnPlanUpdate').addEventListener('click', () => openPlanUpdateModal(t));
    document.querySelectorAll('.wf-leg-edit-btn').forEach(btn => {
        btn.addEventListener('click', () => {
            const tripId = parseInt(btn.dataset.tripId, 10);
            const leg = legs.find(l => parseInt(l.id, 10) === tripId);
            if (leg) openLegUpdateModal(leg);
        });
    });
}

function renderLeg(leg, idx, appUserId) {
    const done = parseInt(leg.is_completed, 10) === 1;
    const crewNames = (leg.crew || []).map(c => {
        if (c.first_name) return `${c.first_name} ${c.last_name}`;
        if (c.guest_display_name) return `<em>${escHtml(c.guest_display_name)}</em>`;
        if (c.member_name) return escHtml(c.member_name);
        return '';
    }).filter(Boolean).join(', ');
    const dateStr = leg.end_date
        ? `${fmtDate(leg.start_date)} ${fmtTime(leg.start_time)} – ${fmtDate(leg.end_date)} ${fmtTime(leg.end_time)}`
        : `${fmtDate(leg.start_date)} ${fmtTime(leg.start_time)} (offen)`;
    const dist = leg.distance ? `${Number(leg.distance).toFixed(1).replace('.', ',')} km` : '<em>—</em>';
    const editBtn = leg.is_user_crew
        ? `<button class="wf-btn wf-btn--ghost wf-leg-edit-btn" data-trip-id="${leg.id}" style="padding:4px 10px;font-size:.75rem">Korrigieren</button>`
        : '';

    return `
        <div class="wf-leg ${done ? 'wf-leg--done' : 'wf-leg--open'}">
            <div class="wf-leg-status">${done ? '✅' : '🕒'}</div>
            <div class="wf-leg-body">
                <div style="font-weight:600;font-size:.9rem">Etappe ${idx + 1}: ${dist}</div>
                <div class="wf-leg-meta">${dateStr}</div>
                <div class="wf-leg-meta">${escHtml(leg.route_custom || '—')} · ${escHtml(leg.boat_display || leg.boat_name || '')}</div>
                <div class="wf-leg-meta">Crew: ${crewNames || '<em>keine</em>'}</div>
            </div>
            <div class="wf-leg-actions">${editBtn}</div>
        </div>`;
}

// ── Modale ────────────────────────────────────────────────────

function showModal(title, bodyHtml, onSubmit, submitLabel = 'Speichern') {
    const wrap = document.getElementById('wfModalContainer');
    wrap.innerHTML = `
        <div class="wf-modal-backdrop" style="position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:2000;display:flex;align-items:flex-end;justify-content:center;padding:0">
            <div style="background:var(--bg2,#fff);width:100%;max-width:480px;border-radius:16px 16px 0 0;padding:18px 16px;max-height:85vh;overflow:auto">
                <div style="font-family:var(--font-display);font-size:1.05rem;font-weight:700;margin-bottom:12px">${escHtml(title)}</div>
                <div id="wfModalBody">${bodyHtml}</div>
                <div style="display:flex;gap:8px;margin-top:14px;justify-content:flex-end">
                    <button class="wf-btn wf-btn--ghost" id="wfModalCancel">Abbrechen</button>
                    <button class="wf-btn wf-btn--primary" id="wfModalSubmit">${escHtml(submitLabel)}</button>
                </div>
                <div id="wfModalResult" style="margin-top:10px"></div>
            </div>
        </div>`;
    document.getElementById('wfModalCancel').addEventListener('click', () => { wrap.innerHTML = ''; });
    document.getElementById('wfModalSubmit').addEventListener('click', async () => {
        try { await onSubmit(); } catch (e) {
            document.getElementById('wfModalResult').innerHTML = `<div style="color:var(--warn);font-size:.85rem">${escHtml(e.message || 'Fehler')}</div>`;
        }
    });
}

function openLegFinishModal(tour, data) {
    const today = new Date();
    const dStr = today.toISOString().slice(0, 10);
    const tStr = `${String(today.getHours()).padStart(2,'0')}:${String(today.getMinutes()).padStart(2,'0')}`;
    showModal('Etappe abschließen (für ALLE)', `
        <div class="wf-row">
            <label>Distanz Etappe (km) *</label>
            <input class="wf-input" id="wf_lf_distance" type="number" step="0.1" min="0" required>
        </div>
        <div class="wf-row">
            <label>Strecke (optional)</label>
            <input class="wf-input" id="wf_lf_route" type="text" placeholder="z.B. Passau – Linz">
        </div>
        <div class="wf-row" style="display:flex;gap:8px">
            <div style="flex:1"><label>Start-Datum</label><input class="wf-input" id="wf_lf_start_date" type="date" value="${dStr}" ${dateBoundsAttrs()}></div>
            <div style="flex:1"><label>Start-Zeit</label><input class="wf-input" id="wf_lf_start_time" type="time" value="08:00"></div>
        </div>
        <div class="wf-row" style="display:flex;gap:8px">
            <div style="flex:1"><label>Ende-Datum</label><input class="wf-input" id="wf_lf_end_date" type="date" value="${dStr}" ${dateBoundsAttrs()}></div>
            <div style="flex:1"><label>Ende-Zeit</label><input class="wf-input" id="wf_lf_end_time" type="time" value="${tStr}"></div>
        </div>
        <div style="font-size:.75rem;color:var(--ink2,#666);margin-bottom:8px">Bei Etappen über Mitternacht: Start-Datum auf den Vortag setzen.</div>
        <div style="font-size:.78rem;color:var(--ink2,#666);background:#f0f9ff;padding:8px;border-radius:6px">
            ℹ️ Schließt die Etappe für ALLE Crew-Mitglieder. Die nächste Etappe wird automatisch geöffnet, solange die Tour läuft. Komplett beenden über „Tour beenden".
        </div>
    `, async () => {
        const distance = document.getElementById('wf_lf_distance').value;
        if (!distance) throw new Error('Distanz erforderlich.');
        const payload = {
            session_group_id: tour.id,
            distance,
            start_date: document.getElementById('wf_lf_start_date').value,
            start_time: document.getElementById('wf_lf_start_time').value,
            end_date: document.getElementById('wf_lf_end_date').value,
            end_time: document.getElementById('wf_lf_end_time').value,
            route_custom: document.getElementById('wf_lf_route').value,
        };
        await post('/api/fahrt/wanderfahrt.php?action=leg_finish', payload);
        toast('Etappe abgeschlossen', 'success');
        document.getElementById('wfModalContainer').innerHTML = '';
        // Neu laden
        render(document.getElementById('page-container'));
    });
}

function openFinishTourModal(tour, data) {
    showModal('Tour beenden', `
        <p style="font-size:.88rem;color:var(--ink2,#666)">Schließt die gesamte Tour ab.</p>
        <div class="wf-row">
            <label>Distanz der letzten Etappe (km)</label>
            <input class="wf-input" id="wf_ft_distance" type="number" step="0.1" min="0" placeholder="km der gerade laufenden Etappe">
        </div>
        <div style="font-size:.78rem;color:var(--ink2,#666);background:#f0f9ff;padding:8px;border-radius:6px">
            ℹ️ Trägst du eine Distanz ein, wird die laufende Etappe damit abgeschlossen.
            Lässt du das Feld leer und du hast vorher bereits alle Etappen abgeschlossen,
            wird die automatisch geöffnete (noch nicht gefahrene) Etappe verworfen.
        </div>
    `, async () => {
        const payload = {
            session_group_id: tour.id,
            distance: document.getElementById('wf_ft_distance').value,
        };
        await post('/api/fahrt/wanderfahrt.php?action=finish_tour', payload);
        toast('Tour beendet', 'success');
        document.getElementById('wfModalContainer').innerHTML = '';
        location.hash = '#/home';
    }, 'Tour beenden');
}

function openLegUpdateModal(leg) {
    const startD = (leg.start_date || '').substring(0, 10);
    const startT = (leg.start_time || '').substring(0, 5);
    const endD   = (leg.end_date || '').substring(0, 10);
    const endT   = (leg.end_time || '').substring(0, 5);
    showModal(`Etappe ${fmtDate(leg.start_date)} korrigieren`, `
        <p style="font-size:.82rem;color:var(--ink2,#666)">Du änderst nur deinen eigenen Trip. Andere Crew-Mitglieder behalten ihre Daten.</p>
        <div class="wf-row">
            <label>Distanz (km)</label>
            <input class="wf-input" id="wf_lu_distance" type="number" step="0.1" min="0" value="${leg.distance ?? ''}">
        </div>
        <div class="wf-row" style="display:flex;gap:8px">
            <div style="flex:1"><label>Start-Datum</label><input class="wf-input" id="wf_lu_start_date" type="date" value="${startD}" ${dateBoundsAttrs()}></div>
            <div style="flex:1"><label>Start-Zeit</label><input class="wf-input" id="wf_lu_start_time" type="time" value="${startT}"></div>
        </div>
        <div class="wf-row" style="display:flex;gap:8px">
            <div style="flex:1"><label>Ende-Datum</label><input class="wf-input" id="wf_lu_end_date" type="date" value="${endD}" ${dateBoundsAttrs()}></div>
            <div style="flex:1"><label>Ende-Zeit</label><input class="wf-input" id="wf_lu_end_time" type="time" value="${endT}"></div>
        </div>
        <div class="wf-row">
            <label>Strecke</label>
            <input class="wf-input" id="wf_lu_route" type="text" value="${escHtml(leg.route_custom || '')}">
        </div>
        <div class="wf-row">
            <label>Notiz</label>
            <textarea class="wf-input" id="wf_lu_notes" rows="2">${escHtml(leg.comments || '')}</textarea>
        </div>
    `, async () => {
        const payload = {
            trip_id: leg.id,
            distance: document.getElementById('wf_lu_distance').value,
            start_date: document.getElementById('wf_lu_start_date').value,
            start_time: document.getElementById('wf_lu_start_time').value,
            end_date: document.getElementById('wf_lu_end_date').value,
            end_time: document.getElementById('wf_lu_end_time').value,
            route_custom: document.getElementById('wf_lu_route').value,
            comments: document.getElementById('wf_lu_notes').value,
        };
        await post('/api/fahrt/wanderfahrt.php?action=leg_update', payload);
        toast('Etappe aktualisiert', 'success');
        document.getElementById('wfModalContainer').innerHTML = '';
        render(document.getElementById('page-container'));
    });
}

function openPlanUpdateModal(tour) {
    showModal('Plan anpassen', `
        <div class="wf-row">
            <label>Geplantes Endedatum</label>
            <input class="wf-input" id="wf_pu_end_date" type="date" value="${tour.end_date || ''}">
        </div>
        <div class="wf-row">
            <label>Geplante Gesamtstrecke (km)</label>
            <input class="wf-input" id="wf_pu_planned_distance" type="number" step="0.1" min="0" value="${tour.planned_distance ?? ''}">
        </div>
        <p style="font-size:.78rem;color:var(--ink2,#666)">Wenn ihr unterwegs den Plan ändert (z.B. Wetterlage) — hier eintragen.</p>
    `, async () => {
        const payload = {
            session_group_id: tour.id,
            end_date: document.getElementById('wf_pu_end_date').value,
            planned_distance: document.getElementById('wf_pu_planned_distance').value,
        };
        await post('/api/fahrt/wanderfahrt.php?action=plan_update', payload);
        toast('Plan aktualisiert', 'success');
        document.getElementById('wfModalContainer').innerHTML = '';
        render(document.getElementById('page-container'));
    });
}
