// =====================================================================
// Navlog Maker — page de saisie.
// La page ne calcule rien : elle envoie la saisie à api/index.php
// (action=check) et affiche les branches à renseigner + les alertes.
// =====================================================================
'use strict';

const API = 'api/index.php';
// Liens vers SOP Trainer (barre du haut, pied de page) : cachés tant que le contenu n'est pas relu ; true au lancement
const SOP_LIVE = true;
const NAVS = [
  { dir: 'outbound', step: 3, title: 'Outbound', altHint: '' },
  { dir: 'inbound', step: 4, title: 'Inbound (return)', altHint: '(optional)' },
];
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
$('#sopFoot').hidden = !SOP_LIVE;                     // pied de page : connecté ou non (on peut aussi acheter SOP Trainer seul)

const store = {
  get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } },
  set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* stockage indisponible */ } },
  del(k) { try { localStorage.removeItem(k); } catch (e) { /* idem */ } },
};

const emptyNav = () => ({
  departureTime: '',
  trip: { departure: '', exit: '', points: [], entry: '', arrival: '' },
  alternate: { exit: '', points: [], entry: '', arrival: '' },
  wind: { dir: '', speed: '', perLeg: false },        // vent de la nav (étape « wind »), recopié sur chaque branche
  wantAlt: null,                                      // dégagement : null = pas encore répondu, false = sans dégagement
});

// Jeton de connexion : « Keep me signed in » = localStorage (30 jours) ; sinon sessionStorage,
// effacé à la fermeture du navigateur (PC partagé de l'école)
const tokenStore = {
  get() { try { return localStorage.getItem('navlog-token') ? store.get('navlog-token') : JSON.parse(sessionStorage.getItem('navlog-token')); } catch (e) { return null; } },
  set(token, remember) {
    this.clear();
    if (remember) { store.set('navlog-token', token); return; }
    try { sessionStorage.setItem('navlog-token', JSON.stringify(token)); } catch (e) { /* stockage indisponible */ }
  },
  clear() { store.del('navlog-token'); try { sessionStorage.removeItem('navlog-token'); } catch (e) { /* idem */ } },
  remembered() { try { return Boolean(localStorage.getItem('navlog-token')); } catch (e) { return false; } },
};

store.del('navlog-code');                             // ancien stockage du mot de passe : plus utilisé
const state = {
  token: tokenStore.get() || '',                      // jeton de connexion, jamais le mot de passe
  data: null,
  form: {
    flight: { instructorKg: '', baggageKg: '', wingLockersKg: '' },
    outbound: emptyNav(), inbound: emptyNav(),
    standard: { aerodrome: '' },                  // « Mass and balance standard » : aérodrome du TAF
  },
  legValues: { outbound: {}, inbound: {} },  // clé « De>À#k » -> {altitude, windDir, windSpeed} (débit : automatique)
  legs: { outbound: null, inbound: null },
  legSig: { outbound: '', inbound: '' },
  errors: {},
  touched: new Set(),
  showAll: false,
  checkSeq: 0,
  timer: 0,
  checked: false,     // première vérification reçue : boutons actifs
  ready: false,
  draftJson: '',      // dernier brouillon enregistré (pour ne dater que les vraies modifications)
  savedAt: 0,
  restored: false,
  flightId: '',       // vol de « My flights » en cours de saisie (identifiant donné par la page)
};

// ----- Thème (même réglage que le reste du site) : celui de l'appareil, le bouton ne vaut que pour l'onglet -----
const darkQuery = matchMedia('(prefers-color-scheme: dark)');
function applyTheme() {
  const t = document.documentElement.dataset.theme;
  const dark = t ? t === 'dark' : darkQuery.matches;
  document.documentElement.classList.toggle('is-dark', dark);
}
$('.theme-toggle').addEventListener('click', () => {
  const next = document.documentElement.classList.contains('is-dark') ? 'light' : 'dark';
  document.documentElement.dataset.theme = next;
  try { sessionStorage.setItem('nb-theme', next); } catch (e) { /* rien */ }
  applyTheme();
  if (MAP.map) drawRoute(activeDir);                   // couleur du dégagement selon le thème
});
darkQuery.addEventListener('change', applyTheme);
applyTheme();

// ----- Appels serveur -----
// Numéro de version envoyé à chaque appel : une page qui ne l'envoie pas (ancienne version) est mise à jour par le serveur
const RELEASE = { 'X-Navlog-Release': $('meta[name="app-release"]')?.content || '?' };
const headers = (json) => ({ 'X-Access-Code': state.token, ...RELEASE, ...(json ? { 'Content-Type': 'application/json' } : {}) });

// Connexion refusée (401), trop d'essais (429), abonnement terminé (402) : retour au panneau de connexion ;
// mot de passe à choisir d'abord (403 must_change) : fenêtre obligatoire
async function gateError(res) {
  if (res.status === 402) {
    const data = await res.json().catch(() => ({}));
    showRenew(data.student || '', data.account || {});
    return true;
  }
  if (res.status === 403) {
    const data = await res.json().catch(() => ({}));
    if (data.error === 'code_required') askCode(true); else choosePassword(true);
    return true;
  }
  if (res.status === 401 || res.status === 429) {
    signOut(res.status === 429 ? 'Too many attempts, try again in 15 minutes.' : 'Please sign in again.');
    return true;
  }
  return false;
}

async function api(action, body) {
  const res = await fetch(`${API}?action=${action}`, {
    method: body ? 'POST' : 'GET',
    headers: headers(Boolean(body)),
    body: body ? JSON.stringify(body) : undefined,
  });
  if (await gateError(res)) {
    const err = new Error('signed out');
    err.gate = true;
    throw err;
  }
  if (!res.ok) throw new Error(`Server error (${res.status})`);
  return res.json();
}

// Avec connexion, réponse d'erreur lue par l'appelant (422 : message à afficher)
async function apiRaw(action, body) {
  const res = await fetch(`${API}?action=${action}`, { method: 'POST', headers: headers(true), body: JSON.stringify(body) });
  if (res.status !== 422 && await gateError(res)) {
    const err = new Error('signed out');
    err.gate = true;
    throw err;
  }
  return { status: res.status, data: await res.json().catch(() => ({})) };
}

// Sans connexion : prix, connexion, abonnement, mot de passe oublié
async function publicApi(action, body) {
  const res = await fetch(`${API}?action=${action}`, {
    method: body ? 'POST' : 'GET',
    headers: body ? { ...RELEASE, 'Content-Type': 'application/json' } : RELEASE,
    body: body ? JSON.stringify(body) : undefined,
  });
  return { status: res.status, data: await res.json().catch(() => ({})) };
}

async function start(message = '') {
  try {
    state.data = await api('data');
  } catch (err) {
    if (!err.gate) showPanel('loginForm', err.message);
    return;
  }
  document.body.classList.remove('gated');
  $('#gate').hidden = true;
  $('#app').hidden = false;
  $('#logout').hidden = false;
  $('#menuBtn').hidden = false;
  $('#sopLink').hidden = !SOP_LIVE;                   // SOP Trainer : même compte, même abonnement
  $('#accountLink').hidden = false;
  restoreDraft();
  prefillStudentCode();
  applyProfile();
  buildForm();
  renderAccount(state.data.account, message);
  showSaved();
  if (!state.data.account.mustChange) scheduleCheck(0);   // sinon après le choix du mot de passe
  initialView();
  document.body.classList.remove('booting');          // l'app apparaît une fois prête (accueil ou « Welcome back »)
  afterSignIn();
}

// Après la connexion : mot de passe à choisir (compte créé par l'instructeur), bienvenue, bandeau de fin d'essai
async function afterSignIn() {
  const a = state.data.account;
  renderTrialBanner();
  renderTimeSaved();
  showFlightMsg();
  if (a.mustChange) {
    if (!(await choosePassword(true))) return;
    scheduleCheck(0);
  }
  const check = state.data.account.codeCheck;
  if (check && (await askCode(check.overdue))) return;   // numéro enregistré : la page se recharge
  if (!state.data.account.seen.includes('welcome')) {
    await NavModal.open({
      title: 'Welcome to Navlog Maker! ✈️',
      text: 'Thanks for joining. Click your route on the map, fill in your flight, and download your navlogs in minutes. Do your M&B on the day of the flight with the latest TAF.\n\nRemember: this is a planning aid, so always double-check your values before flight.',
      actions: [{ label: "Let's go", value: true, kind: 'primary' }],
    });
    markSeen('welcome');
  }
  let manage = false;
  try { manage = sessionStorage.getItem('navlog-manage') === '1'; sessionStorage.removeItem('navlog-manage'); } catch (e) { /* rien */ }
  if (manage) showView('account');
}

async function markSeen(what) {
  try {
    const res = await api('seen', { what });
    state.data.account = res.account;
  } catch (e) { /* la fenêtre reviendra une fois de plus, sans gravité */ }
}

// ----- Brouillon local -----
// Toute la saisie reste dans ce navigateur : le pilote revient le jour du vol
// et télécharge les fiches M&B (TAF à jour) sans rien ressaisir.
function restoreDraft() {
  const d = store.get('navlog-draft');
  if (!d || !d.form) return;
  state.form = {
    ...state.form, ...d.form,
    flight: { ...state.form.flight, ...d.form.flight },
    standard: { ...state.form.standard, ...d.form.standard },
  };
  state.legValues = { outbound: {}, inbound: {}, ...(d.legValues || {}) };
  for (const { dir } of NAVS) {
    state.form[dir] = { ...emptyNav(), ...d.form[dir] };
    state.form[dir].trip = { ...emptyNav().trip, ...state.form[dir].trip };
    state.form[dir].alternate = { ...emptyNav().alternate, ...state.form[dir].alternate };
    state.form[dir].wind = { ...emptyNav().wind, ...state.form[dir].wind };
    // Ancien brouillon (vent saisi branche par branche) : le vent de la nav vient de la première branche
    const w = state.form[dir].wind;
    const first = Object.values(state.legValues[dir] || {}).find((v) => v && v.windDir !== '' && v.windDir !== undefined);
    if (w.dir === '' && w.speed === '' && first) { w.dir = String(first.windDir); w.speed = String(first.windSpeed ?? ''); }
  }
  state.syncedHash = typeof d.synced === 'string' ? d.synced : '';
  state.flightId = typeof d.flightId === 'string' ? d.flightId : '';
  state.draftJson = JSON.stringify({ form: state.form, legValues: state.legValues });
  state.savedAt = Number(d.savedAt) || 0;
  state.restored = true;
}
// Code élève = numéro de l'élève dont c'est le mot de passe (renvoyé par le serveur), sauf s'il a été saisi à la main
function prefillStudentCode() {
  const f = state.form.flight;
  const student = state.data.student || '';
  if (student && (!f.studentCode || f.studentCode === f.studentCodeAuto)) f.studentCode = student;
  f.studentCodeAuto = student;
}

// Profil (indicatifs, masses, signature) gardé sur le compte : dernières valeurs saisies, sur n'importe quel appareil.
// Au chargement, il remplace celles de ce navigateur ; un compte sans profil reçoit celles du navigateur.
const PROFILE_KEYS = ['callsignOut', 'callsignIn', 'pilotKg', 'instructorKg', 'baggageKg', 'wingLockersKg', 'signature', 'signatureImage'];
const profileOf = (f) => Object.fromEntries(PROFILE_KEYS.map((k) => [k, String(f[k] ?? '').trim()]));
function applyProfile() {
  const f = state.form.flight;
  const p = state.data.account.profile || {};
  for (const k of PROFILE_KEYS) if (p[k]) f[k] = p[k];
  state.profileJson = JSON.stringify(profileOf(p));   // ce que le serveur a déjà
  syncProfile();
}
let profileTimer = 0;
function syncProfile() {
  const json = JSON.stringify(profileOf(state.form.flight));
  if (json === state.profileJson) return;
  clearTimeout(profileTimer);
  profileTimer = setTimeout(async () => {
    try {
      await api('profile', { profile: JSON.parse(json) });
      state.profileJson = json;
    } catch (e) { /* hors ligne : renvoyé à la prochaine modification */ }
  }, 1500);
}

function saveDraft() {
  const draft = { form: state.form, legValues: state.legValues };
  const json = JSON.stringify(draft);
  if (json === state.draftJson) return;             // rien de changé : on garde la date
  syncProfile();
  state.draftJson = json;
  state.savedAt = Date.now();
  state.restored = false;
  store.set('navlog-draft', { ...draft, flightId: state.flightId, synced: state.syncedHash, savedAt: state.savedAt });
  showSaved();
}

// Empreinte courte de la saisie : le vol est-il déjà gardé tel quel dans « My flights » ?
const hashOf = (s) => { let h = 0; for (let i = 0; i < s.length; i++) h = (h * 31 + s.charCodeAt(i)) | 0; return String(h); };
const isSynced = () => Boolean(state.syncedHash) && state.syncedHash === hashOf(state.draftJson);

function showSaved() {
  const when = state.savedAt
    ? new Date(state.savedAt).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })
    : '';
  $('#savedAt').textContent = !when ? ''
    : state.restored ? `Inputs restored from your last visit (last change ${when}).` : `Last change saved ${when}.`;
}

// ----- Construction du formulaire -----
const opt = (value, label) => { const o = document.createElement('option'); o.value = value; o.textContent = label ?? value; return o; };

function buildForm() {
  const d = state.data;
  $('#altChoices').replaceChildren(...d.altitudeChoices.map((a) => opt(a)));

  // Date : J-14 à J+105, comme la liste Excel
  const day = (offset) => new Date(Date.now() + offset * 864e5).toISOString().slice(0, 10);
  const date = $('[data-path="flight.date"]');
  date.min = day(-14);
  date.max = day(105);

  // Avions groupés par type, types puis immatriculations par ordre alphabétique (formulaire complet et M&B standard) ;
  // « (navlog only) » sur chaque avion sans fiche M&B, pour le voir avant de le choisir
  const fleet = [...d.fleet].sort((a, b) => String(a.type).localeCompare(String(b.type)) || String(a.registration).localeCompare(String(b.registration)));
  for (const reg of $$('[data-path="flight.registration"]')) {
    reg.replaceChildren(opt('', 'Choose…'));
    const groups = new Map();
    for (const a of fleet) {
      if (!groups.has(a.type)) {
        const g = document.createElement('optgroup');
        // « nav only » sur le type seulement si aucun de ses avions n'a de fiche (P2006 : EC-OON et EC-OPL en ont une)
        g.label = fleet.some((b) => b.type === a.type && b.hasMassBalance) ? a.type : `${a.type} — nav only, no M&B sheet`;
        groups.set(a.type, g);
      }
      groups.get(a.type).append(opt(a.registration, a.hasMassBalance ? a.registration : `${a.registration} (navlog only)`));
    }
    reg.append(...groups.values());
  }

  // Aérodrome du TAF de la fiche standard : par défaut le départ aller, sinon LEBG
  const std = state.form.standard;
  const stdAd = $('[data-path="standard.aerodrome"]');
  stdAd.replaceChildren(opt('', 'Choose…'), ...d.aerodromes.map((a) => opt(a.icao, a.name ? `${a.icao} — ${a.name}` : a.icao)));
  std.aerodrome ||= state.form.outbound.trip.departure || (d.aerodromes.some((a) => a.icao === 'LEBG') ? 'LEBG' : '');
  stdAd.value = std.aerodrome;
  stdAd.addEventListener('change', () => { std.aerodrome = stdAd.value; touch(stdAd.dataset.path); saveDraft(); });


  // Champs du vol
  for (const el of $$('#app [data-path^="flight."]')) {
    const key = el.dataset.path.slice(7);
    el.value = state.form.flight[key] ?? '';
    el.addEventListener('input', () => {
      state.form.flight[key] = el.value;
      // Même champ dans la fiche standard et dans le formulaire complet : on garde les deux à jour
      for (const twin of $$(`#app [data-path="${el.dataset.path}"]`)) if (twin !== el) twin.value = el.value;
      onFlightChange();
      if (key === 'notam') { renderNotamUpload(); paintErrors(); refreshStepMsg(); }   // règle de la page : sans attendre le serveur
    });
    el.addEventListener('change', () => touch(el.dataset.path));
    el.addEventListener('blur', () => touch(el.dataset.path));
  }

  // Aller et retour : étapes route, vent, altitudes, dégagement
  buildDirSteps();
  initWizard();
  buildMap();                                         // la carte a besoin de sa taille : après l'ajout à la page
  onFlightChange(false);
}

function onFlightChange(check = true) {
  $('#signaturePreview').textContent = (state.form.flight.signature || '').trim();
  const a = state.data.fleet.find((f) => f.registration === state.form.flight.registration);
  for (const l of $$('.lockers')) l.hidden = !(a && a.wingLockers);
  $('#stdDownload').disabled = Boolean($('#stdDownload').dataset.busy) || Boolean(a && !a.hasMassBalance) || !$('#stdAgree').checked;
  if (a && !a.hasMassBalance) $('#stdNote').textContent = 'No M&B sheet for this aircraft type.';
  else if ($('#stdNote').dataset.noWb) $('#stdNote').textContent = '';
  $('#stdNote').dataset.noWb = a && !a.hasMassBalance ? '1' : '';
  $('#aircraftHint').textContent = a && !a.hasMassBalance
    ? 'No mass & balance sheet for this type: only the navlogs will be produced, without fuel on board.'
    : '';
  $('#wbHint').textContent = a && !a.hasMassBalance
    ? 'No M&B sheet for this aircraft type.'
    : 'With the TAF published at the time you download: get them on the day of the flight.';
  refreshButtons();
  if (check) scheduleCheck();
}

function hasMassBalance() {
  const a = state.data.fleet.find((f) => f.registration === state.form.flight.registration);
  return !a || a.hasMassBalance;
}

// ----- Signature à la main : tracé au doigt / stylet (épaisseur selon la pression), recadré et réduit (quelques Ko)
// puis gardé en PNG dans flight.signatureImage (fiches M&B, profil du compte) -----
const pad = $('#signPad');
const padCtx = pad.getContext('2d');
let stroke = null;
const padPoint = (e) => { const r = pad.getBoundingClientRect(); return [(e.clientX - r.left) * pad.width / r.width, (e.clientY - r.top) * pad.height / r.height]; };
pad.addEventListener('contextmenu', (e) => e.preventDefault());   // appui long : pas de menu ni de sélection
pad.addEventListener('pointerdown', (e) => {
  pad.setPointerCapture(e.pointerId);
  stroke = padPoint(e);
  e.preventDefault();
});
pad.addEventListener('pointermove', (e) => {
  if (!stroke) return;
  const p = padPoint(e);
  padCtx.strokeStyle = '#1F3A93';
  padCtx.lineCap = padCtx.lineJoin = 'round';
  padCtx.lineWidth = 2 + 3 * (e.pressure || 0.5);
  padCtx.beginPath();
  padCtx.moveTo(...stroke);
  padCtx.lineTo(...p);
  padCtx.stroke();
  stroke = p;
});
const endStroke = () => { if (!stroke) return; stroke = null; saveSignature(); };
pad.addEventListener('pointerup', endStroke);
pad.addEventListener('pointercancel', endStroke);

/** Tracé recadré sur l'encre, 130 px de haut au plus, en PNG transparent. */
function saveSignature() {
  const { data, width, height } = padCtx.getImageData(0, 0, pad.width, pad.height);
  let [x0, y0, x1, y1] = [width, height, -1, -1];
  for (let y = 0; y < height; y++) for (let x = 0; x < width; x++) {
    if (data[(y * width + x) * 4 + 3] > 0) { x0 = Math.min(x0, x); y0 = Math.min(y0, y); x1 = Math.max(x1, x); y1 = Math.max(y1, y); }
  }
  if (x1 < 0) return;
  const w = x1 - x0 + 7;
  const h = y1 - y0 + 7;
  const scale = Math.min(1, 130 / h, 400 / w);
  const out = document.createElement('canvas');
  out.width = Math.ceil(w * scale);
  out.height = Math.ceil(h * scale);
  out.getContext('2d').drawImage(pad, x0 - 3, y0 - 3, w, h, 0, 0, out.width, out.height);
  state.form.flight.signatureImage = out.toDataURL('image/png');
  $('#signState').textContent = 'Saved: it goes on your M&B sheets.';
  scheduleCheck();
}
/** Signature gardée (brouillon, profil) redessinée au centre du cadre. */
function showSignature() {
  padCtx.clearRect(0, 0, pad.width, pad.height);
  const src = state.form.flight.signatureImage;
  $('#signState').textContent = src ? 'Your drawn signature goes on your M&B sheets.' : '';
  if (!src) return;
  const img = new Image();
  img.onload = () => {
    const s = Math.min(1, (pad.width - 20) / img.width, (pad.height - 20) / img.height);
    padCtx.drawImage(img, (pad.width - img.width * s) / 2, (pad.height - img.height * s) / 2, img.width * s, img.height * s);
  };
  img.src = src;
}
$('#signClear').addEventListener('click', () => { state.form.flight.signatureImage = ''; showSignature(); scheduleCheck(); });

// Signature : écrite OU dessinée (« Type my name » / « Draw it »), un seul choix visible et utilisé. Le nom reste gardé :
// la fiche PA-28 l'écrit dans « Student name ». « Type » met le dessin de côté pour la session, « Draw » le rend.
let drawnAside = '';
function setSignMode(mode) {
  const f = state.form.flight;
  if (mode === 'type' && f.signatureImage) { drawnAside = f.signatureImage; f.signatureImage = ''; scheduleCheck(); }
  if (mode === 'draw' && !f.signatureImage && drawnAside) { f.signatureImage = drawnAside; scheduleCheck(); }
  document.body.dataset.sign = mode;
  for (const b of $$('[data-sign-mode]')) {
    const on = b.dataset.signMode === mode;
    b.classList.toggle('on', on);
    b.setAttribute('aria-pressed', String(on));
  }
  for (const l of $$('.sig-label')) l.textContent = mode === 'draw' ? 'Your name' : 'Signature (your name)';
  $('.sign-hint').textContent = mode === 'draw'
    ? 'Sign below with your finger, Apple Pencil or mouse: your drawing goes in the Signature box. Your name is still written where a sheet asks for it.'
    : 'Your name is written as a signature in the Signature box (P2008, PS-28, P-Mentor). Optional.';
  showSignature();
}
const initSignMode = () => setSignMode(state.form.flight.signatureImage ? 'draw' : (document.body.dataset.sign || 'type'));
for (const b of $$('[data-sign-mode]')) b.addEventListener('click', () => setSignMode(b.dataset.signMode));

// Avertissement de l'étape de téléchargement : à recocher à chaque arrivée sur l'étape (rien en mémoire)
let agreedNow = false;
const agreed = () => agreedNow;
function refreshButtons() {
  for (const b of $$('[data-parts]')) {
    if (b.dataset.busy) continue;
    b.disabled = !state.checked || !agreed() || (b.dataset.parts === 'wb' && !hasMassBalance());
  }
  $('#dlAgree').checked = agreed();
}
$('#dlAgree').addEventListener('change', (e) => { agreedNow = e.target.checked; refreshButtons(); });

// ----- Étapes d'un sens de vol (aller, retour) : route sur la carte, vent, altitudes, dégagement -----
const DIR_NAME = { outbound: 'Outbound', inbound: 'Inbound' };
const KIND_TITLE = { route: 'route', wind: 'wind aloft', alt: 'altitudes', alternate: 'alternate' };
const stepEl = (id) => $(`.wz[data-step="${id}"]`);
const inDir = (dir, sel) => $$(`.wz[data-dir="${dir}"]`).flatMap((s) => $$(sel, s));

function buildDirSteps() {
  const host = $('#dirSteps');
  host.replaceChildren();
  for (const { dir } of NAVS) {
    const frag = $('#dirTemplate').content.cloneNode(true);
    for (const sec of $$('.wz', frag)) {
      sec.dataset.dir = dir;
      sec.dataset.step = `${dir}-${sec.dataset.kind}`;
      $('.wz-title', sec).textContent = `${DIR_NAME[dir]} ${KIND_TITLE[sec.dataset.kind]}`;
    }
    host.append(frag);
    wireDir(dir);
  }
}

