import { state } from '../app.js';
import { get, post } from '../api.js';
import { toast } from '../components/toast.js';
import { openDrawer } from '../components/drawer.js';

export async function render(container) {
  // Mode: ?id=X → Detail, sonst Auslösen
  const params = new URLSearchParams(location.hash.split('?')[1] ?? '');
  const id = parseInt(params.get('id') || '0', 10);

  if (id > 0) {
    await renderDetail(container, id);
  } else {
    await renderAusloesen(container);
  }
}

// ── AUSLÖSEN ───────────────────────────────────────────────────────────────
async function renderAusloesen(container) {
  setupBackHeader('SOS', () => history.back());

  // Auf-Fahrt-Check
  let aktiv = null;
  try {
    aktiv = await get('/api/fahrt/auf_fahrt.php');
  } catch {}

  if (!aktiv?.aktiv) {
    container.innerHTML = `
      <div style="padding:24px;text-align:center">
        <div style="font-size:3rem;margin-bottom:12px">🛟</div>
        <h2 style="font-family:var(--font-display)">SOS nur auf Fahrt</h2>
        <p style="color:var(--ink2);margin-top:8px">
          Du kannst SOS nur auslösen, wenn du gerade auf einer Fahrt bist oder eine Boots-Reservierung läuft.
        </p>
        <div style="font-size:.85rem;color:var(--ink3);margin-top:16px">
          Im echten Notfall: <a href="tel:112" style="font-weight:700;color:var(--warn);font-size:1.1rem">112 anrufen ☎</a>
        </div>
      </div>`;
    return;
  }

  let position = null;
  container.innerHTML = `
    <div style="padding:20px">
      <div class="card" style="background:#fff5f5;border-left:4px solid #b71c1c;margin-bottom:14px">
        <div style="font-weight:700;color:#b71c1c;font-size:1rem">🚨 SOS auslösen</div>
        <div style="font-size:.85rem;color:var(--ink2);margin-top:4px">
          Kontext: <strong>${escape(aktiv.kontext ?? '')}</strong>
        </div>
        <div style="font-size:.78rem;color:var(--ink3);margin-top:6px" id="pos-status">📍 Position wird ermittelt…</div>
      </div>

      <div class="card" style="margin-bottom:14px">
        <label class="form-label">Was ist passiert? (optional)</label>
        <textarea class="form-textarea" rows="3" id="kontext-input"
                  placeholder="z.B. Boot gekentert, brauche Hilfe"></textarea>
      </div>

      <button id="sos-btn"
        style="width:100%;padding:24px;background:#b71c1c;color:#fff;border:none;border-radius:12px;
               font-size:1.4rem;font-weight:700;cursor:pointer;user-select:none">
        🚨 3 Sek. drücken halten zum Auslösen
      </button>

      <div style="text-align:center;margin-top:20px;font-size:.85rem;color:var(--ink3)">
        Echter Notfall? <a href="tel:112" style="color:var(--warn);font-weight:700">112 direkt anrufen ☎</a>
      </div>
    </div>
  `;

  // Position holen (best-effort)
  if (navigator.geolocation) {
    navigator.geolocation.getCurrentPosition(
      pos => {
        position = { lat: pos.coords.latitude, lon: pos.coords.longitude, accuracy_m: Math.round(pos.coords.accuracy) };
        document.getElementById('pos-status').innerHTML = `📍 Position gefunden (±${position.accuracy_m}m)`;
      },
      err => {
        document.getElementById('pos-status').innerHTML = `⚠ Position nicht verfügbar (${err.message})`;
      },
      { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 }
    );
  } else {
    document.getElementById('pos-status').innerHTML = `⚠ Geolocation nicht unterstützt`;
  }

  // 3-Sek-Hold-Logik
  const btn = document.getElementById('sos-btn');
  let holdTimer = null;
  let holdStart = 0;

  const startHold = () => {
    holdStart = Date.now();
    btn.style.background = '#8a0000';
    btn.textContent = 'HALTEN…';
    holdTimer = setTimeout(() => {
      triggerSOS();
    }, 3000);
  };
  const stopHold = () => {
    if (holdTimer) clearTimeout(holdTimer);
    holdTimer = null;
    btn.style.background = '#b71c1c';
    btn.textContent = '🚨 3 Sek. drücken halten zum Auslösen';
  };

  btn.addEventListener('mousedown', startHold);
  btn.addEventListener('touchstart', startHold);
  btn.addEventListener('mouseup', stopHold);
  btn.addEventListener('mouseleave', stopHold);
  btn.addEventListener('touchend', stopHold);
  btn.addEventListener('touchcancel', stopHold);

  async function triggerSOS() {
    btn.disabled = true;
    btn.textContent = 'Sende SOS…';
    const kontext = document.getElementById('kontext-input').value.trim() || null;
    try {
      const r = await post('/api/sos/ausloesen.php', { ...(position ?? {}), kontext });
      toast(`SOS gesendet — ${r?.empfaenger ?? 0} Vorstands-Mitglieder benachrichtigt`, 'success');
      location.hash = '#/sos?id=' + r.sos_id;
    } catch (err) {
      btn.disabled = false;
      stopHold();
      toast(err.message ?? 'SOS-Fehler', 'error');
    }
  }
}

