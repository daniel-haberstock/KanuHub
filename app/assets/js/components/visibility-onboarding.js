// Sichtbarkeits-Onboarding: einmaliger Modal-Dialog beim ersten Login.
// Zeigt drei Optionen mit Erklärung was jeweils sichtbar ist und nicht.
// Wird auf der Home-Page aufgerufen wenn current_user.onboarding_needed === true.

import { state } from '../app.js';
import { post } from '../api.js';
import { toast } from './toast.js';
import { navigate } from '../router.js';

let isOpen = false;

export function maybeShowVisibilityOnboarding() {
  if (isOpen) return;
  if (!state.user?.onboarding_needed) return;

  // Storage-Guard: Falls jemand das Modal weggewischt hat, nicht sofort wieder zeigen.
  // Beim nächsten Login (frische Session) prüft der Server eh wieder.
  if (sessionStorage.getItem('visibility-onboarding-dismissed') === '1') return;

  isOpen = true;
  renderModal();
}

function renderModal() {
  const overlay = document.createElement('div');
  overlay.id = 'visibility-onboarding-overlay';
  overlay.style.cssText = `
    position: fixed; inset: 0; background: rgba(0,0,0,.55);
    z-index: 10000; display: flex; align-items: flex-end; justify-content: center;
    animation: fadeIn .25s ease;
  `;
  overlay.innerHTML = `
    <style>
      @keyframes fadeIn { from { opacity: 0 } to { opacity: 1 } }
      @keyframes slideUp { from { transform: translateY(40px); opacity: 0 } to { transform: translateY(0); opacity: 1 } }
      .vis-modal {
        background: #fff;
        border-radius: 18px 18px 0 0;
        max-width: 540px; width: 100%;
        max-height: 92vh; overflow-y: auto;
        animation: slideUp .3s cubic-bezier(.2,.9,.3,1.05);
      }
      @media (min-width: 600px) {
        .vis-modal { border-radius: 18px; margin-bottom: auto; margin-top: auto; }
      }
      .vis-modal-header {
        padding: 22px 22px 0;
      }
      .vis-modal-header .ttl {
        font-family: var(--font-display, inherit);
        font-size: 1.25rem; font-weight: 700;
        color: var(--ink, #1a2b29); margin: 0 0 6px;
      }
      .vis-modal-header .sub {
        color: var(--ink3, #5d7370); font-size: .88rem; line-height: 1.5;
      }
      .vis-options {
        padding: 16px 22px 8px;
        display: flex; flex-direction: column; gap: 10px;
      }
      .vis-option {
        border: 2px solid #e1ece9; border-radius: 12px;
        padding: 14px 16px; background: #f8fbfa;
        cursor: pointer; text-align: left;
        transition: border-color .15s, background .15s;
        display: block; width: 100%;
      }
      .vis-option:hover { border-color: var(--current, #18a59a); background: #fff; }
      .vis-option.selected { border-color: var(--current, #18a59a); background: #ecf7f6; }
      .vis-option .opt-ttl {
        display: flex; align-items: center; gap: 8px;
        font-weight: 700; color: var(--ink, #1a2b29); font-size: 1rem;
        margin-bottom: 6px;
      }
      .vis-option .opt-icon { font-size: 1.3rem; }
      .vis-option .opt-desc {
        color: var(--ink3, #5d7370); font-size: .85rem; line-height: 1.45;
        margin: 0 0 8px;
      }
      .vis-effects {
        background: #fff; border-radius: 8px;
        padding: 8px 12px; margin-top: 6px;
        font-size: .78rem;
      }
      .vis-effects .row {
        display: flex; align-items: flex-start; gap: 8px;
        padding: 3px 0;
      }
      .vis-effects .row .check { font-size: .9rem; flex-shrink: 0; }
      .vis-effects .row.yes .check { color: #10b981; }
      .vis-effects .row.no  .check { color: #d1d5db; }
      .vis-effects .row.no  span:nth-child(2) { color: #9ca3af; text-decoration: line-through; }
      .vis-modal-footer {
        padding: 12px 22px 22px;
        position: sticky; bottom: 0; background: #fff;
        border-top: 1px solid #f0f4f3;
      }
      .vis-modal-footer .btn-primary {
        width: 100%; padding: 14px;
        background: var(--current, #18a59a); color: #fff;
        border: none; border-radius: 10px;
        font-weight: 700; font-size: 1rem; cursor: pointer;
        transition: opacity .15s;
      }
      .vis-modal-footer .btn-primary:disabled {
        opacity: .5; cursor: not-allowed;
      }
      .vis-modal-footer .later {
        background: none; border: none; color: var(--ink3, #5d7370);
        font-size: .82rem; padding: 10px; width: 100%;
        text-align: center; cursor: pointer; margin-top: 4px;
      }
    </style>
    <div class="vis-modal" role="dialog" aria-modal="true" aria-labelledby="vis-onb-title">
      <div class="vis-modal-header">
        <div class="ttl" id="vis-onb-title">Wie möchtest du in der App auftreten?</div>
        <div class="sub">
          Du kannst diese Einstellung jederzeit unter <strong>Einstellungen → Sichtbarkeit</strong> ändern.
        </div>
      </div>
      <div class="vis-options">

        <button class="vis-option" data-modus="voll_sichtbar">
          <div class="opt-ttl"><span class="opt-icon">👋</span>Voll sichtbar <span style="color:var(--current,#18a59a);font-size:.7rem;font-weight:600;background:#ecf7f6;padding:2px 8px;border-radius:8px">Empfohlen</span></div>
          <p class="opt-desc">Andere Mitglieder sehen deinen Namen — sowohl in der Mitgliederliste als auch bei Erfolgen und Vereins-Statistiken.</p>
          <div class="vis-effects">
            <div class="row yes"><span class="check">✓</span><span>Du erscheinst in der Mitgliederliste</span></div>
            <div class="row yes"><span class="check">✓</span><span>Dein Name steht bei deinen Badges &amp; Bestmarken</span></div>
            <div class="row yes"><span class="check">✓</span><span>Du siehst andere sichtbare Mitglieder</span></div>
            <div class="row yes"><span class="check">✓</span><span>Direktnachrichten von anderen möglich</span></div>
          </div>
        </button>

        <button class="vis-option" data-modus="nur_statistik">
          <div class="opt-ttl"><span class="opt-icon">🏅</span>Nur in Erfolgen sichtbar</div>
          <p class="opt-desc">In der Mitgliederliste bleibst du anonym. Wenn du aber ein Badge bekommst oder eine Bestmarke aufstellst, taucht dein Name im „Letzte Erfolge"-Feed auf.</p>
          <div class="vis-effects">
            <div class="row no"><span class="check">✗</span><span>Du erscheinst in der Mitgliederliste</span></div>
            <div class="row yes"><span class="check">✓</span><span>Dein Name steht bei deinen Badges &amp; Bestmarken</span></div>
            <div class="row no"><span class="check">✗</span><span>Du siehst andere Mitglieder im Verzeichnis</span></div>
            <div class="row no"><span class="check">✗</span><span>Direktnachrichten von dir aus startbar</span></div>
          </div>
        </button>

        <button class="vis-option" data-modus="voll_anonym">
          <div class="opt-ttl"><span class="opt-icon">🕶</span>Komplett anonym</div>
          <p class="opt-desc">Du bist überall anonym. Niemand sieht deinen Namen — weder im Verzeichnis noch bei Erfolgen oder in Vereins-Feeds.</p>
          <div class="vis-effects">
            <div class="row no"><span class="check">✗</span><span>Du erscheinst in der Mitgliederliste</span></div>
            <div class="row no"><span class="check">✗</span><span>Dein Name steht bei deinen Badges</span></div>
            <div class="row no"><span class="check">✗</span><span>Du siehst andere Mitglieder im Verzeichnis</span></div>
            <div class="row no"><span class="check">✗</span><span>Direktnachrichten</span></div>
          </div>
        </button>

      </div>
      <div class="vis-modal-footer">
        <button class="btn-primary" id="vis-save" disabled>Auswählen, um zu speichern</button>
        <button class="later" id="vis-later">Später entscheiden</button>
      </div>
    </div>
  `;

  document.body.appendChild(overlay);
  document.body.style.overflow = 'hidden';

  let selected = null;
  const saveBtn = overlay.querySelector('#vis-save');

  overlay.querySelectorAll('.vis-option').forEach(btn => {
    btn.addEventListener('click', () => {
      overlay.querySelectorAll('.vis-option').forEach(b => b.classList.remove('selected'));
      btn.classList.add('selected');
      selected = btn.dataset.modus;
      saveBtn.disabled = false;
      saveBtn.textContent = 'Auswahl speichern';
    });
  });

  saveBtn.addEventListener('click', async () => {
    if (!selected) return;
    saveBtn.disabled = true;
    saveBtn.textContent = 'Speichern…';
    try {
      const res = await post('/api/mitglieder/einstellungen.php', {
        aktion: 'onboarding_setzen',
        modus: selected,
      });
      if (state.user) {
        state.user.sichtbar          = !!res.sichtbar;
        state.user.hide_statistics   = res.hide_statistics;
        state.user.onboarding_needed = false;
      }
      showFollowupStep(overlay, selected);
    } catch (e) {
      saveBtn.disabled = false;
      saveBtn.textContent = 'Auswahl speichern';
      toast('Speichern fehlgeschlagen — bitte erneut versuchen', 'error');
    }
  });

  overlay.querySelector('#vis-later').addEventListener('click', () => {
    sessionStorage.setItem('visibility-onboarding-dismissed', '1');
    closeModal(overlay);
  });
}

