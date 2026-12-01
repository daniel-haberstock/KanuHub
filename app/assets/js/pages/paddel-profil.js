/**
 * "Mein Paddel-Profil" (Mockup J) — Angaben für "Paddelpartner finden".
 */
import { get, post } from '../api.js';
import { openDrawer } from '../components/drawer.js';
import { toast } from '../components/toast.js';
import { esc, initials } from '../components/sheet.js';

export async function render(container) {
  setupHeader('Mein Paddel-Profil');
  container.innerHTML = `<div style="padding:24px;color:var(--ink3);text-align:center">Lädt…</div>`;
  let p;
  try { p = await get('/api/profil/paddel.php'); }
  catch (err) {
    container.innerHTML = `<div style="padding:24px;color:var(--warn)">${esc(err.message || 'Fehler beim Laden')}</div>`;
    return;
  }
  const o = p.optionen;
  const year = new Date().getFullYear();

  const toggle = (id, on, label) => `
    <label class="setting-row"><span class="lbl">${label}</span>
      <span class="toggle"><input type="checkbox" id="${id}" ${on ? 'checked' : ''}><span></span></span></label>`;
  const multi = (name, opts, sel) => `<div class="pill-row">${opts.map(([v, l]) =>
    `<button type="button" class="pill${sel.includes(v) ? ' active' : ''}" data-multi="${name}" data-v="${esc(v)}">${esc(l)}</button>`).join('')}</div>`;

  container.innerHTML = `
    <div style="padding:16px">
      <div class="card" style="display:flex;gap:12px;align-items:center;margin-bottom:14px">
        <span class="avatar" style="width:48px;height:48px;font-size:1rem">${initials(p.name)}</span>
        <div><strong>${esc(p.name)}</strong>
          <div style="font-size:.8rem;color:var(--ink3)">Diese Angaben sehen andere unter „Paddelpartner finden“.</div></div>
      </div>

      ${p.ausgeblendet
        ? `<div class="status-box locked">🙈 <div><strong>Du bist ausgeblendet</strong> – nur ein Admin kann das ändern.</div></div>`
        : `<div class="status-box ok">👁 <div><strong>Du bist sichtbar</strong> für andere Mitglieder unter „Paddelpartner finden“.</div></div>`}

      <div class="section-label" style="margin:16px 0 6px">Erfahrung</div>
      <div class="card">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <div class="form-group"><label class="form-label" for="pf-ps">Ich paddle seit</label>
            <input id="pf-ps" class="form-input" type="number" min="1940" max="${year}" value="${p.paddelt_seit ?? ''}" placeholder="${year - 5}"></div>
          <div class="form-group"><label class="form-label" for="pf-vs">Im Verein seit</label>
            <input id="pf-vs" class="form-input" type="number" min="1940" max="${year}" value="${p.verein_seit ?? ''}" placeholder="${year - 2}"></div>
        </div>
        ${toggle('pf-vss', p.verein_seit_sichtbar, 'Vereinsjahre für andere sichtbar')}
      </div>

      <div class="section-label" style="margin:16px 0 6px">Kontakt</div>
      <div class="card">
        <div class="form-group"><label class="form-label" for="pf-tel">Telefon</label>
          <input id="pf-tel" class="form-input" type="tel" value="${esc(p.telefon ?? '')}" placeholder="+49 …"></div>
        ${toggle('pf-tfp', p.telefon_fuer_partner, 'Telefonnummer für Paddelpartner sichtbar')}
        <div class="form-group"><label class="form-label">E-Mail</label>
          <input class="form-input" value="${esc(p.email ?? '–')}" disabled></div>
        ${toggle('pf-efp', p.email_fuer_partner, 'E-Mail für andere anzeigen')}
      </div>

      <div class="section-label" style="margin:16px 0 6px">Wann bist du meistens unterwegs?</div>
      <div class="card" style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
        <div class="form-group"><label class="form-label" for="pf-zw">Unter der Woche ab</label>
          <input id="pf-zw" class="form-input" type="time" value="${p.zeit_woche ?? ''}"></div>
        <div class="form-group"><label class="form-label" for="pf-zwe">Am Wochenende ab</label>
          <input id="pf-zwe" class="form-input" type="time" value="${p.zeit_wochenende ?? ''}"></div>
      </div>

      <div class="section-label" style="margin:16px 0 6px">Was suchst du? <span style="text-transform:none;letter-spacing:0;font-weight:500">(mehrere möglich)</span></div>
      ${multi('ziele', Object.entries(o.ziele), p.ziele)}

      <div class="section-label" style="margin:16px 0 6px">Tempo</div>
      <div class="segment" id="pf-tempo">${Object.entries(o.tempo).map(([v, l]) =>
        `<button type="button" data-tempo="${v}" class="${p.tempo === v ? 'active' : ''}">${l}</button>`).join('')}</div>

      <div class="section-label" style="margin:16px 0 6px">Liebste Bootsklassen</div>
      ${multi('bootsklassen', o.bootsklassen.map(k => [k, k]), p.bootsklassen)}

      <div class="section-label" style="margin:16px 0 6px">Über mich (optional)</div>
      <textarea id="pf-bio" class="form-textarea" maxlength="500" rows="3" placeholder="Was andere Paddler über dich wissen sollten …">${esc(p.bio ?? '')}</textarea>

      <div style="font-size:.78rem;color:var(--ink3);margin:10px 0">Deine Privatboote verwaltest du im Fahrtenbuch unter Profil → Meine Boote.</div>
      <button class="btn btn-river btn-full" id="pf-save" style="margin:6px 0 24px;min-height:50px">Profil speichern</button>
    </div>`;

  const sel = { ziele: new Set(p.ziele), bootsklassen: new Set(p.bootsklassen) };
  let tempo = p.tempo;
  container.querySelectorAll('[data-multi]').forEach(b => b.addEventListener('click', () => {
    const set = sel[b.dataset.multi]; const v = b.dataset.v;
    set.has(v) ? set.delete(v) : set.add(v);
    b.classList.toggle('active', set.has(v));
  }));
  container.querySelectorAll('[data-tempo]').forEach(b => b.addEventListener('click', () => {
    tempo = tempo === b.dataset.tempo ? null : b.dataset.tempo;
    container.querySelectorAll('[data-tempo]').forEach(x => x.classList.toggle('active', x.dataset.tempo === tempo));
  }));

  const $ = s => container.querySelector(s);
  $('#pf-save').addEventListener('click', async () => {
    const btn = $('#pf-save');
    btn.disabled = true; btn.textContent = 'Speichere…';
    try {
      await post('/api/profil/paddel.php', {
        paddelt_seit: $('#pf-ps').value || null,
        verein_seit: $('#pf-vs').value || null,
        verein_seit_sichtbar: $('#pf-vss').checked,
        telefon: $('#pf-tel').value,
        telefon_fuer_partner: $('#pf-tfp').checked,
        email_fuer_partner: $('#pf-efp').checked,
        zeit_woche: $('#pf-zw').value || null,
        zeit_wochenende: $('#pf-zwe').value || null,
        ziele: [...sel.ziele],
        tempo,
        bootsklassen: [...sel.bootsklassen],
        bio: $('#pf-bio').value,
      });
      toast('Profil gespeichert', 'success');
    } catch (err) {
      toast(err.message ?? 'Fehler beim Speichern', 'error');
    } finally {
      btn.disabled = false; btn.textContent = 'Profil speichern';
    }
  });
}

function setupHeader(title) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
    <span class="header-title">${title}</span>`;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}
