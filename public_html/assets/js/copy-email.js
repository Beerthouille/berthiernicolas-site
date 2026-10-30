// =====================================================================
// Liens e-mail : sur ordinateur, un clic copie l'adresse et affiche un
// message, au lieu d'ouvrir la messagerie installée (Outlook...).
// Sur téléphone et tablette, le lien mailto: garde son comportement normal.
// =====================================================================
(() => {
  const desktop = window.matchMedia('(hover: hover) and (pointer: fine)');
  const MSG = {
    fr: 'Adresse e-mail copiée',
    en: 'Email address copied',
    es: 'Dirección de correo copiada'
  };

  let toast, timer;
  function show(address) {
    if (!toast) {
      toast = document.createElement('div');
      toast.setAttribute('role', 'status');
      toast.setAttribute('aria-live', 'polite');
      Object.assign(toast.style, {
        position: 'fixed', left: '50%', bottom: 'calc(env(safe-area-inset-bottom, 0px) + 1.5rem)', zIndex: 50,
        transform: 'translate(-50%, 1rem)', opacity: '0', transition: 'opacity .25s ease, transform .25s ease',
        background: 'var(--ink, #182430)', color: 'var(--bg, #EFE8D6)', borderRadius: '999px',
        padding: '.75rem 1.2rem', font: '500 .95rem/1.3 var(--body, system-ui, sans-serif)',
        boxShadow: '0 12px 30px -10px rgba(0,0,0,.45)', maxWidth: 'calc(100% - 2rem)', textAlign: 'center', pointerEvents: 'none'
      });
      document.body.append(toast);
    }
    const lang = (document.documentElement.lang || 'fr').slice(0, 2);
    const sep = MSG[lang] && lang !== 'fr' ? ': ' : ' : ';   // espace avant les deux-points seulement en français
    toast.textContent = `✓ ${MSG[lang] || MSG.fr}${sep}${address}`;
    requestAnimationFrame(() => { toast.style.opacity = '1'; toast.style.transform = 'translate(-50%, 0)'; });
    clearTimeout(timer);
    timer = setTimeout(() => { toast.style.opacity = '0'; toast.style.transform = 'translate(-50%, 1rem)'; }, 2800);
  }

  document.addEventListener('click', async (e) => {
    const link = e.target.closest('a[href^="mailto:"]');
    if (!link || !desktop.matches || !navigator.clipboard) return;   // mobile ou navigateur ancien : mailto normal
    const address = decodeURIComponent(link.getAttribute('href').slice(7).split('?')[0]);
    e.preventDefault();
    try {
      await navigator.clipboard.writeText(address);
      show(address);
    } catch (err) {
      window.location.href = link.href;                               // copie refusée : on ouvre la messagerie
    }
  });
})();