function wireDir(dir) {
  const nav = state.form[dir];
  for (const el of inDir(dir, '[data-field]')) el.dataset.path = `${dir}.${el.dataset.field}`;
  const time = inDir(dir, '[data-field="departureTime"]')[0];
  time.value = nav.departureTime;
  time.addEventListener('input', () => { nav.departureTime = time.value; renderChips(dir); scheduleCheck(); });
  time.addEventListener('blur', () => touch(time.dataset.path));

  // Listes (« Edit as a list ») : même effet qu'un clic sur la carte
  for (const sel of inDir(dir, 'select[data-field]')) {
    sel.addEventListener('change', () => {
      const [block, key] = sel.dataset.field.split('.');
      nav[block][key] = sel.value;
      touch(sel.dataset.path);
      routeChanged(dir);
    });
  }
  for (const box of inDir(dir, '.points')) renderPoints(box, dir);

  // Vent de la nav : recopié sur toutes les branches (ou seulement les vides, si « vent par branche »)
  const wd = inDir(dir, '.w-dir')[0];
  const ws = inDir(dir, '.w-spd')[0];
  const per = inDir(dir, '[data-per-leg]')[0];
  const showWind = () => { wd.value = nav.wind.dir; ws.value = nav.wind.speed; per.checked = Boolean(nav.wind.perLeg); renderWindSrc(dir); };
  showWind();
  // Vent tapé par l'élève : il n'est plus « prévu » (jamais remplacé en arrivant sur l'étape)
  const onWind = () => { nav.wind = { ...nav.wind, dir: wd.value, speed: ws.value, auto: null }; renderWindSrc(dir); applyWind(dir); };
  wd.addEventListener('input', onWind);
  ws.addEventListener('input', onWind);
  per.addEventListener('change', () => { nav.wind.perLeg = per.checked; applyWind(dir); });
  inDir(dir, '[data-wind-update]')[0].addEventListener('click', () => fetchWind(dir, true));

  // Retour : même route (inversée), même vent
  for (const b of inDir(dir, '.same-back')) b.hidden = dir !== 'inbound';
  if (dir === 'inbound') {
    inDir(dir, '[data-same-route]')[0].addEventListener('click', sameRouteBack);
    inDir(dir, '[data-same-wind]')[0].addEventListener('click', () => {
      nav.wind = { ...state.form.outbound.wind };
      showWind();
      applyWind(dir);
    });
  }
  for (const b of inDir(dir, '[data-alt-answer]')) b.addEventListener('click', () => answerAlternate(dir, b.dataset.altAnswer === 'yes'));
  for (const b of inDir(dir, '[data-suggest]')) b.addEventListener('click', openSuggest);
  refreshRouteSelects(dir);
  renderChips(dir);
  renderAltStep(dir);
}

// ----- Vent prévu (ECMWF via Open-Meteo, api ?action=wind) -----
// Rempli en arrivant sur l'étape du vent si la case est vide ou déjà remplie par la prévision ; jamais par-dessus
// un vent tapé par l'élève, sauf avec « Update from the forecast ». L'élève le vérifie sur Windy / AEMET (SOP 2511).
const clock = (iso) => new Date(iso).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
const windText = (w) => (w.auto
  ? `Forecast (ECMWF) at ${w.auto.levelFt} ft for ${w.auto.hour} UTC, updated at ${clock(w.auto.at)}.`
  : w.dir !== '' ? 'Typed by you.' : '');
function renderWindSrc(dir) {
  const box = inDir(dir, '.wind-src')[0];
  const w = state.form[dir].wind;
  if (box) box.textContent = windText(w) ? `${windText(w)}${w.auto ? ' Check it on Windy or AEMET (SOP 2511).' : ''}`
    : 'Filled from the forecast once the date, take-off time and route are set.';
}
async function fetchWind(dir, force = false) {
  const nav = state.form[dir];
  if (!force && nav.wind.dir !== '' && !nav.wind.auto) return null;
  const f = state.form.flight;
  if (!f.date || !nav.departureTime || !nav.trip.departure || !nav.trip.arrival) return null;
  const alts = Object.values(state.legValues[dir] || {}).map((v) => Number(v.altitude)).filter((a) => a > 0);
  const btn = inDir(dir, '[data-wind-update]')[0];
  if (btn) btn.disabled = true;
  try {
    const { status, data } = await apiRaw('wind', {
      date: f.date, departureTime: nav.departureTime, trip: { ...nav.trip, points: nav.trip.points.filter(Boolean) },
      altitudeFt: alts.length ? alts.reduce((s, a) => s + a, 0) / alts.length : null,
    });
    if (status !== 200 || !data.wind) {
      if (force) inDir(dir, '.wind-src')[0].textContent = 'The forecast is not available right now: type the wind from Windy or AEMET.';
      return null;
    }
    nav.wind = { ...nav.wind, dir: String(data.wind.dir), speed: String(data.wind.speed), auto: data.wind };
    inDir(dir, '.w-dir')[0].value = nav.wind.dir;
    inDir(dir, '.w-spd')[0].value = nav.wind.speed;
    renderWindSrc(dir);
    applyWind(dir);
    return data.wind;
  } catch (e) {
    return null;
  } finally {
    if (btn) btn.disabled = false;
  }
}

/** Vent de la nav sur chaque branche ; « vent par branche » : seulement les branches encore vides. */
function applyWind(dir) {
  const w = state.form[dir].wind;
  for (const leg of state.legs[dir] || []) {
    const v = legValue(dir, leg);
    if (!w.perLeg || v.windDir === '') v.windDir = w.dir;
    if (!w.perLeg || v.windSpeed === '') v.windSpeed = w.speed;
  }
  state.legSig[dir] = '';                              // champs des branches redessinés avec le vent
  renderLegs(dir, state.legs[dir]);
  scheduleCheck();
}

// Le retour part par défaut de la destination aller et y revient
function prefillInbound() {
  const out = state.form.outbound.trip;
  const inb = state.form.inbound.trip;
  let changed = false;
  if (!inb.departure && out.arrival) { inb.departure = out.arrival; changed = true; }
  if (!inb.arrival && out.departure) { inb.arrival = out.departure; changed = true; }
  if (changed) { refreshRouteSelects('inbound'); renderChips('inbound'); }
}

/** « Same route back » : la route aller à l'envers (sortie et entrée CTR échangées quand elles existent). */
function sameRouteBack() {
  const out = state.form.outbound.trip;
  const inb = state.form.inbound;
  const procs = (icao) => state.data.procedures[(icao || '').toUpperCase()] || { exits: [], entries: [] };
  maps.inbound?.undo.push(JSON.stringify({ trip: inb.trip, alternate: inb.alternate }));
  if (maps.inbound) maps.inbound.fitted = false;          // la route retournée entière dans le cadre
  inb.trip = {
    departure: out.arrival,
    exit: procs(out.arrival).exits.includes(out.entry) ? out.entry : '',
    points: out.points.filter(Boolean).reverse(),
    entry: procs(out.departure).entries.includes(out.exit) ? out.exit : '',
    arrival: out.departure,
  };
  const lost = (out.entry && !inb.trip.exit) || (out.exit && !inb.trip.entry);
  routeChanged('inbound');
  mapMsg('inbound', lost ? 'Outbound route reversed. Check the CTR exit and entry: they are not the same procedures this way.' : 'Outbound route reversed: check it on the map.');
}

/** Dégagement : même question oui / non à l'aller et au retour ; « Next » pour continuer (pas de saut tout seul). */
function answerAlternate(dir, yes) {
  const nav = state.form[dir];
  nav.wantAlt = yes;
  if (!yes && nav.alternate.arrival) {
    maps[dir]?.undo.push(JSON.stringify({ trip: nav.trip, alternate: nav.alternate }));
    nav.alternate = emptyNav().alternate;
  }
  routeChanged(dir);
}

function renderAltStep(dir) {
  const sec = stepEl(`${dir}-alternate`);
  if (!sec) return;
  const nav = state.form[dir];
  if (nav.alternate.arrival) nav.wantAlt = true;              // un clic sur la carte vaut « oui »
  $('.alt-ask', sec).hidden = false;
  $('.alt-content', sec).hidden = nav.wantAlt !== true;
  $('.alt-ask .wz-q', sec).textContent = `Do you need an alternate for your ${dir} flight?`;
  for (const b of $$('.alt-ask [data-alt-answer]', sec)) {
    const on = nav.wantAlt === (b.dataset.altAnswer === 'yes');
    b.classList.toggle('on', on);
    b.setAttribute('aria-pressed', String(on));
  }
  const legsShown = (state.legs[dir] || []).some((l) => l.alternate);
  $('.alt-legs', sec).hidden = !legsShown;
  // Consigne : « ✓ » seulement quand le tableau des altitudes du dégagement est là
  const t = nav.trip;
  const qa = $('.route-q', sec);
  qa.textContent = !t.arrival ? 'Choose the route first: the alternate starts from your destination.'
    : !nav.alternate.arrival ? `Click your alternate aerodrome on the map (from ${t.arrival}), with its CTR exit and entry points if needed.`
    : !legsShown ? 'Alternate chosen. Pick its CTR exit and entry below if you need them: the altitudes come next.'
    : 'Alternate set. Now choose the altitude of each alternate leg.';   // coche : .route-q.ok (CSS)
  qa.classList.toggle('ok', legsShown);
}

/** Points choisis, dans l'ordre de vol, en pastilles avec × ; et la question de l'étape. */
function renderChips(dir) {
  const nav = state.form[dir];
  for (const block of ['trip', 'alternate']) {
    const box = inDir(dir, `[data-chips="${block}"]`)[0];
    if (!box) continue;
    const b = nav[block];
    const items = [];
    if (block === 'trip') {
      if (b.departure) items.push(['Departure', b.departure, () => { b.departure = ''; b.exit = ''; }]);
    } else if (nav.trip.arrival && b.arrival) {
      items.push(['From', nav.trip.arrival, null]);
    }
    if (b.exit) items.push(['CTR exit', b.exit, () => { b.exit = ''; }]);
    b.points.filter(Boolean).forEach((p, i) => items.push(['Waypoint', p, () => { b.points = b.points.filter(Boolean).filter((_, k) => k !== i); }]));
    if (b.entry) items.push(['CTR entry', b.entry, () => { b.entry = ''; }]);
    if (b.arrival) items.push([block === 'trip' ? 'Arrival' : 'Alternate', b.arrival, () => { b.arrival = ''; b.entry = ''; }]);
    box.replaceChildren(...items.flatMap(([role, name, remove], i) => {
      const chip = document.createElement('span');
      chip.className = `chip${role === 'Departure' || role === 'Arrival' || role === 'Alternate' ? ' ad' : ''}`;
      chip.dataset.kind = /CTR/.test(role) ? 'ctr' : role === 'Waypoint' ? 'wp' : 'ad';   // point de couleur, comme la légende de la carte
      chip.innerHTML = `<small>${esc(role)}</small><b>${esc(name)}</b>`;
      if (remove) {
        const x = document.createElement('button');
        x.type = 'button';
        x.setAttribute('aria-label', `Remove ${name}`);
        x.textContent = '×';
        x.addEventListener('click', () => {
          maps[dir]?.undo.push(JSON.stringify({ trip: nav.trip, alternate: nav.alternate }));
          remove();
          routeChanged(dir);
        });
        chip.append(x);
      }
      if (i === 0) return [chip];
      // La flèche reste avec la pastille qui la suit : jamais seule en bout de ligne
      const arrow = document.createElement('i');
      arrow.className = 'ic ic-chev chip-arrow';
      arrow.setAttribute('aria-hidden', 'true');
      const pair = document.createElement('span');
      pair.className = 'chip-pair';
      pair.append(arrow, chip);
      return [pair];
    }));
    box.hidden = items.length === 0;
  }
  const t = nav.trip;
  const q = inDir(dir, '.wz[data-kind="route"] .route-q')[0];
  if (q) {
    q.textContent = !t.departure ? 'Where are you flying from? Click your departure aerodrome on the map.'
      : !t.arrival ? 'Where are you going? Click your arrival aerodrome.'
      : !nav.departureTime ? 'Departure and arrival set. Now click the map to add your waypoints in flying order (towns and villages anywhere, or the published points): each one goes before the arrival. Then set your take-off time.'
      : 'Route and take-off time set. Click the map to add more waypoints if you need them.';
    q.classList.toggle('ok', Boolean(t.departure && t.arrival && nav.departureTime));
  }
  renderProcPick(dir);
}

/**
 * « Which departure / arrival will you use? » : un bouton par procédure CTR de l'aérodrome (admin), sous la carte.
 * Route : sortie du départ, entrée de l'arrivée ; dégagement : sortie de la destination, entrée du dégagement.
 * Les points CTR restent cliquables sur la carte.
 */
function renderProcPick(dir) {
  const nav = state.form[dir];
  for (const box of inDir(dir, '.proc-pick')) {
    const block = box.dataset.procBlock;
    const b = nav[block];
    const from = block === 'trip' ? nav.trip.departure : nav.trip.arrival;
    const procs = (icao, kind) => (state.data.procedures[(icao || '').toUpperCase()] || { exits: [], entries: [] })[kind];
    const rows = [
      ['exit', from, procs(from, 'exits'), from ? `Which departure will you use from ${from}?` : ''],
      ['entry', b.arrival, procs(b.arrival, 'entries'), b.arrival ? `Which arrival will you use into ${b.arrival}?` : ''],
    ].filter(([, ad, list]) => ad && list.length && !(block === 'alternate' && !nav.trip.arrival));
    box.replaceChildren(...rows.map(([key, , list, question]) => {
      const row = document.createElement('div');
      row.className = 'proc-row';
      row.innerHTML = `<p>${esc(question)}</p>`;
      const btns = document.createElement('div');
      btns.className = 'proc-btns';
      // « No CTR exit » : allumé seulement une fois choisi (flag *None : rien de choisi ≠ aucune procédure)
      const none = `${key}None`;
      for (const [value, label] of [...list.map((n) => [n, n]), ['', key === 'exit' ? 'No CTR exit' : 'No CTR entry']]) {
        const on = value === '' ? b[key] === '' && Boolean(b[none]) : b[key] === value;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = `small ${on ? 'accent' : 'ghost'}`;
        btn.setAttribute('aria-pressed', String(on));
        if (value === '') { btn.innerHTML = '<span class="long">' + esc(label) + '</span><span class="short">None</span>'; btn.setAttribute('aria-label', label); }   // téléphone : « None »
        else btn.textContent = label;
        btn.addEventListener('click', () => {
          if (on) return;
          maps[dir]?.undo.push(JSON.stringify({ trip: nav.trip, alternate: nav.alternate }));
          b[key] = value;
          b[none] = value === '';
          routeChanged(dir);
        });
        btns.append(btn);
      }
      row.append(btns);
      return row;
    }));
    box.hidden = rows.length === 0;
  }
}

function refreshRouteSelects(dir) {
  const d = state.data;
  const nav = state.form[dir];
  const q = (sel) => inDir(dir, sel);
  const procs = (icao, kind) => (d.procedures[(icao || '').toUpperCase()] || { exits: [], entries: [] })[kind];
  const fill = (sel, values, current, emptyLabel) => {
    if (!sel) return;
    sel.replaceChildren(opt('', emptyLabel), ...values);
    sel.value = current;
    if (sel.value !== current) {                      // choix devenu impossible : on l'efface
      const [block, key] = sel.dataset.field.split('.');
      nav[block][key] = '';
      sel.value = '';
    }
  };
  const aerodromes = () => d.aerodromes.map((a) => opt(a.icao, a.name ? `${a.icao} — ${a.name}` : a.icao));
  for (const sel of q('select[data-kind="aerodrome"], select[data-kind="aerodrome-optional"]')) {
    const [block, key] = sel.dataset.field.split('.');
    fill(sel, aerodromes(), nav[block][key], sel.dataset.kind === 'aerodrome' ? 'Choose…' : 'None');
  }
  fill(q('[data-kind="exit"]')[0], procs(nav.trip.departure, 'exits').map((p) => opt(p)), nav.trip.exit, 'None');
  fill(q('[data-kind="entry"]')[0], procs(nav.trip.arrival, 'entries').map((p) => opt(p)), nav.trip.entry, 'None');
  fill(q('[data-kind="alt-exit"]')[0], procs(nav.trip.arrival, 'exits').map((p) => opt(p)), nav.alternate.exit, 'None');
  fill(q('[data-kind="alt-entry"]')[0], procs(nav.alternate.arrival, 'entries').map((p) => opt(p)), nav.alternate.entry, 'None');
  const from = q('[data-kind="alt-from"]')[0];
  if (from) from.value = nav.trip.arrival || '—';
}

function renderPoints(box, dir) {
  const [block] = box.dataset.field.split('.');
  const nav = state.form[dir];
  const list = nav[block].points;
  const max = state.data.maxTurningPoints;
  const rows = list.map((value, i) => {
    const row = document.createElement('div');
    row.className = 'tp';
    const sel = document.createElement('select');
    sel.dataset.path = `${dir}.${block}.points.${i}`;
    sel.setAttribute('aria-label', `Waypoint ${i + 1}`);
    sel.append(opt('', 'Choose…'), ...state.data.waypoints.map((p) => opt(p)));
    if (value && !state.data.waypoints.includes(value)) sel.append(opt(value));   // ville ou point CTR traversé, cliqué sur la carte
    sel.value = value;
    sel.addEventListener('change', () => { list[i] = sel.value; routeChanged(dir); });
    const del = document.createElement('button');
    del.type = 'button';
    del.className = 'icon';
    del.textContent = '×';
    del.setAttribute('aria-label', `Remove waypoint ${i + 1}`);
    del.addEventListener('click', () => { list.splice(i, 1); routeChanged(dir); });
    row.append(sel, del);
    return row;
  });
  const label = document.createElement('span');
  label.className = 'tp-label';
  label.textContent = block === 'trip' ? 'Waypoints' : 'Alternate waypoints';
  const add = document.createElement('button');
  add.type = 'button';
  add.className = 'ghost small add-point';
  add.textContent = '+ Add waypoint';
  add.disabled = list.length >= max;
  add.addEventListener('click', () => { list.push(''); renderPoints(box, dir); $$('select', box).at(-1)?.focus(); });
  box.replaceChildren(label, ...rows, add);
}

// ----- Suggestion d'un waypoint / d'une ville manquant (admin, onglet Messages) -----
function openSuggest() {
  const form = $('#suggestTemplate').content.firstElementChild.cloneNode(true);
  const place = $('#sgPlace', form);
  place.addEventListener('input', () => place.classList.remove('invalid'));
  NavModal.open({
    title: 'Suggest a waypoint or a town',
    text: 'Missing in the map or the lists? Tell us, it will be added as soon as possible.',
    content: form,
    actions: [
      { label: 'Cancel', value: false, kind: 'ghost' },
      { label: 'Send suggestion', value: true, kind: 'primary', async onClick(modal) {
        const msg = $('#sgNoteMsg', form);
        if (place.value.trim().length < 2) { place.classList.add('invalid'); place.focus(); return false; }
        modal.busy(true);
        try {
          const { status, data } = await apiRaw('suggest', { place: place.value.trim(), near: $('#sgNear', form).value, note: $('#sgNote', form).value });
          if (status !== 200) { msg.textContent = data.message || 'Please check the fields.'; return false; }
          flightMsg(`Thanks! "${place.value.trim()}" was sent, it will be added as soon as possible.`);
          return true;
        } catch (err) {
          msg.textContent = err.message;
          return false;
        } finally {
          modal.busy(false);
        }
      } },
    ],
  });
}

// ----- Carte : points publiés dans l'admin, cliqués dans l'ordre de vol pour tracer la route -----
// Départ, point de sortie CTR, waypoints, point d'entrée CTR, arrivée ; en mode « Alternate »,
// les clics vont au dégagement. Fond OpenStreetMap (ou OpenTopoMap pour le relief), centré sur Burgos.
const MAP_CENTER = [42.36, -3.62];
// Couleurs de la palette (1.6.0) : aérodrome crème cerclé de marine (comme un symbole de carte), points CTR / VFR bleu clair,
// points recommandés vert clair ; route ambre, dégagement en pointillé crème (encre en thème clair)
const PIN = { Aerodrome: ['#F1ECDF', 7, 'ad'], 'CTR point': ['#7FB2E5', 5, 'ctr'], Waypoint: ['#8BC79A', 6, 'wp'], Town: ['#9AA4B0', 5, 'wp'] };
const ROUTE_COLOR = '#E8AE48';
const altColor = () => (document.documentElement.classList.contains('is-dark') ? 'rgba(241, 236, 223, .8)' : '#182430');
const maps = {};                                      // dir -> { map, markers, line, mode, undo, fitted }
// Icônes au trait (même jeu que le CSS) : <i class="ic ic-NOM">
const ic = (n) => `<i class="ic ic-${n}" aria-hidden="true"></i>`;
const ICON_BTN = { Duplicate: 'copy', PDF: 'file', Delete: 'trash' };   // My flights : boutons d'icône (nom lu et en info-bulle)
const same = (a, b) => String(a || '').toUpperCase() === String(b || '').toUpperCase();

function pinStyle(p, inRoute) {
  const [color, r] = PIN[p.type] || PIN.Waypoint;
  return { radius: inRoute ? r + 2 : r, color: '#182430', weight: inRoute ? 3 : (p.type === 'Aerodrome' ? 2.5 : 1.5), fillColor: color, fillOpacity: 1 };
}

// Une seule carte pour l'aller et le retour (onglets Outbound / Inbound) : à côté du formulaire
// sur grand écran (colonne fixe), au-dessus des navs sur téléphone et tablette en portrait.
const WIDE = matchMedia('(min-width: 768px)');   // deux colonnes (carte à droite) dès la tablette
const MAP = { map: null, markers: new Map(), line: null, names: null };
let activeDir = 'outbound';

function buildMap() {
  const dock = $('#mapDock');
  const box = $('.map', dock);
  placeDock();
  if (!window.L || !state.data.map) { dock.hidden = true; return; }   // Leaflet non chargé : formulaire seul
  if (MAP.map) MAP.map.remove();                       // nouvelle connexion : carte reconstruite
  const map = L.map(box, { scrollWheelZoom: false, zoomSnap: 0.5, renderer: L.canvas({ tolerance: TOUCH ? 10 : 3 }) })
    .setView(MAP_CENTER, box.clientWidth < 500 ? 7 : 8);
  const osm = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 18, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
  });
  const topo = L.tileLayer('https://{s}.tile.opentopomap.org/{z}/{x}/{y}.png', {
    maxZoom: 17, subdomains: 'abc',
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors, SRTM &middot; <a href="https://opentopomap.org">OpenTopoMap</a> (CC-BY-SA)',
  });
  // Molette : seulement après un clic dans la carte, pour ne pas bloquer le défilement de la page
  map.on('click focus', () => map.scrollWheelZoom.enable());
  map.on('blur mouseout', () => map.scrollWheelZoom.disable());
  map.on('click', (e) => { peek(null); mapClickEmpty(e.latlng); });   // à côté des points : ville la plus proche
  map.attributionControl.setPrefix('<a href="https://leafletjs.com">Leaflet</a>');   // sans le drapeau : crédit sur une ligne
  map.attributionControl.addAttribution('&copy; <a href="https://www.geonames.org">GeoNames</a> (CC BY 4.0)');

  MAP.map = map;
  MAP.markers = new Map();
  MAP.names = L.layerGroup().addTo(map);                // noms des villes, sous la route et les points
  MAP.line = L.layerGroup().addTo(map);
  map.on('moveend', loadTownNames);
  for (const { dir } of NAVS) maps[dir] = { map, markers: MAP.markers, line: MAP.line, mode: 'trip', undo: [], fitted: false };
  for (const p of state.data.map.points) {
    const mk = L.circleMarker([p.lat, p.lon], { ...pinStyle(p, false), bubblingMouseEvents: false }).addTo(map);
    const kind = (PIN[p.type] || PIN.Waypoint)[2];
    mk.bindTooltip(p.name, { permanent: true, direction: 'right', offset: [7, 0], className: `pin-label pin-${kind}` });
    // Clic : ajoute ; clic droit (appui long au doigt) : retire — sur la nav de l'onglet ouvert
    mk.on('click', () => onMapClick(p));
    mk.on('contextmenu', (e) => { L.DomEvent.preventDefault(e.originalEvent); mapRemove(activeDir, p); });
    // Nom cliquable aussi (plus facile au doigt) ; waypoints et CTR : nom affiché au survol ou une fois cliqué
    const label = mk.getTooltip().getElement();
    if (label) {
      L.DomEvent.on(label, 'click', (e) => { L.DomEvent.stop(e); onMapClick(p); });
      L.DomEvent.on(label, 'contextmenu', (e) => { L.DomEvent.stop(e); mapRemove(activeDir, p); });
      mk.on('mouseover', () => label.classList.add('hover'));
      mk.on('mouseout', () => label.classList.remove('hover'));
    }
    MAP.markers.set(p.name.toUpperCase(), { mk, p, label });
  }

  // Appui long / clic droit sur le fond de carte : pas de menu du navigateur (retirer un point : sur le point lui-même)
  map.getContainer().addEventListener('contextmenu', (e) => e.preventDefault());

  const terrain = $('.map-terrain', dock);
  const setTerrain = (on) => {
    if (on) { map.removeLayer(osm); topo.addTo(map); } else { map.removeLayer(topo); osm.addTo(map); }
    terrain.setAttribute('aria-pressed', String(on));
    terrain.classList.toggle('on', on);
  };
  terrain.onclick = () => setTerrain(!map.hasLayer(topo));
  setTerrain(document.documentElement.dataset.ui === 'beta');   // version bêta : relief par défaut
  // ±1 zoom une fois par page, pas plus : OpenStreetMap et OpenTopoMap interdisent le téléchargement en masse des tuiles
  MAP.prefetch = () => {
    if (MAP.prefetched != null || !map.getContainer().clientWidth) return;   // carte de taille nulle : vue pas encore connue
    MAP.prefetched = 0;
    const layer = map.hasLayer(topo) ? topo : osm;
    const go = () => {
      const b = map.getBounds();
      const z0 = Math.round(map.getZoom());
      const s = layer.options.subdomains;
      for (const z of [z0 - 1, z0 + 1]) {
        if (z < 1 || z > layer.options.maxZoom) continue;
        const nw = map.project(b.getNorthWest(), z).divideBy(256).floor();
        const se = map.project(b.getSouthEast(), z).divideBy(256).floor();
        for (let x = Math.max(0, nw.x); x <= Math.min(2 ** z - 1, se.x); x++) {
          for (let y = Math.max(0, nw.y); y <= Math.min(2 ** z - 1, se.y); y++) {
            if (MAP.prefetched >= 80) return;
            new Image().src = L.Util.template(layer._url, { s: s[Math.abs(x + y) % s.length], x, y, z, r: '' });   // même adresse que Leaflet
            MAP.prefetched++;
          }
        }
      }
    };
    layer.isLoading() ? layer.once('load', go) : go();
  };
  setActiveDir('outbound');
  // La colonne fixe prend sa hauteur après la mise en page : carte recadrée sur la route une fois prête
  setTimeout(() => {
    map.invalidateSize();
    maps[activeDir].fitted = false;
    drawRoute(activeDir);
  }, 250);
}

