/**
 * Medien teilen — Bilder/Videos für die Öffentlichkeitsarbeit sammeln.
 *   #/medien              → Ordnerliste (Sammelordner + eigene Ordner)
 *   #/medien?ordner=N     → Ordner mit Upload, eigenem Beitrag und Dateien
 * Daten: api/medien/ordner.php · Upload: components/medien-upload.js · Dateien: api/medien/datei.php
 */
import { get, post } from '../api.js';
import { openDrawer } from '../components/drawer.js';
import { toast } from '../components/toast.js';
import { openSheet, confirmDialog, esc } from '../components/sheet.js';
import { medienUpload } from '../components/medien-upload.js';

const VERWENDUNG = [['webseite', 'Webseite'], ['social', 'Social Media'], ['presse', 'Pressearbeit'], ['intern', 'Nur intern']];
const KANAL_LABEL = Object.fromEntries(VERWENDUNG);

const groesse = b => {
  const e = ['B', 'KB', 'MB', 'GB']; let i = 0; b = +b || 0;
  while (b >= 1024 && i < 3) { b /= 1024; i++; }
  return `${b.toLocaleString('de-DE', { maximumFractionDigits: i >= 2 ? 1 : 0 })} ${e[i]}`;
};
const datumDE = d => d ? new Date(d.replace(' ', 'T')).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' }) : '';
const zeitDE = d => d ? new Date(d.replace(' ', 'T')).toLocaleString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';
const thumbUrl = id => `/api/medien/datei.php?id=${id}&art=thumb`;

let ansichtAlle = false;   // Vorstand: alle Ordner statt nur die eigenen/sichtbaren
let abmelden = null;       // Upload-Abo der Detailansicht

export async function render(container) {
  abmelden?.(); abmelden = null;
  const q = new URLSearchParams(location.hash.split('?')[1] || '');
  const oid = +q.get('ordner') || 0;
  setupHeader(oid ? 'Medien' : 'Medien teilen', oid);
  if (oid) return renderOrdner(container, oid);
  return renderListe(container);
}

// ── Ordnerliste ───────────────────────────────────────────────────
async function renderListe(container) {
  container.innerHTML = `<div style="padding:16px;color:var(--ink3)">Lädt…</div>`;
  let d;
  try { d = await get('/api/medien/ordner.php' + (ansichtAlle ? '?alle=1' : '')); }
  catch (e) { container.innerHTML = `<div style="padding:16px;color:var(--warn)">${esc(e.message)}</div>`; return; }

  const sammel  = d.ordner.filter(o => o.typ === 'sammel' && o.offen);
  const zu      = d.ordner.filter(o => o.typ === 'sammel' && !o.offen);
  const meine   = d.ordner.filter(o => o.typ === 'eigen' && o.mein);
  const fremde  = d.ordner.filter(o => o.typ === 'eigen' && !o.mein);

  container.innerHTML = `
    <div style="padding:12px 16px 16px">
      ${d.vorstand ? `<div class="segment" id="md-ansicht" style="margin-bottom:12px">
        <button data-alle="0" class="${ansichtAlle ? '' : 'active'}">Für mich</button>
        <button data-alle="1" class="${ansichtAlle ? 'active' : ''}">Alle (Vorstand)</button>
      </div>` : ''}
      <div class="card" style="margin-bottom:14px;background:linear-gradient(135deg,var(--current),var(--river));color:#fff;border:none">
        <div style="font-family:var(--font-display);font-weight:800;font-size:1.1rem">📷 Zeig, was wir alles machen!</div>
        <div style="font-size:.86rem;line-height:1.5;margin-top:6px;opacity:.95">
          Hilf uns, den Verein nach außen zu präsentieren – auf der Webseite, in der Zeitung und auf Social Media.
          Deine schönsten Bilder und Videos von Ausfahrten, Training, Festen und Arbeitsdiensten
          landen hier direkt beim Vorstand – in voller Qualität, ohne Umweg über Chats.
        </div>
        <div style="font-size:.76rem;margin-top:8px;opacity:.85">
          Eigene Ordner siehst nur du und der Vorstand. Sammelordner sehen alle Beteiligten.
          Wird ein Bild von dir verwendet, sagen wir dir Bescheid.
        </div>
      </div>
      <div style="display:flex;gap:8px;margin-bottom:16px">
        <button class="btn btn-river" id="md-neu" style="flex:1">＋ Eigener Ordner</button>
        ${d.vorstand ? `<button class="btn btn-ghost" id="md-neu-sammel" style="flex:1">👥 Sammelordner</button>` : ''}
      </div>
      ${abschnitt('Sammelordner', sammel, 'Gerade sammelt der Vorstand für keine Veranstaltung Bilder.')}
      ${abschnitt('Meine Ordner', meine, 'Noch keine eigenen Ordner.')}
      ${d.vorstand && ansichtAlle ? abschnitt('Geschlossene Sammelordner', zu, '') + abschnitt('Ordner von Mitgliedern', fremde, '') : ''}
    </div>`;

  container.querySelectorAll('[data-ordner]').forEach(el => el.addEventListener('click', () => { location.hash = `#/medien?ordner=${el.dataset.ordner}`; }));
  container.querySelector('#md-neu').addEventListener('click', () => neuerOrdner('eigen'));
  container.querySelector('#md-neu-sammel')?.addEventListener('click', () => neuerOrdner('sammel'));
  container.querySelectorAll('#md-ansicht [data-alle]').forEach(b => b.addEventListener('click', () => {
    ansichtAlle = b.dataset.alle === '1'; renderListe(container);
  }));
}

