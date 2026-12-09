// =====================================================================
// Navlog Maker — nouveau look en bêta : déplace les éléments existants dans la
// mise en page bêta et la tient à jour (étapes, bandes de vol). Ne fait rien hors bêta.
// app.js est lu dans la même portée (scripts classiques) : wz, stepOrder(), goTo()…
// =====================================================================
'use strict';

const BETA = document.documentElement.dataset.ui === 'beta';

/** Passe au nouveau look (true) ou revient au classique (false) sur cet appareil, puis recharge. */
function setUi(beta) {
  try { if (beta) localStorage.setItem('nm-ui', 'beta'); else localStorage.removeItem('nm-ui'); } catch (e) { /* stockage indisponible */ }
  const url = new URL(location.href);
  url.searchParams.delete('beta');
  location.replace(url);
}

const $b = (sel, root = document) => root.querySelector(sel);
const $$b = (sel, root = document) => [...root.querySelectorAll(sel)];

// Look classique : invitation à essayer la bêta, sauf si l'élève a choisi « Not now » il y a moins de 30 jours
const banner = document.querySelector('.beta-banner');
if (!BETA && banner) {
  let later = 0;
  try { later = Number(localStorage.getItem('nm-beta-later')) || 0; } catch (e) { /* stockage indisponible */ }
  banner.hidden = later > Date.now();
  banner.querySelector('[data-beta-try]').addEventListener('click', () => setUi(true));
  banner.querySelector('[data-beta-later]').addEventListener('click', () => {
    try { localStorage.setItem('nm-beta-later', String(Date.now() + 30 * 86400e3)); } catch (e) { /* idem */ }
    banner.hidden = true;
  });
}

if (BETA) {
  for (const el of $$b('.b-mtop, .b-side')) el.hidden = false;

  // Boutons du menu : cliquent ceux de l'app, et en suivent la visibilité (accès SOP, connecté…)
  for (const b of $$b('[data-b-click]')) b.addEventListener('click', () => $b(b.dataset.bClick)?.click());
  // accueil « Welcome back » : même question que le classique si un vol est prêt aujourd'hui
  for (const b of $$b('[data-b-std]')) b.addEventListener('click', () => (document.body.dataset.view === 'back' ? $b('#backStd').click() : showView('std')));
  $b('[data-b-classic]').addEventListener('click', () => setUi(false));
  $b('.b-new').addEventListener('click', () => newFlight());

  // Téléphone : le menu s'ouvre par-dessus la page, se ferme au choix d'un élément
  const menu = (open) => { document.body.classList.toggle('b-menu-open', open); $b('.b-menu').setAttribute('aria-expanded', String(open)); };
  $b('.b-menu').addEventListener('click', () => menu(true));
  $b('.b-close').addEventListener('click', () => menu(false));
  // iPad : un appui hors du menu le ferme
  document.addEventListener('click', (e) => { if (document.body.classList.contains('b-menu-open') && !e.target.closest('.b-side, .b-menu')) menu(false); });
  $b('.b-side').addEventListener('click', (e) => { if (e.target.closest('button:not(.b-close), a')) menu(false); });

  $b('.b-lead').textContent = APP_INTRO;
  $b('[data-b-prep]').addEventListener('click', () => ($b('#startPanel').hidden ? $b('#backNew') : $b('#startFlight')).click());
  document.addEventListener('nm:view', renderHome);
  // Étapes : la carte passe dans le bandeau, le résumé à droite de l'étape (caché au téléphone : barre du bas)
  $b('#wizard').append($b('#summary'));
  $b('#mapPreload').hidden = false;   // carte hors de l'écran à sa vraie taille dès l'étape 1 : tuiles et noms prêts à l'étape route
  // Contrôles et signature : aller ou retour sur la carte, cadré en entier
  for (const b of $$b('.b-dir button')) b.addEventListener('click', () => { maps[b.dataset.dir].fitted = false; setActiveDir(b.dataset.dir); renderStep(); });
  $b('.b-next').addEventListener('click', () => nextBtn()?.click());
  new MutationObserver(syncNext).observe($b('#wizard'), { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['disabled'] });
  document.addEventListener('nm:step', renderStep);
  document.addEventListener('nm:view', renderStep);
  document.addEventListener('nm:summary', renderLive);
  // accueil et menu à jour après chaque contrôle du vol et quand app.js affiche le temps gagné
  document.addEventListener('nm:summary', () => { if (!$b('.b-home').hidden) renderHome(); });
  new MutationObserver(syncSide).observe($b('#timeSaved'), { subtree: true, childList: true, characterData: true, attributes: true, attributeFilter: ['hidden'] });
  $b('#app').addEventListener('input', (e) => { if (e.target.closest('[data-path^="flight."]')) setTimeout(renderLive); });   // après la mise à jour de state par app.js
  $b('#app').addEventListener('change', (e) => { if (e.target.closest('[data-path^="flight."]')) setTimeout(renderLive); });   // après la mise à jour de state par app.js
  document.addEventListener('nm:view', syncSide);
  document.addEventListener('nm:step', renderSteps);
  syncSide();
}

