/* PadelPromos · panel de administración */
{
  const { api, me, esc, toast, copy, modal, ago, dateEs, busy, I, loginScreen, logout } = PP;
  const $ = s => document.querySelector(s);
  const S = { admin: null, plans: {}, clubs: [], leads: [] };
  const STATUS = { activo: ['ok', 'Activo'], prueba: ['blue', 'Prueba'], pausado: ['warn', 'Pausado'], baja: ['err', 'Baja'] };
  const LEAD = { nuevo: 'Nuevo', contactado: 'Contactado', demo: 'Demo hecha', cliente: 'Cliente', descartado: 'Descartado' };
  const NAV = [['resumen', 'Resumen', 'resumen'], ['clubs', 'Clubs', 'clubs'], ['leads', 'Solicitudes', 'leads'], ['wallet', 'Apple Wallet', 'socios'], ['cuenta', 'Cuenta', 'cuenta']];
  const tag = st => `<span class="tag ${(STATUS[st] || ['', st])[0]}">${esc((STATUS[st] || ['', st])[1])}</span>`;

  async function start() {
    let m = await me().catch(e => ({ error: e.message }));
    if (m.error) { document.body.innerHTML = `<p class="empty"><b>No se pudo abrir el panel</b>${esc(m.error)}</p>`; return; }
    if (!m.admin) { await loginScreen('admin', 'Administración'); m = await me(); }
    S.admin = m.admin;
    shell();
    window.addEventListener('hashchange', route);
    route();
  }

  function shell() {
    document.body.className = '';
    document.body.innerHTML = `
      <div class="mtop"><img src="/assets/img/logo-white.svg" alt="PadelPromos"><button class="btn ghost small" id="out2">Salir</button></div>
      <div class="shell">
        <aside class="side"><img src="/assets/img/logo-white.svg" alt="PadelPromos" class="logo">
          ${NAV.map(([k, t, i]) => `<a class="nav" href="#${k}" data-v="${k}">${I[i]}<span>${t}</span></a>`).join('')}
          <div class="who"><b>${esc(S.admin.name || 'Administración')}</b>${esc(S.admin.email)}<button class="btn ghost small" id="out">Cerrar sesión</button></div>
        </aside>
        <main class="main" id="main"></main>
      </div>
      <nav class="tabbar">${NAV.map(([k, t, i]) => `<a href="#${k}" data-v="${k}">${I[i]}<span>${t}</span></a>`).join('')}</nav>`;
    $('#out').onclick = logout; $('#out2').onclick = logout;
  }

  function route() {
    const [v, id] = location.hash.slice(1).split('-');
    const view = v === 'club' ? 'clubs' : (NAV.some(n => n[0] === v) ? v : 'resumen');
    document.querySelectorAll('[data-v]').forEach(a => a.classList.toggle('on', a.dataset.v === view));
    $('#main').innerHTML = '<p class="empty">Cargando…</p>';
    const fn = v === 'club' ? () => viewClub(id) : { resumen: viewResumen, clubs: viewClubs, leads: viewLeads, wallet: viewWallet, cuenta: viewCuenta }[view];
    fn().catch(e => { $('#main').innerHTML = `<p class="note err">${esc(e.message)}</p>`; });
    window.scrollTo(0, 0);
  }

  /* ───────── Apple Wallet ───────── */
  async function viewWallet() {
    const st = await api('admin_wallet');
    const ok = b => b ? '<span class="tag ok">Sí</span>' : '<span class="tag err">No</span>';
    const step = (n, done, title, body) => `<div class="card"><div class="row" style="justify-content:space-between"><h2 style="margin:0">${n}. ${title}</h2>${done ? '<span class="tag ok">Hecho</span>' : ''}</div>${body}</div>`;
    $('#main').innerHTML = `
      <div class="top"><div><h1>Apple Wallet</h1><p class="muted">Para que los socios guarden su tarjeta en la app Cartera del iPhone y el saldo se actualice solo.</p></div>
        ${st.enabled ? '<span class="tag ok">Activado</span>' : '<span class="tag">Sin activar</span>'}</div>
      <div class="stack">
        ${st.enabled ? `<p class="note ok">Funcionando con <b>${esc(st.pass_type_id)}</b> (equipo ${esc(st.team_id)}${st.cert_name ? ' · ' + esc(st.cert_name) : ''}). El certificado caduca el <b>${esc(st.cert_expires)}</b>: un mes antes, repite los pasos 1 a 3.
          ${st.passes ? `<br>${st.passes} tarjeta${st.passes === 1 ? '' : 's'} guardada${st.passes === 1 ? '' : 's'} en ${st.devices} iPhone.` : ''}</p>` : ''}
        ${step(1, st.has_key, 'Solicitud de certificado', `<p class="small muted">El servidor crea una clave privada (no sale nunca de aquí) y un archivo de solicitud para subir a Apple.</p>
          <div class="row">${st.has_cert ? '' : `<button class="btn ${st.has_key ? '' : 'primary'}" id="wCsr">${st.has_key ? 'Generar otra solicitud' : 'Generar y descargar la solicitud'}</button>`}</div>`)}
        ${step(2, st.has_cert, 'Crear el certificado en Apple', `<ol class="small" style="margin:0;padding-left:18px;display:grid;gap:6px">
            <li>Entra en <a href="https://developer.apple.com/account/resources/identifiers/list/passTypeId" target="_blank" rel="noopener">developer.apple.com → Certificates, IDs &amp; Profiles → Identifiers</a>, pulsa <b>+</b>, elige <b>Pass Type IDs</b>. Descripción: <i>PadelPromos socios</i>. Identificador: <b>pass.es.padelpromos.socios</b>.</li>
            <li>Abre ese Pass Type ID → <b>Create Certificate</b> → sube el archivo <b>padelpromos-wallet.certSigningRequest</b> del paso 1.</li>
            <li>Pulsa <b>Download</b>: se baja <b>pass.cer</b>.</li></ol>`)}
        ${step(3, st.has_cert, 'Subir el certificado', `<p class="small muted">Sube aquí el pass.cer. El identificador y el equipo se leen solos del certificado.</p>
          <div class="row"><label class="btn ${st.has_key && !st.has_cert ? 'primary' : ''}">Subir pass.cer<input type="file" id="wCert" accept=".cer,.pem,.crt" hidden></label>
          ${st.has_cert ? '<button class="btn danger" id="wDel">Quitar Apple Wallet</button>' : ''}</div>`)}
        <div class="card"><h2>Comprobaciones del servidor</h2><table><tbody>
          <tr><td>Firma (OpenSSL)</td><td>${ok(st.checks.openssl)}</td></tr><tr><td>Crear archivos .pkpass (Zip)</td><td>${ok(st.checks.zip)}</td></tr>
          <tr><td>Logo del club en el pase (GD)</td><td>${ok(st.checks.gd)}</td></tr><tr><td>Avisos al iPhone (HTTP/2)</td><td>${ok(st.checks.http2)}</td></tr>
          <tr><td>Servicio web</td><td class="small">${esc(st.web_service)}</td></tr></tbody></table>
          ${st.checks.http2 ? '' : '<p class="note warn small" style="margin-top:10px">Sin HTTP/2 el pase se guarda en Cartera, pero el saldo no se actualiza solo: el cliente lo ve actualizado al volver a descargarlo.</p>'}</div>
      </div>`;
    $('#wCsr') && ($('#wCsr').onclick = e => busy(e.target, async () => {
      if (st.has_key && !confirm('Se creará una clave nueva y la solicitud anterior dejará de servir. ¿Seguir?')) return;
      const r = await api('admin_wallet_csr', { body: {} });
      const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([r.csr], { type: 'application/pkcs10' })); a.download = 'padelpromos-wallet.certSigningRequest'; a.click();
      toast('Solicitud descargada: súbela a Apple (paso 2)'); viewWallet();
    }));
    $('#wCert').onchange = e => { const f = e.target.files[0]; if (!f) return; const fd = new FormData(); fd.append('cert', f);
      busy(null, async () => { await api('admin_wallet_cert', { form: fd }); toast('Apple Wallet activado'); viewWallet(); }).catch(() => {}); };
    $('#wDel') && ($('#wDel').onclick = e => { if (confirm('¿Quitar el certificado? Las tarjetas ya guardadas en Cartera dejarán de actualizarse.')) busy(e.target, async () => { await api('admin_wallet_remove', { body: {} }); toast('Quitado'); viewWallet(); }); });
  }

  /* ───────── Resumen ───────── */
  async function viewResumen() {
    const r = await api('admin_summary'); S.plans = r.plans;
    $('#main').innerHTML = `
      <div class="top"><div><h1>Resumen</h1><p class="muted">Cómo va PadelPromos este mes.</p></div><a class="btn primary" href="#club-new">Nuevo club</a></div>
      <div class="kpis">
        <div class="kpi hot"><b>${r.mrr} €</b><span>Ingresos mensuales (clubs activos)</span></div>
        <div class="kpi"><b>${r.clubs.activo}</b><span>Clubs activos</span></div>
        <div class="kpi"><b>${r.clubs.prueba}</b><span>En prueba</span></div>
        <div class="kpi"><b>${r.leads_new}</b><span>Solicitudes sin atender</span></div>
        <div class="kpi"><b>${r.playtomic}</b><span>Con Playtomic conectado</span></div>
        <div class="kpi"><b>${r.packs_month}</b><span>Packs de torneo este mes</span></div>
      </div>
      ${r.sync_errors ? `<p class="note err">${r.sync_errors} ${r.sync_errors === 1 ? 'club tiene' : 'clubs tienen'} errores al leer Playtomic. <a href="#clubs">Ver clubs</a></p>` : ''}
      <div class="card" style="margin-top:18px"><div class="row" style="justify-content:space-between"><h2 style="margin:0">Últimas solicitudes</h2><a href="#leads">Ver todas</a></div>
        ${r.recent_leads.length ? `<div class="scroll"><table><thead><tr><th>Nombre</th><th>Club</th><th>Ciudad</th><th>Fecha</th><th>Estado</th></tr></thead><tbody>
          ${r.recent_leads.map(l => `<tr><td>${esc(l.name)}</td><td>${esc(l.club)}</td><td>${esc(l.city)}</td><td>${esc(dateEs(l.created_at.replace(' ', 'T') + 'Z'))}</td><td><span class="tag ${l.status === 'nuevo' ? 'blue' : ''}">${esc(LEAD[l.status] || l.status)}</span></td></tr>`).join('')}
        </tbody></table></div>` : '<p class="empty">Todavía no hay solicitudes. Llegan desde el formulario de la web.</p>'}
      </div>`;
  }

  /* ───────── Clubs ───────── */
  async function viewClubs() {
    const r = await api('admin_clubs'); S.clubs = r.clubs;
    $('#main').innerHTML = `
      <div class="top"><div><h1>Clubs</h1><p class="muted">${r.clubs.length} en total.</p></div><a class="btn primary" href="#club-new">Nuevo club</a></div>
      <div class="card">${r.clubs.length ? `<div class="scroll"><table><thead><tr><th>Club</th><th>Plan</th><th>Estado</th><th>Playtomic</th><th>Packs mes</th><th></th></tr></thead><tbody>
        ${r.clubs.map(c => `<tr class="click" data-id="${c.id}"><td><b>${esc(c.name)}</b><div class="small muted">${esc(c.city)}</div></td>
          <td>${esc(c.plan)}</td><td>${tag(c.status)}${c.status === 'prueba' && c.trial_until ? `<div class="small muted">hasta ${esc(c.trial_until)}</div>` : ''}</td>
          <td>${!c.playtomic ? '<span class="tag">No</span>' : c.last_sync_error ? '<span class="tag err">Error</span>' : `<span class="tag ok">${esc(ago(c.last_sync_at))}</span>`}</td>
          <td>${c.packs_month}</td><td><a class="btn small" href="/app/?club=${c.id}#hoy" target="_blank" rel="noopener">Ver panel</a></td></tr>`).join('')}
      </tbody></table></div>` : '<p class="empty"><b>Aún no hay clubs</b>Crea el primero con «Nuevo club» o desde una solicitud.</p>'}</div>`;
    $('#main').onclick = e => { const tr = e.target.closest('tr.click'); if (tr && !e.target.closest('a')) location.hash = 'club-' + tr.dataset.id; };
  }

  async function viewClub(id) {
    if (!Object.keys(S.plans).length) S.plans = (await api('admin_summary')).plans;
    const isNew = id === 'new';
    const prefill = isNew ? JSON.parse(sessionStorage.getItem('pp_newclub') || '{}') : null;
    sessionStorage.removeItem('pp_newclub');
    const r = isNew ? { club: { id: 0, name: '', city: '', phone: '', email: '', color_bg: '#1652F0', color_accent: '#E4F53B', plan: 'prueba', status: 'prueba', trial_until: '', notes: '', open_time: '08:00', close_time: '23:00', slot_minutes: 90, pt_tenant_id: '', pt_client_id: '', playtomic: false, logo: '', slug: '', ...prefill }, courts: [], users: [] } : await api('admin_club', { query: { id } });
    const c = r.club;
    $('#main').onclick = null;
    $('#main').innerHTML = `
      <div class="top"><div><a href="#clubs" class="small">← Clubs</a><h1>${isNew ? 'Nuevo club' : esc(c.name)}</h1>${isNew ? '' : `<p class="muted">padelpromos.es/c/${esc(c.slug)}</p>`}</div>
        ${isNew ? '' : `<div class="row"><a class="btn" href="/app/?club=${c.id}#hoy" target="_blank" rel="noopener">Abrir su panel</a>${c.playtomic ? '<button class="btn" id="sync">Leer Playtomic</button>' : ''}</div>`}</div>
      <div class="grid2">
        <form class="card" id="f">
          <h2>Datos</h2>
          <div class="fields">
            <label class="full">Nombre<input name="name" value="${esc(c.name)}" required maxlength="160"></label>
            <label>Ciudad<input name="city" value="${esc(c.city)}"></label>
            <label>Teléfono<input name="phone" value="${esc(c.phone)}"></label>
            <label class="full">Email de contacto<input name="email" type="email" value="${esc(c.email)}"></label>
            <label>Plan<select name="plan">${Object.entries(S.plans).map(([k, p]) => `<option value="${k}" ${k === c.plan ? 'selected' : ''}>${esc(p.name)} · ${p.price} €</option>`).join('')}</select></label>
            <label>Estado<select name="status">${Object.entries(STATUS).map(([k, [, t]]) => `<option value="${k}" ${k === c.status ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
            <label>Prueba hasta<input name="trial_until" type="date" value="${esc(c.trial_until || '')}"></label>
            <label>Duración partidos<select name="slot_minutes">${[60, 90, 120].map(m => `<option ${+c.slot_minutes === m ? 'selected' : ''}>${m}</option>`).join('')}</select></label>
            <label>Abre<input name="open_time" type="time" value="${esc(c.open_time)}"></label>
            <label>Cierra<input name="close_time" type="time" value="${esc(c.close_time)}"></label>
            <label>Color principal<input name="color_bg" type="color" value="${esc(c.color_bg)}"></label>
            <label>Color de acento<input name="color_accent" type="color" value="${esc(c.color_accent)}"></label>
            <label class="full">Notas internas<textarea name="notes" rows="3">${esc(c.notes || '')}</textarea></label>
          </div>
          <div class="sep"></div>
          <h2>Playtomic ${c.playtomic ? (c.last_sync_error ? '<span class="tag err">Error</span>' : `<span class="tag ok">${esc(ago(c.last_sync_at))}</span>`) : '<span class="tag">Sin conectar</span>'}</h2>
          ${c.last_sync_error ? `<p class="note err">${esc(c.last_sync_error)}</p>` : ''}
          <div class="fields">
            <label class="full">Tenant ID<input name="pt_tenant_id" value="${esc(c.pt_tenant_id)}" autocomplete="off"></label>
            <label class="full">Client ID<input name="pt_client_id" value="${esc(c.pt_client_id)}" autocomplete="off"></label>
            <label class="full">Secreto<input name="pt_secret" type="password" autocomplete="new-password" placeholder="${c.playtomic ? 'Guardado · solo para cambiarlo' : ''}"></label>
          </div>
          <div class="row" style="margin-top:18px"><button class="btn primary">${isNew ? 'Crear club' : 'Guardar'}</button>${isNew ? '' : '<button type="button" class="btn danger" id="del">Borrar club</button>'}</div>
        </form>
        <div class="stack">
          ${isNew ? '<div class="card"><p class="muted">Guarda el club para subir su logo, crear su acceso y editar sus pistas.</p></div>' : `
          <div class="card"><h2>Acceso al panel</h2>
            ${r.users.length ? `<table><tbody>${r.users.map(u => `<tr><td><b>${esc(u.email)}</b><div class="small muted">${esc(u.name)} · último acceso ${u.last_login ? esc(dateEs(u.last_login.replace(' ', 'T') + 'Z')) : 'nunca'}</div></td>
              <td style="text-align:right"><button class="btn small" data-reset="${esc(u.email)}" data-name="${esc(u.name)}">Nueva contraseña</button> <button class="btn small danger" data-deluser="${u.id}">Quitar</button></td></tr>`).join('')}</tbody></table>` : '<p class="muted">Este club aún no tiene acceso.</p>'}
            <form class="fields" id="fu" style="margin-top:14px"><label>Email<input name="email" type="email" required></label><label>Nombre<input name="name"></label><button class="btn primary full">Crear acceso</button></form>
          </div>
          <div class="card"><h2>Logo</h2><div class="logo-box"><div class="lg" style="${c.logo ? `background-image:url('${esc(c.logo)}')` : ''}">${c.logo ? '' : esc((c.name || '?').slice(0, 2).toUpperCase())}</div>
            <label class="btn small">Subir logo<input type="file" id="logoIn" accept="image/png,image/jpeg,image/webp" hidden></label></div></div>
          <div class="card"><h2>Pistas</h2><div id="courts"></div><div class="row"><button class="btn small" id="addCourt">+ Añadir</button><button class="btn primary small" id="saveCourts">Guardar pistas</button></div></div>`}
        </div>
      </div>`;

    $('#f').onsubmit = e => { e.preventDefault(); busy(e.submitter, async () => {
      const body = Object.fromEntries(new FormData(e.target)); body.id = c.id;
      const res = await api('admin_club_save', { body });
      toast(isNew ? 'Club creado' : 'Guardado');
      if (isNew) location.hash = 'club-' + res.club.id; else viewClub(c.id);
    }); };
    if (isNew) return;
    let courts = r.courts;
    const renderCourts = () => {
      $('#courts').innerHTML = courts.length ? courts.map((x, i) => `<div class="court-row" data-i="${i}"><input data-k="name" value="${esc(x.name)}" aria-label="Nombre"><select data-k="kind" aria-label="Tipo">${['cubierta', 'descubierta', 'panorámica', 'individual'].map(k => `<option ${k === x.kind ? 'selected' : ''}>${k}</option>`).join('')}</select><input data-k="pt_resource_id" value="${esc(x.pt_resource_id)}" placeholder="ID Playtomic" aria-label="ID Playtomic"><label class="check small"><input type="checkbox" data-k="active" ${x.active ? 'checked' : ''}>Activa</label><button class="icon-btn" data-del aria-label="Quitar">×</button></div>`).join('') : '<p class="muted small">Sin pistas. Aparecen solas al leer Playtomic.</p>';
    };
    renderCourts();
    $('#courts').oninput = e => { const row = e.target.closest('.court-row'), k = e.target.dataset.k; if (row && k) courts[row.dataset.i][k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; };
    $('#courts').onclick = e => { if (e.target.closest('[data-del]')) { courts.splice(e.target.closest('.court-row').dataset.i, 1); renderCourts(); } };
    $('#addCourt').onclick = () => { courts.push({ id: 0, name: `Pista ${courts.length + 1}`, kind: 'cubierta', pt_resource_id: '', active: true }); renderCourts(); };
    $('#saveCourts').onclick = e => busy(e.target, async () => { const res = await api('admin_club_save', { body: { id: c.id, courts } }); courts = res.courts; renderCourts(); toast('Pistas guardadas'); });
    $('#sync') && ($('#sync').onclick = e => busy(e.target, async () => {
      const res = await api('admin_club_sync', { body: { id: c.id } });
      res.result.ok ? toast(`${res.result.bookings} reservas leídas`) : toast(res.result.error, true); viewClub(c.id);
    }));
    $('#del').onclick = () => {
      const m = modal(`<h2>¿Borrar ${esc(c.name)}?</h2><p>Se borran también sus accesos, pistas y packs. No se puede deshacer.</p><div class="row end"><button class="btn" data-close>Cancelar</button><button class="btn danger" id="yes">Borrar</button></div>`);
      m.el.querySelector('#yes').onclick = e => busy(e.target, async () => { await api('admin_club_delete', { body: { id: c.id } }); m.close(); toast('Club borrado'); location.hash = 'clubs'; });
    };
    $('#logoIn').onchange = e => { const f = e.target.files[0]; if (!f) return; const fd = new FormData(); fd.append('logo', f);
      busy(null, async () => { await api('admin_club_logo', { form: fd, query: { id: c.id } }); toast('Logo subido'); viewClub(c.id); }); };
    const showPass = (email, pass) => {
      const m = modal(`<h2>Acceso creado</h2><p>Envía estos datos al club. La contraseña no se vuelve a mostrar.</p>
        <p class="small muted">Entrada: ${esc(location.origin)}/app/</p><p><b>${esc(email)}</b></p><div class="secret">${esc(pass)}</div>
        <div class="row end" style="margin-top:14px"><button class="btn" id="cp">Copiar mensaje</button><button class="btn primary" data-close>Hecho</button></div>`);
      m.el.querySelector('#cp').onclick = () => copy(`Tu acceso a PadelPromos:\n${location.origin}/app/\nEmail: ${email}\nContraseña: ${pass}\n\nPuedes cambiarla en «Mi club».`);
      viewClub(c.id);
    };
    $('#fu').onsubmit = e => { e.preventDefault(); busy(e.submitter, async () => { const res = await api('admin_club_user', { body: { club_id: c.id, ...Object.fromEntries(new FormData(e.target)) } }); showPass(res.email, res.password); }); };
    $('#main').onclick = e => {
      const rs = e.target.closest('[data-reset]');
      if (rs) busy(rs, async () => { const res = await api('admin_club_user', { body: { club_id: c.id, email: rs.dataset.reset, name: rs.dataset.name } }); showPass(res.email, res.password); });
      const du = e.target.closest('[data-deluser]');
      if (du) busy(du, async () => { await api('admin_club_user_delete', { body: { id: du.dataset.deluser } }); toast('Acceso quitado'); viewClub(c.id); });
    };
  }

  /* ───────── Solicitudes ───────── */
  async function viewLeads() {
    const r = await api('admin_leads'); S.leads = r.leads;
    $('#main').innerHTML = `
      <div class="top"><div><h1>Solicitudes de demo</h1><p class="muted">Llegan desde el formulario de la web.</p></div></div>
      <div class="card">${r.leads.length ? `<div class="scroll"><table><thead><tr><th>Contacto</th><th>Club</th><th>Reservas</th><th>Mensaje</th><th>Estado</th><th></th></tr></thead><tbody>
        ${r.leads.map((l, i) => `<tr><td><b>${esc(l.name)}</b><div class="small">${l.phone ? `<a href="tel:${esc(l.phone)}">${esc(l.phone)}</a>` : ''} ${l.email ? `<a href="mailto:${esc(l.email)}">${esc(l.email)}</a>` : ''}</div><div class="small muted">${esc(dateEs(l.created_at.replace(' ', 'T') + 'Z'))}</div></td>
          <td>${esc(l.club)}<div class="small muted">${esc(l.city)}</div></td><td>${esc(l.platform)}</td><td class="small">${esc(l.message || '')}</td>
          <td><select data-lead="${l.id}" aria-label="Estado">${Object.entries(LEAD).map(([k, t]) => `<option value="${k}" ${k === l.status ? 'selected' : ''}>${t}</option>`).join('')}</select></td>
          <td><button class="btn small" data-new="${i}">Crear club</button></td></tr>`).join('')}
      </tbody></table></div>` : '<p class="empty"><b>Sin solicitudes todavía</b>Cuando alguien rellene el formulario de la web aparecerá aquí.</p>'}</div>`;
    $('#main').onchange = e => { const s = e.target.closest('[data-lead]'); if (s) busy(null, async () => { await api('admin_lead_status', { body: { id: s.dataset.lead, status: s.value } }); toast('Estado actualizado'); }); };
    $('#main').onclick = e => {
      const b = e.target.closest('[data-new]'); if (!b) return;
      const l = S.leads[b.dataset.new];
      sessionStorage.setItem('pp_newclub', JSON.stringify({ name: l.club, city: l.city, phone: l.phone, email: l.email, notes: `Solicitud del ${l.created_at}: ${l.name}. ${l.message || ''}`.trim() }));
      location.hash = 'club-new';
    };
  }

  /* ───────── Cuenta ───────── */
  async function viewCuenta() {
    $('#main').innerHTML = `<div class="top"><div><h1>Cuenta</h1><p class="muted">${esc(S.admin.email)}</p></div></div>
      <form class="card" id="fp" style="max-width:520px"><h2>Cambiar contraseña</h2><div class="fields">
        <label>Actual<input name="current" type="password" autocomplete="current-password" required></label>
        <label>Nueva (mín. 10)<input name="new" type="password" autocomplete="new-password" minlength="10" required></label></div>
        <button class="btn primary" style="margin-top:14px">Cambiar</button></form>`;
    $('#fp').onsubmit = e => { e.preventDefault(); busy(e.submitter, async () => { await api('admin_password', { body: Object.fromEntries(new FormData(e.target)) }); e.target.reset(); toast('Contraseña cambiada'); }); };
  }

  start();
}
