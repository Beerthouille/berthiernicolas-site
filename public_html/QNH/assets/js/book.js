// QNH Formation — booking page: format → subject → calendar of free slots (from api/creneaux) → last step.
// Each step opens once the one before is done; the button always says what is still missing.
// The server re-checks everything when the form is sent; this script only guides the student.
(function () {
  'use strict';
  var form = document.getElementById('bookForm');
  var dataEl = document.getElementById('bookData');
  if (!form || !dataEl) return;
  var D = JSON.parse(dataEl.textContent);
  var T = D.text;
  var $ = function (id) { return document.getElementById(id); };
  var fType = $('fType'), fHours = $('fHours'), fDate = $('fDate'), fTime = $('fTime'), fSubject = $('fSubject');
  var picker = $('picker'), grid = $('calGrid'), monthEl = $('calMonth'), msg = $('calMsg'), slotGrid = $('slotGrid');
  var submitBtn = $('submitBtn'), formMsg = $('formMsg'), nextEl = $('nextSlots');
  var phone = window.matchMedia('(max-width: 640px)');

  var slots = {};          // "2026-11-25": ["18:00", …]
  var lastDay = '';        // last day with a free slot: days before it without one are full
  var view = null;         // first day of the month shown (Date)
  var request = 0;         // ignores late answers when the format changes quickly

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  function parse(s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
  function fill(str, vars) { return str.replace(/\{(\w+)\}/g, function (m, k) { return k in vars ? vars[k] : m; }); }
  function dayName(date) { var d = parse(date); return D.days[(d.getDay() + 6) % 7] + ' ' + d.getDate() + ' ' + D.months[d.getMonth()]; }
  function whenText(date, time) {
    var d = parse(date);
    return fill(D.when, { day: D.days[(d.getDay() + 6) % 7], d: d.getDate(), month: D.months[d.getMonth()], y: d.getFullYear(), time: time });
  }

  // Paris time → the visitor's own time, when they are elsewhere ("" when it is the same)
  var localTz = '';
  try { localTz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
  function localTime(date, time) {
    if (!localTz || localTz === D.tz) return '';
    try {
      var p = date.split('-'), t = time.split(':');
      var guess = Date.UTC(+p[0], +p[1] - 1, +p[2], +t[0], +t[1]);
      var asParis = new Date(new Date(guess).toLocaleString('en-US', { timeZone: D.tz }));
      var asUtc = new Date(new Date(guess).toLocaleString('en-US', { timeZone: 'UTC' }));
      var instant = new Date(guess - (asParis - asUtc));
      var mine = instant.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', timeZone: localTz });
      return mine === time ? '' : mine;
    } catch (e) { return ''; }
  }

  function checked() { return form.querySelector('input[name="choice"]:checked'); }
  function payMethod() { var p = form.querySelector('input[name="pay"]:checked'); return p ? p.value : 'card'; }
  function terms() { return form.querySelector('input[name="terms"]'); }

  // What is still missing, in order ("" when the form can be sent)
  function missing() {
    var c = checked();
    if (!c) return T.needType;
    if (c.dataset.type === 'lesson' && !fSubject.value) return T.needSubject;
    if (!fDate.value || !fTime.value) return T.needSlot;
    if (c.dataset.type === 'lesson' && !terms().checked) return T.needTerms;
    return '';
  }

  // ---------- Steps and summary ----------
  function summary() {
    var c = checked();
    var set = function (id, text) { var el = $(id); el.textContent = text || '—'; el.classList.toggle('empty', !text); };
    set('sumType', c ? c.closest('.choice').querySelector('.choice-title').textContent : '');
    var opt = fSubject.options[fSubject.selectedIndex];
    set('sumSubject', fSubject.value ? opt.textContent : '');
    var when = fDate.value && fTime.value ? whenText(fDate.value, fTime.value) : '';
    var mine = when ? localTime(fDate.value, fTime.value) : '';
    set('sumWhen', when + (mine ? ' (' + fill(T.tzLocal, { time: mine }) + ')' : ''));
    var intro = !c || c.dataset.type === 'intro';
    var credits = !intro && payMethod() === 'credits';
    var price = !c ? '—' : credits ? fill(T.priceCredits, { hours: c.dataset.hours }) : c.dataset.price;
    $('sumPrice').textContent = price;
    $('sumTotal').textContent = c ? price : '';

    // Intro call: no topic to choose (the server ignores one anyway); the following steps are renumbered
    var noTopic = !!c && intro;
    if (noTopic) fSubject.value = '';
    $('step2').hidden = noTopic;
    $('sumSubject').closest('.confirm-row').hidden = noTopic;
    $('payBox').hidden = intro;

    // Each step opens once the previous one is done
    var done = [!!c, !!c && (intro || !!fSubject.value), !!(fDate.value && fTime.value)];
    var states = { step1: done[0] ? 'done' : 'active', step2: !c ? 'locked' : done[1] ? 'done' : 'active',
      step3: !c ? 'locked' : (done[2] ? 'done' : 'active'), step4: done[2] ? 'active' : 'locked' };
    var n = 0;
    form.querySelectorAll('.step-panel').forEach(function (p) {
      if (!p.hidden) p.querySelector('.step-num').textContent = ++n;
      p.dataset.state = states[p.id];
    });

    var need = missing();
    submitBtn.disabled = !!need;
    submitBtn.textContent = need || (form.dataset.signin ? T.submitSignin : intro ? T.submitIntro : credits ? T.submitCredits : T.submitLesson);
    $('sumNote').textContent = intro ? T.noteIntro : credits ? T.noteCredits : T.noteLesson;
  }

  // ---------- Calendar ----------
  function renderCalendar() {
    var y = view.getFullYear(), m = view.getMonth();
    monthEl.textContent = D.months[m] + ' ' + y;
    var html = D.dows.map(function (d) { return '<div class="dow" aria-hidden="true">' + d + '</div>'; }).join('');
    var start = (new Date(y, m, 1).getDay() + 6) % 7;
    for (var i = 0; i < start; i++) html += '<span class="day empty"></span>';
    var days = new Date(y, m + 1, 0).getDate(), open = 0, today = iso(new Date());
    for (var d = 1; d <= days; d++) {
      var key = iso(new Date(y, m, d));
      var has = !!slots[key];
      var past = key < today, full = !has && !past && key <= lastDay;
      if (has) open++;
      html += '<button type="button" class="day' + (has ? ' open' : '') + (past ? ' past' : '') + (full ? ' full' : '') + (key === today ? ' today' : '') +
        (key === fDate.value ? ' selected' : '') + '" data-key="' + key + '"' + (has ? '' : ' disabled') +
        ' aria-pressed="' + (key === fDate.value) + '" aria-label="' + dayName(key) + (full ? ', ' + T.full : '') + '">' + d + '</button>';
    }
    grid.innerHTML = html;
    var first = Object.keys(slots).sort()[0];
    if (open) { msg.innerHTML = ''; }
    else if (first) { msg.innerHTML = '<span>' + T.noneMonth + '</span> <button type="button" data-jump="' + first + '">' + fill(T.jump, { date: dayName(first) }) + '</button>'; }
    else { msg.innerHTML = '<span>' + T.noneAll + '</span>'; }
    $('calPrev').disabled = y === new Date().getFullYear() && m === new Date().getMonth();
  }

  function slotButton(t) {
    var on = t === fTime.value;
    return '<button type="button" class="slot' + (on ? ' selected' : '') + '" data-time="' + t + '" aria-pressed="' + on +
      '" aria-label="' + whenText(fDate.value, t) + '">:' + t.slice(3) + '</button>';
  }

  // Start times every few minutes: grouped Matin / Après-midi / Soir, then one row per hour (« 10 h  :00 :05 … »)
  function renderTimes() {
    var list = slots[fDate.value];
    if (!fDate.value || !list) { slotGrid.innerHTML = '<p class="slots-empty">' + T.timesPick + '</p>'; return; }
    var parts = [[], [], []];
    list.forEach(function (t) { var h = +t.slice(0, 2); parts[h < 12 ? 0 : h < 18 ? 1 : 2].push(t); });
    slotGrid.innerHTML = parts.map(function (times, i) {
      if (!times.length) return '';
      var rows = {}, order = [];
      times.forEach(function (t) { var h = t.slice(0, 2); if (!rows[h]) { rows[h] = []; order.push(h); } rows[h].push(slotButton(t)); });
      return '<div class="day-part" role="group" aria-label="' + T.parts[i] + '"><h3 class="day-part-title">' + T.parts[i] + '</h3>' +
        order.map(function (h) {
          return '<div class="hour-row"><span class="hour-label" aria-hidden="true">' + (+h) + ' h</span><div class="hour-slots">' + rows[h].join('') + '</div></div>';
        }).join('') + '</div>';
    }).join('');
  }

  // The first free time of each of the next three free days, one tap each (step 1)
  function renderNext() {
    var all = Object.keys(slots).sort().slice(0, 3).map(function (k) { return [k, slots[k][0]]; });
    nextEl.hidden = !all.length;
    nextEl.innerHTML = all.length ? '<span class="field-label">' + T.nextTitle + '</span><div class="next-list">' + all.map(function (s) {
      return '<button type="button" class="next-slot" data-date="' + s[0] + '" data-time="' + s[1] + '">' + dayName(s[0]) + ', ' + s[1] + '</button>';
    }).join('') + '</div>' : '';
  }

  function load() {
    var c = checked();
    if (!c) { picker.hidden = true; nextEl.hidden = true; return; }
    picker.hidden = false;
    var my = ++request;
    msg.textContent = T.loading;
    grid.setAttribute('aria-busy', 'true');
    fetch(D.api + '?type=' + c.dataset.type + '&hours=' + c.dataset.hours, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); })
      .then(function (res) {
        if (my !== request) return;
        slots = res.slots || {};
        lastDay = Object.keys(slots).sort().pop() || '';
        if (!slots[fDate.value] || slots[fDate.value].indexOf(fTime.value) < 0) { fTime.value = ''; }
        if (!slots[fDate.value]) { fDate.value = ''; }
        var first = fDate.value || Object.keys(slots).sort()[0];
        view = first ? parse(first) : new Date();
        view.setDate(1);
        renderCalendar(); renderTimes(); renderNext(); summary();
      })
      .catch(function () { if (my === request) { msg.textContent = T.error; grid.innerHTML = ''; } })
      .then(function () { grid.removeAttribute('aria-busy'); });
  }

  // On a phone, bring the step that just opened into view
  function reveal(id) { if (phone.matches) { var el = $(id); if (el && !el.hidden) el.scrollIntoView({ block: 'start' }); } }

  function pick(date, time) {
    fDate.value = date; fTime.value = time;
    view = parse(date); view.setDate(1);
    renderCalendar(); renderTimes(); summary();
    formMsg.hidden = true;
  }

  // ---------- Events ----------
  form.addEventListener('change', function (e) {
    formMsg.hidden = true;
    if (e.target.name === 'choice') {
      fType.value = e.target.dataset.type;
      fHours.value = e.target.dataset.hours || '1';
      load();
      summary();
      reveal(e.target.dataset.type === 'lesson' ? 'step2' : 'step3');
      return;
    }
    summary();
    if (e.target === fSubject && fSubject.value) reveal('step3');
  });
  grid.addEventListener('click', function (e) {
    var b = e.target.closest('button.day.open');
    if (!b) return;
    fDate.value = b.dataset.key; fTime.value = '';
    renderCalendar(); renderTimes(); summary();
    if (phone.matches) slotGrid.scrollIntoView({ block: 'nearest' });
  });
  slotGrid.addEventListener('click', function (e) {
    var b = e.target.closest('.slot');
    if (!b) return;
    pick(fDate.value, b.dataset.time);
    reveal('step4');
  });
  nextEl.addEventListener('click', function (e) {
    var b = e.target.closest('.next-slot');
    if (!b) return;
    pick(b.dataset.date, b.dataset.time);
    reveal(checked().dataset.type === 'lesson' && !fSubject.value ? 'step2' : 'step4');
  });
  msg.addEventListener('click', function (e) {
    var b = e.target.closest('[data-jump]');
    if (!b) return;
    view = parse(b.dataset.jump); view.setDate(1); renderCalendar();
  });
  $('calPrev').addEventListener('click', function () { view.setMonth(view.getMonth() - 1); renderCalendar(); });
  $('calNext').addEventListener('click', function () { view.setMonth(view.getMonth() + 1); renderCalendar(); });

  form.addEventListener('submit', function (e) {
    var problem = missing();
    if (problem) {
      e.preventDefault();
      formMsg.textContent = problem; formMsg.hidden = false;
      return;
    }
    submitBtn.disabled = true;
    submitBtn.classList.add('is-loading');
  });
  // Back button after sending: page restored from cache with the button still busy
  window.addEventListener('pageshow', function () { submitBtn.classList.remove('is-loading'); summary(); });

  // Summary: open on large screens, a bar that expands on phones
  function fitSummary() { $('sumDetails').open = !phone.matches; }
  if (phone.addEventListener) phone.addEventListener('change', fitSummary);
  fitSummary();

  // ---------- Start (also restores the choice after a server-side error) ----------
  var c = checked();
  if (!c) {
    var wanted = new URLSearchParams(location.search).get('type');
    var preset = form.querySelector('input[name="choice"][value="' + (wanted === 'lesson' ? 'lesson-1' : wanted === 'intro' ? 'intro' : '') + '"]');
    if (preset) { preset.checked = true; c = preset; }
  }
  if (c) { fType.value = c.dataset.type; fHours.value = c.dataset.hours || '1'; }
  summary();
  load();
})();