/** Ce que le menu recopie de l'app : visibilité des boutons, temps gagné, liens légaux, version. */
function syncSide() {
  for (const b of $$b('[data-b-click], [data-b-mirror]')) {
    const real = $b(b.dataset.bClick || b.dataset.bMirror);
    if (real) b.hidden = real.hidden;
  }
  $b('.b-saved').hidden = $b('#timeSaved').hidden || $b('#savedValue').textContent.trim() === '—';   // rien de gagné encore : on ne l'affiche pas
  $b('.b-saved-v').textContent = $b('#savedValue').textContent;
  $b('.t-saved').hidden = $b('.b-saved').hidden;                                   // petite ligne à côté de « Your flights »
  $b('.t-saved-v').textContent = $b('#savedValue').textContent.trim();
  const legal = $b('.b-legal');
  legal.replaceChildren(...$$b('.foot-links a:not(#sopFoot)').map((a) => a.cloneNode(true)), Object.assign(document.createElement('span'), { textContent: $b('#release').textContent }));
  renderSteps();
}

/** Les étapes du vol dans le menu : même ordre, mêmes états (faite, à revoir, pas encore atteinte) que le parcours. */
function renderSteps() {
  const box = $b('.b-steps');
  const on = document.body.dataset.view === 'wizard';
  box.hidden = !on;
  if (!on) return;
  const order = stepOrder();
  const group = (id) => (id.startsWith('outbound-') ? 'Outbound' : id.startsWith('inbound-') ? 'Inbound' : id === 'check' || id === 'download' ? 'Finish' : '');
  const out = [];
  let last = '';
  order.forEach((id, i) => {
    const g = group(id);
    if (g && g !== last) out.push(Object.assign(document.createElement('p'), { className: 'b-grp', textContent: g }));
    last = g;
    const sec = stepEl(id);
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'b-step';
    for (const c of ['done', 'warn', 'todo']) if (sec?.classList.contains(c)) b.classList.add(c);
    if (id === wz.current) { b.classList.add('on'); b.setAttribute('aria-current', 'step'); }
    b.disabled = i > wz.reached;
    // le nom sans le sens (le groupe le dit déjà)
    const name = g === 'Outbound' || g === 'Inbound' ? stepName(id).replace(/^(Outbound|Inbound)\s+/i, '') : stepName(id);
    b.innerHTML = `<i>${i + 1}</i><span></span>`;
    b.lastChild.textContent = name.charAt(0).toUpperCase() + name.slice(1);
    b.addEventListener('click', () => goTo(id));
    out.push(b);
  });
  box.replaceChildren(...out);
}

/** Une bande de vol (jaune : aller, bleue : retour). Champs vides : tiret, en pâle. */
function stripHtml(f) {
  const cell = (label, value, big = true) => `<div><small>${label}</small>${big ? '<b' : '<span'} class="${value ? '' : 'blank'}">${esc(value || '—')}${big ? '</b>' : '</span>'}</div>`;
  return `<i></i><div><small>${f.callsign ? 'Callsign' : 'Aircraft'}</small><b class="${f.callsign || f.reg ? '' : 'blank'}">${esc(f.callsign || f.reg || '—')}</b>${f.callsign && f.reg ? `<span>${esc(f.reg)}</span>` : ''}</div>`
    + `<div class="s-route"><small>Route</small><span class="${f.route ? '' : 'blank'}">${esc(f.route || 'Route not chosen yet')}</span></div>`
    + cell('Date', f.date ? new Date(`${f.date}T12:00`).toLocaleDateString('en-GB', { day: '2-digit', month: 'short' }).toUpperCase() : '')
    + cell('Distance · ETE', f.dist)
    + `<div class="s-act"><small>${esc(f.kind)}</small><b>${esc(f.status)}</b></div>`;
}

/** Jour du vol par rapport à aujourd'hui : couleur de la bande (done, today, à venir) et ce qu'on en dit ; null sans date. */
function dayOf(date) {
  if (!date) return null;
  const d = Math.round((new Date(`${date}T12:00`) - new Date(`${new Date().toLocaleDateString('en-CA')}T12:00`)) / 864e5);
  return { cls: d < 0 ? 'done' : d === 0 ? 'today' : '', label: d < 0 ? 'Done' : d === 0 ? 'Today' : d === 1 ? 'Tomorrow' : `In ${d} days` };
}