// Dernier point cliqué : son nom reste affiché (même s'il n'entre pas dans la route) jusqu'au clic suivant
let peeked = null;
function peek(p) {
  peeked?.classList.remove('peek');
  peeked = p ? MAP.markers.get(p.name.toUpperCase())?.label || null : null;
  peeked?.classList.add('peek');
}

// Clic sur un point : il va à l'étape route ou dégagement en cours ; depuis une autre étape, on rouvre la route
function onMapClick(p) {
  peek(p);
  // version bêta : aux contrôles et à la signature, la carte se regarde seulement (la route ne change plus là)
  if (document.documentElement.dataset.ui === 'beta' && (wz.current === 'check' || wz.current === 'download')) return;
  const [dir, kind] = wz.current.split('-');
  if (!(kind === 'route' || kind === 'alternate')) {
    goTo(`${dir && state.form[dir] ? dir : 'outbound'}-route`);
  }
  mapPick(activeDir, p);
}

// Boutons de la carte : une seule fois (ils agissent sur la nav et le mode de l'étape en cours)
$('#mapDock .map-undo').addEventListener('click', () => {
  const last = maps[activeDir]?.undo.pop();
  if (!last) return;
  Object.assign(state.form[activeDir], JSON.parse(last));
  mapMsg(activeDir, '');
  routeChanged(activeDir);
});
// « Clear » : seulement la route de l'étape en cours (route ou dégagement). Le dégagement part de l'arrivée :
// effacer une route qui en a un efface les deux, après confirmation. « Undo » proposé juste après (8 s).
$('#mapDock .map-clear').addEventListener('click', async () => {
  const dir = activeDir;
  const nav = state.form[dir];
  const alt = maps[dir].mode === 'alternate';
  const both = !alt && Boolean(nav.alternate.arrival);
  if (both && !(await NavModal.confirm(`Your alternate (${nav.alternate.arrival}) starts from this route's arrival: it will be cleared too.`,
    { title: `Clear the ${dir} route and its alternate?`, ok: 'Clear both', danger: true }))) return;
  maps[dir].undo.push(JSON.stringify({ trip: nav.trip, alternate: nav.alternate }));
  if (!alt) nav.trip = emptyNav().trip;
  nav.alternate = emptyNav().alternate;
  routeChanged(dir);
  mapMsg(dir, `${DIR_NAME[dir]} ${alt ? 'alternate' : both ? 'route and alternate' : 'route'} cleared.`, true);
});

// Plein écran : le cadre de la carte posé sur tout l'écran (sorti de la page : rien au-dessus ne peut le rogner) ;
// « Close » ou Échap le remet à sa place
function setMapFull(on) {
  const dock = $('#mapDock');
  const btn = $('#mapDock .map-full');
  document.body.classList.toggle('map-full', on);
  btn.setAttribute('aria-pressed', String(on));
  btn.innerHTML = on ? '<i class="ic ic-x" aria-hidden="true"></i><span class="lbl">Close</span>' : '<i class="ic ic-expand" aria-hidden="true"></i><span class="lbl">Full screen</span>';
  btn.setAttribute('aria-label', on ? 'Close the full screen map' : 'Show the map full screen');
  if (on) {
    document.body.append(dock);
    MAP.map?.invalidateSize();
    loadTownNames();
  } else {
    placeDock();
  }
}
$('#mapDock .map-full').addEventListener('click', () => setMapFull(!document.body.classList.contains('map-full')));
document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && document.body.classList.contains('map-full') && !NavModal.busy()) setMapFull(false); });

// Grand écran : la carte dans la colonne de droite ; téléphone : dans l'étape route / dégagement en cours, cachée ailleurs
function placeDock() {
  if (document.body.classList.contains('map-full')) { MAP.map?.invalidateSize(); return; }   // plein écran : il y reste
  const [, kind] = wz.current.split('-');
  const mapStep = !$('#wizard').hidden && (kind === 'route' || kind === 'alternate');
  const view = document.body.dataset.view;
  // version bêta : bandeau aux étapes route, dégagement, contrôles et signature ; ailleurs dans le parcours, hors de l'écran (déjà chargée)
  const slot = document.documentElement.dataset.ui === 'beta'
    ? $(view !== 'wizard' ? '#mapPark' : mapStep || wz.current === 'check' || wz.current === 'download' ? '#bandSlot' : '#mapPreload')
    : WIDE.matches ? $('#dockSlot') : mapStep ? $('.map-slot', stepEl(wz.current)) : $('#mapPark');
  const dock = $('#mapDock');
  if (slot && dock.parentElement !== slot) slot.append(dock);
  if (!MAP.map) return;
  MAP.map.invalidateSize();
  loadTownNames();                                     // carte affichée ou redimensionnée : noms à jour
  if (maps[activeDir]) { maps[activeDir].fitted = false; drawRoute(activeDir); }
  if (slot?.id === 'mapPreload' || slot?.id === 'bandSlot') MAP.prefetch?.();   // après le cadrage : zooms voisins de la vue finale
}
WIDE.addEventListener('change', placeDock);

/** Nav montrée et modifiée par la carte (aller ou retour). */
function setActiveDir(dir) {
  if (!maps[dir]) return;
  if (activeDir !== dir && maps[dir]) maps[dir].fitted = false;
  activeDir = dir;
  $('#mapDock .map-undo').disabled = maps[dir].undo.length === 0;
  mapMsg(dir, '');
  drawRoute(dir);
}

/** Clics de la carte : route (« trip ») ou dégagement (« alternate »). */
function setMapMode(dir, mode) {
  if (!maps[dir]) return;
  maps[dir].mode = mode;
  if (dir === activeDir) $('#mapCtx').textContent = `${DIR_NAME[dir]} ${mode === 'alternate' ? 'alternate' : 'route'}`;   // titre fixe, le contexte dessous
}

// ----- Villes et villages (GeoNames, côté serveur) : clic à côté des points publiés, sur les étapes route et dégagement.
// Point publié à moins de SNAP_PX : il gagne ; sinon la ville la plus proche (rayon selon le zoom). Les villes prises
// sont gardées dans le brouillon (state.form.towns) pour redessiner la route, et ont leur propre repère sur la carte.
const SNAP_PX = 22;
function townMarker(t) {
  const key = t.name.toUpperCase();
  if (!MAP.map || MAP.markers.has(key)) return;
  const p = { name: t.name, lat: t.lat, lon: t.lon, type: 'Town' };
  const mk = L.circleMarker([p.lat, p.lon], { ...pinStyle(p, false), bubblingMouseEvents: false }).addTo(MAP.map);
  mk.bindTooltip(p.name, { permanent: true, direction: 'right', offset: [7, 0], className: 'pin-label pin-wp' });
  mk.on('click', () => onMapClick(p));
  mk.on('contextmenu', (e) => { L.DomEvent.preventDefault(e.originalEvent); mapRemove(activeDir, p); });
  const label = mk.getTooltip().getElement();
  if (label) {
    L.DomEvent.on(label, 'click', (e) => { L.DomEvent.stop(e); onMapClick(p); });
    mk.on('mouseover', () => label.classList.add('hover'));
    mk.on('mouseout', () => label.classList.remove('hover'));
  }
  MAP.markers.set(key, { mk, p, label });
}
// Noms des villes et villages dessinés par-dessus le fond (OpenStreetMap en montre peu avant le zoom 12) :
// plus de villages en zoomant, jamais deux noms l'un sur l'autre, un clic sur un nom l'ajoute à la route
let namesTimer = 0;
function loadTownNames() {
  clearTimeout(namesTimer);
  namesTimer = setTimeout(async () => {
    const map = MAP.map;
    if (!map || !map.getContainer().clientWidth) return;
    if (Math.round(map.getZoom()) < 8) { MAP.names.clearLayers(); return; }   // de très loin : trop de noms, rien
    const b = map.getBounds();
    const q = `towns&s=${b.getSouth().toFixed(3)}&w=${b.getWest().toFixed(3)}&n=${b.getNorth().toFixed(3)}&e=${b.getEast().toFixed(3)}&z=${Math.round(map.getZoom())}`;
    let towns;
    try { towns = (await api(q)).towns; } catch (e) { return; }
    const boxes = [];
    const hit = (r) => boxes.some((o) => r.x < o.x + o.w && r.x + r.w > o.x && r.y < o.y + o.h && r.y + r.h > o.y);
    // Points publiés et villes déjà prises : leurs repères ont leur propre nom
    for (const x of MAP.markers.values()) { const p = map.latLngToContainerPoint([x.p.lat, x.p.lon]); boxes.push({ x: p.x - 4, y: p.y - 7, w: 8 + x.p.name.length * 6.5, h: 14 }); }
    MAP.names.clearLayers();
    for (const [name, lat, lon, rank] of towns) {
      if (MAP.markers.has(name.toUpperCase())) continue;
      const p = map.latLngToContainerPoint([lat, lon]);
      const w = name.length * (rank === 0 ? 7.6 : 6.4) + 6;
      const r = { x: p.x - w / 2, y: p.y - 8, w, h: 16 };
      if (hit(r)) continue;
      boxes.push(r);
      const label = L.marker([lat, lon], {
        icon: L.divIcon({ className: `town-name r${rank}`, html: `<span>${esc(name)}</span>`, iconSize: null }),
        bubblingMouseEvents: false, keyboard: false, title: `${name}: click to add as a waypoint`,
      });
      label.on('click', () => {
        state.form.towns = { ...(state.form.towns || {}), [name.toUpperCase()]: { name, lat, lon } };
        townMarker({ name, lat, lon });
        onMapClick({ name, lat, lon, type: 'Town' });
        loadTownNames();
      });
      label.addTo(MAP.names);
    }
  }, 250);
}

async function mapClickEmpty(latlng) {
  const [, kind] = wz.current.split('-');
  if ($('#wizard').hidden || !(kind === 'route' || kind === 'alternate')) return;
  const map = MAP.map;
  const px = (lat, lon) => map.latLngToContainerPoint(latlng).distanceTo(map.latLngToContainerPoint([lat, lon]));   // recalculé : la carte a pu bouger pendant la requête
  let near = null;
  for (const x of MAP.markers.values()) {
    const d = px(x.p.lat, x.p.lon);
    if (d <= SNAP_PX * 2 && (!near || d < near[0])) near = [d, x.p];
  }
  if (near && near[0] <= SNAP_PX) { onMapClick(near[1]); return; }
  const mPerPx = 40075016.686 * Math.cos(latlng.lat * Math.PI / 180) / 2 ** (map.getZoom() + 8);
  try {
    const { status, data } = await apiRaw('town', { lat: latlng.lat, lon: latlng.lng, radiusNm: Math.max(0.3, (SNAP_PX * 2 * mPerPx) / 1852) });
    if (status !== 200 || !data.town) { mapMsg(activeDir, 'No town or village there: click closer to one, or zoom in.'); return; }
    const t = data.town;
    // point publié dans le même rayon et au moins aussi près que le village : il gagne, le village n'est pas ajouté
    if (near && px(near[1].lat, near[1].lon) <= px(t.lat, t.lon)) { onMapClick(near[1]); return; }
    state.form.towns = { ...(state.form.towns || {}), [t.name.toUpperCase()]: { name: t.name, lat: t.lat, lon: t.lon } };
    townMarker(t);
    onMapClick({ name: t.name, lat: t.lat, lon: t.lon, type: 'Town' });
  } catch (e) { /* hors ligne : rien */ }
}

/** Message sous la carte ; sans texte, la consigne de ce qu'il reste à cliquer. undo : bouton « Undo » pendant 8 s. */
let mapNote = '';
let mapNoteTimer = 0;
function mapMsg(dir, text, undo = false) {
  if (dir !== activeDir) return;
  mapNote = text;
  clearTimeout(mapNoteTimer);
  paintMapMsg();
  if (!undo) return;
  const b = document.createElement('button');
  b.type = 'button';
  b.className = 'link';
  b.textContent = 'Undo';
  b.addEventListener('click', () => $('#mapDock .map-undo').click());
  $('#mapDock .map-msg').append(' ', b);
  mapNoteTimer = setTimeout(() => mapMsg(dir, ''), 8000);
}
function paintMapMsg() {
  $('#mapDock .map-msg').textContent = mapNote || mapHint(activeDir);
}
function mapHint(dir) {
  const nav = state.form[dir];
  const kind = wz.current.split('-')[1];
  if (!nav || !(kind === 'route' || kind === 'alternate')) {
    return state.form.outbound.trip.departure ? 'Click the map to change your route.' : 'Click the map to start your route.';
  }
  const remove = `Remove a point with × on its chip${TOUCH ? ' or a long press' : ' or a right-click'}.`;
  if (maps[dir]?.mode === 'alternate') {
    return !nav.alternate.arrival ? `Click your alternate aerodrome (from ${nav.trip.arrival || 'your destination'}).`
      : `Add waypoints to the alternate if you need them: they go before ${nav.alternate.arrival}. ${remove}`;
  }
  return !nav.trip.departure ? 'Click your departure aerodrome.'
    : !nav.trip.arrival ? 'Click your arrival aerodrome.'
    : `Add your waypoints in flying order: each one goes before ${nav.trip.arrival}. ${remove}`;
}

async function mapPick(dir, p) {
  const m = maps[dir];
  const nav = state.form[dir];
  const via = await flyThrough(nav, p, m.mode);
  if (via === null) return;
  const before = JSON.stringify({ trip: nav.trip, alternate: nav.alternate });
  mapMsg(dir, pickPoint(nav, p, m.mode, via));
  if (JSON.stringify({ trip: nav.trip, alternate: nav.alternate }) === before) return;
  m.undo.push(before);
  routeChanged(dir);
}

// Procédure CTR contenant le point ; de préférence celle dont c'est le point extérieur
// (dernier point de la sortie, premier de l'entrée : points dans l'ordre de vol)
function procedureFor(airfield, kind, point) {
  const list = state.data.map.procedures.filter((r) => same(r.airfield, airfield) && r.kind === kind && r.points.some((x) => same(x, point)));
  const outer = list.find((r) => same(kind === 'exit' ? r.points.at(-1) : r.points[0], point));
  return (outer || list[0])?.name || '';
}

/**
 * Point CTR d'un terrain qui n'est ni le départ ni l'arrivée : l'élève dit s'il traverse la CTR (point tournant)
 * ou s'il y entre pour atterrir. true = traverse, false = atterrit ou sans question, null = fenêtre fermée.
 */
async function flyThrough(nav, p, mode) {
  const t = nav.trip;
  const block = mode === 'alternate' ? nav.alternate : t;
  const from = mode === 'trip' ? t.departure : t.arrival;
  if (p.type !== 'CTR point' || !from || same(p.airfield, from) || same(p.airfield, block.arrival)) return false;
  if (!procedureFor(p.airfield, 'entry', p.name)) return true;   // pas sur une entrée : seulement traversée
  const v = await NavModal.open({
    title: `${p.name} is on the ${p.airfield} CTR`,
    text: `Do you fly through the ${p.airfield} CTR, or enter it to land at ${p.airfield}?`,
    actions: [
      { label: `Land at ${p.airfield}`, value: 'land', kind: 'ghost' },
      { label: 'Fly through (waypoint)', value: 'via', kind: 'primary' },
    ],
  });
  return v === 'via' ? true : v === 'land' ? false : null;
}

/** Ajoute le point cliqué à la route (ou au dégagement) ; renvoie un message si le clic est refusé. */
function pickPoint(nav, p, mode, via = false) {
  const t = nav.trip;
  const block = mode === 'alternate' ? nav.alternate : t;
  if (mode === 'alternate' && !t.arrival) return 'Choose the arrival first, then the alternate.';
  if (p.type === 'Aerodrome') {
    if (mode === 'trip' && !t.departure) t.departure = p.name;
    else block.arrival = p.name;                       // même aérodrome que le départ : nav locale
    return '';
  }
  if (p.type === 'CTR point' && !via) {
    const from = mode === 'trip' ? t.departure : t.arrival;
    const exit = procedureFor(p.airfield, 'exit', p.name);
    const entry = procedureFor(p.airfield, 'entry', p.name);
    if (mode === 'trip' && !t.departure && exit) { t.departure = p.airfield; t.exit = exit; return ''; }
    const leaving = same(p.airfield, from) && !block.exit && block.points.filter(Boolean).length === 0;
    if (leaving && exit) { block.exit = exit; return ''; }
    if (entry) { block.arrival = p.airfield; block.entry = entry; return ''; }
    if (same(p.airfield, from) && exit) { block.exit = exit; return ''; }
    return `${p.name} is not on a CTR ${same(p.airfield, from) ? 'exit' : 'entry'} of ${p.airfield}.`;
  }
  const points = block.points.filter(Boolean);
  if (points.length && same(points.at(-1), p.name)) return '';
  if (points.length >= state.data.maxTurningPoints) return `${state.data.maxTurningPoints} waypoints maximum.`;
  block.points = [...points, p.name];
  return '';
}

// Route modifiée (carte, pastilles, listes) : listes, pastilles, étapes et vérification
function routeChanged(dir) {
  refreshRouteSelects(dir);
  for (const box of inDir(dir, '.points')) renderPoints(box, dir);
  if (dir === 'outbound') prefillInbound();
  renderChips(dir);
  renderAltStep(dir);
  if (dir === activeDir) { $('#mapDock .map-undo').disabled = (maps[dir]?.undo.length ?? 0) === 0; paintMapMsg(); }
  drawRoute(dir);
  refreshWizard();
  scheduleCheck(0);
}

// Points d'une procédure CTR dans l'ordre de vol
function procedurePoints(airfield, kind, name) {
  if (!airfield || !name) return [];
  return state.data.map.procedures.find((r) => same(r.airfield, airfield) && r.kind === kind && same(r.name, name))?.points || [];
}

// Points de la route dans l'ordre de vol, tirés du formulaire (tracé dès le premier clic, sans attendre l'arrivée)
function routeNames(nav) {
  const t = nav.trip;
  const al = nav.alternate;
  const trip = [t.departure, ...procedurePoints(t.departure, 'exit', t.exit), ...t.points,
    ...procedurePoints(t.arrival, 'entry', t.entry), t.arrival];
  const alt = !t.arrival ? [] : [t.arrival, ...procedurePoints(t.arrival, 'exit', al.exit), ...al.points,
    ...procedurePoints(al.arrival, 'entry', al.entry), al.arrival];
  return [trip.filter(Boolean), alt.filter(Boolean)];
}

/** Retire le point (clic droit / appui long) de la route ou du dégagement ; d'abord dans le mode en cours. */
function removePoint(nav, p, mode) {
  const blocks = mode === 'alternate' ? [nav.alternate, nav.trip] : [nav.trip, nav.alternate];
  for (const b of blocks) {
    const isTrip = b === nav.trip;
    const from = isTrip ? nav.trip.departure : nav.trip.arrival;
    if (same(b.arrival, p.name)) { b.arrival = ''; b.entry = ''; return true; }
    if (procedurePoints(b.arrival, 'entry', b.entry).some((x) => same(x, p.name))) { b.entry = ''; return true; }
    const i = b.points.findLastIndex((x) => same(x, p.name));
    if (i >= 0) { b.points = b.points.filter((_, k) => k !== i); return true; }
    if (procedurePoints(from, 'exit', b.exit).some((x) => same(x, p.name))) { b.exit = ''; return true; }
    if (isTrip && same(b.departure, p.name)) { b.departure = ''; b.exit = ''; return true; }
  }
  return false;
}

function mapRemove(dir, p) {
  if (document.documentElement.dataset.ui === 'beta' && (wz.current === 'check' || wz.current === 'download')) return;   // version bêta : carte à regarder seulement là
  const m = maps[dir];
  const nav = state.form[dir];
  const before = JSON.stringify({ trip: nav.trip, alternate: nav.alternate });
  if (!removePoint(nav, p, m.mode)) return;
  m.undo.push(before);
  mapMsg(dir, '');
  routeChanged(dir);
}

function drawRoute(dir) {
  const m = maps[dir];
  if (!m || dir !== activeDir) return;                // la carte montre l'onglet ouvert
  for (const t of Object.values(state.form.towns || {})) townMarker(t);   // villes d'un brouillon ou d'un vol rouvert
  m.line.clearLayers();
  const pos = (name) => m.markers.get(String(name).toUpperCase());
  // Route en orange ; dégagement en violet (trait pointillé, points et noms) : un point des deux reste orange
  const used = new Set();
  const usedAlt = new Set();
  const [tripNames, altNames] = routeNames(state.form[dir]);
  const path = (names, set) => names.map(pos).filter(Boolean).map((x) => { set.add(x); return [x.p.lat, x.p.lon]; });
  const all = [];
  for (const [names, set, color, style] of [[tripNames, used, ROUTE_COLOR, {}], [altNames, usedAlt, altColor(), { dashArray: '7 8' }]]) {
    const pts = path(names, set);
    if (pts.length < 2) continue;
    L.polyline(pts, { color: '#182430', weight: 9, opacity: .35, interactive: false, ...style }).addTo(m.line);   // bord sombre : lisible sur le relief
    L.polyline(pts, { color: '#FFFFFF', weight: 7, opacity: .8, interactive: false, ...style }).addTo(m.line);
    L.polyline(pts, { color, weight: 4, interactive: false, ...style }).addTo(m.line);
    all.push(...pts);
  }
  // Noms des points de la route un coup à droite, un coup à gauche : deux points proches ne se cachent plus
  const order = new Map();
  [...tripNames, ...altNames].map(pos).filter(Boolean).forEach((x, i) => { if (!order.has(x)) order.set(x, i); });   // rang sur la route d'abord
  for (const x of m.markers.values()) {
    const tip = x.mk.getTooltip();
    const left = order.has(x) && order.get(x) % 2 === 1;
    if (tip && (tip.options.direction === 'left') !== left) {
      tip.options.direction = left ? 'left' : 'right';
      tip.options.offset = [left ? -7 : 7, 0];
      tip.update();
    }
  }
  for (const x of m.markers.values()) {
    const trip = used.has(x);
    const alt = !trip && usedAlt.has(x);
    x.mk.setStyle({ ...pinStyle(x.p, trip || alt), ...(alt ? { color: altColor(), dashArray: '3 3' } : { dashArray: null }) });
    if (trip || alt) x.mk.bringToFront();
    x.label?.classList.toggle('sel', trip);
    x.label?.classList.toggle('sel-alt', alt);
  }
  // Route déjà là à l'ouverture (brouillon, fichier) : on la cadre une fois
  if (!m.map.getContainer().clientWidth) return;      // carte cachée (retour) : cadrée quand elle s'affiche
  if (!m.fitted && all.length > 1) {
    // Dégagement à choisir : la route et les 3 aérodromes les plus proches de l'arrivée dans le cadre
    const arr = pos(state.form[dir].trip.arrival)?.p;
    const near = !arr || m.mode !== 'alternate' || state.form[dir].alternate.arrival ? []
      : state.data.map.points.filter((p) => p.type === 'Aerodrome' && !same(p.name, arr.name))
        .map((p) => [Math.hypot(p.lat - arr.lat, (p.lon - arr.lon) * Math.cos(arr.lat * Math.PI / 180)), p])
        .sort((a, b) => a[0] - b[0]).slice(0, 3).map(([, p]) => [p.lat, p.lon]);
    const frame = [...all, ...near];
    // Téléphone : la carte a pu être posée dans une étape encore cachée (question « dégagement ? ») et mesurée à 0 :
    // on la remesure avant de cadrer, sinon elle zoome sur un coin vide
    m.map.invalidateSize({ pan: false });
    m.map.fitBounds(frame, { padding: [40, 40], maxZoom: 10 });
  }
  m.fitted = true;
}

