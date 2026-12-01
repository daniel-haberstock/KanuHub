/**
 * Sheet "Schaden melden" (Mockup H).
 *   openSchadenSheet(boat, { onDone })   boat = {id, name}
 */
import { state } from '../app.js';
import { api } from '../api.js';
import { toast } from './toast.js';
import { openSheet, esc } from './sheet.js';

const KATEGORIEN = ['Rumpf', 'Cockpit', 'Sitz', 'Steuer', 'Paddel', 'Sonstiges'];

export function openSchadenSheet(boat, { onDone } = {}) {
  let kategorie = null;
  let foto = null;

  const sh = openSheet({
    title: 'Schaden melden',
    sub: esc(boat.name),
    body: `
      <div class="section-label" style="margin-bottom:8px">Was ist betroffen? *</div>
      <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:6px;margin-bottom:14px">
        ${KATEGORIEN.map(k => `<button type="button" class="pill danger" data-kat="${k}" style="border-radius:12px;padding:10px 6px">${k}</button>`).join('')}
      </div>

      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label" for="sd-desc">Beschreibung *</label>
        <textarea id="sd-desc" class="form-textarea" rows="3" placeholder="Was genau ist beschädigt?"></textarea>
      </div>

      <label class="setting-row" style="padding-top:0">
        <span class="lbl">Boot ist <strong>nicht mehr benutzbar</strong><br>
          <span style="font-size:.76rem;color:var(--ink3)">Nur bei echter Gefahr – sonst entscheidet der Bootswart</span></span>
        <span class="toggle"><input type="checkbox" id="sd-unusable"><span></span></span>
      </label>

      <input type="file" id="sd-foto" accept="image/jpeg,image/png,image/webp" capture="environment" hidden>
      <button type="button" class="dashed-btn" id="sd-foto-btn" style="margin:6px 0 12px">+ Foto hinzufügen (optional)</button>

      <div class="form-group" style="margin-bottom:10px">
        <label class="form-label">Gemeldet von</label>
        <input class="form-input" value="${esc(state.user?.name ?? '')}" disabled>
      </div>
      <div style="font-size:.78rem;color:var(--ink3);line-height:1.45">
        Die Meldung geht ans Fahrtenbuch. Ob das Boot gesperrt wird, entscheidet der Bootswart.
      </div>`,
    foot: `<button type="button" class="btn btn-danger" id="sd-submit">⚠ Schaden melden</button>`,
  });

  const $ = s => sh.el.querySelector(s);
  sh.el.querySelectorAll('[data-kat]').forEach(b => b.addEventListener('click', () => {
    kategorie = b.dataset.kat;
    sh.el.querySelectorAll('[data-kat]').forEach(x => x.classList.toggle('active', x === b));
  }));
  $('#sd-foto-btn').addEventListener('click', () => $('#sd-foto').click());
  $('#sd-foto').addEventListener('change', e => {
    foto = e.target.files[0] || null;
    $('#sd-foto-btn').textContent = foto ? '✓ 1 Foto angehängt' : '+ Foto hinzufügen (optional)';
  });

  $('#sd-submit').addEventListener('click', async () => {
    const desc = $('#sd-desc').value.trim();
    if (!kategorie) { toast('Bitte auswählen, was betroffen ist', 'error'); return; }
    if (!desc)      { toast('Bitte den Schaden kurz beschreiben', 'error'); return; }
    const btn = $('#sd-submit');
    btn.disabled = true; btn.textContent = 'Sende…';
    const fd = new FormData();
    fd.append('boat_id', boat.id);
    fd.append('category', kategorie);
    fd.append('description', desc);
    fd.append('unusable', $('#sd-unusable').checked ? '1' : '0');
    if (foto) fd.append('photo', foto);
    try {
      const r = await api('POST', '/api/schaden/melden.php', fd);
      toast(r?.locked ? 'Schaden gemeldet – Boot ist gesperrt.' : 'Schaden gemeldet – danke!', 'success');
      sh.close();
      onDone?.();
    } catch (err) {
      toast(err.message ?? 'Fehler beim Melden', 'error');
      btn.disabled = false; btn.textContent = '⚠ Schaden melden';
    }
  });
}

