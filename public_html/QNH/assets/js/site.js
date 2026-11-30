// QNH Formation — page behaviour: mobile menu, home switches and live question, forms.
// Everything works without it; this only enhances.
(function () {
  'use strict';
  var html = document.documentElement;

  // ---------- Sections: their parts rise in once, staggered, as they arrive (CSS does nothing if motion is reduced) ----------
  if ('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var parts = document.querySelectorAll('main section:not(.hero) .wrap > *, main .band .tile');
    if (parts.length) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
      }, { rootMargin: '0px 0px -8% 0px' });
      parts.forEach(function (el, i) {
        el.setAttribute('data-reveal', '');
        el.style.transitionDelay = (el.classList.contains('tile') ? (i % 13) * 40 : (Array.prototype.indexOf.call(el.parentNode.children, el) % 4) * 80) + 'ms';
        io.observe(el);
      });
      html.classList.add('reveal-on');
    }
  }

  // ---------- Mobile menu ----------
  var menuBtn = document.getElementById('menuBtn');
  var menu = document.getElementById('headMenu');
  function setMenu(open) {
    if (!menu || !menuBtn) return;
    menu.classList.toggle('open', open);
    menuBtn.setAttribute('aria-expanded', String(open));
  }
  if (menuBtn) menuBtn.addEventListener('click', function () { setMenu(!menu.classList.contains('open')); });
  if (menu) menu.addEventListener('click', function (e) { if (e.target.closest('a')) setMenu(false); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && menu && menu.classList.contains('open')) { setMenu(false); menuBtn.focus(); }
  });

  // ---------- Home: subject band, one exam-style question per subject ----------
  // No question until a subject is picked; picking it again closes it. Without JS the band stays hidden (its buttons would do nothing).
  var band = document.getElementById('subjectBand');
  if (band) band.closest('section').hidden = false;
  if (band) band.addEventListener('click', function (e) {
    var tile = e.target.closest('.tile');
    if (!tile) return;
    var open = tile.getAttribute('aria-pressed') !== 'true';
    var code = open ? tile.dataset.code : '';
    band.querySelectorAll('.tile').forEach(function (t) { t.setAttribute('aria-pressed', String(open && t === tile)); });
    document.querySelectorAll('.quiz[data-code]').forEach(function (q) { q.hidden = q.dataset.code !== code; });
    if (!open) return;
    // Phone: the question opens below the band, often off screen: bring it up (smoothly unless motion is reduced)
    var form = document.getElementById('quizform-' + code);
    form.classList.remove('opening'); void form.offsetWidth; form.classList.add('opening');   // replay the opening animation (CSS)
    if (form && form.getBoundingClientRect().top > window.innerHeight - 160) {
      var y = form.getBoundingClientRect().top + window.scrollY - (parseFloat(getComputedStyle(html).scrollPaddingTop) || 0);
      if (lenis) lenis.scrollTo(y); else window.scrollTo({ top: y, behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }
  });
  document.querySelectorAll('.quiz').forEach(function (quiz) {
    var right = +quiz.dataset.answer, letters = 'ABCD';
    quiz.addEventListener('change', function (e) {
      if (quiz.classList.contains('answered') || e.target.type !== 'radio') return;
      var chosen = +e.target.value;
      quiz.classList.add('answered');
      quiz.querySelectorAll('.quiz-option').forEach(function (opt, i) {
        if (i === right) opt.classList.add('right');
        else if (i === chosen) opt.classList.add('wrong');
        opt.querySelector('input').disabled = i !== chosen;
      });
      var res = quiz.querySelector('.quiz-result'), ans = quiz.querySelector('.quiz-answer');
      res.textContent = chosen === right ? ans.dataset.right : ans.dataset.wrong.replace('{letter}', letters[right]);
      res.classList.toggle('right', chosen === right);
      quiz.querySelector('.quiz-why').open = true;   // the one motion on the page: the explanation unfolds
    });
  });

  // ---------- Phone: the bottom « book » bar waits until the hero's own button has scrolled away ----------
  var sticky = document.querySelector('.sticky-cta'), heroBtn = document.querySelector('.hero-cta .btn');
  if (sticky && heroBtn && 'IntersectionObserver' in window) {
    new IntersectionObserver(function (en) { sticky.classList.toggle('away', en[0].isIntersecting || en[0].boundingClientRect.top > 0); }).observe(heroBtn);
  }

  // ---------- Forms: confirmation if asked (admin: cancel a booking), then sent only once ----------
  // A second click while the server works (Firebase, Stripe, e-mail) would send a second request: a second code, a second booking…
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented) return;                          // another script stopped it (invalid form)
    if (f.hasAttribute('data-sending')) { e.preventDefault(); return; }
    if (f.hasAttribute('data-confirm') && !window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); return; }
    f.setAttribute('data-sending', '');
    f.setAttribute('aria-busy', 'true');
  });
  // Back button (page restored from cache): the form must work again
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) document.querySelectorAll('form[data-sending]').forEach(function (f) { f.removeAttribute('data-sending'); f.removeAttribute('aria-busy'); });
  });

  // ---------- Clean addresses: no « #section » or « ?done=… » left in the address bar ----------
  // Links to a section of this page scroll there (smoothly, below the header: CSS) without changing the address.
  // Smooth scrolling (Lenis, as on the first QNH site): the mouse wheel and section links glide. Off with reduced motion.
  var lenis = window.Lenis && !window.matchMedia('(prefers-reduced-motion: reduce)').matches ? new window.Lenis({ duration: 1.1, smoothWheel: true, autoRaf: true }) : null;
  function goTo(el, instant) {
    // Lenis takes a position: the section top, below the fixed header (CSS scroll-padding-top)
    if (lenis && !instant) lenis.scrollTo(el.getBoundingClientRect().top + window.scrollY - (parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop) || 0));
    else el.scrollIntoView(instant ? { behavior: 'instant', block: 'start' } : { block: 'start' });
    if (!el.hasAttribute('tabindex') && !/^(A|BUTTON|INPUT|SELECT|TEXTAREA)$/.test(el.tagName)) el.setAttribute('tabindex', '-1');
    el.focus({ preventScroll: true });   // keyboard and screen readers continue from the section
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest('a[href*="#"]');
    if (!a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    if (a.origin !== location.origin || a.pathname !== location.pathname || a.search !== location.search) return;
    var el = a.hash.length > 1 && document.getElementById(decodeURIComponent(a.hash.slice(1)));
    if (!el) return;
    e.preventDefault();   // the phone menu closes itself on any link (see above)
    goTo(el);
  });
  // Arriving from another page (« …/QNH/#matieres ») or after an action (« ?done=moved »): the browser has already
  // used them (scroll, message shown), then the address is cleaned without reloading.
  (function () {
    var params = new URLSearchParams(location.search);
    var hadDone = params.has('done');
    if (hadDone) { params.delete('done'); params.delete('n'); }   // « n » : nombre affiché avec le message
    if (!location.hash && !hadDone) return;
    var target = location.hash.length > 1 && document.getElementById(decodeURIComponent(location.hash.slice(1)));
    var clean = location.pathname + (params.toString() ? '?' + params : '');
    try { history.replaceState(history.state, '', clean); } catch (err) { /* old browser: address stays as is */ }
    if (target) window.addEventListener('load', function () { goTo(target, true); }, { once: true });   // after images: right position
  })();

  // ---------- Hours à la carte (packs page): live total; the server always recalculates the price ----------
  var cData = document.getElementById('customData');
  if (cData) {
    var C = JSON.parse(cData.textContent);
    var num = document.getElementById('cHours'), range = document.getElementById('cRange');
    var totalEl = document.getElementById('cTotal'), detail = document.getElementById('cDetail');
    var radio = document.querySelector('input[name="pack"][value="custom"]');
    var money = function (n) {
      return C.lang === 'en' ? '€' + n.toLocaleString('en-GB') : n.toLocaleString('fr-FR').replace(/\s/g, ' ') + ' €';
    };
    var update = function (h, from) {
      h = Math.max(C.min, Math.min(C.max, parseInt(h, 10) || C.min));
      var rate = C.hourly;
      C.tiers.forEach(function (t) { if (h >= t.from) rate = t.rate; });
      if (from !== num) num.value = h;
      if (from !== range) range.value = h;
      var saving = (C.hourly - rate) * h;
      totalEl.textContent = money(rate * h);
      detail.textContent = C.text.rate + ' ' + money(rate) + (saving > 0 ? ' · ' + money(saving) + ' ' + C.text.saving : '');
      document.querySelectorAll('.tier-table tr').forEach(function (tr) { tr.classList.toggle('on', h >= +tr.dataset.from && h <= +tr.dataset.to); });
      if (radio) radio.checked = true;   // touching the hours means choosing « à la carte »
    };
    range.hidden = false;
    num.addEventListener('input', function () { if (num.value !== '') update(num.value, num); });
    range.addEventListener('input', function () { update(range.value, range); });
  }

  // ---------- Print button (receipts) ----------
  document.addEventListener('click', function (e) { if (e.target.closest('[data-print]')) window.print(); });

  // ---------- Back to top: shown once the visitor is more than a screen down (the link scrolls like section links) ----------
  var toTop = document.getElementById('toTop');
  if (toTop) {
    var showTop = function () { toTop.hidden = window.scrollY < window.innerHeight; };
    window.addEventListener('scroll', showTop, { passive: true });
    showTop();
  }

  // ---------- Show / hide password (every password field, public site and admin) ----------
  var fr = html.lang === 'fr';
  document.querySelectorAll('input[type="password"]').forEach(function (input) {
    var wrap = document.createElement('div'), btn = document.createElement('button');
    wrap.className = 'pw-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.setAttribute('aria-controls', input.id);
    // Visible word + hidden end: the button is read « Show password » / « Hide password »
    var label = function (show) { btn.innerHTML = fr ? (show ? 'Afficher' : 'Masquer') + '<span class="sr-only"> le mot de passe</span>' : (show ? 'Show' : 'Hide') + '<span class="sr-only"> password</span>'; };
    label(true);
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      label(!show);
      input.focus();
    });
    wrap.appendChild(btn);
  });
  // A shown password never leaves as plain text in the browser's form memory
  document.addEventListener('submit', function (e) {
    e.target.querySelectorAll('.pw-wrap input[type="text"]').forEach(function (i) { i.type = 'password'; });
  }, true);

})();
