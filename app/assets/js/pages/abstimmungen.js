/**
 * Abstimmungen & Fotowettbewerbe.
 *   #/abstimmungen          → Liste (läuft / demnächst [Vorstand] / beendet)
 *   #/abstimmungen?id=N     → Abstimmen, Foto einreichen, Ergebnis
 * API: api/abstimmungen/index.php · Fotos: Medienarchiv (Upload components/medien-upload.js)
 */
import { get, post } from '../api.js';
import { openDrawer } from '../components/drawer.js';
import { toast } from '../components/toast.js';
import { openSheet, confirmDialog, esc } from '../components/sheet.js';
import { medienUpload } from '../components/medien-upload.js';

const API = '/api/abstimmungen/index.php';
const VERWENDUNG = [['webseite', 'Webseite'], ['social', 'Social Media'], ['presse', 'Pressearbeit'], ['intern', 'Nur intern']];
const zeit = d => d ? new Date(d.replace(' ', 'T')).toLocaleString('de-DE', { weekday: 'short', day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) + ' Uhr' : '';
const bild = (id, art = 'thumb') => `/api/medien/datei.php?id=${id}&art=${art}`;

function restZeit(d) {
  const ms = new Date(d.replace(' ', 'T')) - Date.now();
  if (ms <= 0) return 'beendet';
  const h = Math.floor(ms / 3600000);
  if (h < 1) return `noch ${Math.max(1, Math.round(ms / 60000))} Min.`;
  if (h < 48) return `noch ${h} Std.`;
  return `noch ${Math.floor(h / 24)} Tage`;
}
const PHASE = {
  geplant:    ['tag-busy', 'Demnächst'],
  einreichen: ['tag-me',   'Fotos einreichen'],
  abstimmung: ['tag-free', 'Läuft'],
  beendet:    ['tag-busy', 'Beendet'],
};

export async function render(container) {
  const id = +new URLSearchParams(location.hash.split('?')[1] || '').get('id') || 0;
  setupHeader(id ? 'Abstimmung' : 'Abstimmungen', !!id);
  return id ? renderDetail(container, id) : renderListe(container);
}

// ── Liste ─────────────────────────────────────────────────────────
async function renderListe(container) {
  container.innerHTML = `<div style="padding:16px;color:var(--ink3)">Lädt…</div>`;
  let d;
  try { d = await get(API); } catch (e) { container.innerHTML = `<div style="padding:16px;color:var(--warn)">${esc(e.message)}</div>`; return; }
  const laeuft = d.abstimmungen.filter(a => a.phase === 'abstimmung' || a.phase === 'einreichen');
  const geplant = d.abstimmungen.filter(a => a.phase === 'geplant');
  const vorbei = d.abstimmungen.filter(a => a.phase === 'beendet');
  container.innerHTML = `
    <div style="padding:12px 16px 16px">
      ${d.vorstand ? `<div style="display:flex;gap:8px;margin-bottom:14px">
        <button class="btn btn-river" id="ab-neu-frage" style="flex:1">🗳️ Neue Abstimmung</button>
        <button class="btn btn-ghost" id="ab-neu-foto" style="flex:1">📸 Fotowettbewerb</button>
      </div>` : ''}
      ${block('Läuft gerade', laeuft, 'Gerade läuft keine Abstimmung.')}
      ${d.vorstand ? block('Demnächst (nur für den Vorstand sichtbar)', geplant, '') : ''}
      ${block('Beendet', vorbei, '')}
    </div>`;
  container.querySelectorAll('[data-ab]').forEach(b => b.addEventListener('click', () => { location.hash = `#/abstimmungen?id=${b.dataset.ab}`; }));
  container.querySelector('#ab-neu-frage')?.addEventListener('click', () => editor({ typ: 'frage' }));
  container.querySelector('#ab-neu-foto')?.addEventListener('click', () => editor({ typ: 'foto' }));
}

function block(titel, liste, leer) {
  if (!liste.length && !leer) return '';
  return `<div class="section-label" style="margin:4px 0 8px">${titel}</div>
    ${liste.length ? liste.map(karte).join('') : `<div class="card card-sm" style="color:var(--ink3);font-size:.86rem;margin-bottom:14px">${leer}</div>`}
    <div style="height:8px"></div>`;
}

function karte(a) {
  const [cls, label] = PHASE[a.phase];
  const wann = a.phase === 'geplant' ? `ab ${zeit(a.start_at)}`
    : a.phase === 'einreichen' ? `Einreichen bis ${zeit(a.abstimmung_ab)}`
    : a.phase === 'abstimmung' ? `${restZeit(a.ende_at)} · bis ${zeit(a.ende_at)}` : `beendet ${zeit(a.ende_at)}`;
  const status = a.phase === 'abstimmung' ? (a.hat_abgestimmt ? '✓ abgestimmt' : '') : a.phase === 'einreichen' ? (a.hat_eingereicht ? '✓ Foto eingereicht' : '') : '';
  return `<button class="card" data-ab="${a.id}" style="display:block;width:100%;text-align:left;margin-bottom:10px${a.offen ? ';border:2px solid var(--current)' : ''}">
    <div style="display:flex;gap:10px;align-items:flex-start">
      <span style="font-size:1.3rem">${a.typ === 'foto' ? '📸' : '🗳️'}</span>
      <div style="flex:1;min-width:0">
        <div style="font-weight:700">${esc(a.titel)}</div>
        <div style="font-size:.78rem;color:var(--ink3)">${esc(wann)}${status ? ' · ' + status : ''}</div>
      </div>
      <span class="tag ${cls}">${a.offen ? (a.phase === 'einreichen' ? 'Mitmachen' : 'Abstimmen') : label}</span>
    </div></button>`;
}

// ── Detail ────────────────────────────────────────────────────────
async function renderDetail(container, id) {
  container.innerHTML = `<div style="padding:16px;color:var(--ink3)">Lädt…</div>`;
  let d;
  try { d = await get(`${API}?id=${id}`); }
  catch (e) {
    container.innerHTML = `<div style="padding:16px"><div style="color:var(--warn);margin-bottom:12px">${esc(e.message)}</div><a href="#/abstimmungen" class="btn btn-ghost">Zur Übersicht</a></div>`;
    return;
  }
  const a = d.abstimmung;
  const neu = () => renderDetail(container, id);
  const foto = a.typ === 'foto';
  const [cls, label] = PHASE[a.phase];

  const regeln = [
    a.oeffentlich ? '👁 <strong>Öffentlich:</strong> Man sieht, wer wie abgestimmt hat.' : '🔒 <strong>Geheim:</strong> Niemand sieht, wer wie abgestimmt hat – auch nicht der Vorstand.',
    a.aenderbar ? 'Stimme bis zum Ende änderbar.' : '⚠ Die Stimme ist endgültig und kann nicht geändert werden.',
    a.zwischenergebnis ? 'Zwischenergebnis nach deiner Stimme.' : (a.ergebnis_anzeigen ? 'Ergebnis nach dem Ende.' : 'Das Ergebnis erhält nur der Vorstand.'),
    foto ? (a.max_stimmen > 1 ? `Du hast ${a.max_stimmen} Stimmen.` : 'Du hast eine Stimme.') : (a.mehrfach ? `Mehrere Antworten möglich${a.max_stimmen ? ` (bis ${a.max_stimmen})` : ''}.` : 'Eine Antwort.'),
    foto ? (a.fotograf_sichtbar ? 'Fotografen sind sichtbar.' : 'Fotografen bleiben bis zum Ende anonym.') : '',
  ].filter(Boolean);

  container.innerHTML = `
    <div style="padding:12px 16px 24px">
      <div class="card" style="margin-bottom:12px">
        <div style="display:flex;gap:10px;align-items:flex-start">
          <span style="font-size:1.4rem">${foto ? '📸' : '🗳️'}</span>
          <div style="flex:1;min-width:0">
            <div style="font-family:var(--font-display);font-weight:800;font-size:1.15rem">${esc(a.titel)}</div>
            <div style="font-size:.8rem;color:var(--ink3)">${phaseText(a)}</div>
          </div>
          <span class="tag ${cls}">${label}</span>
        </div>
        ${a.erklaerung ? `<div style="font-size:.88rem;color:var(--ink2);margin-top:10px;white-space:pre-line;line-height:1.5">${esc(a.erklaerung)}</div>` : ''}
        <div style="font-size:.76rem;color:var(--ink3);margin-top:10px;line-height:1.55">${regeln.join('<br>')}</div>
        ${d.vorstand ? `<div style="font-size:.78rem;margin-top:10px"><strong>Beteiligung:</strong> ${a.teilnehmer} von ${a.berechtigte ?? '–'}</div>
          <div class="pill-row" style="margin-top:10px">
            <button class="pill" id="ab-edit">✏️ Bearbeiten</button>
            ${a.phase !== 'beendet' ? `<button class="pill" id="ab-ende">⏹ Jetzt beenden</button>` : ''}
            <button class="pill danger" id="ab-del">🗑 Löschen</button>
          </div>` : ''}
      </div>
      <div id="ab-inhalt">${foto ? fotoInhalt(a, d.vorstand) : frageInhalt(a)}</div>
    </div>`;

  const $ = s => container.querySelector(s);
  $('#ab-edit')?.addEventListener('click', () => editor(a, neu));
  $('#ab-ende')?.addEventListener('click', async () => {
    if (!await confirmDialog({ title: 'Abstimmung jetzt beenden?', text: 'Danach kann niemand mehr abstimmen.', confirmLabel: 'Ja, beenden' })) return;
    try { await post(API, { aktion: 'beenden', id }); toast('Beendet', 'success'); neu(); } catch (e) { toast(e.message, 'error'); }
  });
  $('#ab-del')?.addEventListener('click', async () => {
    if (!await confirmDialog({ title: 'Abstimmung löschen?', text: `<strong>${esc(a.titel)}</strong> wird mit allen Stimmen gelöscht.${foto ? ' Die Fotos bleiben im Medienarchiv.' : ''}`, note: 'Das lässt sich nicht rückgängig machen.', confirmLabel: 'Ja, löschen' })) return;
    try { await post(API, { aktion: 'loeschen', id }); toast('Gelöscht', 'success'); location.hash = '#/abstimmungen'; } catch (e) { toast(e.message, 'error'); }
  });
  foto ? bindFoto(container, a, d.vorstand, neu) : bindFrage(container, a, neu);
}

function phaseText(a) {
  if (a.phase === 'geplant') return `Startet ${zeit(a.start_at)}`;
  if (a.phase === 'einreichen') return `Fotos einreichen bis ${zeit(a.abstimmung_ab)} · Abstimmung bis ${zeit(a.ende_at)}`;
  if (a.phase === 'abstimmung') return `${restZeit(a.ende_at)} · endet ${zeit(a.ende_at)}`;
  return `Beendet am ${zeit(a.ende_at)}`;
}

function balken(stimmen, summe, gewinner) {
  const pct = summe ? Math.round(stimmen / summe * 100) : 0;
  return `<div style="height:8px;background:var(--line);border-radius:4px;margin-top:6px;overflow:hidden">
    <div style="height:100%;width:${pct}%;background:${gewinner ? 'var(--current)' : 'var(--ink3)'}"></div></div>
    <div style="font-size:.74rem;color:var(--ink3);margin-top:3px">${stimmen} ${stimmen === 1 ? 'Stimme' : 'Stimmen'} · ${pct} %</div>`;
}

// ── Frage ─────────────────────────────────────────────────────────
function frageInhalt(a) {
  const summe = a.optionen.reduce((s, o) => s + (o.stimmen || 0), 0);
  const top = Math.max(0, ...a.optionen.map(o => o.stimmen || 0));
  const typ = a.mehrfach ? 'checkbox' : 'radio';
  const kannWaehlen = a.darf_abstimmen;
  return `
    <div class="card">
      ${a.optionen.map(o => `
        <label style="display:block;padding:10px 0;border-bottom:1px solid var(--line);${kannWaehlen ? 'cursor:pointer' : ''}">
          <div style="display:flex;gap:10px;align-items:center">
            ${kannWaehlen ? `<input type="${typ}" name="ab-opt" value="${o.id}" ${o.gewaehlt ? 'checked' : ''} style="transform:scale(1.25)">` : (o.gewaehlt ? '<span>✓</span>' : '')}
            <span style="flex:1;font-weight:${o.gewaehlt ? 700 : 500}">${esc(o.text)}</span>
          </div>
          ${a.zahlen_sichtbar ? balken(o.stimmen, summe, a.phase === 'beendet' && o.stimmen === top && top > 0) : ''}
          ${a.namen_sichtbar && o.wer?.length ? `<div style="font-size:.74rem;color:var(--ink2);margin-top:3px">${o.wer.map(esc).join(', ')}</div>` : ''}
        </label>`).join('')}
      ${kannWaehlen ? `<button class="btn btn-river btn-full" id="ab-go" style="margin-top:12px">${a.hat_abgestimmt ? 'Stimme ändern' : 'Abstimmen'}</button>` : ''}
      ${!kannWaehlen ? `<div style="font-size:.84rem;color:var(--ink2);margin-top:10px">${statusText(a)}</div>` : ''}
      ${a.zahlen_sichtbar ? `<div style="font-size:.74rem;color:var(--ink3);margin-top:8px">${a.teilnehmer} ${a.teilnehmer === 1 ? 'Person hat' : 'Personen haben'} abgestimmt${a.phase !== 'beendet' ? ' (Zwischenstand)' : ''}.</div>` : ''}
    </div>`;
}

function statusText(a) {
  if (a.phase === 'geplant') return 'Die Abstimmung hat noch nicht begonnen.';
  if (a.phase === 'beendet') return a.zahlen_sichtbar ? '' : 'Die Abstimmung ist beendet. Das Ergebnis geht an den Vorstand.';
  if (a.hat_abgestimmt) return `✓ Danke, du hast abgestimmt.${a.zwischenergebnis ? '' : a.ergebnis_anzeigen ? ' Das Ergebnis siehst du nach dem Ende.' : ''}`;
  return 'Du bist für diese Abstimmung nicht stimmberechtigt.';
}

function bindFrage(container, a, neu) {
  const max = a.mehrfach ? a.max_stimmen : 1;
  container.querySelectorAll('input[name="ab-opt"][type=checkbox]').forEach(cb => cb.addEventListener('change', () => {
    const an = [...container.querySelectorAll('input[name="ab-opt"]:checked')];
    if (an.length > max) { cb.checked = false; toast(`Höchstens ${max} Antworten`, 'error'); }
  }));
  container.querySelector('#ab-go')?.addEventListener('click', async () => {
    const ids = [...container.querySelectorAll('input[name="ab-opt"]:checked')].map(i => +i.value);
    if (!ids.length) { toast('Bitte eine Auswahl treffen', 'error'); return; }
    await abstimmen(a, ids, neu);
  });
}

async function abstimmen(a, ids, neu) {
  if (!a.aenderbar && !await confirmDialog({ title: 'Stimme abgeben?', text: 'Bei dieser Abstimmung kann die Stimme danach nicht mehr geändert werden.', confirmLabel: 'Ja, abstimmen', danger: false, icon: '🗳️' })) return;
  try { await post(API, { aktion: 'abstimmen', id: a.id, ids }); toast('Danke für deine Stimme!', 'success'); neu(); }
  catch (e) { toast(e.message, 'error'); }
}

// ── Fotowettbewerb ────────────────────────────────────────────────
function fotoInhalt(a, vorstand) {
  const summe = a.beitraege.reduce((s, b) => s + (b.stimmen || 0), 0);
  let liste = [...a.beitraege];
  if (a.zahlen_sichtbar && a.phase === 'beendet') liste.sort((x, y) => (y.stimmen || 0) - (x.stimmen || 0));
  const rang = b => {
    if (!(a.zahlen_sichtbar && a.phase === 'beendet') || !b.stimmen) return '';
    const besser = new Set(a.beitraege.filter(x => (x.stimmen || 0) > b.stimmen).map(x => x.stimmen)).size;
    return ['🥇', '🥈', '🥉'][besser] || '';
  };
  const waehlbar = a.darf_abstimmen;
  return `
    ${a.phase === 'einreichen' ? meinBeitrag(a) : ''}
    ${waehlbar ? `<div class="status-box ok" style="display:block;margin-bottom:12px">
      Tippe auf ${a.max_stimmen > 1 ? `bis zu ${a.max_stimmen} Fotos` : 'dein Lieblingsfoto'} und dann auf „Stimme abgeben“. Dein eigenes Foto kannst du nicht wählen.</div>` : ''}
    ${!waehlbar && a.phase !== 'einreichen' ? `<div style="font-size:.84rem;color:var(--ink2);margin-bottom:10px">${statusText(a)}</div>` : ''}
    <div class="section-label" style="margin:4px 0 8px">${a.beitraege.length} ${a.beitraege.length === 1 ? 'Foto' : 'Fotos'}</div>
    <div class="ab-fotos">${liste.map(b => `
      <div class="ab-foto${b.gewaehlt ? ' gewaehlt' : ''}${b.mein ? ' mein' : ''}" data-b="${b.id}">
        <img src="${bild(b.datei_id)}" alt="" loading="lazy" data-gross="${b.datei_id}">
        ${rang(b) ? `<span class="ab-rang">${rang(b)}</span>` : ''}
        ${b.gewaehlt ? '<span class="ab-check">✓</span>' : ''}
        <button class="ab-zoom" data-zoom="${b.id}" aria-label="Groß anzeigen">🔍</button>
        <div class="ab-cap">
          ${b.titel ? `<strong>${esc(b.titel)}</strong>` : ''}
          ${b.fotograf ? `<div>📷 ${esc(b.fotograf)}${b.mein ? ' (du)' : ''}</div>` : b.mein ? '<div>📷 dein Foto</div>' : ''}
          ${a.zahlen_sichtbar ? balken(b.stimmen, summe, !!rang(b)) : ''}
          ${a.namen_sichtbar && b.wer?.length ? `<div style="font-size:.7rem">${b.wer.map(esc).join(', ')}</div>` : ''}
          ${vorstand && a.phase !== 'beendet' ? `<button class="pill danger" data-entfernen="${b.id}" style="margin-top:4px;font-size:.7rem;padding:3px 8px">entfernen</button>` : ''}
        </div>
      </div>`).join('') || '<div style="color:var(--ink3);font-size:.86rem">Noch keine Fotos.</div>'}</div>
    ${waehlbar ? `<div style="position:sticky;bottom:72px;margin-top:12px"><button class="btn btn-river btn-full" id="ab-go" disabled>Stimme abgeben</button></div>` : ''}`;
}

function meinBeitrag(a) {
  if (!a.darf_einreichen && !a.mein_beitrag) return '';
  if (a.mein_beitrag) return `<div class="card" style="margin-bottom:12px;display:flex;gap:12px;align-items:center">
      <img src="${bild(a.mein_beitrag.datei_id)}" alt="" style="width:72px;height:72px;object-fit:cover;border-radius:10px">
      <div style="flex:1;min-width:0"><div style="font-weight:700">✓ Dein Foto ist eingereicht</div>
        <div style="font-size:.8rem;color:var(--ink3)">${a.mein_beitrag.titel ? esc(a.mein_beitrag.titel) : 'ohne Titel'} · Austauschen bis ${zeit(a.abstimmung_ab)}</div>
        <div class="pill-row" style="margin-top:6px"><button class="pill" id="ab-titel">Titel ändern</button><button class="pill danger" id="ab-zurueck">Zurückziehen</button></div>
      </div></div>`;
  return `<button class="btn btn-go btn-full" id="ab-einreichen" style="margin-bottom:12px">📸 Mein Foto einreichen</button>`;
}

function bindFoto(container, a, vorstand, neu) {
  const $ = s => container.querySelector(s);
  const gewaehlt = new Set(a.beitraege.filter(b => b.gewaehlt).map(b => b.id));
  const go = $('#ab-go');
  const upd = () => { if (go) { go.disabled = !gewaehlt.size; go.textContent = gewaehlt.size ? `Stimme abgeben (${gewaehlt.size}/${a.max_stimmen})` : 'Stimme abgeben'; } };
  upd();
  container.querySelectorAll('.ab-foto').forEach(el => el.addEventListener('click', e => {
    if (e.target.closest('[data-entfernen]') || e.target.closest('[data-zoom]')) return;
    const b = a.beitraege.find(x => x.id === +el.dataset.b);
    if (!a.darf_abstimmen || b.mein) { grossAnsicht(b); return; }
    if (gewaehlt.has(b.id)) gewaehlt.delete(b.id);
    else if (gewaehlt.size >= a.max_stimmen) {
      if (a.max_stimmen === 1) { gewaehlt.clear(); gewaehlt.add(b.id); container.querySelectorAll('.ab-foto').forEach(x => x.classList.remove('gewaehlt')); }
      else { toast(`Höchstens ${a.max_stimmen} Stimmen`, 'error'); return; }
    } else gewaehlt.add(b.id);
    el.classList.toggle('gewaehlt', gewaehlt.has(b.id));
    upd();
  }));
  container.querySelectorAll('[data-zoom]').forEach(z => z.addEventListener('click', e => {
    e.stopPropagation(); grossAnsicht(a.beitraege.find(x => x.id === +z.dataset.zoom));
  }));
  go?.addEventListener('click', () => abstimmen(a, [...gewaehlt], neu));
  $('#ab-einreichen')?.addEventListener('click', () => einreichen(a, neu));
  $('#ab-zurueck')?.addEventListener('click', async () => {
    if (!await confirmDialog({ title: 'Foto zurückziehen?', text: 'Dein Foto wird aus dem Wettbewerb entfernt. Du kannst danach ein anderes einreichen.', confirmLabel: 'Ja, zurückziehen' })) return;
    try { await post(API, { aktion: 'zurueckziehen', id: a.id }); toast('Zurückgezogen', 'success'); neu(); } catch (e) { toast(e.message, 'error'); }
  });
  $('#ab-titel')?.addEventListener('click', () => {
    const sh = openSheet({ title: 'Titel ändern', body: `<input id="ab-t" class="form-input" maxlength="150" value="${esc(a.mein_beitrag.titel || '')}">`,
      foot: `<button class="btn btn-river btn-full" id="ab-t-ok">Speichern</button>` });
    sh.el.querySelector('#ab-t-ok').addEventListener('click', async () => {
      try { await post(API, { aktion: 'titel', id: a.id, titel: sh.el.querySelector('#ab-t').value }); sh.close(); neu(); } catch (e) { toast(e.message, 'error'); }
    });
  });
  container.querySelectorAll('[data-entfernen]').forEach(b => b.addEventListener('click', async e => {
    e.stopPropagation();
    if (!await confirmDialog({ title: 'Foto aus dem Wettbewerb entfernen?', text: 'Stimmen für dieses Foto werden gelöscht. Die Datei bleibt im Medienarchiv.', confirmLabel: 'Entfernen' })) return;
    try { await post(API, { aktion: 'beitrag_entfernen', id: a.id, beitrag_id: +b.dataset.entfernen }); neu(); } catch (err) { toast(err.message, 'error'); }
  }));
}

function grossAnsicht(b) {
  if (!b) return;
  openSheet({ title: esc(b.titel || 'Foto'), sub: b.fotograf ? '📷 ' + esc(b.fotograf) : '',
    body: `<img src="${bild(b.datei_id, 'gross')}" alt="" style="width:100%;max-height:70vh;object-fit:contain;border-radius:12px;background:var(--foam)">` });
}

function einreichen(a, neu) {
  const sh = openSheet({
    title: 'Foto einreichen', sub: esc(a.titel),
    body: `
      <label class="btn btn-ghost btn-full" style="cursor:pointer;margin-bottom:10px" id="ab-wahl-lbl">🖼 Foto auswählen
        <input type="file" id="ab-datei" accept="image/*,.heic,.heif" hidden></label>
      <img id="ab-vorschau" alt="" style="display:none;width:100%;max-height:40vh;object-fit:contain;border-radius:12px;background:var(--foam);margin-bottom:10px">
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="ab-titel-in">Titel (optional)</label>
        <input id="ab-titel-in" class="form-input" maxlength="150" placeholder="z.B. Sonnenaufgang am Hegne-Ufer"></div>
      <div class="section-label" style="margin-bottom:8px">Wofür darf der Verein das Foto verwenden? *</div>
      <div class="pill-row" id="ab-verw">${VERWENDUNG.map(([k, l]) => `<button type="button" class="pill active" data-v="${k}">${l}</button>`).join('')}</div>
      <div style="font-size:.74rem;color:var(--ink3);margin-top:8px">Das Foto wird in Originalqualität übertragen und landet zusätzlich im Medienarchiv des Vereins.</div>
      <div id="ab-fortschritt" style="font-size:.82rem;margin-top:10px"></div>`,
    foot: `<button class="btn btn-go btn-full" id="ab-senden" disabled>Einreichen</button>`,
  });
  const $ = s => sh.el.querySelector(s);
  let datei = null;
  $('#ab-datei').addEventListener('change', e => {
    datei = e.target.files[0] || null;
    $('#ab-senden').disabled = !datei;
    if (datei) {
      const img = $('#ab-vorschau'); img.style.display = 'block'; img.src = URL.createObjectURL(datei);
      img.onerror = () => { img.style.display = 'none'; };   // z.B. HEIC in Chrome — Upload klappt trotzdem
      $('#ab-wahl-lbl').firstChild.textContent = '🖼 ' + datei.name + ' ';
    }
  });
  $('#ab-verw').addEventListener('click', e => { const b = e.target.closest('[data-v]'); if (b) b.classList.toggle('active'); });
  $('#ab-senden').addEventListener('click', async () => {
    const verw = [...sh.el.querySelectorAll('#ab-verw .active')].map(b => b.dataset.v);
    if (!verw.length) { toast('Bitte mindestens eine Verwendung auswählen', 'error'); return; }
    const btn = $('#ab-senden'); btn.disabled = true; btn.textContent = 'Wird hochgeladen…';
    try {
      await post('/api/medien/ordner.php', { aktion: 'beitrag', id: a.medien_ordner_id, verwendung: verw, kommentar: '' });
      const stop = medienUpload.subscribe(l => {
        const it = l.find(i => i.ordnerId === a.medien_ordner_id && i.name === datei.name);
        if (it) $('#ab-fortschritt').textContent = it.status === 'vorschau' ? 'Vorschau wird erstellt…' : `${Math.floor(it.sent / it.size * 100)} % übertragen`;
      });
      const it = await medienUpload.einzeln(a.medien_ordner_id, datei);
      stop();
      if (it.status !== 'fertig' || !it.id) throw new Error(it.fehler || 'Upload fehlgeschlagen');
      await post(API, { aktion: 'einreichen', id: a.id, datei_id: it.id, titel: $('#ab-titel-in').value });
      toast('Dein Foto ist eingereicht – viel Glück!', 'success');
      sh.close(); neu();
    } catch (e) { toast(e.message, 'error', 5000); btn.disabled = false; btn.textContent = 'Einreichen'; }
  });
}

// ── Editor (Vorstand) ─────────────────────────────────────────────
const lokal = d => { const p = n => String(n).padStart(2, '0'); return `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}T${p(d.getHours())}:${p(d.getMinutes())}`; };
const ausDb = s => s ? s.replace(' ', 'T').slice(0, 16) : '';

async function editor(a, nachher) {
  const foto = a.typ === 'foto';
  const neu = !a.id;
  let gruppen = [];
  try { gruppen = (await get(`${API}?gruppen=1`)).gruppen || []; } catch {}
  const jetzt = new Date(); jetzt.setMinutes(Math.ceil(jetzt.getMinutes() / 15) * 15, 0, 0);
  const plus = (t, n) => { const d = new Date(t); d.setDate(d.getDate() + n); d.setHours(20, 0, 0, 0); return d; };
  const v = {
    start: ausDb(a.start_at) || lokal(jetzt),
    ab: ausDb(a.abstimmung_ab) || lokal(plus(jetzt, 7)),
    ende: ausDb(a.ende_at) || lokal(plus(jetzt, foto ? 14 : 7)),
  };
  const opts = a.optionen?.map(o => o.text) || ['', ''];
  const gesperrt = !!a.gesperrt;
  const schalter = (k, label, an, dis = false, hinweis = '') => `<label style="display:flex;gap:10px;align-items:flex-start;padding:7px 0;font-size:.88rem${dis ? ';opacity:.55' : ''}">
    <input type="checkbox" data-k="${k}" ${an ? 'checked' : ''} ${dis ? 'disabled' : ''} style="margin-top:3px"><span>${label}${hinweis ? `<br><span style="font-size:.74rem;color:var(--ink3)">${hinweis}</span>` : ''}</span></label>`;

  const sh = openSheet({
    title: neu ? (foto ? 'Neuer Fotowettbewerb' : 'Neue Abstimmung') : 'Bearbeiten',
    sub: gesperrt ? 'Es wurde schon abgestimmt – Antworten und öffentlich/geheim sind gesperrt.' : '',
    body: `
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="ed-titel">${foto ? 'Titel des Wettbewerbs' : 'Frage'} *</label>
        <input id="ed-titel" class="form-input" maxlength="255" value="${esc(a.titel || '')}" placeholder="${foto ? 'z.B. Bestes Paddelfoto 2026' : 'z.B. Wohin soll die Herbstausfahrt gehen?'}"></div>
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="ed-erkl">Erklärtext (optional)</label>
        <textarea id="ed-erkl" class="form-textarea" rows="3" placeholder="Worum geht es genau?">${esc(a.erklaerung || '')}</textarea></div>
      <div class="form-group" style="margin-bottom:8px"><label class="form-label" for="ed-start">${foto ? 'Sichtbar & Einreichen ab' : 'Start (ab dann sichtbar)'} *</label>
        <input id="ed-start" type="datetime-local" class="form-input" value="${v.start}"></div>
      ${foto ? `<div class="form-group" style="margin-bottom:8px"><label class="form-label" for="ed-ab">Abstimmung ab (keine neuen Fotos mehr) *</label>
        <input id="ed-ab" type="datetime-local" class="form-input" value="${v.ab}"></div>` : ''}
      <div class="form-group" style="margin-bottom:12px"><label class="form-label" for="ed-ende">Ende *</label>
        <input id="ed-ende" type="datetime-local" class="form-input" value="${v.ende}"></div>
      ${!foto ? `<div class="section-label" style="margin-bottom:6px">Antworten *</div>
        <div id="ed-opts">${opts.map(t => optZeile(t, gesperrt)).join('')}</div>
        ${gesperrt ? '' : `<button type="button" class="pill" id="ed-opt-plus" style="margin:6px 0 10px">＋ Antwort</button>`}
        ${schalter('mehrfach', 'Mehrere Antworten ankreuzbar', a.mehrfach, gesperrt)}` : ''}
      <div class="form-group" style="margin:6px 0 10px" id="ed-max-wrap"><label class="form-label" for="ed-max">${foto ? 'Stimmen pro Person' : 'Höchstens ankreuzbar'}</label>
        <input id="ed-max" type="number" min="1" max="20" class="form-input" style="width:110px" value="${a.max_stimmen || (foto ? 1 : 2)}" ${gesperrt ? 'disabled' : ''}></div>
      <div class="section-label" style="margin:6px 0 2px">Einstellungen</div>
      ${schalter('aenderbar', 'Stimme bis zum Ende änderbar', a.aenderbar ?? true)}
      ${schalter('zwischenergebnis', 'Zwischenergebnis direkt nach der eigenen Stimme', a.zwischenergebnis ?? false)}
      ${schalter('ergebnis_anzeigen', 'Ergebnis nach dem Ende für Mitglieder anzeigen', a.ergebnis_anzeigen ?? true, false, 'Aus = nur der Vorstand sieht das Ergebnis')}
      ${schalter('oeffentlich', 'Öffentlich – man sieht, wer wie abgestimmt hat', a.oeffentlich ?? false, gesperrt, 'Aus = geheim: niemand sieht es, auch nicht der Vorstand')}
      ${foto ? schalter('fotograf_sichtbar', 'Fotografen während der Laufzeit anzeigen', a.fotograf_sichtbar ?? false, false, 'Aus = anonym bis zum Ende') : ''}
      <div class="form-group" style="margin:10px 0"><label class="form-label" for="ed-gruppe">Wer darf mitmachen?</label>
        <select id="ed-gruppe" class="form-input"><option value="">Alle Mitglieder</option>
          ${gruppen.map(g => `<option value="${g.id}" ${+a.gruppe_id === +g.id ? 'selected' : ''}>Nur Trainingsgruppe: ${esc(g.name)}</option>`).join('')}</select></div>
      ${schalter('push', 'Push-Benachrichtigungen (Start' + (foto ? ', Abstimmungsbeginn' : '') + ', Erinnerung an Nicht-Abstimmer, Ergebnis)', a.push ?? true)}`,
    foot: `<button class="btn btn-river btn-full" id="ed-ok">${neu ? 'Anlegen' : 'Speichern'}</button>`,
  });
  const $ = s => sh.el.querySelector(s);
  const maxWrap = () => { if (!foto) $('#ed-max-wrap').style.display = $('[data-k="mehrfach"]').checked ? '' : 'none'; };
  maxWrap();
  $('[data-k="mehrfach"]')?.addEventListener('change', maxWrap);
  $('#ed-opt-plus')?.addEventListener('click', () => { $('#ed-opts').insertAdjacentHTML('beforeend', optZeile('', false)); bindOpt(); });
  const bindOpt = () => sh.el.querySelectorAll('[data-opt-del]').forEach(b => { b.onclick = () => { if (sh.el.querySelectorAll('.ed-opt').length > 2) b.closest('.ed-opt').remove(); }; });
  bindOpt();
  $('#ed-ok').addEventListener('click', async () => {
    const k = n => !!$(`[data-k="${n}"]`)?.checked;
    const daten = {
      aktion: 'speichern', id: a.id || null, typ: a.typ,
      titel: $('#ed-titel').value, erklaerung: $('#ed-erkl').value,
      start_at: $('#ed-start').value, abstimmung_ab: $('#ed-ab')?.value || null, ende_at: $('#ed-ende').value,
      optionen: [...sh.el.querySelectorAll('.ed-opt input')].map(i => i.value),
      mehrfach: k('mehrfach'), max_stimmen: +$('#ed-max').value || 1,
      aenderbar: k('aenderbar'), zwischenergebnis: k('zwischenergebnis'), ergebnis_anzeigen: k('ergebnis_anzeigen'),
      oeffentlich: k('oeffentlich'), fotograf_sichtbar: k('fotograf_sichtbar'),
      gruppe_id: $('#ed-gruppe').value || null, push: k('push'),
    };
    try {
      const r = await post(API, daten);
      toast(neu ? 'Angelegt' : 'Gespeichert', 'success');
      sh.close();
      if (nachher) nachher(); else location.hash = `#/abstimmungen?id=${r.id}`;
    } catch (e) { toast(e.message, 'error', 5000); }
  });
}

function optZeile(text, gesperrt) {
  return `<div class="ed-opt" style="display:flex;gap:6px;margin-bottom:6px">
    <input class="form-input" maxlength="255" value="${esc(text)}" placeholder="Antwort" ${gesperrt ? 'disabled' : ''}>
    ${gesperrt ? '' : `<button type="button" class="btn-icon" data-opt-del aria-label="Entfernen">✕</button>`}</div>`;
}

function setupHeader(title, zurueck) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = zurueck
    ? `<button class="btn-icon" id="ab-back" aria-label="Zurück"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><polyline points="15 18 9 12 15 6"/></svg></button><span class="header-title">${title}</span>`
    : `<button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button><span class="header-title">${title}</span>`;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
  hdr.querySelector('#ab-back')?.addEventListener('click', () => { location.hash = '#/abstimmungen'; });
}