// ----- Branches -----
function legKeys(legs) {
  const seen = {};
  return legs.map((l) => {
    const base = `${l.from}>${l.to}`;
    seen[base] = (seen[base] || 0) + 1;
    return `${base}#${seen[base]}`;
  });
}
function legValue(dir, leg) {
  const key = leg._key;
  state.legValues[dir][key] ??= { altitude: '', windDir: '', windSpeed: '' };
  const v = state.legValues[dir][key];
  v.fuelMode = '';                                    // débit toujours automatique (phase de vol), même pour un ancien brouillon
  return v;
}

// Altitude conseillée par la règle semi-circulaire espagnole (route magnétique) : vers le sud (090°–269°) impair + 500,
// vers le nord (270°–089°) pair + 500
// (règle confirmée par l'école : pré-remplissage 5500 / 6500, rappel de la règle si la saisie s'en écarte, sans alerte)
const hasMc = (leg) => leg.mc !== null && leg.mc !== undefined;
const semiOdd = (leg) => { const mc = ((Number(leg.mc) % 360) + 360) % 360; return mc >= 90 && mc < 270; };
const semiTip = (leg) => (!hasMc(leg) ? '' : semiOdd(leg) ? 'odd + 500' : 'even + 500');
const semiLevels = (leg) => (semiOdd(leg) ? '3500 / 5500 / 7500' : '4500 / 6500');
/** Altitude saisie (« 5500 » ou « FL75 ») conforme à la règle ? null : rien à juger (vide, illisible, route inconnue). */
function semiOk(leg, raw) {
  const s = String(raw ?? '').trim().toUpperCase();
  const ft = s.startsWith('FL') ? Number(s.slice(2)) * 100 : Number(s);
  if (!hasMc(leg) || s === '' || !Number.isFinite(ft)) return null;
  return ft % 1000 === 500 && (Math.floor(ft / 1000) % 2 === 1) === semiOdd(leg);
}
/** Numéro affiché : 1, 2… sur la route, A1, A2… dans le tableau du dégagement (chaque tableau commence à 1). */
const legNo = (dir, leg) => (leg.alternate ? `A${(state.legs[dir] || []).filter((l) => l.alternate).indexOf(leg) + 1}` : String(leg.n));
const legsHead = () => {
  const head = document.createElement('div');
  head.className = 'legs-head';
  head.setAttribute('aria-hidden', 'true');
  head.innerHTML = '<span>#</span><span>From → To</span><span>Mag track</span><span>Altitude</span><span class="wcol">Wind °</span><span class="wcol">Wind kt</span>';
  return head;
};

/**
 * Branche d'une procédure CTR : altitude de la carte VAC saisie dans l'admin (sortie, entrée, dernière branche vers
 * le terrain), null si la carte ne la donne pas (à voir sur la carte) ; undefined = en route (règle semi-circulaire).
 */
function vacAltitude(dir, leg) {
  const nav = state.form[dir];
  const procs = state.data.map?.procedures || [];
  const proc = (ad, kind, name) => (name ? procs.find((r) => same(r.airfield, ad) && r.kind === kind && same(r.name, name)) : null);
  const has = (p, name) => Boolean(p) && p.points.some((x) => same(x, name));
  const [dep, exit, arr, entry] = leg.alternate
    ? [nav.trip.arrival, proc(nav.trip.arrival, 'exit', nav.alternate.exit), nav.alternate.arrival, proc(nav.alternate.arrival, 'entry', nav.alternate.entry)]
    : [nav.trip.departure, proc(nav.trip.departure, 'exit', nav.trip.exit), nav.trip.arrival, proc(nav.trip.arrival, 'entry', nav.trip.entry)];
  if (exit && (same(leg.from, dep) || has(exit, leg.from)) && has(exit, leg.to)) return exit.alt ?? null;    // sortie CTR
  if (entry && has(entry, leg.from) && same(leg.to, arr)) return entry.final ?? entry.alt ?? null;          // dernière branche
  if (entry && has(entry, leg.to)) return entry.alt ?? (has(entry, leg.from) ? null : undefined);          // vers l'entrée CTR (en route sans altitude VAC)
  if (same(leg.to, arr)) return null;                                                                       // arrivée directe : à voir sur la carte
  return undefined;
}
/** Branche en route avec une altitude saisie qui ne suit pas la règle semi-circulaire. */
const semiBad = (dir, leg) => vacAltitude(dir, leg) === undefined && semiOk(leg, legValue(dir, leg).altitude) === false;

/**
 * Altitudes pré-remplies, seulement sur les branches vides (jamais par-dessus une valeur de l'élève) :
 * dans une procédure CTR, celles de la carte VAC (vacAltitude), sinon laissées vides ;
 * en route, règle semi-circulaire : impair + 500 → 5500 ft, pair + 500 → 6500 ft.
 * @return {boolean} au moins une branche remplie
 */
function prefillAltitudes(dir, legs) {
  let changed = false;
  for (const leg of legs) {
    const v = legValue(dir, leg);
    if (String(v.altitude ?? '') !== '') continue;
    const vac = vacAltitude(dir, leg);
    const alt = vac !== undefined ? vac : hasMc(leg) ? (semiOdd(leg) ? 5500 : 6500) : null;
    if (alt === null || alt === undefined) continue;
    v.altitude = String(alt);
    changed = true;
  }
  return changed;
}

function renderLegs(dir, legs) {
  const boxes = { trip: inDir(dir, '[data-legs="trip"]')[0], alternate: inDir(dir, '[data-legs="alternate"]')[0] };
  if (!boxes.trip) return;
  const perLeg = Boolean(state.form[dir].wind.perLeg);
  for (const b of Object.values(boxes)) b?.classList.toggle('show-wind', perLeg);
  if (!legs || legs.length === 0) {
    state.legSig[dir] = '';
    boxes.trip.innerHTML = '<p class="hint empty">Choose the departure and the arrival on the map to see the legs.</p>';
    boxes.alternate?.replaceChildren();
    renderAltStep(dir);
    return;
  }
  legKeys(legs).forEach((k, i) => { legs[i]._key = k; });
  if (prefillAltitudes(dir, legs)) state.altPrefilled = true;
  const sig = legs.map((l) => l._key).join('|');
  if (sig === state.legSig[dir]) {                    // même route : on ne touche pas aux champs
    for (const leg of legs) {
      const small = inDir(dir, `[data-leg="${leg.n}"] .names small`)[0];
      if (small) small.textContent = legCaption(leg);
      const mc = inDir(dir, `[data-leg="${leg.n}"] .mc`)[0];
      if (mc) mc.textContent = track(leg);
    }
    paintSemi();
    return;
  }
  state.legSig[dir] = sig;
  // Nouvelles branches : le vent de la nav y est recopié
  const w = state.form[dir].wind;
  for (const leg of legs) {
    const v = legValue(dir, leg);
    if (v.windDir === '' && w.dir !== '') v.windDir = w.dir;
    if (v.windSpeed === '' && w.speed !== '') v.windSpeed = w.speed;
  }
  const rows = legs.map((leg) => {
    const v = legValue(dir, leg);
    const row = document.createElement('div');
    row.className = 'leg' + (leg.alternate ? ' alt' : '');
    row.dataset.leg = leg.n;
    const p = `${dir}.legs.${leg.n}`;
    row.innerHTML = `
      <span class="n">${legNo(dir, leg)}</span>
      <span class="names"></span>
      <span class="mc-cell"><span class="mc" title="Magnetic track"></span><small class="semi-tip" id="semi-${dir}-${leg.n}"></small></span>
      <input class="f-alt" list="altChoices" autocomplete="off" placeholder="e.g. 5500" data-path="${p}.altitude" aria-label="Altitude leg ${legNo(dir, leg)}" aria-describedby="semi-${dir}-${leg.n}" />
      <span class="unit w-dir-cell"><input class="f-dir" type="number" min="0" max="360" inputmode="numeric" placeholder="Wind" data-path="${p}.windDir" aria-label="Wind direction leg ${legNo(dir, leg)}" /><i>°</i></span>
      <span class="unit w-spd-cell"><input class="f-spd" type="number" min="0" max="99" inputmode="numeric" placeholder="Speed" data-path="${p}.windSpeed" aria-label="Wind speed leg ${legNo(dir, leg)}" /><i>kt</i></span>`;
    const names = $('.names', row);
    names.textContent = `${leg.from} → ${leg.to}`;
    const small = document.createElement('small');
    small.textContent = legCaption(leg);
    names.append(small);
    $('.mc', row).textContent = track(leg);
    $('.semi-tip', row).textContent = semiTip(leg);
    for (const [cls, field] of [['f-alt', 'altitude'], ['f-dir', 'windDir'], ['f-spd', 'windSpeed']]) {
      const el = $(`.${cls}`, row);
      el.value = v[field] ?? '';
      el.addEventListener('input', () => { v[field] = el.value; if (field === 'altitude') paintSemi(); scheduleCheck(); });
      el.addEventListener('change', () => { v[field] = el.value; touch(el.dataset.path); scheduleCheck(); });
      el.addEventListener('blur', () => touch(el.dataset.path));
    }
    if (TOUCH) altitudeSelect($('.f-alt', row), v);
    return row;
  });
  boxes.trip.replaceChildren(legsHead(), ...rows.filter((r) => !r.classList.contains('alt')));
  const altRows = rows.filter((r) => r.classList.contains('alt'));
  boxes.alternate?.replaceChildren(...(altRows.length ? [legsHead(), ...altRows] : []));
  const sheets = Math.max(0, ...legs.map((l) => l.sheet ?? 0));
  if (sheets > 1) {
    const info = document.createElement('p');
    info.className = 'hint';
    info.textContent = `${legs.length} legs: the navlog continues over ${sheets} sheets (14 legs per sheet, the alternate starts its own).`;
    (boxes.alternate || boxes.trip).append(info);
  }
  renderAltStep(dir);
  paintErrors();
}
// Téléphone / tablette : liste déroulante des altitudes (plus facile au doigt) ; « Other… » rend la saisie libre
const TOUCH = matchMedia('(pointer: coarse)').matches;
function altitudeSelect(input, v) {
  const sel = document.createElement('select');
  sel.className = 'f-alt';
  sel.dataset.path = input.dataset.path;
  sel.setAttribute('aria-label', input.getAttribute('aria-label'));
  sel.setAttribute('aria-describedby', input.getAttribute('aria-describedby'));
  const choices = state.data.altitudeChoices.map(String);
  const cur = String(v.altitude ?? '');
  sel.append(opt('', 'Choose…'), ...(cur && !choices.includes(cur) ? [opt(cur)] : []), ...choices.map((a) => opt(a)), opt('__other', 'Other…'));
  sel.value = cur;
  sel.addEventListener('change', () => {
    if (sel.value === '__other') {
      v.altitude = '';
      input.value = '';
      sel.replaceWith(input);                         // le champ d'origine garde ses écouteurs
      input.focus();
      scheduleCheck();
      return;
    }
    v.altitude = sel.value;
    touch(sel.dataset.path);
    scheduleCheck();
  });
  sel.addEventListener('blur', () => touch(sel.dataset.path));
  input.replaceWith(sel);
}

// Route magnétique de la branche (règle semi-circulaire), « 047° »
const track = (leg) => (leg.mc === null || leg.mc === undefined ? '—' : `${String(leg.mc).padStart(3, '0')}°`);

function legCaption(leg) {
  return [leg.alternate ? 'Alternate' : '', leg.sheet ? `sheet ${leg.sheet}` : '', leg.phase ? leg.phase.toLowerCase() : '']
    .filter(Boolean).join(' · ');
}

// ----- Vérification par le serveur -----
function payload() {
  const nav = (dir) => {
    const n = state.form[dir];
    return {
      departureTime: n.departureTime,
      trip: { ...n.trip, points: n.trip.points.filter(Boolean) },
      alternate: { ...n.alternate, points: n.alternate.points.filter(Boolean) },
      legs: (state.legs[dir] || []).map((leg) => ({ ...legValue(dir, leg) })),
    };
  };
  const { email, studentCodeAuto, notamAuto, ...flight } = state.form.flight;   // champs internes à la page
  return { flight, outbound: nav('outbound'), inbound: nav('inbound') };
}

function scheduleCheck(delay = 350) {
  clearTimeout(state.timer);
  saveDraft();
  state.timer = setTimeout(() => { state.timer = 0; runCheck(); }, delay);
}

// « Next » attend la dernière vérification du serveur (erreurs à jour)
let checkWaiters = [];
function whenChecked() {
  if (!state.timer && !state.inFlight) return Promise.resolve();
  return new Promise((resolve) => checkWaiters.push(resolve));
}
function checkSettled() {
  if (state.timer || state.inFlight) return;
  const waiting = checkWaiters;
  checkWaiters = [];
  for (const r of waiting) r();
}

async function runCheck() {
  const seq = ++state.checkSeq;
  state.inFlight = true;
  let res;
  try {
    res = await api('check', payload());
  } catch (err) {
    if (seq === state.checkSeq) { state.inFlight = false; checkSettled(); }
    if (!err.gate) $('#pending').textContent = err.message;
    return;
  }
  if (seq !== state.checkSeq) return;                // réponse périmée
  state.inFlight = false;
  let reroute = false;
  for (const { dir } of NAVS) {
    const before = state.legSig[dir];
    state.legs[dir] = res.legs[dir];
    renderLegs(dir, res.legs[dir]);
    drawRoute(dir);
    if (state.legSig[dir] !== before) reroute = true;
  }
  if (state.altPrefilled) { state.altPrefilled = false; reroute = true; }   // altitudes pré-remplies : TOC / TOD à placer
  // La route a changé : on revérifie avec les valeurs des nouvelles branches
  if (reroute) { scheduleCheck(0); return; }
  state.errors = res.errors || {};
  renderStatus(res);
  refreshWizard();
  refreshStepMsg();
  checkSettled();
}

function touch(path) {
  state.touched.add(path);
  paintErrors();
}

function paintErrors() {
  for (const el of $$('#app [data-path]').filter((e) => !e.closest('#stdPanel'))) {   // fiche standard : ses propres erreurs
    const path = el.dataset.path;
    const msg = state.errors[path] || (path === 'flight.notam' ? stepProblems('flight')[0] : '');   // n° NOTAM : règle de la page
    const show = Boolean(msg) && (state.showAll || state.touched.has(path));
    el.classList.toggle('invalid', show);
    el.title = show ? msg : '';
    if (show) el.setAttribute('aria-invalid', 'true'); else el.removeAttribute('aria-invalid');
    // Le message sous « Next » de l'étape décrit le champ (lecteurs d'écran)
    const sec = el.closest('.wz[data-step]');
    const box = sec && $('.wz-msg', sec);
    if (box) {
      box.id ||= `wzMsg-${sec.dataset.step}`;
      if (show && !el.hasAttribute('aria-describedby')) el.setAttribute('aria-describedby', box.id);
      else if (!show && el.getAttribute('aria-describedby') === box.id) el.removeAttribute('aria-describedby');
    }
  }
  paintSemi();
}

/** Altitudes hors règle semi-circulaire : règle rappelée en couleur sous la route magnétique, sans alerte (l'élève peut avoir une raison). */
function paintSemi() {
  for (const { dir } of NAVS) {
    for (const leg of state.legs[dir] || []) {
      const tip = $(`#semi-${dir}-${leg.n}`);
      if (!tip) continue;
      const off = semiBad(dir, leg);
      tip.textContent = off ? `${semiTip(leg)}: ${semiLevels(leg)}` : semiTip(leg);
      tip.classList.toggle('off', off);
    }
  }
}

function renderStatus(res) {
  paintErrors();
  const list = $('#alerts');
  list.replaceChildren(...res.alerts.map((a) => { const li = document.createElement('li'); li.textContent = a; return li; }));
  const missing = Object.keys(state.errors).length;
  if (res.alerts.length === 0 && res.ready) {
    const li = document.createElement('li');
    li.className = 'ok';
    li.textContent = 'Weights, balance and fuel within limits.';
    list.append(li);
  }
  $('#pending').textContent = missing ? `${missing} field${missing > 1 ? 's' : ''} still to fill or correct.` : '';
  state.checked = true;
  state.lastCheck = res;
  state.ready = Boolean(res.ready);
  state.alerts = res.alerts;
  refreshButtons();
  renderSummary(res, missing);
  renderBackPanel();
}

// ----- Résumé du vol : colonne de droite (grand écran), barre en bas (téléphone) -----
const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
const hm = (min) => (min === null || min === undefined ? '—' : `${Math.floor(min / 60)}h${String(Math.round(min % 60)).padStart(2, '0')}`);
const num = (v, d = 0) => (v === null || v === undefined ? '—' : Number(v).toFixed(d));

function renderSummary(res, missing) {
  const blocks = [];
  let bar = '';
  const legsDone = [];
  for (const { dir, title } of NAVS) {
    const s = res.summary?.[dir];
    if (!s) continue;
    const t = state.form[dir].trip;
    const alt = state.form[dir].alternate.arrival;
    const fuel = s.fuelOk === null ? '' : s.fuelOk
      ? `<li class="ok">Fuel OK: ${num(s.onBoardL, 1)} L on board, ${num(s.requiredL, 1)} L required</li>`
      : `<li class="bad">Fuel short: ${num(s.onBoardL, 1)} L on board, ${num(s.requiredL, 1)} L required</li>`;
    const mass = s.massOk === null ? '' : `<li class="${s.massOk && s.cgOk ? 'ok' : 'bad'}">${s.massOk ? 'Mass within limits' : 'Over the maximum mass'} · ${s.cgOk ? 'CG within limits' : 'CG out of limits'}</li>`;
    blocks.push(`<div class="sum-dir">
      <p class="sum-route"><b>${esc(title.replace(' (return)', ''))}</b> ${esc(t.departure)} → ${esc(t.arrival)}${alt ? ` <span>alt ${esc(alt)}</span>` : ''}</p>
      <dl class="sum-grid">
        <div><dt>Distance</dt><dd>${num(s.distNm)}<small> NM</small></dd></div>
        <div><dt>Time</dt><dd>${hm(s.timeMin)}</dd></div>
        <div><dt>Trip fuel</dt><dd>${s.timeMin === null ? '—' : num(s.tripL, 1)}<small> L</small></dd></div>
        <div class="${s.massOk === false ? 'bad' : ''}"><dt>Take-off mass</dt><dd>${s.tom === null ? '—' : num(s.tom)}<small>${s.mtow ? ` / ${num(s.mtow)} ${esc(s.unit)}` : ''}</small></dd></div>
      </dl>
      ${fuel || mass ? `<ul class="sum-checks">${fuel}${mass}</ul>` : ''}
    </div>`);
    if (t.departure && t.arrival && (dir === 'outbound' || (inboundNeeded() && s.timeMin !== null))) legsDone.push({ t, s });
  }
  // Barre du bas : l'aller, puis l'aller-retour en entier dès que le retour existe (temps et carburant additionnés)
  if (legsDone.length) {
    const total = (k) => (legsDone.some((p) => p.s.timeMin === null) ? null : legsDone.reduce((a, p) => a + Number(p.s[k] || 0), 0));
    const time = total('timeMin');
    const { s } = legsDone[0];
    bar = `<b>${[legsDone[0].t.departure, ...legsDone.map((p) => p.t.arrival)].map(esc).join('→')}</b><span>${hm(time)} · ${time === null ? '—' : num(total('tripL'), 1)} L${s.tom !== null ? ` · ${num(s.tom)} ${esc(s.unit)}` : ''}</span>`;
  }
  const issues = res.alerts.length;
  const warns = warningCount();
  const status = res.ready && !issues ? (warns ? ['warn', `Ready · ${plural(warns, 'warning')}`] : ['ok', 'Ready to download'])
    : issues ? ['bad', `${issues} alert${issues > 1 ? 's' : ''}`]
    : missing ? ['todo', `${missing} field${missing > 1 ? 's' : ''} to fill`] : ['todo', 'Checking…'];
  $('#sumStatus').className = `sum-status ${status[0]}`;
  $('#sumStatus').textContent = status[1];
  $('#summaryBody').innerHTML = blocks.length ? blocks.join('')
    : '<p class="hint">Choose the aircraft, your weight and the route to see distance, time, fuel and mass.</p>';
  const sumBar = $('#sumBar');
  sumBar.hidden = !bar;
  sumBar.className = `sum-bar ${status[0]}${document.body.dataset.view === 'wizard' ? '' : ' off'}`;   // seulement dans le parcours
  // Téléphone : l'état sans « Ready · » (le point de couleur le dit déjà)
  sumBar.innerHTML = bar ? `<span class="dot" aria-hidden="true"></span>${bar}<span class="sum-bar-status">${esc(status[1]).replace(/^Ready · /, '<span class="long">Ready · </span>')}</span>` : '';
  if (!bar) showSumPop(false);
  else if (!$('#sumPop').hidden) renderSumPop();
  // Le résumé change de hauteur : la carte au-dessus, dans la même colonne, prend la place qui reste
  MAP.map?.invalidateSize({ pan: false });
  document.dispatchEvent(new CustomEvent('nm:summary', { detail: { res, missing } }));   // version bêta (beta.js) : bande du vol
}

$('#sumStatus').addEventListener('click', () => { if (!$('#wizard').hidden) goTo('check'); });

// Barre du bas : un clic ouvre la liste de ce qui reste (étapes à finir, alertes, avertissements), chaque ligne mène à son étape
function renderSumPop() {
  const order = stepOrder();
  const items = [];
  for (const s of order) {
    if (s === 'check' || s === 'download' || stepOk(s)) continue;
    const msgs = [...stepProblems(s), ...stepErrors(s).map(errorLabel)];
    items.push({ step: order.indexOf(s) <= wz.reached ? s : null, cls: 'todo', text: `${stepName(s)}: ${msgs[0] || 'to do'}${msgs.length > 1 ? ` (+${msgs.length - 1})` : ''}` });
  }
  for (const a of state.alerts || []) items.push({ step: 'check', cls: 'bad', text: a });
  for (const w of warnings()) items.push({ step: w.step || (order.indexOf('check') <= wz.reached ? 'check' : null), cls: 'warn', text: w.text });
  const pop = $('#sumPop');
  pop.replaceChildren(...(items.length ? items : [{ cls: 'ok', text: 'Nothing left: your flight is ready.' }]).map((it) => {
    const li = document.createElement('li');
    li.className = it.cls;
    if (it.step) {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = it.text;
      b.addEventListener('click', () => { showSumPop(false); goTo(it.step); });
      li.append(b);
    } else li.textContent = it.text;
    return li;
  }));
}
function showSumPop(on) {
  $('#sumPop').hidden = !on;
  $('#sumBar').setAttribute('aria-expanded', String(on));
  if (on) renderSumPop();
}
$('#sumBar').addEventListener('click', () => showSumPop($('#sumPop').hidden));
document.addEventListener('click', (e) => { if (!$('#sumPop').hidden && !e.target.closest('#sumPop, #sumBar')) showSumPop(false); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !$('#sumPop').hidden) { showSumPop(false); $('#sumBar').focus(); } });

// ----- Téléchargement : navs, fiches M&B (plus tard, TAF à jour) ou tout -----
let noteTimer = 0;
function note(text, keep = false) {
  clearTimeout(noteTimer);
  $('#generateNote').textContent = text;
  if (!keep) noteTimer = setTimeout(() => { $('#generateNote').textContent = ''; }, 10000);
}