function abschnitt(titel, liste, leer) {
  if (!liste.length && !leer) return '';
  return `<div class="section-label" style="margin:4px 0 8px">${titel}</div>
    ${liste.length ? liste.map(ordnerKarte).join('') : `<div class="card card-sm" style="color:var(--ink3);font-size:.86rem;margin-bottom:14px">${leer}</div>`}
    <div style="height:8px"></div>`;
}

function ordnerKarte(o) {
  const info = [o.datum ? datumDE(o.datum) : '', `${o.anzahl} ${o.anzahl === 1 ? 'Datei' : 'Dateien'}`,
    o.typ === 'sammel' && o.meine_anzahl ? `${o.meine_anzahl} von dir` : '',
    o.typ === 'sammel' && o.personen ? `${o.personen} ${o.personen === 1 ? 'Person' : 'Personen'}` : '',
    o.typ === 'eigen' && !o.mein ? o.erstellt_von : ''].filter(Boolean).join(' · ');
  return `
    <button class="card" data-ordner="${o.id}" style="display:block;width:100%;text-align:left;margin-bottom:10px${o.typ === 'sammel' && o.offen ? ';border:2px solid var(--current)' : ''}">
      ${o.thumbs.length ? `<div class="md-strip">${o.thumbs.map(t => `<img src="${thumbUrl(t)}" alt="" loading="lazy">`).join('')}</div>` : ''}
      <div style="display:flex;align-items:center;gap:8px">
        <span style="font-size:1.2rem">${o.typ === 'sammel' ? '👥' : '📁'}</span>
        <div style="flex:1;min-width:0">
          <div style="font-weight:700">${esc(o.titel)}</div>
          <div style="font-size:.78rem;color:var(--ink3)">${esc(info)}</div>
        </div>
        ${o.gruppe ? `<span class="tag tag-free">${esc(o.gruppe)}</span>` : ''}
        ${o.typ === 'sammel' && !o.offen ? '<span class="tag tag-busy">geschlossen</span>'
          : o.abgelaufen ? '<span class="tag tag-busy">abgelaufen</span>'
          : o.sichtbar_bis ? `<span class="tag tag-me">bis ${datumDE(o.sichtbar_bis).slice(0, 6)}</span>` : ''}
      </div>
    </button>`;
}

