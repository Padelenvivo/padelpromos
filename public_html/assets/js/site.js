/* PadelPromos · web pública */
{
  const $ = s => document.querySelector(s);
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce) document.querySelector('.court-svg')?.pauseAnimations?.();

  // Menú móvil
  const burger = $('#burger'), links = $('#links');
  burger.addEventListener('click', () => {
    const open = links.classList.toggle('open');
    burger.setAttribute('aria-expanded', open);
  });
  links.addEventListener('click', e => { if (e.target.tagName === 'A') { links.classList.remove('open'); burger.setAttribute('aria-expanded', 'false'); } });

  // Story animada del móvil de portada
  const heroVariants = [
    { style: 'pista', bg: '#1652F0', accent: '#E4F53B', day: 'hoy, viernes', slots: [{ time: '18:00', court: 'Pista 2', kind: 'Cubierta' }, { time: '19:30', court: 'Pista 4', kind: 'Panorámica' }, { time: '21:00', court: 'Pista 1', kind: 'Cubierta' }] },
    { style: 'flash', bg: '#0B1630', accent: '#E4F53B', day: 'hoy', slots: [{ time: '20:30', court: 'Pista 3', kind: 'Cubierta' }, { time: '22:00', court: 'Pista 1', kind: '' }] },
    { style: 'marcador', bg: '#0F7B4F', accent: '#F4FF7A', day: 'mañana, sábado', slots: [{ time: '09:00', court: 'Pista 1', kind: 'Descubierta' }, { time: '10:30', court: 'Pista 5', kind: 'Cubierta' }, { time: '17:00', court: 'Pista 2', kind: 'Cubierta' }, { time: '18:30', court: 'Pista 4', kind: 'Panorámica' }] },
  ];
  const heroBox = $('#heroStory');
  const heroCanvas = document.createElement('canvas');
  heroBox.append(heroCanvas);
  let hv = 0;
  const drawHero = () => {
    const v = heroVariants[hv % heroVariants.length];
    PPStory.draw(heroCanvas, { club: 'Club Pádel Ejemplo', phone: '971 000 000', ...v });
  };
  PPStory.ready.then(() => {
    drawHero();
    if (!reduce) setInterval(() => {
      heroCanvas.animate([{ opacity: 1, transform: 'scale(1)' }, { opacity: 0, transform: 'scale(.96)' }], { duration: 250, easing: 'ease-in' }).onfinish = () => {
        hv++; drawHero();
        heroCanvas.animate([{ opacity: 0, transform: 'scale(1.04)' }, { opacity: 1, transform: 'scale(1)' }], { duration: 350, easing: 'ease-out' });
      };
    }, 3800);
  });

  // Rejilla de pistas en directo (ejemplo)
  const hours = ['16', '17', '18', '19', '20', '21', '22', '23'];
  const courts = ['Pista 1', 'Pista 2', 'Pista 3', 'Pista 4', 'Pista 5', 'Pista 6'];
  const grid = $('#courtGrid');
  grid.innerHTML = '<span></span>' + hours.map(h => `<span class="h">${h}h</span>`).join('') +
    courts.map((c, i) => `<span class="c">${c.replace('Pista ', 'P')}</span>` + hours.map((h, j) => `<span class="cell${(i * 7 + j * 3) % 5 === 0 ? ' free' : ''}" title="${c} · ${h}:00"></span>`).join('')).join('');
  const cells = [...grid.querySelectorAll('.cell')];
  if (!reduce) setInterval(() => {
    const c = cells[Math.floor(Math.random() * cells.length)];
    const free = grid.querySelectorAll('.cell.free').length;
    if (c.classList.contains('free') || free < 14) c.classList.toggle('free');
  }, 1300);

  // Constructor de story
  const palettes = [['#1652F0', '#E4F53B'], ['#0F7B4F', '#F4FF7A'], ['#D7263D', '#FFFFFF'], ['#111827', '#E4F53B'], ['#6B21A8', '#F9D342'], ['#F97316', '#0B1630'], ['#0EA5E9', '#FFFFFF']];
  const slotOpts = [
    { time: '17:00', court: 'Pista 1', kind: 'Cubierta' }, { time: '18:30', court: 'Pista 3', kind: 'Descubierta' },
    { time: '19:30', court: 'Pista 4', kind: 'Panorámica' }, { time: '21:00', court: 'Pista 2', kind: 'Cubierta' }, { time: '22:30', court: 'Pista 1', kind: 'Cubierta' }
  ];
  const st = { pal: 0, style: 'pista', on: new Set([1, 2, 3]) };
  const demoCanvas = document.createElement('canvas');
  $('#demoStory').append(demoCanvas);
  $('#bColors').innerHTML = palettes.map((p, i) => `<button type="button" aria-label="Color ${i + 1}" data-i="${i}" style="background:linear-gradient(135deg,${p[0]} 55%,${p[1]} 55%)" class="${i === 0 ? 'on' : ''}"></button>`).join('');
  $('#bSlots').innerHTML = slotOpts.map((s, i) => `<button type="button" data-i="${i}" class="${st.on.has(i) ? 'on' : ''}" aria-pressed="${st.on.has(i)}">${s.time} · ${s.court.replace('Pista ', 'P')}</button>`).join('');
  const drawDemo = () => PPStory.draw(demoCanvas, {
    club: $('#bName').value.trim() || 'Tu club', phone: $('#bPhone').value.trim(), style: st.style,
    bg: palettes[st.pal][0], accent: palettes[st.pal][1], day: 'hoy',
    slots: slotOpts.filter((_, i) => st.on.has(i))
  });
  $('#bColors').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    st.pal = +b.dataset.i; $('#bColors').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); drawDemo();
  });
  $('#bStyle').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    st.style = b.dataset.v; $('#bStyle').querySelectorAll('button').forEach(x => x.classList.toggle('on', x === b)); drawDemo();
  });
  $('#bSlots').addEventListener('click', e => {
    const b = e.target.closest('button'); if (!b) return;
    const i = +b.dataset.i; st.on.has(i) ? st.on.delete(i) : st.on.add(i);
    b.classList.toggle('on', st.on.has(i)); b.setAttribute('aria-pressed', st.on.has(i)); drawDemo();
  });
  ['#bName', '#bPhone'].forEach(id => $(id).addEventListener('input', drawDemo));
  PPStory.ready.then(drawDemo);

  // Pack de torneo con efecto de escritura (ejemplo)
  const pack = {
    'Instagram': '🎾 ¡Abrimos inscripciones para el Open de Primavera!\n\n📅 14 y 15 de marzo en el club\n🏆 Categorías 2ª, 3ª y 4ª, masculina y femenina\n💶 25 € por pareja, con camiseta y avituallamiento\n\nPlazas limitadas: el enlace de inscripción está en la bio. ¿Con quién te apuntas?\n\n#padel #torneopadel #openprimavera #padellovers #padeltime #vamospadel',
    'WhatsApp': '¡Hola a todos! 👋\nYa están abiertas las inscripciones del Open de Primavera: 14 y 15 de marzo, categorías 2ª, 3ª y 4ª.\n25 € por pareja (incluye camiseta).\nApuntaos aquí 👉 enlace de inscripción\n¡Nos vemos en pista!',
    'Story': 'OPEN DE PRIMAVERA\n14-15 MARZO\nInscripciones abiertas · enlace en bio',
    'Últimas plazas': '⏳ Se acaban las plazas del Open de Primavera.\nSi todavía no tienes pareja, este es el momento: el sábado arrancamos.\nInscríbete en el enlace de la bio.',
    'Reel': 'Escena 1 · Plano cenital de la pista vacía → texto: «Este finde se llena»\nEscena 2 · Smash a cámara lenta → «Open de Primavera»\nEscena 3 · Choque de palas → «14 y 15 de marzo»\nEscena 4 · Logo del club → «Inscripciones en la bio»',
    'Campeones': '🏆 ¡Enhorabuena a [Pareja], campeones de [Categoría] del Open de Primavera!\nGracias a todas las parejas por un fin de semana de pádel increíble. ¡Nos vemos en el próximo!'
  };
  const tabs = $('#packTabs'), body = $('#packBody');
  tabs.innerHTML = Object.keys(pack).map((k, i) => `<button role="tab" class="${i ? '' : 'on'}" aria-selected="${!i}">${k}</button>`).join('');
  let timer = null, auto = null;
  const type = key => {
    clearInterval(timer);
    const text = pack[key];
    if (reduce) { body.textContent = text; return; }
    let i = 0;
    timer = setInterval(() => {
      i = Math.min(text.length, i + 3);
      body.textContent = text.slice(0, i);
      const c = document.createElement('span'); c.className = 'caret'; body.append(c);
      if (i >= text.length) clearInterval(timer);
    }, 18);
  };
  const select = btn => {
    tabs.querySelectorAll('button').forEach(b => { b.classList.toggle('on', b === btn); b.setAttribute('aria-selected', b === btn); });
    type(btn.textContent);
  };
  tabs.addEventListener('click', e => { const b = e.target.closest('button'); if (b) { clearInterval(auto); select(b); } });
  select(tabs.querySelector('button'));
  const packBox = $('.pack');
  if (!reduce) {
    let k = 0;
    const startAuto = () => { clearInterval(auto); auto = setInterval(() => { k = (k + 1) % tabs.children.length; select(tabs.children[k]); }, 7000); };
    new IntersectionObserver(([en]) => en.isIntersecting ? startAuto() : clearInterval(auto)).observe(packBox);
    packBox.addEventListener('pointerenter', () => clearInterval(auto));
  }

  // Botones de plan → mensaje en el formulario
  document.querySelectorAll('[data-plan]').forEach(b => b.addEventListener('click', () => {
    $('#lMsg').value = `Me interesa el plan ${b.dataset.plan}.`;
  }));

  // Formulario de demo
  const form = $('#leadForm'), out = $('#lOut'), send = $('#lSend');
  form.addEventListener('submit', async e => {
    e.preventDefault();
    const data = Object.fromEntries(new FormData(form));
    if (!data.name.trim() || (!data.phone.trim() && !/\S+@\S+\.\S+/.test(data.email))) {
      out.className = 'form-msg err'; out.textContent = 'Déjanos tu nombre y un teléfono o email.'; return;
    }
    send.disabled = true; out.className = 'form-msg'; out.textContent = 'Enviando…';
    try {
      const r = await fetch('api/?a=lead', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(data) });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) throw new Error(j.error || 'error');
      form.reset(); out.className = 'form-msg ok'; out.textContent = '¡Recibido! Te escribimos muy pronto para preparar tu demo.';
    } catch (err) {
      out.className = 'form-msg err';
      out.textContent = (err.message && err.message !== 'error' && err.message !== 'Failed to fetch') ? err.message : 'No se pudo enviar ahora. Escríbenos a hola@padelpromos.es';
    } finally { send.disabled = false; }
  });
}
