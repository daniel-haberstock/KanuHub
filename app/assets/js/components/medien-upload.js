/**
 * Upload-Warteschlange für das Medienarchiv (api/medien/upload.php).
 *
 * - Originale bit-genau: Datei wird in Stücken gesendet, jedes Stück mit SHA-256 geprüft
 * - Wiederaufnahme: nach Netzabbruch/App im Hintergrund geht es ab dem letzten Stück weiter
 * - 3 Dateien parallel, beliebig viele in der Warteschlange
 * - Vorschaubild erzeugt das Gerät (kann HEIC/Videos, der Server nicht)
 *
 * Die Warteschlange ist ein Modul-Singleton: sie läuft weiter, wenn man die Seite wechselt.
 *   medienUpload.add(ordnerId, fileList)
 *   medienUpload.subscribe(fn) → fn(items) bei jeder Änderung; gibt unsubscribe zurück
 *   medienUpload.einzeln(ordnerId, file) → Promise mit dem fertigen Eintrag (Fotowettbewerb)
 */
import { state } from '../app.js';

const PARALLEL = 3;
const VERSUCHE = 8;
const THUMB_SEITE = 480;
const GROSS_SEITE = 1600;   // Anzeigebild (Fotowettbewerb, Ansicht) — Originale (HEIC/RAW) kann nicht jeder Browser zeigen

const items = [];          // {key, ordnerId, file, name, size, status, sent, fehler, id}
const hoerer = new Set();
let laufend = 0;
let wakeLock = null;

const melde = () => { for (const fn of hoerer) { try { fn(items); } catch {} } };
const warte = ms => new Promise(r => setTimeout(r, ms));

export const medienUpload = {
  add(ordnerId, files) {
    for (const file of files) {
      const key = `${ordnerId}|${file.name}|${file.size}|${file.lastModified}`;
      if (items.some(i => i.key === key && !['fehler'].includes(i.status))) continue;
      const alt = items.findIndex(i => i.key === key);
      if (alt >= 0) items.splice(alt, 1);
      items.push({ key, ordnerId, file, name: file.name, size: file.size, status: 'wartet', sent: 0, fehler: '', id: null });
    }
    melde();
    pumpe();
  },
  subscribe(fn) { hoerer.add(fn); fn(items); return () => hoerer.delete(fn); },
  /** Fehlgeschlagene erneut versuchen */
  retry(ordnerId) {
    for (const i of items) if (i.ordnerId === ordnerId && i.status === 'fehler') { i.status = 'wartet'; i.fehler = ''; }
    melde(); pumpe();
  },
  /** Erledigte aus der Liste entfernen */
  aufraeumen(ordnerId) {
    for (let k = items.length - 1; k >= 0; k--) {
      if (items[k].ordnerId === ordnerId && ['fertig', 'doppelt', 'schon_da'].includes(items[k].status)) items.splice(k, 1);
    }
    melde();
  },
  aktiv: () => items.some(i => ['wartet', 'laeuft'].includes(i.status)),
  /** Eine Datei hochladen und auf das Ende warten → {status, id, fehler} */
  einzeln(ordnerId, file) {
    return new Promise(fertig => {
      const key = `${ordnerId}|${file.name}|${file.size}|${file.lastModified}`;
      const ende = ['fertig', 'doppelt', 'schon_da', 'fehler'];
      // Erledigten Eintrag derselben Datei entfernen (z.B. Foto zurückgezogen und neu eingereicht)
      const alt = items.findIndex(i => i.key === key && ende.includes(i.status));
      if (alt >= 0) items.splice(alt, 1);
      let ab = null;
      ab = medienUpload.subscribe(liste => {
        const it = liste.find(i => i.key === key);
        if (it && ende.includes(it.status)) { setTimeout(() => ab?.(), 0); fertig(it); }
      });
      medienUpload.add(ordnerId, [file]);
    });
  },
};

