import { state } from './app.js';
import { navigate } from './router.js';

export async function api(method, path, body = null) {
  const headers = {};
  if (body && !(body instanceof FormData)) {
    headers['Content-Type'] = 'application/json';
  }
  if (state.csrfToken) {
    headers['X-CSRF-Token'] = state.csrfToken;
  }
  // App-Version mitsenden — wird beim Login in bekannte_nutzer.app_version
  // protokolliert (siehe api/auth/login.php)
  const appVer = window.KH_CONFIG?.appVersion;
  if (appVer) headers['X-App-Version'] = appVer;

  const res = await fetch(path, {
    method,
    headers,
    credentials: 'include',
    body: body instanceof FormData ? body : (body ? JSON.stringify(body) : null),
  });

  if (res.status === 401) {
    state.user = null;
    setTimeout(() => navigate('/login'), 0);
    throw Object.assign(new Error('Nicht angemeldet'), { status: 401 });
  }

  // 403 mit "Konto nicht mehr aktiv" / "Konto gesperrt" → ebenfalls auf Login werfen
  if (res.status === 403) {
    let body = null;
    try { body = await res.clone().json(); } catch {}
    const msg = body?.error ?? '';
    if (/Konto (nicht mehr aktiv|gesperrt|inaktiv)/i.test(msg)) {
      state.user = null;
      setTimeout(() => {
        alert(msg);
        navigate('/login');
      }, 0);
      throw Object.assign(new Error(msg), { status: 403 });
    }
  }

  // Body parsen — auch im Fehlerfall, damit wir _debug-Infos ans Logging weiterreichen
  let data = null;
  let parseErr = null;
  try { data = await res.json(); }
  catch (e) { parseErr = e; }

  const dbg = window.KH_CONFIG?.debug;
  if (dbg && (!res.ok || data?._debug)) {
    console.group(`[API] ${method} ${path} → ${res.status}`);
    console.log('response:', data);
    if (data?._debug) console.warn('proxy debug:', data._debug);
    if (parseErr)     console.warn('parse error:', parseErr);
    console.groupEnd();
  }

  if (!res.ok) {
    const err = new Error(data?.error ?? `HTTP ${res.status}`);
    err.status = res.status;
    err.body   = data;
    throw err;
  }
  return data;
}

export const get  = path        => api('GET', path);
export const post = (path, body) => api('POST', path, body);
export const put  = (path, body) => api('PUT', path, body);
export const del  = path        => api('DELETE', path);
export const upload = (path, formData) => api('POST', path, formData);