async function download(button) {
  const parts = button.dataset.parts;
  state.showAll = true;
  paintErrors();
  await whenChecked();
  if (!state.ready) { goTo('check'); return; }        // il manque quelque chose : la liste des étapes à revoir
  const label = button.textContent;
  button.dataset.busy = '1';
  button.disabled = true;
  button.textContent = 'Preparing PDF…';
  try {
    const res = await fetch(`${API}?action=pdf&parts=${parts}&split=1${TOUCH ? '&links=1' : ''}`, {
      method: 'POST',
      headers: headers(true),
      body: JSON.stringify(payload()),
    });
    if (await gateError(res)) return;
    if (res.status === 422) {
      const body = await res.json();
      if (body.error === 'no_wb') { note('No M&B sheet for this aircraft type.'); return; }
      state.errors = body.errors || {};
      paintErrors();
      goTo('check');
      return;
    }
    if (!res.ok) throw new Error(`Server error (${res.status})`);
    const data = await res.json();
    const files = TOUCH ? showDocs(data) : await saveFiles(data);   // un PDF par document, à envoyer tels quels à l'instructeur
    const name = files.length === 1 ? files[0] : `${files.length} PDF files (${files.map((f) => f.replace(/_\d{4}-.*$/, '').replace(/_/g, ' ')).join(', ')})`;
    saveFlight(payload(), true);                       // gardé dans « My flights », PDF retéléchargeable
    // Fiches M&B préparées avant le jour du vol : le TAF n'est pas celui du vol
    const today = new Date().toLocaleDateString('en-CA');            // AAAA-MM-JJ, heure locale
    const date = state.form.flight.date;
    if (parts !== 'nav' && hasMassBalance() && date && date !== today) {
      const day = new Date(`${date}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' });
      note(`${name} ${TOUCH ? 'ready' : 'downloaded'}. The flight is on ${day}: the TAF on the M&B sheets is the one published now. Download the M&B sheets again on the day of the flight.`, true);
    } else {
      note(`${name} ${TOUCH ? 'ready' : 'downloaded'}.`);
    }
  } catch (err) {
    note(err.message);
  } finally {
    delete button.dataset.busy;
    button.textContent = label;
    refreshButtons();
  }
}
for (const b of $$('[data-parts]')) b.addEventListener('click', () => download(b));

// ----- PDF reçu : enregistré sur l'appareil, compteur « Time saved », pop-up du premier téléchargement -----
function saveBlob(blob, name) {
  const link = document.createElement('a');
  link.href = URL.createObjectURL(blob);
  link.download = name;
  document.body.append(link);
  link.click();
  link.remove();
  setTimeout(() => URL.revokeObjectURL(link.href), 20000);
}

async function savePdf(res, fallback) {
  const name = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') || '')?.[1] || fallback;
  saveBlob(await res.blob(), name);
  afterPdf(Number(res.headers.get('X-Navlog-Saved')));
  return name;
}

/** Un PDF par document (navlog aller, M&B aller, M&B du dégagement…) : enregistrés un par un. */
async function saveFiles(data) {
  const names = [];
  for (const f of data.files || []) {
    const bytes = Uint8Array.from(atob(f.pdf), (c) => c.charCodeAt(0));
    saveBlob(new Blob([bytes], { type: 'application/pdf' }), f.name);
    names.push(f.name);
    await new Promise((r) => setTimeout(r, 450));       // le navigateur accepte mieux les téléchargements espacés
  }
  afterPdf(Number(data.saved));
  return names;
}

// Téléphone, tablette : un PDF ouvert remplace la page. On donne plutôt un bouton par document,
// chacun ouvert dans un nouvel onglet (lien gardé 30 min sur le serveur), et l'élève revient ici pour le suivant.
const docLabel = (name) => name.replace(/_\d{4}-\d{2}-\d{2}.*$/, '').replace(/^MB/, 'M&B').replace(/_ALT$/, ' alternate').replace(/_/g, ' ');
function showDocs(data) {
  const list = document.createElement('div');
  list.className = 'docs';
  for (const f of data.files || []) {
    const a = document.createElement('a');
    a.href = f.url;
    a.target = '_blank';
    a.rel = 'noopener';
    a.className = 'doc';
    a.innerHTML = `<svg class="doc-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l5 5v13H7zM14 3v5h5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/></svg>
      <span><b></b><small></small></span><svg class="doc-go" viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17 17 7M9 7h8v8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
    $('b', a).textContent = docLabel(f.name);
    $('small', a).textContent = f.name;
    a.addEventListener('click', () => a.classList.add('opened'));
    list.append(a);
  }
  afterPdf(Number(data.saved));
  const many = (data.files || []).length > 1;
  NavModal.open({
    title: many ? 'Your documents are ready' : 'Your document is ready',
    text: many
      ? 'Each one opens in a new tab: save or share it from there, then come back here for the next one. The links work for 30 minutes.'
      : 'It opens in a new tab: save or share it from there, then come back here. The link works for 30 minutes.',
    content: list,
    actions: [{ label: 'Done', value: true, kind: 'primary' }],
  });
  return (data.files || []).map((f) => f.name);
}

function afterPdf(saved) {
  if (Number.isFinite(saved) && saved > 0) {
    state.data.account.savedMin = saved;
    renderTimeSaved();
  }
  if (!state.data.account.seen.includes('firstDownload')) {
    state.data.account.seen.push('firstDownload');      // une seule fois, même si deux PDF partent à la suite
    markSeen('firstDownload');
    setTimeout(() => shareModal(true), 600);
  }
  return name;
}

// ----- Partage (bouche-à-oreille) : menu natif du téléphone, sinon WhatsApp ; lien à copier -----
const SHARE_URL = 'https://berthiernicolas.fr/navlog';
const SHARE_TEXT = `Just did my navlog in 5 min with Navlog Maker ✈️ Route on the map, PDFs ready to print, M&B included. 7-day free trial: ${SHARE_URL}`;
const nativeShare = () => Boolean(navigator.share) && matchMedia('(pointer: coarse)').matches;

function shareModal(first = false) {
  const copy = {
    label: 'Copy link', kind: 'ghost',
    async onClick(modal, button) {
      try {
        await navigator.clipboard.writeText(SHARE_URL);
        button.textContent = 'Link copied!';
      } catch (e) {
        button.textContent = SHARE_URL;                   // presse-papiers refusé : l'adresse à recopier
      }
      return false;
    },
  };
  const share = nativeShare()
    ? { label: 'Share', kind: 'primary', value: 'share', onClick: () => navigator.share({ title: 'Navlog Maker', text: SHARE_TEXT }).catch(() => {}) }
    : { label: 'Share on WhatsApp', kind: 'primary', value: 'whatsapp',
      onClick: () => { window.open(`https://wa.me/?text=${encodeURIComponent(SHARE_TEXT)}`, '_blank', 'noopener'); } };
  return NavModal.open({
    title: first ? 'Your first navlog is ready! 🎉' : 'Share Navlog Maker',
    text: first
      ? "You just saved yourself a good chunk of paperwork. Know someone still doing theirs by hand? Share Navlog Maker with your friends and your batch. They'll thank you before their next cross-country."
      : 'Know someone still doing their navlogs by hand? Send them Navlog Maker: route on the map, PDFs ready to print, M&B included.',
    actions: [{ label: 'Close', value: false, kind: 'ghost' }, copy, share],
  });
}

// ----- Compteur « Time saved » (bas de page) -----
function formatSaved(min) {
  if (min < 60) return `${min} min`;
  if (min < 1440) return `${Math.floor(min / 60)} h ${min % 60} min`;
  const days = Math.floor(min / 1440);
  return `${days} day${days > 1 ? 's' : ''} ${Math.floor((min % 1440) / 60)} h`;
}
function renderTimeSaved() {
  const min = Number(state.data?.account?.savedMin) || 0;
  $('#timeSaved').hidden = false;
  $('#reportLine').hidden = false;
  $('#savedValue').textContent = min > 0 ? formatSaved(min) : '—';
  $('#savedHint').textContent = min > 0 ? '' : 'Each navlog you make here saves you about 20 minutes.';
}
$('#shareBtn').addEventListener('click', () => shareModal(false));

// ----- « Found a bug? » : message dans l'admin (onglet Messages), avec l'écran et la version de la page -----
// Dernières erreurs de la page (au plus 5), jointes au signalement
const pageErrors = [];
const keepError = (text) => { pageErrors.push(`${new Date().toISOString().slice(11, 19)} ${String(text).slice(0, 160)}`); if (pageErrors.length > 5) pageErrors.shift(); };
window.addEventListener('error', (e) => keepError(`${e.message} (${(e.filename || '').split('/').pop()}:${e.lineno})`));
window.addEventListener('unhandledrejection', (e) => keepError(e.reason?.message || e.reason));
/** Numéro affiché : la bêta a le sien (meta beta-release), le classique garde app-release. */
function shownRelease() {
  return $(`meta[name="${document.documentElement.dataset.ui === 'beta' ? 'beta-release' : 'app-release'}"]`)?.content || '';
}
/** Détails techniques d'un signalement (voir la politique de confidentialité, « Messages you send »). */
function reportDetails() {
  const meta = (n) => $(`meta[name="${n}"]`)?.content || '';
  return {
    version: `${shownRelease()} (${meta('app-version')})`,
    look: document.documentElement.dataset.ui === 'beta' ? 'beta' : 'classic',
    theme: document.documentElement.classList.contains('is-dark') ? 'dark' : 'light',
    browser: navigator.userAgent,
    screen: `${innerWidth}×${innerHeight} @${devicePixelRatio}x${TOUCH ? ' touch' : ''}`,
    alerts: [...(state.alerts || []), ...Object.keys(state.errors || {}).map((k) => `missing: ${k}`)].join(' | '),
    errors: pageErrors.join(' | '),
  };
}
function reportWhere() {
  const view = document.body.dataset.view;
  const screen = view === 'wizard' ? stepName(wz.current) : { start: 'Home', back: 'Welcome back', std: 'Standard M&B', account: 'My account' }[view] || view || '';
  return [screen, `Navlog Maker ${shownRelease()}`.trim(), TOUCH ? 'phone / tablet' : 'computer'].filter(Boolean).join(' · ');
}
function openReport() {
  const form = $('#reportTemplate').content.firstElementChild.cloneNode(true);
  const text = $('#rpMessage', form);
  $('.rp-flight', form).hidden = !hasFlight();                 // pas de vol en cours : rien à joindre
  text.addEventListener('input', () => text.classList.remove('invalid'));
  NavModal.open({
    title: 'Report a problem',
    text: 'A bug, a wrong value, something that does not work? Tell us, we read every message.',
    content: form,
    actions: [
      { label: 'Cancel', value: false, kind: 'ghost' },
      { label: 'Send', value: true, kind: 'primary', async onClick(modal) {
        const msg = $('#rpMsg', form);
        if (text.value.trim().length < 5) { text.classList.add('invalid'); text.focus(); msg.textContent = 'Tell us a bit more about the problem.'; return false; }
        modal.busy(true);
        try {
          // vol joint sans la signature (texte, image) ; trop gros, il ne part pas : le message passe toujours
          const { signature, signatureImage, ...flightFields } = state.form.flight;
          let flight = hasFlight() && $('#rpFlight', form).checked ? { form: { ...state.form, flight: flightFields }, legValues: state.legValues } : null;
          if (flight && JSON.stringify(flight).length > 30_000) flight = null;
          const { status, data } = await apiRaw('suggest', { kind: 'bug', topic: $('#rpTopic', form).value, message: text.value, where: reportWhere(), details: reportDetails(), flight });
          if (status !== 200) { msg.textContent = data.message || 'Please check your message.'; return false; }
          return true;
        } catch (err) {
          msg.textContent = err.message;
          return false;
        } finally {
          modal.busy(false);
        }
      } },
    ],
  }).then((sent) => { if (sent) NavModal.alert('Your message was sent. Thank you for helping us improve Navlog Maker!', { title: 'Thanks!' }); });
}
$('#reportBtn').addEventListener('click', openReport);

// ----- My flights : vols gardés sur le serveur, rouverts / dupliqués / PDF retéléchargés sur n'importe quel appareil -----
const newId = () => (crypto.randomUUID ? crypto.randomUUID() : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`);
const flightDay = (iso) => (iso ? new Date(`${iso}T12:00:00Z`).toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' }) : 'No date');

function flightMsg(text) { $('#flightMsg').textContent = text; }

/** Enregistre le vol en cours ; payload : saisie envoyée pour les PDF (gardée pour les retélécharger). */
async function saveFlight(withPayload = null, quiet = false) {
  if (!state.form.outbound.trip.departure || !state.form.outbound.trip.arrival) {
    if (!quiet) flightMsg('Choose at least the departure and arrival of the outbound flight first.');
    return false;
  }
  if (!state.flightId) { state.flightId = newId(); state.draftJson = ''; saveDraft(); }
  try {
    const { status, data } = await apiRaw('flightSave', { id: state.flightId, draft: { form: state.form, legValues: state.legValues }, payload: withPayload });
    if (status !== 200) throw new Error(data.message || `Server error (${status})`);
    state.syncedHash = hashOf(state.draftJson);         // gardé tel quel : « New flight » ne redemandera pas
    store.set('navlog-draft', { ...(store.get('navlog-draft') || {}), synced: state.syncedHash });
    if (!quiet) flightMsg('Saved in My flights.');
    return true;
  } catch (err) {
    if (!quiet && !err.gate) flightMsg(err.message);
    return false;
  }
}
for (const b of $$('[data-flight-save]')) b.addEventListener('click', async () => {
  const ok = await saveFlight(null, false);
  if (!b.closest('.app-head')) note($('#flightMsg').textContent);
  if (ok) b.blur();
});

/** Ouvre un vol (ou un nouveau vol) : brouillon remplacé, page rechargée (le formulaire se reconstruit). */
function loadDraft(draft, id, message) {
  store.set('navlog-draft', { form: draft.form, legValues: draft.legValues || {}, flightId: id, savedAt: Date.now() });
  try { sessionStorage.setItem('navlog-flight-msg', message); } catch (e) { /* rien */ }
  location.reload();
}
function showFlightMsg() {
  let msg = '';
  try { msg = sessionStorage.getItem('navlog-flight-msg') || ''; sessionStorage.removeItem('navlog-flight-msg'); } catch (e) { /* rien */ }
  if (msg) flightMsg(msg);
}

/** Nouveau vol : on garde ce qui ne change pas d'un vol à l'autre (indicatifs, code élève, masses, signature). */
function newFlightDraft() {
  const f = state.form.flight;
  const keep = Object.fromEntries(['studentCode', 'studentCodeAuto', ...PROFILE_KEYS].map((k) => [k, f[k] ?? '']));
  return { form: { flight: keep, outbound: emptyNav(), inbound: emptyNav(), standard: { aerodrome: state.form.standard.aerodrome || '' } }, legValues: { outbound: {}, inbound: {} } };
}

/** Ouvre un vol gardé dans My flights (liste, ou bande de l'accueil en version bêta). */
async function openSavedFlight(f) {
  const { status, data } = await apiRaw('flightGet', { id: f.id });
  if (status !== 200) return false;
  loadDraft(data.flight.draft, f.id, `Flight of ${flightDay(f.date)} opened from My flights.`);
  return true;
}

async function openFlights() {
  const list = document.createElement('div');
  list.className = 'flights';
  list.innerHTML = '<p class="hint">Loading your flights…</p>';
  const top = document.createElement('div');
  top.className = 'flights-top';
  top.innerHTML = '<p class="hint">Saved automatically when you download PDFs, or with <strong>Save flight</strong>. Kept 12 months after the flight date.</p>';
  const fresh = document.createElement('button');
  fresh.type = 'button';
  fresh.className = 'accent small';
  fresh.textContent = '+ New flight';
  let listModal = null;
  fresh.addEventListener('click', () => { listModal?.close(null); newFlight(); });
  top.append(fresh);
  const box = document.createElement('div');
  box.append(top, list);
  NavModal.open({ title: 'My flights', content: box, size: 'lg', actions: [], onOpen: (m) => { listModal = m; } });

  const render = (flights) => {
    list.replaceChildren();
    if (!flights.length) {
      list.innerHTML = '<p class="flights-empty">No saved flight yet. Fill in a flight and download its PDFs: it appears here.</p>';
      return;
    }
    for (const f of flights) {
      const row = document.createElement('article');
      row.className = `flight${f.id === state.flightId ? ' current' : ''}`;
      // Bande de vol : la date en bloc mono à gauche (jour, mois), comme une fiche de strip
      const [, mm, dd] = String(f.date || '').split('-');
      const strip = document.createElement('div');
      strip.className = 'flight-strip';
      strip.setAttribute('aria-hidden', 'true');
      strip.innerHTML = dd ? `<b>${esc(dd)}</b><span>${esc(new Date(`${f.date}T12:00:00Z`).toLocaleString('en-GB', { month: 'short', timeZone: 'UTC' }))}</span>` : '<b>—</b>';
      row.append(strip);
      const info = document.createElement('div');
      info.className = 'flight-info';
      const when = document.createElement('p');
      when.className = 'flight-date';
      when.textContent = `${flightDay(f.date)}${f.reg ? ` · ${f.reg}` : ''}${f.id === state.flightId ? ' · open now' : ''}`;
      const route = document.createElement('p');
      route.className = 'flight-route';
      route.textContent = f.route || 'Route not chosen';
      info.append(when, route);
      const acts = document.createElement('div');
      acts.className = 'flight-actions';
      const btn = (label, cls, fn, title = '') => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = cls;
        if (ICON_BTN[label]) { b.innerHTML = ic(ICON_BTN[label]); b.setAttribute('aria-label', label); b.title = title || label; } else b.textContent = label;
        if (title) b.title = title;
        b.addEventListener('click', () => fn(b));
        acts.append(b);
        return b;
      };
      btn('Open', 'ghost', async (b) => {
        b.disabled = true;
        if (!(await openSavedFlight(f))) b.disabled = false;
      });
      btn('Duplicate', 'ghost small icon-btn', async (b) => {
        b.disabled = true;
        const { status, data } = await apiRaw('flightGet', { id: f.id });
        if (status !== 200) { b.disabled = false; return; }
        const draft = data.flight.draft;
        draft.form.flight = { ...draft.form.flight, date: '' };       // nouveau vol : date et heures à choisir
        for (const d of ['outbound', 'inbound']) if (draft.form[d]) draft.form[d].departureTime = '';
        try { sessionStorage.setItem('navlog-start', 'flight'); } catch (e) { /* rien */ }
        loadDraft(draft, newId(), 'Copy of a saved flight: choose the date, then check the take-off times and winds.');
      }, 'Same route and inputs for a new flight');
      if (f.pdf) {
        btn('PDF', 'ghost small icon-btn', async (b) => {
          b.disabled = true;
          b.textContent = 'Preparing…';
          try {
            const res = await fetch(`${API}?action=flightPdf&parts=all&split=1${TOUCH ? '&links=1' : ''}`, { method: 'POST', headers: headers(true), body: JSON.stringify({ id: f.id }) });
            if (await gateError(res)) return;
            if (!res.ok) throw new Error(`Server error (${res.status})`);
            const data = await res.json();
            if (TOUCH) { listModal?.close(null); showDocs(data); } else await saveFiles(data);
            b.textContent = 'Downloaded';
          } catch (err) {
            b.textContent = 'Retry';
            b.disabled = false;
          }
        }, 'Navlogs and M&B sheets again, with the TAF published now');
      }
      // Suppression confirmée dans la ligne (une seule fenêtre à la fois)
      btn('Delete', 'ghost small icon-btn danger-text', (b) => {
        if (b.dataset.sure !== '1') {
          b.dataset.sure = '1';
          b.textContent = 'Sure? Delete';
          setTimeout(() => { if (b.isConnected) { b.dataset.sure = ''; b.innerHTML = ic('trash'); } }, 4000);
          return;
        }
        b.disabled = true;
        apiRaw('flightDelete', { id: f.id }).then(({ status, data }) => {
          if (status === 200) {
            if (f.id === state.flightId) { state.flightId = ''; state.draftJson = ''; saveDraft(); }
            render(data.flights);
          } else b.disabled = false;
        });
      });
      row.append(info, acts);
      list.append(row);
    }
  };
  try {
    render((await api('flights')).flights);
  } catch (err) {
    if (!err.gate) list.innerHTML = `<p class="error-text">${esc(err.message)}</p>`;
  }
}
$('#flightsOpen').addEventListener('click', openFlights);

// ----- « Mass and balance standard » : fiche M&B seule, 1 h 30 de carburant, sans nav (son propre parcours) -----

$('#stdPanel').addEventListener('input', (e) => e.target.classList.remove('invalid'));

function paintStdErrors(errors) {
  for (const el of $$('#stdPanel [data-path]')) {
    const msg = errors[el.dataset.path];
    el.classList.toggle('invalid', Boolean(msg));
    el.title = msg || '';
  }
}

$('#stdDownload').addEventListener('click', async () => {
  const button = $('#stdDownload');
  const out = $('#stdNote');
  // Comme la nav : numéro du bulletin NOTAM obligatoire
  if (!String(state.form.flight.notam || '').trim()) { out.textContent = 'Add your NOTAM bulletin (PDF), or type its number.'; $('#stdPanel .notam-up').scrollIntoView({ block: 'center', behavior: 'smooth' }); return; }
  const label = button.textContent;
  button.dataset.busy = '1';
  button.disabled = true;
  button.textContent = 'Preparing PDF…';
  out.textContent = '';
  try {
    const { email, studentCodeAuto, ...flight } = state.form.flight;
    const res = await fetch(`${API}?action=standard${TOUCH ? '&links=1' : ''}`, {
      method: 'POST',
      headers: headers(true),
      body: JSON.stringify({ flight, standard: state.form.standard }),
    });
    if (await gateError(res)) return;
    if (res.status === 422) {
      const body = await res.json();
      if (body.error === 'no_wb') { out.textContent = 'No M&B sheet for this aircraft type.'; return; }
      paintStdErrors(body.errors || {});
      $('#stdPanel .invalid')?.focus();
      out.textContent = 'Some fields are still to fill or correct.';
      return;
    }
    if (!res.ok) throw new Error(`Server error (${res.status})`);
    paintStdErrors({});
    let name;
    let alerts = [];
    if (TOUCH) {                                        // téléphone : un bouton qui ouvre la fiche dans un nouvel onglet
      const data = await res.json();
      name = showDocs(data)[0];
      alerts = data.alerts || [];
    } else {
      name = await savePdf(res, 'MB_standard.pdf');
      try { alerts = JSON.parse(res.headers.get('X-Navlog-Alerts') || '[]'); } catch (e) { /* rien */ }
    }
    out.textContent = alerts.length ? `${name} ${TOUCH ? 'ready' : 'downloaded'}. Check: ${alerts.join(' · ')}` : `${name} ${TOUCH ? 'ready' : 'downloaded'}.`;
  } catch (err) {
    out.textContent = err.message;
  } finally {
    delete button.dataset.busy;
    button.textContent = label;
    onFlightChange(false);
  }
});

// ----- Parcours guidé : une étape à la fois, les étapes faites repliées en une ligne -----
// Ordre : vol, masses, aller (route, vent, altitudes, dégagement), retour si la destination n'est pas
// le départ, vérification, signature et téléchargements. Une étape est finie quand le serveur n'y
// voit plus d'erreur (et que ses questions ont une réponse).
const wz = { current: 'flight', reached: 0 };
const inboundNeeded = () => {
  const t = state.form.outbound.trip;
  return Boolean(t.departure && t.arrival && !same(t.departure, t.arrival));
};
// Le retour compte dès le début (12 étapes) : seule une nav locale (arrivée = départ) en retire 4,
// pour que le total ne grandisse jamais en route et que la barre n'aille jamais en arrière
const localFlight = () => {
  const t = state.form.outbound.trip;
  return Boolean(t.departure && t.arrival && same(t.departure, t.arrival));
};
const stepOrder = () => ['flight', 'weights', 'outbound-route', 'outbound-wind', 'outbound-alt', 'outbound-alternate',
  ...(localFlight() ? [] : ['inbound-route', 'inbound-wind', 'inbound-alt', 'inbound-alternate']), 'check', 'download'];
const STEP_NAME = { flight: 'Your flight', weights: 'Weights', check: 'Checks', download: 'Sign and download' };
const stepName = (id) => STEP_NAME[id] || `${DIR_NAME[id.split('-')[0]]} ${KIND_TITLE[id.split('-')[1]]}`;

// Libellés des erreurs du serveur (« Required »…) pour dire ce qui manque
const FIELD_LABEL = {
  'flight.date': 'date of flight', 'flight.registration': 'aircraft', 'flight.callsignOut': 'outbound callsign',
  'flight.callsignIn': 'inbound callsign', 'flight.studentCode': 'student code',
  'flight.notam': 'NOTAM number', 'flight.pilotKg': 'pilot weight', 'flight.instructorKg': 'instructor weight',
  'flight.baggageKg': 'baggage', 'flight.wingLockersKg': 'wing lockers', 'flight.signature': 'signature',
  departureTime: 'take-off time', 'trip.departure': 'departure', 'trip.exit': 'CTR exit', 'trip.points': 'waypoints',
  'trip.entry': 'CTR entry', 'trip.arrival': 'arrival', 'alternate.exit': 'alternate CTR exit',
  'alternate.points': 'alternate waypoints', 'alternate.entry': 'alternate CTR entry', 'alternate.arrival': 'alternate aerodrome',
};
function errorLabel(key) {
  const leg = /^(\w+)\.legs\.(\d+)\.(\w+)$/.exec(key);
  if (leg) {
    const l = (state.legs[leg[1]] || []).find((x) => String(x.n) === leg[2]);
    const what = { altitude: 'Altitude', windDir: 'Wind direction', windSpeed: 'Wind speed' }[leg[3]] || leg[3];
    return `${what} missing (${l ? `${l.from} → ${l.to}` : `leg ${leg[2]}`})`;
  }
  const rest = key.replace(/^(outbound|inbound)\./, '').replace(/\.\d+$/, '');
  const label = FIELD_LABEL[key] || FIELD_LABEL[rest] || rest;
  const msg = String(state.errors[key] || '');
  const text = /^Required/.test(msg) ? `${label} missing` : `${label}: ${msg.charAt(0).toLowerCase()}${msg.slice(1)}`;
  return text.charAt(0).toUpperCase() + text.slice(1);
}

/** Erreurs du serveur qui appartiennent à une étape. */
function stepErrors(id) {
  const [dir, kind] = id.includes('-') ? id.split('-') : [null, id];
  const legOf = (k) => {
    const m = /^(\w+)\.legs\.(\d+)\.(\w+)$/.exec(k);
    if (!m || m[1] !== dir) return null;
    const leg = (state.legs[dir] || []).find((l) => String(l.n) === m[2]);
    return leg ? { leg, field: m[3] } : null;
  };
  return Object.keys(state.errors).filter((k) => {
    if (kind === 'flight') return /^flight\.(date|registration|callsignOut|callsignIn|studentCode|notam)$/.test(k);
    if (kind === 'weights') return /^flight\.(pilotKg|instructorKg|baggageKg|wingLockersKg)$/.test(k);
    if (kind === 'download') return k === 'flight.signature';
    if (kind === 'check') return true;
    if (kind === 'route') return k === `${dir}.departureTime` || k.startsWith(`${dir}.trip.`);
    const l = legOf(k);
    if (kind === 'wind') return Boolean(l && l.field !== 'altitude');
    if (kind === 'alt') return Boolean(l && !l.leg.alternate && l.field === 'altitude');
    if (kind === 'alternate') return k.startsWith(`${dir}.alternate.`) || Boolean(l && l.leg.alternate && l.field === 'altitude');
    return false;
  });
}

/** Ce que la page demande en plus du serveur (réponses aux questions). */
function stepProblems(id) {
  // Étape 1 : numéro du bulletin NOTAM obligatoire (rempli en ajoutant le bulletin, ou tapé)
  if (id === 'flight' && !String(state.form.flight.notam || '').trim()) return ['Add your NOTAM bulletin (PDF), or type its number.'];
  const [dir, kind] = id.split('-');
  const nav = state.form[dir];
  if (!nav) return [];
  if (kind === 'route' && (!nav.trip.departure || !nav.trip.arrival)) return ['Choose the departure and the arrival on the map.'];
  if (kind === 'wind' && !nav.wind.perLeg && (nav.wind.dir === '' || nav.wind.speed === '')) return ['Enter the wind direction and speed.'];
  if (kind === 'alternate') {
    if (nav.wantAlt === null) return ['Answer: do you need an alternate?'];
    if (nav.wantAlt !== false && !nav.alternate.arrival) return ['Click your alternate on the map, or answer "No".'];
  }
  return [];
}
/** « LEBG → Lerma → LEVD (alt LELN) » : départ, waypoints, arrivée (sans les points des procédures CTR). */
function routeText(nav, withAlt = true) {
  const t = nav.trip;
  const pts = [t.departure, ...t.points.filter(Boolean), t.arrival].filter(Boolean);
  return pts.join(' → ') + (withAlt && nav.alternate.arrival ? ` (alt ${nav.alternate.arrival})` : '');
}
// « Checks » : le serveur ne voit plus d'erreur ET la page n'attend plus de réponse (ex. « dégagement au retour ? »)
const stepOk = (id) => (id === 'check'
  ? state.ready && stepOrder().every((s) => s === 'check' || s === 'download' || stepOk(s))
  : stepErrors(id).length === 0 && stepProblems(id).length === 0);

function stepSummary(id) {
  const f = state.form.flight;
  const [dir, kind] = id.split('-');
  const nav = state.form[dir];
  if (id === 'flight') return [f.date ? flightDay(f.date) : '', f.registration, f.callsignOut].filter(Boolean).join(' · ');
  if (id === 'weights') return f.pilotKg ? `Pilot ${f.pilotKg} kg · instructor ${f.instructorKg || 0} kg · baggage ${f.baggageKg || 0} kg` : '';
  if (id === 'check') {
    const n = (state.alerts?.length || 0) + warningCount();
    return stepOk('check') ? (n ? `Ready, ${plural(n, 'warning')} to read` : 'All checks passed') : '';
  }
  if (!nav) return '';
  const legs = (state.legs[dir] || []);
  const alts = (alt) => legs.filter((l) => Boolean(l.alternate) === alt).map((l) => legValue(dir, l).altitude || '…');
  if (kind === 'route') return [routeText(nav, false), nav.departureTime ? `${nav.departureTime} UTC` : ''].filter(Boolean).join(' · ');
  if (kind === 'wind') return nav.wind.perLeg ? 'Wind set leg by leg' : nav.wind.dir !== '' ? `${String(nav.wind.dir).padStart(3, '0')}° / ${nav.wind.speed} kt` : '';
  if (kind === 'alt') return alts(false).length ? `${alts(false).join(' · ')} ft` : '';
  if (kind === 'alternate') {
    const a = nav.alternate;
    return a.arrival ? `${[nav.trip.arrival, ...a.points.filter(Boolean), a.arrival].join(' → ')} · ${alts(true).join(' · ')} ft` : nav.wantAlt === false ? 'No alternate' : '';
  }
  return '';
}

/** Boutons Back / Next ajoutés à chaque étape (une seule fois). */
function initWizard() {
  for (const sec of $$('#wizard .wz')) {
    const body = $('.wz-body', sec);
    if ($('.wz-nav', body)) continue;
    const id = sec.dataset.step;
    const nav = document.createElement('div');
    nav.className = 'wz-nav';
    nav.innerHTML = `<button type="button" class="ghost" data-back>Back</button><p class="wz-msg" aria-live="polite"></p>
      ${id === 'download' ? '' : `<button type="button" class="primary" data-next>${id === 'check' ? 'Continue to sign' : 'Next'}</button>`}`;
    body.append(nav);
    $('[data-back]', nav).hidden = id === 'flight';
    $('[data-back]', nav).addEventListener('click', () => { const o = stepOrder(); goTo(o[Math.max(0, o.indexOf(wz.current) - 1)]); });
    $('[data-next]', nav)?.addEventListener('click', wizardNext);
  }
}

// Clic sur une étape déjà vue : on y retourne
$('#wizard').addEventListener('click', (e) => {
  const head = e.target.closest('.wz-head');
  const sec = head?.closest('.wz');
  if (!sec || sec.classList.contains('current')) return;
  if (stepOrder().indexOf(sec.dataset.step) <= wz.reached) goTo(sec.dataset.step);
});
$('#wizard').addEventListener('keydown', (e) => {
  if ((e.key === 'Enter' || e.key === ' ') && e.target.classList.contains('wz-head')) { e.preventDefault(); e.target.click(); }
});

function refreshWizard() {
  if (!state.data) return;
  const order = stepOrder();
  if (!order.includes(wz.current)) wz.current = order[Math.min(order.length - 1, wz.reached)] || 'flight';
  const cur = order.indexOf(wz.current);
  wz.reached = Math.min(wz.reached, order.length - 1);
  for (const sec of $$('#wizard .wz')) {
    const id = sec.dataset.step;
    const i = order.indexOf(id);
    sec.hidden = i < 0;
    if (i < 0) continue;
    const ok = stepOk(id);
    sec.classList.toggle('current', i === cur);
    sec.classList.toggle('done', i !== cur && i <= wz.reached && ok);
    sec.classList.toggle('warn', i !== cur && i <= wz.reached && !ok && i < cur);
    sec.classList.toggle('todo', i > wz.reached);
    $('.wz-n', sec).textContent = i !== cur && i <= wz.reached && ok ? '' : String(i + 1);   // étape faite : coche dessinée (CSS)
    $('.wz-sum', sec).textContent = i === cur || i > wz.reached ? '' : stepSummary(id);
    const head = $('.wz-head', sec);
    const clickable = i !== cur && i <= wz.reached;
    head.tabIndex = clickable ? 0 : -1;
    head.setAttribute('role', clickable ? 'button' : 'presentation');
  }
  $('#wzCount').textContent = `Step ${cur + 1} of ${order.length} · ${stepName(wz.current)}`;
  $('#wzFill').style.width = `${Math.round((cur / Math.max(1, order.length - 1)) * 100)}%`;
  document.dispatchEvent(new CustomEvent('nm:step'));   // version bêta (beta.js) : liste des étapes
}

function goTo(id, scroll = true) {
  const order = stepOrder();
  if (!order.includes(id)) id = order[0];
  wz.current = id;
  wz.reached = Math.max(wz.reached, order.indexOf(id));
  for (const m of $$('#wizard .wz-msg')) m.textContent = '';
  const [dir, kind] = id.split('-');
  if (state.form[dir]) {
    if (maps[dir]) maps[dir].fitted = false;             // chaque étape : la route entière dans le cadre
    setActiveDir(dir);
    setMapMode(dir, kind === 'alternate' ? 'alternate' : 'trip');
  }
  if (!(kind === 'route' || kind === 'alternate')) $('#mapCtx').textContent = '';
  $('#mapDock .map-clear').hidden = !(kind === 'route' || kind === 'alternate');   // rien à effacer ailleurs
  mapNote = '';
  clearTimeout(mapNoteTimer);
  paintMapMsg();
  refreshWizard();
  placeDock();
  if (kind === 'wind') fetchWind(dir);
  if (id === 'flight') renderNotamUpload();
  if (id === 'check') runFinalCheck();
  if (id === 'download') { agreedNow = false; renderDownloadPlan(); initSignMode(); }
  if (scroll) setTimeout(() => {                                // après la mise en page de l'étape ouverte
    const sec = stepEl(id);
    if (document.documentElement.dataset.ui === 'beta') {      // version bêta : carte et en-tête de l'étape en haut de la page
      window.scrollTo({ top: 0, behavior: 'auto' });
      const t = $('.b-dh-t');
      if (t) { t.tabIndex = -1; t.focus({ preventScroll: true }); }
      return;
    }
    scrollToEl(sec);
    const h = sec && $('.wz-head h2', sec);                     // clavier et lecteur d'écran : on est sur la nouvelle étape
    if (h) { h.tabIndex = -1; h.focus({ preventScroll: true }); }
  }, 30);
}

/**
 * Défile jusqu'à l'élément, juste sous la barre de progression collante (mesurée, + 16 px).
 * Saut direct, pas d'animation : la page ne bouge plus quand l'élève vise le bouton suivant.
 */
function scrollToEl(el) {
  if (!el) return;
  const bar = $('.wz-progress');
  const offset = (bar && !bar.closest('[hidden]') ? bar.offsetHeight : 0) + 16;
  window.scrollTo({ top: Math.max(0, el.getBoundingClientRect().top + scrollY - offset), behavior: 'auto' });
}

function stepMsgText(probs, errs) {
  const msgs = [...probs, ...errs.map(errorLabel)];
  return msgs.slice(0, 3).join(' · ') + (msgs.length > 3 ? ` (+${msgs.length - 3} more)` : '');
}
/** Message déjà affiché sous « Next » : refait à chaque changement, chaque partie s'efface dès que son champ est bon. */
function refreshStepMsg() {
  const sec = stepEl(wz.current);
  const box = sec && $('.wz-msg', sec);
  if (!box?.textContent || wz.current === 'check') return;
  box.textContent = stepMsgText(stepProblems(wz.current), stepErrors(wz.current));
}

async function wizardNext() {
  const id = wz.current;
  const sec = stepEl(id);
  const next = $('[data-next]', sec);
  if (next) next.disabled = true;
  await whenChecked();
  if (next) next.disabled = false;
  const errs = id === 'check' ? [] : stepErrors(id);
  const probs = id === 'check' ? (state.ready ? [] : ['Fix the steps listed above first.']) : stepProblems(id);
  if (errs.length || probs.length) {
    for (const k of errs) state.touched.add(k);
    state.touched.add('flight.notam');
    paintErrors();
    $('.wz-msg', sec).textContent = stepMsgText(probs, errs);
    $('.invalid', sec)?.focus({ preventScroll: false });
    return;
  }
  const order = stepOrder();
  goTo(order[order.indexOf(id) + 1] || 'download');
}

// Vérification finale : la barre se remplit pendant que le serveur contrôle tout (4,5 s au moins : le contrôle est
// rapide, mais l'élève doit sentir qu'il est complet), les étapes du contrôle défilent sous la barre
const CHECK_MS = 4500;
const CHECK_STEPS = ['Checking your flight details…', 'Mass and balance, CG within limits…', 'Fuel: trip, alternate, contingency, final reserve…',
  'Route, legs and altitudes…', 'Winds: forecast and age…', 'Weather: TAF of your aerodromes against the school minima…',
  'NOTAM: your aerodromes and your route…', 'Final review…'];
let checkRun = 0;
async function runFinalCheck() {
  const run = ++checkRun;
  const box = $('#checking');
  const step = $('#ckStep');
  box.hidden = false;
  $('#checkResult').hidden = true;
  $('[data-next]', stepEl('check')).disabled = true;      // pas de raccourci pendant le contrôle
  box.style.setProperty('--ck-ms', `${CHECK_MS}ms`);
  box.classList.remove('run');
  void box.offsetWidth;                                    // relance l'animation depuis le début
  box.classList.add('run');
  CHECK_STEPS.forEach((text, i) => setTimeout(() => {
    if (run !== checkRun) return;
    step.classList.add('swap');
    setTimeout(() => { step.textContent = text; step.classList.remove('swap'); }, 200);
  }, (i * CHECK_MS) / CHECK_STEPS.length));
  const started = Date.now();
  scheduleCheck(0);
  await whenChecked();
  if (state.ready) await Promise.all([loadWeather(), loadNotam()]);   // TAF et NOTAM pendant que la barre se remplit
  await new Promise((r) => setTimeout(r, Math.max(0, CHECK_MS + 250 - (Date.now() - started))));
  if (run !== checkRun || wz.current !== 'check') return;
  $('#checking').hidden = true;
  $('#checkResult').hidden = false;
  const bad = stepOrder().filter((s) => s !== 'check' && s !== 'download' && !stepOk(s));
  $('#fixList').replaceChildren(...bad.map((s) => {
    const row = document.createElement('div');
    row.className = 'fix';
    const msgs = [...stepProblems(s), ...stepErrors(s).map(errorLabel)];
    row.innerHTML = `<p><b>${esc(stepName(s))}</b><span>${esc(msgs.slice(0, 2).join(' · '))}${msgs.length > 2 ? ` (+${msgs.length - 2})` : ''}</span></p>`;
    const b = document.createElement('button');
    b.type = 'button';
    b.className = 'ghost small';
    b.textContent = 'Fix it';
    b.addEventListener('click', () => goTo(s));
    row.append(b);
    return row;
  }));
  if (bad.length) $('#alerts').replaceChildren();          // d'abord ce qui manque ; les alertes viendront après
  renderChecks(bad);
  $('[data-next]', stepEl('check')).disabled = !state.ready || bad.length > 0;
  refreshWizard();
}

// Téléchargements guidés : le jour du vol, tout ; avant, les navs (et revenir le jour J pour les fiches M&B)
function renderDownloadPlan() {
  const date = state.form.flight.date;
  const today = new Date().toLocaleDateString('en-CA');
  const mb = hasMassBalance();
  const later = Boolean(date) && date > today;
  const rec = !mb || later ? 'nav' : 'all';
  for (const d of $$('.dl[data-dl]')) {
    d.classList.toggle('recommended', d.dataset.dl === rec);
    d.classList.toggle('later', later && mb && d.dataset.dl === 'wb');
    d.hidden = !mb && d.dataset.dl !== 'nav';
  }
  const plan = $('#dlPlan');
  plan.className = `dl-plan ${later ? 'later' : 'today'}`;
  plan.innerHTML = !mb
    ? '<p><b>Navlogs only.</b> There is no M&amp;B sheet for this aircraft type.</p>'
    : later
      ? `<p><b>Your flight is on ${esc(flightDay(date))}.</b> Download your navlogs now, and come back on the day of the flight for the M&amp;B sheets: they need the TAF of that day.</p>
         <p>Make sure your winds are correct. If you plan early and the forecast changes, come back here: updating the winds takes 1 min.</p>`
      : '<p><b>Your flight is today.</b> Download everything: the M&amp;B sheets come with the latest TAF.</p>';
}

// ----- « Checks » : une ligne par contrôle (détails, carburant et M&B, vents, TAF, NOTAM), verte ou ambre -----
// Bulletin NOTAM lu par le serveur, gardé sur cet appareil (hors du brouillon : il peut être gros) et renvoyé déjà lu
const notamStore = { get: () => store.get('navlog-notam'), set: (b) => store.set('navlog-notam', b) };
const checks = { weather: null, notam: null, notamError: '' };

async function loadWeather() {
  try {
    const { status, data } = await apiRaw('weather', payload());
    checks.weather = status === 200 ? data.weather : null;
  } catch (e) { checks.weather = null; }
}
async function loadNotam(pdf = null) {
  const bulletin = notamStore.get();
  if (!pdf && (!bulletin || notamMismatch())) { checks.notam = null; return; }   // jamais le bulletin d'un autre numéro
  try {
    const { status, data } = await apiRaw('notam', { ...payload(), ...(pdf ? { pdf } : { bulletin }) });
    if (status !== 200) { checks.notamError = data.message || `Server error (${status}).`; return; }
    checks.notamError = '';
    checks.notam = data.flight;
    if (pdf) {
      notamStore.set(data.bulletin);
      // Numéro du bulletin sur les fiches M&B (« NOTAM number »), sauf s'il a été tapé autrement
      const f = state.form.flight;
      if (!f.notam || f.notam === f.notamAuto) {
        f.notam = f.notamAuto = data.bulletin.id;
        for (const el of $$('[data-path="flight.notam"]')) el.value = f.notam;
        scheduleCheck();
      }
    }
  } catch (e) { checks.notamError = e.gate ? '' : e.message; }
}

function setRow(id, status, html) {
  const row = $(`#${id}`);
  row.classList.remove('ok', 'warn', 'none');
  row.classList.add(status);
  const body = $('.ck-body', row);
  if (body && html !== undefined) body.innerHTML = html;
}

const navDirs = () => (inboundNeeded() ? ['outbound', 'inbound'] : ['outbound']);
// Vent de la prévision trop vieux (3 h) ou pour une autre heure que le décollage (+30 min) : à mettre à jour
function windOld(dir) {
  const n = state.form[dir];
  const w = n.wind;
  if (w.perLeg || w.dir === '' || !w.auto) return false;
  const [h, m] = (n.departureTime || '00:00').split(':').map(Number);
  const [fh, fm] = w.auto.hour.split(':').map(Number);
  return Date.now() - new Date(w.auto.at).getTime() > 3 * 3600e3 || Math.abs(fh * 60 + fm - (h * 60 + m + 30)) > 60;
}
const tafUncovered = (w) => w.issues === null && Boolean(w.taf);   // TAF publié qui ne couvre pas encore l'heure de passage
/** Bulletin NOTAM gardé dont le numéro n'est pas celui tapé à l'étape 1. */
function notamMismatch() {
  const b = notamStore.get();
  const typed = String(state.form.flight.notam || '').trim();
  return b && typed && typed !== b.id ? b : null;
}
/** Branches en route hors règle semi-circulaire. */
const semiWarnings = () => navDirs().flatMap((dir) => (state.legs[dir] || []).filter((leg) => semiBad(dir, leg)).map((leg) => ({
  step: `${dir}-${leg.alternate ? 'alternate' : 'alt'}`,
  text: `${DIR_NAME[dir]}${leg.alternate ? ' alternate' : ''} leg ${legNo(dir, leg)}, ${leg.from} → ${leg.to} (${track(leg)}): ${legValue(dir, leg).altitude} ft. Use ${semiTip(leg)} (${semiLevels(leg)}).`,
})));
/**
 * Ce qui laisse télécharger mais doit être lu : altitudes, vents, TAF et NOTAM (ces deux-là connus après « Checks »).
 * Une seule liste pour la barre d'état, le résumé de « Checks » et l'accueil : jamais « Ready » en vert s'il y en a.
 */
function warnings() {
  const out = [];   // altitudes hors règle : rappel seulement, pas d'avertissement (ajustement voulu possible)
  for (const dir of navDirs()) if (windOld(dir)) out.push({ row: 'ckWind', text: `${DIR_NAME[dir]} wind: update it from the forecast.` });
  for (const w of checks.weather || []) if (w.issues?.length || tafUncovered(w)) out.push({ row: 'ckWeather', text: `TAF of ${w.icao}.` });
  if (notamMismatch()) out.push({ row: 'ckNotam', text: 'NOTAM number and bulletin do not match.' });
  else if (checks.notam && !checks.notam.coversFlight) out.push({ row: 'ckNotam', text: 'NOTAM bulletin not for your flight.' });
  return out;
}
/** Nombre de blocs de « Checks » à lire (5 TAF hors heure = 1 avertissement « Weather »), comme la ligne du haut. */
const warningCount = () => new Set(warnings().map((w) => w.row)).size;
const plural = (n, word) => `${n} ${word}${n > 1 ? 's' : ''}`;

function renderChecks(bad) {
  setRow('ckFlight', bad.length || !state.ready ? 'warn' : 'ok');
  if (!bad.length && state.ready) $('#pending').textContent = 'All steps are complete.';
  setRow('ckFuel', state.ready && !state.alerts?.length ? 'ok' : 'warn');
  const semi = semiWarnings();
  const vac = 'CTR legs keep the altitudes of the VAC chart.';
  setRow('ckAlt', 'ok', semi.length
    ? `<p>Off the semicircular rule, fine if you meant it:</p><ul class="ck-list">${semi.map((w) => `<li>${esc(w.text)} <button type="button" class="link" data-goto="${w.step}">Change it</button></li>`).join('')}</ul><p class="hint">Semicircular rule on the magnetic track: 090°–269° odd thousands + 500, 270°–089° even thousands + 500. ${vac}</p>`
    : `<p>Every en-route leg follows the semicircular rule. ${vac}</p>`);
  const windLines = navDirs().map((dir) => {
    const w = state.form[dir].wind;
    const label = DIR_NAME[dir];
    if (w.perLeg) return `<p><b>${label}</b>: set leg by leg.</p>`;
    if (w.dir === '') return `<p><b>${label}</b>: no wind yet.</p>`;
    return `<p><b>${label}</b>: ${String(w.dir).padStart(3, '0')}° / ${esc(w.speed)} kt · ${esc(windText(w))}${windOld(dir) ? ' <b>Update it.</b>' : ''}</p>`;
  });
  const noWind = navDirs().some((dir) => !state.form[dir].wind.perLeg && state.form[dir].wind.dir === '');
  setRow('ckWind', noWind || navDirs().some(windOld) ? 'warn' : 'ok', windLines.join(''));
  // TAF de chaque terrain comparé aux minima de l'école (ETA ±1 h)
  const solo = !(Number(state.form.flight.instructorKg) > 0);
  const min = solo ? 'solo: visibility 7000 m, ceiling 2500 ft' : 'with an instructor: visibility 5000 m, ceiling 1500 ft';
  const role = { departure: 'Departure', destination: 'Destination', alternate: 'Alternate' };
  const wx = checks.weather || [];
  if (!state.ready) {
    setRow('ckWeather', 'none', '<p class="hint">Finish the steps above first: the TAFs are read for your times over each aerodrome.</p>');
    renderNotamRow();
    renderCheckSummary();
    return;
  }
  // Ambre : sous les minima, ou TAF publié qui ne couvre pas encore l'heure de passage
  const uncovered = tafUncovered;
  setRow('ckWeather', !checks.weather ? 'none' : wx.some((w) => w.issues?.length || uncovered(w)) ? 'warn' : wx.every((w) => w.issues === null) ? 'none' : 'ok',
    !checks.weather ? '<p class="hint">The TAFs could not be read right now. Check them on AEMET.</p>' : `<ul class="ck-list">${wx.map((w) => {
      const head = `<b>${esc(w.icao)}</b> · ${role[w.role]}${inboundNeeded() ? ` (${w.dir})` : ''} · ${esc(w.time)} UTC ±1 h`;
      const taf = w.taf ? `<details><summary class="hint">TAF</summary><code>${esc(w.taf)}</code></details>` : '';
      if (uncovered(w)) return `<li class="warn">${head}<p class="alert-red"><i class="ic ic-warn" aria-hidden="true"></i> The TAF does not cover this time yet.</p>${taf}</li>`;
      if (w.issues === null) return `<li class="none">${head}<p class="hint">No TAF for this aerodrome: check the METAR and the nearest TAF.</p>${taf}</li>`;
      if (!w.issues.length) return `<li>${head}<p>Above the school minima.</p>${taf}</li>`;
      return `<li class="warn">${head}${w.issues.map((i) => `<p><i class="ic ic-warn" aria-hidden="true"></i> ${esc(i)}</p>`).join('')}${taf}</li>`;
    }).join('')}</ul><p class="hint">School minima ${min} (Phase 3 Training Manual p. 10). A help only: read the METAR and TAF yourself, and check the wind against your aircraft's crosswind limits.</p>`);
  renderNotamRow();
  renderCheckSummary();
}

/** Ligne du haut de « Checks » : ✓ passés · ⚠ à lire · ✗ à corriger, chaque ligne à lire mène à son bloc ; puis la barre d'état. */
function renderCheckSummary() {
  const rows = $$('#checkResult .ck-row');
  const title = (r) => $('h3', r).textContent;
  const fix = rows.filter((r) => r.id === 'ckFlight' && r.classList.contains('warn'));
  const warn = rows.filter((r) => r.id !== 'ckFlight' && r.classList.contains('warn'));
  const ok = rows.filter((r) => r.classList.contains('ok'));
  const link = (r) => `<button type="button" class="link" data-row="${r.id}">${esc(title(r))}</button>`;
  $('#ckSummary').innerHTML = [
    ok.length ? `<span class="ok"><i class="ic ic-check" aria-hidden="true"></i> ${ok.length} passed</span>` : '',
    warn.length ? `<span class="warn"><i class="ic ic-warn" aria-hidden="true"></i> ${plural(warn.length, 'warning')}: ${warn.map(link).join(', ')}</span>` : '',
    fix.length ? `<span class="bad"><i class="ic ic-x" aria-hidden="true"></i> To fix first: ${fix.map(link).join(', ')}</span>` : '',
  ].filter(Boolean).join('');
  if (state.lastCheck) renderSummary(state.lastCheck, Object.keys(state.errors).length);
  renderBackPanel();
}
$('#checkResult').addEventListener('click', (e) => {
  const b = e.target.closest('button[data-row], button[data-goto]');
  if (!b) return;
  if (b.dataset.goto) { goTo(b.dataset.goto); return; }
  const row = $(`#${b.dataset.row}`);
  scrollToEl(row);
  row.setAttribute('tabindex', '-1');
  row.focus({ preventScroll: true });
});

// Bulletin ajouté dès l'étape 1 (« Flight ») ou remplacé ici : même bouton des deux côtés
const bulletinDay = (iso) => (iso ? new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' }) : '?');
/** Bulletin dont les dates de validité ne touchent pas le jour du vol (gardé d'un vol précédent, par ex.). */
function bulletinOffDay(b) {
  const date = state.form.flight.date;
  return Boolean(b && date) && ((b.validTo && b.validTo.slice(0, 10) < date) || (b.validFrom && b.validFrom.slice(0, 10) > date));
}
function renderNotamUpload() {
  const stored = notamStore.get();
  const typed = String(state.form.flight.notam || '').trim();
  const b = stored && typed === stored.id ? stored : null;   // bulletin de CE vol
  const odd = notamMismatch();
  const off = bulletinOffDay(b);
  for (const l of $$('.notam-label')) l.innerHTML = b ? 'Replace the NOTAM bulletin' : 'Add <span class="long">your ICARO </span>NOTAM bulletin (PDF)';   // téléphone : libellé court
  for (const s of $$('.notam-status')) {
    const where = s.closest('#stdPanel') ? 'The ones for this aerodrome are listed below.' : 'The ones for your aerodromes and route are listed at "Checks".';
    s.innerHTML = checks.notamError ? esc(checks.notamError)
      : odd ? `<b class="warn-text"><i class="ic ic-warn" aria-hidden="true"></i> Your bulletin is n° ${esc(odd.id)} (valid ${esc(bulletinDay(odd.validFrom))}), but you typed ${esc(typed)}. Which one is correct?</b>
          <span class="notam-pick"><button type="button" class="ghost small" data-notam="use">${esc(odd.id)}, my bulletin</button><button type="button" class="ghost small" data-notam="keep">${esc(typed)}, the number I typed</button></span>`
      : off ? `<b class="warn-text"><i class="ic ic-warn" aria-hidden="true"></i> Using bulletin ${esc(b.id)} from ${esc(bulletinDay(b.validFrom))}: it is not for your flight on ${esc(flightDay(state.form.flight.date))}. Replace it with a new one from ICARO.</b>`
      : b ? `Bulletin ${esc(b.id)} added (${b.items.length} NOTAM), valid ${esc(bulletinDay(b.validFrom))} to ${esc(bulletinDay(b.validTo))}. ${where}`
      : 'Save the aerodromes bulletin from ICARO as PDF and add it here: its number fills in above, and the NOTAM of your flight are listed before you download.';
    s.classList.toggle('error-text', Boolean(checks.notamError));
  }
  for (const box of $$('.notam-up')) box.classList.toggle('done', Boolean(b) && !off && !checks.notamError);
  for (const small of $$('.notam-up .notam-title small')) {
    small.textContent = odd ? 'check the number' : b ? (off ? 'old bulletin' : 'added') : typed ? 'number typed' : 'Required: PDF or bulletin number';
  }
}
// Numéro tapé ≠ bulletin gardé : l'élève dit lequel est le bon
document.addEventListener('click', (e) => {
  const btn = e.target.closest('button[data-notam]');
  if (!btn) return;
  const f = state.form.flight;
  const b = notamStore.get();
  if (btn.dataset.notam === 'use' && b) {
    f.notam = f.notamAuto = b.id;
    for (const el of $$('[data-path="flight.notam"]')) el.value = f.notam;
  } else {
    notamStore.set(null);                              // le bulletin gardé n'est pas celui de ce vol
    checks.notam = null;
  }
  renderNotamRow();
  onFlightChange();
  if (!$('#stdCard').hidden) loadStdNotam();
});

function renderNotamRow() {
  const n = checks.notam;
  renderNotamUpload();
  const err = checks.notamError ? `<p class="error-text">${esc(checks.notamError)}</p>` : '';
  const odd = notamMismatch();
  if (odd) {
    setRow('ckNotam', 'warn', `${err}<p class="alert-red"><i class="ic ic-warn" aria-hidden="true"></i> Your NOTAM number is ${esc(state.form.flight.notam)}, but the bulletin you added is n° ${esc(odd.id)}.</p>
      <p><button type="button" class="link" data-goto="flight">Choose the right one at step 1</button></p>`);
    return;
  }
  if (!n) {
    const b = notamStore.get();
    setRow('ckNotam', 'none', `${err}<p class="hint">${b && !state.ready
      ? `Bulletin ${esc(b.id)} added. Finish the steps above to see the NOTAM for your flight.`
      : 'No bulletin yet: add the aerodromes bulletin you saved from ICARO (PDF), as at the first step.'}</p>`);
    return;
  }
  const mine = [...n.aerodromes, ...n.route];
  setRow('ckNotam', !n.coversFlight || mine.length ? 'warn' : 'ok', `${err}${notamListHtml(n, 'flight')}`);
}

/** NOTAM triés par le serveur (Notam::forFlight) : vol de la nav (« flight ») ou M&B standard (« standard », un aérodrome, la journée). */
function notamListHtml(n, scope) {
  const flight = scope === 'flight';
  const day = (iso) => (iso ? new Date(iso).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', timeZone: 'UTC' }) : '');
  const item = (x) => `<li class="${x.important ? 'warn' : ''}"><b>${esc(x.place)}</b> · ${esc(x.id)} · ${x.to ? `until ${day(x.to)} UTC${x.est ? ' (EST)' : ''}` : 'permanent'}
    ${x.distanceNm !== null && x.distanceNm !== undefined ? ` · ${x.distanceNm} NM from ${flight ? 'your route' : 'the aerodrome'}` : ''}
    ${x.tags.length ? `<span class="tags">${x.tags.map((t) => `<i>${esc(t)}</i>`).join('')}</span>` : ''}
    <p class="notam-text">${esc(x.text)}</p>${x.activity ? `<p class="hint">${esc(x.activity)}</p>` : ''}</li>`;
  const group = (title, list) => (list.length ? `<h4>${title} (${list.length})</h4><ul class="ck-list">${list.map(item).join('')}</ul>` : '');
  const mine = [...n.aerodromes, ...n.route];
  return `<p>Bulletin <b>${esc(n.id)}</b> · valid ${esc(day(n.validFrom))} to ${esc(day(n.validTo))} UTC</p>
    ${n.coversFlight ? '' : `<p class="alert-red"><i class="ic ic-warn" aria-hidden="true"></i> This bulletin is not for ${flight ? 'the time of your flight' : 'the date of your flight'}. Save a new one from ICARO.</p>`}
    ${mine.length ? '' : `<p>${flight ? 'No NOTAM for your aerodromes or near your route during the flight.' : 'No NOTAM for this aerodrome or within 5 NM on that day.'}</p>`}
    ${group(flight ? 'Your aerodromes' : 'This aerodrome', n.aerodromes)}${group(flight ? 'Near your route' : 'Within 5 NM', n.route)}
    ${n.notActive?.length ? `<details><summary class="hint">Not active ${flight ? 'during your flight' : 'on that day'}, from the days and hours they give (${n.notActive.length})</summary><ul class="ck-list">${n.notActive.map(item).join('')}</ul></details>` : ''}
    ${n.other.length ? `<details><summary class="hint">Other NOTAM in the bulletin (${n.other.length})</summary><ul class="ck-list">${n.other.map(item).join('')}</ul></details>` : ''}
    <p class="hint">${flight ? 'Active between 1 h before take-off and 1 h after landing.' : 'Active at some time on the date of the flight.'} A help only: the bulletin stays the official document, read it all.</p>`;
}

// M&B standard : NOTAM de l'aérodrome choisi pour la journée, sous le bulletin
async function loadStdNotam() {
  const box = $('#stdNotam');
  const bulletin = notamStore.get();
  const f = state.form.flight;
  const ad = state.form.standard.aerodrome;
  if (!bulletin || String(f.notam || '').trim() !== bulletin.id || !ad || !f.date) { box.replaceChildren(); return; }
  try {
    const { status, data } = await apiRaw('notam', { bulletin, standard: { aerodrome: ad, date: f.date } });
    box.innerHTML = status === 200 && data.flight ? notamListHtml(data.flight, 'standard') : '';
  } catch (e) { box.replaceChildren(); }
}
for (const el of $$('#stdPanel [data-path="standard.aerodrome"], #stdPanel [data-path="flight.date"], #stdPanel [data-path="flight.notam"]')) {
  el.addEventListener('change', () => setTimeout(loadStdNotam, 50));   // après la mise à jour de state.form
}

for (const input of $$('.notam-file')) input.addEventListener('change', async (e) => {
  const file = e.target.files[0];
  e.target.value = '';
  if (!file) return;
  if (file.size > 3e6) { checks.notamError = 'This file is too big (3 MB maximum).'; renderNotamRow(); return; }
  const pdf = await new Promise((resolve) => { const r = new FileReader(); r.onload = () => resolve(String(r.result).split(',')[1] || ''); r.readAsDataURL(file); });
  for (const l of $$('.notam-label')) l.textContent = 'Reading the bulletin…';
  await loadNotam(pdf);
  renderNotamRow();
  if (!$('#stdCard').hidden) loadStdNotam();
});
renderNotamUpload();
$('#ckWindUpdate').addEventListener('click', async () => {
  const btn = $('#ckWindUpdate');
  btn.disabled = true;
  await Promise.all((inboundNeeded() ? ['outbound', 'inbound'] : ['outbound']).map((dir) => fetchWind(dir, true)));
  btn.disabled = false;
  runFinalCheck();                                     // vent changé : temps, carburant, ETA (TAF) recalculés
});

// ----- Accueil : « What do you need today? », retour d'un élève, M&B standard -----
const hasFlight = () => Boolean(state.form.outbound.trip.departure || state.form.flight.registration);

const APP_INTRO = $('#appHead .intro').textContent;
const STD_INTRO = 'Standard M&B: one sheet with 1h30 of fuel and the TAF of your aerodrome, ready in 10 seconds.';
$('#stdAgree').addEventListener('change', () => onFlightChange(false));
function showView(view) {
  $('#startPanel').hidden = view !== 'start';
  $('#backPanel').hidden = view !== 'back';
  $('#stdCard').hidden = view !== 'std';
  if (view === 'std') { renderNotamUpload(); loadStdNotam(); $('#stdAgree').checked = false; onFlightChange(false); }
  // Accueil : le texte du bandeau suit l'écran ; « Save flight » n'a rien à garder pour la fiche standard
  $('#appHead .intro').textContent = view === 'std' ? STD_INTRO : APP_INTRO;
  for (const b of $$('#appHead [data-flight-save]')) b.hidden = view === 'std';
  if (view === 'back' || view === 'std') flightMsg('');   // « New flight: fill in the steps. » ne reste pas après coup
  // Une seule zone de signature à la main : dans la fiche standard quand elle est ouverte, sinon à l'étape de téléchargement
  if (view === 'std') $('#stdSignSlot').append($('.sign-pad')); else $('.wz[data-step="download"] .signature-row').before($('.sign-pad'));
  if (view === 'std') initSignMode();
  $('#accountCard').hidden = view !== 'account';
  if (view === 'account') $('#accountLink').setAttribute('aria-current', 'page'); else $('#accountLink').removeAttribute('aria-current');
  $('#wizard').hidden = view !== 'wizard';
  const side = view === 'wizard';                     // carte et résumé : seulement là où le vol se prépare
  $('.side').hidden = !side;
  $('.app-layout').classList.toggle('single', !side);
  $('#sumBar').classList.toggle('off', view !== 'wizard');
  if (view !== 'wizard') showSumPop(false);
  document.body.dataset.view = view;
  placeDock();
  if (view === 'back') renderBackPanel();
  window.scrollTo({ top: 0 });
  document.dispatchEvent(new CustomEvent('nm:view', { detail: { view } }));   // version bêta (beta.js)
}

function openWizard(id = 'flight', reachAll = false) {
  showView('wizard');
  if (reachAll) wz.reached = stepOrder().length - 1;
  goTo(id, false);
}

/** Première étape pas encore finie (pour reprendre où on en était). */
const firstOpenStep = () => stepOrder().find((s) => s !== 'download' && !stepOk(s)) || 'download';

function renderBackPanel() {
  if ($('#backPanel').hidden) return;
  const f = state.form.flight;
  $('#backTitle').textContent = [f.date ? flightDay(f.date) : 'Your flight', f.registration].filter(Boolean).join(' · ');
  const routes = NAVS.filter(({ dir }) => dir === 'outbound' || inboundNeeded())
    .map(({ dir }) => routeText(state.form[dir])).filter(Boolean);
  $('#backRoute').textContent = routes.join('  ·  ') || 'Route not chosen yet';
  const missing = Object.keys(state.errors).length;
  const toRead = (state.alerts?.length || 0) + warningCount();
  $('#backStatus').className = `back-status ${state.ready ? (toRead ? 'warn' : 'ok') : 'todo'}`;
  $('#backStatus').innerHTML = !state.checked ? 'Checking your flight…'
    : state.ready ? (toRead ? `<i class="ic ic-warn" aria-hidden="true"></i> Ready to download · ${plural(toRead, 'warning')} to read.` : '<i class="ic ic-check" aria-hidden="true"></i> Ready to download.')
    : `${missing} field${missing === 1 ? '' : 's'} still to fill in.`;
  $('#backGo span').textContent = state.ready ? 'Get my PDFs' : 'Continue where I left off';
  $('#backGo').classList.toggle('pending', !state.ready);
}

$('#startFlight').addEventListener('click', () => openWizard('flight'));
$('#startStd').addEventListener('click', () => showView('std'));
// Vol déjà préparé : sa propre M&B est prête, la standard n'est que pour une mission locale de 1 h 30
$('#backStd').addEventListener('click', async () => {
  // Vol préparé pour un autre jour : rien à proposer, directement la fiche standard
  if (state.form.flight.date !== new Date().toLocaleDateString('en-CA')) { showView('std'); return; }
  const choice = await NavModal.open({
    title: 'Is this what you need today?',
    text: 'Your M&B for the flight you prepared is already ready: get it here. The standard M&B is only for a standard 1h30 mission (local nav, manoeuvres…).',
    actions: [{ label: 'Standard M&B anyway', value: 'std', kind: 'ghost' }, { label: 'My flight’s M&B', value: 'flight', kind: 'primary' }],
  });
  if (choice === 'std') showView('std');
  else if (choice === 'flight') $('#backGo').click();
});
$('#backGo').addEventListener('click', () => {
  const target = state.ready ? 'download' : firstOpenStep();
  showView('wizard');
  wz.reached = stepOrder().indexOf(target);
  goTo(target);                                       // défile jusqu'à l'étape (téléphone, iPad : elle est plus bas)
});
$('#backEdit').addEventListener('click', () => openWizard('flight', true));
$('#backNew').addEventListener('click', () => newFlight());
$('#dlNew').addEventListener('click', () => newFlight());
for (const b of $$('[data-home]')) b.addEventListener('click', () => showView(hasFlight() ? 'back' : 'start'));

/** Nouveau vol : on propose d'abord de garder la route dans « My flights » (si ce n'est pas déjà fait). */
async function newFlight() {
  if (state.form.outbound.trip.departure) {
    const saved = isSynced();
    const choice = await NavModal.open({
      title: saved ? 'Start a new flight?' : 'Did you save your route?',
      text: saved
        ? 'This flight is saved in My flights: you can reopen it or duplicate it anytime.'
        : 'Save the route you made in My flights for future use: next time, duplicate it and gain even more time.',
      actions: saved
        ? [{ label: 'Cancel', value: null, kind: 'ghost' }, { label: 'Start a new flight', value: 'new', kind: 'primary' }]
        : [{ label: 'Start without saving', value: 'new', kind: 'ghost' }, { label: 'Save it, then start', value: 'save', kind: 'primary' }],
    });
    if (!choice) return;
    if (choice === 'save' && !(await saveFlight(null, true))) {
      NavModal.alert('The flight could not be saved. Try again, or start without saving.', { title: 'Not saved' });
      return;
    }
  }
  try { sessionStorage.setItem('navlog-start', 'flight'); } catch (e) { /* rien */ }
  loadDraft(newFlightDraft(), newId(), 'New flight: fill in the steps.');
}

/** Après la connexion : nouveau vol, vol rouvert, ou accueil. */
function initialView() {
  let intent = '';
  try { intent = sessionStorage.getItem('navlog-start') || ''; sessionStorage.removeItem('navlog-start'); } catch (e) { /* rien */ }
  if (intent === 'flight') { openWizard('flight'); return; }
  showView(hasFlight() ? 'back' : 'start');
}

// ----- Connexion, abonnement (PayPal), mot de passe oublié -----
let info = null;                                      // { subscriptions, price, sandbox, provider }
// Moyen de paiement des nouveaux abonnements : Stripe (carte, Apple Pay, Google Pay) ou PayPal ; et celui d'un abonnement en cours
const payWith = () => (info && info.provider === 'stripe' ? 'by card, Apple Pay or Google Pay' : 'with PayPal');
const paidVia = (a) => (a.provider === 'stripe' ? 'by card' : 'with PayPal');
const day = (iso) => (iso ? new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
const val = (id) => $(id).value.trim();

function errorText(id, text) {
  $(id).hidden = !text;
  $(id).textContent = text || '';
}

function gateMsg(text, ok = false) {
  $('#gateMsg').hidden = !text;
  $('#gateMsg').textContent = text || '';
  $('#gateMsg').classList.toggle('ok', ok);
}

/** Un seul panneau visible : loginForm, subscribeForm, forgotForm, resetForm. */
function showPanel(id, message = '', ok = false) {
  document.body.classList.add('gated');               // page d'accueil plein écran (photo, appareils)
  document.body.classList.remove('booting');          // chargement fini : la page de connexion apparaît d'un coup
  $('#app').hidden = true;
  $('#logout').hidden = true;
  $('#menuBtn').hidden = true;
  $('#sopLink').hidden = true;
  $('#accountLink').hidden = true;
  $('#gate').hidden = false;
  for (const f of $$('#gate form')) f.hidden = f.id !== id;
  for (const e of ['#loginError', '#subError', '#resetError']) errorText(e, '');
  $('#subTeaser').hidden = !(info && info.subscriptions && id === 'loginForm');
  gateMsg(message, ok);
  $(`#${id} input:not([type=checkbox])`)?.focus();
}

function signOut(message = '') {
  state.token = '';
  tokenStore.clear();
  showPanel('loginForm', message);
}
$('#logout').addEventListener('click', () => signOut());

// Téléphone (moins de 600 px) : SOP Trainer, My account et Sign out dans un menu derrière un seul bouton
function setMenu(open) {
  $('#prefsLinks').classList.toggle('open', open);
  $('#menuBtn').setAttribute('aria-expanded', String(open));
}
$('#menuBtn').addEventListener('click', () => setMenu(!$('#prefsLinks').classList.contains('open')));
$('#prefsLinks').addEventListener('click', (e) => { if (e.target.closest('a, button')) setMenu(false); });
document.addEventListener('click', (e) => { if (!e.target.closest('#menuBtn, #prefsLinks')) setMenu(false); });
document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && $('#prefsLinks').classList.contains('open')) { setMenu(false); $('#menuBtn').focus(); } });
for (const b of $$('#gate [data-show]')) b.addEventListener('click', () => {
  if (b.dataset.show === 'subscribeForm') subscribeMode('new');
  showPanel(b.dataset.show);
});

function signedIn(token, message = '', remember = false) {
  state.token = token;
  tokenStore.set(token, remember);
  history.replaceState(null, '', location.pathname);  // retire ?paypal / ?reset de l'adresse
  start(message);
}

$('#loginForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  errorText('#loginError', '');
  const student = val('#loginStudent');
  const password = $('#loginPassword').value;
  const remember = $('#loginRemember').checked;
  const { status, data } = await publicApi('login', { student, password, remember });
  if (status === 200) { $('#loginPassword').value = ''; signedIn(data.token, '', remember); return; }
  if (status === 402) { showRenew(student, data.account || {}, password); return; }
  errorText('#loginError', status === 401 ? 'Wrong student code or password.'
    : status === 429 ? 'Too many attempts, try again in 15 minutes.' : `Server error (${status}).`);
});

// Abonnement : nouveau (7 jours d'essai), à terminer (paiement abandonné), à renouveler (même numéro, même mot de passe,
// sans essai) ou ajouté à un compte SOP Trainer (« sop » : code de réduction pré-rempli)
let subMode = 'new';
const plans = () => (info && info.plans) || [];
const chosenPlan = () => plans().find((p) => p.key === ($('#subPlans input:checked')?.value || 'monthly')) || plans()[0];
// Code SOP Trainer : premier mois à moitié prix, formule mensuelle seulement (si la formule existe chez PayPal)
const introPrice = () => plans().find((p) => p.key === 'monthly')?.introPrice || null;
const codeUsable = () => Boolean(introPrice()) && chosenPlan()?.key === 'monthly';
const codeTyped = () => codeUsable() && $('#subCode').value.trim() !== '';
$('#subCode').addEventListener('input', () => subscribeText());

/** Encadré « New to Navlog Maker? » sous la connexion : essai, une tuile par formule, garanties. */
function renderTeaser() {
  const trial = plans().some((x) => x.trial);
  $('#teaserTitle').textContent = trial ? `Try it free for ${info.trialDays} days` : 'Get full access';
  $('#teaserPrices').innerHTML = plans().map((p) => {
    const per = p.months > 1 ? `${(parseFloat(p.price) / p.months).toFixed(2)} € a month` : 'billed monthly';
    return `<div class="tp-tile${p.savedMonths ? ' best' : ''}">
      <span class="tp-name">${esc(p.name)}${p.savedMonths ? ` <em>Save ${p.savedMonths} month${p.savedMonths > 1 ? 's' : ''}</em>` : ''}</span>
      <span class="tp-price">${esc(p.price)}<small>${p.months === 1 ? ' / month' : ` / ${p.months} months`}</small></span>
      <span class="tp-per">${esc(per)}</span></div>`;
  }).join('');
  const points = [
    trial ? `Nothing to pay for ${info.trialDays} days` : null,
    'Cancel anytime from My account',
    `Secure payment ${payWith()}`,
    info.sandbox ? 'Test mode: no real payment' : null,
  ].filter(Boolean);
  $('#teaserPoints').innerHTML = points.map((t) => `<li>${esc(t)}</li>`).join('');
  $('#teaserGo').textContent = trial ? 'Start my free trial' : 'Subscribe';
}

function renderPlans() {
  const box = $('#subPlans');
  box.replaceChildren();
  const monthly = plans().find((p) => p.months === 1);
  for (const [i, p] of plans().entries()) {
    const label = document.createElement('label');
    label.className = 'plan';
    const per = p.months > 1 && monthly ? ` · ${(parseFloat(p.price) / p.months).toFixed(2)} € a month` : '';
    label.innerHTML = `<input type="radio" name="subPlan" value="${p.key}"${i === 0 ? ' checked' : ''} />
      <span class="plan-name">${esc(p.name)}${p.savedMonths ? ` <em class="plan-save">Save ${p.savedMonths} month${p.savedMonths > 1 ? 's' : ''}</em>` : ''}</span>
      <span class="plan-price">${esc(p.price)}</span>
      <span class="plan-every">${p.months === 1 ? 'per month' : `every ${p.months} months${esc(per)}`}</span>`;
    box.append(label);
  }
  box.hidden = plans().length < 2;
  box.addEventListener('change', () => subscribeText());
}

let subAccount = {};
function subscribeMode(mode, account = {}) {
  subMode = mode;
  subAccount = account;
  const trial = mode === 'new' && plans().some((x) => x.trial);
  $('#subTitle').textContent = mode === 'renew' ? (account.plan === 'offerEnded' ? 'Subscribe' : 'Renew your subscription') : mode === 'pending' ? 'Finish your subscription'
    : mode === 'sop' ? 'Add Navlog Maker' : trial ? 'Start your free trial' : 'Subscribe';
  $('#subCode').value = account.sopCode || '';
  subscribeText();
}

function subscribeText() {
  const account = subAccount;
  const p = chosenPlan();
  const label = p ? p.label : '';
  const test = info && info.sandbox ? ' Test mode: no real payment.' : '';
  const coded = codeTyped();
  const trial = subMode === 'new' && p && p.trial && !coded;
  const firstPay = day(new Date(Date.now() + ((info && info.trialDays) || 7) * 864e5).toISOString());
  const halfPrice = `First month ${introPrice()} with your SOP Trainer code, then ${label}, paid ${payWith()} and renewed automatically. Cancel anytime.${test}`;
  const intro = coded && subMode !== 'renew' && subMode !== 'pending' ? halfPrice : {
    new: trial
      ? `${info.trialDays} days free, then ${label}, paid ${payWith()} and renewed automatically. Cancel anytime before ${firstPay}: you pay nothing.${test}`
      : `Full access to Navlog Maker for ${label}, paid ${payWith()} and renewed automatically. Cancel anytime.${test}`,
    pending: `Your payment was not completed. Continue to payment to activate your account (${label}).${coded ? ` With your SOP Trainer code: first month ${introPrice()}.` : ''}${test}`,
    renew: `Your ${account.plan === 'offerEnded' ? 'free access' : 'subscription'} ${account.status === 'suspended' ? 'is suspended (payment refused)' : account.paidUntil ? `ended on ${day(account.paidUntil)}` : 'has ended'}. Subscribe${account.plan === 'offerEnded' ? '' : ' again'} with the same student code and password (${label}).${coded ? ` With your SOP Trainer code: first month ${introPrice()}.` : ''}${test}`,
    sop: `You have SOP Trainer. Add Navlog Maker for ${label}, paid ${payWith()} and renewed automatically. Cancel anytime.${test}`,
  }[subMode];
  $('#subIntro').textContent = intro;
  $('#subCodeRow').hidden = !codeUsable();
  $('#subGo').textContent = trial ? 'Start my free trial' : 'Continue to payment';
}

function showRenew(student, account, password = '') {
  state.token = '';
  tokenStore.clear();
  if (!info || !info.subscriptions) { showPanel('loginForm', 'Your access has ended. Contact your instructor.'); return; }
  subscribeMode(account.plan === 'sop' ? 'sop' : account.status === 'pending' ? 'pending' : 'renew', account);
  $('#subStudent').value = student;
  $('#subEmail').value = account.email || $('#subEmail').value;
  $('#subPassword').value = password;
  $('#subPassword2').value = password;
  showPanel('subscribeForm');
}

// Autre adresse : l'ancien code ne vaut plus, un nouveau sera envoyé
$('#subEmail').addEventListener('input', () => { $('#subEmailCode').value = ''; $('#subEmailCodeRow').hidden = true; });

$('#subscribeForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const password = $('#subPassword').value;
  if (password !== $('#subPassword2').value) { errorText('#subError', 'The two passwords are different.'); return; }
  if (!$('#subTerms').checked) { errorText('#subError', 'Please accept the Terms of sale.'); return; }
  const button = $('#subGo');
  button.disabled = true;
  errorText('#subError', '');
  try {
    const student = val('#subStudent');
    const { status, data } = await publicApi('subscribe', { student, email: val('#subEmail'), password, plan: chosenPlan()?.key || 'monthly',
      code: codeTyped() ? $('#subCode').value.trim() : '', emailCode: val('#subEmailCode') });
    if (status === 422 && (data.field === 'emailCode' || data.field === 'email')) {   // nouveau compte : e-mail à confirmer
      $('#subEmailCodeRow').hidden = data.field !== 'emailCode';
      $(data.field === 'emailCode' ? '#subEmailCode' : '#subEmail').focus();
    }
    if (status === 200) {
      // Code de reprise : au retour de PayPal, connexion directe dans ce navigateur
      try { sessionStorage.setItem('navlog-resume', JSON.stringify({ student, resume: data.resume })); } catch (err) { /* rien */ }
      location.href = data.approveUrl;
      return;
    }
    errorText('#subError', status === 422 ? data.message
      : status === 429 ? 'Too many attempts, try again later.'
      : status === 503 ? 'Subscriptions are not open yet.' : `Server error (${status}).`);
  } catch (err) {
    errorText('#subError', err.message);
  } finally {
    button.disabled = false;
  }
});