async function neuerOrdner(typ) {
  let gruppen = [];
  if (typ === 'sammel') { try { gruppen = (await get('/api/medien/ordner.php?gruppen=1')).gruppen || []; } catch {} }
  const sh = openSheet({
    title: typ === 'sammel' ? 'Neuer Sammelordner' : 'Neuer Ordner',
    sub: typ === 'sammel' ? 'Für eine Veranstaltung – alle Beteiligten können Bilder ablegen' : 'Nur du und der Vorstand sehen die Inhalte',
    body: `
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label" for="mo-titel">Titel *</label>
        <input id="mo-titel" class="form-input" maxlength="150" placeholder="${typ === 'sammel' ? 'z.B. Ausfahrt Walensee, Sommerfest 2026' : 'z.B. Ausfahrt Walensee'}">
      </div>
      <div class="form-group" style="margin-bottom:12px">
        <label class="form-label" for="mo-datum">Datum der Veranstaltung</label>
        <input id="mo-datum" type="date" class="form-input">
      </div>
      ${typ === 'sammel' ? `
        <div class="form-group" style="margin-bottom:12px">
          <label class="form-label" for="mo-gruppe">Wer sieht den Ordner?</label>
          <select id="mo-gruppe" class="form-input">
            <option value="">Alle Mitglieder</option>
            ${gruppen.map(g => `<option value="${g.id}">Nur Trainingsgruppe: ${esc(g.name)}</option>`).join('')}
          </select>
        </div>
        <div class="form-group" style="margin-bottom:12px">
          <label class="form-label" for="mo-bis">Sichtbar für Mitglieder bis (optional)</label>
          <input id="mo-bis" type="date" class="form-input" min="${new Date().toISOString().slice(0, 10)}">
          <div style="font-size:.74rem;color:var(--ink3);margin-top:4px">Danach können Mitglieder nichts mehr ablegen und sehen den Ordner nicht mehr. Der Vorstand sieht ihn in der App noch 30 Tage, in der Verwaltung immer.</div>
        </div>
        <div class="form-group" style="margin-bottom:12px">
          <label class="form-label" for="mo-beschr">Beschreibung (optional)</label>
          <textarea id="mo-beschr" class="form-textarea" rows="2" placeholder="z.B. Bitte besonders Gruppenfotos und Bilder auf dem Wasser"></textarea>
        </div>
        <label style="display:flex;gap:10px;align-items:center;font-size:.88rem"><input type="checkbox" id="mo-push" checked> Mitglieder per Push informieren</label>`
      : `${verwendungAuswahl([])}
        <div class="form-group" style="margin-top:12px">
          <label class="form-label" for="mo-komm">Kommentar (optional)</label>
          <textarea id="mo-komm" class="form-textarea" rows="2" placeholder="z.B. wer ist drauf, was ist passiert"></textarea>
        </div>`}`,
    foot: `<button class="btn btn-river btn-full" id="mo-ok">Ordner anlegen</button>`,
  });
  bindVerwendung(sh.el);
  sh.el.querySelector('#mo-ok').addEventListener('click', async e => {
    const $ = s => sh.el.querySelector(s);
    e.target.disabled = true;
    try {
      const r = await post('/api/medien/ordner.php', {
        aktion: 'anlegen', typ, titel: $('#mo-titel').value, datum: $('#mo-datum').value,
        gruppe_id: $('#mo-gruppe')?.value || null, beschreibung: $('#mo-beschr')?.value || '',
        sichtbar_bis: $('#mo-bis')?.value || null,
        push: !!$('#mo-push')?.checked, verwendung: gewaehlt(sh.el), kommentar: $('#mo-komm')?.value || '',
      });
      sh.close();
      if (r.gepusht) toast(`Sammelordner angelegt · ${r.gepusht} Mitglieder informiert`, 'success');
      location.hash = `#/medien?ordner=${r.id}`;
    } catch (err) { toast(err.message, 'error'); e.target.disabled = false; }
  });
}