// Seite nicht versehentlich schließen, solange noch hochgeladen wird
window.addEventListener('beforeunload', e => {
  if (medienUpload.aktiv()) { e.preventDefault(); e.returnValue = ''; }
});
// Bildschirm wach halten (iOS/Android stoppen Uploads sonst beim Sperren)
async function wachHalten(an) {
  try {
    if (an && !wakeLock && 'wakeLock' in navigator && document.visibilityState === 'visible') {
      wakeLock = await navigator.wakeLock.request('screen');
      wakeLock.addEventListener('release', () => { wakeLock = null; });
    } else if (!an && wakeLock) { await wakeLock.release(); wakeLock = null; }
  } catch { wakeLock = null; }
}
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible' && medienUpload.aktiv()) { wachHalten(true); pumpe(); }
});
window.addEventListener('online', () => pumpe());

function pumpe() {
  wachHalten(medienUpload.aktiv());
  while (laufend < PARALLEL) {
    const next = items.find(i => i.status === 'wartet');
    if (!next) break;
    next.status = 'laeuft';
    laufend++;
    hochladen(next)
      .catch(err => { next.status = 'fehler'; next.fehler = err.message || 'Fehler'; })
      .finally(() => { laufend--; melde(); pumpe(); });
  }
  melde();
}

async function anfrage(url, body, extraHeaders = {}) {
  const headers = { ...extraHeaders };
  if (state.csrfToken) headers['X-CSRF-Token'] = state.csrfToken;
  const res = await fetch(url, { method: 'POST', credentials: 'include', headers, body });
  let data = null;
  try { data = await res.json(); } catch {}
  return { status: res.status, data };
}

async function sha256hex(buf) {
  const h = await crypto.subtle.digest('SHA-256', buf);
  return [...new Uint8Array(h)].map(b => b.toString(16).padStart(2, '0')).join('');
}

/** Wartet bei fehlendem Netz bis "online", sonst exponentiell */
async function pause(versuch) {
  if (!navigator.onLine) await new Promise(r => window.addEventListener('online', r, { once: true }));
  else await warte(Math.min(15000, 1000 * 2 ** versuch));
}

async function hochladen(it) {
  // 1) Start (oder Fortsetzen)
  let start;
  for (let v = 0; ; v++) {
    const r = await anfrage('/api/medien/upload.php?schritt=start', JSON.stringify({
      ordner_id: it.ordnerId, name: it.file.name, groesse: it.file.size,
      mime: it.file.type || mimeAusEndung(it.file.name),
      datei_datum: it.file.lastModified ? new Date(it.file.lastModified).toISOString() : null,
    }), { 'Content-Type': 'application/json' }).catch(() => ({ status: 0 }));
    if (r.status === 200) { start = r.data; break; }
    if (r.status && r.status < 500 && r.status !== 429) throw new Error(r.data?.error || `Fehler ${r.status}`);
    if (v >= VERSUCHE) throw new Error('Server nicht erreichbar');
    await pause(v);
  }
  if (start.schon_da) { it.status = 'schon_da'; it.sent = it.size; return; }
  it.id = start.id;
  let offset = start.empfangen || 0;
  const teil = start.teil_groesse || 4 * 1024 * 1024;
  it.sent = offset; melde();

  // 2) Stücke
  let fehlversuche = 0;
  let ergebnis = null;
  while (offset < it.size || !ergebnis?.fertig) {
    const stueck = await it.file.slice(offset, Math.min(it.size, offset + teil)).arrayBuffer();
    const sum = await sha256hex(stueck);
    const r = await anfrage(`/api/medien/upload.php?schritt=teil&id=${it.id}&offset=${offset}`, stueck,
      { 'Content-Type': 'application/octet-stream', 'X-Teil-Sha256': sum }).catch(() => ({ status: 0 }));
    if (r.status === 200) {
      offset = r.data.empfangen; it.sent = offset; fehlversuche = 0; melde();
      if (r.data.fertig) { ergebnis = r.data; break; }
      continue;
    }
    if (r.status === 409 && r.data && typeof r.data.empfangen === 'number') {
      offset = r.data.empfangen; it.sent = offset; continue;          // wieder aufsetzen
    }
    if ([400, 401, 403, 404, 413, 415, 507].includes(r.status)) throw new Error(r.data?.error || `Fehler ${r.status}`);
    if (++fehlversuche > VERSUCHE) throw new Error('Verbindung zu instabil – bitte erneut versuchen');
    await pause(fehlversuche);
  }
  if (ergebnis.doppelt) { it.status = 'doppelt'; return; }

  // 3) Vorschau (Fehler hier sind egal — die Datei ist sicher angekommen)
  it.status = 'vorschau'; melde();
  try {
    const blob = await vorschau(it.file, THUMB_SEITE);
    if (blob) await anfrage(`/api/medien/upload.php?schritt=thumb&id=${it.id}`, blob, { 'Content-Type': 'image/jpeg' });
    if (!(it.file.type || mimeAusEndung(it.file.name)).startsWith('video/')) {
      const gross = await vorschau(it.file, GROSS_SEITE, 0.85);
      if (gross) await anfrage(`/api/medien/upload.php?schritt=thumb&art=gross&id=${it.id}`, gross, { 'Content-Type': 'image/jpeg' });
    }
  } catch {}
  it.status = 'fertig';
  it.file = null;   // Speicher freigeben
}

