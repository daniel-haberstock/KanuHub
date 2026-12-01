import { state } from '../app.js';
import { navigate, renderRoute } from '../router.js';
import { renderBottomNav } from '../components/bottom-nav.js';
import { renderDrawer } from '../components/drawer.js';

const cfg = window.KH_CONFIG ?? {};

export async function render(container) {
  // Login braucht keinen Header/Nav
  document.getElementById('screen-header')?.style.setProperty('display', 'none');
  document.getElementById('bottom-nav')?.style.setProperty('display', 'none');
  document.getElementById('page-container')?.classList.add('no-header');
  document.getElementById('page-container')?.style.setProperty('padding-bottom', '0');

  const isIOS = /iP(hone|od|ad)/.test(navigator.userAgent);
  const isStandalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;

  container.innerHTML = `
    <div style="
      min-height:100vh;
      background:var(--river);
      display:flex; flex-direction:column;
      align-items:center; justify-content:flex-end;
      overflow:hidden; position:relative;
    ">
      <!-- Wellen-Hintergrund -->
      <div style="position:absolute;inset:0;pointer-events:none;overflow:hidden">
        <svg viewBox="0 0 400 300" xmlns="http://www.w3.org/2000/svg"
          style="position:absolute;bottom:40%;width:120%;opacity:.12;animation:wave 8s ease-in-out infinite alternate">
          <path d="M0,80 C100,40 200,120 400,60 L400,300 L0,300Z" fill="white"/>
        </svg>
        <svg viewBox="0 0 400 300" xmlns="http://www.w3.org/2000/svg"
          style="position:absolute;bottom:35%;width:120%;opacity:.08;animation:wave 12s ease-in-out infinite alternate-reverse">
          <path d="M0,100 C120,50 280,140 400,80 L400,300 L0,300Z" fill="white"/>
        </svg>
      </div>

      <!-- Logo + Verein -->
      <div style="position:absolute;top:60px;left:0;right:0;text-align:center;padding:0 24px">
        <img src="${cfg.logoUrl ?? ''}" alt="${cfg.clubShort ?? ''}"
          style="width:72px;height:72px;border-radius:18px;margin:0 auto 16px;object-fit:contain;filter:brightness(0) invert(1)"
          onerror="this.style.display='none'">
        <div style="font-family:var(--font-display);font-size:1.8rem;font-weight:700;color:white">
          ${cfg.clubName ?? 'Vereins-App'}
        </div>
      </div>

      <!-- Login-Karte -->
      <div style="
        width:100%;background:var(--foam2);
        border-radius:24px 24px 0 0;
        padding:28px 24px calc(24px + env(safe-area-inset-bottom));
      ">
        <h2 style="font-size:1.2rem;font-weight:700;margin-bottom:20px;color:var(--ink)">Anmelden</h2>

        <form id="login-form">
          <div class="form-group" style="margin-bottom:14px">
            <label class="form-label" for="email">E-Mail</label>
            <input class="form-input" id="email" type="email" name="email"
              placeholder="deine@email.de"
              autocomplete="email" autofocus required>
          </div>
          <div class="form-group" style="margin-bottom:20px">
            <label class="form-label" for="password">Passwort</label>
            <input class="form-input" id="password" type="password" name="password"
              placeholder="••••••••"
              autocomplete="current-password" required>
          </div>

          <div id="login-error" style="
            display:none;
            background:#fde8e8;color:#8a1a1a;
            border-radius:var(--r-md);padding:10px 14px;
            font-size:.85rem;margin-bottom:14px
          "></div>

          <button type="submit" class="btn btn-river btn-full" id="login-btn">
            Einloggen
          </button>
        </form>

        <div style="text-align:center;margin-top:16px">
          <a href="${cfg.websiteUrl ?? '#'}" target="_blank" rel="noopener"
            style="font-size:.85rem;color:var(--ink3)">
            Passwort vergessen?
          </a>
        </div>

        ${isIOS && !isStandalone ? `
          <div style="
            background:var(--foam);border:1px solid var(--line);
            border-radius:var(--r-md);padding:12px 14px;
            margin-top:16px;font-size:.82rem;color:var(--ink2);
            display:flex;gap:10px;align-items:flex-start
          ">
            <span style="font-size:1.2rem">📱</span>
            <span>Tippe <strong>Teilen → Zum Home-Bildschirm</strong>, um Push-Benachrichtigungen zu erhalten.</span>
          </div>
        ` : ''}
      </div>
    </div>

    <style>
      @keyframes wave {
        from { transform: translateX(0) scaleY(1); }
        to   { transform: translateX(-10%) scaleY(1.1); }
      }
    </style>
  `;

  container.querySelector('#login-form')?.addEventListener('submit', handleLogin);
}

async function handleLogin(e) {
  e.preventDefault();
  const form  = e.currentTarget;
  const btn   = form.querySelector('#login-btn');
  const errEl = form.querySelector('#login-error') ?? form.parentElement?.querySelector('#login-error');

  const email    = form.email.value.trim();
  const password = form.password.value;

  btn.disabled = true;
  btn.textContent = 'Einloggen…';
  if (errEl) errEl.style.display = 'none';

  try {
    const res = await fetch('/api/auth/login.php', {
      method:      'POST',
      credentials: 'include',
      headers:     { 'Content-Type': 'application/json' },
      body:        JSON.stringify({ username: email, password }),
    });
    const data = await res.json();

    if (!res.ok || !data.ok) {
      showError(errEl, data.error ?? 'E-Mail oder Passwort falsch');
      return;
    }

    state.user      = data.user;
    state.csrfToken = data.csrf_token;

    // Shell aufbauen
    document.getElementById('screen-header')?.style.removeProperty('display');
    document.getElementById('bottom-nav')?.style.removeProperty('display');
    document.getElementById('page-container')?.classList.remove('no-header');
    document.getElementById('page-container')?.style.removeProperty('padding-bottom');

    renderBottomNav();
    renderDrawer();
    navigate('/home');

  } catch (err) {
    console.error('[login]', err);
    showError(errEl, 'Verbindungsfehler. Bitte versuche es erneut.');
  } finally {
    btn.disabled = false;
    btn.textContent = 'Einloggen';
  }
}

function showError(el, msg) {
  if (!el) { alert(msg); return; }
  el.textContent = msg;
  el.style.display = 'block';
}