function verwendungAuswahl(aktiv) {
  const alle = VERWENDUNG.every(([k]) => aktiv.includes(k));
  return `<div class="section-label" style="margin-bottom:8px">Wofür dürfen die Bilder verwendet werden? *</div>
    <div class="pill-row" data-verwendung>
      <button type="button" class="pill${alle ? ' active' : ''}" data-v="alles">Alles</button>
      ${VERWENDUNG.map(([k, l]) => `<button type="button" class="pill${aktiv.includes(k) ? ' active' : ''}" data-v="${k}">${l}</button>`).join('')}
    </div>`;
}
function bindVerwendung(root) {
  const box = root.querySelector('[data-verwendung]');
  if (!box) return;
  box.addEventListener('click', e => {
    const b = e.target.closest('[data-v]'); if (!b) return;
    if (b.dataset.v === 'alles') {
      const an = !b.classList.contains('active');
      box.querySelectorAll('[data-v]').forEach(x => x.classList.toggle('active', an));
    } else {
      b.classList.toggle('active');
      const alle = [...box.querySelectorAll('[data-v]:not([data-v="alles"])')].every(x => x.classList.contains('active'));
      box.querySelector('[data-v="alles"]').classList.toggle('active', alle);
    }
  });
}
const gewaehlt = root => [...root.querySelectorAll('[data-verwendung] .pill.active')].map(b => b.dataset.v).filter(v => v !== 'alles');

