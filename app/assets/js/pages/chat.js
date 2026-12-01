import { state }     from '../app.js';
import { get, post, del, upload } from '../api.js';
import { toast }     from '../components/toast.js';
import { openDrawer } from '../components/drawer.js';

let pollTimer = null;
let currentKanal = null;
let letzteId     = 0;

export async function render(container) {
  setupHeader('Chat');
  stopPoll();
  disableKeyboardLayout(); // safety: falls man ohne Back-Button gewechselt hat

  container.innerHTML = `
    <div id="chat-kanal-view">
      <div style="padding:12px 16px">
        <input class="form-input" id="chat-suche" placeholder="Kanal suchen…" style="background:var(--foam)">
      </div>
      <div id="kanal-liste" style="padding:0 16px 12px">
        <div style="color:var(--ink3);padding:8px 0">Lädt…</div>
      </div>
      <div style="padding:0 16px 16px">
        <a href="#/mitglieder" class="card" style="display:flex;align-items:center;gap:12px;text-decoration:none;color:inherit;background:linear-gradient(135deg,var(--river),var(--current));color:#fff;border:none">
          <div style="width:40px;height:40px;border-radius:50%;background:rgba(255,255,255,.2);display:flex;align-items:center;justify-content:center;font-size:1.2rem">👥</div>
          <div style="flex:1">
            <div style="font-weight:600">Mitglieder-Chat</div>
            <div style="font-size:.78rem;opacity:.85">Direkt mit anderen schreiben</div>
          </div>
          <div style="opacity:.7">→</div>
        </a>
      </div>
    </div>
    <div id="chat-msg-view" style="display:none;flex-direction:column;height:var(--chat-vh,100%);min-height:0">
      <div id="chat-msgs" style="flex:1;overflow-y:auto;padding:12px 16px;display:flex;flex-direction:column;gap:8px"></div>
      <div id="reply-bar" style="display:none;padding:8px 16px;background:var(--foam);border-top:1px solid var(--line);font-size:.8rem;color:var(--ink3);display:flex;justify-content:space-between;align-items:center">
        <span id="reply-text"></span>
        <button id="reply-cancel" style="background:none;border:none;cursor:pointer;color:var(--ink3)">✕</button>
      </div>
      <div id="chat-input-bar" style="padding:10px 16px;border-top:1px solid var(--line);background:white;display:flex;gap:8px;align-items:flex-end">
        <label id="bild-btn" class="btn-icon" title="Bild senden" style="cursor:pointer;flex-shrink:0">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
          <input type="file" accept="image/*" capture="environment" id="bild-input" style="display:none">
        </label>
        <div style="flex:1;position:relative">
          <img id="bild-preview-thumb" style="display:none;width:48px;height:48px;object-fit:cover;border-radius:8px;margin-bottom:4px">
          <button id="bild-remove" style="display:none;position:absolute;top:-4px;left:36px;background:var(--warn);color:#fff;border:none;border-radius:50%;width:18px;height:18px;cursor:pointer;font-size:10px;line-height:18px;text-align:center">✕</button>
          <textarea id="chat-text" class="form-textarea" rows="1" placeholder="Nachricht…" style="resize:none;max-height:120px;overflow-y:auto"></textarea>
        </div>
        <button id="send-btn" class="btn-icon" style="flex-shrink:0;color:var(--current)">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
        </button>
      </div>
    </div>
    <div id="emoji-picker" style="display:none;position:fixed;bottom:80px;left:16px;right:16px;background:white;border-radius:14px;box-shadow:0 4px 24px rgba(0,0,0,.18);padding:12px;z-index:800;display:none">
      <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:center" id="emoji-grid">
        ${['👍','❤️','😂','😮','😢','👏','🙏','🔥'].map(e => `<button class="emoji-opt" style="font-size:1.6rem;background:none;border:none;cursor:pointer;padding:4px" data-emoji="${e}">${e}</button>`).join('')}
      </div>
      <div style="display:flex;gap:8px;margin-top:10px;justify-content:center">
        <button id="emoji-reply" style="padding:6px 14px;background:var(--foam);border:none;border-radius:8px;cursor:pointer;font-size:.85rem">↩ Antworten</button>
        <button id="emoji-delete" style="padding:6px 14px;background:var(--foam);border:none;border-radius:8px;cursor:pointer;font-size:.85rem;color:var(--warn)">Löschen</button>
        <button id="emoji-close" style="padding:6px 14px;background:var(--foam);border:none;border-radius:8px;cursor:pointer;font-size:.85rem">Abbrechen</button>
      </div>
    </div>
  `;

  let alleKanaele = [];
  let pickerTarget = null;
  let replyTo      = null;
  let bildFile     = null;

  // Auto-Open nur beim allerersten ladeKanaele() — danach nie wieder.
  // Sonst öffnet jeder Back-Klick den Kanal sofort erneut (Hash steht dann noch).
  let _autoOpenDone = false;

  async function ladeKanaele() {
    try {
      alleKanaele = await get('/api/chat/kanaele.php');
      renderKanaele('');

      if (!_autoOpenDone) {
        _autoOpenDone = true;
        const hash = location.hash || '';
        const match = hash.match(/[?&]kanal=(\d+)/);
        if (match) {
          const k = alleKanaele.find(x => +x.id === +match[1]);
          if (k) openKanal(k);
        }
      }
    } catch {
      document.getElementById('kanal-liste').innerHTML = `<div style="color:var(--warn)">Fehler beim Laden.</div>`;
    }
  }

  function renderKanaele(filter) {
    const el = document.getElementById('kanal-liste');
    const liste = filter ? alleKanaele.filter(k => k.name.toLowerCase().includes(filter.toLowerCase())) : alleKanaele;
    if (!liste.length) { el.innerHTML = `<div style="color:var(--ink3)">Keine Kanäle.</div>`; return; }
    el.innerHTML = liste.map(k => {
      const isDM = k.typ === 'direkt';
      const bgCard = isDM ? '#e6f4f1' : '';
      const iconBg = isDM ? 'var(--current)' : 'var(--foam)';
      const iconClr = isDM ? '#fff' : 'inherit';
      const icon = isDM ? '💬' : '#';
      const labelType = isDM
        ? 'Direkt-Chat'
        : (k.zugang === 'vorstand' ? 'Vorstand' : k.zugang === 'trainingsgruppe' ? 'Trainingsgruppe' : 'Alle');
      return `
        <div class="card" style="margin-bottom:8px;cursor:pointer;display:flex;align-items:center;gap:12px${bgCard ? `;background:${bgCard}` : ''}" data-kanal-id="${k.id}">
          <div style="width:40px;height:40px;border-radius:50%;background:${iconBg};color:${iconClr};display:flex;align-items:center;justify-content:center;font-size:1.2rem;flex-shrink:0">${icon}</div>
          <div style="flex:1;min-width:0">
            <div style="font-weight:600">${k.name}</div>
            <div style="font-size:.75rem;color:var(--ink3)">${labelType}</div>
          </div>
          ${k.ungelesen > 0 ? `<span style="background:var(--buoy);color:#fff;border-radius:50%;min-width:20px;height:20px;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700">${k.ungelesen > 99 ? '99+' : k.ungelesen}</span>` : ''}
        </div>
      `;
    }).join('');

    // Listener wird bei jedem renderKanaele neu gesetzt — daher kein once:true
    // (sonst funktioniert nach einem Re-Render kein Klick mehr).
    // Den alten Listener via clone-Trick entfernen, dann frisch binden.
    const fresh = el.cloneNode(true);
    el.parentNode.replaceChild(fresh, el);
    fresh.addEventListener('click', e => {
      const card = e.target.closest('[data-kanal-id]');
      if (card) openKanal(liste.find(k => String(k.id) === card.dataset.kanalId));
    });
  }

  document.getElementById('chat-suche')?.addEventListener('input', e => renderKanaele(e.target.value));

  // ── Kanal öffnen ────────────────────────────────────────────────────────────
  async function openKanal(kanal) {
    if (!kanal) return;
    currentKanal = kanal;
    letzteId     = 0;
    stopPoll();
    document.getElementById('chat-kanal-view').style.display  = 'none';
    const msgView = document.getElementById('chat-msg-view');
    msgView.style.display = 'flex';
    enableKeyboardLayout();

    // Hash auf '#/chat?kanal=ID' setzen — Browser-Back navigiert sauber zurück.
    // Ohne das bleibt der alte Hash hängen und ein Back öffnet den Kanal wieder.
    if (!/[?&]kanal=/.test(location.hash)) {
      history.pushState({ kanal: kanal.id }, '', `#/chat?kanal=${kanal.id}`);
    }

    setupBackHeader(kanal.name, () => {
      stopPoll();
      currentKanal = null;
      msgView.style.display = 'none';
      document.getElementById('chat-kanal-view').style.display = '';
      setupHeader('Chat');
      disableKeyboardLayout();
      // Hash zurücksetzen, sonst öffnet ladeKanaele() den Kanal wieder (Auto-Open via Hash-Match).
      // replaceState statt pushState, damit der Browser-Back-Stack sauber bleibt.
      if (/[?&]kanal=/.test(location.hash)) {
        history.replaceState(null, '', '#/chat');
      }
      ladeKanaele();
    });

    try {
      const msgs = await get(`/api/chat/nachrichten.php?kanal_id=${kanal.id}&limit=30`);
      renderMsgs(msgs);
      if (msgs.length) markRead(msgs.at(-1).id);
      startPoll(kanal.id);
    } catch {
      document.getElementById('chat-msgs').innerHTML = `<div style="color:var(--warn)">Fehler beim Laden.</div>`;
    }
  }

  // ── Nachrichten rendern ─────────────────────────────────────────────────────
  let letzterTag = null; // Datum der zuletzt gerenderten Nachricht (für Tages-Trenner)

  function renderMsgs(msgs, append = false) {
    const el    = document.getElementById('chat-msgs');
    const me    = state.user?.user_id;
    const atBot = (el.scrollHeight - el.scrollTop - el.clientHeight) < 60;

    if (!append) letzterTag = null;
    const html = msgs.map(m => {
      const d   = parseChatDatum(m.erstellt_am);
      const tag = d ? d.toDateString() : null;
      let trenner = '';
      if (tag && tag !== letzterTag) {
        trenner = `<div class="chat-day-sep" style="align-self:center;font-size:.72rem;font-weight:600;color:var(--ink2);background:rgba(0,0,0,.06);border-radius:20px;padding:3px 10px;margin:6px 0">${tagesLabel(d)}</div>`;
        letzterTag = tag;
      }
      return trenner + renderMsg(m, me);
    }).join('');
    if (append) {
      el.insertAdjacentHTML('beforeend', html);
    } else {
      el.innerHTML = html;
    }

    if (append && atBot || !append) el.scrollTop = el.scrollHeight;

    if (msgs.length) letzteId = Math.max(letzteId, ...msgs.map(m => m.id));

    // Long-press / context menu
    el.querySelectorAll('.chat-bubble:not([data-lp])').forEach(bub => {
      bub.dataset.lp = '1';
      let pressTimer;
      bub.addEventListener('pointerdown', () => { pressTimer = setTimeout(() => showPicker(bub), 600); });
      bub.addEventListener('pointerup',   () => clearTimeout(pressTimer));
      bub.addEventListener('pointerleave',() => clearTimeout(pressTimer));
    });
  }

  function renderMsg(m, me) {
    const isMine = m.user_id === me;
    const align  = isMine ? 'flex-end' : 'flex-start';
    const bg     = isMine ? 'var(--river)' : 'white';
    const color  = isMine ? 'white' : 'var(--ink)';
    const dt     = parseChatDatum(m.erstellt_am);
    const time   = dt ? dt.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) : '';

    if (m.geloescht) {
      // Im 1:1-Chat: differenzieren ob ich oder Gesprächspartner gelöscht hat
      let label = '🗑 Nachricht gelöscht';
      if (currentKanal?.typ === 'direkt' && m.geloescht_von != null && m.geloescht_von !== me) {
        label = '🗑 Vom Gesprächspartner gelöscht';
      } else if (m.geloescht_von != null && m.geloescht_von === me) {
        label = '🗑 Von dir gelöscht';
      }
      return `<div style="display:flex;justify-content:${align}">
        <div style="font-size:.8rem;color:var(--ink3);font-style:italic;padding:4px 0">${label}</div>
      </div>`;
    }

    const reply = m.antwort_vorschau ? `
      <div style="border-left:3px solid ${isMine ? 'rgba(255,255,255,.5)' : 'var(--current)'};padding-left:8px;margin-bottom:6px;font-size:.78rem;opacity:.8">
        <span style="font-weight:600">${m.antwort_vorschau.user_name ?? ''}</span>
        <span style="margin-left:4px">${m.antwort_vorschau.geloescht ? '<em>gelöschte Nachricht</em>' : (m.antwort_vorschau.inhalt?.slice(0,60) ?? '📷') + '…'}</span>
      </div>` : '';

    const bild = m.bild_pfad ? `<img src="/api/uploads/bild.php?pfad=${encodeURIComponent(m.bild_pfad)}" data-lightbox="${encodeURIComponent(m.bild_pfad)}" style="max-width:200px;border-radius:8px;display:block;margin-top:4px;cursor:zoom-in" loading="lazy">` : '';

    const reak = m.reaktionen?.length ? `
      <div style="display:flex;gap:4px;flex-wrap:wrap;margin-top:4px">
        ${m.reaktionen.map(r => `<span style="background:${r.mine ? 'rgba(24,165,154,.2)' : 'rgba(0,0,0,.06)'};border-radius:20px;padding:2px 7px;font-size:.85rem;cursor:pointer" data-emoji="${r.emoji}" data-mid="${m.id}">${r.emoji} ${r.count}</span>`).join('')}
      </div>` : '';

    return `
      <div style="display:flex;flex-direction:column;align-items:${align}">
        ${!isMine ? `<div style="font-size:.72rem;color:var(--ink3);margin-bottom:2px;padding-left:2px">${m.user_name ?? ''}</div>` : ''}
        <div class="chat-bubble" data-mid="${m.id}" data-uid="${m.user_id}" style="background:${bg};color:${color};border-radius:${isMine ? '14px 14px 4px 14px' : '14px 14px 14px 4px'};padding:8px 12px;max-width:75%;word-break:break-word">
          ${reply}
          ${m.inhalt ?? ''}
          ${bild}
        </div>
        ${reak}
        <div style="font-size:.68rem;color:var(--ink3);margin-top:2px">${time}</div>
      </div>
    `;
  }

  // ── Senden ──────────────────────────────────────────────────────────────────
  function setupSendHandler() {
    const textarea = document.getElementById('chat-text');
    const sendBtn  = document.getElementById('send-btn');
    const bildInput = document.getElementById('bild-input');
    const thumb    = document.getElementById('bild-preview-thumb');
    const removeBtn = document.getElementById('bild-remove');

    textarea?.addEventListener('input', () => {
      textarea.style.height = 'auto';
      textarea.style.height = Math.min(textarea.scrollHeight, 120) + 'px';
    });

    textarea?.addEventListener('keydown', e => {
      if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); senden(); }
    });

    bildInput?.addEventListener('change', () => {
      bildFile = bildInput.files[0] ?? null;
      if (bildFile && thumb) {
        thumb.src = URL.createObjectURL(bildFile);
        thumb.style.display = '';
        if (removeBtn) removeBtn.style.display = '';
      }
    });

    removeBtn?.addEventListener('click', () => {
      bildFile = null;
      if (thumb) { thumb.style.display = 'none'; thumb.src = ''; }
      if (removeBtn) removeBtn.style.display = 'none';
      if (bildInput) bildInput.value = '';
    });

    sendBtn?.addEventListener('click', senden);
  }

  async function senden() {
    const textarea = document.getElementById('chat-text');
    const inhalt   = textarea?.value.trim() ?? '';
    if (!inhalt && !bildFile) return;

    const fd = new FormData();
    fd.append('kanal_id', String(currentKanal.id));
    if (inhalt)   fd.append('inhalt', inhalt);
    if (bildFile) fd.append('bild', bildFile);
    if (replyTo)  fd.append('antwort_auf', String(replyTo.id));

    try {
      const msg = await upload('/api/chat/nachrichten.php', fd);
      renderMsgs([msg], true);
      markRead(msg.id);
      if (textarea) { textarea.value = ''; textarea.style.height = 'auto'; }
      bildFile = null;
      const t = document.getElementById('bild-preview-thumb');
      if (t) { t.style.display = 'none'; t.src = ''; }
      const r = document.getElementById('bild-remove');
      if (r) r.style.display = 'none';
      const bi = document.getElementById('bild-input');
      if (bi) bi.value = '';
      clearReply();
    } catch (err) { toast(err.message, 'error'); }
  }

  // ── Reply ───────────────────────────────────────────────────────────────────
  function setReply(msg) {
    replyTo = msg;
    const bar  = document.getElementById('reply-bar');
    const text = document.getElementById('reply-text');
    if (bar && text) {
      bar.style.display = '';
      text.textContent  = `↩ ${msg.user_name ?? ''}: ${msg.inhalt?.slice(0, 60) ?? '📷'}`;
    }
    document.getElementById('chat-text')?.focus();
  }

  function clearReply() {
    replyTo = null;
    const bar = document.getElementById('reply-bar');
    if (bar) bar.style.display = 'none';
  }

  document.getElementById('reply-cancel')?.addEventListener('click', clearReply);

  // ── Emoji Picker ─────────────────────────────────────────────────────────────
  function showPicker(bub) {
    const mid    = parseInt(bub.dataset.mid);
    const msgUid = parseInt(bub.dataset.uid);
    const msgs   = collectRenderedMsgs();
    pickerTarget = msgs.find(m => m.id === mid) ?? { id: mid, user_id: msgUid };

    const picker   = document.getElementById('emoji-picker');
    const delBtn   = document.getElementById('emoji-delete');
    picker.style.display = 'flex';
    picker.style.flexDirection = 'column';

    // Eigene Nachricht ODER Vorstand ODER 1:1-DM
    const canDelete = msgUid === state.user?.user_id
                    || state.user?.rolle === 'vorstand'
                    || currentKanal?.typ === 'direkt';
    if (delBtn) delBtn.style.display = canDelete ? '' : 'none';
  }

  function hidePicker() {
    const p = document.getElementById('emoji-picker');
    if (p) p.style.display = 'none';
    pickerTarget = null;
  }

  document.getElementById('emoji-grid')?.addEventListener('click', async e => {
    const btn = e.target.closest('.emoji-opt');
    if (!btn || !pickerTarget) return;
    hidePicker();
    try {
      await post('/api/chat/reaktion.php', { nachricht_id: pickerTarget.id, emoji: btn.dataset.emoji });
      await refreshMsgs();
    } catch (err) { toast(err.message, 'error'); }
  });

  document.getElementById('emoji-reply')?.addEventListener('click', () => {
    if (pickerTarget) setReply(pickerTarget);
    hidePicker();
  });

  document.getElementById('emoji-delete')?.addEventListener('click', async () => {
    if (!pickerTarget || !confirm('Nachricht löschen?')) { hidePicker(); return; }
    hidePicker();
    try {
      await del(`/api/chat/nachrichten.php?id=${pickerTarget.id}`);
      await refreshMsgs();
    } catch (err) { toast(err.message, 'error'); }
  });

  document.getElementById('emoji-close')?.addEventListener('click', hidePicker);

  // Tap on reaction badge → toggle
  document.getElementById('chat-msgs')?.addEventListener('click', async e => {
    const span = e.target.closest('[data-emoji][data-mid]');
    if (!span) return;
    try {
      await post('/api/chat/reaktion.php', { nachricht_id: parseInt(span.dataset.mid), emoji: span.dataset.emoji });
      await refreshMsgs();
    } catch (err) { toast(err.message, 'error'); }
  });

  // ── Polling ─────────────────────────────────────────────────────────────────
  function startPoll(kanalId) {
    stopPoll();
    pollTimer = setInterval(async () => {
      if (document.visibilityState !== 'visible') return;
      if (!currentKanal) return;
      try {
        const msgs = await get(`/api/chat/nachrichten.php?kanal_id=${kanalId}&after=${letzteId}`);
        if (msgs.length) {
          renderMsgs(msgs, true);
          markRead(msgs.at(-1).id);
        }
      } catch {}
    }, 8000);
  }

  function stopPoll() {
    if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
  }

  async function refreshMsgs() {
    const msgs = await get(`/api/chat/nachrichten.php?kanal_id=${currentKanal.id}&limit=50`);
    renderMsgs(msgs, false);
    if (msgs.length) markRead(msgs.at(-1).id);
  }

  function markRead(id) {
    post('/api/chat/gelesen.php', { kanal_id: currentKanal.id, letzte_nachricht_id: id }).catch(() => {});
  }

  function collectRenderedMsgs() {
    return Array.from(document.querySelectorAll('.chat-bubble[data-mid]')).map(b => ({
      id:      parseInt(b.dataset.mid),
      user_id: parseInt(b.dataset.uid),
      user_name: b.closest('[style*="flex-direction:column"]')
                  ?.querySelector('[style*="font-size:.72rem"]')?.textContent ?? '',
      inhalt: b.textContent.trim(),
    }));
  }

  // ── Neuer Kanal (Vorstand) ──────────────────────────────────────────────────
  if (state.user?.rolle === 'vorstand') {
    const hdr = document.getElementById('screen-header');
    if (hdr && !hdr.querySelector('#add-kanal-btn')) {
      const btn = document.createElement('button');
      btn.id = 'add-kanal-btn'; btn.className = 'btn-icon'; btn.title = 'Neuer Kanal';
      btn.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>`;
      btn.addEventListener('click', () => showNeuerKanal());
      hdr.appendChild(btn);
    }
  }

  function showNeuerKanal() {
    const modal = document.createElement('div');
    modal.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;display:flex;align-items:flex-end';
    modal.innerHTML = `
      <div style="background:white;width:100%;border-radius:20px 20px 0 0;padding:24px 20px">
        <div style="font-weight:700;font-size:1.1rem;margin-bottom:16px">Neuer Kanal</div>
        <form id="kanal-form">
          <div class="form-group" style="margin-bottom:12px">
            <label class="form-label">Name</label>
            <input class="form-input" name="name" required>
          </div>
          <div class="form-group" style="margin-bottom:12px">
            <label class="form-label">Zugang</label>
            <select class="form-select" name="zugang">
              <option value="alle">Alle Mitglieder</option>
              <option value="trainingsgruppe">Trainingsgruppe</option>
              <option value="vorstand">Nur Vorstand</option>
            </select>
          </div>
          <div style="display:flex;gap:10px;margin-top:16px">
            <button type="button" id="kanal-abbrechen" class="btn btn-ghost" style="flex:1">Abbrechen</button>
            <button type="submit" class="btn btn-river" style="flex:1">Erstellen</button>
          </div>
        </form>
      </div>
    `;
    document.body.appendChild(modal);
    modal.querySelector('#kanal-abbrechen')?.addEventListener('click', () => modal.remove());
    modal.querySelector('#kanal-form')?.addEventListener('submit', async e => {
      e.preventDefault();
      const fd = new FormData(e.currentTarget);
      try {
        await post('/api/chat/kanaele.php', Object.fromEntries(fd));
        toast('Kanal erstellt', 'success');
        modal.remove();
        await ladeKanaele();
      } catch (err) { toast(err.message, 'error'); }
    });
  }

  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'visible' && currentKanal) {
      refreshMsgs().catch(() => {});
    }
  });

  await ladeKanaele();
  setupSendHandler();
}

function setupHeader(title) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
    <span class="header-title">${title}</span>
  `;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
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

// ── Datum-Helfer ─────────────────────────────────────────────────────────────
// MySQL liefert "YYYY-MM-DD HH:MM:SS"; iOS Safari parst das Leerzeichen-Format
// nicht zuverlässig → in ISO-Form ("T") umwandeln.
function parseChatDatum(s) {
  if (!s) return null;
  const d = new Date(String(s).replace(' ', 'T'));
  return isNaN(d) ? null : d;
}
function tagesLabel(d) {
  const heute = new Date(); heute.setHours(0, 0, 0, 0);
  const tag   = new Date(d); tag.setHours(0, 0, 0, 0);
  const diff  = Math.round((heute - tag) / 86400000);
  if (diff === 0) return 'Heute';
  if (diff === 1) return 'Gestern';
  const opts = { weekday: 'short', day: 'numeric', month: 'short' };
  if (tag.getFullYear() !== heute.getFullYear()) opts.year = 'numeric';
  return d.toLocaleDateString('de-DE', opts);
}

// ── Mobile Keyboard Handling ───────────────────────────────────────────────
// Hält die Eingabezeile sichtbar, wenn die Bildschirmtastatur geöffnet wird.
// Nutzt VisualViewport API (alle modernen Browser, iOS Safari ab 13).
let __vvHandler = null;
let __navHidden = false;
function enableKeyboardLayout() {
  const vv = window.visualViewport;
  const nav = document.getElementById('bottom-nav');
  // Bottom-Nav während Chat ausblenden, sonst doppelter Platz unten
  if (nav) { nav.style.display = 'none'; __navHidden = true; }
  document.body.style.overscrollBehavior = 'contain';

  const apply = () => {
    if (!vv) {
      document.documentElement.style.setProperty('--chat-vh', `calc(100dvh - var(--header-total))`);
      return;
    }
    // Höhe des sichtbaren Bereichs (ohne Tastatur) minus Header
    const h = Math.round(vv.height) - getHeaderH();
    document.documentElement.style.setProperty('--chat-vh', `${Math.max(180, h)}px`);
    // Bei Tastatur-Open: nach unten scrollen, damit letzte Nachricht sichtbar
    const msgs = document.getElementById('chat-msgs');
    if (msgs) msgs.scrollTop = msgs.scrollHeight;
  };
  apply();
  if (vv) {
    __vvHandler = apply;
    vv.addEventListener('resize', __vvHandler);
    vv.addEventListener('scroll', __vvHandler);
  }
}
function disableKeyboardLayout() {
  const vv = window.visualViewport;
  if (vv && __vvHandler) {
    vv.removeEventListener('resize', __vvHandler);
    vv.removeEventListener('scroll', __vvHandler);
  }
  __vvHandler = null;
  document.documentElement.style.removeProperty('--chat-vh');
  document.body.style.overscrollBehavior = '';
  if (__navHidden) {
    const nav = document.getElementById('bottom-nav');
    if (nav) nav.style.display = '';
    __navHidden = false;
  }
}
function getHeaderH() {
  // Tatsächliche Höhe inkl. iPhone-Statusleiste (safe-area-inset-top)
  const hdr = document.getElementById('screen-header');
  if (hdr && hdr.offsetHeight) return hdr.offsetHeight;
  const h = getComputedStyle(document.documentElement).getPropertyValue('--header-h').trim();
  const px = parseInt(h, 10);
  return Number.isFinite(px) ? px : 56;
}