function mimeAusEndung(name) {
  const ext = (name.split('.').pop() || '').toLowerCase();
  return ({ heic: 'image/heic', heif: 'image/heif', jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', dng: 'image/x-adobe-dng',
            mov: 'video/quicktime', mp4: 'video/mp4', m4v: 'video/mp4', avi: 'video/x-msvideo', mts: 'video/mp2t' })[ext] || '';
}

// ── Vorschaubilder ───────────────────────────────────────────────
async function vorschau(file, seite = THUMB_SEITE, qualitaet = 0.8) {
  const istVideo = (file.type || mimeAusEndung(file.name)).startsWith('video/');
  const quelle = istVideo ? await videoFrame(file) : await bildQuelle(file);
  if (!quelle) return null;
  const { bild, w, h } = quelle;
  const f = Math.min(1, seite / Math.max(w, h));
  const c = document.createElement('canvas');
  c.width = Math.round(w * f); c.height = Math.round(h * f);
  c.getContext('2d').drawImage(bild, 0, 0, c.width, c.height);
  bild.close?.();
  return new Promise(r => c.toBlob(r, 'image/jpeg', qualitaet));
}

async function bildQuelle(file) {
  try {
    const b = await createImageBitmap(file);
    return { bild: b, w: b.width, h: b.height };
  } catch {}
  // Fallback über <img> — Safari kann so auch HEIC
  const url = URL.createObjectURL(file);
  try {
    const img = await new Promise((ok, nein) => {
      const i = new Image();
      i.onload = () => ok(i); i.onerror = nein; i.src = url;
      setTimeout(nein, 15000);
    });
    return { bild: img, w: img.naturalWidth, h: img.naturalHeight };
  } catch { return null; }
  finally { setTimeout(() => URL.revokeObjectURL(url), 1000); }
}

async function videoFrame(file) {
  const url = URL.createObjectURL(file);
  const v = document.createElement('video');
  v.muted = true; v.playsInline = true; v.preload = 'auto'; v.src = url;
  try {
    await new Promise((ok, nein) => { v.onloadeddata = ok; v.onerror = nein; setTimeout(nein, 15000); });
    v.currentTime = Math.min(1, (v.duration || 2) / 2);
    await new Promise((ok, nein) => { v.onseeked = ok; setTimeout(nein, 10000); });
    return { bild: v, w: v.videoWidth, h: v.videoHeight };
  } catch { return null; }
  finally { setTimeout(() => URL.revokeObjectURL(url), 1000); }
}