// ── Ordner ────────────────────────────────────────────────────────
async function renderOrdner(container, oid) {
  container.innerHTML = `<div style="padding:16px;color:var(--ink3)">Lädt…</div>`;
  let d;
  try { d = await get(`/api/medien/ordner.php?id=${oid}`); }
  catch (e) {
    container.innerHTML = `<div style="padding:16px"><div style="color:var(--warn);margin-bottom:12px">${esc(e.message)}</div>
      <a href="#/medien" class="btn btn-ghost">Zurück zu den Ordnern</a></div>`;
    return;
  }
  const o = d.ordner;
  const mein = d.beitraege.find(b => b.mein);
  const sammel = o.typ === 'sammel';
  // Eigener Kommentar steht schon im Eingabefeld oben
  const kommentare = d.beitraege.filter(b => b.kommentar && !(b.mein && o.darf_ablegen));

  container.innerHTML = `
    <div style="padding:12px 16px 24px">
      <div class="card" style="margin-bottom:12px">
        <div style="display:flex;gap:10px;align-items:flex-start">
          <span style="font-size:1.4rem">${sammel ? '👥' : '📁'}</span>
          <div style="flex:1;min-width:0">
            <div style="font-family:var(--font-display);font-weight:800;font-size:1.15rem">${esc(o.titel)}</div>
            <div style="font-size:.8rem;color:var(--ink3)">${[o.datum ? datumDE(o.datum) : '', sammel ? 'Sammelordner · ' + esc(o.gruppe || 'alle Mitglieder') : 'Eigener Ordner', 'von ' + esc(o.erstellt_von)].filter(Boolean).join(' · ')}</div>
          </div>
          ${sammel && !o.offen ? '<span class="tag tag-busy">geschlossen</span>' : o.abgelaufen ? '<span class="tag tag-busy">abgelaufen</span>' : ''}
        </div>
        ${sammel && o.sichtbar_bis ? `<div style="font-size:.8rem;color:${o.abgelaufen ? 'var(--warn)' : 'var(--ink2)'};margin-top:6px">
          ${o.abgelaufen ? `Für Mitglieder seit ${datumDE(o.sichtbar_bis)} nicht mehr sichtbar.` : `Bilder ablegen bis ${datumDE(o.sichtbar_bis)}.`}</div>` : ''}
        ${o.beschreibung ? `<div style="font-size:.86rem;color:var(--ink2);margin-top:8px;white-space:pre-line">${esc(o.beschreibung)}</div>` : ''}
        ${o.darf_bearbeiten || d.vorstand ? `<div class="pill-row" style="margin-top:10px">
          ${o.darf_bearbeiten ? `<button class="pill" id="md-edit">✏️ Bearbeiten</button>` : ''}
          ${d.vorstand && sammel ? `<button class="pill" id="md-offen">${o.offen ? '🔒 Schließen' : '🔓 Wieder öffnen'}</button>` : ''}
          ${o.darf_bearbeiten ? `<button class="pill danger" id="md-del">🗑 Ordner löschen</button>` : ''}
        </div>` : ''}
      </div>

      ${o.darf_ablegen ? `
        <div class="card" style="margin-bottom:12px">
          <div style="font-weight:700;margin-bottom:8px">${sammel ? 'Dein Beitrag' : 'Freigabe & Kommentar'}</div>
          ${verwendungAuswahl(mein?.verwendung || [])}
          <div class="form-group" style="margin-top:12px">
            <label class="form-label" for="md-komm">Kommentar (optional)</label>
            <textarea id="md-komm" class="form-textarea" rows="2" placeholder="z.B. wer ist drauf, was ist passiert">${esc(mein?.kommentar || '')}</textarea>
          </div>
          <button class="btn btn-ghost btn-sm" id="md-beitrag" style="margin-top:8px">Speichern</button>
        </div>
        <label class="btn btn-go btn-full" style="margin-bottom:12px;cursor:pointer">
          📷 Bilder &amp; Videos hinzufügen
          <input type="file" id="md-files" multiple accept="image/*,video/*,.heic,.heif,.dng,.mov" hidden>
        </label>
        <div style="font-size:.76rem;color:var(--ink3);margin:-6px 0 12px;line-height:1.4">
          Originale werden unverändert übertragen. Bitte die App während des Hochladens geöffnet lassen –
          bei Abbruch geht es beim nächsten Mal an derselben Stelle weiter.
        </div>` : ''}

      <div id="md-queue"></div>

      ${kommentare.length ? `<div class="section-label" style="margin:8px 0">Kommentare</div>
        ${kommentare.map(b => `<div class="card card-sm" style="margin-bottom:8px"><strong>${esc(b.user_name)}</strong>
          <div style="font-size:.86rem;white-space:pre-line">${esc(b.kommentar)}</div></div>`).join('')}` : ''}

      <div class="section-label" style="margin:12px 0 8px">${d.dateien.length} ${d.dateien.length === 1 ? 'Datei' : 'Dateien'}${sammel ? ' von ' + new Set(d.dateien.map(f => f.user_id)).size + ' Personen' : ''}</div>
      <div class="md-grid">${d.dateien.map((f, i) => `
        <button class="md-tile" data-i="${i}" title="${esc(f.name)}">
          ${f.hat_thumb ? `<img src="${thumbUrl(f.id)}" alt="" loading="lazy">` : `<span class="md-ph">${f.typ === 'video' ? '🎬' : '🖼'}</span>`}
          ${f.typ === 'video' ? '<span class="md-play">▶</span>' : ''}
          ${f.verwendungen.length ? '<span class="md-used" title="verwendet">✓</span>' : ''}
          ${sammel ? `<span class="md-who">${esc(f.user_name.split(' ')[0])}</span>` : ''}
        </button>`).join('') || `<div style="grid-column:1/-1;color:var(--ink3);font-size:.86rem">Noch keine Dateien.</div>`}</div>
    </div>`;

  const $ = s => container.querySelector(s);
  bindVerwendung(container);
  const neuLaden = () => renderOrdner(container, oid);

  $('#md-beitrag')?.addEventListener('click', async () => {
    try {
      await post('/api/medien/ordner.php', { aktion: 'beitrag', id: oid, verwendung: gewaehlt(container), kommentar: $('#md-komm').value });
      toast('Gespeichert', 'success');
    } catch (e) { toast(e.message, 'error'); }
  });
  $('#md-files')?.addEventListener('change', async e => {
    const files = [...e.target.files];
    e.target.value = '';
    if (!files.length) return;
    // Freigabe muss vor dem Upload stehen
    const v = gewaehlt(container);
    if (!v.length) { toast('Bitte zuerst auswählen, wofür die Bilder verwendet werden dürfen', 'error', 5000); return; }
    try { await post('/api/medien/ordner.php', { aktion: 'beitrag', id: oid, verwendung: v, kommentar: $('#md-komm').value }); }
    catch (err) { toast(err.message, 'error'); return; }
    medienUpload.add(oid, files);
  });
  $('#md-edit')?.addEventListener('click', () => ordnerBearbeiten(o, neuLaden));
  $('#md-offen')?.addEventListener('click', async () => {
    try { await post('/api/medien/ordner.php', { aktion: 'aendern', id: oid, offen: !o.offen }); toast(o.offen ? 'Sammelordner geschlossen – Mitglieder sehen ihn nicht mehr' : 'Sammelordner wieder geöffnet', 'success'); neuLaden(); }
    catch (e) { toast(e.message, 'error'); }
  });
  $('#md-del')?.addEventListener('click', async () => {
    const ok = await confirmDialog({
      title: 'Ordner löschen?', text: `<strong>${esc(o.titel)}</strong> mit ${d.dateien.length} Dateien wird endgültig gelöscht.`,
      note: 'Das lässt sich nicht rückgängig machen.', confirmLabel: 'Ja, löschen',
    });
    if (!ok) return;
    try { await post('/api/medien/ordner.php', { aktion: 'loeschen', id: oid, ganz: sammel }); toast('Ordner gelöscht', 'success'); location.hash = '#/medien'; }
    catch (e) { toast(e.message, 'error'); }
  });
  container.querySelectorAll('.md-tile').forEach(t => t.addEventListener('click', () => dateiAnsicht(d.dateien[+t.dataset.i], d.vorstand, neuLaden)));

  // Upload-Fortschritt dieses Ordners
  let warAktiv = false;
  abmelden = medienUpload.subscribe(alle => {
    const el = container.querySelector('#md-queue');
    if (!el || !document.body.contains(el)) { abmelden?.(); abmelden = null; return; }
    const liste = alle.filter(i => i.ordnerId === oid);
    el.innerHTML = queueHtml(liste);
    el.querySelector('#mq-retry')?.addEventListener('click', () => medienUpload.retry(oid));
    el.querySelector('#mq-clear')?.addEventListener('click', () => medienUpload.aufraeumen(oid));
    const aktiv = liste.some(i => ['wartet', 'laeuft', 'vorschau'].includes(i.status));
    if (warAktiv && !aktiv) {
      const ok = liste.filter(i => i.status === 'fertig').length;
      if (ok) toast(`${ok} ${ok === 1 ? 'Datei' : 'Dateien'} hochgeladen`, 'success');
      setTimeout(neuLaden, 300);
    }
    warAktiv = aktiv;
  });
}

