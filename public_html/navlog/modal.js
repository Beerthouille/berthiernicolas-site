// =====================================================================
// Fenêtres modales du site (page élève et admin) : jamais alert(),
// confirm() ni prompt() du navigateur. Une seule fenêtre à la fois, les
// suivantes attendent leur tour. Fermeture : bouton, croix, clic à
// l'extérieur ou Échap (sauf fenêtre obligatoire : dismissible = false).
//   NavModal.open({ title, text | content, actions: [{ label, value, kind, onClick }], dismissible, size })
//     -> Promise de la valeur du bouton (null si fermée)
//   NavModal.confirm(text, { title, ok, cancel, danger }) -> Promise<boolean>
//   NavModal.alert(text, { title, ok }) -> Promise
// onClick(modal) : peut être async ; renvoie false pour garder la fenêtre ouverte (saisie à corriger).
// =====================================================================
'use strict';

window.NavModal = (() => {
  const queue = [];
  let current = null;
  let uid = 0;
  const reduced = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

  function paragraphs(text) {
    const frag = document.createDocumentFragment();
    for (const block of String(text).split(/\n{2,}/)) {
      const p = document.createElement('p');
      p.textContent = block;
      frag.append(p);
    }
    return frag;
  }

  function build(opts, resolve) {
    const id = `nm-title-${++uid}`;
    const overlay = document.createElement('div');
    overlay.className = 'nm-overlay';
    const dialog = document.createElement('div');
    dialog.className = `nm-dialog ${opts.size || ''}`.trim();
    dialog.setAttribute('role', opts.alert ? 'alertdialog' : 'dialog');
    dialog.setAttribute('aria-modal', 'true');
    dialog.setAttribute('aria-labelledby', id);
    overlay.append(dialog);

    const dismissible = opts.dismissible !== false;
    if (dismissible) {
      const x = document.createElement('button');
      x.type = 'button';
      x.className = 'nm-close';
      x.setAttribute('aria-label', 'Close');
      x.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
      x.addEventListener('click', () => close(null));
      dialog.append(x);
    }
    const title = document.createElement('h2');
    title.className = 'nm-title';
    title.id = id;
    title.textContent = opts.title || '';
    const body = document.createElement('div');
    body.className = 'nm-body';
    if (opts.text) body.append(paragraphs(opts.text));
    if (opts.content) body.append(opts.content);
    const actions = document.createElement('div');
    actions.className = 'nm-actions';
    dialog.append(title, body, actions);

    const modal = { el: dialog, body, close: (v) => close(v), busy(on) { for (const b of actions.querySelectorAll('button')) b.disabled = on; } };
    for (const a of opts.actions || [{ label: 'OK', value: true, kind: 'primary' }]) {
      const b = document.createElement('button');
      b.type = 'button';
      b.className = `${a.kind || 'ghost'}${a.small ? ' small' : ''}`;
      b.textContent = a.label;
      if (a.value !== undefined) b.dataset.value = String(a.value);
      b.addEventListener('click', async () => {
        if (a.onClick) {
          let keep;
          try { keep = await a.onClick(modal, b); } catch (e) { keep = false; }
          if (keep === false || a.value === undefined) return;
        }
        close(a.value === undefined ? null : a.value);
      });
      actions.append(b);
    }
    if (!actions.children.length) actions.hidden = true;

    // Clic à l'extérieur (pas un glisser commencé dans la fenêtre), Échap, Tab gardé dans la fenêtre
    let downInside = false;
    overlay.addEventListener('mousedown', (e) => { downInside = dialog.contains(e.target); });
    overlay.addEventListener('click', (e) => { if (dismissible && e.target === overlay && !downInside) close(null); });
    overlay.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && dismissible) { e.stopPropagation(); close(null); return; }
      if (e.key !== 'Tab') return;
      const f = [...dialog.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])')]
        .filter((el) => !el.disabled && el.offsetParent !== null);
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    });

    let done = false;
    function close(value) {
      if (done) return;
      done = true;
      overlay.classList.remove('nm-in');
      const finish = () => {
        overlay.remove();
        current = null;
        if (!queue.length) {
          document.documentElement.classList.remove('nm-lock');
          opts.returnFocus?.focus?.();
        }
        resolve(value);
        next();
      };
      if (reduced()) finish(); else setTimeout(finish, 180);
    }
    return { overlay, dialog, modal, focusFirst: () => {
      const target = dialog.querySelector('[autofocus], input, select, textarea') || actions.querySelector('.primary, .accent') || dialog;
      if (target === dialog) dialog.tabIndex = -1;
      target.focus({ preventScroll: true });
    } };
  }

  function next() {
    if (current || !queue.length) return;
    const { opts, resolve } = queue.shift();
    opts.returnFocus ??= document.activeElement;
    const m = build(opts, resolve);
    current = m;
    document.documentElement.classList.add('nm-lock');
    document.body.append(m.overlay);
    opts.onOpen?.(m.modal);
    requestAnimationFrame(() => { m.overlay.classList.add('nm-in'); m.focusFirst(); });
  }

  function open(opts) {
    return new Promise((resolve) => { queue.push({ opts, resolve }); next(); });
  }

  return {
    open,
    confirm(text, o = {}) {
      return open({ title: o.title || 'Are you sure?', text, alert: true, actions: [
        { label: o.cancel || 'Cancel', value: false, kind: 'ghost' },
        { label: o.ok || 'OK', value: true, kind: o.danger ? 'danger' : 'primary' },
      ] }).then((v) => v === true);
    },
    alert(text, o = {}) {
      return open({ title: o.title || '', text, alert: true, actions: [{ label: o.ok || 'OK', value: true, kind: 'primary' }] });
    },
    /** Une fenêtre est-elle ouverte (ou en attente) ? */
    busy: () => Boolean(current) || queue.length > 0,
  };
})();
