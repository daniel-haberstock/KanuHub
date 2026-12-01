import { get } from '../api.js';
import { openDrawer } from '../components/drawer.js';

export async function render(container) {
  setupHeader('Saison-Challenge');
  container.innerHTML = `<div style="color:var(--ink3);text-align:center;padding:24px">Lädt…</div>`;

  try {
    const c = await get('/api/challenge/aktuelle.php');
    if (!c.active) {
      container.innerHTML = `
        <div style="padding:32px 24px;text-align:center">
          <div style="font-size:2.5rem;margin-bottom:12px">🚣</div>
          <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;margin-bottom:8px">Keine aktive Challenge</div>
          <p style="font-size:.88rem;color:var(--ink2);line-height:1.5">
            Aktuell läuft keine Vereins-Challenge. Der Vorstand kann jederzeit eine neue starten.
          </p>
        </div>`;
      return;
    }
    container.innerHTML = renderChallenge(c);
  } catch (err) {
    container.innerHTML = `<div style="color:var(--warn);text-align:center;padding:24px">Fehler: ${escape(err.message ?? '')}</div>`;
  }
}

function renderChallenge(c) {
  const erreicht = c.prozent >= 100;
  const farbe = erreicht ? 'var(--ok)' : (c.prozent >= 75 ? 'var(--buoy)' : 'var(--current)');
  const einheit = c.metric === 'km' ? 'km' : (c.metric === 'fahrten' ? 'Fahrten' : 'Teilnehmer');

  return `
    <div style="background:linear-gradient(135deg,var(--river),var(--current));color:#fff;padding:20px 16px">
      <div style="font-size:.78rem;opacity:.75;text-transform:uppercase;letter-spacing:.08em">Vereins-Challenge</div>
      <div style="font-family:var(--font-display);font-size:1.4rem;font-weight:700;margin:4px 0">
        ${c.icon ? escape(c.icon) + ' ' : ''}${escape(c.titel)}
      </div>
      ${c.beschreibung ? `<div style="font-size:.88rem;opacity:.9;margin-top:4px">${escape(c.beschreibung)}</div>` : ''}
      <div style="font-size:.78rem;opacity:.8;margin-top:6px">
        ${new Date(c.saison_start).toLocaleDateString('de-DE')} – ${new Date(c.saison_ende).toLocaleDateString('de-DE')}
      </div>
    </div>

    <div style="padding:16px">
      <div class="card" style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:8px">
          <div>
            <div style="font-family:var(--font-display);font-size:2rem;font-weight:700;color:${farbe}">
              ${fmt(c.akt_wert)} <span style="font-size:.9rem;color:var(--ink3)">/ ${fmt(c.ziel_wert)} ${einheit}</span>
            </div>
            <div style="font-size:.85rem;color:var(--ink2)">${c.prozent}% erreicht</div>
          </div>
          ${erreicht ? '<span style="font-size:2rem">🏆</span>' : ''}
        </div>
        <div style="height:12px;background:var(--line);border-radius:6px;overflow:hidden">
          <div style="height:100%;width:${Math.min(100, c.prozent)}%;background:${farbe};transition:width .5s"></div>
        </div>
        <div style="display:flex;justify-content:space-between;font-size:.7rem;color:var(--ink3);margin-top:6px">
          <span>25%</span><span>50%</span><span>75%</span><span>100%</span>
        </div>
      </div>

      ${c.top?.length ? `
        <div class="card">
          <div class="section-label" style="margin-bottom:10px">Top-Beiträger</div>
          ${c.top.map((p, i) => `
            <div style="display:flex;align-items:center;gap:10px;padding:8px 0;${i < c.top.length-1 ? 'border-bottom:1px solid var(--line)' : ''}">
              <div style="font-family:var(--font-display);font-weight:700;color:var(--river);width:30px">${i+1}.</div>
              <div style="flex:1">${escape(p.first_name + ' ' + p.last_name)}</div>
              <div style="font-weight:600;color:var(--river)">${fmt(p.wert)} ${einheit}</div>
            </div>
          `).join('')}
        </div>
      ` : ''}
    </div>
  `;
}

function fmt(n) {
  if (n === null || n === undefined) return '–';
  return new Intl.NumberFormat('de-DE', { maximumFractionDigits: 0 }).format(Math.round(+n));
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
