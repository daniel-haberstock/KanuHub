/**
 * "Paddelpartner finden" (Mockup I) — Liga nach Ø km pro Fahrt (laufende Saison).
 */
import { get, post } from '../api.js';
import { navigate } from '../router.js';
import { openDrawer } from '../components/drawer.js';
import { toast } from '../components/toast.js';
import { openSheet, confirmDialog, esc, initials } from '../components/sheet.js';

const de = (n, d = 1) => (+n || 0).toLocaleString('de-DE', { minimumFractionDigits: d, maximumFractionDigits: d });
const ZIEL_KURZ = { training: 'Training', fun: 'Just 4 Fun', touren: 'Touren', wettkampf: 'Wettkampf', technik: 'Technik', gesellig: 'Gesellig' };
const TAB_TEXT = {
  liga:   d => `Paddler mit ähnlichen Strecken wie du (Ø ${de(d.me.lo)}–${de(d.me.hi)} km pro Fahrt) – ideal für gemeinsame Runden.`,
  weiter: () => 'Paddler, die im Schnitt deutlich weiter fahren – gut zum Mitziehen und Trainieren.',
  alle:   () => 'Alle Paddler, die diese Saison schon unterwegs waren.',
};

export async function render(container) {
  setupHeader('Paddelpartner finden');
  let tab = 'liga';
  let ziel = '';

  async function load() {
    container.innerHTML = `<div style="padding:24px;color:var(--ink3);text-align:center">Lädt…</div>`;
    let d;
    try {
      d = await get(`/api/paddelpartner/liste.php?tab=${tab}${ziel ? '&ziel=' + ziel : ''}`);
    } catch (err) {
      if (err.status === 403) return renderAusgeblendet();
      container.innerHTML = `<div style="padding:24px;color:var(--warn)">${esc(err.message || 'Fehler beim Laden')}</div>`;
      return;
    }
    draw(d);
  }

  function draw(d) {
    container.innerHTML = `
      <div style="padding:14px 16px 0">
        <div class="league-card">
          <div class="k">Deine Liga · laut Fahrtenbuch</div>
          <div class="league-stats">
            <div><b>${de(d.me.avg)} km</b><span>Ø pro Fahrt</span></div>
            <div><b>${de(d.me.season_km, 0)} km</b><span>diese Saison</span></div>
          </div>
          <a href="#/paddel-profil" class="btn btn-sm" style="background:rgba(255,255,255,.2);color:#fff;border:1px solid rgba(255,255,255,.35)">Mein Profil bearbeiten</a>
        </div>
      </div>
      <div style="padding:14px 16px 0">
        <div class="segment">
          <button data-tab="liga" class="${tab === 'liga' ? 'active' : ''}">Meine Liga · ${d.counts.liga}</button>
          <button data-tab="weiter" class="${tab === 'weiter' ? 'active' : ''}">Weiter · ${d.counts.weiter}</button>
          <button data-tab="alle" class="${tab === 'alle' ? 'active' : ''}">Alle</button>
        </div>
        <div style="font-size:.8rem;color:var(--ink3);margin:10px 0">${d.me.avg > 0 ? TAB_TEXT[tab](d) : 'Sobald du diese Saison eine Fahrt eingetragen hast, finden wir Paddler in deiner Liga.'}</div>
      </div>
      <div class="chip-scroll">
        <button class="chip${!ziel ? ' active' : ''}" data-ziel="">Alle</button>
        ${Object.keys(d.ziele).map(k => `<button class="chip${ziel === k ? ' active' : ''}" data-ziel="${k}">${esc(ZIEL_KURZ[k] || d.ziele[k])}</button>`).join('')}
      </div>
      <div style="padding:6px 16px 8px">
        ${d.partner.length ? d.partner.map(p => card(p)).join('') : `<div style="color:var(--ink3);text-align:center;padding:24px 0">Niemand passt zu diesem Filter.</div>`}
      </div>
      <div style="padding:0 16px 24px">
        <div class="card card-sm" style="font-size:.84rem">
          <strong>Nicht gefunden werden?</strong>
          <div style="color:var(--ink3);margin:4px 0 8px">Du kannst dich aus dieser Liste ausblenden.</div>
          <button class="btn btn-ghost btn-sm" id="pp-hide">Mich aus der Liste ausblenden</button>
        </div>
      </div>`;

    container.querySelectorAll('[data-tab]').forEach(b => b.addEventListener('click', () => { tab = b.dataset.tab; load(); }));
    container.querySelectorAll('[data-ziel]').forEach(b => b.addEventListener('click', () => { ziel = b.dataset.ziel; load(); }));
    container.querySelectorAll('[data-partner]').forEach(b => b.addEventListener('click', () => openProfil(+b.dataset.partner)));
    container.querySelector('#pp-hide').addEventListener('click', ausblenden);
  }

  function card(p) {
    const badge = p.gruppe === 'liga' && p.match_pct != null
      ? `<span class="match">${p.match_pct} % passend</span>`
      : (p.delta_avg != null ? `<span class="match ${p.delta_avg >= 0 ? 'more' : 'less'}">${p.delta_avg >= 0 ? '+' : '−'}${de(Math.abs(p.delta_avg))} km Ø</span>` : '');
    const meta = [p.paddelt_seit ? `Paddelt seit ${p.paddelt_seit}` : null, p.bootsklasse, p.tempo].filter(Boolean).join(' · ');
    return `
      <button class="card" data-partner="${p.user_id}" style="width:100%;text-align:left;display:block;margin-bottom:10px">
        <div style="display:flex;gap:12px;align-items:flex-start">
          <span class="avatar">${initials(p.name)}</span>
          <div style="flex:1;min-width:0">
            <div style="display:flex;gap:8px;align-items:center"><strong style="flex:1;min-width:0">${esc(p.name)}</strong>${badge}</div>
            ${meta ? `<div style="font-size:.78rem;color:var(--ink3)">${esc(meta)}</div>` : ''}
            <div style="font-size:.82rem;margin-top:4px">Ø ${de(p.avg)} km / Fahrt · ${de(p.season_km, 0)} km Saison</div>
            ${p.zeiten ? `<div style="font-size:.78rem;color:var(--ink3);margin-top:2px">🕐 ${esc(p.zeiten)}</div>` : ''}
            ${p.ziele.length ? `<div class="goal-tags">${p.ziele.map(z => `<span>${esc(z)}</span>`).join('')}</div>` : ''}
          </div>
        </div>
      </button>`;
  }

  async function openProfil(uid) {
    const sh = openSheet({ title: 'Profil', body: '<div style="color:var(--ink3);padding:12px 0">Lädt…</div>' });
    let p;
    try { p = await get('/api/paddelpartner/detail.php?user_id=' + uid); }
    catch (err) { sh.setBody(`<div style="color:var(--warn)">${esc(err.message || 'Fehler')}</div>`); return; }
    sh.setTitle(esc(p.name), p.verein_seit ? `Im Verein seit ${p.verein_seit}` : 'Mitglied');
    const zeile = (k, v) => v ? `<div class="review-row"><div><div class="k">${k}</div><div class="v">${esc(v)}</div></div></div>` : '';
    const kontakt = !!(p.telefon || p.email);
    sh.setBody(`
      ${p.match ? `<div class="status-box ok">🤝 <div>${esc(p.match)}</div></div>` : ''}
      <div class="info-tiles" style="grid-template-columns:repeat(3,1fr)">
        <div class="info-tile"><div class="k">Ø / Fahrt</div><div class="v">${de(p.avg)} km</div></div>
        <div class="info-tile"><div class="k">Saison</div><div class="v">${de(p.season_km, 0)} km</div></div>
        <div class="info-tile"><div class="k">Fahrten</div><div class="v">${p.fahrten}</div></div>
      </div>
      ${zeile('Paddelt seit', p.paddelt_seit)}
      ${zeile('Unter der Woche', p.zeit_woche)}
      ${zeile('Wochenende', p.zeit_wochenende)}
      ${zeile('Sucht', p.ziele.join(', '))}
      ${zeile('Boote · Tempo', [p.bootsklassen.join(', '), p.tempo].filter(Boolean).join(' · '))}
      ${p.bio ? `<p style="font-style:italic;color:var(--ink2);margin:12px 0 0">„${esc(p.bio)}“</p>` : ''}
      <div id="pp-kontakt" hidden style="margin-top:12px" class="status-box info">
        <div>${p.telefon ? `📞 <a href="tel:${esc(p.telefon)}">${esc(p.telefon)}</a><br>` : ''}${p.email ? `✉️ <a href="mailto:${esc(p.email)}">${esc(p.email)}</a>` : ''}</div>
      </div>`);
    sh.setFoot(`
      <button class="btn btn-river" id="pp-chat">Im Chat schreiben</button>
      <button class="btn btn-ghost" id="pp-kontakt-btn" ${kontakt ? '' : 'disabled title="Keine Kontaktdaten hinterlegt"'}>${kontakt ? 'Kontaktdaten anzeigen' : 'Keine Kontaktdaten hinterlegt'}</button>`);
    sh.el.querySelector('#pp-kontakt-btn').addEventListener('click', e => {
      const box = sh.el.querySelector('#pp-kontakt');
      box.hidden = !box.hidden;
      e.target.textContent = box.hidden ? 'Kontaktdaten anzeigen' : 'Kontaktdaten ausblenden';
    });
    sh.el.querySelector('#pp-chat').addEventListener('click', async () => {
      try {
        const r = await post('/api/chat/direkt.php', { user_id: uid });
        sh.close();
        if (r?.kanal_id) navigate('/chat?kanal=' + r.kanal_id);
      } catch (err) { toast(err.message ?? 'Chat konnte nicht geöffnet werden', 'error'); }
    });
  }

  async function ausblenden() {
    const ok = await confirmDialog({
      title: 'Aus der Liste ausblenden?',
      text: 'Andere Mitglieder finden dich dann nicht mehr unter „Paddelpartner finden“ – und du siehst dort auch selbst keine anderen Paddler mehr.',
      note: 'Das kann nur ein Admin rückgängig machen.',
      confirmLabel: 'Ja, ausblenden',
      icon: '👁',
    });
    if (!ok) return;
    try {
      await post('/api/profil/paddel.php', { ausblenden: true });
      toast('Du bist jetzt ausgeblendet', 'info');
      renderAusgeblendet();
    } catch (err) { toast(err.message ?? 'Fehler', 'error'); }
  }

  function renderAusgeblendet() {
    container.innerHTML = `
      <div style="padding:40px 24px;text-align:center">
        <div style="font-size:2.6rem;margin-bottom:10px">🙈</div>
        <div style="font-family:var(--font-display);font-weight:800;font-size:1.15rem">Du bist ausgeblendet</div>
        <p style="font-size:.88rem;color:var(--ink2);line-height:1.5;margin-top:8px">
          Du erscheinst nicht unter „Paddelpartner finden“ und siehst dort auch keine anderen Paddler.
          Wieder einblenden kann ein Admin bzw. der Vorstand.
        </p>
        <a href="#/chat" class="btn btn-ghost" style="margin-top:16px;display:inline-flex">Admin kontaktieren</a>
      </div>`;
  }

  await load();
}

function setupHeader(title) {
  const hdr = document.getElementById('screen-header');
  if (!hdr) return;
  hdr.innerHTML = `
    <button class="btn-icon" id="burger-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="22" height="22"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg></button>
    <span class="header-title">${title}</span>`;
  hdr.querySelector('#burger-btn')?.addEventListener('click', openDrawer);
}
