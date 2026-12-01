// QNH Formation — time wheel: an hour column and a minute column that scroll and snap; the centred pair is the time.
// Booking page: book.js fills it. Moving a session: it replaces the hour rows of radio buttons, which stay in the form
// (without JavaScript, the radio buttons work as before).
(function () {
  'use strict';

  function item(value, on, label) {
    return '<button type="button" class="wheel-item' + (on ? ' selected' : '') + '" data-v="' + value + '" aria-pressed="' + on + '" aria-label="' + label + '">' + value + '</button>';
  }
  function minuteItems(w, h) {
    return w.times.filter(function (t) { return t.slice(0, 2) === h; })
      .map(function (t) { return item(t.slice(3), t === w.value, w.text.label(t)); }).join('');
  }
  function centre(col, smooth) {
    var on = col.querySelector('.selected');
    if (on) col.scrollTo({ top: on.offsetTop - (col.clientHeight - on.offsetHeight) / 2, behavior: smooth ? 'smooth' : 'instant' });
  }
  function render(box) {
    var w = box._wheel, h = w.value.slice(0, 2), hours = [];
    w.times.forEach(function (t) { if (hours.indexOf(t.slice(0, 2)) < 0) hours.push(t.slice(0, 2)); });
    // data-lenis-prevent: the mouse wheel scrolls the column, not the page (smooth page scrolling, site.js)
    box.innerHTML = '<div class="wheel">' +
      '<div class="wheel-col" data-col="h" data-lenis-prevent role="group" aria-label="' + w.text.hour + '">' +
        hours.map(function (x) { return item(x, x === h, x + ' h'); }).join('') + '</div>' +
      '<span class="wheel-sep" aria-hidden="true">:</span>' +
      '<div class="wheel-col" data-col="m" data-lenis-prevent role="group" aria-label="' + w.text.minute + '">' + minuteItems(w, h) + '</div></div>';
    box.querySelectorAll('.wheel-col').forEach(function (col) { centre(col); });
  }
  // A value of one column becomes the time (another hour keeps the same minutes when they are free there)
  function choose(box, col, btn) {
    var w = box._wheel;
    if (!btn || btn.classList.contains('selected')) return;
    col.querySelectorAll('.wheel-item').forEach(function (b) { var on = b === btn; b.classList.toggle('selected', on); b.setAttribute('aria-pressed', on); });
    if (col.dataset.col === 'h') {
      var h = btn.dataset.v, same = h + ':' + w.value.slice(3);
      var mine = w.times.filter(function (t) { return t.slice(0, 2) === h; });
      w.value = mine.indexOf(same) >= 0 ? same : mine[0];
      var minutes = box.querySelector('[data-col="m"]');
      minutes.innerHTML = minuteItems(w, h);
      centre(minutes);
    } else {
      w.value = w.value.slice(0, 3) + btn.dataset.v;
    }
    w.onPick(w.value);
  }
  function listen(box) {
    // Scrolling a column: once it has rested for 150 ms, the value in the middle band is chosen.
    // (Not « scrollend »: some Chromium builds never send it for a scrolling box.)
    var settle = null;
    box.addEventListener('scroll', function (e) {
      var col = e.target;
      if (!col.classList || !col.classList.contains('wheel-col')) return;
      clearTimeout(settle);
      settle = setTimeout(function () {
        var items = col.querySelectorAll('.wheel-item');
        if (!items.length) return;
        var i = Math.round(col.scrollTop / items[0].offsetHeight);
        choose(box, col, items[Math.max(0, Math.min(items.length - 1, i))]);
      }, 150);
    }, true);   // scroll events do not bubble: listen on the way down
    // Mouse wheel: one notch = one value (the browser's own scroll jumped about 3 values per notch).
    // Small trackpad deltas add up until they make one step.
    var pending = 0;
    box.addEventListener('wheel', function (e) {
      var col = e.target.closest && e.target.closest('.wheel-col');
      if (!col || e.ctrlKey) return;
      e.preventDefault();
      pending += e.deltaMode ? e.deltaY * 40 : e.deltaY;   // lines or pages → pixels
      if (Math.abs(pending) < 40) return;
      var on = col.querySelector('.selected');
      var next = on && (pending > 0 ? on.nextElementSibling : on.previousElementSibling);
      pending = 0;
      if (!next) return;
      choose(box, col, next);
      centre(col, true);
    }, { passive: false });
    // Tap a value: it is chosen and glides to the middle. Arrow keys move one value up or down.
    box.addEventListener('click', function (e) {
      var b = e.target.closest('.wheel-item');
      if (!b) return;
      choose(box, b.parentNode, b);
      centre(b.parentNode, true);
    });
    box.addEventListener('keydown', function (e) {
      var b = e.target.closest('.wheel-item');
      if (!b || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
      e.preventDefault();
      var next = e.key === 'ArrowUp' ? b.previousElementSibling : b.nextElementSibling;
      if (!next) return;
      choose(box, b.parentNode, next);
      next.focus({ preventScroll: true });
      centre(b.parentNode, true);
    });
  }

  /**
   * Fills box with a wheel of the free times ("09:00", …). Starts on value, or the first time when value is not free.
   * text: { hour, minute: column names; label(time): what a screen reader says for a minute }. Returns the time shown.
   */
  window.qnhWheel = function (box, times, value, onPick, text) {
    box._wheel = { times: times, value: times.indexOf(value) >= 0 ? value : times[0], onPick: onPick, text: text };
    render(box);
    if (!box.dataset.wheelReady) { box.dataset.wheelReady = '1'; listen(box); }
    return box._wheel.value;
  };

  // Moving a session: the day's radio buttons ("2026-11-25|09:05") become a wheel that ticks the matching one
  document.querySelectorAll('[data-wheel-radios]').forEach(function (set) {
    var radios = Array.prototype.slice.call(set.querySelectorAll('input[type="radio"]:not(:disabled)'));
    var grid = set.querySelector('.slot-grid');
    if (!radios.length || !grid) return;
    var times = radios.map(function (r) { return r.value.split('|')[1]; });
    var pick = function (t) { radios[times.indexOf(t)].checked = true; };
    var box = document.createElement('div');
    box.className = 'time-wheel';
    grid.hidden = true;
    grid.parentNode.insertBefore(box, grid.nextSibling);
    var current = radios.filter(function (r) { return r.checked; })[0];
    pick(window.qnhWheel(box, times, current ? current.value.split('|')[1] : '', pick,
      { hour: set.dataset.hour, minute: set.dataset.minute, label: function (t) { return t; } }));
  });
})();
