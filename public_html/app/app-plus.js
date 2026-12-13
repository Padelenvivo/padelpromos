/* PadelPromos · panel del club: Enlaces (multienlace tipo Linktree) y Socios (tarjeta de fidelización con QR) */
(function () {
  const { api, esc, toast, copy, modal, ago, dateEs, busy } = PP;
  const $ = s => document.querySelector(s);
  const UNIT1 = { sellos: 'sello', puntos: 'punto', visitas: 'visita' };
  const nu = (v, u) => `${v} ${Math.abs(v) === 1 ? (UNIT1[u] || u) : u}`;
  const ink = hex => { const n = parseInt(String(hex).slice(1), 16), l = c => { c /= 255; return c <= .03928 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4; };
    const L = .2126 * l(n >> 16) + .7152 * l((n >> 8) & 255) + .0722 * l(n & 255); return L > .36 ? '#0B1630' : '#FFFFFF'; };
  const qrURL = (text, cell = 8) => { const q = qrcode(0, 'M'); q.addData(text); q.make(); return q.createDataURL(cell, 2); };
  const qrImg = text => new Promise(res => { const i = new Image(); i.onload = () => res(i); i.src = qrURL(text, 10); });
  const download = (url, name) => { const a = document.createElement('a'); a.href = url; a.download = name; document.body.append(a); a.click(); a.remove(); };
  const slugName = s => String(s).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');

  function rr(ctx, x, y, w, h, r) { ctx.beginPath(); ctx.roundRect ? ctx.roundRect(x, y, w, h, r) : ctx.rect(x, y, w, h); }
  function fitText(ctx, text, max, size, weight = 900, family = 'Archivo, Arial Black, sans-serif') {
    let s = size; do { ctx.font = `${weight} ${s}px ${family}`; s -= 2; } while (ctx.measureText(text).width > max && s > 12); return ctx.font;
  }
  function drawLogo(ctx, logo, name, cx, cy, r, bg, acc) {
    ctx.save(); ctx.beginPath(); ctx.arc(cx, cy, r, 0, Math.PI * 2); ctx.fillStyle = '#fff'; ctx.fill();
    ctx.lineWidth = r * .12; ctx.strokeStyle = acc; ctx.stroke(); ctx.clip();
    if (logo) { const s = r * 1.45, k = Math.min(s / logo.width, s / logo.height); ctx.drawImage(logo, cx - logo.width * k / 2, cy - logo.height * k / 2, logo.width * k, logo.height * k); }
    else { ctx.fillStyle = bg; ctx.font = `900 ${r * .8}px Archivo, Arial Black, sans-serif`; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText(name.slice(0, 2).toUpperCase(), cx, cy + r * .04); }
    ctx.restore();
  }

  /* ═════════════════════════ ENLACES ═════════════════════════ */
  const L = { d: null, dirty: false };
  const QUICK = [['reservar', 'Reservar pista', 'https://playtomic.io/'], ['whatsapp', 'Grupo de WhatsApp', 'https://chat.whatsapp.com/'], ['instagram', 'Instagram', '@'],
    ['torneo', 'Próximo torneo', 'https://'], ['clases', 'Clases y escuela', 'https://'], ['maps', 'Cómo llegar', 'https://maps.app.goo.gl/'], ['tienda', 'Tienda', 'https://'], ['telefono', 'Llámanos', '']];

  async function enlaces(ctx) {
    const { S, main } = ctx;
    main.innerHTML = '<p class="empty">Cargando tu página…</p>';
    try { L.d = await api('links_get'); } catch (e) { main.innerHTML = `<p class="note err">${esc(e.message)}</p>`; return; }
    L.dirty = false;
    const c = S.d.club, d = L.d;
    main.innerHTML = `
      <div class="top"><div><h1>Enlaces</h1><p class="muted">Tu página con todos tus enlaces, para la bio de Instagram, WhatsApp o un QR en recepción.</p></div>
        <div class="row"><button class="btn" id="lkQr">Cartel con QR</button><button class="btn primary" id="lkSave">Guardar</button></div></div>
      <div class="grid2 lk-grid">
        <div class="stack">
          <div class="card">
            <div class="row" style="justify-content:space-between"><h2 style="margin:0">Tu enlace</h2>
              <label class="check small"><input type="checkbox" id="lkPub" ${d.public_page ? 'checked' : ''}> Página activa</label></div>
            <div class="urlbox"><a href="${esc(d.url)}" target="_blank" rel="noopener">${esc(d.url.replace(/^https?:\/\//, ''))}</a><button class="btn small" id="lkCopy">Copiar</button></div>
            <p class="small muted" style="margin:10px 0 0">Ponlo en la bio de Instagram y en la descripción del grupo de WhatsApp.</p>
          </div>
          <div class="card">
            <h2>Enlaces</h2>
            <div id="lkList"></div>
            <div class="sep"></div>
            <p class="small muted" style="margin:0 0 8px">Añadir rápido:</p>
            <div class="chips" id="lkQuick">${QUICK.map(([ic, t], i) => `<button class="chip" data-q="${i}">${PPIcons.ICONS[ic]}${esc(t)}</button>`).join('')}<button class="chip" data-q="-1">+ Otro enlace</button></div>
          </div>
          <div class="card">
            <h2>Aspecto</h2>
            <label>Texto de presentación<textarea id="lkBio" rows="2" maxlength="300" placeholder="Ej.: 8 pistas cubiertas en Palma · Abierto de 8 a 23 h">${esc(d.page.bio)}</textarea></label>
            <p class="small muted" style="margin:14px 0 6px">Botones</p>
            <div class="seg" id="lkStyle">${[['blanco', 'Blancos'], ['acento', 'Color de acento'], ['borde', 'Solo borde']].map(([v, t]) => `<button data-v="${v}" class="${d.page.button_style === v ? 'on' : ''}">${t}</button>`).join('')}</div>
            <div class="stack" style="gap:10px;margin-top:14px">
              <label class="check"><input type="checkbox" id="lkSlots" ${d.page.show_slots ? 'checked' : ''}> Mostrar las pistas libres de hoy y mañana</label>
              <label class="check"><input type="checkbox" id="lkPhone" ${d.page.show_phone ? 'checked' : ''}> Botón «Llamar» con el teléfono del club${c.phone ? '' : ' <span class="small muted">(pon el teléfono en Mi club)</span>'}</label>
            </div>
            <p class="small muted" style="margin:12px 0 0">El logo y los colores se cambian en <a href="#club">Mi club</a>.</p>
          </div>
        </div>
        <div class="stack">
          <div class="card lk-prev-card"><h2>Vista previa</h2><div class="phone"><div class="lk-prev" id="lkPrev"></div></div></div>
          <div class="card"><h2>Últimos 30 días</h2><div id="lkStats"></div></div>
        </div>
      </div>`;
    renderList(); preview(S); stats();
    const dirty = () => { L.dirty = true; preview(S); };
    $('#lkCopy').onclick = () => copy(d.url);
    $('#lkBio').oninput = e => { d.page.bio = e.target.value; dirty(); };
    $('#lkStyle').onclick = e => { const b = e.target.closest('button'); if (!b) return; d.page.button_style = b.dataset.v; $('#lkStyle').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); dirty(); };
    $('#lkSlots').onchange = e => { d.page.show_slots = e.target.checked; dirty(); };
    $('#lkPhone').onchange = e => { d.page.show_phone = e.target.checked; dirty(); };
    $('#lkPub').onchange = e => { d.public_page = e.target.checked; dirty(); };
    $('#lkQuick').onclick = e => {
      const b = e.target.closest('[data-q]'); if (!b) return;
      if (d.links.length >= 30) return toast('Caben 30 enlaces como máximo', true);
      const q = QUICK[+b.dataset.q];
      d.links.push(q ? { id: 0, title: q[1], url: q[0] === 'telefono' && c.phone ? c.phone : q[2], icon: q[0], highlight: false, active: true, clicks: 0 } : { id: 0, title: '', url: '', icon: 'auto', highlight: false, active: true, clicks: 0 });
      renderList(); dirty();
      const rows = document.querySelectorAll('.lk-row'); rows[rows.length - 1]?.querySelector('[data-k=url]')?.focus();
    };
    $('#lkSave').onclick = e => busy(e.target, async () => {
      const r = await api('links_save', { body: { ...d.page, public_page: d.public_page, links: d.links } });
      d.page = r.page; d.links = r.links; S.d.club.public_page = d.public_page; L.dirty = false; renderList(); preview(S); toast('Página guardada');
    });
    $('#lkQr').onclick = () => poster(S);
    window.onbeforeunload = () => L.dirty && location.hash === '#enlaces' ? true : undefined;
  }

  function renderList() {
    const d = L.d, opts = Object.entries(PPIcons.NAMES);
    $('#lkList').innerHTML = d.links.length ? d.links.map((l, i) => `<div class="lk-row ${l.active ? '' : 'off'}" data-i="${i}">
        <div class="lk-ico">${PPIcons.icon(l.icon, l.url)}</div>
        <div class="lk-fields">
          <input data-k="title" value="${esc(l.title)}" placeholder="Texto del botón" maxlength="80" aria-label="Texto del botón">
          <input data-k="url" value="${esc(l.url.replace(/^tel:/, '').replace(/^mailto:/, ''))}" placeholder="https://…, teléfono, email o @instagram" aria-label="Dirección">
          <div class="lk-opts">
            <select data-k="icon" aria-label="Icono">${opts.map(([v, t]) => `<option value="${v}" ${l.icon === v ? 'selected' : ''}>${t}</option>`).join('')}</select>
            <label class="check small"><input type="checkbox" data-k="highlight" ${l.highlight ? 'checked' : ''}>Destacado</label>
            <label class="check small"><input type="checkbox" data-k="active" ${l.active ? 'checked' : ''}>Visible</label>
            ${l.id ? `<span class="small muted">${l.clicks} clic${l.clicks === 1 ? '' : 's'}</span>` : ''}
          </div>
        </div>
        <div class="lk-move"><button class="icon-btn" data-mv="-1" aria-label="Subir" ${i === 0 ? 'disabled' : ''}>↑</button><button class="icon-btn" data-mv="1" aria-label="Bajar" ${i === d.links.length - 1 ? 'disabled' : ''}>↓</button><button class="icon-btn" data-del aria-label="Quitar enlace">×</button></div>
      </div>`).join('') : '<p class="muted small">Aún no tienes enlaces. Añade el de reservar pista, el grupo de WhatsApp…</p>';
    const list = $('#lkList');
    list.oninput = e => {
      const r = e.target.closest('.lk-row'), k = e.target.dataset.k; if (!r || !k) return;
      const l = d.links[r.dataset.i];
      l[k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
      if (k === 'active') r.classList.toggle('off', !l.active);
      if (k === 'url' || k === 'icon') r.querySelector('.lk-ico').innerHTML = PPIcons.icon(l.icon, guessUrl(l.url));
      L.dirty = true; preview();
    };
    list.onclick = e => {
      const r = e.target.closest('.lk-row'); if (!r) return; const i = +r.dataset.i;
      if (e.target.closest('[data-del]')) { d.links.splice(i, 1); }
      else if (e.target.closest('[data-mv]')) { const j = i + +e.target.closest('[data-mv]').dataset.mv; if (j < 0 || j >= d.links.length) return; [d.links[i], d.links[j]] = [d.links[j], d.links[i]]; }
      else return;
      L.dirty = true; renderList(); preview();
    };
  }

  /** Lo mismo que hace el servidor, para que el icono y la vista previa acierten antes de guardar. */
  function guessUrl(v) {
    v = String(v || '').trim();
    if (/^\+?[\d\s().-]{7,20}$/.test(v)) return 'tel:' + v.replace(/[^\d+]/g, '');
    if (/^@[\w.]{2,30}$/.test(v)) return 'https://instagram.com/' + v.slice(1);
    if (/^[^@\s]+@[^@\s]+\.[a-z]{2,}$/i.test(v)) return 'mailto:' + v;
    return v;
  }

  let lastS = null;
  function preview(S) {
    S = S || lastS; lastS = S;
    const c = S.d.club, d = L.d, el = $('#lkPrev'); if (!el) return;
    el.style.setProperty('--bg', c.color_bg); el.style.setProperty('--acc', c.color_accent);
    el.style.setProperty('--ink', ink(c.color_bg)); el.style.setProperty('--acc-ink', ink(c.color_accent));
    const links = d.links.filter(l => l.active && (l.title || l.url));
    el.innerHTML = `${d.public_page ? '' : '<div class="lk-off">Página desactivada</div>'}
      <div class="lk-logo" style="${c.logo ? `background-image:url('${esc(c.logo)}')` : ''}">${c.logo ? '' : esc(c.name.slice(0, 2).toUpperCase())}</div>
      <b class="lk-name">${esc(c.name)}</b>${c.city ? `<span class="lk-city">${esc(c.city)}</span>` : ''}
      ${d.page.bio ? `<p class="lk-bio">${esc(d.page.bio)}</p>` : ''}
      ${d.page.show_slots ? '<div class="lk-slots"><span>18:00</span><span>19:30</span><span>21:00</span></div>' : ''}
      <div class="lk-btns ${esc(d.page.button_style)}">${links.map(l => `<span class="${l.highlight ? 'main' : ''}">${PPIcons.icon(l.icon, guessUrl(l.url))}${esc(l.title || 'Enlace')}</span>`).join('')}
        ${d.page.show_phone && c.phone ? `<span>${PPIcons.ICONS.telefono}Llamar · ${esc(c.phone)}</span>` : ''}</div>`;
  }

  function stats() {
    const st = L.d.stats, max = Math.max(1, ...st.series.map(x => x.views));
    const per = L.d.links.filter(l => l.id).map(l => ({ t: l.title, n: st.per_link[l.id] || 0 })).sort((a, b) => b.n - a.n);
    const pmax = Math.max(1, ...per.map(x => x.n));
    $('#lkStats').innerHTML = `<div class="kpis two"><div class="kpi"><b>${st.views}</b><span>visitas</span></div><div class="kpi"><b>${st.clicks}</b><span>clics en enlaces</span></div></div>
      <div class="spark" role="img" aria-label="Visitas por día">${st.series.map(x => `<i style="height:${Math.max(3, Math.round(x.views / max * 100))}%" title="${x.day}: ${x.views} visitas, ${x.clicks} clics"></i>`).join('')}</div>
      ${per.length ? `<div class="bars">${per.map(x => `<div><span>${esc(x.t)}</span><b>${x.n}</b><i style="width:${Math.round(x.n / pmax * 100)}%"></i></div>`).join('')}</div>` : ''}`;
  }

  /** Cartel 1080×1350 con el QR de la página, para imprimir en recepción o subir a redes. */
  async function poster(S) {
    const c = S.d.club, url = L.d.url;
    const cv = document.createElement('canvas'); cv.width = 1080; cv.height = 1350;
    const x = cv.getContext('2d'), bg = c.color_bg, acc = c.color_accent, fg = ink(bg);
    if (document.fonts) await document.fonts.ready;
    x.fillStyle = bg; x.fillRect(0, 0, 1080, 1350);
    x.globalAlpha = .18; x.strokeStyle = acc; x.lineWidth = 70; x.beginPath(); x.arc(1000, 90, 230, 0, Math.PI * 2); x.stroke(); x.globalAlpha = 1;
    drawLogo(x, S.logo, c.name, 540, 190, 95, bg, acc);
    x.fillStyle = fg; x.textAlign = 'center'; x.textBaseline = 'alphabetic';
    x.font = fitText(x, c.name, 940, 74); x.fillText(c.name, 540, 375);
    x.font = '600 40px Inter, sans-serif'; x.globalAlpha = .85; x.fillText('Reservas, torneos, grupo y más', 540, 435); x.globalAlpha = 1;
    rr(x, 240, 485, 600, 600, 44); x.fillStyle = '#fff'; x.fill();
    const q = await qrImg(url); x.imageSmoothingEnabled = false; x.drawImage(q, 280, 525, 520, 520); x.imageSmoothingEnabled = true;
    rr(x, 290, 1125, 500, 84, 42); x.fillStyle = acc; x.fill();
    x.fillStyle = ink(acc); x.font = '800 38px Inter, sans-serif'; x.fillText('Escanéame', 540, 1180);
    x.fillStyle = fg; x.font = '600 34px Inter, sans-serif'; x.fillText(url.replace(/^https?:\/\//, ''), 540, 1282);
    download(cv.toDataURL('image/png'), `qr-${c.slug}.png`);
  }

  /* ═════════════════════════ SOCIOS ═════════════════════════ */
  const Y = { d: null, q: '', order: 'reciente', list: null, offset: 0 };

  async function socios(ctx) {
    const { S, main } = ctx;
    window.onbeforeunload = null;
    main.innerHTML = '<p class="empty">Cargando socios…</p>';
    try { Y.d = await api('loyalty_get'); } catch (e) { main.innerHTML = `<p class="note err">${esc(e.message)}</p>`; return; }
    Y.S = S;
    const p = Y.d.program, st = Y.d.stats;
    main.innerHTML = `
      <div class="top"><div><h1>Socios</h1><p class="muted">${esc(p.name)}: ${p.rewards.filter(r => r.active).map(r => `${nu(r.cost, p.unit)} = ${esc(r.name)}`).join(' · ') || 'sin premios'}</p></div>
        <div class="row"><button class="btn" id="ySet">Ajustes de la tarjeta</button><button class="btn" id="yNew">+ Nuevo socio</button><button class="btn primary" id="yScan">Escanear tarjeta</button></div></div>
      ${p.enabled ? '' : '<p class="note warn" style="margin-bottom:16px">La tarjeta está desactivada: no se pueden sumar ' + esc(p.unit) + '. Actívala en «Ajustes de la tarjeta».</p>'}
      <div class="kpis four">
        <div class="kpi hot"><b>${st.members}</b><span>socios${st.new_month ? ` · +${st.new_month} este mes` : ''}</span></div>
        <div class="kpi"><b>${st.visits_month}</b><span>visitas este mes</span></div>
        <div class="kpi"><b>${st.active_month}</b><span>socios que han venido</span></div>
        <div class="kpi"><b>${st.redeemed_month}</b><span>premios canjeados</span></div>
      </div>
      <div class="grid2 y-grid">
        <div class="card">
          <div class="row y-search"><input type="search" id="yQ" placeholder="Buscar por nombre, teléfono o código" value="${esc(Y.q)}" aria-label="Buscar socio">
            <select id="yOrd" aria-label="Ordenar">${[['reciente', 'Última visita'], ['nombre', 'Nombre'], ['puntos', 'Más saldo'], ['alta', 'Alta reciente']].map(([v, t]) => `<option value="${v}" ${Y.order === v ? 'selected' : ''}>${t}</option>`).join('')}</select></div>
          <div id="yList" style="margin-top:12px"><p class="empty">Cargando…</p></div>
          <div class="row" style="justify-content:space-between;margin-top:12px"><a class="btn small" href="/api/?a=loyalty_csv${PP.asClub ? '&club=' + encodeURIComponent(PP.asClub) : ''}">Descargar Excel (CSV)</a><span id="yMore"></span></div>
        </div>
        <div class="stack">
          <div class="card"><h2>Cómo funciona</h2>
            <ol class="howto">
              <li><b>Da de alta</b> al cliente con su nombre y móvil. Le envías su tarjeta por WhatsApp o se la imprimes.</li>
              <li>Cuando venga a jugar, <b>escanea su QR</b> con este panel (botón «Escanear tarjeta») o con la cámara del móvil de recepción con la sesión abierta.</li>
              <li>Pulsa <b>+${nu(p.per_visit, p.unit)}</b>. Cuando llegue al premio, pulsa <b>Canjear</b>.</li>
            </ol></div>
          <div class="card"><h2>Últimos movimientos</h2><div id="yRecent">${recentHtml(Y.d.recent, p)}</div></div>
        </div>
      </div>`;
    let t;
    $('#yQ').oninput = e => { clearTimeout(t); t = setTimeout(() => { Y.q = e.target.value.trim(); Y.offset = 0; loadList(); }, 250); };
    $('#yOrd').onchange = e => { Y.order = e.target.value; Y.offset = 0; loadList(); };
    $('#yNew').onclick = () => memberForm();
    $('#ySet').onclick = () => settings(ctx);
    $('#yScan').onclick = () => scanner();
    $('#yRecent').onclick = e => { const b = e.target.closest('[data-m]'); if (b) openMember(+b.dataset.m); };
    loadList();
  }

  function recentHtml(list, p) {
    if (!list.length) return '<p class="muted small">Todavía no hay movimientos.</p>';
    return `<div class="y-recent">${list.map(e => `<button data-m="${e.member_id}"><span><b>${esc(e.name)}</b><span class="small muted">${e.kind === 'canjear' ? `canjea ${esc(e.reward)}` : e.kind === 'sumar' ? 'visita' : 'ajuste'} · ${esc(ago(e.at))}${e.by ? ' · ' + esc(e.by) : ''}</span></span>
      <b class="${e.points > 0 ? 'pos' : 'neg'}">${e.points > 0 ? '+' : ''}${e.points}</b></button>`).join('')}</div>`;
  }

  async function loadList(append) {
    const el = $('#yList'); if (!el) return;
    try {
      const r = await api('loyalty_members', { query: { q: Y.q, order: Y.order, offset: Y.offset } });
      Y.list = append ? [...Y.list, ...r.members] : r.members; Y.total = r.total;
    } catch (e) { el.innerHTML = `<p class="note err">${esc(e.message)}</p>`; return; }
    const p = Y.d.program;
    el.innerHTML = Y.list.length ? `<div class="y-members">${Y.list.map(m => `<button data-id="${m.id}">
        <span class="y-av">${esc(m.name.split(/\s+/).map(w => w[0]).slice(0, 2).join('').toUpperCase())}</span>
        <span class="y-mn"><b>${esc(m.name)}</b><span class="small muted">${m.phone ? esc(m.phone) + ' · ' : ''}${m.visits} visita${m.visits === 1 ? '' : 's'} · ${m.last_visit_at ? 'vino ' + esc(ago(m.last_visit_at)) : 'sin visitas'}</span></span>
        <span class="y-pts"><b>${m.points}</b><span class="small muted">${esc(p.unit)}</span></span></button>`).join('')}</div>`
      : Y.q ? `<p class="empty"><b>No hay nadie con «${esc(Y.q)}»</b><button class="btn small primary" id="yNewQ" style="margin-top:10px">Dar de alta a «${esc(Y.q)}»</button></p>`
        : '<div class="empty"><b>Aún no tienes socios</b>Da de alta a tu primer cliente con «+ Nuevo socio».</div>';
    el.onclick = e => { const b = e.target.closest('[data-id]'); if (b) openMember(+b.dataset.id); if (e.target.id === 'yNewQ') memberForm(/^[\d\s+]+$/.test(Y.q) ? { phone: Y.q } : { name: Y.q }); };
    $('#yMore').innerHTML = Y.list.length < Y.total ? `<button class="btn small" id="yMoreB">Ver más (${Y.total - Y.list.length})</button>` : `<span class="small muted">${Y.total} socio${Y.total === 1 ? '' : 's'}</span>`;
    $('#yMoreB') && ($('#yMoreB').onclick = () => { Y.offset = Y.list.length; loadList(true); });
  }

  function refresh() { if (location.hash === '#socios') socios({ S: Y.S, main: $('#main') }); }

  /* ── Alta / edición ── */
  function memberForm(m = {}) {
    const isNew = !m.id;
    const md = modal(`<h2>${isNew ? 'Nuevo socio' : 'Editar socio'}</h2>
      <form id="mf" class="stack" style="gap:12px">
        <label>Nombre y apellidos<input name="name" required maxlength="120" value="${esc(m.name || '')}" autocomplete="off"></label>
        <label>Móvil<input name="phone" type="tel" inputmode="tel" maxlength="40" value="${esc(m.phone || '')}" placeholder="Para enviarle la tarjeta por WhatsApp"></label>
        <label>Email <span class="muted">(opcional)</span><input name="email" type="email" maxlength="190" value="${esc(m.email || '')}"></label>
        ${isNew ? `<label>Saldo inicial <span class="muted">(si ya traía ${esc(Y.d.program.unit)} de una tarjeta de papel)</span><input name="start_points" type="number" min="0" max="100000" inputmode="numeric" placeholder="0"></label>` : ''}
        <label>Notas internas <span class="muted">(no las ve el cliente)</span><input name="notes" maxlength="500" value="${esc(m.notes || '')}"></label>
        ${isNew || !m.consent ? `<label class="check small" style="align-items:flex-start"><input type="checkbox" name="consent" ${isNew ? 'required' : ''}> <span>El cliente acepta darse de alta en la tarjeta del club y que guardemos su nombre y contacto para ella.</span></label>` : ''}
        <div class="row end"><button type="button" class="btn" data-close>Cancelar</button><button class="btn primary">${isNew ? 'Dar de alta' : 'Guardar'}</button></div>
      </form>`);
    md.el.querySelector('#mf').onsubmit = e => {
      e.preventDefault();
      busy(e.submitter, async () => {
        const f = e.target, body = { id: m.id || 0, name: f.name.value, phone: f.phone.value, email: f.email.value, notes: f.notes.value, consent: f.consent?.checked || m.consent };
        if (isNew) body.start_points = f.start_points.value;
        const r = await api('loyalty_member_save', { body });
        md.close();
        if (isNew) { toast('Socio dado de alta'); refresh(); welcome(r.member); }
        else { toast('Guardado'); openMember(r.member.id); loadList(); }
      });
    };
  }

  function waText(m) {
    const c = Y.S.d.club, p = Y.d.program;
    return `¡Hola ${m.name.split(' ')[0]}! Esta es tu ${p.name.toLowerCase()} de ${c.name} 🎾\nEnséñala en recepción cada vez que vengas a jugar y suma ${p.unit}:\n${m.url}`;
  }
  const waLink = m => `https://wa.me/${m.phone.replace(/^\+/, '').replace(/^(\d{9})$/, '34$1')}?text=${encodeURIComponent(waText(m))}`;

  function welcome(m) {
    const md = modal(`<h2>¡Listo! Tarjeta de ${esc(m.name)}</h2>
      <p class="small muted">Envíasela o que escanee este QR con su móvil para guardarla.</p>
      <div class="qr-big"><img src="${qrURL(m.url)}" alt="QR de la tarjeta" width="220" height="220"></div>
      <div class="stack" style="gap:8px">
        ${m.phone ? `<a class="btn primary" href="${esc(waLink(m))}" target="_blank" rel="noopener">Enviar por WhatsApp</a>` : ''}
        <div class="row" style="justify-content:center"><button class="btn" id="wCopy">Copiar enlace</button><button class="btn" id="wCard">Descargar tarjeta</button><a class="btn" href="${esc(m.url)}" target="_blank" rel="noopener">Abrir</a></div>
        <button class="btn" data-close>Cerrar</button>
      </div>`);
    md.el.querySelector('#wCopy').onclick = () => copy(m.url);
    md.el.querySelector('#wCard').onclick = () => cardPng(m);
  }

  /* ── Ficha del socio: sumar, canjear, ajustar ── */
  async function openMember(id) {
    let r;
    try { r = await api('loyalty_member', { query: { id } }); } catch (e) { return toast(e.message, true); }
    document.querySelector('.modal')?.remove();
    const m = r.member, p = Y.d.program;
    const md = modal(`<div class="y-head"><div><h2 style="margin:0">${esc(m.name)}</h2><p class="small muted" style="margin:2px 0 0">${m.phone ? esc(m.phone) : 'Sin móvil'}${m.email ? ' · ' + esc(m.email) : ''}</p></div>
        <div class="y-bal"><b>${m.points}</b><span>${esc(m.points === 1 ? UNIT1[p.unit] || p.unit : p.unit)}</span></div></div>
      ${m.notes ? `<p class="note small">${esc(m.notes)}</p>` : ''}
      <div class="stack" style="gap:8px;margin-top:12px">
        <button class="btn primary big" id="oAdd" ${p.enabled ? '' : 'disabled'}>+${esc(nu(p.per_visit, p.unit))} por esta visita</button>
        <div class="row"><input id="oN" type="number" inputmode="numeric" min="1" max="1000" placeholder="Otra cantidad" style="flex:1" aria-label="Otra cantidad"><button class="btn" id="oAddN" ${p.enabled ? '' : 'disabled'}>Sumar</button></div>
        ${p.rewards.filter(x => x.active).map(x => `<button class="btn ball" data-rw="${x.id}" ${m.points < x.cost ? 'disabled' : ''}>Canjear: ${esc(x.name)} (−${x.cost})${m.points < x.cost ? ` · faltan ${x.cost - m.points}` : ''}</button>`).join('')}
      </div>
      <div class="sep"></div>
      <div class="row" style="justify-content:space-between">
        <span class="small muted">${m.visits} visitas · ${m.redeemed} premios · alta ${esc(dateEs(m.created_at))}</span>
      </div>
      <div class="row" style="margin-top:10px">
        ${m.phone ? `<a class="btn small" href="${esc(waLink(m))}" target="_blank" rel="noopener">Enviar tarjeta por WhatsApp</a>` : ''}
        <button class="btn small" id="oCopy">Copiar enlace</button><button class="btn small" id="oCard">Descargar tarjeta</button><a class="btn small" href="${esc(m.url)}" target="_blank" rel="noopener">Ver tarjeta</a>
      </div>
      <details style="margin-top:14px"><summary class="small"><b>Historial (${r.events.length})</b></summary>
        <div class="y-hist">${r.events.map(e => `<div><span>${e.kind === 'canjear' ? 'Canje: ' + esc(e.reward) : e.kind === 'sumar' ? 'Visita' : 'Ajuste' + (e.note ? ': ' + esc(e.note) : '')}<span class="small muted"> · ${esc(dateEs(e.at))}${e.by ? ' · ' + esc(e.by) : ''}</span></span><b class="${e.points > 0 ? 'pos' : 'neg'}">${e.points > 0 ? '+' : ''}${e.points}</b></div>`).join('') || '<p class="small muted">Sin movimientos.</p>'}</div></details>
      <details style="margin-top:8px"><summary class="small"><b>Corregir saldo, editar o borrar</b></summary>
        <div class="row" style="margin-top:10px"><input id="oAdj" type="number" inputmode="numeric" placeholder="+3 o -2" style="width:110px" aria-label="Corrección"><input id="oAdjN" placeholder="Motivo" maxlength="200" style="flex:1" aria-label="Motivo"><button class="btn small" id="oAdjB">Aplicar</button></div>
        <div class="row" style="margin-top:10px"><button class="btn small" id="oEdit">Editar datos</button><button class="btn small danger" id="oDel">Borrar socio</button></div></details>
      <div class="row end" style="margin-top:14px"><button class="btn" data-close>Cerrar</button></div>`);
    const el = md.el, done = (msg, mm) => { toast(msg); openMember(mm.id); loadList(); };
    el.querySelector('#oAdd').onclick = e => doAdd(e.target, m, null, done);
    el.querySelector('#oAddN').onclick = e => { const v = parseInt(el.querySelector('#oN').value, 10); if (!(v > 0)) return toast('Pon cuántos quieres sumar', true); doAdd(e.target, m, v, done); };
    el.addEventListener('click', e => {
      const b = e.target.closest('[data-rw]'); if (!b) return;
      const rw = p.rewards.find(x => x.id === +b.dataset.rw);
      if (!confirm(`¿Canjear «${rw.name}» a ${m.name} por ${nu(rw.cost, p.unit)}?`)) return;
      busy(b, async () => { const r2 = await api('loyalty_redeem', { body: { id: m.id, reward_id: rw.id } }); done(`Canjeado: ${rw.name}. Le quedan ${r2.member.points}`, r2.member); });
    });
    el.querySelector('#oCopy').onclick = () => copy(m.url);
    el.querySelector('#oCard').onclick = () => cardPng(m);
    el.querySelector('#oEdit').onclick = () => { md.close(); memberForm(m); };
    el.querySelector('#oAdjB').onclick = e => busy(e.target, async () => {
      const v = parseInt(el.querySelector('#oAdj').value, 10); if (!v) throw new Error('Pon un número, por ejemplo 2 o -1');
      const r2 = await api('loyalty_adjust', { body: { id: m.id, points: v, note: el.querySelector('#oAdjN').value } }); done('Saldo corregido', r2.member);
    });
    el.querySelector('#oDel').onclick = e => {
      if (!confirm(`¿Borrar a ${m.name} y todo su historial? Su tarjeta dejará de funcionar. No se puede deshacer.`)) return;
      busy(e.target, async () => { await api('loyalty_member_delete', { body: { id: m.id } }); md.close(); toast('Socio borrado'); refresh(); });
    };
  }

  async function doAdd(btn, m, points, done) {
    const send = async force => {
      try { return await api('loyalty_add', { body: { id: m.id, points, force: force ? 1 : 0 } }); }
      catch (e) { if (e.status === 409) { if (confirm(`A ${m.name} ya se le sumó hace poco. ¿Sumar otra vez?`)) return send(true); return null; } throw e; }
    };
    await busy(btn, async () => {
      const r = await send(false); if (!r) return;
      const p = Y.d.program, ready = p.rewards.filter(x => x.active && r.member.points >= x.cost && m.points < x.cost);
      done(`+${nu(r.member.points - m.points, p.unit)} · ahora tiene ${r.member.points}${ready.length ? ` · ¡ya puede canjear ${ready[0].name}!` : ''}`, r.member);
    });
  }

  /* ── Tarjeta en PNG (tamaño tarjeta de crédito a 300 ppp) para imprimir ── */
  async function cardPng(m) {
    const c = Y.S.d.club, p = Y.d.program, W = 1012, H = 638;
    const cv = document.createElement('canvas'); cv.width = W; cv.height = H;
    const x = cv.getContext('2d'), bg = c.color_bg, acc = c.color_accent, fg = ink(bg);
    if (document.fonts) await document.fonts.ready;
    rr(x, 0, 0, W, H, 40); x.fillStyle = bg; x.fill(); x.save(); x.clip();
    x.globalAlpha = .25; x.strokeStyle = acc; x.lineWidth = 60; x.beginPath(); x.arc(W - 40, 30, 200, 0, Math.PI * 2); x.stroke(); x.globalAlpha = 1;
    drawLogo(x, Y.S.logo, c.name, 110, 110, 58, bg, acc);
    x.fillStyle = fg; x.textAlign = 'left'; x.textBaseline = 'alphabetic';
    x.font = fitText(x, c.name, 420, 44); x.fillText(c.name, 190, 104);
    x.font = '600 26px Inter, sans-serif'; x.globalAlpha = .85; x.fillText(p.name, 190, 142); x.globalAlpha = 1;
    x.font = '700 20px Inter, sans-serif'; x.globalAlpha = .7; x.fillText('SOCIO', 60, 420); x.globalAlpha = 1;
    x.font = fitText(x, m.name, 520, 52); x.fillText(m.name, 60, 478);
    x.font = '700 26px ui-monospace, Menlo, monospace'; x.globalAlpha = .85; x.fillText(m.code.replace(/(.{5})/, '$1 '), 60, 540); x.globalAlpha = 1;
    rr(x, 640, 230, 320, 320, 28); x.fillStyle = '#fff'; x.fill();
    const q = await qrImg(m.url); x.imageSmoothingEnabled = false; x.drawImage(q, 655, 245, 290, 290);
    x.restore();
    download(cv.toDataURL('image/png'), `tarjeta-${slugName(m.name) || m.code}.png`);
  }

  /* ── Ajustes del programa ── */
  function settings(ctx) {
    const p = JSON.parse(JSON.stringify(Y.d.program));
    const md = modal(`<h2>Ajustes de la tarjeta</h2>
      <form id="sf" class="stack" style="gap:12px">
        <label class="check"><input type="checkbox" name="enabled" ${p.enabled ? 'checked' : ''}> Tarjeta activa</label>
        <label>Nombre de la tarjeta<input name="name" maxlength="80" value="${esc(p.name)}" placeholder="Tarjeta de socio, Club 10…"></label>
        <div class="fields">
          <label>Se acumulan<select name="unit">${['sellos', 'puntos', 'visitas'].map(u => `<option ${p.unit === u ? 'selected' : ''}>${u}</option>`).join('')}</select></label>
          <label>Por cada visita<input name="per_visit" type="number" min="1" max="1000" value="${p.per_visit}"></label>
        </div>
        <label>Avisar si se vuelve a escanear antes de<select name="min_minutes">${[[0, 'No avisar'], [30, '30 minutos'], [60, '1 hora'], [180, '3 horas'], [720, '12 horas'], [1440, '24 horas']].map(([v, t]) => `<option value="${v}" ${p.min_minutes === v ? 'selected' : ''}>${t}</option>`).join('')}</select></label>
        <div><b class="small">Premios</b><p class="small muted" style="margin:2px 0 8px">Con un solo premio de hasta 20, el cliente ve una tarjeta de sellos.</p><div id="rwList"></div>
          <button type="button" class="btn small" id="rwAdd">+ Añadir premio</button></div>
        <label>Condiciones <span class="muted">(las ve el cliente)</span><textarea name="terms" rows="3" maxlength="600" placeholder="Ej.: 1 sello por partido reservado y pagado. El partido gratis es de 90 min en horario valle.">${esc(p.terms)}</textarea></label>
        <div class="row end"><button type="button" class="btn" data-close>Cancelar</button><button class="btn primary">Guardar</button></div>
      </form>`);
    const list = md.el.querySelector('#rwList');
    const draw = () => {
      list.innerHTML = p.rewards.map((r, i) => `<div class="rw-row" data-i="${i}"><input data-k="name" value="${esc(r.name)}" placeholder="Partido gratis" maxlength="120" aria-label="Premio">
        <input data-k="cost" type="number" min="1" value="${r.cost}" aria-label="Cuesta"><label class="check small"><input type="checkbox" data-k="active" ${r.active ? 'checked' : ''}>Activo</label><button type="button" class="icon-btn" data-del aria-label="Quitar premio">×</button></div>`).join('');
    };
    draw();
    list.oninput = e => { const r = e.target.closest('.rw-row'), k = e.target.dataset.k; if (!r || !k) return; p.rewards[r.dataset.i][k] = e.target.type === 'checkbox' ? e.target.checked : k === 'cost' ? +e.target.value : e.target.value; };
    list.onclick = e => { if (!e.target.closest('[data-del]')) return; p.rewards.splice(e.target.closest('.rw-row').dataset.i, 1); draw(); };
    md.el.querySelector('#rwAdd').onclick = () => { p.rewards.push({ id: 0, name: '', cost: 20, active: true }); draw(); list.querySelector('.rw-row:last-child input')?.focus(); };
    md.el.querySelector('#sf').onsubmit = e => {
      e.preventDefault();
      busy(e.submitter, async () => {
        const f = e.target;
        const r = await api('loyalty_program_save', { body: { enabled: f.enabled.checked, name: f.name.value, unit: f.unit.value, per_visit: +f.per_visit.value, min_minutes: +f.min_minutes.value, terms: f.terms.value, rewards: p.rewards } });
        Y.d.program = r.program; md.close(); toast('Ajustes guardados'); socios(ctx);
      });
    };
  }

  /* ── Escáner de QR con la cámara ── */
  let jsqrLoading = null;
  const loadJsQR = () => window.jsQR ? Promise.resolve() : (jsqrLoading ||= new Promise((res, rej) => { const s = document.createElement('script'); s.src = '/assets/js/jsqr.js'; s.onload = res; s.onerror = () => rej(new Error('No se pudo cargar el lector de QR')); document.head.append(s); }));

  async function scanner() {
    const md = modal(`<h2>Escanear tarjeta</h2>
      <div class="scan"><video id="scV" playsinline muted></video><div class="scan-frame"></div><p id="scMsg" class="small">Abriendo la cámara…</p></div>
      <form id="scF" class="row" style="margin-top:12px"><input id="scCode" placeholder="O escribe el código (10 letras)" maxlength="12" autocomplete="off" style="flex:1;text-transform:uppercase" aria-label="Código de la tarjeta"><button class="btn">Buscar</button></form>
      <div class="row end" style="margin-top:12px"><button class="btn" data-close>Cerrar</button></div>`);
    md.el.querySelector('.card').classList.add('wide');
    const v = md.el.querySelector('#scV'), msg = md.el.querySelector('#scMsg');
    let stream = null, stop = false, busyFind = false;
    const end = () => { stop = true; stream?.getTracks().forEach(t => t.stop()); };
    new MutationObserver((_, o) => { if (!document.body.contains(md.el)) { end(); o.disconnect(); } }).observe(document.body, { childList: true });
    const found = async text => {
      if (busyFind) return; busyFind = true;
      try { const r = await api('loyalty_find', { query: { code: text } }); end(); md.close(); if (navigator.vibrate) navigator.vibrate(60); openMember(r.member.id); }
      catch (e) { toast(e.message, true); setTimeout(() => { busyFind = false; }, 1500); }
    };
    md.el.querySelector('#scF').onsubmit = e => { e.preventDefault(); const c = md.el.querySelector('#scCode').value.trim(); if (c) found(c); };
    if (!navigator.mediaDevices?.getUserMedia) { msg.textContent = 'Este navegador no deja usar la cámara aquí. Escribe el código o escanea con la cámara del móvil.'; return; }
    try {
      stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment', width: { ideal: 1280 } }, audio: false });
      if (stop) return end();
      v.srcObject = stream; await v.play();
    } catch (e) { msg.textContent = 'No se pudo abrir la cámara. Da permiso a la cámara en el navegador o escribe el código.'; return; }
    msg.textContent = 'Apunta al QR de la tarjeta';
    let detector = null;
    if ('BarcodeDetector' in window) { try { if ((await BarcodeDetector.getSupportedFormats()).includes('qr_code')) detector = new BarcodeDetector({ formats: ['qr_code'] }); } catch {} }
    if (!detector) { try { await loadJsQR(); } catch (e) { msg.textContent = e.message; return; } }
    const cv = document.createElement('canvas'), cx = cv.getContext('2d', { willReadFrequently: true });
    const tick = async () => {
      if (stop) return;
      if (v.readyState >= 2 && !busyFind) {
        try {
          if (detector) { const r = await detector.detect(v); if (r[0]) found(r[0].rawValue); }
          else {
            const s = Math.min(1, 640 / v.videoWidth); cv.width = v.videoWidth * s; cv.height = v.videoHeight * s;
            cx.drawImage(v, 0, 0, cv.width, cv.height);
            const r = jsQR(cx.getImageData(0, 0, cv.width, cv.height).data, cv.width, cv.height, { inversionAttempts: 'dontInvert' });
            if (r && r.data) found(r.data);
          }
        } catch {}
      }
      setTimeout(() => requestAnimationFrame(tick), 120);
    };
    tick();
  }

  window.PPViews = { enlaces, socios };
})();