/** « Delete flight » du vol en cours : retiré de My flights s'il y est, puis accueil vide. */
async function deleteCurrent() {
  if (!(await NavModal.confirm('This flight will be deleted from this device and from My flights. This cannot be undone.', { title: 'Delete this flight?', ok: 'Delete flight', danger: true }))) return;
  const list = await (homeList || api('flights').then((r) => r.flights || []).catch(() => null));
  const fail = () => NavModal.alert('The flight could not be deleted. Check your connection and try again.', { title: 'Not deleted' });
  if (list === null) { fail(); return; }
  if (state.flightId && list.some((f) => f.id === state.flightId)) {
    const { status } = await apiRaw('flightDelete', { id: state.flightId }).catch(() => ({ status: 0 }));
    if (status !== 200) { fail(); return; }
  }
  loadDraft(newFlightDraft(), newId(), 'Flight deleted.');
}

let homeList = null;
let homeRun = 0;                                       // deux affichages coup sur coup : seul le dernier ajoute les vols                                   // vols gardés : chargés une fois par passage à l'accueil
/** Accueil bêta : visible aux écrans start et back, à la place des panneaux classiques. */
async function renderHome(e) {
  const view = e?.detail?.view ?? document.body.dataset.view;
  const run = ++homeRun;
  const home = view === 'start' || view === 'back';
  $b('.b-home').hidden = !home;
  if (!home) { homeList = null; return; }
  for (const b of $$b('.b-home [data-b-click], .b-home [data-b-mirror]')) { const real = $b(b.dataset.bClick || b.dataset.bMirror); if (real && b.dataset.bMirror) b.hidden = real.hidden; }
  const box = $b('.b-strips');
  const strips = [];
  if (view === 'back') {
    const f = state.form.flight;
    const s = state.lastCheck?.summary?.outbound;
    const order = stepOrder();
    const cur = document.createElement('div');
    cur.className = 'b-cur';
    const day = dayOf(f.date);
    cur.innerHTML = `<div class="b-strip ${day?.cls || ''}">${stripHtml({
      callsign: f.callsignOut, reg: f.registration, route: $b('#backRoute').textContent === 'Route not chosen yet' ? '' : $b('#backRoute').textContent,
      date: f.date, dist: s && s.distNm != null ? `${num(s.distNm)} NM · ${hm(s.timeMin)}` : '',
      kind: !day ? 'In progress' : day.cls === 'done' ? 'Date passed' : day.label, status: `Step ${order.indexOf(firstOpenStep()) + 1} of ${order.length}`,
    })}</div><div class="b-cur-acts"></div>`;
    // mêmes boutons que le panneau « Welcome back » (ils restent la référence : libellés, état)
    for (const id of ['#backGo', '#backEdit', '#backNew']) {
      const real = $b(id);
      const b = document.createElement('button');
      b.type = 'button';
      b.className = id === '#backGo' ? 'b-btn pri' : 'b-btn';
      b.textContent = real.textContent.trim();
      b.addEventListener('click', () => real.click());
      $b('.b-cur-acts', cur).append(b);
    }
    const del = Object.assign(document.createElement('button'), { type: 'button', className: 'b-btn b-del-cur', textContent: 'Delete flight' });
    del.addEventListener('click', deleteCurrent);
    $b('.b-cur-acts', cur).append(del);
    strips.push(cur);
  }
  box.replaceChildren(...strips);
  if (!homeList) {
    homeList = api('flights').then((r) => r.flights || []).catch(() => null);
  }
  const list = await homeList;
  if (document.body.dataset.view !== view || run !== homeRun) return;     // l'élève est déjà ailleurs, ou un affichage plus récent a suivi
  if (list === null) {
    box.append(Object.assign(document.createElement('p'), { className: 't-msg', textContent: 'Your flights could not be loaded. Open My flights to try again.' }));
    return;
  }
  const saved = list.filter((f) => f.id !== state.flightId).slice(0, 3);
  for (const f of saved) {
    const day = dayOf(f.date);
    const row = document.createElement('div');
    row.className = 'b-saved-row';
    row.dataset.id = f.id;
    const a = document.createElement('button');
    a.type = 'button';
    a.className = `b-strip saved ${day?.cls || ''}`;
    a.innerHTML = stripHtml({ reg: f.reg, route: f.route, date: f.date, dist: '', kind: f.pdf ? 'PDFs ready' : 'Saved', status: day?.label || 'Open' });
    a.addEventListener('click', async () => { a.disabled = true; if (!(await openSavedFlight(f))) a.disabled = false; });
    // suppression en deux temps, comme dans My flights
    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'b-del';
    del.innerHTML = ic('trash');
    del.setAttribute('aria-label', `Delete the flight of ${f.date || 'no date'}`);
    del.addEventListener('click', async () => {
      if (!del.classList.contains('sure')) {
        del.classList.add('sure');
        del.textContent = 'Sure? Delete';
        setTimeout(() => { if (del.isConnected && !del.disabled) { del.classList.remove('sure'); del.innerHTML = ic('trash'); } }, 4000);
        return;
      }
      del.disabled = true;
      const { status, data } = await apiRaw('flightDelete', { id: f.id }).catch(() => ({ status: 0 }));
      if (status !== 200) { del.disabled = false; del.textContent = 'Retry'; return; }
      homeList = Promise.resolve(data.flights || []);
      renderHome();
    });
    row.append(a, del);
    box.append(row);
  }
  if (!strips.length && !saved.length) box.append(Object.assign(document.createElement('p'), { className: 't-msg', textContent: 'No flight yet. Start one: it is kept here and in My flights.' }));
}

