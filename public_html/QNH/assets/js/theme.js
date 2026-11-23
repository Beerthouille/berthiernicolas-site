// Runs before the page is painted: applies the saved theme, no flash. Light by default; dark stays a choice (button).
(function () {
  var saved = null;
  try { saved = localStorage.getItem('qnh-theme'); } catch (e) {}
  var d = document.documentElement;
  d.setAttribute('data-theme', saved === 'night' ? 'night' : 'day');
  d.classList.add('js');
})();