// ── DETAIL (Vorstand sieht alles, Auslöser sieht eigenen Status) ──────────
async function renderDetail(container, id) {
  setupBackHeader('SOS-Vorfall', () => history.back());
  container.innerHTML = `<div style="color:var(--ink3);text-align:center;padding:24px">Lädt…</div>`;

  let data;
  try {
    data = await get('/api/sos/detail.php?id=' + id);
  } catch (err) {
    container.innerHTML = `<div style="color:var(--warn);text-align:center;padding:24px">${escape(err.message ?? 'Fehler')}</div>`;
    return;
  }

  const isVorstand = state.user?.rolle === 'vorstand';
  const istEigen   = data.user_id === state.user?.user_id;
  const istBest    = !!data.bestaetigt_am;
  const istGelo    = !!data.geloest_am;

  container.innerHTML = `
    <div style="padding:16px">
      <div class="card" style="margin-bottom:14px;${istGelo ? 'opacity:.6' : 'border-left:4px solid #b71c1c'}">
        <div style="display:flex;justify-content:space-between;align-items:start">
          <div>
            <div style="font-weight:700;font-size:1.1rem;color:${istGelo ? 'var(--ink2)' : '#b71c1c'}">
              ${istGelo ? '✓ Gelöst' : (istBest ? '✓ Bestätigt' : '🚨 Aktiver SOS')}
            </div>
            <div style="font-size:.85rem;color:var(--ink3);margin-top:4px">
              ${new Date(data.erstellt_am).toLocaleString('de-DE')}
            </div>
          </div>
          ${data.aktive_trip_id ? `<span class="badge badge-river">Trip #${data.aktive_trip_id}</span>` : ''}
        </div>
        <div style="font-size:1.05rem;font-weight:600;margin-top:8px">${escape(data.user_name ?? '?')}</div>
        ${data.kontext ? `<div style="font-size:.9rem;color:var(--ink2);margin-top:6px;font-style:italic">„${escape(data.kontext)}"</div>` : ''}
      </div>

      ${data.lat && data.lon ? `
        <div class="card" style="margin-bottom:14px">
          <div class="section-label" style="margin-bottom:8px">Position</div>
          <div style="font-family:monospace;font-size:.85rem">${data.lat.toFixed(5)}, ${data.lon.toFixed(5)}</div>
          ${data.accuracy_m ? `<div style="font-size:.75rem;color:var(--ink3)">Genauigkeit: ±${data.accuracy_m}m</div>` : ''}
          <div style="margin-top:10px">
            <a href="https://www.openstreetmap.org/?mlat=${data.lat}&mlon=${data.lon}#map=16/${data.lat}/${data.lon}"
               target="_blank" class="btn btn-ghost btn-full">📍 Auf OpenStreetMap öffnen ↗</a>
            <a href="https://www.google.com/maps/search/?api=1&query=${data.lat},${data.lon}"
               target="_blank" class="btn btn-ghost btn-full" style="margin-top:6px">📍 Google Maps öffnen ↗</a>
          </div>
        </div>
      ` : `
        <div class="card" style="margin-bottom:14px;color:var(--warn)">⚠ Keine Position übermittelt</div>
      `}

      ${(isVorstand || istEigen) && data.user_tel ? `
        <a href="tel:${escape(data.user_tel)}" class="btn btn-river btn-full" style="margin-bottom:14px">
          ☎ ${escape(data.user_name ?? '')} anrufen — ${escape(data.user_tel)}
        </a>
      ` : ''}

      ${isVorstand && data.notfall_kontakte?.length ? `
        <div class="card" style="margin-bottom:14px">
          <div class="section-label" style="margin-bottom:10px">Notfall-Kontakte (${data.notfall_kontakte.length})</div>
          ${data.notfall_kontakte.map(k => `
            <a href="tel:${escape(k.telefon)}" class="btn btn-ghost btn-full" style="margin-bottom:6px;text-align:left">
              <div style="font-weight:700">${k.prio}. ${escape(k.name)}${k.beziehung ? ` <span style="font-weight:400;color:var(--ink3)">(${escape(k.beziehung)})</span>` : ''}</div>
              <div style="font-size:.85rem;color:var(--current)">☎ ${escape(k.telefon)}</div>
            </a>
          `).join('')}
        </div>
      ` : ''}

      ${isVorstand && !istBest && !istGelo ? `
        <button id="best-btn" class="btn btn-full" style="background:var(--ok);color:#fff;margin-bottom:8px">
          ✓ Bestätigen — Hilfe ist auf dem Weg
        </button>
      ` : ''}

      ${isVorstand && !istGelo ? `
        <div class="card" style="margin-bottom:14px">
          <label class="form-label">Vorfall lösen (mit Grund)</label>
          <input type="text" id="loesen-grund" class="form-input" placeholder="z.B. wohlbehalten zurück" style="margin-bottom:8px">
          <button id="loesen-btn" class="btn btn-ghost btn-full" style="color:var(--ink2)">Vorfall lösen</button>
        </div>
      ` : ''}

      ${istGelo ? `
        <div class="card" style="background:var(--foam)">
          <div style="font-weight:600">✓ Vorfall gelöst</div>
          <div style="font-size:.85rem;color:var(--ink3);margin-top:4px">${new Date(data.geloest_am).toLocaleString('de-DE')}</div>
          ${data.geloest_grund ? `<div style="font-size:.85rem;margin-top:4px;font-style:italic">„${escape(data.geloest_grund)}"</div>` : ''}
        </div>
      ` : ''}
    </div>
  `;

  document.getElementById('best-btn')?.addEventListener('click', async () => {
    try {
      await post('/api/sos/bestaetigen.php', { id });
      toast('SOS bestätigt', 'success');
      renderDetail(container, id);
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });
  document.getElementById('loesen-btn')?.addEventListener('click', async () => {
    const grund = document.getElementById('loesen-grund').value.trim();
    if (!confirm('Vorfall wirklich lösen?')) return;
    try {
      await post('/api/sos/loesen.php', { id, grund });
      toast('Vorfall gelöst', 'success');
      renderDetail(container, id);
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });
}

function escape(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function setupBackHeader(title, onBack) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.style.display = '';
  hdr.innerHTML = `
    <button class="btn-icon" id="back-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="15,18 9,12 15,6"/></svg></button>
    <span class="header-title">${title}</span>`;
  hdr.querySelector('#back-btn')?.addEventListener('click', onBack);
}
