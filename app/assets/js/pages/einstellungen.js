import { state } from '../app.js';
import { get, post } from '../api.js';
import { toast } from '../components/toast.js';
import { openDrawer } from '../components/drawer.js';
import { renderBottomNav } from '../components/bottom-nav.js';

export async function render(container) {
  setupHeader();

  container.innerHTML = `<div style="padding:16px"><div style="color:var(--ink3)">Lädt…</div></div>`;

  let profil;
  try {
    profil = await get('/api/mitglieder/einstellungen.php');
  } catch {
    container.innerHTML = `<div style="padding:16px;color:var(--warn)">Fehler beim Laden.</div>`;
    return;
  }

  container.innerHTML = `
    <div style="padding:16px">

      <!-- Mitglieder-Verzeichnis -->
      <div class="card" style="margin-bottom:16px">
        <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--ink3);margin-bottom:12px;font-weight:600">Mitglieder-Verzeichnis</div>

        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px">
          <div>
            <div style="font-weight:600;font-size:.95rem">Im Verzeichnis sichtbar</div>
            <div style="font-size:.8rem;color:var(--ink3);margin-top:2px">
              Du erscheinst in der Mitgliederliste und kannst sie selbst einsehen
            </div>
          </div>
          ${toggleBtn('sichtbar', profil.sichtbar)}
        </div>

        ${profil.hat_ausgeblendet && !profil.sichtbar ? `
          <div style="font-size:.8rem;color:var(--warn);margin-top:6px">
            Du hast dein einmaliges Ausblenden verwendet. Du kannst dich wieder sichtbar machen, aber danach nicht mehr ausblenden.
          </div>
        ` : ''}
        ${!profil.kann_ausblenden && profil.sichtbar ? `
          <div style="font-size:.8rem;color:var(--ink3);margin-top:6px">
            Du hast dein einmaliges Ausblenden bereits verwendet. Ein erneutes Ausblenden ist nicht mehr möglich.
          </div>
        ` : ''}

        <!-- Telefon -->
        <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--line)">
          <label class="form-label" style="font-weight:600">Telefon</label>
          <div style="display:flex;gap:8px;margin-bottom:10px">
            <input id="telefon-input" class="form-input" type="tel" placeholder="+49 …"
              value="${htmlEsc(profil.telefon ?? '')}" style="flex:1">
            <button id="telefon-save" class="btn btn-river">Speichern</button>
          </div>
          <div style="font-size:.75rem;color:var(--ink3);margin-bottom:6px">Wer darf meine Telefonnummer sehen?</div>
          ${zielgruppePills('telefon-zg', profil.telefon_zielgruppe ?? (profil.telefon_sichtbar ? 'mitglieder' : 'privat'))}
        </div>

        <!-- E-Mail -->
        <div style="margin-top:16px;padding-top:16px;border-top:1px solid var(--line)">
          <label class="form-label" style="font-weight:600">E-Mail</label>
          <div style="display:flex;gap:8px;margin-bottom:10px">
            <input id="email-input" class="form-input" type="email" placeholder="name@example.com"
              value="${htmlEsc(profil.email ?? '')}" style="flex:1">
            <button id="email-save" class="btn btn-river">Speichern</button>
          </div>
          <div style="font-size:.75rem;color:var(--ink3);margin-bottom:6px">Wer darf meine E-Mail sehen?</div>
          ${zielgruppePills('email-zg', profil.email_zielgruppe ?? (profil.email_sichtbar ? 'mitglieder' : 'privat'))}
        </div>
      </div>

      <div class="card" style="margin-bottom:16px;background:var(--foam)">
        <div style="font-size:.85rem;color:var(--ink2);line-height:1.4">
          ℹ️ Die <strong>Statistik-Sichtbarkeit</strong> stellst du im Bootshaus-Fahrtenbuch ein.
        </div>
      </div>

      <!-- App installieren (Vollbild) -->
      <div class="card" style="margin-bottom:16px">
        <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--ink3);margin-bottom:12px;font-weight:600">App installieren</div>
        <div id="install-status-content" style="font-size:.88rem;color:var(--ink2)">Lädt…</div>
      </div>

      <!-- Push-Benachrichtigung (System) -->
      <div class="card" style="margin-bottom:16px">
        <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--ink3);margin-bottom:12px;font-weight:600">Push-Benachrichtigung</div>
        <div id="push-status-content" style="font-size:.88rem;color:var(--ink2)">Lädt…</div>
      </div>

      <!-- Benachrichtigungen pro Kanal/Brett -->
      <div class="card" style="margin-bottom:16px">
        <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--ink3);margin-bottom:12px;font-weight:600">Benachrichtigungen</div>

        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)">
          <div style="flex:1;padding-right:10px">
            <div style="font-weight:600;font-size:.9rem">Termin-Erinnerungen</div>
            <div style="font-size:.78rem;color:var(--ink3);margin-top:2px">
              Push 1 Tag und 2h vor angemeldeten Terminen (Vortags ggf. weitere Reminder, je nach Termin-Konfiguration)
            </div>
          </div>
          ${toggleBtn('termin-erinnerung', profil.termin_erinnerung)}
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)">
          <div style="flex:1;padding-right:10px">
            <div style="font-weight:600;font-size:.9rem">News-Benachrichtigungen</div>
            <div style="font-size:.78rem;color:var(--ink3);margin-top:2px">
              Sofort-Push bei neuen Vereins-News
            </div>
          </div>
          ${toggleBtn('news-benachrichtigung', profil.news_benachrichtigung)}
        </div>

        <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)">
          <div style="flex:1;padding-right:10px">
            <div style="font-weight:600;font-size:.9rem">Push nach jeder Fahrt</div>
            <div style="font-size:.78rem;color:var(--ink3);margin-top:2px">
              Vorjahr-Vergleich + Ranglisten-Position + nächstes Badge
            </div>
          </div>
          ${toggleBtn('nach-fahrt-push', profil.nach_fahrt_push ?? true)}
        </div>

        <div style="font-size:.78rem;color:var(--ink3);margin-top:10px;font-style:italic">
          Hinweis: Vorgemerkte Termine („🔖 Vormerken") senden Push immer — unabhängig von dieser Einstellung.
        </div>

        <div id="benachrichtigungen-content" style="font-size:.88rem;color:var(--ink3);margin-top:10px">Lädt…</div>
      </div>

      ${window.KH_CONFIG?.sosEnabled === false ? '' : `
      <!-- Notfall-Kontakte -->
      <div class="card" style="margin-bottom:16px;border-left:4px solid var(--warn)">
        <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--ink3);margin-bottom:8px;font-weight:600">🛟 Notfall-Kontakte</div>
        <div style="font-size:.78rem;color:var(--ink3);margin-bottom:12px">
          Bis zu 3 Kontakte mit Priorität. Werden bei einem SOS dem Vorstand angezeigt
          (mit Tap-to-Call). Sichtbar auch für Mitglieder auf gemeinsamer Tour.
        </div>
        <div id="notfall-slots"></div>
        <button class="btn btn-river btn-full btn-sm" id="notfall-save" style="margin-top:8px">Speichern</button>
      </div>
      `}

      <!-- App-Info -->
      <div class="card" style="margin-bottom:16px">
        <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.06em;color:var(--ink3);margin-bottom:8px;font-weight:600">ℹ️ App-Info</div>
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap">
          <div>
            <div style="font-weight:600">${window.KH_CONFIG?.clubShort ?? 'KH'} App</div>
            <div style="font-size:.85rem;color:var(--ink2)">Version ${window.KH_CONFIG?.appVersion ?? '?'}</div>
          </div>
          <button type="button" class="btn btn-river btn-sm" id="btnCheckUpdate">
            <i class="bi bi-arrow-clockwise"></i> Update prüfen
          </button>
        </div>
        <div id="updateStatus" style="font-size:.82rem;color:var(--ink3);margin-top:8px"></div>
      </div>

    </div>
  `;

  // Notfall-Kontakte laden (nur wenn SOS aktiv)
  if (window.KH_CONFIG?.sosEnabled !== false) loadNotfallKontakte();

  // App-Info: Update prüfen — fragt /api/app/version.php (nie gecached) ab und
  // vergleicht mit der geladenen Version. Bei neuerer Version: hartes Update
  // (Cache leeren + SW entregistrieren + Reload), zuverlässiger als SW-only.
  document.getElementById('btnCheckUpdate')?.addEventListener('click', async () => {
    const status = document.getElementById('updateStatus');
    if (!status) return;
    status.textContent = 'Suche Update …';
    try {
      const res = await fetch('/api/app/version.php', { cache: 'no-store', credentials: 'include' });
      const info = await res.json();
      const loaded = window.KH_CONFIG?.appVersion || '0.0.0';
      const required = info.required || info.running || '0.0.0';
      const cmp = (a, b) => {
        const pa = String(a).split('.').map(n => parseInt(n,10)||0);
        const pb = String(b).split('.').map(n => parseInt(n,10)||0);
        for (let i = 0; i < Math.max(pa.length, pb.length); i++) {
          if ((pa[i]||0) < (pb[i]||0)) return -1;
          if ((pa[i]||0) > (pb[i]||0)) return 1;
        }
        return 0;
      };
      if (cmp(loaded, required) < 0) {
        status.innerHTML = `✅ Update verfügbar (${loaded} → ${required}) — App wird aktualisiert …`;
        setTimeout(() => { if (window.khHardUpdate) window.khHardUpdate(); }, 800);
      } else {
        status.textContent = `✓ Du hast die neueste Version (${loaded}).`;
      }
    } catch (e) {
      status.textContent = 'Fehler beim Update-Check: ' + (e.message || 'unbekannt');
    }
  });

  // Sichtbar-Toggle (mit Ein-mal-pro-Aus-Logik)
  let kannAusblenden = profil.kann_ausblenden;
  document.getElementById('toggle-sichtbar')?.addEventListener('click', async () => {
    const isOn = document.getElementById('toggle-sichtbar').dataset.on === '1';
    const naechste = !isOn;
    if (!naechste && !kannAusblenden) {
      toast('Du hast dein einmaliges Ausblenden bereits verwendet', 'error');
      return;
    }
    try {
      const result = await post('/api/mitglieder/einstellungen.php', {
        aktion: naechste ? 'sichtbar_ein' : 'sichtbar_aus'
      });
      const next = !!result.sichtbar;
      if (result.hat_ausgeblendet) kannAusblenden = false;
      flipToggle('sichtbar', next);
      state.user = { ...state.user, sichtbar: next };
      renderBottomNav();
      toast(next ? 'Du bist jetzt sichtbar' : 'Du bist jetzt ausgeblendet', 'success');
    } catch (err) {
      toast(err.message ?? 'Fehler', 'error');
    }
  });

  // Telefon-Zielgruppe (3 Pills)
  document.querySelectorAll('#telefon-zg button').forEach(btn => {
    btn.addEventListener('click', async () => {
      const val = btn.dataset.val;
      const prev = document.getElementById('telefon-zg').dataset.current;
      setZielgruppeActive('telefon-zg', val);
      try {
        await post('/api/mitglieder/einstellungen.php', { aktion: 'telefon_zielgruppe', zielgruppe: val });
        toast('Sichtbarkeit gespeichert', 'success');
      } catch (err) {
        setZielgruppeActive('telefon-zg', prev);
        toast(err.message ?? 'Fehler', 'error');
      }
    });
  });

  // E-Mail-Zielgruppe (3 Pills)
  document.querySelectorAll('#email-zg button').forEach(btn => {
    btn.addEventListener('click', async () => {
      const val = btn.dataset.val;
      const prev = document.getElementById('email-zg').dataset.current;
      setZielgruppeActive('email-zg', val);
      try {
        await post('/api/mitglieder/einstellungen.php', { aktion: 'email_zielgruppe', zielgruppe: val });
        toast('Sichtbarkeit gespeichert', 'success');
      } catch (err) {
        setZielgruppeActive('email-zg', prev);
        toast(err.message ?? 'Fehler', 'error');
      }
    });
  });

  // Termin-Erinnerung-Toggle
  document.getElementById('toggle-termin-erinnerung')?.addEventListener('click', async () => {
    const isOn = document.getElementById('toggle-termin-erinnerung').dataset.on === '1';
    try {
      const r = await post('/api/mitglieder/einstellungen.php', { aktion: 'termin_erinnerung', aktiv: !isOn });
      flipToggle('termin-erinnerung', !!r.termin_erinnerung);
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });

  // News-Benachrichtigung-Toggle
  document.getElementById('toggle-news-benachrichtigung')?.addEventListener('click', async () => {
    const isOn = document.getElementById('toggle-news-benachrichtigung').dataset.on === '1';
    try {
      const r = await post('/api/mitglieder/einstellungen.php', { aktion: 'news_benachrichtigung', aktiv: !isOn });
      flipToggle('news-benachrichtigung', !!r.news_benachrichtigung);
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });

  // Nach-Fahrt-Push-Toggle
  document.getElementById('toggle-nach-fahrt-push')?.addEventListener('click', async () => {
    const isOn = document.getElementById('toggle-nach-fahrt-push').dataset.on === '1';
    try {
      const r = await post('/api/mitglieder/einstellungen.php', { aktion: 'nach_fahrt_push', aktiv: !isOn });
      flipToggle('nach-fahrt-push', !!r.nach_fahrt_push);
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });

  // Notfall-Kontakte
  async function loadNotfallKontakte() {
    let kontakte = [];
    try { kontakte = await get('/api/mitglieder/notfall.php'); } catch {}
    const slots = document.getElementById('notfall-slots');
    if (!slots) return;
    let html = '';
    for (let i = 0; i < 3; i++) {
      const k = kontakte.find(x => +x.prio === i + 1) || { name: '', telefon: '', beziehung: '' };
      html += `
        <div style="display:grid;grid-template-columns:auto 1fr 1fr 1fr;gap:6px;align-items:center;margin-bottom:8px">
          <div style="font-family:var(--font-display);font-weight:700;color:var(--river);min-width:24px">${i+1}.</div>
          <input class="form-input" name="nk${i}-name" placeholder="Name" maxlength="120" value="${escAttr(k.name)}">
          <input class="form-input" name="nk${i}-tel" placeholder="Tel." maxlength="50" value="${escAttr(k.telefon)}">
          <input class="form-input" name="nk${i}-bez" placeholder="Beziehung" maxlength="60" value="${escAttr(k.beziehung)}">
        </div>`;
    }
    slots.innerHTML = html;
  }
  document.getElementById('notfall-save')?.addEventListener('click', async () => {
    const kontakte = [];
    for (let i = 0; i < 3; i++) {
      const name = document.querySelector(`[name="nk${i}-name"]`)?.value.trim() ?? '';
      const tel  = document.querySelector(`[name="nk${i}-tel"]`)?.value.trim() ?? '';
      const bez  = document.querySelector(`[name="nk${i}-bez"]`)?.value.trim() ?? '';
      if (name || tel) kontakte.push({ name, telefon: tel, beziehung: bez });
    }
    try {
      await post('/api/mitglieder/notfall.php', { kontakte });
      toast('Notfall-Kontakte gespeichert', 'success');
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });
  function escAttr(s) {
    return String(s ?? '').replace(/"/g, '&quot;').replace(/</g, '&lt;');
  }

  // Telefon speichern
  document.getElementById('telefon-save')?.addEventListener('click', async () => {
    const tel = document.getElementById('telefon-input')?.value.trim() ?? '';
    try {
      await post('/api/mitglieder/einstellungen.php', { aktion: 'telefon', telefon: tel });
      toast('Gespeichert', 'success');
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });

  // E-Mail speichern
  document.getElementById('email-save')?.addEventListener('click', async () => {
    const mail = document.getElementById('email-input')?.value.trim() ?? '';
    try {
      await post('/api/mitglieder/einstellungen.php', { aktion: 'email', email: mail });
      toast('Gespeichert', 'success');
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  });

  // App-Installation (PWA Vollbild)
  renderInstallStatus();

  // Push-Status + manuelle Aktivierung
  renderPushStatus();

  // Benachrichtigungen laden + rendern
  await loadBenachrichtigungen();
}

function renderInstallStatus() {
  const el = document.getElementById('install-status-content');
  if (!el) return;

  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  const isIOS = /iP(hone|od|ad)/.test(navigator.userAgent);
  const isAndroid = /android/i.test(navigator.userAgent);

  if (isStandalone) {
    el.innerHTML = `<div style="color:var(--ok)">✓ App ist installiert und läuft im Vollbild-Modus.</div>`;
    return;
  }

  if (isIOS) {
    el.innerHTML = `
      <div style="margin-bottom:10px">Installiere die App, um die Browser-Adresszeile auszublenden und Push-Benachrichtigungen zu erhalten:</div>
      <ol style="padding-left:20px;margin:0;font-size:.85rem">
        <li>In <strong>Safari</strong> unten das Teilen-Icon
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle">
            <path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><polyline points="16 6 12 2 8 6"/><line x1="12" y1="2" x2="12" y2="15"/>
          </svg>
          antippen
        </li>
        <li><strong>"Zum Home-Bildschirm"</strong> wählen</li>
        <li>App vom Home-Bildschirm starten — Vollbild + Push aktiv</li>
      </ol>`;
    return;
  }

  // Android / Desktop Chrome
  if (state.installPrompt) {
    el.innerHTML = `
      <div style="margin-bottom:10px">Installiere die App für Vollbild-Modus und Push-Benachrichtigungen:</div>
      <button id="install-app-btn" class="btn btn-river btn-full">Jetzt installieren</button>
    `;
    document.getElementById('install-app-btn')?.addEventListener('click', async () => {
      try {
        state.installPrompt.prompt();
        const choice = await state.installPrompt.userChoice;
        if (choice.outcome === 'accepted') {
          toast('App wird installiert', 'success');
          state.installPrompt = null;
          setTimeout(() => renderInstallStatus(), 500);
        }
      } catch (err) {
        toast(err.message ?? 'Installation fehlgeschlagen', 'error');
      }
    });
    return;
  }

  if (isAndroid) {
    el.innerHTML = `
      <div style="margin-bottom:8px">Falls hier kein Installations-Knopf erscheint:</div>
      <ol style="padding-left:20px;margin:0;font-size:.85rem">
        <li>Browser-Menü öffnen (drei Punkte oben rechts)</li>
        <li><strong>"App installieren"</strong> oder <strong>"Zum Startbildschirm hinzufügen"</strong> wählen</li>
      </ol>`;
    return;
  }

  el.innerHTML = `<div style="color:var(--ink3)">Im Browser-Menü "App installieren" wählen für den Vollbild-Modus.</div>`;
}

function renderPushStatus() {
  const el = document.getElementById('push-status-content');
  if (!el) return;

  if (!('Notification' in window) || !('PushManager' in window) || !('serviceWorker' in navigator)) {
    el.innerHTML = `<div style="color:var(--warn)">Dieser Browser unterstützt keine Push-Benachrichtigungen.</div>`;
    return;
  }

  const config = window.KH_CONFIG;
  if (!config?.vapidPublicKey) {
    el.innerHTML = `<div style="color:var(--warn)">Push-Server nicht konfiguriert.</div>`;
    return;
  }

  const isIOS = /iP(hone|od|ad)/.test(navigator.userAgent);
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;

  if (isIOS && !isStandalone) {
    el.innerHTML = `
      <div style="margin-bottom:8px"><strong>Auf iOS muss die App installiert werden:</strong></div>
      <ol style="padding-left:20px;margin:0">
        <li>Safari unten: <strong>Teilen-Symbol</strong> antippen</li>
        <li><strong>"Zum Home-Bildschirm"</strong> wählen</li>
        <li>Anschließend die App vom Home-Bildschirm starten und hier nochmal vorbeischauen</li>
      </ol>`;
    return;
  }

  const perm = Notification.permission;
  if (perm === 'denied') {
    el.innerHTML = `<div style="color:var(--warn)">Benachrichtigungen sind im Browser blockiert. Erlaubnis muss in den Browser-Einstellungen für diese Seite manuell aktiviert werden.</div>`;
    return;
  }

  if (perm === 'granted') {
    el.innerHTML = `
      <div style="color:var(--ok);margin-bottom:8px">✓ Push-Benachrichtigungen sind aktiv.</div>
      <button id="push-test-btn" class="btn btn-ghost btn-sm">Test-Subscription erneuern</button>
    `;
    document.getElementById('push-test-btn')?.addEventListener('click', () => activatePush());
    return;
  }

  // perm === 'default' → noch nie gefragt
  el.innerHTML = `
    <div style="margin-bottom:10px">Du erhältst Benachrichtigungen über neue Chat-Nachrichten und Brett-Einträge.</div>
    <button id="push-enable-btn" class="btn btn-river btn-full">Aktivieren</button>
  `;
  document.getElementById('push-enable-btn')?.addEventListener('click', () => activatePush());
}

async function activatePush() {
  try {
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
      toast('Erlaubnis nicht erteilt', 'error');
      renderPushStatus();
      return;
    }
    const reg = await navigator.serviceWorker.ready;
    const vapid = window.KH_CONFIG.vapidPublicKey;

    const padding = '='.repeat((4 - vapid.length % 4) % 4);
    const base64  = (vapid + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw     = atob(base64);
    const key     = Uint8Array.from([...raw].map(c => c.charCodeAt(0)));

    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
    await post('/api/push/subscribe.php', sub.toJSON());
    toast('Push aktiviert', 'success');
    renderPushStatus();
  } catch (err) {
    toast(err.message ?? 'Fehler beim Aktivieren', 'error');
    console.error('[push activate]', err);
  }
}

async function loadBenachrichtigungen() {
  const el = document.getElementById('benachrichtigungen-content');
  if (!el) return;
  let prefs;
  try {
    prefs = await get('/api/benachrichtigungen.php');
  } catch {
    el.innerHTML = `<div style="color:var(--warn)">Fehler beim Laden der Einstellungen.</div>`;
    return;
  }

  el.innerHTML = `
    <div style="margin-bottom:14px">
      <div style="font-weight:600;font-size:.95rem;color:var(--ink);margin-bottom:6px">Schwarzes Brett — generell</div>
      ${toggleRow('brett_allgemein', 0, 'Bei neuen Einträgen benachrichtigen', prefs.brett_allgemein)}
      <div style="font-size:.78rem;color:var(--ink3);margin-top:4px">Diese Einstellung kann pro Kategorie unten überschrieben werden.</div>
    </div>

    ${prefs.brett.length ? `
    <div style="margin-bottom:14px;padding-top:10px;border-top:1px solid var(--line)">
      <div style="font-weight:600;font-size:.9rem;color:var(--ink);margin-bottom:6px">Brett-Kategorien</div>
      ${prefs.brett.map(b => toggleRow('brett', b.id, b.name, b.notify)).join('')}
    </div>` : ''}

    ${prefs.chat.length ? `
    <div style="padding-top:10px;border-top:1px solid var(--line)">
      <div style="font-weight:600;font-size:.9rem;color:var(--ink);margin-bottom:6px">Chat-Kanäle</div>
      ${prefs.chat.map(c => toggleRow('chat', c.id, c.name, c.notify)).join('')}
    </div>` : ''}
  `;

  // Alle Toggles verdrahten
  el.querySelectorAll('[data-notify-toggle]').forEach(btn => {
    btn.addEventListener('click', async () => {
      const typ    = btn.dataset.typ;
      const id     = parseInt(btn.dataset.id, 10);
      const next   = btn.dataset.notify !== '1';
      try {
        await post('/api/benachrichtigungen.php', { typ, id, notify: next });
        btn.dataset.notify = next ? '1' : '0';
        applyToggleStyle(btn);
      } catch (err) {
        toast(err.message ?? 'Fehler', 'error');
      }
    });
  });
}

function toggleRow(typ, id, label, notify) {
  return `
    <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--line)">
      <div style="font-size:.9rem;color:var(--ink2);flex:1;padding-right:10px">${label}</div>
      <button type="button" data-notify-toggle data-typ="${typ}" data-id="${id}" data-notify="${notify ? '1' : '0'}"
        style="background:${notify ? 'var(--river)' : 'var(--line)'};border:none;border-radius:13px;width:48px;height:26px;cursor:pointer;position:relative;transition:background .2s">
        <div style="position:absolute;top:3px;left:${notify ? '25px' : '3px'};width:20px;height:20px;border-radius:50%;background:#fff;transition:left .2s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></div>
      </button>
    </div>
  `;
}

function applyToggleStyle(btn) {
  const on = btn.dataset.notify === '1';
  btn.style.background = on ? 'var(--river)' : 'var(--line)';
  const knob = btn.firstElementChild;
  if (knob) knob.style.left = on ? '25px' : '3px';
}

function htmlEsc(s) {
  return String(s ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

function toggleBtn(name, on) {
  return `
    <button id="toggle-${name}" data-on="${on ? '1' : '0'}" type="button"
      style="background:${on ? 'var(--river)' : 'var(--line)'};border:none;border-radius:13px;width:48px;height:26px;cursor:pointer;position:relative;transition:background .2s;flex-shrink:0">
      <div style="position:absolute;top:3px;left:${on ? '25px' : '3px'};width:20px;height:20px;border-radius:50%;background:#fff;transition:left .2s;box-shadow:0 1px 3px rgba(0,0,0,.2)"></div>
    </button>
  `;
}

function flipToggle(name, on) {
  const btn = document.getElementById('toggle-' + name);
  if (!btn) return;
  btn.dataset.on = on ? '1' : '0';
  btn.style.background = on ? 'var(--river)' : 'var(--line)';
  const knob = btn.firstElementChild;
  if (knob) knob.style.left = on ? '25px' : '3px';
}

// 3-Stufen-Selector für Sichtbarkeit (privat / vorstand / mitglieder)
function zielgruppePills(name, current) {
  const opts = [
    { v: 'privat',     icon: '🔒', label: 'Privat',          desc: 'niemand'         },
    { v: 'vorstand',   icon: '🛡️', label: 'Nur Vorstand',     desc: 'für Notfälle'    },
    { v: 'mitglieder', icon: '👥', label: 'Alle Mitglieder',  desc: 'Verein-weit'     },
  ];
  return `
    <div id="${name}" data-current="${htmlEsc(current)}"
         style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:6px">
      ${opts.map(o => `
        <button type="button" data-val="${o.v}"
          style="border:2px solid ${o.v === current ? 'var(--river)' : 'var(--line)'};
                 background:${o.v === current ? 'var(--foam, #ecf7f6)' : '#fff'};
                 border-radius:10px;padding:8px 6px;cursor:pointer;text-align:center;transition:all .15s">
          <div style="font-size:1.1rem;line-height:1">${o.icon}</div>
          <div style="font-size:.78rem;font-weight:${o.v === current ? '700' : '500'};color:var(--ink);margin-top:3px">${o.label}</div>
          <div style="font-size:.65rem;color:var(--ink3);margin-top:1px">${o.desc}</div>
        </button>
      `).join('')}
    </div>
  `;
}

function setZielgruppeActive(containerId, value) {
  const wrap = document.getElementById(containerId);
  if (!wrap) return;
  wrap.dataset.current = value;
  wrap.querySelectorAll('button').forEach(b => {
    const isOn = b.dataset.val === value;
    b.style.borderColor = isOn ? 'var(--river)' : 'var(--line)';
    b.style.background  = isOn ? 'var(--foam, #ecf7f6)' : '#fff';
    const lbl = b.querySelector('div:nth-child(2)');
    if (lbl) lbl.style.fontWeight = isOn ? '700' : '500';
  });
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
    <span class="header-title">Einstellungen</span>
  `;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}
