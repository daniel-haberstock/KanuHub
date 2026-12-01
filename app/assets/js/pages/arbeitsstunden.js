import { get } from '../api.js';
import { openDrawer } from '../components/drawer.js';

export async function render(container) {
  setupHeader('Arbeitsstunden');
  container.innerHTML = `<div style="color:var(--ink3);text-align:center;padding:24px">Lädt…</div>`;

  try {
    const d = await get('/api/arbeitsstunden/eigene.php');
    container.innerHTML = renderPage(d);
  } catch (err) {
    if (String(err.message).includes('404') || String(err.message).includes('deaktiviert')) {
      container.innerHTML = `<div style="padding:24px;color:var(--ink3);text-align:center">Modul nicht aktiv.</div>`;
    } else {
      container.innerHTML = `<div style="color:var(--warn);text-align:center;padding:24px">Fehler: ${escape(err.message ?? '')}</div>`;
    }
  }
}

function renderPage(d) {
  const erreicht = d.ist >= d.soll;
  const pct = d.soll > 0 ? Math.min(100, Math.round(d.ist / d.soll * 100)) : 0;
  const farbe = erreicht ? 'var(--ok)' : (pct >= 60 ? 'var(--current)' : 'var(--buoy)');

  return `
    <div style="padding:16px">
      <div class="card" style="margin-bottom:16px">
        <div style="display:flex;justify-content:space-between;align-items:baseline">
          <div>
            <div style="font-family:var(--font-display);font-size:2rem;font-weight:700;color:${farbe}">
              ${d.ist}<span style="font-size:1rem;color:var(--ink3)"> / ${d.soll} h</span>
            </div>
            <div style="font-size:.78rem;color:var(--ink3)">Arbeitsstunden ${d.jahr}</div>
          </div>
          ${erreicht
            ? '<span class="badge" style="background:var(--ok);color:#fff">✓ erfüllt</span>'
            : `<div style="text-align:right">
                 <div style="font-weight:700;color:var(--warn)">${d.differenz} h fehlen</div>
                 ${d.ausgleich_eur > 0 ? `<div style="font-size:.75rem;color:var(--ink3)">≈ ${d.ausgleich_eur.toFixed(2)} € Ausgleich</div>` : ''}
               </div>`}
        </div>
        <div style="height:8px;background:var(--line);border-radius:4px;margin-top:10px;overflow:hidden">
          <div style="height:100%;width:${pct}%;background:${farbe};transition:width .5s"></div>
        </div>
      </div>

      ${d.eintraege?.length ? `
        <div class="card">
          <div class="section-label" style="margin-bottom:10px">Deine Einträge (${d.eintraege.length})</div>
          ${d.eintraege.map(e => `
            <div style="display:flex;gap:12px;padding:10px 0;border-bottom:1px solid var(--line)">
              <div style="font-family:var(--font-display);font-size:1.1rem;font-weight:700;color:var(--river);min-width:50px">
                ${(+e.hours).toFixed(1)}<span style="font-size:.7rem;color:var(--ink3)">h</span>
              </div>
              <div style="flex:1;min-width:0">
                <div style="font-size:.85rem;font-weight:600">${escape(e.description ?? '')}</div>
                <div style="font-size:.72rem;color:var(--ink3);margin-top:2px">
                  ${new Date(e.work_date).toLocaleDateString('de-DE')}${e.work_leader ? ' · Leitung: ' + escape(e.work_leader) : ''}
                </div>
              </div>
            </div>
          `).join('')}
        </div>
      ` : `
        <div class="card" style="text-align:center;color:var(--ink3);padding:24px">
          Noch keine Einträge in ${d.jahr}.<br>
          Trage deine Arbeitsstunden im Vereinshaus am Fahrtenbuch-PC ein.
        </div>
      `}
    </div>
  `;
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