$('#forgotForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  await publicApi('forgot', { student: val('#forgotStudent') });
  showPanel('loginForm', 'If an email address is linked to this student code, a link was sent to it. Check your inbox (and spam folder).', true);
});

$('#resetForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const password = $('#resetPassword').value;
  if (password !== $('#resetPassword2').value) { errorText('#resetError', 'The two passwords are different.'); return; }
  const p = new URLSearchParams(location.search);
  const { status, data } = await publicApi('reset', { student: p.get('student'), token: p.get('reset'), password });
  if (status === 200 && data.token) { signedIn(data.token, 'Password changed.'); return; }
  if (status === 200) {
    history.replaceState(null, '', location.pathname);
    showPanel('loginForm', 'Password changed. Sign in.', true);
    return;
  }
  errorText('#resetError', status === 422 ? data.message : status === 429 ? 'Too many attempts, try again later.' : `Server error (${status}).`);
});

// Retour de PayPal : l'abonnement peut mettre quelques secondes à devenir actif
async function paypalReturn(student) {
  showPanel('loginForm', 'Checking your payment…', true);
  $('#loginStudent').value = student;
  let saved = {};
  try { saved = JSON.parse(sessionStorage.getItem('navlog-resume') || '{}'); } catch (err) { /* rien */ }
  const resume = saved.student === student ? saved.resume : '';
  for (let i = 0; i < 8; i++) {
    const { status, data } = await publicApi('confirm', { student, resume });
    if (status === 200 && data.active === null) {        // autre navigateur que celui du paiement : rien n'est dit sur le compte
      history.replaceState(null, '', location.pathname);
      showPanel('loginForm', 'If your payment went through, sign in with your student code and password.', true);
      return;
    }
    if (status === 200 && data.active) {
      try { sessionStorage.removeItem('navlog-resume'); } catch (err) { /* rien */ }
      if (data.token) { signedIn(data.token, 'Welcome! A confirmation email is on its way.'); return; }
      history.replaceState(null, '', location.pathname);
      showPanel('loginForm', `Subscription active, next payment on ${day(data.nextBilling)}. Sign in with your student code and password.`, true);
      return;
    }
    await new Promise((r) => setTimeout(r, 2500));
  }
  history.replaceState(null, '', location.pathname);
  showPanel('loginForm', 'The payment is not confirmed yet. If you paid, wait a minute, then sign in.');
}

