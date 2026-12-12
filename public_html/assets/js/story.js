/* PadelPromos · dibujo de stories 1080×1920 en canvas (web y panel) */
(function () {
  const W = 1080, H = 1920;

  function lum(hex) {
    const n = parseInt(hex.slice(1), 16);
    const c = [n >> 16, (n >> 8) & 255, n & 255].map(v => { v /= 255; return v <= .03928 ? v / 12.92 : ((v + .055) / 1.055) ** 2.4; });
    return .2126 * c[0] + .7152 * c[1] + .0722 * c[2];
  }
  function contrast(a, b) { const x = lum(a), y = lum(b); return (Math.max(x, y) + .05) / (Math.min(x, y) + .05); }
  function inkOn(bg) { return contrast(bg, '#FFFFFF') >= contrast(bg, '#0B1630') ? '#FFFFFF' : '#0B1630'; }
  function shade(hex, f) {
    const n = parseInt(hex.slice(1), 16);
    const ch = [n >> 16, (n >> 8) & 255, n & 255].map(v => Math.round(f < 0 ? v * (1 + f) : v + (255 - v) * f));
    return '#' + ch.map(v => v.toString(16).padStart(2, '0')).join('');
  }
  function initials(name) {
    return (name || 'Club').replace(/club|p[aá]del|de|del|la|el/gi, ' ').trim().split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0]).join('').toUpperCase() || 'PP';
  }
  function font(ctx, weight, size, stretch) {
    ctx.font = `${weight} ${size}px Archivo, "Arial Black", Arial, sans-serif`;
    if ('fontStretch' in ctx) ctx.fontStretch = stretch || 'normal';
  }
  function fit(ctx, text, max, weight, size, stretch) {
    let s = size;
    font(ctx, weight, s, stretch);
    while (ctx.measureText(text).width > max && s > 20) { s -= 4; font(ctx, weight, s, stretch); }
    return s;
  }
  function rr(ctx, x, y, w, h, r) { ctx.beginPath(); ctx.roundRect(x, y, w, h, r); }

  function badge(ctx, o, x, y, size, ring) {
    ctx.save();
    ctx.beginPath(); ctx.arc(x, y, size / 2, 0, Math.PI * 2); ctx.fillStyle = '#fff'; ctx.fill();
    if (ring) { ctx.lineWidth = 10; ctx.strokeStyle = ring; ctx.stroke(); }
    ctx.clip();
    if (o.logo && o.logo.complete && o.logo.naturalWidth) {
      const r = Math.min((size * .78) / o.logo.naturalWidth, (size * .78) / o.logo.naturalHeight);
      const w = o.logo.naturalWidth * r, h = o.logo.naturalHeight * r;
      ctx.drawImage(o.logo, x - w / 2, y - h / 2, w, h);
    } else {
      ctx.fillStyle = o.bg; font(ctx, 900, size * .36, 'expanded'); ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
      ctx.fillText(initials(o.club), x, y + 4);
    }
    ctx.restore();
  }

  function courtDecor(ctx, color, alpha) {
    ctx.save(); ctx.globalAlpha = alpha; ctx.strokeStyle = color; ctx.lineWidth = 8;
    ctx.beginPath();
    ctx.moveTo(250, 1180); ctx.lineTo(830, 1180); ctx.lineTo(1180, 2000); ctx.lineTo(-100, 2000); ctx.closePath();
    ctx.moveTo(190, 1330); ctx.lineTo(890, 1330);
    ctx.moveTo(540, 1330); ctx.lineTo(540, 1700);
    ctx.moveTo(80, 1590); ctx.lineTo(1000, 1590);
    ctx.stroke(); ctx.restore();
  }

  function footer(ctx, o, ink, sub) {
    ctx.textAlign = 'center'; ctx.textBaseline = 'alphabetic';
    if (o.phone) { ctx.fillStyle = ink; fit(ctx, o.phone, 900, 800, 64, 'expanded'); ctx.fillText(o.phone, W / 2, 1740); }
    ctx.fillStyle = sub; font(ctx, 600, 34, 'normal');
    ctx.fillText(o.cta || 'Reserva ya en la app o llámanos', W / 2, 1806);
    if (o.brand !== false) { ctx.globalAlpha = .55; font(ctx, 600, 26, 'normal'); ctx.fillText('padelpromos.es', W / 2, 1880); ctx.globalAlpha = 1; }
  }

  function slotsList(o) {
    const s = (o.slots || []).slice(0, 6);
    return s.length ? s : [{ time: '—', court: 'Sin huecos marcados', kind: '' }];
  }

  const styles = {
    pista(ctx, o) {
      const ink = inkOn(o.bg), acc = contrast(o.accent, o.bg) >= 2.2 ? o.accent : ink;
      const g = ctx.createLinearGradient(0, 0, 0, H); g.addColorStop(0, shade(o.bg, .08)); g.addColorStop(1, shade(o.bg, -.28));
      ctx.fillStyle = g; ctx.fillRect(0, 0, W, H);
      courtDecor(ctx, ink, .13);
      badge(ctx, o, W / 2, 220, 200, acc);
      ctx.textAlign = 'center'; ctx.fillStyle = ink;
      fit(ctx, o.club.toUpperCase(), 900, 800, 46, 'expanded'); ctx.fillText(o.club.toUpperCase(), W / 2, 395);
      ctx.fillStyle = acc; font(ctx, 900, 150, 'expanded'); ctx.fillText('PISTAS', W / 2, 590);
      ctx.fillStyle = ink; ctx.fillText('LIBRES', W / 2, 735);
      const day = (o.day || 'hoy').toUpperCase();
      font(ctx, 800, 50, 'expanded'); const dw = ctx.measureText(day).width + 90;
      rr(ctx, (W - dw) / 2, 785, dw, 90, 45); ctx.fillStyle = acc; ctx.fill();
      ctx.fillStyle = inkOn(acc); ctx.fillText(day, W / 2, 847);
      const list = slotsList(o), rowH = list.length > 4 ? 112 : list.length > 2 ? 140 : 170, top = 935;
      list.forEach((s, i) => {
        const y = top + i * (rowH + 18);
        rr(ctx, 110, y, 860, rowH, 30); ctx.fillStyle = ink === '#FFFFFF' ? 'rgba(255,255,255,.14)' : 'rgba(11,22,48,.08)'; ctx.fill();
        ctx.textAlign = 'left'; ctx.fillStyle = acc; font(ctx, 900, rowH * .48, 'expanded'); ctx.fillText(s.time, 150, y + rowH * .67);
        const tx = Math.max(440, 150 + ctx.measureText(s.time).width + 40), big = rowH >= 140;
        ctx.fillStyle = ink; fit(ctx, s.court, 960 - tx, 700, big ? 48 : 40, 'normal'); ctx.fillText(s.court, tx, y + rowH * (s.kind ? .47 : .6));
        if (s.kind) { ctx.globalAlpha = .7; font(ctx, 500, big ? 36 : 30, 'normal'); ctx.fillText(s.kind, tx, y + rowH * .78); ctx.globalAlpha = 1; }
      });
      footer(ctx, o, ink, ink);
    },

    marcador(ctx, o) {
      const dark = shade(o.bg, -.72), ink = '#FFFFFF', acc = contrast(o.accent, dark) >= 3 ? o.accent : '#E4F53B';
      ctx.fillStyle = dark; ctx.fillRect(0, 0, W, H);
      ctx.fillStyle = o.bg; ctx.fillRect(0, 0, W, 470);
      const ink2 = inkOn(o.bg);
      badge(ctx, o, 190, 235, 210, null);
      ctx.textAlign = 'left'; ctx.fillStyle = ink2;
      fit(ctx, o.club.toUpperCase(), 640, 900, 60, 'expanded'); ctx.fillText(o.club.toUpperCase(), 330, 215);
      font(ctx, 600, 40, 'normal'); ctx.globalAlpha = .85; ctx.fillText('Pistas libres · ' + (o.day || 'hoy'), 330, 290); ctx.globalAlpha = 1;
      ctx.textAlign = 'center'; ctx.fillStyle = acc; font(ctx, 900, 64, 'expanded'); ctx.fillText('MARCADOR DE HUECOS', W / 2, 600);
      const list = slotsList(o), rowH = 150;
      list.forEach((s, i) => {
        const y = 670 + i * (rowH + 20);
        rr(ctx, 80, y, 300, rowH, 22); ctx.fillStyle = '#000'; ctx.fill();
        ctx.fillStyle = acc; font(ctx, 900, 92, 'normal'); ctx.textAlign = 'center'; ctx.fillText(s.time, 230, y + 108);
        rr(ctx, 400, y, 600, rowH, 22); ctx.fillStyle = 'rgba(255,255,255,.08)'; ctx.fill();
        ctx.textAlign = 'left'; ctx.fillStyle = ink; font(ctx, 800, 48, 'expanded'); ctx.fillText(s.court.toUpperCase(), 440, y + 70);
        if (s.kind) { ctx.globalAlpha = .65; font(ctx, 500, 34, 'normal'); ctx.fillText(s.kind, 440, y + 118); ctx.globalAlpha = 1; }
      });
      footer(ctx, o, ink, ink);
    },

    flash(ctx, o) {
      const bg = o.accent, ink = inkOn(bg), second = contrast(o.bg, bg) >= 2.2 ? o.bg : ink;
      ctx.fillStyle = bg; ctx.fillRect(0, 0, W, H);
      ctx.save(); ctx.translate(W / 2, H / 2); ctx.rotate(-.18); ctx.fillStyle = second; ctx.globalAlpha = .12;
      for (let i = -6; i < 7; i++) ctx.fillRect(-1400, i * 300, 2800, 120);
      ctx.restore();
      const list = slotsList(o), first = list[0];
      badge(ctx, o, W / 2, 210, 190, second);
      ctx.textAlign = 'center'; ctx.fillStyle = ink; font(ctx, 800, 44, 'expanded'); fit(ctx, o.club.toUpperCase(), 900, 800, 44, 'expanded');
      ctx.fillText(o.club.toUpperCase(), W / 2, 380);
      ctx.save(); ctx.translate(W / 2, 640); ctx.rotate(-.06);
      rr(ctx, -440, -120, 880, 170, 24); ctx.fillStyle = second; ctx.fill();
      ctx.fillStyle = inkOn(second); font(ctx, 900, 120, 'expanded'); ctx.fillText('¡ÚLTIMA', 0, 10); ctx.restore();
      ctx.fillStyle = ink; font(ctx, 900, 120, 'expanded'); ctx.fillText('HORA!', W / 2, 850);
      font(ctx, 700, 46, 'normal'); ctx.fillText('Pista libre ' + (o.day || 'hoy'), W / 2, 960);
      ctx.fillStyle = second; font(ctx, 900, 300, 'condensed'); ctx.fillText(first.time, W / 2, 1250);
      ctx.fillStyle = ink; font(ctx, 700, 48, 'normal'); ctx.fillText(first.court + (first.kind ? ' · ' + first.kind : ''), W / 2, 1340);
      const rest = list.slice(1, 4);
      if (rest.length) {
        font(ctx, 600, 40, 'normal'); ctx.globalAlpha = .85;
        ctx.fillText('También: ' + rest.map(s => s.time + ' ' + s.court).join(' · '), W / 2, 1440, 940);
        ctx.globalAlpha = 1;
      }
      footer(ctx, o, ink, ink);
    }
  };

  /** Dibuja la story. o = {club, phone, bg, accent, logo(Image|null), style, day, slots:[{time,court,kind}], cta, brand} */
  function draw(canvas, o) {
    canvas.width = W; canvas.height = H;
    const ctx = canvas.getContext('2d');
    o = Object.assign({ club: 'Tu club', bg: '#1652F0', accent: '#E4F53B', style: 'pista' }, o);
    (styles[o.style] || styles.pista)(ctx, o);
  }

  const ready = document.fonts ? Promise.all([
    document.fonts.load('900 100px Archivo'), document.fonts.load('800 100px Archivo'),
    document.fonts.load('700 40px Archivo'), document.fonts.load('600 40px Archivo'), document.fonts.load('500 40px Archivo')
  ]).catch(() => {}) : Promise.resolve();

  window.PPStory = { draw, ready, inkOn, contrast, W, H, styles: Object.keys(styles) };
})();
