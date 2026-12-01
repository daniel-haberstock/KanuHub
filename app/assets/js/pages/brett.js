import { state } from '../app.js';
import { get, post, del, upload } from '../api.js';
import { toast } from '../components/toast.js';
import { openDrawer } from '../components/drawer.js';

export async function render(container) {
  let allItems = [];
  let kategorien = [];
  let activeKat = '';

  // Header mit + Button (Closure-Variable activeKat verfuegbar)
  function applyHeader(title) {
    const hdr = document.getElementById('screen-header');
    if (!hdr) return;
    hdr.innerHTML = `
      <button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
      <span class="header-title">${title}</span>
    `;
    hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
    // + Button nur sichtbar, wenn eine Kategorie ausgewaehlt ist
    if (activeKat) {
      const btn = document.createElement('button');
      btn.id = 'add-brett-btn';
      btn.className = 'btn-icon';
      btn.title = 'Neuer Eintrag in dieser Kategorie';
      btn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>`;
      btn.addEventListener('click', () => showForm(null));
      hdr.appendChild(btn);
    }
  }

  applyHeader('Schwarzes Brett');

  container.innerHTML = `
    <div class="chip-scroll" id="brett-filters">
      <button class="chip active" data-kat-id="">Alle</button>
    </div>
    <div id="brett-list" style="padding:0 16px 16px">
      <div style="color:var(--ink3);padding:16px 0">Lädt…</div>
    </div>
    <div id="brett-detail" style="display:none;padding:16px"></div>
    <div id="brett-form-view" style="display:none;padding:16px"></div>
  `;

  // Kategorien laden
  try {
    kategorien = await get('/api/brett/kategorien.php');
    const filters = document.getElementById('brett-filters');
    kategorien.forEach(k => {
      const chip = document.createElement('button');
      chip.className = 'chip';
      chip.dataset.katId = k.id;
      chip.textContent = k.name;
      filters.appendChild(chip);
    });
  } catch {}

  document.getElementById('brett-filters')?.addEventListener('click', e => {
    const chip = e.target.closest('.chip');
    if (!chip) return;
    activeKat = chip.dataset.katId ?? '';
    document.querySelectorAll('#brett-filters .chip').forEach(c => c.classList.toggle('active', c === chip));
    applyHeader('Schwarzes Brett');  // + Button neu rendern (sichtbar/unsichtbar)
    renderList();
  });

  function renderList() {
    const el = document.getElementById('brett-list');
    const items = activeKat ? allItems.filter(i => String(i.kategorie_id) === activeKat) : allItems;
    if (!items.length) {
      el.innerHTML = `<div style="color:var(--ink3);padding:8px 0">Keine Einträge.</div>`;
      return;
    }
    el.innerHTML = items.map(item => {
      const isVerk = item.kategorie_typ === 'verkauf';
      return `
      <div class="card" style="margin-bottom:10px;cursor:pointer" data-item-id="${item.id}">
        <div style="display:flex;justify-content:space-between;align-items:flex-start">
          <span class="badge badge-neutral" style="font-size:.7rem">${item.kategorie_name ?? ''}</span>
          ${isVerk && item.preis != null ? `<span style="font-weight:700;color:var(--buoy)">${parseFloat(item.preis).toFixed(2)} €</span>` : ''}
        </div>
        <div style="font-weight:600;font-size:.95rem;margin:6px 0">${item.titel}</div>
        ${item.beschreibung ? `<div style="font-size:.82rem;color:var(--ink2)">${item.beschreibung.slice(0, 80)}…</div>` : ''}
        <div style="font-size:.75rem;color:var(--ink3);margin-top:6px">${formatDate(item.erstellt_am)}</div>
      </div>
    `;}).join('');

    el.addEventListener('click', e => {
      const card = e.target.closest('[data-item-id]');
      if (card) openDetail(allItems.find(i => String(i.id) === card.dataset.itemId));
    });
  }

  try {
    allItems = await get('/api/brett/eintraege.php');
    renderList();
  } catch {
    document.getElementById('brett-list').innerHTML = `<div style="color:var(--warn)">Fehler beim Laden.</div>`;
  }

  function openDetail(item) {
    if (!item) return;
    toggleViews('detail');
    setupBackHeader('Eintrag', () => { toggleViews('list'); applyHeader('Schwarzes Brett'); });
    renderDetailView(item, document.getElementById('brett-detail'),
      () => {
        allItems = allItems.filter(i => i.id !== item.id);
        toggleViews('list');
        renderList();
        applyHeader('Schwarzes Brett');
      },
      () => showForm(item)
    );
  }

  function showForm(item) {
    console.log('[brett] showForm called', { item, activeKat });
    toggleViews('form');
    setupBackHeader(item ? 'Bearbeiten' : 'Neuer Eintrag', () => {
      toggleViews('list');
      applyHeader('Schwarzes Brett');
    });
    // preselectKat: bei Neuanlage die aktuell gewaehlte Kategorie vorbelegen
    const preselectKat = item ? null : (activeKat || null);
    renderForm(item, kategorien, preselectKat, document.getElementById('brett-form-view'), async savedItem => {
      if (savedItem) {
        if (item) {
          allItems = allItems.map(i => i.id === savedItem.id ? { ...i, ...savedItem } : i);
        } else {
          const fresh = await get('/api/brett/eintraege.php').catch(() => []);
          allItems = fresh;
        }
        renderList();
      }
      toggleViews('list');
      applyHeader('Schwarzes Brett');
    });
  }

  function toggleViews(show) {
    document.getElementById('brett-list').style.display    = show === 'list'   ? '' : 'none';
    document.getElementById('brett-detail').style.display  = show === 'detail' ? '' : 'none';
    document.getElementById('brett-form-view').style.display = show === 'form' ? '' : 'none';
    document.getElementById('brett-filters').style.display = show === 'list'   ? '' : 'none';
  }
}

function renderDetailView(item, el, onDelete, onEdit) {
  const isVerk = item.kategorie_typ === 'verkauf';
  el.innerHTML = `
    <div style="margin-bottom:12px;display:flex;justify-content:space-between">
      <span class="badge badge-neutral">${item.kategorie_name ?? ''}</span>
      ${isVerk && item.preis != null ? `<span style="font-weight:700;color:var(--buoy)">${parseFloat(item.preis).toFixed(2)} €</span>` : ''}
    </div>
    <h2 style="font-family:var(--font-display);font-size:1.3rem;font-weight:700;margin-bottom:12px">${item.titel}</h2>
    ${item.bild_pfad ? `<img src="/api/uploads/bild.php?pfad=${encodeURIComponent(item.bild_pfad)}" data-lightbox="${encodeURIComponent(item.bild_pfad)}" style="width:100%;border-radius:12px;margin-bottom:12px;object-fit:cover;max-height:300px;cursor:zoom-in">` : ''}
    ${item.beschreibung ? `<p style="font-size:.9rem;color:var(--ink2);line-height:1.6;margin-bottom:12px">${item.beschreibung}</p>` : ''}
    ${isVerk && item.zustand ? `<p style="font-size:.85rem;color:var(--ink3)">Zustand: ${item.zustand}</p>` : ''}
    <div style="font-size:.75rem;color:var(--ink3);margin-top:12px">${formatDate(item.erstellt_am)}</div>
    ${canEdit(item) ? `
      <div style="display:flex;gap:10px;margin-top:16px">
        <button class="btn btn-ghost" id="edit-btn" style="flex:1">Bearbeiten</button>
        <button class="btn btn-ghost" id="delete-btn" style="color:var(--warn);border-color:var(--warn)">Löschen</button>
      </div>
    ` : ''}
  `;

  if (canEdit(item)) {
    el.querySelector('#edit-btn')?.addEventListener('click', () => onEdit?.());
    el.querySelector('#delete-btn')?.addEventListener('click', async () => {
      if (!confirm('Eintrag löschen?')) return;
      try {
        await del(`/api/brett/eintraege.php?id=${item.id}`);
        toast('Gelöscht', 'success');
        onDelete();
      } catch (err) { toast(err.message, 'error'); }
    });
  }
}

function renderForm(item, kategorien, preselectKat, el, onSave) {
  const selKat = item?.kategorie_id ?? preselectKat ?? '';
  const selKatObj = kategorien.find(k => String(k.id) === String(selKat));
  const isVerkauf = (selKatObj?.typ ?? 'text') === 'verkauf';
  el.innerHTML = `
    <form id="brett-form" enctype="multipart/form-data">
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Kategorie</label>
        <select class="form-select" name="kategorie_id" id="brett-kat-sel" required>
          ${kategorien.map(k => `<option value="${k.id}" data-typ="${k.typ ?? 'text'}"${String(selKat) === String(k.id) ? ' selected' : ''}>${k.name}</option>`).join('')}
        </select>
      </div>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Titel</label>
        <input class="form-input" name="titel" value="${item?.titel ?? ''}" required maxlength="255">
      </div>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label">Beschreibung</label>
        <textarea class="form-textarea" name="beschreibung" rows="4">${item?.beschreibung ?? ''}</textarea>
      </div>
      <div id="verkauf-fields" style="display:${isVerkauf ? 'grid' : 'none'};grid-template-columns:1fr 1fr;gap:10px;margin-bottom:12px">
        <div class="form-group">
          <label class="form-label">Preis (€)</label>
          <input class="form-input" name="preis" type="number" step="0.01" value="${item?.preis ?? ''}">
        </div>
        <div class="form-group">
          <label class="form-label">Zustand</label>
          <input class="form-input" name="zustand" value="${item?.zustand ?? ''}">
        </div>
      </div>
      <div class="form-group" style="margin-bottom:16px">
        <label class="form-label">Foto (optional)</label>
        ${item?.bild_pfad ? `
          <div id="bild-current" style="position:relative;margin-bottom:8px">
            <img src="/api/uploads/bild.php?pfad=${encodeURIComponent(item.bild_pfad)}" style="width:100%;border-radius:8px;max-height:200px;object-fit:cover">
            <label style="display:flex;align-items:center;gap:6px;margin-top:6px;font-size:.85rem;color:var(--ink2)">
              <input type="checkbox" name="bild_loeschen" value="1"> Foto entfernen
            </label>
          </div>
        ` : ''}
        <input class="form-input" type="file" name="bild" accept="image/*" capture="environment" id="bild-input">
        <img id="bild-preview" style="display:none;width:100%;border-radius:8px;margin-top:8px;max-height:200px;object-fit:cover">
      </div>
      <button type="submit" class="btn btn-river btn-full">Speichern</button>
    </form>
  `;

  el.querySelector('#bild-input')?.addEventListener('change', e => {
    const file = e.target.files[0];
    const prev = el.querySelector('#bild-preview');
    if (file && prev) {
      prev.src = URL.createObjectURL(file);
      prev.style.display = '';
    }
  });

  // Kategorie-Wechsel: Preis/Zustand nur bei Verkaufskategorien
  el.querySelector('#brett-kat-sel')?.addEventListener('change', e => {
    const opt = e.target.options[e.target.selectedIndex];
    const isVerk = opt?.dataset.typ === 'verkauf';
    const fields = el.querySelector('#verkauf-fields');
    if (fields) fields.style.display = isVerk ? 'grid' : 'none';
  });

  el.querySelector('#brett-form')?.addEventListener('submit', async e => {
    e.preventDefault();
    const fd = new FormData(e.currentTarget);
    if (!fd.get('preis')) fd.delete('preis');
    // Bild-Eintrag entfernen wenn leer (sonst sendet PHP eine leere Datei)
    const bildFile = fd.get('bild');
    if (bildFile && bildFile.size === 0) fd.delete('bild');
    try {
      if (item) {
        // Method-Override: POST mit _method=PUT, damit FormData (Bild) funktioniert
        fd.append('_method', 'PUT');
        await upload(`/api/brett/eintraege.php?id=${item.id}`, fd);
      } else {
        await upload('/api/brett/eintraege.php', fd);
      }
      toast('Gespeichert', 'success');
      onSave({});
    } catch (err) { toast(err.message, 'error'); }
  });
}

function canEdit(item) {
  const u = state.user;
  return u && (u.user_id === item.user_id || u.rolle === 'vorstand');
}

function formatDate(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleDateString('de-DE', { day: 'numeric', month: 'short', year: 'numeric' });
}

function setupBackHeader(title, onBack) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="back-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="15,18 9,12 15,6"/></svg></button>
    <span class="header-title">${title}</span>
  `;
  hdr.querySelector('#back-btn')?.addEventListener('click', onBack);
}
