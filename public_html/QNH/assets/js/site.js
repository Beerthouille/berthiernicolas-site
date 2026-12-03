// QNH Formation — page behaviour: mobile menu, home switches and live question, forms.
// Everything works without it; this only enhances.
(function () {
  'use strict';
  var html = document.documentElement;
  var reduced = matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ---------- Sections: their parts fade in once, staggered, as they arrive; titles are wiped in by a mask (CSS) ----------
  if ('IntersectionObserver' in window && !reduced) {
    var parts = document.querySelectorAll('main section:not(.hero) .wrap > :not(.section-head):not(.plan-cards), main section:not(.hero) .section-head > *, ' +
      'main section:not(.hero) .wrap h2, main .plan-card, main .band .tile');
    if (parts.length) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); io.unobserve(e.target); } });
      }, { rootMargin: '0px 0px -8% 0px' });
      parts.forEach(function (el, i) {
        el.setAttribute('data-reveal', el.tagName === 'H2' ? 'mask' : '');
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

  // ---------- Light / dark: the header button (and its twin in the phone menu) flips the theme, kept for a year ----------
  document.querySelectorAll('[data-theme-toggle]').forEach(function (b) {
    b.hidden = false;
    b.addEventListener('click', function () {
      var next = html.dataset.theme === 'light' ? 'dark' : 'light';
      html.dataset.theme = html.dataset.themeChoice = next;   // themeChoice: theme.js stops following the system
      var tc = document.querySelector('meta[name="theme-color"]'), cs = document.querySelector('meta[name="color-scheme"]');
      if (tc) tc.content = next === 'light' ? '#F6F1E7' : '#05080C';
      if (cs) cs.content = next;
      document.cookie = 'qnh_theme=' + next + '; Max-Age=31536000; Path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
    });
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
    band.querySelectorAll('.tile').forEach(function (t) { t.style.transitionDelay = ''; t.setAttribute('aria-pressed', String(open && t === tile)); });   // no scroll-in stagger on the pick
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

  // ---------- Admin, hours of a day: add and remove time frames (without JavaScript, one empty row is there to fill) ----------
  // A function: the day pop-up brings in a new form after the page has loaded
  function initFrames(root) { root.querySelectorAll('[data-frames]:not([data-ready])').forEach(function (set) {
    set.setAttribute('data-ready', '');
    var add = set.querySelector('[data-add-frame]'), spare = set.querySelector('[data-spare]');
    var blank = spare.cloneNode(true);
    spare.remove();
    blank.removeAttribute('data-spare');
    function renumber() {
      set.querySelectorAll('.avail-frame').forEach(function (row, i) {
        var n = ' ' + (i + 1), f = row.querySelectorAll('input, button');
        f[0].setAttribute('aria-label', 'Frame' + n + ' start'); f[1].setAttribute('aria-label', 'Frame' + n + ' end'); f[2].setAttribute('aria-label', 'Remove frame' + n);
        f[2].hidden = false;
      });
    }
    add.hidden = false;
    renumber();
    add.addEventListener('click', function () {
      var row = blank.cloneNode(true);
      set.insertBefore(row, add);
      renumber();
      row.querySelector('input').focus();
    });
    set.addEventListener('click', function (e) {
      var b = e.target.closest('[data-remove-frame]');
      if (!b) return;
      b.parentNode.remove();
      renumber();
      add.focus();
    });
  }); }
  initFrames(document);

  // ---------- Admin availability: a day's hours open in a pop-up over the calendar (the page no longer reloads or jumps) ----------
  // The form is the server's own (?day=…), fetched in the background; saving still posts the normal form and comes back to the month.
  var dayDlg = document.getElementById('day');
  if (dayDlg && dayDlg.showModal) {
    var dayBody = dayDlg.querySelector('.day-body'), dayOpener = null;
    var dayOpen = function () {
      if (!dayDlg.open) dayDlg.showModal();
      html.classList.add('modal-open');
      if (lenis) lenis.stop();
      initFrames(dayBody);
      var first = dayBody.querySelector('input[type="time"]');
      if (first) first.focus();
    };
    var dayClose = function () {
      if (!dayDlg.open) return;
      if (reduced) { dayDlg.close(); return; }
      dayDlg.classList.add('closing');
      setTimeout(function () { dayDlg.classList.remove('closing'); dayDlg.close(); }, 180);
    };
    document.addEventListener('click', function (e) {
      var a = e.target.closest('.avail-grid a.avail-toggle');
      if (!a || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      dayOpener = a;
      fetch(a.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } })
        .then(function (r) { return r.text(); })
        .then(function (t) {
          var got = new DOMParser().parseFromString(t, 'text/html').querySelector('#day .day-body');
          if (!got || !got.children.length) { location.href = a.href; return; }
          // a copy of the list first: adopting a node takes it out of the live childNodes list
          dayBody.replaceChildren.apply(dayBody, Array.prototype.slice.call(got.childNodes).map(function (n) { return document.adoptNode(n); }));
          dayOpen();
        })
        .catch(function () { location.href = a.href; });
    });
    dayDlg.addEventListener('click', function (e) { if (e.target === dayDlg || e.target.closest('.auth-close')) dayClose(); });   // backdrop or ✕
    dayDlg.addEventListener('cancel', function (e) { e.preventDefault(); dayClose(); });   // Escape: same closing animation
    dayDlg.addEventListener('close', function () {
      html.classList.remove('modal-open');
      if (lenis) lenis.start();
      if (dayOpener) dayOpener.focus();
    });
    if (dayDlg.hasAttribute('data-open')) setTimeout(dayOpen);   // day named in the address, or form sent back with an error (after Lenis starts)
  }

  // ---------- Admin bookings: place the timetable blocks (48 px per hour; the CSP forbids style="" in the HTML) ----------
  var cal = document.querySelector('.cal-grid');
  if (cal) {
    var px = 48 / 60;
    cal.style.setProperty('--cal-h', (cal.dataset.to - cal.dataset.from) * px + 'px');
    cal.querySelectorAll('[data-start]').forEach(function (el) {
      el.style.top = el.dataset.start * px + 'px';
      if (el.dataset.min) el.style.height = Math.max(el.dataset.min * px - (el.classList.contains('cal-ev') ? 2 : 0), 16) + 'px';
    });
    cal.classList.add('is-placed');
  }

  // ---------- Forms: confirmation if asked (admin: cancel a booking), then sent only once ----------
  // A second click while the server works (Firebase, Stripe, e-mail) would send a second request: a second code, a second booking…
  document.addEventListener('submit', function (e) {
    var f = e.target;
    if (e.defaultPrevented) return;                          // another script stopped it (invalid form)
    if (f.hasAttribute('data-sending')) { e.preventDefault(); return; }
    var ask = (e.submitter && e.submitter.getAttribute('data-confirm')) || f.getAttribute('data-confirm');   // on the form, or on one of its buttons
    if (ask && !window.confirm(ask)) { e.preventDefault(); return; }
    f.setAttribute('data-sending', '');
    f.setAttribute('aria-busy', 'true');
    slowSpinner(f, e.submitter);
  });
  // Doherty threshold: an answer within 400 ms feels instant; past that, the button shows it is working
  function slowSpinner(f, btn) {
    btn = btn || f.querySelector('[type="submit"]');
    if (btn && btn.classList.contains('btn')) setTimeout(function () { if (f.hasAttribute('data-sending') && f.isConnected) btn.classList.add('is-loading'); }, 400);
  }
  // Back button (page restored from cache): the form must work again
  window.addEventListener('pageshow', function (e) {
    if (e.persisted) document.querySelectorAll('form[data-sending]').forEach(function (f) {
      f.removeAttribute('data-sending'); f.removeAttribute('aria-busy');
      f.querySelectorAll('.is-loading').forEach(function (b) { b.classList.remove('is-loading'); });
    });
  });

  // ---------- Buttons: a short pulse confirms the press ----------
  document.addEventListener('click', function (e) {
    var b = !reduced && e.target.closest('.btn');
    if (!b) return;
    b.classList.remove('pulse'); void b.offsetWidth; b.classList.add('pulse');
  });
  document.addEventListener('animationend', function (e) { if (e.animationName === 'btn-pulse') e.target.classList.remove('pulse'); });

  // ---------- Clean addresses: no « #section » or « ?done=… » left in the address bar ----------
  // Links to a section of this page scroll there (smoothly, below the header: CSS) without changing the address.
  // Smooth scrolling (Lenis, as on the first QNH site): the mouse wheel and section links glide. Off with reduced motion.
  // Not on touch screens (iPad, even with a trackpad): smoothing on top of the system's own momentum made scrolling lag.
  var touch = navigator.maxTouchPoints > 0 || matchMedia('(pointer: coarse)').matches;
  var lenis = window.Lenis && !reduced && !touch ? new window.Lenis({ duration: 1.1, smoothWheel: true, autoRaf: true }) : null;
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
  passwordToggles(document);
  function passwordToggles(root) { root.querySelectorAll('input[type="password"]').forEach(function (input) {
    if (input.parentNode.classList.contains('pw-wrap')) return;
    var wrap = document.createElement('div'), btn = document.createElement('button');
    wrap.className = 'pw-wrap';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    btn.type = 'button';
    btn.className = 'pw-toggle';
    btn.setAttribute('aria-controls', input.id);
    // Visible word + hidden end: the button is read « Show password » / « Hide password »
    var label = function (show) { btn.innerHTML = (show ? 'Show' : 'Hide') + '<span class="sr-only"> password</span>'; };
    label(true);
    btn.addEventListener('click', function () {
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      label(!show);
      input.focus();
    });
    wrap.appendChild(btn);
  }); }
  // A shown password never leaves as plain text in the browser's form memory
  document.addEventListener('submit', function (e) {
    e.target.querySelectorAll('.pw-wrap input[type="text"]').forEach(function (i) { i.type = 'password'; });
  }, true);

  // ---------- Your route to the exam: the line fills as the page scrolls, each waypoint lights up as the line reaches it ----------
  var route = document.querySelector('.route');
  if (route && !reduced) {
    var wps = route.querySelectorAll('.waypoint'), frame = 0;
    var paint = function () {
      frame = 0;
      var r = route.getBoundingClientRect(), vh = window.innerHeight;
      var vertical = getComputedStyle(route).gridTemplateColumns.split(' ').length === 1;   // phone: the line runs down
      // Across: full between 85 % and 40 % of the screen height. Down: the fill follows the line at 60 % of the screen.
      var p = vertical ? (vh * 0.6 - r.top) / r.height : (vh * 0.85 - r.top) / (vh * 0.45);
      p = Math.max(0, Math.min(1, p));
      route.style.setProperty('--p', p.toFixed(3));
      wps.forEach(function (w) {
        var b = w.getBoundingClientRect();
        w.classList.toggle('on', p > 0 && p >= (vertical ? (b.top - r.top) / r.height : (b.left - r.left) / r.width) - 0.001);
      });
    };
    route.classList.add('live');
    window.addEventListener('scroll', function () { if (!frame) frame = requestAnimationFrame(paint); }, { passive: true });
    window.addEventListener('resize', paint);
    paint();
  }

  // ---------- Rubber band past the edge: the page (or a time-wheel column) stretches a little, then springs back ----------
  // Mouse wheel and trackpad on a computer only: touch screens already bounce on their own.
  if (!reduced && matchMedia('(hover: hover) and (pointer: fine)').matches) {
    var band$ = null;
    var release = function () {
      if (!band$) return;
      var el = band$.el;
      clearTimeout(band$.timer); band$ = null;
      el.classList.remove('rb-pull');
      el.style.setProperty('--rb', '0px');
      setTimeout(function () { if (!band$ || band$.el !== el) el.classList.remove('rb'); }, 650);
    };
    document.addEventListener('wheel', function (e) {
      if (e.ctrlKey || Math.abs(e.deltaX) > Math.abs(e.deltaY) || document.querySelector('dialog[open]')) return;
      var col = e.target.closest && e.target.closest('.wheel-col');
      var pos = col ? col.scrollTop : window.scrollY;
      var max = col ? col.scrollHeight - col.clientHeight : html.scrollHeight - window.innerHeight;
      var dir = e.deltaY < 0 && pos <= 0 ? 1 : e.deltaY > 0 && pos >= max - 1 ? -1 : 0;
      if (!dir || (!col && lenis && Math.abs(lenis.targetScroll - lenis.animatedScroll) > 1)) return;   // still gliding to the edge
      var el = col || html;
      if (!band$ || band$.el !== el || band$.dir !== dir) { release(); band$ = { el: el, dir: dir, pull: 0 }; }
      band$.pull += Math.abs(e.deltaY);
      el.classList.add('rb', 'rb-pull');
      el.style.setProperty('--rb', (dir * 80 * (1 - Math.exp(-band$.pull / 400))).toFixed(1) + 'px');   // harder the further it goes, never past 80 px
      clearTimeout(band$.timer);
      band$.timer = setTimeout(release, 140);
    }, { passive: true });
  }

  // ---------- Sign up / Log in: opens over the page instead of leaving it ----------
  // The panel is the real sign-in page's, fetched and sent in the background: same server checks, same messages.
  // Signed in (the answer is no longer the sign-in page): go to where the server sent us. Modifier click or no <dialog>: the full page.
  var dlg = document.getElementById('authDialog');
  if (dlg && dlg.showModal) {
    var dBody = dlg.querySelector('.auth-body'), opener = null, authPath = '';
    var authShow = function (text, url) {
      var doc = new DOMParser().parseFromString(text, 'text/html');
      var panel = doc.querySelector('.account-login');
      if (!panel) { location.href = url; return; }
      var head = doc.querySelector('.page-head .wrap');
      dBody.textContent = '';
      if (head) {
        var h = document.createElement('h2');
        h.id = 'authTitle'; h.className = 'auth-title'; h.innerHTML = head.querySelector('h1').innerHTML;
        dBody.appendChild(h);
        head.querySelectorAll('p').forEach(function (p) { dBody.appendChild(document.adoptNode(p)); });
      }
      dBody.appendChild(document.adoptNode(panel));
      passwordToggles(dBody);
      var first = dBody.querySelector('[autofocus]') || dBody.querySelector('input:not([type="hidden"])');
      if (first) first.focus();
    };
    var authLoad = function (url, opts) {
      dBody.setAttribute('aria-busy', 'true');
      return fetch(url, Object.assign({ credentials: 'same-origin', headers: { Accept: 'text/html' } }, opts || {}))
        .then(function (r) { return r.text().then(function (t) { authShow(t, r.url); }); })
        .then(function () { dBody.removeAttribute('aria-busy'); });
    };
    var closeAuth = function () {
      if (!dlg.open) return;
      if (reduced) { dlg.close(); return; }
      dlg.classList.add('closing');
      setTimeout(function () { dlg.classList.remove('closing'); dlg.close(); }, 180);
    };
    document.addEventListener('click', function (e) {
      var a = e.target.closest('a[data-auth]');
      if (!a || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
      e.preventDefault();
      setMenu(false);
      opener = a; authPath = a.pathname;
      dBody.innerHTML = '<p class="auth-loading" role="status"></p>';
      dBody.firstChild.textContent = dBody.dataset.loading;
      dlg.showModal();
      html.classList.add('modal-open');
      if (lenis) lenis.stop();
      authLoad(a.href).catch(function () { location.href = a.href; });
    });
    dlg.addEventListener('click', function (e) {
      if (e.target === dlg || e.target.closest('.auth-close')) { closeAuth(); return; }   // backdrop or ✕
      var a = e.target.closest('a[href]');   // « Sign in » / « Sign up » tabs, « Forgot your password? »: stay in the pop-up
      if (a && a.origin === location.origin && a.pathname === authPath && !e.metaKey && !e.ctrlKey && !e.shiftKey) {
        e.preventDefault();
        authLoad(a.href).catch(function () { location.href = a.href; });
      }
    });
    dlg.addEventListener('submit', function (e) {
      var f = e.target;
      e.preventDefault();
      if (f.hasAttribute('data-sending')) return;
      f.setAttribute('data-sending', ''); f.setAttribute('aria-busy', 'true');
      slowSpinner(f, e.submitter);
      // getAttribute: these forms carry a field named « action », which hides f.action
      authLoad(f.getAttribute('action') || location.href, { method: 'POST', body: new FormData(f) }).catch(function () { f.removeAttribute('data-sending'); f.submit(); });
    });
    dlg.addEventListener('cancel', function (e) { e.preventDefault(); closeAuth(); });   // Escape: same closing animation
    dlg.addEventListener('close', function () {
      html.classList.remove('modal-open');
      if (lenis) lenis.start();
      if (opener) opener.focus();
    });
  }

})();