function showFollowupStep(overlay, modus) {
  // Erfolgs-State mit Hinweis auf Profil-Felder (E-Mail, Telefon + jeweilige Sichtbarkeit).
  const modusLabel = {
    voll_sichtbar: '👋 Voll sichtbar',
    nur_statistik: '🏅 Nur in Erfolgen sichtbar',
    voll_anonym:   '🕶 Komplett anonym',
  }[modus] ?? '';

  const modal = overlay.querySelector('.vis-modal');
  if (!modal) return;
  modal.innerHTML = `
    <div class="vis-modal-header">
      <div style="display:flex;align-items:center;gap:10px;margin-bottom:10px">
        <div style="width:42px;height:42px;border-radius:50%;background:#ecf7f6;color:var(--current,#18a59a);display:flex;align-items:center;justify-content:center;font-size:1.4rem">✓</div>
        <div>
          <div class="ttl" style="margin:0">Einstellung gespeichert</div>
          <div style="font-size:.82rem;color:var(--ink3,#5d7370);margin-top:2px">${modusLabel}</div>
        </div>
      </div>
      <div class="sub">
        Noch ein Tipp zum Schluss:
      </div>
    </div>
    <div style="padding:8px 22px 4px">
      <div style="background:#f8fbfa;border:1px solid #e1ece9;border-radius:12px;padding:14px 16px">
        <div style="display:flex;align-items:flex-start;gap:10px">
          <div style="font-size:1.4rem;line-height:1">📇</div>
          <div style="flex:1">
            <div style="font-weight:700;color:var(--ink,#1a2b29);margin-bottom:4px">E-Mail &amp; Telefon hinterlegen</div>
            <p style="margin:0 0 8px;color:var(--ink3,#5d7370);font-size:.85rem;line-height:1.5">
              In den Einstellungen kannst du deine Kontaktdaten eintragen — und für jede Angabe einzeln entscheiden:
            </p>
            <div style="font-size:.82rem;color:var(--ink,#1a2b29);line-height:1.7">
              <div>👥 <strong>Mit Mitgliedern teilen</strong> — jeder im Verein sieht es</div>
              <div>🔐 <strong>Nur für den Vorstand</strong> — bei Notfällen erreichbar</div>
              <div>🚫 <strong>Gar nicht teilen</strong> — bleibt privat</div>
            </div>
          </div>
        </div>
      </div>
      <p style="font-size:.78rem;color:var(--ink3,#5d7370);margin:10px 0 0;line-height:1.5">
        💡 <strong>Praxis-Tipp:</strong> Telefon „nur für den Vorstand" ist ein guter Kompromiss — bleibst in der Mitgliederliste anonym, aber im Notfall (z.B. SOS oder Termin-Verschiebung) bist du erreichbar.
      </p>
    </div>
    <div class="vis-modal-footer">
      <button class="btn-primary" id="vis-goto-settings">Jetzt in den Einstellungen pflegen</button>
      <button class="later" id="vis-finish">Später erledigen</button>
    </div>
  `;

  modal.querySelector('#vis-goto-settings').addEventListener('click', () => {
    closeModal(overlay);
    navigate('/einstellungen');
  });
  modal.querySelector('#vis-finish').addEventListener('click', () => {
    closeModal(overlay);
  });
}

function closeModal(overlay) {
  document.body.style.overflow = '';
  overlay.remove();
  isOpen = false;
}
