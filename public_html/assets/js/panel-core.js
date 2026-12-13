/* PadelPromos · utilidades comunes de los paneles */
(function () {
  let csrf = '';
  const asClub = new URLSearchParams(location.search).get('club'); // el admin entrando en un club

  async function api(action, opts = {}) {
    const qs = new URLSearchParams({ a: action, ...(opts.query || {}) });
    if (asClub && !action.startsWith('admin') && !['me', 'login', 'logout'].includes(action)) qs.set('club', asClub);
    const init = { method: opts.form || opts.body ? 'POST' : 'GET', headers: {}, credentials: 'same-origin' };
    if (init.method === 'POST') init.headers['X-CSRF'] = csrf;
    if (opts.form) init.body = opts.form;
    else if (opts.body) { init.headers['Content-Type'] = 'application/json'; init.body = JSON.stringify(opts.body); }
    let r, j;
    try { r = await fetch('/api/?' + qs, init); j = await r.json(); }
    catch { throw Object.assign(new Error('No hay conexión con el servidor. Inténtalo de nuevo.'), { status: 0 }); }
    if (j.csrf) csrf = j.csrf;
    if (!r.ok) throw Object.assign(new Error(j.error || 'Algo ha fallado'), { status: r.status });
    return j;
  }

  async function me() { const j = await api('me'); csrf = j.csrf; return j; }

  function esc(v) {
    return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  let tt;
  function toast(msg, err) {
    let t = document.querySelector('.toast');
    if (!t) { t = document.createElement('div'); t.className = 'toast'; t.setAttribute('role', 'status'); document.body.append(t); }
    t.textContent = msg; t.classList.toggle('err', !!err); t.classList.add('show');
    clearTimeout(tt); tt = setTimeout(() => t.classList.remove('show'), err ? 5000 : 2600);
  }

  async function copy(text) {
    try { await navigator.clipboard.writeText(text); toast('Copiado'); }
    catch { toast('No se pudo copiar: selecciónalo y cópialo a mano', true); }
  }

  function modal(html) {
    const m = document.createElement('div'); m.className = 'modal';
    m.innerHTML = `<div class="card" role="dialog" aria-modal="true">${html}</div>`;
    const close = () => m.remove();
    m.addEventListener('click', e => { if (e.target === m || e.target.closest('[data-close]')) close(); });
    document.addEventListener('keydown', function k(e) { if (e.key === 'Escape') { close(); document.removeEventListener('keydown', k); } });
    document.body.append(m);
    m.querySelector('input,button')?.focus();
    return { el: m, close };
  }

  function ago(iso) {
    if (!iso) return 'nunca';
    const s = Math.max(0, (Date.now() - new Date(iso)) / 1000);
    if (s < 60) return 'hace un momento';
    if (s < 3600) return `hace ${Math.round(s / 60)} min`;
    if (s < 86400) return `hace ${Math.round(s / 3600)} h`;
    return new Date(iso).toLocaleDateString('es-ES', { day: 'numeric', month: 'short' });
  }

  function dateEs(iso) {
    return iso ? new Date(iso).toLocaleString('es-ES', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '—';
  }

  /** Bloquea el botón mientras dura la promesa y muestra el error si falla. */
  async function busy(btn, fn) {
    const t = btn?.textContent; if (btn) { btn.disabled = true; btn.dataset.t = t; }
    try { return await fn(); }
    catch (e) { toast(e.message, true); throw e; }
    finally { if (btn) { btn.disabled = false; } }
  }

  const I = {
    enlaces: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M10 14a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1"/><path d="M14 10a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1"/></svg>',
    socios: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="2.5" y="5" width="19" height="14" rx="2.5"/><circle cx="8.5" cy="11" r="2"/><path d="M5.5 16a3 3 0 0 1 6 0M14 10h4M14 14h3"/></svg>',
    hoy: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="4" y="3" width="16" height="18" rx="2"/><path d="M4 12h16M12 3v18"/></svg>',
    story: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="6" y="2" width="12" height="20" rx="3"/><path d="M10 6h4M9 12l2 2 4-4"/></svg>',
    trofeo: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M8 4h8v5a4 4 0 0 1-8 0V4zM8 6H4a3 3 0 0 0 4 4M16 6h4a3 3 0 0 1-4 4M12 13v4M8 21h8M9 17h6"/></svg>',
    club: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/></svg>',
    resumen: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>',
    clubs: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 21h18M5 21V8l7-5 7 5v13M9 21v-6h6v6"/></svg>',
    leads: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 4h16v12H8l-4 4z"/><path d="M8 9h8M8 12h5"/></svg>',
    cuenta: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>',
  };

  /** Pantalla de acceso. kind = 'club' | 'admin'. Resuelve cuando el login va bien. */
  function loginScreen(kind, title) {
    return new Promise(resolve => {
      document.body.className = 'auth';
      document.body.innerHTML = `<form class="card login" id="loginForm">
        <img src="/assets/img/logo.svg" alt="PadelPromos" class="login-logo">
        <h1>${esc(title)}</h1>
        <label>Email<input id="lgEmail" type="email" autocomplete="username" required></label>
        <label>Contraseña<input id="lgPass" type="password" autocomplete="current-password" required></label>
        <button class="btn primary" id="lgBtn">Entrar</button>
        <p class="note err" id="lgErr" hidden></p>
        ${kind === 'club' ? '<p class="small muted" style="text-align:center">¿Aún no tienes acceso? <a href="/#demo">Pide tu demo</a></p>' : ''}
      </form>`;
      const f = document.getElementById('loginForm'), err = document.getElementById('lgErr');
      f.addEventListener('submit', async e => {
        e.preventDefault(); err.hidden = true;
        const btn = document.getElementById('lgBtn'); btn.disabled = true;
        try {
          await api('login', { body: { kind, email: document.getElementById('lgEmail').value, password: document.getElementById('lgPass').value } });
          document.body.className = ''; resolve();
        } catch (ex) { err.textContent = ex.message; err.hidden = false; }
        finally { btn.disabled = false; }
      });
      document.getElementById('lgEmail').focus();
    });
  }

  async function logout() { await api('logout', { body: {} }); location.reload(); }

  window.PP = { api, me, esc, toast, copy, modal, ago, dateEs, busy, I, loginScreen, logout, asClub };
})();