function queueHtml(liste) {
  if (!liste.length) return '';
  const total = liste.reduce((s, i) => s + i.size, 0);
  const sent  = liste.reduce((s, i) => s + (['fertig', 'doppelt', 'schon_da', 'vorschau'].includes(i.status) ? i.size : i.sent), 0);
  const n = st => liste.filter(i => i.status === st).length;
  const fertig = n('fertig') + n('doppelt') + n('schon_da');
  const fehler = n('fehler');
  const aktiv = liste.some(i => ['wartet', 'laeuft', 'vorschau'].includes(i.status));
  const pct = total ? Math.floor(sent / total * 100) : 100;
  const laufend = liste.filter(i => i.status === 'laeuft' || i.status === 'vorschau' || i.status === 'fehler').slice(0, 6);
  return `
    <div class="card" style="margin-bottom:12px">
      <div style="display:flex;justify-content:space-between;font-weight:700;font-size:.9rem">
        <span>${aktiv ? '⏫ Wird hochgeladen' : fehler ? '⚠ Upload unvollständig' : '✓ Upload fertig'}</span>
        <span>${fertig} / ${liste.length}</span>
      </div>
      <div style="height:8px;background:var(--line);border-radius:4px;margin:8px 0;overflow:hidden">
        <div style="height:100%;width:${pct}%;background:${fehler && !aktiv ? 'var(--warn)' : 'var(--current)'};transition:width .3s"></div>
      </div>
      <div style="font-size:.76rem;color:var(--ink3)">${groesse(sent)} von ${groesse(total)}${n('doppelt') + n('schon_da') ? ` · ${n('doppelt') + n('schon_da')} schon vorhanden` : ''}</div>
      ${laufend.map(i => `<div style="display:flex;gap:8px;font-size:.78rem;margin-top:6px;align-items:center">
        <span style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">${esc(i.name)}</span>
        <span style="color:${i.status === 'fehler' ? 'var(--warn)' : 'var(--ink3)'};flex-shrink:0">${i.status === 'fehler' ? esc(i.fehler) : i.status === 'vorschau' ? 'Vorschau…' : Math.floor(i.sent / i.size * 100) + ' %'}</span>
      </div>`).join('')}
      ${!aktiv ? `<div class="pill-row" style="margin-top:10px">
        ${fehler ? `<button class="pill" id="mq-retry">↻ ${fehler} erneut versuchen</button>` : ''}
        <button class="pill" id="mq-clear">Ausblenden</button></div>` : ''}
    </div>`;
}

