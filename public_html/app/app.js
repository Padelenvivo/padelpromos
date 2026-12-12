/* PadelPromos · panel del club */
{
  const { api, me, esc, toast, copy, ago, busy, I, loginScreen, logout, asClub } = PP;
  const $ = s => document.querySelector(s);
  const S = {
    d: null, view: 'hoy', date: null, gaps: [], live: false, sync: null, syncErr: '', selected: new Map(),
    story: { style: 'pista', day: 'hoy', slots: [], cta: '' }, logo: null,
    tone: 'cercano', pack: null, packs: [],
  };
  const PIECES = { instagram: 'Post Instagram', whatsapp: 'WhatsApp', story: 'Story de apertura', ultimas_plazas: 'Últimas plazas', cuadros: 'Cuadros publicados', campeones: 'Campeones', reel: 'Guion de reel', agradecimiento: 'Agradecimiento' };
  const TONES = ['cercano', 'profesional', 'deportivo', 'urgente', 'premium', 'juvenil'];
  const KINDS = ['Cubierta', 'Descubierta', 'Panorámica', 'Individual', ''];
  const cap = s => s ? s[0].toUpperCase() + s.slice(1) : '';

  async function start() {
    try {
      const m = await me();
      if (!m.club && !(m.admin && asClub)) await loginScreen('club', 'Panel de tu club');
      S.d = await api('club');
    } catch (e) {
      if (e.status === 401) { await loginScreen('club', 'Panel de tu club'); S.d = await api('club'); }
      else { document.body.innerHTML = `<p class="empty"><b>No se pudo abrir el panel</b>${esc(e.message)}</p>`; return; }
    }
    S.date = S.d.days[0].date;
    S.story.cta = S.d.club.url_booking ? 'Reserva ya en la app o llámanos' : 'Llámanos para reservar';
    loadLogo();
    shell();
    window.addEventListener('hashchange', route);
    route();
  }

  function loadLogo() {
    S.logo = null;
    if (!S.d.club.logo) return;
    const img = new Image();
    img.onload = () => { S.logo = img; if (S.view === 'story') drawStory(); };
    img.src = S.d.club.logo;
  }

  const NAV = [['hoy', 'Pistas libres', 'hoy'], ['story', 'Story', 'story'], ['torneos', 'Torneos', 'trofeo'], ['club', 'Mi club', 'club']];

  function shell() {
    const c = S.d.club;
    document.body.className = '';
    document.body.innerHTML = `
      <div class="mtop"><img src="/assets/img/logo-white.svg" alt="PadelPromos"><button class="btn ghost small" id="out2">Salir</button></div>
      <div class="shell">
        <aside class="side">
          <img src="/assets/img/logo-white.svg" alt="PadelPromos" class="logo">
          ${NAV.map(([k, t, i]) => `<a class="nav" href="#${k}" data-v="${k}">${I[i]}<span>${t}</span></a>`).join('')}
          <div class="who"><b>${esc(c.name)}</b>${esc(S.d.plan)}${asClub ? ' · vista de administrador' : ''}<button class="btn ghost small" id="out">${asClub ? 'Volver al admin' : 'Cerrar sesión'}</button></div>
        </aside>
        <main class="main" id="main"></main>
      </div>
      <nav class="tabbar">${NAV.map(([k, t, i]) => `<a href="#${k}" data-v="${k}">${I[i]}<span>${t}</span></a>`).join('')}</nav>`;
    const out = () => asClub ? (location.href = '/admin/#clubs') : logout();
    $('#out').onclick = out; $('#out2').onclick = out;
  }

  function route() {
    const v = location.hash.slice(1);
    S.view = NAV.some(n => n[0] === v) ? v : 'hoy';
    document.querySelectorAll('[data-v]').forEach(a => a.classList.toggle('on', a.dataset.v === S.view));
    ({ hoy: viewHoy, story: viewStory, torneos: viewTorneos, club: viewClub })[S.view]();
    window.scrollTo(0, 0);
  }

  /* ───────── Pistas libres ───────── */
  function viewHoy() {
    const c = S.d.club;
    $('#main').innerHTML = `
      <div class="top"><div><h1>Pistas libres</h1><p class="muted">Marca los huecos que quieras anunciar y crea la story.</p></div>
        ${c.playtomic ? '<button class="btn" id="syncBtn">Leer Playtomic ahora</button>' : ''}</div>
      <div class="card">
        <div class="days" id="days">${S.d.days.map(d => `<button data-d="${d.date}" class="${d.date === S.date ? 'on' : ''}">${esc(cap(d.name))}<b>${d.day}</b></button>`).join('')}</div>
        <div class="status" id="status"></div>
        <div id="gaps"></div>
      </div>
      <div class="row end" style="margin-top:16px"><span class="muted" id="selInfo"></span><button class="btn primary" id="toStory">Crear story</button></div>`;
    $('#days').onclick = e => { const b = e.target.closest('button'); if (!b) return; S.date = b.dataset.d; S.selected.clear(); viewHoy(); };
    $('#syncBtn') && ($('#syncBtn').onclick = e => busy(e.target, async () => {
      const r = await api('sync_now', { body: {} });
      if (r.result && !r.result.ok) toast(r.result.error, true); else toast('Playtomic leído');
      await loadGaps(true);
    }));
    $('#toStory').onclick = () => {
      const day = S.d.days.find(d => d.date === S.date);
      S.story.day = day.name === 'hoy' || day.name === 'mañana' ? `${day.name}, ${day.weekday}` : `${day.weekday} ${day.day}`;
      if (S.selected.size) S.story.slots = [...S.selected.values()].sort((a, b) => a.time.localeCompare(b.time)).map(g => ({ ...g }));
      location.hash = 'story';
    };
    if (!c.playtomic) {
      $('#status').innerHTML = '';
      $('#gaps').innerHTML = `<div class="empty"><b>Conecta tu Playtomic y verás aquí los huecos de cada día</b>
        Lo configuras en un par de minutos en «Mi club». Mientras tanto, puedes crear la story marcando los huecos a mano.
        <div class="row" style="justify-content:center;margin-top:14px"><a class="btn primary" href="#club">Conectar Playtomic</a><a class="btn" href="#story">Crear story a mano</a></div></div>`;
      $('#toStory').hidden = true;
      return;
    }
    loadGaps();
  }

  async function loadGaps(fresh) {
    $('#gaps').innerHTML = '<p class="empty">Buscando huecos…</p>';
    try {
      const r = await api('slots', { query: { date: S.date, ...(fresh ? { t: Date.now() } : {}) } });
      Object.assign(S, { gaps: r.gaps, live: r.live, sync: r.last_sync_at, syncErr: r.last_sync_error });
    } catch (e) { $('#gaps').innerHTML = `<p class="note err">${esc(e.message)}</p>`; return; }
    $('#status').innerHTML = S.syncErr
      ? `<span class="tag err">Error al leer Playtomic</span><span class="small">${esc(S.syncErr)}</span>`
      : `<span class="live"><span class="dot"></span>Playtomic leído ${esc(ago(S.sync))}</span><span class="small muted">Se actualiza solo cada 10 minutos</span>`;
    if (!S.gaps.length) {
      $('#gaps').innerHTML = `<div class="empty"><b>No quedan huecos libres este día</b>Con el horario de tu club y partidos de ${S.d.club.slot_minutes} min. ¡Buena señal!</div>`;
    } else {
      $('#gaps').innerHTML = `<div class="gaps">${S.gaps.map((g, i) => {
        const k = `${g.court_id}-${g.from}`;
        return `<button class="gap ${S.selected.has(k) ? 'on' : ''}" data-i="${i}" aria-pressed="${S.selected.has(k)}"><span class="t">${esc(g.from)}</span><span class="c">${esc(g.court)}</span><span class="k">${esc(cap(g.kind))} · libre hasta ${esc(g.to)}</span></button>`;
      }).join('')}</div>`;
      $('#gaps').onclick = e => {
        const b = e.target.closest('.gap'); if (!b) return;
        const g = S.gaps[b.dataset.i], k = `${g.court_id}-${g.from}`;
        S.selected.has(k) ? S.selected.delete(k) : S.selected.set(k, { time: g.from, court: g.court, kind: cap(g.kind) });
        b.classList.toggle('on', S.selected.has(k)); b.setAttribute('aria-pressed', S.selected.has(k)); selInfo();
      };
    }
    selInfo();
  }
  function selInfo() { const n = S.selected.size; $('#selInfo').textContent = n ? `${n} ${n === 1 ? 'hueco elegido' : 'huecos elegidos'}` : 'Sin huecos elegidos: podrás añadirlos a mano'; }

  /* ───────── Story ───────── */
  function viewStory() {
    if (!S.story.slots.length) S.story.slots = [{ time: '19:30', court: 'Pista 1', kind: 'Cubierta' }];
    $('#main').innerHTML = `
      <div class="top"><div><h1>Story de pistas libres</h1><p class="muted">1080×1920 con tu logo y tus colores, lista para Instagram y WhatsApp.</p></div></div>
      <div class="story-wrap">
        <div class="stack">
          <div class="card">
            <h3>Estilo</h3>
            <div class="seg" id="style">${[['pista', 'Pista'], ['marcador', 'Marcador'], ['flash', 'Última hora']].map(([v, t]) => `<button data-v="${v}" class="${S.story.style === v ? 'on' : ''}">${t}</button>`).join('')}</div>
            <div class="fields" style="margin-top:16px">
              <label>Día que aparece<input id="sDay" value="${esc(S.story.day)}" maxlength="24"></label>
              <label>Texto final<input id="sCta" value="${esc(S.story.cta)}" maxlength="44"></label>
            </div>
          </div>
          <div class="card">
            <div class="row" style="justify-content:space-between;margin-bottom:10px"><h3 style="margin:0">Huecos</h3><a href="#hoy" class="small">Elegir de Playtomic</a></div>
            <div id="slotRows"></div>
            <button class="btn small" id="addSlot">+ Añadir hueco</button>
            <p class="small muted" style="margin:10px 0 0">Caben hasta 6. El primero sale más grande en el estilo «Última hora».</p>
          </div>
          <div class="card">
            <div class="row"><button class="btn primary" id="dl">Descargar imagen</button><button class="btn" id="share">Compartir</button><button class="btn" id="wa">Copiar texto para WhatsApp</button></div>
          </div>
        </div>
        <div class="preview"><canvas id="cv" width="1080" height="1920" aria-label="Vista previa de la story"></canvas></div>
      </div>`;
    renderSlotRows();
    $('#style').onclick = e => { const b = e.target.closest('button'); if (!b) return; S.story.style = b.dataset.v; $('#style').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); drawStory(); };
    $('#sDay').oninput = e => { S.story.day = e.target.value; drawStory(); };
    $('#sCta').oninput = e => { S.story.cta = e.target.value; drawStory(); };
    $('#addSlot').onclick = () => { if (S.story.slots.length >= 6) return toast('Caben 6 huecos como máximo', true); S.story.slots.push({ time: '20:00', court: 'Pista 1', kind: 'Cubierta' }); renderSlotRows(); drawStory(); };
    $('#dl').onclick = () => $('#cv').toBlob(b => {
      const a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = `pistas-libres-${S.d.club.slug}.png`; a.click(); setTimeout(() => URL.revokeObjectURL(a.href), 2000);
    }, 'image/png');
    $('#share').onclick = () => $('#cv').toBlob(async b => {
      const file = new File([b], 'pistas-libres.png', { type: 'image/png' });
      if (navigator.canShare && navigator.canShare({ files: [file] })) {
        try { await navigator.share({ files: [file], title: 'Pistas libres' }); } catch { /* cancelado */ }
      } else toast('Tu navegador no permite compartir imágenes: usa «Descargar imagen»', true);
    }, 'image/png');
    $('#wa').onclick = () => {
      const c = S.d.club;
      const lines = S.story.slots.map(s => `• ${s.time} · ${s.court}${s.kind ? ' (' + s.kind.toLowerCase() + ')' : ''}`);
      copy(`🎾 Pistas libres ${S.story.day} en ${c.name}:\n${lines.join('\n')}\n\n${c.url_booking ? 'Reserva aquí 👉 ' + c.url_booking : ''}${c.phone ? '\n☎ ' + c.phone : ''}`.trim());
    };
    PPStory.ready.then(drawStory);
  }

  function renderSlotRows() {
    $('#slotRows').innerHTML = S.story.slots.map((s, i) => `<div class="slot-row" data-i="${i}">
      <input value="${esc(s.time)}" data-k="time" aria-label="Hora" inputmode="numeric" maxlength="5" placeholder="19:30">
      <input value="${esc(s.court)}" data-k="court" maxlength="20" aria-label="Pista">
      <select data-k="kind" class="kind" aria-label="Tipo">${KINDS.map(k => `<option ${k === s.kind ? 'selected' : ''} value="${k}">${k || 'Sin tipo'}</option>`).join('')}</select>
      <button class="icon-btn" data-del aria-label="Quitar hueco">×</button></div>`).join('');
    $('#slotRows').oninput = e => { const r = e.target.closest('.slot-row'); if (!r || !e.target.dataset.k) return; S.story.slots[r.dataset.i][e.target.dataset.k] = e.target.value; drawStory(); };
    $('#slotRows').onclick = e => { if (!e.target.closest('[data-del]')) return; S.story.slots.splice(e.target.closest('.slot-row').dataset.i, 1); renderSlotRows(); drawStory(); };
  }

  function drawStory() {
    const cv = $('#cv'); if (!cv) return;
    const c = S.d.club;
    PPStory.draw(cv, { club: c.name, phone: c.phone, bg: c.color_bg, accent: c.color_accent, logo: S.logo, style: S.story.style, day: S.story.day, cta: S.story.cta, slots: S.story.slots });
  }

  /* ───────── Torneos ───────── */
  const F = ['nombre', 'fechas', 'precio', 'categorias', 'premios', 'patrocinadores', 'enlace', 'extra'];
  const FL = { nombre: 'Nombre del torneo', fechas: 'Fechas', categorias: 'Categorías', precio: 'Precio', premios: 'Premios', patrocinadores: 'Patrocinadores', enlace: 'Enlace de inscripción', extra: 'Más información' };
  let draft = {};

  function viewTorneos() {
    const lim = S.d.packs_limit;
    $('#main').innerHTML = `
      <div class="top"><div><h1>Pack de torneo</h1><p class="muted">Sube el cartel o escribe los datos: la IA redacta todo el contenido.</p></div>
        <span class="tag blue">${lim === null ? 'Packs ilimitados' : `${S.d.packs_used} de ${lim} packs este mes`}</span></div>
      ${S.d.ai ? '' : '<p class="note warn">La IA todavía no está activada en el servidor. Avisa al equipo de PadelPromos.</p>'}
      <div class="grid2">
        <div class="stack">
          <div class="card">
            <label class="drop" id="drop" tabindex="0"><b>Leer el cartel con IA</b><span class="small">Arrastra o elige la imagen o el PDF del cartel</span>
              <input type="file" id="poster" accept="image/png,image/jpeg,image/webp,application/pdf" hidden></label>
            <div class="fields" style="margin-top:16px">
              ${F.map(k => `<label class="${['nombre', 'categorias', 'premios', 'patrocinadores', 'enlace', 'extra'].includes(k) ? 'full' : ''}">${FL[k]}${k === 'extra' || k === 'premios' ? `<textarea id="t_${k}" rows="2">${esc(draft[k] || '')}</textarea>` : `<input id="t_${k}" value="${esc(draft[k] || '')}" ${k === 'enlace' ? 'type="url" placeholder="https://"' : ''}>`}</label>`).join('')}
            </div>
            <h3 style="margin-top:18px">Tono</h3>
            <div class="tones" id="tones">${TONES.map(t => `<button data-t="${t}" class="${S.tone === t ? 'on' : ''}">${cap(t)}</button>`).join('')}</div>
            <h3 style="margin-top:18px">Contenidos</h3>
            <div class="pieces" id="pieces">${Object.entries(PIECES).map(([k, t]) => `<label><input type="checkbox" value="${k}" checked>${t}</label>`).join('')}</div>
            <button class="btn primary" id="gen" style="margin-top:18px;width:100%">Generar pack</button>
          </div>
          <div class="card" id="qrCard" hidden><h3>QR de inscripción</h3><div id="qr" style="background:#fff;padding:12px;display:inline-block;border-radius:12px"></div><div class="row" style="margin-top:10px"><button class="btn small" id="qrDl">Descargar QR</button></div></div>
        </div>
        <div class="stack">
          <div id="out"></div>
          <div class="card history"><h3>Packs anteriores</h3><div id="hist"><p class="muted small">Cargando…</p></div></div>
        </div>
      </div>`;
    F.forEach(k => $('#t_' + k).addEventListener('input', e => { draft[k] = e.target.value; if (k === 'enlace') qr(); }));
    $('#tones').onclick = e => { const b = e.target.closest('button'); if (!b) return; S.tone = b.dataset.t; $('#tones').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); };
    const drop = $('#drop');
    drop.onkeydown = e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); $('#poster').click(); } };
    drop.ondragover = e => { e.preventDefault(); drop.classList.add('over'); };
    drop.ondragleave = () => drop.classList.remove('over');
    drop.ondrop = e => { e.preventDefault(); drop.classList.remove('over'); if (e.dataTransfer.files[0]) readPoster(e.dataTransfer.files[0]); };
    $('#poster').onchange = e => e.target.files[0] && readPoster(e.target.files[0]);
    $('#gen').onclick = e => busy(e.target, generate);
    $('#qrDl') && ($('#qrDl').onclick = () => { const src = $('#qr img')?.src; if (!src) return; const a = document.createElement('a'); a.href = src; a.download = 'qr-inscripcion.png'; a.click(); });
    if (S.pack) renderPack(S.pack);
    else $('#out').innerHTML = '<div class="card empty"><b>Aquí aparecerá tu pack</b>Rellena los datos y pulsa «Generar pack». Cada texto se puede editar y copiar.</div>';
    qr();
    loadHistory();
  }

  async function readPoster(file) {
    if (file.size > 8 * 1024 * 1024) return toast('El cartel no puede pasar de 8 MB', true);
    const drop = $('#drop'), old = drop.innerHTML;
    drop.querySelector('b').textContent = 'Leyendo el cartel…';
    const fd = new FormData(); fd.append('cartel', file);
    try {
      const r = await api('poster_read', { form: fd });
      F.forEach(k => { if (r.fields[k]) { draft[k] = r.fields[k]; $('#t_' + k).value = r.fields[k]; } });
      qr(); toast('Datos del cartel leídos: revísalos antes de generar');
    } catch (e) { toast(e.message, true); }
    finally { drop.innerHTML = old; $('#poster').onchange = e => e.target.files[0] && readPoster(e.target.files[0]); }
  }

  async function generate() {
    F.forEach(k => draft[k] = $('#t_' + k).value.trim());
    if (!draft.nombre || !draft.fechas) throw new Error('Pon al menos el nombre del torneo y las fechas');
    const piezas = [...document.querySelectorAll('#pieces input:checked')].map(i => i.value);
    if (!piezas.length) throw new Error('Elige al menos un contenido');
    $('#out').innerHTML = '<div class="card empty"><b>Escribiendo tu pack…</b>Suele tardar entre 20 y 60 segundos.</div>';
    try {
      const r = await api('pack_generate', { body: { ...draft, tono: S.tone, piezas } });
      S.pack = r.pack; S.d.packs_used++;
      renderPack(r.pack); loadHistory();
      $('#out').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (e) { $('#out').innerHTML = ''; throw e; }
  }

  function renderPack(p) {
    $('#out').innerHTML = `<div class="card"><div class="row" style="justify-content:space-between;margin-bottom:12px"><h2 style="margin:0">Tu pack</h2><button class="btn small" id="copyAll">Copiar todo</button></div>
      <div class="stack">${Object.keys(PIECES).filter(k => p[k]).map(k => `<div class="out-item"><header><b>${PIECES[k]}</b><button class="btn small" data-copy="${k}">Copiar</button></header><textarea id="o_${k}" aria-label="${PIECES[k]}">${esc(p[k])}</textarea></div>`).join('')}</div></div>`;
    $('#out').onclick = e => {
      const b = e.target.closest('[data-copy]'); if (b) copy($('#o_' + b.dataset.copy).value);
      if (e.target.id === 'copyAll') copy(Object.keys(PIECES).filter(k => p[k]).map(k => `— ${PIECES[k]} —\n${$('#o_' + k).value}`).join('\n\n'));
    };
  }

  async function loadHistory() {
    try {
      const r = await api('packs'); S.packs = r.packs;
      $('#hist').innerHTML = r.packs.length ? r.packs.map((p, i) => `<button data-i="${i}"><span>${esc(p.title)}</span><span class="muted small">${esc(PP.dateEs(p.created_at))}</span></button>`).join('') : '<p class="muted small">Aún no has generado ningún pack.</p>';
      $('#hist').onclick = e => {
        const b = e.target.closest('button'); if (!b) return;
        const p = S.packs[b.dataset.i]; S.pack = p.pack;
        draft = { ...p.input }; F.forEach(k => $('#t_' + k).value = draft[k] || '');
        if (p.input.tono) S.tone = p.input.tono;
        renderPack(p.pack); qr();
      };
    } catch (e) { $('#hist').innerHTML = `<p class="note err">${esc(e.message)}</p>`; }
  }

  function qr() {
    const url = (draft.enlace || '').trim(), card = $('#qrCard');
    if (!card) return;
    card.hidden = !/^https?:\/\/\S+\.\S+/.test(url) || !window.qrcode;
    if (card.hidden) return;
    const q = qrcode(0, 'M'); q.addData(url); q.make();
    $('#qr').innerHTML = `<img src="${q.createDataURL(8, 2)}" alt="QR de inscripción" width="200" height="200">`;
  }

  /* ───────── Mi club ───────── */
  function viewClub() {
    const c = S.d.club;
    const pub = `${location.origin}/c/${c.slug}`;
    $('#main').innerHTML = `
      <div class="top"><div><h1>Mi club</h1><p class="muted">Tus datos, tu marca y la conexión con Playtomic.</p></div></div>
      <div class="grid2">
        <div class="stack">
          <form class="card" id="fClub">
            <h2>Datos y marca</h2>
            <div class="logo-box" style="margin-bottom:14px"><div class="lg" id="lgPrev" style="${c.logo ? `background-image:url('${esc(c.logo)}')` : ''}">${c.logo ? '' : esc(c.name.slice(0, 2).toUpperCase())}</div>
              <label class="btn small">Subir logo<input type="file" id="logoIn" accept="image/png,image/jpeg,image/webp" hidden></label><span class="small muted">PNG con fondo transparente, cuadrado</span></div>
            <div class="fields">
              <label class="full">Nombre del club<input name="name" value="${esc(c.name)}" required maxlength="160"></label>
              <label>Ciudad<input name="city" value="${esc(c.city)}"></label>
              <label>Teléfono de reservas<input name="phone" value="${esc(c.phone)}" type="tel"></label>
              <label>Color principal<input name="color_bg" type="color" value="${esc(c.color_bg)}"></label>
              <label>Color de acento<input name="color_accent" type="color" value="${esc(c.color_accent)}"></label>
              <label>Abre a las<input name="open_time" type="time" value="${esc(c.open_time)}"></label>
              <label>Cierra a las<input name="close_time" type="time" value="${esc(c.close_time)}"></label>
              <label class="full">Duración de los partidos<select name="slot_minutes">${[60, 90, 120].map(m => `<option value="${m}" ${+c.slot_minutes === m ? 'selected' : ''}>${m} minutos</option>`).join('')}</select></label>
            </div>
            <div class="sep"></div>
            <h2>Página del club</h2>
            <label class="check"><input type="checkbox" name="public_page" ${c.public_page ? 'checked' : ''}> Página pública activa</label>
            <p class="small" style="margin:8px 0 14px"><a href="${esc(pub)}" target="_blank" rel="noopener">${esc(pub)}</a></p>
            <div class="fields">
              ${[['url_booking', 'Reservar pista (Playtomic, web…)'], ['url_whatsapp', 'Grupo de WhatsApp'], ['url_instagram', 'Instagram'], ['url_maps', 'Google Maps'], ['url_web', 'Web del club'], ['url_tournaments', 'Torneos (Sportelia…)']]
                .map(([k, t]) => `<label class="full">${t}<input name="${k}" value="${esc(c[k])}" type="url" placeholder="https://"></label>`).join('')}
            </div>
            <button class="btn primary" style="margin-top:16px">Guardar cambios</button>
          </form>
          ${S.d.user.id ? `<form class="card" id="fPass"><h2>Contraseña</h2><div class="fields">
            <label>Actual<input type="password" name="current" autocomplete="current-password" required></label>
            <label>Nueva (mín. 8)<input type="password" name="new" autocomplete="new-password" minlength="8" required></label></div>
            <button class="btn" style="margin-top:14px">Cambiar contraseña</button></form>` : ''}
        </div>
        <div class="stack">
          <form class="card" id="fPt">
            <div class="row" style="justify-content:space-between"><h2 style="margin:0">Playtomic</h2>${ptTag(c)}</div>
            <p class="small muted" style="margin-top:10px">Solo lectura: consultamos qué pistas están reservadas, nunca cambiamos nada.
              En <b>Playtomic Manager → Settings → Developer tools</b> crea unas credenciales y copia aquí estos tres datos.</p>
            <div class="fields">
              <label class="full">Tenant ID (identificador del club)<input name="pt_tenant_id" value="${esc(c.pt_tenant_id)}" autocomplete="off"></label>
              <label class="full">Client ID<input name="pt_client_id" value="${esc(c.pt_client_id)}" autocomplete="off"></label>
              <label class="full">Secreto<input name="pt_secret" type="password" autocomplete="new-password" placeholder="${c.playtomic ? 'Guardado · escribe uno nuevo solo para cambiarlo' : ''}"></label>
            </div>
            ${c.last_sync_error ? `<p class="note err" style="margin-top:12px">${esc(c.last_sync_error)}</p>` : ''}
            <div class="row" style="margin-top:14px"><button class="btn primary">Guardar y probar</button>${c.playtomic ? '<button type="button" class="btn danger" id="ptClear">Desconectar</button>' : ''}</div>
          </form>
          <div class="card">
            <h2>Pistas</h2>
            <p class="small muted">Al conectar Playtomic aparecen solas. Ponles el nombre y el tipo que quieres que salgan en las stories.</p>
            <div id="courts"></div>
            <div class="row"><button class="btn small" id="addCourt">+ Añadir pista</button><button class="btn primary small" id="saveCourts">Guardar pistas</button></div>
          </div>
        </div>
      </div>`;
    renderCourts();
    $('#fClub').onsubmit = e => { e.preventDefault(); busy(e.submitter, async () => {
      const fd = Object.fromEntries(new FormData(e.target)); fd.public_page = e.target.public_page.checked;
      const r = await api('club_save', { body: fd }); S.d.club = r.club; toast('Guardado'); viewClub();
    }); };
    $('#logoIn').onchange = e => { const f = e.target.files[0]; if (!f) return; const fd = new FormData(); fd.append('logo', f);
      busy(null, async () => { const r = await api('club_logo', { form: fd }); S.d.club.logo = r.logo; loadLogo(); toast('Logo actualizado'); viewClub(); }); };
    $('#fPt').onsubmit = e => { e.preventDefault(); busy(e.submitter, async () => {
      const r = await api('club_playtomic', { body: Object.fromEntries(new FormData(e.target)) });
      S.d.club = r.club; S.d.courts = r.courts;
      if (r.result.ok === false) toast(r.result.error, true);
      else if (!r.result.skipped) toast(`Conectado: ${r.result.bookings} reservas leídas${r.result.new_courts ? `, ${r.result.new_courts} pistas nuevas` : ''}`);
      viewClub();
    }); };
    $('#ptClear') && ($('#ptClear').onclick = e => busy(e.target, async () => {
      const r = await api('club_playtomic', { body: { pt_clear: 1 } }); S.d.club = r.club; toast('Playtomic desconectado'); viewClub();
    }));
    $('#fPass') && ($('#fPass').onsubmit = e => { e.preventDefault(); busy(e.submitter, async () => { await api('password_change', { body: Object.fromEntries(new FormData(e.target)) }); e.target.reset(); toast('Contraseña cambiada'); }); });
    $('#addCourt').onclick = () => { S.d.courts.push({ id: 0, name: `Pista ${S.d.courts.length + 1}`, kind: 'cubierta', pt_resource_id: '', active: true }); renderCourts(); };
    $('#saveCourts').onclick = e => busy(e.target, async () => { const r = await api('club_save', { body: { courts: S.d.courts } }); S.d.courts = r.courts; toast('Pistas guardadas'); renderCourts(); });
  }

  function ptTag(c) {
    if (!c.playtomic) return '<span class="tag">Sin conectar</span>';
    if (c.last_sync_error) return '<span class="tag err">Con error</span>';
    return `<span class="tag ok">Conectado · ${esc(ago(c.last_sync_at))}</span>`;
  }

  function renderCourts() {
    const k = ['cubierta', 'descubierta', 'panorámica', 'individual'];
    $('#courts').innerHTML = S.d.courts.length ? S.d.courts.map((c, i) => `<div class="court-row" data-i="${i}">
      <input data-k="name" value="${esc(c.name)}" aria-label="Nombre" maxlength="80">
      <select data-k="kind" aria-label="Tipo">${k.map(x => `<option ${x === c.kind ? 'selected' : ''} value="${x}">${cap(x)}</option>`).join('')}</select>
      <input data-k="pt_resource_id" value="${esc(c.pt_resource_id)}" placeholder="ID en Playtomic" aria-label="ID del recurso en Playtomic">
      <label class="check small"><input type="checkbox" data-k="active" ${c.active ? 'checked' : ''}>Activa</label>
      <button class="icon-btn" data-del aria-label="Quitar pista">×</button></div>`).join('') : '<p class="muted small">Todavía no hay pistas.</p>';
    $('#courts').oninput = e => { const r = e.target.closest('.court-row'); const key = e.target.dataset.k; if (!r || !key) return; S.d.courts[r.dataset.i][key] = e.target.type === 'checkbox' ? e.target.checked : e.target.value; };
    $('#courts').onclick = e => { if (!e.target.closest('[data-del]')) return; S.d.courts.splice(e.target.closest('.court-row').dataset.i, 1); renderCourts(); };
  }

  start();
}
