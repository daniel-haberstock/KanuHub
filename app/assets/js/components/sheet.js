/**
 * Bottom-Sheet und Bestätigungsdialog (Design: Fahrtenbuch-Erweiterung 2026-10).
 *
 *   const sh = openSheet({ title, sub, body: '<html>', foot: '<html>' });
 *   sh.el        → .sheet (Container für querySelector)
 *   sh.close()
 *   sh.setBody(html) / sh.setFoot(html)
 *
 *   const ok = await confirmDialog({ title, text, note, confirmLabel, cancelLabel, danger });
 */

export function esc(s) {
  return String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

export function initials(name) {
  return String(name ?? '').trim().split(/\s+/).map(p => p[0] || '').join('').slice(0, 2).toUpperCase() || '?';
}

/** "1 Platz" / "2 Plätze" */
export function plaetze(n) {
  n = +n || 0;
  return `${n} ${n === 1 ? 'Platz' : 'Plätze'}`;
}

/** Dauer seit Unix-Timestamp (Sekunden) als "1 h 05 min" */
export function dauerSeit(ts) {
  const min = Math.max(0, Math.round((Date.now() / 1000 - ts) / 60));
  if (min < 60) return `${min} min`;
  return `${Math.floor(min / 60)} h ${String(min % 60).padStart(2, '0')} min`;
}

export function openSheet({ title = '', sub = '', body = '', foot = '', onClose = null } = {}) {
  const overlay = document.createElement('div');
  overlay.className = 'sheet-overlay';
  overlay.innerHTML = `
    <div class="sheet" role="dialog" aria-modal="true">
      <div class="sheet-grip"></div>
      <div class="sheet-head">
        <div style="min-width:0">
          <div class="sheet-title">${title}</div>
          ${sub ? `<div class="sheet-sub">${sub}</div>` : ''}
        </div>
        <button class="sheet-close" aria-label="Schließen">✕</button>
      </div>
      <div class="sheet-body">${body}</div>
      <div class="sheet-foot"${foot ? '' : ' hidden'}>${foot}</div>
    </div>`;
  document.body.appendChild(overlay);
  requestAnimationFrame(() => overlay.classList.add('open'));

  const sheet = overlay.querySelector('.sheet');
  let closed = false;
  const close = () => {
    if (closed) return;
    closed = true;
    overlay.classList.remove('open');
    setTimeout(() => overlay.remove(), 200);
    document.removeEventListener('keydown', onKey);
    onClose?.();
  };
  const onKey = e => { if (e.key === 'Escape') close(); };
  document.addEventListener('keydown', onKey);
  overlay.addEventListener('click', e => { if (e.target === overlay) close(); });
  overlay.querySelector('.sheet-close').addEventListener('click', close);

  return {
    el: sheet,
    close,
    setBody(html) { sheet.querySelector('.sheet-body').innerHTML = html; },
    setFoot(html) {
      const f = sheet.querySelector('.sheet-foot');
      f.innerHTML = html;
      f.hidden = !html;
    },
    setTitle(t, s) {
      sheet.querySelector('.sheet-title').innerHTML = t;
      if (s !== undefined) {
        let subEl = sheet.querySelector('.sheet-sub');
        if (!subEl) {
          subEl = document.createElement('div');
          subEl.className = 'sheet-sub';
          sheet.querySelector('.sheet-title').after(subEl);
        }
        subEl.innerHTML = s;
      }
    },
  };
}

export function confirmDialog({ title, text = '', note = '', confirmLabel = 'OK', cancelLabel = 'Zurück', danger = true, icon = '⚠' } = {}) {
  return new Promise(resolve => {
    const overlay = document.createElement('div');
    overlay.className = 'confirm-overlay';
    overlay.innerHTML = `
      <div class="confirm-box" role="alertdialog" aria-modal="true">
        ${danger ? `<div class="confirm-icon">${icon}</div>` : ''}
        <div class="confirm-title">${title}</div>
        ${text ? `<div class="confirm-text">${text}</div>` : ''}
        ${note ? `<div class="confirm-note">${note}</div>` : ''}
        <div class="confirm-actions">
          <button class="btn ${danger ? 'btn-danger' : 'btn-river'} btn-full" data-r="1">${confirmLabel}</button>
          <button class="btn btn-ghost btn-full" data-r="0">${cancelLabel}</button>
        </div>
      </div>`;
    document.body.appendChild(overlay);
    const done = r => { overlay.remove(); resolve(r); };
    overlay.addEventListener('click', e => {
      const b = e.target.closest('[data-r]');
      if (b) done(b.dataset.r === '1');
      else if (e.target === overlay) done(false);
    });
  });
}