function ordnerBearbeiten(o, fertig) {
  const sh = openSheet({
    title: 'Ordner bearbeiten',
    body: `
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="me-titel">Titel *</label>
        <input id="me-titel" class="form-input" maxlength="150" value="${esc(o.titel)}"></div>
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="me-datum">Datum</label>
        <input id="me-datum" type="date" class="form-input" value="${esc(o.datum || '')}"></div>
      ${o.typ === 'sammel' ? `<div class="form-group" style="margin-bottom:12px"><label class="form-label" for="me-bis">Sichtbar für Mitglieder bis (leer = unbegrenzt)</label>
        <input id="me-bis" type="date" class="form-input" value="${esc(o.sichtbar_bis || '')}"></div>` : ''}
      ${o.typ === 'sammel' ? `<div class="form-group"><label class="form-label" for="me-beschr">Beschreibung</label>
        <textarea id="me-beschr" class="form-textarea" rows="3">${esc(o.beschreibung || '')}</textarea></div>` : ''}`,
    foot: `<button class="btn btn-river btn-full" id="me-ok">Speichern</button>`,
  });
  sh.el.querySelector('#me-ok').addEventListener('click', async () => {
    const $ = s => sh.el.querySelector(s);
    try {
      await post('/api/medien/ordner.php', { aktion: 'aendern', id: o.id, titel: $('#me-titel').value, datum: $('#me-datum').value,
        ...(o.typ === 'sammel' ? { beschreibung: $('#me-beschr').value, sichtbar_bis: $('#me-bis').value || null } : {}) });
      sh.close(); fertig();
    } catch (e) { toast(e.message, 'error'); }
  });
}

// ── Einzelne Datei ────────────────────────────────────────────────
function dateiAnsicht(f, vorstand, nachher) {
  const src = `/api/medien/datei.php?id=${f.id}`;
  const vorschau = f.typ === 'video'
    ? `<video src="${src}" controls playsinline preload="metadata" style="width:100%;max-height:60vh;border-radius:12px;background:#000"></video>`
    : `<img src="${f.hat_thumb ? `/api/medien/datei.php?id=${f.id}&art=gross` : src}" data-voll="${src}" alt="" style="width:100%;max-height:60vh;object-fit:contain;border-radius:12px;background:var(--foam)">`;
  const sh = openSheet({
    title: esc(f.name),
    sub: `${esc(f.user_name)} · hochgeladen ${zeitDE(f.hochgeladen)} · ${groesse(f.groesse)}`,
    body: `
      ${vorschau}
      ${f.typ !== 'video' ? `<button class="pill" id="mf-voll" style="margin-top:8px">🔍 Original anzeigen</button>` : ''}
      <div style="font-size:.82rem;color:var(--ink2);margin-top:10px;line-height:1.5">
        ${f.datei_datum ? `Aufgenommen/geändert: ${zeitDE(f.datei_datum)}<br>` : ''}
        ${vorstand ? `Bildnachweis: <strong>${f.typ === 'video' ? 'Video' : 'Foto'}: ${esc(f.user_name)}</strong>` : ''}
      </div>
      ${f.verwendungen.length ? `<div class="section-label" style="margin:12px 0 6px">Verwendet</div>
        ${f.verwendungen.map(v => `<div style="font-size:.84rem;margin-bottom:4px">✓ ${esc(KANAL_LABEL[v.kanal] || v.kanal)} · ${esc(v.beschreibung)} · ${datumDE(v.verwendet_am)}
          ${v.link ? ` · <a href="${esc(v.link)}" target="_blank" rel="noopener">ansehen</a>` : ''}</div>`).join('')}` : ''}`,
    foot: `
      ${f.darf_loeschen ? `<button class="btn btn-danger-outline" id="mf-del" style="flex:0 0 auto">🗑</button>` : ''}
      ${vorstand ? `<button class="btn btn-ghost" id="mf-verw">📣 Verwendet</button>` : ''}
      ${vorstand || f.mein ? `<a class="btn btn-river" href="${src}&dl=1" style="text-decoration:none">⬇ Original</a>` : ''}`,
  });
  sh.el.querySelector('#mf-voll')?.addEventListener('click', e => {
    const img = sh.el.querySelector('img[data-voll]');
    img.src = img.dataset.voll; e.target.remove();
  });
  sh.el.querySelector('#mf-del')?.addEventListener('click', async () => {
    const ok = await confirmDialog({ title: 'Datei löschen?', text: `<strong>${esc(f.name)}</strong> wird endgültig gelöscht.`, confirmLabel: 'Ja, löschen' });
    if (!ok) return;
    try { await post('/api/medien/datei.php', { aktion: 'loeschen', ids: [f.id] }); toast('Gelöscht', 'success'); sh.close(); nachher(); }
    catch (e) { toast(e.message, 'error'); }
  });
  sh.el.querySelector('#mf-verw')?.addEventListener('click', () => { sh.close(); verwendungErfassen([f], nachher); });
}

