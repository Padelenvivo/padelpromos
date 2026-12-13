/* PadelPromos · iconos de los enlaces del multienlace (página del club y panel) */
(function () {
  const p = d => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${d}</svg>`;
  const ICONS = {
    reservar: p('<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M9 15l2 2 4-4"/>'),
    whatsapp: p('<path d="M3.5 20.5l1.3-4.2A8.5 8.5 0 1 1 8 19.6z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.6-2-1-1 .8a4 4 0 0 1-2.2-2.2l.8-1-1-2z"/>'),
    instagram: p('<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r=".6" fill="currentColor"/>'),
    tiktok: p('<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.5 2.6 2.4 4.5 5 4.8"/>'),
    facebook: p('<path d="M15 3h-2.5A3.5 3.5 0 0 0 9 6.5V10H6.5v3.5H9V21h3.5v-7.5H15l.5-3.5h-3V7a1 1 0 0 1 1-1H15z"/>'),
    youtube: p('<rect x="2.5" y="5.5" width="19" height="13" rx="4"/><path d="M10 9l5 3-5 3z"/>'),
    maps: p('<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>'),
    web: p('<circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18"/>'),
    torneo: p('<path d="M8 4h8v5a4 4 0 0 1-8 0V4zM8 6H4a3 3 0 0 0 4 4M16 6h4a3 3 0 0 1-4 4M12 13v4M8 21h8M9 17h6"/>'),
    tienda: p('<path d="M4 8h16l-1.2 12H5.2z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>'),
    telefono: p('<path d="M5 3h4l2 5-2.5 1.5a11 11 0 0 0 6 6L16 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 5a2 2 0 0 1 2-2z"/>'),
    email: p('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>'),
    clases: p('<circle cx="12" cy="7" r="3.5"/><path d="M5 21a7 7 0 0 1 14 0"/><path d="M17 4l3-1M18.5 8H22"/>'),
    estrella: p('<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>'),
    tarjeta: p('<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 10h19M6 15h4"/>'),
  };
  const NAMES = { auto: 'Automático', reservar: 'Reservar', whatsapp: 'WhatsApp', instagram: 'Instagram', tiktok: 'TikTok', facebook: 'Facebook', youtube: 'YouTube',
    maps: 'Mapa', web: 'Web', torneo: 'Torneo', tienda: 'Tienda', telefono: 'Teléfono', email: 'Email', clases: 'Clases', estrella: 'Destacado' };

  /** Icono según la dirección cuando el club deja «Automático». */
  function detect(url) {
    const u = String(url || '').toLowerCase();
    if (u.startsWith('tel:')) return 'telefono';
    if (u.startsWith('mailto:')) return 'email';
    const rules = [['whatsapp', /wa\.me|whatsapp\./], ['instagram', /instagram\.com|instagr\.am/], ['tiktok', /tiktok\.com/], ['facebook', /facebook\.com|fb\.me/],
      ['youtube', /youtube\.com|youtu\.be/], ['maps', /maps\.app\.goo|google\.[a-z.]+\/maps|goo\.gl\/maps|maps\.apple/],
      ['reservar', /playtomic|matchpoint|padelmanager|syltek|reservas|booking/], ['torneo', /sportelia|torneo|tournament|liga/], ['tienda', /shop|tienda|store/]];
    for (const [k, re] of rules) if (re.test(u)) return k;
    return 'web';
  }

  window.PPIcons = { ICONS, NAMES, detect, icon: (name, url) => ICONS[name && name !== 'auto' ? name : detect(url)] || ICONS.web };
})();