// ----- Mon compte : formule, essai gratuit, prochain prélèvement, mot de passe, résiliation -----
// Jours avant une date (calendrier local) : 0 = aujourd'hui, 1 = demain
const daysUntil = (iso) => {
  const a = new Date(); a.setHours(0, 0, 0, 0);
  const b = new Date(iso); b.setHours(0, 0, 0, 0);
  return Math.round((b - a) / 864e5);
};
const inDays = (n) => (n <= 0 ? 'today' : n === 1 ? 'tomorrow' : `in ${n} days`);

function renderAccount(account, message = '') {
  if (!account) return;
  let text;
  if (account.plan !== 'paid') {
    const until = account.freeUntil ? ` until ${day(account.freeUntil)}` : '';
    text = account.sopFree === false ? `Offered by Nicolas: ${until ? `access${until}` : 'unlimited access'} to Navlog Maker.`
      : `Offered by Nicolas: ${until ? `access${until}` : 'unlimited access'} to Navlog Maker and SOP Trainer.`;
  } else if (account.trialEnds && account.status === 'active') {
    const n = daysUntil(account.trialEnds);
    text = `Free trial: ${n <= 0 ? 'last day' : `${n} day${n > 1 ? 's' : ''} left`}. First payment of ${account.price} on ${day(account.nextBilling)} (${account.planName} plan), ${paidVia(account)}. Cancel anytime before that: you pay nothing.`;
  } else if (account.trialEnds) {
    text = `Free trial cancelled: you keep access until ${day(account.paidUntil)}. You will not be charged.`;
  } else if (account.status === 'active') {
    text = `${account.planName} plan: next payment of ${account.price} on ${day(account.nextBilling)}, ${paidVia(account)}.`;
  } else {
    text = `Cancelled: you keep access until ${day(account.paidUntil)}. You will not be charged again.`;
  }
  $('#accountText').textContent = message ? `${message} ${text}` : text;
  $('#cancelSub').hidden = account.plan !== 'paid' || account.status !== 'active';
  const student = state.data.student || '';
  $('#accStudentLabel').textContent = `Student ${student}`;
  $('#accStudent').textContent = student;
  $('#accEmail').textContent = account.email || 'Not given yet';
  $('#accEmailField').hidden = account.hasEmail;
  $('#accSopRow').hidden = !SOP_LIVE;
  $('#accSop').textContent = account.sop ? 'Yours for life.'
    : account.plan !== 'paid' ? (account.sopFree === false ? 'Not included.' : 'Offered by Nicolas.')
    : 'Included in your Navlog Maker subscription.';
}

