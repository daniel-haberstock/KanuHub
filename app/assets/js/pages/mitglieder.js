import { state } from '../app.js';
import { get, post } from '../api.js';
import { openDrawer } from '../components/drawer.js';
import { toast } from '../components/toast.js';
import { navigate } from '../router.js';

export async function render(container) {
  setupHeader();

  container.innerHTML = `
    <div style="padding:16px">
      <div id="mitglieder-gate" style="display:none"></div>
      <div id="mitglieder-content" style="display:none">
        <input id="mitglieder-search" class="form-input" type="search"
          placeholder="Suchen…" style="margin-bottom:14px">
        <div id="mitglieder-list"></div>
      </div>
    </div>
  `;

  try {
    const list = await get('/api/mitglieder/liste.php');
    showDirectory(list, container);
  } catch (err) {
    if (err.status === 403) {
      showGate(container);
    } else {
      const gate = document.getElementById('mitglieder-gate');
      if (gate) {
        gate.style.display = '';
        gate.innerHTML = `<div style="color:var(--warn)">Fehler beim Laden.</div>`;
      }
    }
  }
}

function showGate(container) {
  const gate = document.getElementById('mitglieder-gate');
  gate.style.display = '';
  gate.innerHTML = `
    <div class="card" style="text-align:center;padding:32px 24px">
      <div style="font-size:2.5rem;margin-bottom:12px">👥</div>
      <div style="font-family:var(--font-display);font-size:1.15rem;font-weight:700;margin-bottom:8px">Mitglieder-Verzeichnis</div>
      <p style="font-size:.88rem;color:var(--ink2);margin-bottom:8px;line-height:1.5">
        Du hast Zugriff auf das Verzeichnis <strong>nur, wenn du selbst sichtbar bist</strong>.
      </p>
      <p style="font-size:.85rem;color:var(--ink3);margin-bottom:20px;line-height:1.5">
        Schalte dich in den Einstellungen sichtbar, um die Liste zu sehen und selbst auffindbar zu sein.
      </p>
      <a href="#/einstellungen" class="btn btn-river" style="display:inline-block">Zu den Einstellungen</a>
    </div>
  `;
}

function showDirectory(list, container) {
  document.getElementById('mitglieder-content').style.display = '';

  let filtered = list;

  function renderList() {
    const el = document.getElementById('mitglieder-list');
    if (!filtered.length) {
      el.innerHTML = `<div style="color:var(--ink3)">Keine Einträge.</div>`;
      return;
    }
    const cards = filtered.map(m => {
      const showMail = !!m.email;
      const showTel  = !!m.telefon;
      const hasMailHidden = m.email_present && !m.email_sichtbar;
      const hasTelHidden  = m.telefon_present && !m.telefon_sichtbar;
      const isMe = +m.user_id === +state.user?.user_id;
      return `
        <div class="card" style="margin-bottom:10px;display:flex;gap:14px;align-items:flex-start">
          <div style="
            width:42px;height:42px;border-radius:50%;
            background:var(--river);color:#fff;
            display:flex;align-items:center;justify-content:center;
            font-family:var(--font-display);font-size:1.1rem;font-weight:700;flex-shrink:0
          ">${initials(m.name)}</div>
          <div style="flex:1;min-width:0">
            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap">
              <span style="font-weight:600;font-size:.95rem">${htmlEsc(m.name)}</span>
              ${m.rolle === 'vorstand' ? `<span class="badge badge-ok" style="font-size:.65rem">Vorstand</span>` : ''}
              ${showMail   ? iconBadge('mail') : ''}
              ${showTel    ? iconBadge('phone') : ''}
            </div>
            ${showMail ? `<div style="font-size:.8rem;color:var(--ink3);margin-top:4px">
              ${iconSvg('mail')} <a href="mailto:${htmlEsc(m.email)}" style="color:inherit">${htmlEsc(m.email)}</a></div>` : ''}
            ${showTel  ? `<div style="font-size:.8rem;color:var(--ink3);margin-top:2px">
              ${iconSvg('phone')} <a href="tel:${htmlEsc(m.telefon)}" style="color:inherit">${htmlEsc(m.telefon)}</a></div>` : ''}
            ${(!showMail && !showTel) ? `
              <div style="font-size:.78rem;color:var(--ink3);margin-top:4px;font-style:italic">
                ${hasMailHidden || hasTelHidden ? 'Kontakt nicht freigegeben' : 'Keine Kontaktdaten hinterlegt'}
              </div>` : ''}
          </div>
          ${!isMe ? `
            <button class="btn-icon dm-btn" data-user-id="${m.user_id}" title="Nachricht senden"
              style="flex-shrink:0;background:var(--foam);border:none;width:36px;height:36px;border-radius:50%;cursor:pointer;display:flex;align-items:center;justify-content:center">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="var(--river)" stroke-width="2"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            </button>
          ` : ''}
        </div>
      `;
    }).join('');

    el.innerHTML = cards;

    // DM-Buttons verdrahten
    el.querySelectorAll('.dm-btn').forEach(btn => {
      btn.addEventListener('click', async () => {
        const uid = parseInt(btn.dataset.userId, 10);
        btn.disabled = true;
        try {
          const r = await post('/api/chat/direkt.php', { user_id: uid });
          if (r?.kanal_id) {
            navigate('/chat?kanal=' + r.kanal_id);
          } else {
            toast('Direkt-Chat konnte nicht geöffnet werden', 'error');
          }
        } catch (err) {
          toast(err.message ?? 'Fehler', 'error');
        } finally {
          btn.disabled = false;
        }
      });
    });
  }

  renderList();

  document.getElementById('mitglieder-search')?.addEventListener('input', e => {
    const q = e.target.value.toLowerCase().trim();
    filtered = q ? list.filter(m => {
      const hay = [
        m.name || '',
        m.email || '',
        m.telefon || ''
      ].join(' ').toLowerCase();
      return hay.includes(q);
    }) : list;
    renderList();
  });
}

function iconBadge(type) {
  const color = type === 'mail' ? 'var(--current)' : 'var(--river)';
  return `<span style="display:inline-flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:50%;background:${color};color:#fff" title="${type === 'mail' ? 'E-Mail verfügbar' : 'Telefon verfügbar'}">${iconSvg(type, 11, '#fff')}</span>`;
}

function iconSvg(type, size = 13, color = 'var(--ink3)') {
  if (type === 'mail') return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="${color}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>`;
  return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="${color}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="vertical-align:-2px"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>`;
}

function initials(name) {
  return (name ?? '').split(' ').map(n => n[0] ?? '').join('').toUpperCase().slice(0, 2);
}

function htmlEsc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function setupHeader() {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.style.display = '';
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22">
        <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
      </svg>
    </button>
    <span class="header-title">Mitglieder</span>
  `;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}