/** Le bouton Next de l'étape en cours (aucun à « Sign and download »). */
const nextBtn = () => $b('#wizard .wz.current [data-next]');

/** Next de l'en-tête : même libellé, même état que celui de l'étape (l'étape Checks le change après coup). */
function syncNext() {
  const real = nextBtn();
  const b = $b('.b-next');
  b.hidden = !real;
  if (!real) { $b('.b-msg').hidden = true; return; }
  if (b.textContent !== real.textContent) b.textContent = real.textContent;
  // message de l'étape (Next refusé…) recopié à côté des boutons : à l'écran, même au téléphone
  const text = $b('#wizard .wz.current .wz-msg')?.textContent.trim() || '';
  const msg = $b('.b-msg');
  if (msg.textContent !== text) msg.textContent = text;
  msg.hidden = !text;
  if (b.disabled !== real.disabled) b.disabled = real.disabled;
}

/** En-tête de l'étape (nom, n° sur combien, progression) ; bandeau de carte et bande du vol seulement dans le parcours. */
function renderStep() {
  const on = document.body.dataset.view === 'wizard';
  for (const el of $$b('.b-band, .b-live, .b-dh')) el.hidden = !on;
  if (!on) return;
  const kind = wz.current.split('-')[1];
  const mapStep = kind === 'route' || kind === 'alternate';
  const viewStep = wz.current === 'check' || wz.current === 'download';   // carte à regarder seulement (app.js, onMapClick)
  $b('.b-band').hidden = !window.L || !(mapStep || viewStep);   // pas chargée (réseau) : pas de bandeau vide
  const dir = $b('.b-dir');
  dir.hidden = !viewStep || localFlight() || !maps.inbound;     // aller seul : rien à choisir
  for (const b of $$b('button', dir)) b.setAttribute('aria-pressed', String(b.dataset.dir === activeDir));
  if (viewStep && maps[activeDir]?.mode === 'alternate') setMapMode(activeDir, 'trip');   // venu d'un dégagement : la route entière, pas les terrains proches
  const order = stepOrder();
  const cur = order.indexOf(wz.current);
  const name = stepName(wz.current);
  $b('.b-dh-n').textContent = `Step ${cur + 1} of ${order.length}`;
  $b('.b-dh-t').textContent = name.charAt(0).toUpperCase() + name.slice(1);
  $b('.b-prog').innerHTML = order.map((_, i) => `<i class="${i < cur ? 'done' : i === cur ? 'on' : ''}"></i>`).join('');
  document.body.classList.toggle('b-map-step', mapStep);
  document.body.classList.toggle('b-map-view', viewStep);
  MAP.map?.invalidateSize({ pan: false });
  syncNext();
  renderLive();
}

/** Bande du vol en cours : date, avion, indicatif, route, distance et temps (dès que la route est calculée). */
function renderLive(e) {
  if (document.body.dataset.view !== 'wizard') return;
  const f = state.form.flight;
  const route = ['outbound', 'inbound'].map((d) => state.form[d]?.trip).filter((t) => t?.departure && t?.arrival).map((t) => `${t.departure} → ${t.arrival}`).join('  ·  ');
  const s = (e?.detail?.res ?? state.lastCheck)?.summary?.outbound;
  const order = stepOrder();
  $b('.b-live .b-strip').innerHTML = stripHtml({
    callsign: f.callsignOut, reg: f.registration, route, date: f.date,
    dist: s && s.distNm != null ? `${num(s.distNm)} NM · ${hm(s.timeMin)}` : '',
    kind: f.studentCode ? `Student ${f.studentCode}` : 'In progress', status: `Step ${order.indexOf(wz.current) + 1} of ${order.length}`,
  });
}
