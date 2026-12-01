/**
 * Sheet Boot-Detail (Mockup D): Status, Stabilität, Paddlergewicht, Hinweise,
 * Aktionen Fahrt starten / Reservieren / Schaden melden.
 *
 *   openBootDetailSheet(boat, { onReserve, onChanged })
 *   boat = Eintrag aus Fahrtenbuch boats/all.php (über Proxy "boote")
 */
import { navigate } from '../router.js';
import { openSheet, esc, plaetze } from './sheet.js';
import { openSchadenSheet } from './schaden-sheet.js';

export const STAB_LABEL = { 1: 'Sehr kippelig', 2: 'Kippelig', 3: 'Mittel', 4: 'Stabil', 5: 'Sehr stabil' };

export function stabBar(v) {
  if (!v) return '<div style="color:var(--ink3);font-size:.85rem">unbekannt</div>';
  return `<div class="stab">${[1, 2, 3, 4, 5].map(i => `<i class="${i <= v ? 'on' : ''}"></i>`).join('')}</div>
          <div class="stab-label">${STAB_LABEL[v]}</div>`;
}

export function openBootDetailSheet(boat, { onReserve, onChanged } = {}) {
  const locked = boat.status === 'damaged';
  const busy   = boat.status === 'onWater';
  const reserved = boat.status === 'reserved';

  const status = [];
  if (locked) status.push(`<div class="status-box locked">⛔ <div><strong>Gesperrt</strong>${boat.lock_reason ? ' · ' + esc(boat.lock_reason) : ''}</div></div>`);
  if (busy)   status.push(`<div class="status-box busy">🛶 <div>Gerade auf dem Wasser${boat.crew ? ' · ' + esc(boat.crew) : ''}${boat.since ? ' seit ' + esc(boat.since) : ''}</div></div>`);
  if (reserved) status.push(`<div class="status-box busy">📅 <div>Reserviert${boat.until ? ' bis ' + esc(boat.until) : ''}</div></div>`);
  if (!locked && boat.damage_reported) status.push(`<div class="status-box dmg">⚠ <div>Schaden gemeldet – wird vom Bootswart geprüft.</div></div>`);

  const sh = openSheet({
    title: esc(boat.name),
    sub: `${esc(boat.type_full ?? '')} · ${plaetze(boat.seats)}`,
    body: `
      ${status.join('')}
      <div class="info-tiles">
        <div class="info-tile"><div class="k">Stabilität</div>${stabBar(boat.stability)}</div>
        <div class="info-tile"><div class="k">Paddlergewicht</div><div class="v">${esc(boat.paddler_weight || '–')}</div></div>
      </div>
      ${boat.handling_notes ? `<div class="hint-box"><strong>Hinweise zur Handhabung</strong>\n${esc(boat.handling_notes)}</div>` : ''}
    `,
    foot: `
      <div style="display:flex;flex-direction:column;gap:8px;width:100%">
        <button type="button" class="btn btn-go btn-full" id="bd-start" ${locked || busy ? 'disabled' : ''}>▶ Fahrt starten</button>
        ${boat.is_club_boat ? `<div style="display:flex;gap:8px">
          <button type="button" class="btn btn-ghost" id="bd-res" style="flex:1" ${locked ? 'disabled' : ''}>📅 Reservieren</button>
          <button type="button" class="btn btn-danger-outline" id="bd-dmg" style="flex:1">⚠ Schaden melden</button>
        </div>` : `<div style="font-size:.78rem;color:var(--ink3);text-align:center">Privatboot – Reservierung und Schadensmeldung nur bei Vereinsbooten.</div>`}
      </div>`,
  });

  sh.el.querySelector('#bd-start').addEventListener('click', () => {
    sh.close();
    try { sessionStorage.setItem('kh_wizard_prefill', JSON.stringify({ boat_kind: boat.is_club_boat ? 'club' : 'own', boat_id: boat.id })); } catch { /* ohne Vorbelegung */ }
    navigate('/fahrt-starten');
  });
  // Reservieren / Schaden melden nur bei Vereinsbooten (Privatboote: nicht unsere Zuständigkeit)
  sh.el.querySelector('#bd-res')?.addEventListener('click', () => { sh.close(); onReserve?.(boat); });
  sh.el.querySelector('#bd-dmg')?.addEventListener('click', () => {
    sh.close();
    openSchadenSheet({ id: boat.id, name: boat.name }, { onDone: onChanged });
  });
}

