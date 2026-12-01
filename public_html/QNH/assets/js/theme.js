// No saved light/dark choice: follow the system setting, before the page paints (loaded blocking in <head>).
// The header toggle (site.js) saves a choice in the qnh_theme cookie; PHP then sets data-theme itself and skips this file.
(function () {
  var h = document.documentElement, q = matchMedia('(prefers-color-scheme: light)');
  function follow() {
    if (h.dataset.themeChoice) return;   // the visitor picked one on this page
    h.dataset.theme = q.matches ? 'light' : 'dark';
    var m = document.querySelector('meta[name="theme-color"]');
    if (m) m.content = q.matches ? '#F6F1E7' : '#05080C';
  }
  follow();
  if (q.addEventListener) q.addEventListener('change', follow);
})();