function verwendungErfassen(dateien, nachher) {
  const heute = new Date().toISOString().slice(0, 10);
  const sh = openSheet({
    title: 'Als verwendet markieren',
    sub: dateien.length === 1 ? esc(dateien[0].name) : `${dateien.length} Dateien`,
    body: `
      <div class="section-label" style="margin-bottom:8px">Wo?</div>
      <div class="pill-row" id="mv-kanal" style="margin-bottom:12px">${VERWENDUNG.map(([k, l], i) => `<button type="button" class="pill${i === 0 ? ' active' : ''}" data-k="${k}">${l}</button>`).join('')}</div>
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="mv-beschr">Was? *</label>
        <input id="mv-beschr" class="form-input" placeholder="z.B. Bericht Walensee, Südkurier 20.10."></div>
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="mv-datum">Wann?</label>
        <input id="mv-datum" type="date" class="form-input" value="${heute}"></div>
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="mv-link">Link (optional)</label>
        <input id="mv-link" class="form-input" inputmode="url" placeholder="https://…"></div>
      <label style="display:flex;gap:10px;align-items:center;font-size:.88rem"><input type="checkbox" id="mv-push" checked> Person per Push informieren</label>`,
    foot: `<button class="btn btn-river btn-full" id="mv-ok">Speichern</button>`,
  });
  sh.el.querySelectorAll('#mv-kanal [data-k]').forEach(b => b.addEventListener('click', () => {
    sh.el.querySelectorAll('#mv-kanal [data-k]').forEach(x => x.classList.toggle('active', x === b));
  }));
  sh.el.querySelector('#mv-ok').addEventListener('click', async () => {
    const $ = s => sh.el.querySelector(s);
    try {
      const r = await post('/api/medien/datei.php', {
        aktion: 'verwendung', ids: dateien.map(f => f.id), kanal: $('#mv-kanal .active').dataset.k,
        beschreibung: $('#mv-beschr').value, verwendet_am: $('#mv-datum').value, link: $('#mv-link').value, benachrichtigen: $('#mv-push').checked,
      });
      toast(`Vermerkt${r.benachrichtigt ? ' · ' + r.benachrichtigt + ' Person(en) informiert' : ''}`, 'success');
      sh.close(); nachher();
    } catch (e) { toast(e.message, 'error'); }
  });
}

function setupHeader(title, zurueck) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = zurueck
    ? `<button class="btn-icon" id="md-back" aria-label="Zurück"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="15 18 9 12 15 6"/></svg></button>
       <span class="header-title">${title}</span>`
    : `<button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
       <span class="header-title">${title}</span>`;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
  hdr.querySelector('#md-back')?.addEventListener('click', () => { location.hash = '#/medien'; });
}