$('#cancelSub').addEventListener('click', async () => {
  const a = state.data.account;
  const ok = await NavModal.confirm(a.trialEnds
    ? `You are in your free trial: you will not be charged. You keep access until ${day(a.paidUntil)}, then the site is locked.`
    : `You keep access until ${day(a.paidUntil)}, then the site is locked. You will not be charged again.`,
  { title: 'Cancel your subscription?', ok: 'Cancel subscription', cancel: 'Keep it', danger: true });
  if (!ok) return;
  const button = $('#cancelSub');
  button.disabled = true;
  try {
    const res = await api('cancel', {});
    state.data.account = res.account;
    renderAccount(state.data.account);
    renderTrialBanner();
  } catch (err) {
    if (!err.gate) $('#accountText').textContent = `${err.message}. Try again, or ${a.provider === 'stripe' ? 'write to contact@berthiernicolas.fr' : 'cancel in your PayPal account'}.`;
  } finally {
    button.disabled = false;
  }
});

/**
 * Nouveau mot de passe (et e-mail s'il manque) : null si c'est enregistré, sinon [message, champ].
 * v(nom) lit les champs current / password / password2 / email ; forced : compte créé par l'instructeur.
 */
async function savePassword(v, forced) {
  const needEmail = !state.data?.account?.hasEmail;
  if (v('password').trim().length < 8) return ['The new password needs at least 8 characters.', 'password'];
  if (v('password') !== v('password2')) return ['The two new passwords are different.', 'password2'];
  if (needEmail && (forced || v('email').trim()) && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v('email').trim())) return ['Enter a valid email address.', 'email'];
  try {
    const { status, data } = await apiRaw('password', { current: v('current'), password: v('password'), email: v('email').trim(), remember: tokenStore.remembered() });
    if (status === 429) return ['Too many attempts, try again in 15 minutes.'];
    if (status !== 200) return [data.message || `Server error (${status}).`, data.field];
    state.token = data.token;
    tokenStore.set(data.token, tokenStore.remembered());
    state.data.account = data.account;
    renderAccount(state.data.account);
    return null;
  } catch (err) {
    return err.gate ? null : [err.message];
  }
}

// Mot de passe obligatoire pour un compte créé par l'instructeur (avec l'e-mail s'il manque)
let passwordPrompt = null;
function choosePassword() {
  if (passwordPrompt) return passwordPrompt;
  const form = document.createElement('form');
  form.className = 'pw-form';
  form.noValidate = true;
  form.innerHTML = `
    <label>New password<input type="password" name="password" autocomplete="new-password" maxlength="64" placeholder="8 characters minimum" /></label>
    <label>Confirm new password<input type="password" name="password2" autocomplete="new-password" maxlength="64" /></label>
    ${state.data?.account?.hasEmail ? '' : `<label>Email<input type="email" name="email" autocomplete="email" maxlength="120" />
      <span class="hint">Used for "Forgot password?" and a few tips. Never shared.</span></label>`}
    <p class="error-text" hidden></p>`;
  const error = $('.error-text', form);
  const submit = async (modal) => {
    error.hidden = true;
    modal.busy(true);
    const fail = await savePassword((n) => (form.elements[n] ? form.elements[n].value : ''), true);
    modal.busy(false);
    if (!fail) return true;
    error.hidden = false;
    error.textContent = fail[0];
    if (fail[1]) form.elements[fail[1]]?.focus();
    return false;
  };
  form.addEventListener('submit', (e) => { e.preventDefault(); form.closest('.nm-dialog')?.querySelector('.nm-actions .primary')?.click(); });
  passwordPrompt = NavModal.open({
    title: 'Choose your own password',
    text: 'Nicolas created this account for you. Choose your own password to continue: nobody else will know it, not even him.',
    content: form,
    dismissible: false,
    actions: [{ label: 'Save password', value: true, kind: 'primary', onClick: submit }],
  }).then((v) => { passwordPrompt = null; return v === true; });
  return passwordPrompt;
}

// Vrai numéro d'élève demandé par Nicolas (compte suspect) : rappel à chaque visite, obligatoire après la date.
// Enregistré : le compte passe sous ce numéro et la page se recharge avec le nouveau jeton.
let codePrompt = null;
function askCode(overdue) {
  if (codePrompt) return codePrompt;
  const deadline = state.data?.account?.codeCheck?.deadline;
  const form = document.createElement('form');
  form.className = 'pw-form';
  form.noValidate = true;
  form.innerHTML = `
    <label>Your student code<input name="code" autocapitalize="characters" autocomplete="off" maxlength="6" placeholder="e.g. 26201 or U24010" /></label>
    <label>Type it again<input name="code2" autocapitalize="characters" autocomplete="off" maxlength="6" /></label>
    <button type="submit" hidden></button>
    <p class="error-text" hidden></p>`;
  const error = $('.error-text', form);
  const fail = (text, name) => { error.hidden = false; error.textContent = text; if (name) form.elements[name].focus(); return false; };
  const submit = async (modal) => {
    error.hidden = true;
    const code = form.elements.code.value.trim().toUpperCase();
    if (!/^U?\d{5}$/.test(code)) return fail('Your student code is 5 digits (U and 5 digits for university students), as given by the school.', 'code');
    if (code !== form.elements.code2.value.trim().toUpperCase()) return fail('The two codes are different.', 'code2');
    modal.busy(true);
    try {
      const { status, data } = await apiRaw('code', { student: code, remember: tokenStore.remembered() });
      if (status !== 200) return fail(status === 429 ? 'Too many attempts, try again in 15 minutes.' : data.message || `Server error (${status}).`);
      tokenStore.set(data.token, tokenStore.remembered());
      location.reload();
      return true;
    } catch (err) {
      return err.gate ? true : fail(err.message);
    } finally {
      modal.busy(false);
    }
  };
  form.addEventListener('submit', (e) => { e.preventDefault(); form.closest('.nm-dialog')?.querySelector('.nm-actions .primary')?.click(); });
  codePrompt = NavModal.open({
    title: 'Confirm your student code',
    text: overdue
      ? 'Your account is restricted: enter your real student code, as given by the school, to use Navlog Maker and SOP Trainer again. Your password, flights and subscription stay the same.'
      : `This account does not seem to use your real student code. Enter the code given by the school before ${day(deadline)}, or access to your account will be restricted (see our Terms of sale). Your password, flights and subscription stay the same.`,
    content: form,
    dismissible: !overdue,
    actions: [...(overdue ? [] : [{ label: 'Later', value: false }]), { label: 'Save my code', value: true, kind: 'primary', onClick: submit }],
  }).then((v) => { codePrompt = null; return v === true; });
  return codePrompt;
}

// « My account » : changement de mot de passe sur la page (l'ancien est demandé, les autres appareils sont déconnectés)
async function changePassword() {
  const field = (n) => $(`#accPw [name="${n}"]`);
  const button = $('#changePw');
  $('#accPwError').hidden = true;
  $('#accPwDone').hidden = true;
  button.disabled = true;
  const fail = field('current').value ? await savePassword((n) => field(n).value, false) : ['Enter your current password.', 'current'];
  button.disabled = false;
  if (fail) {
    $('#accPwError').textContent = fail[0];
    $('#accPwError').hidden = false;
    if (fail[1]) field(fail[1])?.focus();
    return;
  }
  for (const n of ['current', 'password', 'password2', 'email']) field(n).value = '';
  $('#accPwDone').textContent = 'Password changed. Use it next time on Navlog Maker and SOP Trainer.';
  $('#accPwDone').hidden = false;
}
$('#changePw').addEventListener('click', changePassword);
$('#accPw').addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); changePassword(); } });   // pas de <form> : Entrée à la main

// Bandeau des 2 derniers jours d'essai : fermé, il revient à la connexion suivante
function renderTrialBanner() {
  const a = state.data.account;
  const n = a.trialEnds && a.status === 'active' ? daysUntil(a.trialEnds) : 99;
  let closed = false;
  try { closed = sessionStorage.getItem('navlog-trial-banner') === a.trialEnds; } catch (e) { /* rien */ }
  $('#trialBanner').hidden = n > 2 || closed;
  if (n > 2) return;
  $('#trialText').textContent = `Your free trial ends ${inDays(n)}. Keep your navlogs flowing for ${a.priceLabel.replace(' per month', ' a month')}, ${paidVia(a)}. Cancel anytime.`;
}
$('#trialClose').addEventListener('click', () => {
  try { sessionStorage.setItem('navlog-trial-banner', state.data.account.trialEnds); } catch (e) { /* rien */ }
  $('#trialBanner').hidden = true;
});
$('#trialManage').addEventListener('click', () => showView('account'));
$('#accountLink').addEventListener('click', () => showView('account'));

// ----- Tableau des départs (page de connexion) : chiffres réels, palettes qui tournent, heure de Burgos -----
function renderStats(stats) {
  const box = $('#heroStats');
  if (!stats) return;
  box.hidden = false;
  startClock();
  const els = $$('[data-stat]', box);
  const final = (el) => String(Math.max(0, Math.round(Number(stats[el.dataset.stat]) || 0)));
  // Une palette par chiffre ; le lecteur d'écran lit directement la valeur
  for (const el of els) {
    el.setAttribute('aria-label', final(el));
    // Les bons chiffres d'emblée : sans animation (tableau jamais atteint, mouvement réduit), rien de faux n'est affiché
    el.replaceChildren(...[...final(el)].map((digit) => {
      const tile = document.createElement('span');
      tile.className = 'flap';
      tile.setAttribute('aria-hidden', 'true');
      tile.textContent = digit;
      return tile;
    }));
  }
  if (matchMedia('(prefers-reduced-motion: reduce)').matches) return;
  // Chaque palette tourne chiffre après chiffre, puis s'arrête sur le bon, de gauche à droite et ligne après ligne
  const flipAll = () => els.forEach((el, row) => {
    [...el.children].forEach((tile, i) => {
      const target = final(el)[i];
      let turns = 10 + i * 4 + row * 5;
      tile.textContent = String(Math.floor(Math.random() * 10));   // part d'un chiffre au hasard, tourne jusqu'au bon
      const timer = setInterval(() => {
        turns -= 1;
        tile.textContent = turns <= 0 ? target : String((Number(tile.textContent) + 1) % 10);
        tile.classList.remove('turn');
        void tile.offsetWidth;                          // relance l'animation de la palette
        tile.classList.add('turn');
        if (turns <= 0) clearInterval(timer);
      }, 75);
    });
  });
  // Téléphone : le tableau est plus bas dans la page, il tourne quand on y arrive
  const io = new IntersectionObserver((entries) => {
    if (!entries.some((e) => e.isIntersecting)) return;
    io.disconnect();
    setTimeout(flipAll, 350);
  }, { threshold: .3 });
  io.observe(box);
}

// Heure et date de Burgos, comme l'horloge d'un tableau d'aéroport
function startClock() {
  const time = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Madrid', hour: '2-digit', minute: '2-digit' });
  const date = new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/Madrid', weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' });
  const tick = () => {
    const now = new Date();
    $('#fidsTime').textContent = time.format(now);
    $('#fidsTime').dateTime = now.toISOString();
    $('#fidsDate').textContent = date.format(now);
  };
  tick();
  setInterval(tick, 15000);
}

// ----- Mise à jour du site : une page restée ouverte (téléphone, onglet) propose de se recharger -----
// tools/deploy.php pose la version dans la page (meta app-version) et dans version.json ; au retour sur la page,
// on compare. Nouvelle version : compte à rebours de 3 s puis rechargement forcé. La saisie est gardée (brouillon local).
const updateCheck = { last: 0, open: false };
async function checkVersion() {
  const mine = $('meta[name="app-version"]')?.content || 'dev';
  const now = Date.now();
  if (mine === 'dev' || updateCheck.open || document.visibilityState !== 'visible' || now - updateCheck.last < 30_000) return;
  updateCheck.last = now;
  let latest = '';
  let release = '';
  try {
    const v = await (await fetch(`version.json?t=${now}`, { cache: 'no-store' })).json();
    latest = v.version || '';
    release = (document.documentElement.dataset.ui === 'beta' && v.beta) || v.release || '';
  } catch (e) { updateCheck.last = 0; return; }          // iPhone / iPad : réseau pas encore prêt au retour sur la page, on réessaie à la minute
  if (!latest || latest === mine) return;
  updateCheck.open = true;
  if (state.data) saveDraft();
  const box = document.createElement('div');
  box.className = 'update-wait';
  box.innerHTML = '<span class="boot-ring" aria-hidden="true"></span><p>A new version of the site is ready. Refreshing in <b>3</b>&nbsp;s: your inputs are kept on this device.</p>';
  const left = $('b', box);
  NavModal.open({
    title: release ? `Navlog Maker ${release} is here` : 'Navlog Maker was updated',
    content: box,
    actions: [],
    dismissible: false,
    alert: true,
  });
  let n = 3;
  const t = setInterval(() => {
    left.textContent = String(--n);
    if (n <= 0) { clearInterval(t); location.reload(); }
  }, 1000);
}
$('#release').textContent = `Navlog Maker ${shownRelease()}`.trim();
document.addEventListener('visibilitychange', checkVersion);
window.addEventListener('focus', checkVersion);
window.addEventListener('pageshow', checkVersion);   // Safari : page reprise de son cache
setInterval(checkVersion, 60_000);                   // iPad / iPhone : pas toujours d'évènement au retour, on regarde chaque minute
setTimeout(checkVersion, 5000);

// ----- Démarrage -----
(async () => {
  const p = new URLSearchParams(location.search);
  info = (await publicApi('info').catch(() => ({ data: null }))).data;
  if (info && info.subscriptions) renderTeaser();
  if (info && info.subscriptions) renderPlans();
  renderStats(info && info.stats);
  if (p.get('manage')) {                                 // lien de l'e-mail de fin d'essai : « My account » après la connexion
    try { sessionStorage.setItem('navlog-manage', '1'); } catch (e) { /* rien */ }
    history.replaceState(null, '', location.pathname);
  }
  if (p.get('paypal') === 'return' && p.get('student')) { paypalReturn(p.get('student')); return; }
  if (p.get('paypal') === 'cancel') {
    history.replaceState(null, '', location.pathname);
    subscribeMode('new');
    $('#subStudent').value = p.get('student') || '';
    showPanel('subscribeForm', 'Payment cancelled: nothing was charged.');
    return;
  }
  if (p.get('reset') && p.get('student')) {
    $('#resetFor').textContent = `Student code ${p.get('student')}: choose a new password.`;
    showPanel('resetForm');
    return;
  }
  if (state.token) start(); else showPanel('loginForm');
})();
