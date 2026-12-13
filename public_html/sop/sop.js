// =====================================================================
// SOP Trainer — page /sop. Même compte et même jeton que Navlog Maker
// (localStorage / sessionStorage « navlog-token »). Le contenu (chapitres,
// questions) vient de /navlog/api/sop.php : seulement ce qui a été relu et
// approuvé dans l'admin. La correction des réponses se fait ici ; le
// serveur garde la progression (chapitres lus, réponses, examens blancs).
// =====================================================================
'use strict';

const API = '/navlog/api/';
const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const RELEASE = { 'X-Navlog-Release': $('meta[name="app-release"]')?.content || '?' };

const store = {
  get(k) { try { return JSON.parse(localStorage.getItem(k)); } catch (e) { return null; } },
  set(k, v) { try { localStorage.setItem(k, JSON.stringify(v)); } catch (e) { /* stockage indisponible */ } },
  del(k) { try { localStorage.removeItem(k); } catch (e) { /* idem */ } },
};
// Même rangement que Navlog Maker : « Keep me signed in » = localStorage, sinon sessionStorage
const tokenStore = {
  get() { try { return localStorage.getItem('navlog-token') ? store.get('navlog-token') : JSON.parse(sessionStorage.getItem('navlog-token')); } catch (e) { return null; } },
  set(token, remember) {
    this.clear();
    if (remember) { store.set('navlog-token', token); return; }
    try { sessionStorage.setItem('navlog-token', JSON.stringify(token)); } catch (e) { /* stockage indisponible */ }
  },
  clear() { store.del('navlog-token'); try { sessionStorage.removeItem('navlog-token'); } catch (e) { /* idem */ } },
};

const S = {
  token: tokenStore.get() || '',
  student: '',
  topics: [],
  exam: { count: 40, minutes: 60, pass: 75 },
  progress: { read: {}, q: {}, exams: [] },
  quiz: null,        // entraînement en cours
  run: null,         // examen blanc en cours (gardé dans localStorage)
  timer: 0,
};

// ----- Petits outils -----
function h(tag, attrs = {}, ...children) {
  const el = document.createElement(tag);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (v === null || v === undefined || v === false) continue;
    if (k === 'class') el.className = v;
    else if (k === 'text') el.textContent = v;
    else if (k === 'html') el.innerHTML = v;             // seulement du texte déjà échappé (inline)
    else if (k.startsWith('on')) el.addEventListener(k.slice(2), v);
    else el.setAttribute(k, v === true ? '' : v);
  }
  for (const c of children.flat()) if (c !== null && c !== undefined && c !== false) el.append(c instanceof Node ? c : String(c));
  return el;
}
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
/** Texte du contenu : échappé, puis **gras** seulement. */
const inline = (s) => esc(s).replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
/** Même chose, avec une majuscule en tête (points clés, cases de tableau, listes) : « no AFIS » → « No AFIS ». */
const capInline = (s) => inline(String(s ?? '').replace(/^([*"“(\s]*)([a-z])/, (_, pre, c) => pre + c.toUpperCase()));
const shuffle = (list) => { const a = [...list]; for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; } return a; };
const pct = (x) => Math.round(100 * x);
const plural = (n, word) => `${n} ${word}${n === 1 ? '' : 's'}`;
const view = () => $('#view');
const topicById = (id) => S.topics.find((t) => t.id === id);
const allQuestions = () => S.topics.flatMap((t) => t.questions);
// Pictos dessinés à la main (trait, 24 × 24) : chapitres, sections, blocs
const ICONS = {
  book: '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5"/><path d="M8 7h7"/>',
  target: '<circle cx="12" cy="12" r="8"/><circle cx="12" cy="12" r="4"/><circle cx="12" cy="12" r=".6" fill="currentColor"/>',
  clock: '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
  chart: '<path d="M4 20V4"/><path d="M4 20h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/>',
  tower: '<path d="M9.5 21 10.5 12h3l1 9"/><path d="M6.5 8h11L16 12H8z"/><path d="M12 8V5"/><path d="M9.5 5h5"/><path d="M5 21h14"/>',
  plane: '<path d="M12 2.5c.9 0 1.5.8 1.5 1.8V9l7 4v2l-7-2v4.5l2.5 2v1.5L12 20l-4 1v-1.5l2.5-2V13l-7 2v-2l7-4V4.3c0-1 .6-1.8 1.5-1.8z"/>',
  signpost: '<path d="M12 21V3"/><path d="M6 5h10l2.5 2.5L16 10H6z"/><path d="M18 12H8l-2.5 2.5L8 17h10z"/>',
  route: '<circle cx="6" cy="19" r="2"/><circle cx="18" cy="5" r="2"/><path d="M8 19h6.5a3.5 3.5 0 0 0 0-7h-5a3.5 3.5 0 0 1 0-7H16"/>',
  headset: '<path d="M4 15v-3a8 8 0 0 1 16 0v3"/><rect x="3" y="14" width="4" height="6" rx="1.5"/><rect x="17" y="14" width="4" height="6" rx="1.5"/><path d="M19 20a3 3 0 0 1-3 2h-2"/>',
  circuit: '<path d="M9 6h6a6 6 0 0 1 0 12H9A6 6 0 0 1 9 6z"/><path d="M11 3.5 13.5 6 11 8.5"/><path d="M8.5 18h7" stroke-width="3"/>',
  lifebuoy: '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/><path d="m5.6 5.6 3.6 3.6M14.8 14.8l3.6 3.6M18.4 5.6l-3.6 3.6M9.2 14.8l-3.6 3.6"/>',
  clipboard: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 3h6v3H9z"/><path d="m8.5 12 1.5 1.5 3-3"/><path d="M8.5 17h7"/>',
  compass: '<circle cx="12" cy="12" r="9"/><path d="m15.5 8.5-2 5-5 2 2-5z"/>',
  user: '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
  cap: '<path d="M2 9.5 12 5l10 4.5-10 4.5z"/><path d="M6 11.5V16c0 1.2 2.7 3 6 3s6-1.8 6-3v-4.5"/><path d="M22 9.5V15"/>',
  info: '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 7.5h.01"/>',
  alert: '<path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4.5"/><path d="M12 17h.01"/>',
  bulb: '<path d="M9 18h6"/><path d="M10 21h4"/><path d="M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2V16h5v-.1c0-.8.4-1.5 1-2A6 6 0 0 0 12 3z"/>',
  chat: '<path d="M21 15a2 2 0 0 1-2 2H8l-4 4V5a2 2 0 0 1 2-2h13a2 2 0 0 1 2 2z"/><path d="M8 8.5h8M8 12h5"/>',
  table: '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
  map: '<path d="m9 4-6 2v14l6-2 6 2 6-2V4l-6 2z"/><path d="M9 4v14M15 6v14"/>',
  star: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
  checkCircle: '<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.7 2.7L16.5 9.5"/>',
  check: '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
  cross: '<path d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>',
  half: '<circle cx="12" cy="12" r="8"/><path d="M12 4a8 8 0 0 1 0 16z" fill="currentColor"/>',
  arrowRight: '<path d="M5 12h14"/><path d="m13 6 6 6-6 6"/>',
  arrowLeft: '<path d="M19 12H5"/><path d="m11 6-6 6 6 6"/>',
  search: '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.4-4.4"/>',
  chevron: '<path d="m6 9 6 6 6-6"/>',
  list: '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4.5 6h.01M4.5 12h.01M4.5 18h.01"/>',
  doc: '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/>',
  waves: '<circle cx="12" cy="12" r="1.5"/><path d="M8.5 15.5a5 5 0 0 1 0-7M15.5 8.5a5 5 0 0 1 0 7M5.6 18.4a9 9 0 0 1 0-12.8M18.4 5.6a9 9 0 0 1 0 12.8"/>',
  radioOff: '<circle cx="12" cy="12" r="1.5"/><path d="M8.5 15.5a5 5 0 0 1 0-7M15.5 8.5a5 5 0 0 1 0 7M5.6 18.4a9 9 0 0 1 0-12.8M18.4 5.6a9 9 0 0 1 0 12.8"/><path d="M3 3l18 18"/>',
  runway: '<path d="M8 21 10 3M16 21 14 3"/><path d="M12 6v2M12 11v2M12 16v2"/>',
  zone: '<circle cx="12" cy="12" r="9" stroke-dasharray="3 3"/><circle cx="12" cy="12" r="2"/>',
  cloud: '<path d="M7 18h10a4 4 0 0 0 .5-8 6 6 0 0 0-11.4 1.5A3.3 3.3 0 0 0 7 18z"/>',
  gauge: '<path d="M4.5 18a9 9 0 1 1 15 0"/><path d="m12 13 4-4"/><circle cx="12" cy="13" r="1.3"/>',
  fuel: '<path d="M4 21V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v16"/><path d="M3 21h12"/><path d="M6.5 7h5v4h-5z"/><path d="M14 10h2a2 2 0 0 1 2 2v4a1.5 1.5 0 0 0 3 0V9l-3-3"/>',
  wind: '<path d="M3 8h10a3 3 0 1 0-3-3"/><path d="M3 12h15a3 3 0 1 1-3 3"/><path d="M3 16h7"/>',
  propeller: '<circle cx="12" cy="12" r="1.8"/><path d="M12 10.2C11 6 11.2 3 12 3s1 3 0 7.2zM13.6 12.9c3.4 2.7 4.9 5.3 4.4 5.8s-3.3-.9-5.9-4.6zM10.4 12.9c-3.4 2.7-4.9 5.3-4.4 5.8s3.3-.9 5.9-4.6z"/>',
  thermo: '<path d="M14 14.8V5a2 2 0 0 0-4 0v9.8a4 4 0 1 0 4 0z"/><path d="M12 9v7"/>',
  parking: '<rect x="4" y="4" width="16" height="16" rx="3"/><path d="M10 16V8h3a2.5 2.5 0 0 1 0 5h-3"/>',
  holding: '<path d="M3 7h18M3 10.5h18"/><path d="M3 14h18M3 17.5h18" stroke-dasharray="2.5 2.5"/>',
  exit: '<path d="M10 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4"/><path d="m14 8 4 4-4 4"/><path d="M18 12H9"/>',
  tag: '<path d="M3 12V4h8l10 10-8 8z"/><circle cx="7.5" cy="8" r="1.3"/>',
  users: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8"/><path d="M18 14a6.5 6.5 0 0 1 3.5 6"/>',
  rotate: '<path d="M20 12a8 8 0 1 1-2.3-5.7"/><path d="M20 4v5h-5"/>',
  power: '<path d="M12 3v8"/><path d="M6.3 7a8 8 0 1 0 11.4 0"/>',
  flame: '<path d="M12 3c.5 3.5 5 5.5 5 10.5a5 5 0 0 1-10 0c0-2.5 1.5-4 2.5-5 .3 1.8 1.2 2.7 2.2 3C11 9 11 6 12 3z"/>',
  siren: '<path d="M7 18v-6a5 5 0 0 1 10 0v6"/><path d="M5 21h14v-3H5z"/><path d="M12 3v2M4.2 6.2l1.4 1.4M19.8 6.2l-1.4 1.4"/>',
  link: '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1"/><path d="M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
  split: '<circle cx="6" cy="19" r="2"/><circle cx="6" cy="5" r="2"/><circle cx="18" cy="8" r="2"/><path d="M6 7v10"/><path d="M18 10c0 3.5-3 5.5-7.5 5.5H6.5"/>',
  pin: '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/>',
  triangle: '<path d="M12 4.5 20.5 19h-17z"/><circle cx="12" cy="4.5" r="1.3"/><circle cx="20.5" cy="19" r="1.3"/><circle cx="3.5" cy="19" r="1.3"/>',
  wrench: '<path d="M15 4a5 5 0 0 0-4.6 6.9l-6.9 6.9a1.8 1.8 0 0 0 2.6 2.6l6.9-6.9A5 5 0 0 0 20 9l-3 1-2.5-2.5 1-3z"/>',
  flag: '<path d="M5 21V4"/><path d="M5 4h12l-2.5 4L17 12H5"/>',
  layers: '<path d="m12 3 9 5-9 5-9-5z"/><path d="m3 13 9 5 9-5"/>',
  moon: '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>',
  listCheck: '<path d="M11 6h9M11 12h9M11 18h9"/><path d="m3.5 6 1.5 1.5 3-3M3.5 12l1.5 1.5 3-3M3.5 18l1.5 1.5 3-3"/>',
  trending: '<path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/>',
  eye: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  shield: '<path d="M12 3 4.5 6v6c0 4.5 3.2 7.8 7.5 9 4.3-1.2 7.5-4.5 7.5-9V6z"/>',
  takeoff: '<path d="M3 20h18"/><path d="M5 16 18 6"/><path d="M12 6h6v6"/>',
  landing: '<path d="M3 20h18"/><path d="m6 6 12 10"/><path d="M18 10v6h-6"/>',
};
/** Picto en ligne (trait) ; la taille vient de la classe. */
const glyph = (name, cls = 'gl') => h('span', { class: cls, 'aria-hidden': 'true',
  html: `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${ICONS[name] || ICONS.book}</svg>` });
const reduceMotion = () => matchMedia('(prefers-reduced-motion: reduce)').matches;

$('#release').textContent = `SOP Trainer ${RELEASE['X-Navlog-Release']}`;

// ----- Serveur -----
class GateError extends Error {}
/**
 * Appel au serveur avec le jeton. { raw: true } : renvoie { status, data } sans rien ouvrir (formulaires) ;
 * { token } : autre jeton (null : sans jeton, actions publiques).
 */
async function api(action, body, { raw = false, token = S.token } = {}) {
  const res = await fetch(`${API}sop.php?action=${action}`, {
    method: body ? 'POST' : 'GET',
    headers: { ...(token === null ? {} : { 'X-Access-Code': token }), ...RELEASE, ...(body ? { 'Content-Type': 'application/json' } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  if (raw) return { status: res.status, data: await res.json().catch(() => ({})) };
  if (res.status === 401) { gate('Please sign in again.'); throw new GateError('401'); }
  if (res.status === 402) {
    gate(NO_ACCESS, true);
    if (shop.open) { $('#buyStudent').value = S.student; gatePanel('buyForm'); }
    throw new GateError('402');
  }
  if (res.status === 403) {
    const data = await res.json().catch(() => ({}));
    if (data.error === 'code_required') askCode(null);
    else if (data.error === 'must_change') choosePassword(S.token, remembered(), data.needEmail !== false);
    else gate('Access refused by the server. Reload the page, or sign in again.');
    throw new GateError('403');
  }
  if (!res.ok) throw Object.assign(new Error(`Server error (${res.status})`), { status: res.status });
  return res.json().catch((e) => { throw Object.assign(e, { status: res.status }); });   // 2xx illisible : reçu quand même
}

// Envoi en arrière-plan (réponses, examens) : file d'attente dans localStorage, par numéro d'élève
// (iPad partagé : jamais les réponses d'un élève envoyées sur le compte d'un autre). Rejouée au démarrage,
// après chaque envoi réussi et au retour du réseau. La progression revient du serveur.
const pendingKey = () => `sop-pending-${S.student}`;
let flushing = null;
function save(action, body) {
  if (!S.student) return Promise.resolve();
  let list = store.get(pendingKey()) || [];
  if (action === 'answers') {                          // seule la dernière réponse à chaque question compte
    const ids = new Set(body.results.map((x) => x.id));
    list = list.map((it) => (it.action === 'answers' && !it.sending ? { ...it, body: { results: it.body.results.filter((x) => !ids.has(x.id)) } } : it))
      .filter((it) => it.action !== 'answers' || it.body.results.length);
  }
  list.push({ k: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`, action, body });
  store.set(pendingKey(), list);
  return flush();
}
/** Envoie la file dans l'ordre, une requête à la fois (l'examen arrive avant ses réponses). */
function flush() {
  if (flushing) return flushing;                       // la boucle en cours relit la file : elle prendra le nouvel envoi
  // Aucun chapitre publié (relecture en cours) : le serveur ignorerait les réponses, elles seraient perdues
  if (!S.topics.length) return Promise.resolve();
  const key = pendingKey();
  const known = new Set(allQuestions().map((q) => q.id));
  flushing = (async () => {
    let failed = false;
    const skip = new Set();
    for (;;) {
      // Envoi en cours dans un autre onglet (moins de 20 s) : pas deux fois la même réponse
      const it = (store.get(key) || []).find((x) => !skip.has(x.k) && !(x.sending && Date.now() - x.sending < 20000));
      if (!it) break;
      // Question pas (ou plus) publiée : gardée pour plus tard, jamais envoyée dans le vide
      const later = it.action === 'answers' ? it.body.results.filter((x) => !known.has(x.id)) : [];
      const body = later.length ? { results: it.body.results.filter((x) => known.has(x.id)) } : it.body;
      if (later.length && !body.results.length) { skip.add(it.k); continue; }
      store.set(key, (store.get(key) || []).map((x) => (x.k === it.k ? { ...x, sending: Date.now() } : x)));
      let sent = false;
      let drop = false;
      try {
        const r = await api(it.action, body);
        if (r.progress) S.progress = r.progress;
        sent = true;
      } catch (err) {
        // Reçu (2xx, même illisible) : retiré, une réponse rejouée compterait deux fois. 4xx définitif (422, question
        // supprimée…) : abandonné, sinon il reviendrait sans fin. Hors ligne, 5xx, 401/402/403/429 : gardé.
        sent = err.status >= 200 && err.status < 300;
        drop = err.status >= 400 && err.status < 500 && ![401, 402, 403, 429].includes(err.status);
        failed = !sent && !drop;
      }
      const done = sent || drop;
      const left = (store.get(key) || []).flatMap((x) => {
        if (x.k !== it.k) return [x];
        const { sending, ...rest } = x;
        if (!done) return [rest];
        skip.add(x.k);
        return later.length ? [{ ...rest, body: { results: later } }] : [];
      });
      store.set(key, left);
      if (failed) break;
    }
    $('#pending').hidden = !failed;
  })().finally(() => { flushing = null; });
  return flushing;
}
window.addEventListener('online', () => { if (S.student && !$('#app').hidden) flush(); });

// ----- Connexion -----
// Accès : compte de la classe, abonnement Navlog Maker en cours, ou SOP Trainer acheté (paiement unique, à vie)
let shop = { open: false };                          // achat ouvert (PayPal configuré), prix
const NO_ACCESS = 'This account has no SOP Trainer access: no Navlog Maker subscription in progress. '
  + '<a href="/navlog/">Renew Navlog Maker</a>, or get SOP Trainer for life below.';

function gate(message = '', html = false, ok = false) {
  document.body.classList.remove('booting');
  $('#app').hidden = true;
  $('#tabs').hidden = true;
  $('#logout').hidden = true;
  $('#accountLink').hidden = true;
  $('#gate').hidden = false;
  const msg = $('#gateMsg');
  msg.hidden = !message;
  msg.className = ok ? 'gate-msg ok' : 'gate-msg';
  if (html) msg.innerHTML = message; else msg.textContent = message;
  clearInterval(S.timer);
}
/** Panneau visible : connexion, choix du mot de passe ou achat. */
function gatePanel(id) {
  for (const f of ['loginForm', 'pwForm', 'codeForm', 'buyForm']) $(`#${f}`).hidden = id !== f;
  $(`#${id} input:not([type=checkbox])`)?.focus();
}
const publicApi = (action, body) => api(action, body, { raw: true, token: null });
$('#loginForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const student = $('#loginStudent').value.trim();
  const password = $('#loginPassword').value;
  const remember = $('#loginRemember').checked;
  $('#loginGo').disabled = true;
  try {
    const { status, data } = await publicApi('login', { student, password, remember });
    if (status === 200 && data.token) {
      tokenStore.set(data.token, remember);
      S.token = data.token;
      $('#loginPassword').value = '';
      await start();
      return;
    }
    if (status === 402 && shop.open) {
      // Pas d'accès : achat proposé sur ce compte (même numéro, même mot de passe)
      $('#buyStudent').value = student;
      $('#buyPassword').value = password;
      $('#buyPassword2').value = password;
      gate(data.pending ? 'Your payment for SOP Trainer was not completed. Continue to payment below to finish it.' : NO_ACCESS, true);
      gatePanel('buyForm');
      return;
    }
    if (status === 403 && data.token) {                  // compte donné par l'école : mot de passe à choisir, ici même
      $('#loginPassword').value = '';
      choosePassword(data.token, remember, data.needEmail !== false);
      return;
    }
    const messages = {
      401: 'Wrong student code or password.',
      429: 'Too many attempts, try again in 15 minutes.',
      402: 'This account has no SOP Trainer access. <a href="/navlog/">Renew Navlog Maker</a> to use SOP Trainer.',
    };
    gate(messages[status] || 'Sign-in failed, try again.', status === 402);
  } catch (err) {
    gate('No connection. Check your network and try again.');
  } finally {
    $('#loginGo').disabled = false;
  }
});

// ----- Vrai numéro d'élève demandé par Nicolas (compte suspect) -----
// deadline : rappel avec « Later » ; null : date passée, accès bloqué tant que le numéro n'est pas donné.
// Enregistré : le compte passe sous ce numéro, nouveau jeton.
const codeError = (text) => { $('#codeError').hidden = !text; $('#codeError').textContent = text; };
function askCode(deadline) {
  const when = deadline && new Date(deadline).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' });
  gate();
  $('#codeIntro').textContent = deadline
    ? `This account does not seem to use your real student code. Enter the code given by the school before ${when}, or access to your account will be restricted (see our Terms of sale). Your password, progress and purchase stay the same.`
    : 'Your account is restricted: enter your real student code, as given by the school, to use SOP Trainer and Navlog Maker again. Your password, progress and purchase stay the same.';
  $('#codeLater').hidden = !deadline;
  codeError('');
  gatePanel('codeForm');
}
$('#codeLater').addEventListener('click', () => { S.codeLater = true; gatePanel('loginForm'); start(); });
$('#codeForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  codeError('');
  const code = $('#codeNew').value.trim().toUpperCase();
  if (!/^U?\d{5}$/.test(code)) { codeError('Your student code is 5 digits (U and 5 digits for university students), as given by the school.'); return; }
  if (code !== $('#codeNew2').value.trim().toUpperCase()) { codeError('The two codes are different.'); return; }
  $('#codeGo').disabled = true;
  try {
    const { status, data } = await api('code', { student: code, remember: remembered() }, { raw: true });
    if (status === 200 && data.token) {
      tokenStore.set(data.token, remembered());
      S.token = data.token;
      $('#codeNew').value = $('#codeNew2').value = '';
      gatePanel('loginForm');
      await start();
      return;
    }
    if (status === 401) { gate('Please sign in again.'); gatePanel('loginForm'); return; }
    codeError(status === 422 ? data.message : status === 429 ? 'Too many attempts, try again in 15 minutes.' : `Server error (${status}).`);
  } catch (err) {
    codeError('No connection. Check your network and try again.');
  } finally {
    $('#codeGo').disabled = false;
  }
});

// ----- Première connexion : mot de passe (et e-mail) choisis ici, même règles que Navlog Maker -----
// Le jeton reçu ne sert qu'à ça tant que le mot de passe n'est pas choisi ; le nouveau jeton ouvre SOP Trainer.
const remembered = () => { try { return !!localStorage.getItem('navlog-token'); } catch (e) { return false; } };
let pwPending = { token: '', remember: false };
const pwError = (text) => { $('#pwError').hidden = !text; $('#pwError').textContent = text; };
function choosePassword(token, remember, needEmail) {
  pwPending = { token, remember };
  gate('Welcome! Choose your own password to start.', false, true);
  $('#pwEmailRow').hidden = !needEmail;
  $('#pwEmail').required = needEmail;
  pwError('');
  gatePanel('pwForm');
}
$('#pwBack').addEventListener('click', () => { pwPending = { token: '', remember: false }; tokenStore.clear(); S.token = ''; gate(); gatePanel('loginForm'); });
$('#pwForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  pwError('');
  const password = $('#pwNew').value;
  if (password.trim().length < 8) { pwError('The new password needs at least 8 characters.'); return; }
  if (password !== $('#pwNew2').value) { pwError('The two passwords are different.'); return; }
  const button = $('#pwGo');
  button.disabled = true;
  try {
    const { status, data } = await api('password', { password, email: $('#pwEmail').value.trim(), remember: pwPending.remember },
      { raw: true, token: pwPending.token });
    if (status === 200 && data.token) {
      tokenStore.set(data.token, pwPending.remember);
      S.token = data.token;
      pwPending = { token: '', remember: false };
      for (const id of ['pwNew', 'pwNew2', 'pwEmail']) $(`#${id}`).value = '';
      gatePanel('loginForm');                            // panneau par défaut au prochain verrouillage
      await start();
      return;
    }
    if (status === 401) { gate('Please sign in again.'); gatePanel('loginForm'); return; }
    pwError(status === 422 ? data.message : status === 429 ? 'Too many attempts, try again in 15 minutes.' : `Server error (${status}).`);
  } catch (err) {
    pwError('No connection. Check your network and try again.');
  } finally {
    button.disabled = false;
  }
});

// ----- Achat : paiement unique avec PayPal, accès à vie -----
$('#buyShow').addEventListener('click', () => { gate(); gatePanel('buyForm'); });
$('#buyBack').addEventListener('click', () => { gate(); gatePanel('loginForm'); });
// Autre adresse : l'ancien code ne vaut plus, un nouveau sera envoyé
$('#buyEmail').addEventListener('input', () => { $('#buyEmailCode').value = ''; $('#buyEmailCodeRow').hidden = true; });
const buyError = (text) => { $('#buyError').hidden = !text; $('#buyError').textContent = text; };
$('#buyForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  buyError('');
  const password = $('#buyPassword').value;
  if (password !== $('#buyPassword2').value) { buyError('The two passwords are different.'); return; }
  if (!$('#buyTerms').checked) { buyError('Please accept the Terms of sale.'); return; }
  const button = $('#buyGo');
  button.disabled = true;
  try {
    const student = $('#buyStudent').value.trim();
    const { status, data } = await publicApi('buy', { student, email: $('#buyEmail').value.trim(), password, terms: true,
      emailCode: $('#buyEmailCode').value.trim() });
    if (status === 422 && (data.field === 'emailCode' || data.field === 'email')) {   // nouveau compte : e-mail à confirmer
      $('#buyEmailCodeRow').hidden = data.field !== 'emailCode';
      $(data.field === 'emailCode' ? '#buyEmailCode' : '#buyEmail').focus();
    }
    if (status === 200) {
      // Code de reprise : au retour de PayPal, connexion directe dans ce navigateur
      try { sessionStorage.setItem('sop-resume', JSON.stringify({ student, resume: data.resume })); } catch (err) { /* rien */ }
      location.href = data.approveUrl;
      return;
    }
    buyError(status === 422 ? data.message : status === 429 ? 'Too many attempts, try again later.'
      : status === 503 ? 'Purchases are not open yet.' : `Server error (${status}).`);
  } catch (err) {
    buyError('No connection. Check your network and try again.');
  } finally {
    button.disabled = false;
  }
});

/** Prix et ouverture de l'achat, lus sur le serveur. */
async function loadShop() {
  try {
    const { status, data } = await publicApi('info');
    if (status !== 200) return;
    shop = data;
  } catch (err) { return; }
  $('#buyTeaser').hidden = !shop.open;
  if (!shop.open) return;
  $('#gatePrice').textContent = `Included with Navlog Maker, or ${shop.price} one-off for life`;
  $('#buyTeaser .buy-price').textContent = shop.price;
  $('#buyIntro').textContent = `${shop.price} one-off (Spanish VAT included), paid ${shop.provider === 'stripe' ? 'by card, Apple Pay or Google Pay' : 'with PayPal'}. No subscription.${shop.sandbox ? ' Test mode: no real payment.' : ''}`;
  $('#buyGo').textContent = `Pay ${shop.price}${shop.provider === 'stripe' ? '' : ' with PayPal'}`;
  if (shop.introPrice) $('#buyPoint2').textContent = `A code for your first month of Navlog Maker at ${shop.introPrice} instead of ${shop.monthlyPrice}`;
}

/** Retour de PayPal : le paiement est relu et encaissé par le serveur (quelques secondes). */
async function paypalReturn(student) {
  gate('Checking your payment…', false, true);
  $('#loginStudent').value = student;
  let saved = {};
  try { saved = JSON.parse(sessionStorage.getItem('sop-resume') || '{}'); } catch (err) { /* rien */ }
  const resume = saved.student === student ? saved.resume : '';
  history.replaceState(null, '', location.pathname);
  for (let i = 0; i < 8; i++) {
    const { status, data } = await publicApi('confirm', { student, resume }).catch(() => ({ status: 0, data: {} }));
    if (status === 200 && data.paid === null) {        // autre navigateur que celui du paiement : rien n'est dit sur le compte
      gate('If your payment went through, sign in with your student code and password.', false, true);
      return;
    }
    if (status === 200 && data.paid && data.token) {
      try { sessionStorage.removeItem('sop-resume'); } catch (err) { /* rien */ }
      tokenStore.set(data.token, false);
      S.token = data.token;
      S.flash = 'Welcome to SOP Trainer! Your receipt and your Navlog Maker code are on their way by email.';
      await start();
      return;
    }
    await new Promise((r) => setTimeout(r, 2500));
  }
  gate('The payment is not confirmed yet. If you paid, wait a minute, then sign in.');
}
$('#logout').addEventListener('click', () => {
  tokenStore.clear();
  S.token = '';
  gate('Signed out.');
  $('#gateMsg').className = 'gate-msg ok';
});

// ----- Démarrage -----
async function start() {
  if (!S.token) { gate(); return; }
  try {
    const [content, progress] = await Promise.all([api('content'), api('progress')]);
    S.student = content.student;
    S.topics = content.topics;
    S.exam = content.exam;
    S.preview = content.preview === true;
    S.progress = progress.progress;
    S.run = restoreRun();
    S.quiz = restoreQuiz();
    if (content.codeCheck && !S.codeLater) { askCode(content.codeCheck.deadline); return; }
  } catch (err) {
    if (!(err instanceof GateError)) gate('Could not load SOP Trainer. Check your connection and reload the page.');
    return;
  }
  document.body.classList.remove('booting');
  $('#gate').hidden = true;
  $('#app').hidden = false;
  $('#tabs').hidden = S.topics.length === 0;
  $('#logout').hidden = false;
  $('#accountLink').hidden = false;
  route();
  flush();                                             // réponses restées en attente (hors ligne la dernière fois)
}
$('#accountLink').addEventListener('click', () => go('#account'));
$('#skipLink').addEventListener('click', (e) => {
  e.preventDefault();
  const target = $('#app').hidden ? $('#gate form:not([hidden]) input:not([type=checkbox])') : view();
  target?.focus();
});
window.addEventListener('hashchange', route);

function route() {
  if ($('#app').hidden) return;
  const [page, arg] = location.hash.slice(1).split('/');
  for (const a of $$('#tabs a')) {
    const on = a.dataset.tab === (page || 'home');
    a.classList.toggle('on', on);
    if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
  }
  const tab = $(`#tabs a[data-tab="${page || 'home'}"]`);
  document.title = `${page === 'study' && arg ? topicById(arg)?.title || 'Study' : page === 'account' ? 'My account' : tab ? tab.textContent : 'Home'} · SOP Trainer`;
  clearInterval(S.timer);
  for (const d of $$('dialog[open]')) d.close();        // fenêtre d'une autre page (examen fini à la fin du temps…)
  if (S.cleanup) { S.cleanup(); S.cleanup = null; }       // sommaire suivi au défilement d'un chapitre
  document.body.dataset.view = page === 'study' && arg ? 'chapter' : (page || 'home');
  topHeight();
  view().replaceChildren();
  if (S.preview && !(page === 'exam' && arg === 'run') && page !== 'practice') {
    view().append(h('p', { class: 'gate-msg ok', text: 'Preview: you see every chapter and question, approved or not. Students only see what you approve in the admin (SOP review).' }));
  }
  if (S.flash) {                                     // message d'accueil après l'achat, une fois
    view().append(h('p', { class: 'gate-msg ok', text: S.flash }));
    S.flash = '';
  }
  hideAcr();
  if (page === 'glossary') {
    let focus = '';
    try { focus = decodeURIComponent(arg || ''); } catch (e) { /* adresse mal formée : liste entière */ }
    renderGlossary(focus);
    return;
  }
  if (page === 'account') { renderMyAccount(); return; }
  if (S.topics.length === 0) { renderEmpty(); return; }
  if (page === 'study' && arg) renderChapter(arg);
  else if (page === 'study') renderStudy();
  else if (page === 'practice' && arg === 'run' && S.quiz) renderQuiz();
  else if (page === 'practice') renderPracticeSetup();
  else if (page === 'exam' && arg === 'run' && S.run && !S.run.done) renderExamRun();
  else if (page === 'exam' && arg === 'result' && S.run && S.run.done) renderExamResult();
  else if (page === 'exam') renderExamIntro();
  else renderHome();
  window.scrollTo({ top: 0, behavior: 'instant' });
}
const go = (hash) => { if (location.hash === hash) route(); else location.hash = hash; };
// Hauteur de la barre du haut (elle passe sur deux lignes sur téléphone) : pour les éléments collants
function topHeight() { document.documentElement.style.setProperty('--top-h', `${$('.top').offsetHeight}px`); }
window.addEventListener('resize', topHeight);

// ----- Mon compte : accès aux deux outils, e-mail, mot de passe (même compte que Navlog Maker) -----
async function renderMyAccount() {
  const box = h('div', { class: 'account' }, h('p', { class: 'muted', text: 'Loading…' }));
  view().append(h('p', { class: 'label accent', text: `Student ${S.student}` }), h('h1', { text: 'My account' }), box);
  let a;
  try { a = await api('account'); } catch (err) {
    if (!(err instanceof GateError)) box.replaceChildren(h('p', { class: 'error-text', text: 'Could not load your account. Check your connection.' }));
    return;
  }
  const day = (iso) => new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });
  const sopText = {
    offered: 'Offered by Nicolas.',
    bought: `Yours for life${a.boughtAt ? `, bought on ${day(a.boughtAt)}` : ''}.`,
    included: `Included in your Navlog Maker subscription${a.paidUntil ? `, until ${day(a.paidUntil)} at least` : ''}.`,
  }[a.sop];
  const navText = {
    offered: 'Offered by Nicolas.',
    subscription: 'Subscription in progress: manage it in My account on Navlog Maker.',
    none: a.code && a.introPrice ? `Not included. Your code ${a.code} gives your first month for ${a.introPrice}.` : 'Not included.',
  }[a.navlog];
  const row = (label, text, extra) => h('div', { class: 'acc-row' }, h('span', { class: 'acc-label', text: label }), h('span', {}, text, extra || ''));
  const navLink = h('a', { href: '/navlog/', text: a.navlog === 'none' ? 'Get Navlog Maker' : 'Open Navlog Maker' });

  // Changement de mot de passe : l'ancien est demandé ; les autres appareils sont déconnectés
  const form = h('form', { class: 'card acc-form', novalidate: true });
  const field = (label, id, type, auto, extra = {}) => h('label', {}, label, h('input', { type, id, autocomplete: auto, maxlength: type === 'email' ? 120 : 64, ...extra }));
  const err = h('p', { class: 'error-text', hidden: true });
  const done = h('p', { class: 'gate-msg ok', hidden: true });
  const save = h('button', { type: 'submit', class: 'primary', text: 'Change password' });
  form.append(h('h2', { text: 'Change password' }),
    h('p', { class: 'hint', text: 'One password for SOP Trainer and Navlog Maker. Your other devices are signed out.' }),
    h('div', { class: 'acc-fields' },
      field('Current password', 'accCurrent', 'password', 'current-password', { required: true }),
      field('New password', 'accNew', 'password', 'new-password', { required: true, placeholder: '8 characters minimum' }),
      field('Confirm new password', 'accNew2', 'password', 'new-password', { required: true }),
      a.email ? null : field('Email (to reset your password if you forget it)', 'accEmail', 'email', 'email')),
    h('div', { class: 'row gate-actions' }, save), err, done);
  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    err.hidden = true;
    done.hidden = true;
    const v = (id) => $(`#${id}`)?.value || '';
    const fail = (text, id) => { err.textContent = text; err.hidden = false; if (id) $(`#${id}`)?.focus(); };
    if (!v('accCurrent')) return fail('Enter your current password.', 'accCurrent');
    if (v('accNew').trim().length < 8) return fail('The new password needs at least 8 characters.', 'accNew');
    if (v('accNew') !== v('accNew2')) return fail('The two new passwords are different.', 'accNew2');
    save.disabled = true;
    try {
      const { status, data } = await api('password', { current: v('accCurrent'), password: v('accNew'), email: v('accEmail').trim(), remember: remembered() }, { raw: true });
      if (status === 200 && data.token) {
        tokenStore.set(data.token, remembered());
        S.token = data.token;
        for (const id of ['accCurrent', 'accNew', 'accNew2', 'accEmail']) if ($(`#${id}`)) $(`#${id}`).value = '';
        done.textContent = 'Password changed. Use it next time on SOP Trainer and Navlog Maker.';
        done.hidden = false;
        return;
      }
      if (status === 401) { gate('Please sign in again.'); gatePanel('loginForm'); return; }
      const ids = { current: 'accCurrent', password: 'accNew', email: 'accEmail' };
      fail(status === 422 ? data.message : status === 429 ? 'Too many attempts, try again in 15 minutes.' : `Server error (${status}).`, ids[data.field]);
    } catch (e2) {
      fail('No connection. Check your network and try again.');
    } finally {
      save.disabled = false;
    }
  });

  box.replaceChildren(
    h('div', { class: 'card acc-card' },
      row('Student code', S.student),
      row('Email', a.email || 'Not given yet'),
      row('SOP Trainer', sopText),
      row('Navlog Maker', navText, h('span', {}, ' ', navLink))),
    form,
    h('p', { class: 'hint', html: 'Forgot your password? Use <a href="/navlog/">Forgot password?</a> on the Navlog Maker sign-in page. To change your email address, write to <a href="mailto:contact@berthiernicolas.fr">contact@berthiernicolas.fr</a>.' }),
  );
}

function renderEmpty() {
  // Aucun chapitre approuvé pour l'instant (relecture en cours) : la progression déjà faite reste sur le serveur
  const p = S.progress || {};
  const before = Object.keys(p.q || {}).length || Object.keys(p.read || {}).length || (p.exams || []).length;
  view().append(
    h('p', { class: 'label accent', text: 'SOP Trainer' }),
    h('h1', { text: before ? 'Back soon' : 'Coming soon' }),
    h('p', { class: 'intro', text: before
      ? 'The chapters and questions are being updated and checked by the school. They will be back soon, and your progress is kept.'
      : 'The chapters and questions are being checked before they go live. Come back in a few days!' }),
    h('p', {}, 'Meanwhile, the ', h('a', { href: '#glossary', text: 'glossary of abbreviations' }), ' is open.'),
  );
}

// ----- Statistiques tirées de la progression -----
function stats() {
  const q = S.progress.q || {};
  const known = new Set(allQuestions().map((x) => x.id));
  const answered = Object.entries(q).filter(([id]) => known.has(id));
  const sum = answered.reduce((s, [, v]) => s + Number(v.last || 0), 0);
  const read = S.topics.filter((t) => S.progress.read[t.id]).length;
  const exams = S.progress.exams || [];
  const byTopic = S.topics.map((t) => {
    const list = t.questions.map((x) => q[x.id]).filter(Boolean);
    const s = list.reduce((a, v) => a + Number(v.last || 0), 0);
    return { t, n: list.length, rate: list.length ? s / list.length : null, total: t.questions.length };
  });
  return { answered: answered.length, total: known.size, accuracy: answered.length ? sum / answered.length : null, read, exams, byTopic };
}

// ----- Accueil -----
function renderHome() {
  const st = stats();
  const next = S.topics.find((t) => !S.progress.read[t.id]);
  const scored = st.byTopic.filter((x) => enough(x.n, x.total)).sort((a, b) => b.rate - a.rate);
  const best = scored[0];
  const worst = scored.length > 1 ? scored[scored.length - 1] : null;
  const focus = next || worst?.t || S.topics[0];
  const fs = chapterStats(focus);
  const started = st.read > 0 || st.answered > 0;
  const minutes = S.topics.reduce((a, t) => a + readMinutes(t), 0);
  const left = S.topics.filter((t) => !S.progress.read[t.id]).reduce((a, t) => a + readMinutes(t), 0);
  const running = S.run && !S.run.done;

  const finding = [
    worst && worst.rate < S.exam.pass / 100 ? `${worst.t.title} is your weakest chapter at ${pct(worst.rate)}%.` : '',
    next ? `${started ? 'Next up' : 'Start with'}: ${next.title}, about ${readMinutes(next)} min.` : 'All chapters read: keep practising until exam mode feels easy.',
  ].filter(Boolean).join(' ');
  view().append(h('header', { class: 'dash-head' },
    h('div', {}, h('h1', { text: 'Your progress' }), h('p', { text: finding })),
    h('p', { class: 'dash-scope', text: `LEBG · Student ${S.student}` })));
  if (running) view().append(h('p', { class: 'gate-msg ok' }, 'You have an exam in progress. ', h('a', { href: '#exam/run', text: 'Resume it' })));

  // Prochain chapitre : le geste le plus fréquent, à un clic
  const nextCard = h('aside', { class: 'dash-next' },
    h('div', { class: 'next-inner' },
      h('h2', { text: next ? 'Up next' : 'Review next' }),
      ring(fs.total ? fs.answered / fs.total : 0, 150, 7, h('span', { class: 'ring-big' }, h('b', { text: readMinutes(focus) }), h('small', { text: 'min' }))),
      h('p', { class: 'next-title', text: focus.title }),
      h('p', { class: 'next-sub', text: `${fs.answered} of ${fs.total} questions answered` }),
      h('a', { class: 'button', href: `#study/${focus.id}`, text: next ? (started ? 'Continue studying' : 'Start studying') : 'Review it' })),
    h('a', { class: 'pill', href: '#practice', text: 'Practice' }),
    h('a', { class: 'pill', href: '#glossary', text: 'Glossary' }));

  // Parcours : un point de route par chapitre, trait plein jusqu'au prochain chapitre (déjà « volé »), pointillé ensuite
  const ROW = 64;
  const OFFSET = [22, 16, 12, 22, 14, 18];
  const xOf = (i) => (i % 2 ? 1 : -1) * OFFSET[i % OFFSET.length];
  const yOf = (i) => ROW * i + ROW / 2;
  const leg = (from, to) => { let d = `M${xOf(from)} ${yOf(from)}`; for (let i = from + 1; i <= to; i++) d += ` C${xOf(i - 1)} ${yOf(i - 1) + ROW / 2} ${xOf(i)} ${yOf(i) - ROW / 2} ${xOf(i)} ${yOf(i)}`; return d; };
  const n = S.topics.length;
  const here = next ? S.topics.indexOf(next) : n - 1;
  const routeRow = (t, i) => {
    const cs = chapterStats(t);
    const read = Boolean(S.progress.read[t.id]);
    const isNext = t === next;
    const sub = isNext ? `Up next · about ${readMinutes(t)} min`
      : cs.rate !== null ? (enough(cs.answered, cs.total) ? `${pct(cs.rate)}% right · ${gradeLabel(cs.rate)}` : `${cs.answered} of ${cs.total} answered`)
        : read ? 'Read' : `About ${readMinutes(t)} min to read`;
    const node = isNext && cs.rate === null ? ring(0, 50, 3, glyph('plane'))
      : !read && cs.rate === null ? h('span', { class: 'route-dot' }) : chapterRing(t, 50, 3);
    return h('li', { class: `route-row ${i % 2 ? 'left' : 'right'}${isNext ? ' is-next' : ''}`, style: `--x:${xOf(i)}px` },
      h('a', { href: `#study/${t.id}` }, h('span', { class: 'route-node' }, node),
        h('span', { class: 'route-text' }, h('b', { text: t.title }), h('small', { text: sub }))));
  };
  const routeBox = h('section', { class: 'dash-route', 'aria-label': 'Chapters' },
    h('a', { class: 'pill', href: '#study', text: 'All chapters' }),
    h('div', { class: 'route', style: `--row:${ROW}px` },
      h('span', { class: 'route-line', 'aria-hidden': 'true', html: `<svg viewBox="-60 0 120 ${ROW * n}" width="120" height="${ROW * n}"><path class="todo" d="${leg(0, n - 1)}"/>${here ? `<path class="flown" d="${leg(0, here)}"/>` : ''}</svg>` }),
      h('ol', {}, S.topics.map(routeRow))),
    h('a', { class: 'pill exam', href: running ? '#exam/run' : '#exam', text: running ? 'Resume the exam' : 'Exam mode' }));

  // Scores, temps, avancement, examens
  const nameScore = (label, x) => h('p', { class: 'stat-line' }, h('span', { class: 'stat-key', text: label }), h('span', { class: 'stat-name', text: x.t.title }), h('b', { text: `${pct(x.rate)}%` }));
  const overall = h('article', { class: 'card stat' },
    ring(st.accuracy, 92, 6, st.accuracy === null ? '–' : `${pct(st.accuracy)}%`, st.accuracy === null ? 'good' : scoreTone(st.accuracy)),
    h('div', { class: 'stat-body' }, h('h2', { text: 'Overall score' }),
      best ? [nameScore('Best', best), worst ? nameScore('Worst', worst) : ''] : h('p', { class: 'stat-note', text: 'Answer about a third of a chapter\'s questions to see your best and worst chapters.' })));
  const timeCell = (label, min) => h('div', {}, h('small', { text: label }), min === null ? h('span', { class: 'hm none', text: '–' }) : hm(min));
  const time = h('article', { class: 'card times' },
    h('div', {}, h('h2', { text: 'Reading time' }), timeCell('Total', minutes), timeCell('Left', left)),
    h('div', {}, h('h2', { text: 'Next chapter' }), timeCell('To read', next ? readMinutes(next) : null),
      h('div', {}, h('small', { text: 'Questions' }), h('span', { class: 'hm' }, h('b', { text: next ? chapterStats(next).answered : '–' }), next ? h('small', { text: ` / ${next.questions.length}` }) : ''))));
  const course = h('article', { class: 'card stat' },
    ring(st.read / n, 92, 6, `${pct(st.read / n)}%`, 'deep'),
    h('div', { class: 'stat-body' }, h('h2', { text: 'Course progress' }),
      h('p', { class: 'stat-line' }, h('span', { class: 'stat-name', text: 'Completed chapters' }), h('b', { text: `${st.read} / ${n}` })),
      h('p', { class: 'stat-line' }, h('span', { class: 'stat-name', text: 'Answered questions' }), h('b', { text: `${st.answered} / ${st.total}` }))));
  const last = st.exams.slice(-2);
  const examCell = (e) => h('div', { class: 'exam-cell' },
    h('small', { text: new Date(e.at).toLocaleDateString('en-GB', { day: 'numeric', month: 'short' }) }),
    ring(e.score / 100, 84, 6, `${e.score}%`, e.pass ? 'good' : scoreTone(e.score / 100)), hm(e.min));
  const exams = h('article', { class: 'card exams' }, h('h2', { text: 'Exam mode scores' }),
    last.length ? h('div', { class: 'exam-cells' }, last.map(examCell)) : '',
    last.length < 2 ? h('p', { class: 'stat-note' }, `${S.exam.count} questions, ${S.exam.minutes} minutes, pass mark ${S.exam.pass}%. `, h('a', { class: 'link', href: '#exam', text: 'Start one' })) : '');

  view().append(h('div', { class: 'dash' }, nextCard, routeBox, h('div', { class: 'dash-stats' }, overall, time, course, exams)));
}

/** Anneau de progression : x de 0 à 1 (0 ou null : anneau vide), contenu au centre. */
function ring(x, size, stroke, content, tone = 'good') {
  const sw = 36 * stroke / size;
  const r = 18 - sw / 2;
  const el = h('span', { class: `ring ${tone}`, style: `--s:${size}px;font-size:${Math.round(size * .24)}px`,
    html: `<svg viewBox="0 0 36 36" aria-hidden="true"><circle class="track" cx="18" cy="18" r="${r}" stroke-width="${sw}"/>${x > 0 ? `<circle class="value" cx="18" cy="18" r="${r}" stroke-width="${sw}" pathLength="100" stroke-dasharray="0 100"/>` : ''}</svg>` });
  el.append(h('span', { class: 'ring-in' }, content));
  if (x > 0) requestAnimationFrame(() => el.querySelector('.value').setAttribute('stroke-dasharray', `${Math.min(100, pct(x))} 100`));
  return el;
}
const scoreTone = (x) => (x >= S.exam.pass / 100 ? 'good' : x >= .5 ? 'mid' : 'low');
const gradeLabel = (x) => (x >= .9 ? 'Almost perfect' : x >= S.exam.pass / 100 ? 'Well done' : x >= .5 ? 'Not bad' : 'Need to improve');
/** Assez de réponses dans un chapitre pour juger son score (environ 30 %, au moins 3). */
const enough = (answered, total) => answered >= Math.max(3, Math.ceil(0.3 * total));
/** Anneau d'un chapitre : questions répondues sur le total (le % de bonnes réponses est écrit à côté), sinon lu, sinon son picto. */
function chapterRing(t, size, stroke) {
  const { answered, total, rate } = chapterStats(t);
  if (answered) {
    const ok = enough(answered, total);
    const el = ring(answered / total, size, stroke, h('small', { class: 'ring-frac', text: `${answered}/${total}` }), ok ? scoreTone(rate) : 'good');
    el.setAttribute('role', 'img');
    el.setAttribute('aria-label', `${answered} of ${total} questions answered${ok ? `, ${pct(rate)}% right` : ''}`);
    return el;
  }
  return S.progress.read[t.id] ? ring(1, size, stroke, glyph('check')) : ring(0, size, stroke, glyph(CHAPTER_ICON[t.id]));
}
/** Durée en mots : « 48 min », « 1 h 05 min ». */
function hm(min) {
  const text = min < 60 ? `${min} min` : `${Math.floor(min / 60)} h ${String(min % 60).padStart(2, '0')} min`;
  return h('span', { class: 'hm', text });
}

// ----- Étude -----
const CHAPTER_ICON = { lebg: 'tower', fleet: 'plane', ground: 'signpost', procedures: 'route', radio: 'headset', circuit: 'circuit',
  emergency: 'lifebuoy', planning: 'clipboard', navigation: 'compass', solo: 'user', training: 'cap' };
// Photo de chaque chapitre (img/ch-<id>.jpg, petite version -s pour les cartes et le fond de page) :
// cadrage, et crédit pour les photos de Wikimedia Commons (licence CC BY-SA : auteur, licence et source obligatoires)
const COMMONS = 'https://commons.wikimedia.org/wiki/File:';
const CHAPTER_PHOTO = {
  lebg: { pos: '50% 45%', alt: 'Burgos Airport terminal', by: 'Forjamus', lic: 'Public domain', file: 'Aero_Burgos.jpg' },
  fleet: { pos: '60% 55%', alt: 'A school Tecnam next to the fuel trailer at Burgos' },
  ground: { pos: '50% 28%', alt: 'Runway marking and holding point lines on a taxiway' },
  procedures: { pos: '50% 45%', alt: 'A light aircraft just after take-off' },
  radio: { pos: '50% 40%', alt: 'A pilot in a light aircraft cockpit', by: 'U.S. Navy, Joe Kane', lic: 'Public domain', file: 'Cockpit_Piper_PA-28_US_Navy_091109-N-9643K-696.jpg' },
  circuit: { pos: '50% 50%', alt: 'A biplane manoeuvring in a blue sky' },
  emergency: { pos: '40% 72%', alt: 'A light aircraft on a beach after a forced landing' },
  planning: { pos: '50% 55%', alt: 'Pilot logbook, VFR chart, plotter and headset on a desk' },
  navigation: { pos: '50% 72%', alt: 'The Burgos countryside seen from the cockpit' },
  solo: { pos: '50% 62%', alt: 'A Tecnam Sierra on the apron', by: 'Adrian Pingstone', lic: 'Public domain', file: 'Tecnam_Sierra_P2002_(G-CWFS)_at_Cotswold_Airport_England_18Jun2016_arp.jpg' },
  training: { pos: '50% 50%', alt: 'A Tecnam instrument panel', by: 'Airbat', lic: 'Public domain', file: 'Tecnam_P96_golf_cockpit.JPG' },
};
const photoVars = (id, small) => `--photo:url("img/ch-${id}${small ? '-s' : ''}.jpg");--pos:${CHAPTER_PHOTO[id]?.pos || '50% 50%'}`;
/** Crédit d'une photo de Wikimedia Commons, seulement si sa licence l'exige (CC BY…) : rien pour le domaine public ni pour nos photos. */
function photoCredit(p) {
  if (!p?.by || !p.licUrl) return '';
  const link = (href, text) => h('a', { href, target: '_blank', rel: 'noopener', text });
  return h('p', { class: 'lh-credit' }, 'Photo: ', link(COMMONS + p.file, p.by), ' · ', p.licUrl ? link(p.licUrl, p.lic) : p.lic, ' · Wikimedia Commons', p.licUrl ? ', resized' : '');
}
// Picto d'une section d'après les mots de son titre (le premier qui correspond)
const SECTION_ICON = [
  [/communications failure/i, 'radioOff'], [/low cloud|first IFR/i, 'cloud'], [/night/i, 'moon'], [/emergency at the airport/i, 'siren'],
  [/fire/i, 'flame'], [/secure the engine/i, 'power'], [/engine failure|emergency briefing/i, 'alert'], [/forced landing/i, 'target'],
  [/\bformation\b/i, 'users'], [/briefing/i, 'chat'], [/take-off|departure|departing/i, 'takeoff'], [/arrival|arriving|landing/i, 'landing'],
  [/go-around|unstable/i, 'rotate'], [/circuit/i, 'circuit'], [/runway/i, 'runway'], [/IFR traffic/i, 'plane'],
  [/hours|delays/i, 'clock'], [/FIZ|CTA/i, 'zone'], [/\bcalls\b|good practice/i, 'headset'], [/speed/i, 'gauge'], [/fuel/i, 'fuel'],
  [/wind|weather/i, 'wind'], [/carburettor/i, 'thermo'], [/engine|walk-around/i, 'propeller'], [/aircraft/i, 'plane'], [/layout/i, 'map'],
  [/parking/i, 'parking'], [/holding/i, 'holding'], [/taxi/i, 'route'], [/vacating/i, 'exit'], [/callsign/i, 'tag'], [/manoeuvre/i, 'rotate'],
  [/documents/i, 'doc'], [/sources/i, 'link'], [/flight plan/i, 'clipboard'], [/alternate|diversion/i, 'split'], [/rules/i, 'shield'],
  [/nav log|navigation log/i, 'list'], [/headings|altitudes/i, 'compass'], [/climb|descent/i, 'trending'], [/references/i, 'eye'],
  [/in flight|before every|before a/i, 'listCheck'], [/destination/i, 'pin'], [/triangular/i, 'triangle'], [/incident|defect/i, 'wrench'],
  [/first solo/i, 'flag'], [/checklist/i, 'listCheck'], [/phase/i, 'layers'],
];
const sectionIcon = (title) => (SECTION_ICON.find(([re]) => re.test(title)) || [null, 'book'])[1];
const lessonSections = (t) => t.sections.filter((s) => !s.facts);

/** Temps de lecture (environ 200 mots par minute, tableaux et échanges radio compris). */
function readMinutes(t) {
  const words = (s) => String(s ?? '').replace(/\*\*/g, '').split(/\s+/).filter(Boolean).length;
  let n = 0;
  for (const s of t.sections) {
    n += words(s.title);
    for (const b of s.blocks) {
      n += words([b.text, ...(b.items || []).map((x) => (typeof x === 'string' ? x : `${x.label} ${x.value}`)),
        ...(b.rows || []).flat(), ...(b.lines || []).map((l) => l.text)].join(' '));
    }
  }
  return Math.max(1, Math.round(n / 200));
}
function chapterStats(t) {
  const q = S.progress.q || {};
  const list = t.questions.map((x) => q[x.id]).filter(Boolean);
  const right = list.reduce((a, v) => a + Number(v.last || 0), 0);
  return { answered: list.length, total: t.questions.length, rate: list.length ? right / list.length : null };
}
function bar(x, ok, cls = '') {
  const b = h('div', { class: `bar${ok ? ' ok' : ''}${cls ? ` ${cls}` : ''}` }, h('span'));
  requestAnimationFrame(() => { b.firstChild.style.width = `${pct(x)}%`; });
  return b;
}
const srcLine = (src) => h('p', { class: 'src' }, glyph('doc'), h('span', { text: `Source: ${src}` }));

// ----- Sigles (glossary.js) : dans une leçon, la 1re fois dans chaque section, le sigle se touche pour sa définition -----
const escRe = (s) => s.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&');
const ACR_RE = new RegExp(`(?<![\\w/-])(${[...GLOSSARY.keys()].sort((a, b) => b.length - a.length).map(escRe).join('|')}|FL\\d{3})(s?)(?![\\w-])`, 'g');
const ACR_SKIP = 'a, button, h1, h2, h3, code, .src, .radio, .qc, figure, .co-label, .label, .same-tag';
/** Rend cliquables les sigles connus du bloc (une seule fois chacun dans `seen`). */
function markAcronyms(root, seen) {
  const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
    acceptNode: (n) => (n.parentElement.closest(ACR_SKIP) ? NodeFilter.FILTER_REJECT : NodeFilter.FILTER_ACCEPT) });
  const nodes = [];
  while (walker.nextNode()) nodes.push(walker.currentNode);
  for (const node of nodes) {
    const text = node.textContent;
    const parts = [];
    let last = 0;
    for (const m of text.matchAll(ACR_RE)) {
      const key = /^FL\d{3}$/.test(m[1]) ? 'FL' : m[1];
      if (seen.has(key)) continue;
      seen.add(key);
      parts.push(text.slice(last, m.index),
        h('button', { type: 'button', class: 'acr', 'data-acr': key, 'aria-haspopup': 'dialog', 'aria-expanded': 'false', text: m[0] }));
      last = m.index + m[0].length;
    }
    if (parts.length) node.replaceWith(...parts, text.slice(last));
  }
}
// Définition : bulle sous le mot (ordinateur, tablette) ou panneau en bas de l'écran (téléphone)
const acrPop = h('div', { class: 'acr-pop', role: 'dialog', hidden: true });
document.body.append(acrPop);
let acrFrom = null;
function showAcr(btn) {
  const g = GLOSSARY.get(btn.dataset.acr);
  if (!g) return;
  if (acrFrom === btn) { hideAcr(); return; }
  hideAcr();
  acrFrom = btn;
  btn.setAttribute('aria-expanded', 'true');
  const close = h('button', { type: 'button', class: 'acr-close', 'aria-label': 'Close', html: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>' });
  close.addEventListener('click', () => { hideAcr(); btn.focus(); });
  acrPop.replaceChildren(
    h('div', { class: 'acr-head' }, h('span', { class: 'acr-term', text: g.t }), h('span', { class: 'acr-full', text: g.full }), close),
    h('p', { class: 'acr-def', text: g.def }),
    h('a', { class: 'acr-more', href: `#glossary/${encodeURIComponent(g.t)}` }, 'All abbreviations', glyph('arrowRight')));
  acrPop.setAttribute('aria-label', `${g.t}: ${g.full}`);
  const sheet = matchMedia('(max-width: 640px)').matches;
  acrPop.classList.toggle('sheet', sheet);
  acrPop.style.left = ''; acrPop.style.top = '';
  acrPop.hidden = false;
  if (!sheet) {
    const r = btn.getBoundingClientRect();
    const w = acrPop.offsetWidth, ht = acrPop.offsetHeight;
    const left = Math.min(Math.max(r.left + r.width / 2 - w / 2, 12), window.innerWidth - w - 12);
    const above = r.bottom + ht + 12 > window.innerHeight && r.top > ht + 12;
    acrPop.style.left = `${left + window.scrollX}px`;
    acrPop.style.top = `${(above ? r.top - ht - 8 : r.bottom + 8) + window.scrollY}px`;
  }
}
function hideAcr() {
  if (acrPop.hidden) return;
  acrPop.hidden = true;
  acrFrom?.setAttribute('aria-expanded', 'false');
  acrFrom = null;
}
document.addEventListener('click', (e) => {
  const b = e.target.closest('.acr');
  if (b) { showAcr(b); return; }
  if (!e.target.closest('.acr-pop')) hideAcr();
});
document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && acrFrom) { const b = acrFrom; hideAcr(); b.focus(); } });
window.addEventListener('resize', () => hideAcr());

function renderGlossary(focus) {
  const norm = (s) => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
  const slug = (t) => `g-${t.replace(/[^A-Za-z0-9]+/g, '-')}`;
  const search = h('input', { type: 'search', class: 'gl-search', placeholder: 'Search: CTA, QNH, flight plan…', 'aria-label': 'Search the abbreviations', autocomplete: 'off', spellcheck: 'false' });
  const count = h('p', { class: 'gl-count', role: 'status' });
  const list = h('div', { class: 'gloss' });
  // Recherche : le sigle exact d'abord, puis le début du sigle, le nom complet, la définition ; le mot trouvé est surligné
  const raw = () => search.value.trim();
  const mark = (text) => {
    const r = raw();
    if (!r) return text;
    const parts = text.split(new RegExp(`(${escRe(r)})`, 'i'));
    return parts.map((p, k) => (k % 2 ? h('mark', { text: p }) : p));
  };
  const item = ([t, full, def]) => h('div', { class: 'gl-item', id: slug(t) },
    h('dt', {}, h('span', { class: 'gl-term' }, mark(t)), h('span', { class: 'gl-full' }, mark(full))), h('dd', {}, mark(def)));
  const draw = () => {
    const q = norm(raw());
    if (!q) {
      list.replaceChildren(...GLOSSARY_GROUPS.map(([title, items]) => h('section', { class: 'gl-group' }, h('h2', { text: title }),
        h('dl', {}, [...items].sort((a, b) => a[0].localeCompare(b[0])).map(item)))));
      count.textContent = `${GLOSSARY.size} abbreviations, by theme`;
      return;
    }
    const rank = ([t, full, def]) => (norm(t) === q ? 0 : norm(t).startsWith(q) ? 1 : norm(full).includes(q) ? 2 : norm(def).includes(q) ? 3 : 9);
    const rows = GLOSSARY_GROUPS.flatMap(([, items]) => items).map((x) => [rank(x), x]).filter(([r]) => r < 9)
      .sort((a, b) => a[0] - b[0] || a[1][0].localeCompare(b[1][0])).map(([, x]) => x);
    list.replaceChildren(rows.length ? h('section', { class: 'gl-group' }, h('dl', {}, rows.map(item))) : '');
    count.textContent = rows.length ? `${plural(rows.length, 'abbreviation')} found` : 'No abbreviation found.';
  };
  search.addEventListener('input', draw);
  view().append(
    h('header', { class: 'study-intro' },
      h('p', { class: 'label accent', text: 'Glossary' }),
      h('h1', { text: 'Abbreviations' }),
      h('p', { class: 'intro', text: 'Every abbreviation used in the lessons, explained. In a lesson, tap an underlined abbreviation to see what it means.' })),
    h('div', { class: 'gl-tools' }, glyph('search', 'gl gl-search-ico'), search), count, list);
  draw();
  const el = focus && document.getElementById(slug(focus));
  if (el) {
    el.classList.add('hl');
    requestAnimationFrame(() => el.scrollIntoView({ block: 'center', behavior: 'instant' }));
  } else window.scrollTo({ top: 0, behavior: 'instant' });
}

function renderStudy() {
  const read = S.topics.filter((t) => S.progress.read[t.id]).length;
  const next = S.topics.find((t) => !S.progress.read[t.id]);
  const minutes = S.topics.reduce((a, t) => a + readMinutes(t), 0);
  const st = stats();
  view().append(
    h('header', { class: 'study-intro' },
      h('p', { class: 'label accent', text: 'Study' }),
      h('h1', { text: 'Chapters' }),
      h('p', { class: 'intro', text: 'Everything you need for the LEBG SOPs, taken from the SoP2026 summary, the LEBG airport briefing and the FlyBy training manuals. Each chapter starts with its key facts, and each section ends with a quick check.' }),
      h('p', { class: 'gl-hint' }, glyph('book'), 'New to the abbreviations? Tap an underlined one in a lesson, or open the ', h('a', { href: '#glossary', text: 'glossary' }), '.'),
      h('ul', { class: 'study-stats' },
        h('li', {}, glyph('checkCircle'), h('span', {}, h('b', { text: `${read} / ${S.topics.length}` }), ' chapters read')),
        h('li', {}, glyph('clock'), h('span', {}, 'About ', h('b', { text: `${minutes} min` }), ' of reading')),
        h('li', {}, glyph('target'), h('span', {}, h('b', { text: `${st.answered} / ${st.total}` }), ' questions answered')))),
    h('div', { class: 'chapters' }, S.topics.map((t, i) => {
      const cs = chapterStats(t);
      const isRead = Boolean(S.progress.read[t.id]);
      const isNext = t === next;
      const chip = isRead ? h('span', { class: 'chip ok' }, glyph('check'), 'Read')
        : isNext ? h('span', { class: 'chip next', text: read ? 'Up next' : 'Start here' })
          : cs.answered ? h('span', { class: 'chip', text: 'In progress' }) : '';
      return h('a', { class: `chapter-card${isRead ? ' is-read' : ''}${isNext ? ' is-next' : ''}`, href: `#study/${t.id}` },
        h('div', { class: 'cc-top' }, chapterRing(t, 48, 3), h('span', { class: 'cc-num', text: `Chapter ${String(i + 1).padStart(2, '0')}` }), chip),
        h('h2', { text: t.title }),
        h('p', { class: 'cc-sum', text: t.summary }),
        h('p', { class: 'cc-meta' }, glyph('clock'), h('span', { text: `About ${readMinutes(t)} min` }), h('span', { class: 'sep', 'aria-hidden': 'true', text: '·' }),
          h('span', { text: plural(lessonSections(t).length, 'section') }), h('span', { class: 'sep', 'aria-hidden': 'true', text: '·' }),
          h('span', { text: plural(t.questions.length, 'question') })),
        h('div', { class: 'cc-prog' }, bar(cs.total ? cs.answered / cs.total : 0, false, 'thin'),
          h('span', { text: cs.answered ? `${cs.answered} of ${cs.total} answered · ${pct(cs.rate)}% right` : 'No question answered yet' })));
    })),
  );
}

function renderChapter(id) {
  const t = topicById(id);
  if (!t) { go('#study'); return; }
  const i = S.topics.indexOf(t);
  const prev = S.topics[i - 1];
  const next = S.topics[i + 1];
  const read = Boolean(S.progress.read[t.id]);
  const facts = t.sections.find((s) => s.facts);
  const sections = lessonSections(t);
  const cs = chapterStats(t);
  const qById = new Map(t.questions.map((q) => [q.id, q]));
  const tocLink = (s, k) => h('a', { href: `#study/${t.id}`, 'data-target': s.id }, h('span', { class: 'toc-n', text: String(k + 1) }), h('span', { text: s.title }));

  // Sommaire collant (ordinateur) et sommaire repliable (téléphone)
  const pctLabel = h('span', { class: 'toc-pct', text: '0% read' });
  const tocSide = h('nav', { class: 'toc-side', 'aria-label': 'On this page' },
    h('p', { class: 'toc-label', text: 'On this page' }),
    facts ? h('a', { class: 'toc-facts', href: `#study/${t.id}`, 'data-target': facts.id }, glyph('star'), h('span', { text: facts.title })) : '',
    h('ol', { class: 'toc-list' }, sections.map((s, k) => h('li', {}, tocLink(s, k)))),
    h('div', { class: 'toc-progress' }, bar(0, false, 'thin read'), pctLabel),
    t.questions.length ? h('button', { type: 'button', class: 'toc-practise', onclick: () => startPractice([t.id], 20, false) }, glyph('target'), 'Practise this chapter') : '',
    h('a', { class: 'toc-practise', href: '#glossary' }, glyph('book'), 'Abbreviations'));
  const barCur = h('span', { class: 'toc-bar-cur', text: 'Contents' });
  const tocBtn = h('button', { type: 'button', class: 'toc-bar-btn', 'aria-expanded': 'false', 'aria-controls': 'tocPanel' },
    glyph('list'), barCur, glyph('chevron', 'gl chev'));
  const tocPanel = h('ol', { class: 'toc-panel', id: 'tocPanel', hidden: true },
    facts ? h('li', {}, h('a', { href: `#study/${t.id}`, 'data-target': facts.id }, glyph('star', 'gl toc-n'), h('span', { text: facts.title }))) : '',
    sections.map((s, k) => h('li', {}, tocLink(s, k))));
  const tocBar = h('div', { class: 'toc-bar' }, tocBtn, tocPanel);
  const openPanel = (open) => { tocPanel.hidden = !open; tocBtn.setAttribute('aria-expanded', String(open)); };
  tocBtn.addEventListener('click', () => openPanel(tocPanel.hidden));
  tocPanel.addEventListener('keydown', (e) => { if (e.key === 'Escape') { openPanel(false); tocBtn.focus(); } });

  // En-tête : photo du chapitre, titre posé dessus
  const photo = CHAPTER_PHOTO[t.id];
  const title = h('div', { class: 'lh-title' }, glyph(CHAPTER_ICON[t.id], 'lh-ico'),
    h('div', {}, h('p', { class: 'label accent', text: `Chapter ${i + 1} of ${S.topics.length}` }), h('h1', { text: t.title })));
  const head = h('header', { class: 'lesson-head' },
    h('a', { href: '#study', class: 'back-link' }, glyph('arrowLeft'), 'All chapters'),
    photo ? h('div', { class: 'lh-hero', style: photoVars(t.id) }, h('span', { class: 'lh-photo', role: 'img', 'aria-label': photo.alt }), title, photoCredit(photo)) : title,
    h('p', { class: 'lh-sum', text: t.summary }),
    h('ul', { class: 'lh-meta' },
      h('li', {}, glyph('clock'), `About ${readMinutes(t)} min`),
      h('li', {}, glyph('list'), plural(sections.length, 'section')),
      h('li', {}, glyph('target'), plural(t.questions.length, 'question')),
      read ? h('li', { class: 'ok' }, glyph('check'), 'Read') : ''),
    t.questions.length ? h('div', { class: 'lh-prog' }, bar(cs.total ? cs.answered / cs.total : 0, false, 'thin'),
      h('span', { text: cs.answered ? `${cs.answered} of ${cs.total} questions answered · ${pct(cs.rate)}% right` : 'No question answered yet in this chapter' })) : '');

  // Fin du chapitre : lu / pas lu, entraînement, chapitre suivant
  const toggle = h('button', { type: 'button', class: read ? 'ghost' : 'primary' }, glyph(read ? 'rotate' : 'check'), read ? 'Mark as unread' : 'Mark as read');
  const toggleErr = h('p', { class: 'error-text', role: 'alert', hidden: true });
  toggle.addEventListener('click', async () => {
    toggle.disabled = true;
    toggleErr.hidden = true;
    try {
      S.progress = (await api('read', { topic: t.id, read: !S.progress.read[t.id] })).progress;
      const y = window.scrollY;
      route();
      window.scrollTo({ top: y, behavior: 'instant' });
      $('.end-actions button')?.focus({ preventScroll: true });
    } catch (err) {
      toggle.disabled = false;
      if (err instanceof GateError) return;
      toggleErr.textContent = 'Could not save this. Check your connection and try again.';
      toggleErr.hidden = false;
    }
  });
  const end = h('footer', { class: 'lesson-end' },
    h('div', { class: `end-card${read ? ' done' : ''}` },
      glyph(read ? 'checkCircle' : 'flag', 'end-ico'),
      h('div', { class: 'end-copy' },
        h('h2', { text: read ? 'Chapter read' : `End of chapter ${i + 1}` }),
        h('p', { text: read ? 'Well done. Come back whenever you like, and keep practising its questions until they are all green.'
          : 'Mark it as read to follow your progress, then practise its questions.' })),
      h('div', { class: 'end-actions' }, toggle,
        t.questions.length ? h('button', { type: 'button', class: 'ghost', onclick: () => startPractice([t.id], 20, false) }, glyph('target'), 'Practise this chapter') : ''),
      toggleErr),
    h('nav', { class: 'pager', 'aria-label': 'Chapters' },
      prev ? h('a', { class: 'pager-link prev', href: `#study/${prev.id}` }, h('span', { class: 'pager-dir' }, glyph('arrowLeft'), 'Previous'), h('span', { class: 'pager-title', text: prev.title })) : '',
      next ? h('a', { class: 'pager-link next', href: `#study/${next.id}` }, h('span', { class: 'pager-dir' }, `Next · chapter ${i + 2}`, glyph('arrowRight')), h('span', { class: 'pager-title', text: next.title }))
        : h('a', { class: 'pager-link next', href: '#exam' }, h('span', { class: 'pager-dir' }, 'Last chapter', glyph('arrowRight')), h('span', { class: 'pager-title', text: 'Exam mode' }))),
    // Retour en bas de page, sans remonter tout le chapitre
    h('nav', { class: 'end-links', 'aria-label': 'Back' },
      h('a', { href: '#study' }, glyph('list'), 'All chapters'),
      h('a', { href: '#home' }, glyph('book'), 'SOP Trainer home')));

  const article = h('article', { class: 'lesson' }, head, tocBar, facts ? factsBox(facts) : '',
    sections.map((s, k) => lessonSection(s, k, qById)), end);
  view().append(h('div', { class: 'chapter' }, tocSide, article));
  fitTables();
  followToc(article, [facts, ...sections].filter(Boolean), { pctLabel, barCur, sections, openPanel, id: t.id });
  // Retour sur un chapitre (ou page rechargée) : là où la lecture s'était arrêtée, pendant cette session
  let y = 0;
  try { y = Number(sessionStorage.getItem(`sop-scroll-${t.id}`)) || 0; } catch (e) { /* stockage indisponible */ }
  if (y > 0) requestAnimationFrame(() => window.scrollTo({ top: y, behavior: 'instant' }));
}

/** Sommaire : défilement vers la section (sans changer l'adresse), section courante et avancée de la lecture. */
function followToc(article, list, { pctLabel, barCur, sections, openPanel, id: chapterId }) {
  const links = $$('a[data-target]', view());
  for (const a of links) {
    a.addEventListener('click', (e) => {
      e.preventDefault();
      const sec = $(`#s-${a.dataset.target}`);
      sec.scrollIntoView({ behavior: reduceMotion() ? 'auto' : 'smooth', block: 'start' });
      $('h2', sec)?.focus({ preventScroll: true });
      openPanel(false);
    });
  }
  const readbar = h('div', { class: 'readbar', 'aria-hidden': 'true' }, h('span'));
  $('.top').append(readbar);
  const els = list.map((s) => $(`#s-${s.id}`));
  let cur = '';
  let ticking = false;
  const update = () => {
    ticking = false;
    const line = (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--top-h')) || 64) + 140;
    let k = 0;
    els.forEach((el, n) => { if (el.getBoundingClientRect().top <= line) k = n; });
    if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) k = els.length - 1;
    const id = list[k].id;
    if (id !== cur) {
      cur = id;
      for (const a of links) {
        const on = a.dataset.target === id;
        a.classList.toggle('on', on);
        if (on) a.setAttribute('aria-current', 'location'); else a.removeAttribute('aria-current');
      }
      const n = sections.findIndex((s) => s.id === id);
      barCur.replaceChildren(n >= 0 ? h('small', { text: `${n + 1}/${sections.length}` }) : '', list[k].title);
    }
    const r = article.getBoundingClientRect();
    const done = Math.min(1, Math.max(0, (window.innerHeight - r.top) / r.height));
    readbar.firstChild.style.width = `${pct(done)}%`;
    const side = $('.toc-progress .bar span');
    if (side) side.style.width = `${pct(done)}%`;
    pctLabel.textContent = `${pct(done)}% read`;
    try { sessionStorage.setItem(`sop-scroll-${chapterId}`, String(Math.round(window.scrollY))); } catch (e) { /* stockage indisponible */ }
  };
  const onScroll = () => { if (!ticking) { ticking = true; requestAnimationFrame(update); } };
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  requestAnimationFrame(update);
  S.cleanup = () => { window.removeEventListener('scroll', onScroll); window.removeEventListener('resize', onScroll); readbar.remove(); };
}

function factsBox(s) {
  const grid = block({ t: 'facts', items: s.blocks.flatMap((b) => b.items || []) });
  markAcronyms(grid, new Set());
  return h('section', { class: 'facts', id: `s-${s.id}`, 'aria-labelledby': `h-${s.id}` },
    h('header', { class: 'facts-head' }, glyph('star', 'facts-ico'),
      h('div', {}, h('h2', { id: `h-${s.id}`, tabindex: '-1', text: s.title }), h('p', { text: 'The numbers and rules to remember from this chapter.' }))),
    grid,
    srcLine(s.src));
}

function lessonSection(s, k, qById) {
  const ctx = { station: stationFor(s.title) };
  const qs = (s.check || []).map((id) => qById.get(id)).filter(Boolean);
  const body = h('div', { class: 'sec-body' }, s.blocks.map((b) => block(b, ctx)));
  markAcronyms(body, new Set());
  return h('section', { class: 'lesson-sec', id: `s-${s.id}`, 'aria-labelledby': `h-${s.id}` },
    h('header', { class: 'sec-head' }, glyph(sectionIcon(s.title), 'sec-ico'),
      h('div', {}, h('p', { class: 'sec-num', text: `Section ${k + 1}` }), h('h2', { id: `h-${s.id}`, tabindex: '-1', text: s.title }))),
    srcLine(s.src),
    body,
    qs.length ? quickCheck(qs) : '');
}

/** Vérification rapide en fin de section : les questions une par une, réponse aussitôt, score envoyé comme à l'entraînement. */
function quickCheck(questions) {
  const q = S.progress.q || {};
  const before = questions.filter((x) => q[x.id]);
  const rightBefore = before.filter((x) => Number(q[x.id].last) >= 1).length;
  let items = [];
  let scores = [];
  let i = 0;
  const box = h('section', { class: 'qc', 'aria-label': 'Quick check' });
  const dots = h('ol', { class: 'qc-dots', 'aria-hidden': 'true' });
  const drawDots = () => dots.replaceChildren(...questions.map((_, k) => h('li', {
    class: scores[k] === undefined ? (items.length && k === i ? 'cur' : '') : scores[k] === 1 ? 'good' : scores[k] > 0 ? 'part' : 'bad' })));
  const body = h('div', { class: 'qc-body' });
  const startBtn = h('button', { type: 'button', class: 'primary small' }, 'Start', glyph('arrowRight'));
  const sub = h('p', { class: 'qc-sub', text: `${plural(questions.length, 'question')} on this section${before.length === questions.length ? ` · last time ${rightBefore} of ${questions.length} right` : ''}` });
  const ask = () => {
    drawDots();
    if (i >= items.length) { finish(); return; }
    const inst = items[i];
    const ctx = { resp: blank(inst), locked: false, onChange: (r) => { check.disabled = !canCheck(inst, r); } };
    const check = h('button', { type: 'button', class: 'primary', text: 'Check', disabled: !canCheck(inst, ctx.resp) });
    const card = questionCard(inst, ctx);
    const actions = h('div', { class: 'q-actions' }, check, h('span', { class: 'qc-count', text: `Question ${i + 1} of ${items.length}` }));
    check.addEventListener('click', () => {
      if (!canCheck(inst, ctx.resp)) return;
      ctx.locked = true;
      const { box: fb, score } = feedback(inst, ctx.resp, card);
      scores[i] = score;
      drawDots();
      save('answers', { results: [{ id: inst.id, score }] });
      const nextBtn = h('button', { type: 'button', class: 'primary' }, i + 1 < items.length ? 'Next question' : 'See my score', glyph('arrowRight'));
      nextBtn.addEventListener('click', () => { i++; ask(); });
      actions.before(fb);
      actions.replaceChildren(nextBtn);
      nextBtn.focus({ preventScroll: true });
    });
    card.append(actions);
    body.replaceChildren(card);
    if (i > 0) { const p = $('.q-prompt', card); p.setAttribute('tabindex', '-1'); p.focus({ preventScroll: true }); }
  };
  const finish = () => {
    delete box.dataset.busy;
    const right = scores.filter((s) => s === 1).length;
    const again = h('button', { type: 'button', class: 'ghost small' }, glyph('rotate'), 'Try again');
    again.addEventListener('click', start);
    body.replaceChildren(h('div', { class: `qc-done${right === items.length ? ' all' : ''}`, role: 'status' },
      h('p', { class: 'qc-score' }, h('b', { text: right }), ` / ${items.length}`),
      h('p', { text: right === items.length ? 'All right. On to the next section!' : 'Read the section once more, then try again.' }),
      again));
    again.focus({ preventScroll: true });
  };
  const start = () => {
    items = questions.map(instantiate).filter(Boolean);
    scores = []; i = 0; startBtn.hidden = true; box.classList.add('open');
    if (!items.length) { body.replaceChildren(h('p', { class: 'muted', text: 'These questions are not available right now.' })); return; }
    box.dataset.busy = '1';
    ask();
  };
  startBtn.addEventListener('click', start);
  box.append(h('div', { class: 'qc-head' }, glyph('checkCircle', 'qc-ico'),
    h('div', { class: 'qc-titles' }, h('p', { class: 'qc-label', text: 'Quick check' }), sub), dots, startBtn), body);
  drawDots();
  return box;
}

function block(b, ctx = {}) {
  switch (b.t) {
    case 'p': return h('p', { html: inline(b.text) });
    case 'h': return h('h3', { class: 'sub-h', html: inline(b.text) });
    case 'ul': return h('ul', { class: 'list' }, b.items.map((x) => h('li', { html: capInline(x) })));
    case 'ol': return orderedList(b.items);
    case 'note': return callout(b);
    case 'table': return table(b);
    case 'radio': return radio(b, ctx);
    case 'map': return figure(b.map, b.layer);
    case 'facts': return h('dl', { class: 'facts-grid' }, b.items.map((f) => h('div', { class: 'fact' }, h('dt', { html: inline(f.label) }), h('dd', { html: capInline(f.value) }))));
    default: return '';
  }
}

/** Liste numérotée : « Throttle — IDLE » devient une ligne de check-list, sinon des étapes numérotées. */
function orderedList(items) {
  const parts = items.map((x) => { const m = /^(.+?) — (.+)$/.exec(x); return m && !m[1].includes(':') ? m : null; });
  if (parts.filter(Boolean).length >= items.length * 0.6) {
    return h('ol', { class: 'checklist' }, items.map((x, k) => h('li', { class: parts[k] ? null : 'wide' },
      h('span', { class: 'ck-n', text: k + 1 }),
      parts[k] ? [h('span', { class: 'ck-item', html: capInline(parts[k][1]) }), h('span', { class: 'ck-lead', 'aria-hidden': 'true' }), h('span', { class: 'ck-act', html: capInline(parts[k][2]) })]
        : h('span', { class: 'ck-item', html: capInline(x) }))));
  }
  return h('ol', { class: 'steps' }, items.map((x) => h('li', { html: capInline(x) })));
}

/** Encadré : « Important » (rouge, notes !>), « Good to know », « Memory aid », « Example ». */
function callout(b) {
  let text = b.text;
  let [label, ico, cls] = b.warn ? ['Important', 'alert', 'warn'] : ['Good to know', 'info', 'info'];
  let m;
  if (!b.warn && (m = /^Memory aid:\s*(.*)$/i.exec(text))) [label, ico, cls, text] = ['Memory aid', 'bulb', 'info', m[1]];
  else if (!b.warn && (m = /^Example:\s*(.*)$/i.exec(text))) [label, ico, cls, text] = ['Example', 'chat', 'example', m[1]];
  else if (!b.warn && /^["“]/.test(text)) [label, ico, cls] = ['Example', 'chat', 'example quote'];
  return h('aside', { class: `callout ${cls}`, role: 'note' }, glyph(ico, 'co-ico'),
    h('div', { class: 'co-body' }, h('p', { class: 'co-label', text: label }), h('p', { html: inline(text) })));
}

// Tableaux : en-tête, première colonne = titres des lignes, colonnes de chiffres alignées,
// ligne aux valeurs identiques fusionnée, valeurs qui diffèrent du reste de la ligne mises en avant
const plainCell = (c) => String(c ?? '').replace(/\*\*/g, '').trim();
const numericCell = (c) => /^[±≥≤+−-]?\s?\d/.test(plainCell(c));
function table(b) {
  const [head, ...rows] = b.rows;
  const vc = head.length - 1;
  const numCol = head.map((_, j) => {
    const cells = rows.map((r) => r[j]).filter((c) => plainCell(c) !== '');
    return j > 0 && cells.length > 0 && cells.filter(numericCell).length / cells.length >= 0.6;
  });
  const matrix = vc >= 1 && numCol.slice(1).every(Boolean);
  // Téléphone : deux colonnes = tableau ; chiffres = tableau compact (en cartes s'il déborde, voir fitTables) ;
  // texte = une carte par ligne
  const layout = vc === 1 ? 'pair' : matrix ? 'scroll' : 'stack';
  const tbl = h('table', { class: `tbl${matrix ? ' matrix' : ''}` },
    h('thead', {}, h('tr', {}, head.map((c, j) => h('th', { scope: 'col', class: numCol[j] ? 'num' : null },
      j === 0 ? glyph('table', 'gl th-ico') : '', h('span', { html: capInline(c) }))))),
    h('tbody', {}, rows.map((r) => tableRow(r, head, numCol, vc, matrix))));
  return h('div', { class: 'tbl-wrap', 'data-layout': layout, 'data-fit': matrix && vc >= 2 ? '' : null },
    h('div', { class: 'tbl-scroll', tabindex: layout === 'scroll' ? '0' : null, role: layout === 'scroll' ? 'region' : null, 'aria-label': layout === 'scroll' ? 'Table, scroll sideways' : null }, tbl));
}
function tableRow(r, head, numCol, vc, matrix) {
  const cells = head.map((_, j) => r[j] ?? '');
  const vals = cells.slice(1).map(plainCell);
  const rowHead = plainCell(cells[0]) ? h('th', { scope: 'row', html: capInline(cells[0]) }) : h('td', { class: 'rh-empty' });
  if (vc >= 2 && vals[0] !== '' && vals.every((v) => v === vals[0])) {
    return h('tr', { class: 'same' }, rowHead, h('td', { colspan: vc, class: `merged${numCol[1] ? ' num' : ''}`, 'data-label': vc === 2 ? 'Both' : 'All' },
      h('span', {}, h('span', { html: capInline(cells[1]) }), h('span', { class: 'same-tag', text: vc === 2 ? 'same for both' : 'same for all' }))));
  }
  const diff = new Set();
  if (vc >= 3 && matrix) {
    const count = {};
    vals.forEach((v) => { count[v] = (count[v] || 0) + 1; });
    const max = Math.max(...Object.values(count));
    const modes = Object.keys(count).filter((k) => count[k] === max);
    if (max === 1) vals.forEach((_, k) => diff.add(k));
    else if (modes.length === 1) vals.forEach((v, k) => { if (v !== modes[0]) diff.add(k); });
  }
  // Case vide : un tiret (« rien à dire »), pas une ligne vide dans la carte du téléphone
  return h('tr', { class: diff.size ? 'varies' : null }, rowHead, cells.slice(1).map((c, k) => h('td', {
    class: [numCol[k + 1] ? 'num' : '', diff.has(k) ? 'diff' : '', /^no\b/i.test(plainCell(c)) || plainCell(c) === '' ? 'none' : ''].filter(Boolean).join(' ') || null,
    'data-label': plainCell(head[k + 1]) }, plainCell(c) === '' ? h('span', { text: '—' }) : h('span', { html: capInline(c) }))));
}
/** Téléphone : un tableau de chiffres trop large pour l'écran passe en cartes (une par ligne). */
function fitTables() {
  const phone = matchMedia('(max-width: 640px)').matches;
  for (const w of $$('.tbl-wrap[data-fit]', view())) {
    w.dataset.layout = 'scroll';
    const s = w.firstChild;
    if (phone && s.scrollWidth > s.clientWidth + 1) w.dataset.layout = 'stack';
  }
}
window.addEventListener('resize', () => requestAnimationFrame(fitTables));

// Échange radio : bulles pilote / station, séparateurs de fréquence ; la station dépend du contexte
const STATIONS = [[/without afis|burgos traffic/i, 'Other traffic'], [/with afis|burgos information/i, 'Burgos Information'], [/vitoria/i, 'Vitoria Tower'], [/130\.705/, 'Company traffic']];
const stationFor = (text, fallback = 'AFIS / ATC') => (STATIONS.find(([re]) => re.test(text)) || [null, fallback])[1];
function radio(b, ctx) {
  let station = ctx.station || 'AFIS / ATC';
  const feed = b.lines.map((l) => {
    if (l.who === '~') {
      station = stationFor(l.text, station);
      return h('li', { class: 'freq' }, h('span', {}, glyph('waves'), h('span', { html: esc(l.text).replace(/(\d{3}\.\d{2,3})/g, '<b>$1</b>') })));
    }
    const m = /^(.*?)\s*\(([^()]*aircraft[^()]*)\)$/.exec(l.text);       // « (first aircraft) »
    const pilot = l.who === 'P';
    return h('li', { class: `msg ${pilot ? 'pilot' : 'station'}` },
      h('span', { class: 'who' }, pilot ? 'Pilot' : station, m ? h('span', { class: 'tag', text: m[2] }) : ''),
      h('p', { html: inline(m ? m[1] : l.text) }));
  });
  return h('figure', { class: 'radio' }, h('figcaption', { class: 'blk-cap' }, glyph('headset'), 'Radio exchange'), h('ol', { class: 'radio-feed' }, feed));
}

// ----- Cartes dessinées (schématiques) -----
const C = [210, 210];                                           // LEBG au centre, 16 px par NM
const AREA = {
  N: [145.6, 65.3, 'San Martín de Ubierna'], W: [51.4, 196.1, 'Las Quintanillas'], S: [149.2, 362, 'Cogollos'],
  E: [374.8, 248.4, 'Villasur de Herreros'], E1: [255.9, 279.4, 'Gravera de Espinosa'], TUN: [170.0, 186.5, 'Tunnels'], LEBG: [210, 210, 'LEBG'],
};
const LAYERS = {
  dep04: { routes: [
    ['r1', [[218, 201], [226, 192, '3500'], [226, 152, '4500'], 'N']], ['r2', [[218, 201], [226, 192], [226, 152], 'W']],
    ['r3', [[218, 201], [226, 192], [264, 206, '4500'], 'S']], ['r4', [[218, 201], [226, 192], [264, 206], 'E']]] },
  dep22: { routes: [
    ['r1', [[202, 219], [194, 228, '3500'], [154, 231, '4500'], 'N']], ['r2', [[202, 219], [194, 228], [154, 231], 'W']],
    ['r3', [[202, 219], [194, 228], [197, 267, '4500'], 'S']], ['r4', [[202, 219], [194, 228], [197, 267], 'E']]] },
  arr: { routes: [
    ['r1', ['N', 'TUN', [204, 207]]], ['r2', ['W', 'TUN', [204, 207]]], ['r3', ['S', 'E1', [214, 216]]], ['r4', ['E', 'E1', [214, 216]]]] },
};
const ALTS = { dep04: { N: '5000', W: '5000', S: '5000', E: '5000' }, dep22: { N: '5000', W: '5000', S: '5000', E: '5000' },
  arr: { N: '4500', W: '4500', S: '4500', E: '5000', TUN: '4000', E1: '4500' } };
const LEGEND = {
  dep04: ['Exit N', 'Exit W', 'Exit S', 'Exit E'], dep22: ['Exit N', 'Exit W', 'Exit S', 'Exit E'],
  arr: ['From N', 'From W', 'From S', 'From E'],
};
const APRON = {
  HPA: [191, 288], HPB: [226, 247], HPC: [314, 150], TWYD: [30, 146], FUEL: [16, 172], HANGARS: [38, 114],
  P13: [72, 192], P12: [94, 192], P11: [116, 192], P10: [138, 192], P9: [160, 192], P8: [186, 204],
  P7: [72, 226], P6: [96, 226], P5: [120, 226], P4: [144, 226],
};

function arrowHead(x1, y1, x2, y2, cls) {
  const a = Math.atan2(y2 - y1, x2 - x1);
  const p = (d, r) => `${(x2 - d * Math.cos(a + r)).toFixed(1)},${(y2 - d * Math.sin(a + r)).toFixed(1)}`;
  return `<polygon class="arrow ${cls}" points="${x2},${y2} ${p(9, 0.42)} ${p(9, -0.42)}"/>`;
}

function areaSvg(layer, quiz) {
  const pt = (k) => (typeof k === 'string' ? AREA[k] : k);
  let s = `<rect class="city" x="118" y="214" width="62" height="22" rx="11"/><text class="small" x="130" y="248">Burgos</text>`;
  s += `<circle class="fiz" cx="210" cy="210" r="160"/><text class="small" x="210" y="40" text-anchor="middle">Burgos FIZ · SFC–5500 ft</text>`;
  s += `<rect class="area-r" x="248" y="186" width="107" height="62"/><text class="small" x="301" y="221" text-anchor="middle">LED10</text>`;
  s += `<line class="rwy" x1="201.8" y1="218.8" x2="218.2" y2="201.2"/>`;
  s += `<text class="small" x="16" y="402">Schematic, not to scale · 5 NM</text><line x1="16" y1="408" x2="96" y2="408" stroke="currentColor" stroke-width="2"/>`;
  s += `<g transform="translate(398 30)"><path d="M0 -14 L6 6 L0 2 L-6 6 Z" fill="currentColor"/><text class="small" x="0" y="20" text-anchor="middle">North</text></g>`;
  const L = LAYERS[layer];
  if (L) {
    for (const [cls, path] of L.routes) {
      const pts = path.map((p) => pt(p));
      const d = pts.map((p, i) => `${i ? 'L' : 'M'}${p[0]} ${p[1]}`).join(' ');
      const [a, b] = pts.slice(-2);
      s += `<path class="route ${cls}" d="${d}"/>${arrowHead(a[0], a[1], b[0], b[1], cls)}`;
      for (const p of pts) if (p[2] && /^\d/.test(p[2])) s += altTag(p[0], p[1], p[2]);
    }
    for (const [k, alt] of Object.entries(ALTS[layer] || {})) s += altTag(AREA[k][0], AREA[k][1] + 16, alt);
  }
  for (const [k, [x, y, name]] of Object.entries(AREA)) {
    if (k === 'LEBG') { if (!quiz) s += `<text class="lbl" x="${x - 8}" y="${y + 26}" text-anchor="end">LEBG</text>`; continue; }
    s += `<polygon class="pt" points="${x},${y - 8} ${x + 7},${y + 5} ${x - 7},${y + 5}"/>`;
    if (!quiz) {
      const right = x < 330;
      s += `<text class="lbl" x="${right ? x + 10 : x - 10}" y="${y - 4}" text-anchor="${right ? 'start' : 'end'}">${k === 'E1' ? 'E-1' : k === 'TUN' ? '' : k}</text>`;
      s += `<text class="small" x="${right ? x + 10 : x - 10}" y="${y + 8}" text-anchor="${right ? 'start' : 'end'}">${name}</text>`;
    }
  }
  return s;
}
// Secteurs de la CTA de Vitoria autour de la FIZ (SoP2026 E249) : 8 px par NM, FIZ 10 NM, anneau 20 NM.
// Relèvements vrais approximatifs, lus sur la carte ; au sud-est (095°–163°), pas de secteur.
const CTA_SPOTS = {
  FIZ: [210, 168, 'Above the FIZ'], N: [262, 102, 'North to east sector'], NW: [101, 159, 'North-west sector'],
  SW: [110, 277, 'South-west sector'], S: [200, 330, 'South sector'], SE: [303, 286, 'South-east (no CTA)'],
};
const CTA_SECTORS = [['NW', 265, 325, 'b', '5000'], ['SW', 207, 265, 'a', '4000'], ['S', 163, 207, 'c', '6000']];
function ctaSvg(quiz) {
  const P = (b, r) => [210 + r * Math.sin(b * Math.PI / 180), 210 - r * Math.cos(b * Math.PI / 180)].map((v) => v.toFixed(1)).join(' ');
  const ring = (b1, b2) => `M${P(b1, 160)} A160 160 0 0 1 ${P(b2, 160)} L${P(b2, 80)} A80 80 0 0 0 ${P(b1, 80)} Z`;
  let s = '';
  // Nord à est : l'anneau, puis une pointe vers Belorado (bord droit, pas un arc)
  s += `<path class="cta-a" d="M${P(325, 160)} A160 160 0 0 1 ${P(14, 160)} L${P(25, 178)} L412 212 L${P(98, 80)} A80 80 0 0 0 ${P(325, 80)} Z"/>`;
  for (const [, b1, b2, cls] of CTA_SECTORS) s += `<path class="cta-${cls}" d="${ring(b1, b2)}"/>`;
  s += `<path class="cta-none" d="M${P(98, 80)} L${P(98, 160)} A160 160 0 0 1 ${P(163, 160)} L${P(163, 80)}"/>`;
  s += `<circle class="cta-fiz" cx="210" cy="210" r="80"/>`;
  s += `<rect class="city" x="168" y="204" width="34" height="14" rx="7"/><text class="small" x="164" y="230">Burgos</text>`;
  s += `<line class="rwy" x1="205.9" y1="214.4" x2="214.1" y2="205.6" style="stroke-width:5"/>`;
  s += `<text class="small" x="16" y="402">Schematic, not to scale · 10 NM</text><line x1="16" y1="408" x2="96" y2="408" stroke="currentColor" stroke-width="2"/>`;
  s += `<g transform="translate(398 30)"><path d="M0 -14 L6 6 L0 2 L-6 6 Z" fill="currentColor"/><text class="small" x="0" y="20" text-anchor="middle">North</text></g>`;
  const tag = (k, base) => {
    const [x, y] = CTA_SPOTS[k];
    return `<text class="cta-alt" x="${x}" y="${y}" text-anchor="middle">${base}</text><text class="small" x="${x}" y="${y + 12}" text-anchor="middle">to FL095</text>`;
  };
  if (!quiz) {
    s += tag('FIZ', '5500 ft') + tag('N', '4000 ft');
    for (const [k, , , , base] of CTA_SECTORS) s += tag(k, `${base} ft`);
    s += `<text class="small" x="${CTA_SPOTS.SE[0]}" y="${CTA_SPOTS.SE[1]}" text-anchor="middle">No CTA</text>`;
    s += `<text class="small" x="210" y="${168 - 16}" text-anchor="middle">FIZ SFC–5500 ft</text>`;
  } else {
    s += `<text class="small" x="210" y="196" text-anchor="middle">FIZ</text>`;
  }
  return s;
}
function altTag(x, y, alt) {
  return `<rect class="altbg" x="${x - 15}" y="${y - 8}" width="30" height="12" rx="3"/><text class="alt" x="${x}" y="${y + 1.5}" text-anchor="middle">${alt}</text>`;
}

function apronSvg(quiz) {
  const tw = (pts) => `<polyline class="twy" points="${pts}"/>`;
  let s = `<line class="rwy" x1="200" y1="305" x2="420" y2="70" style="stroke-width:13"/>`;
  s += `<text class="lbl" x="208" y="300" transform="rotate(-47 208 300)" style="fill:var(--bg);font-size:10px">04</text><text class="lbl" x="400" y="98" transform="rotate(133 400 98)" style="fill:var(--bg);font-size:10px">22</text>`;
  s += tw('205,240 248,253') + tw('175,265 186,293 207,298') + tw('55,150 318,150 336,159') + tw('14,140 55,150');
  s += `<rect class="apron" x="60" y="175" width="145" height="90" rx="6"/><text class="small" x="66" y="258">Apron</text>`;
  s += `<rect class="bld" x="5" y="95" width="32" height="38" rx="3"/><rect class="bld" x="40" y="95" width="32" height="38" rx="3"/>`;
  s += `<text class="small" x="21" y="90" text-anchor="middle">Aeroclub</text><text class="small" x="56" y="90" text-anchor="middle">FlyBy</text>`;
  s += `<circle cx="16" cy="172" r="7" class="bld"/>`;
  s += `<text class="small" x="300" y="300">Schematic, not to scale</text>`;
  s += `<g transform="translate(420 260)"><path d="M0 -14 L6 6 L0 2 L-6 6 Z" fill="currentColor"/><text class="small" x="0" y="20" text-anchor="middle">North</text></g>`;
  for (const [k, [x, y]] of Object.entries(APRON)) {
    if (!k.startsWith('P')) continue;
    s += `<path d="M${x - 7} ${y} h14 M${x} ${y - 6} v12 M${x - 3} ${y + 5} h6" stroke="currentColor" stroke-width="1.6" fill="none" opacity=".75"/>`;
    s += `<text class="small" x="${x}" y="${y + 17}" text-anchor="middle" style="font-weight:600;fill:var(--ink)">${k.slice(1)}</text>`;
  }
  // Points d'attente : barre en travers du taxiway
  for (const k of ['HPA', 'HPB', 'HPC']) {
    const [x, y] = APRON[k];
    s += `<circle cx="${x}" cy="${y}" r="3.2" fill="var(--danger)"/>`;
  }
  if (!quiz) {
    s += `<text class="lbl" x="212" y="233">B</text><text class="lbl" x="170" y="290">A</text><text class="lbl" x="150" y="143">C</text><text class="lbl" x="22" y="160">D</text>`;
    s += `<text class="small" x="207" y="262">HP B</text><text class="small" x="196" y="276">HP A</text><text class="small" x="262" y="142">HP C · HS1</text>`;
    s += `<text class="small" x="27" y="175">Fuel</text>`;
  }
  return s;
}

/**
 * Figure d'un chapitre, ou carte d'une question. $spots : true = zones à toucher (sans les noms) ;
 * { good, bad } = correction sur la carte nommée (bonne réponse en vert, réponse fausse de l'élève en rouge).
 */
function mapSvg(id, layer, spots) {
  const quiz = spots === true;
  const vb = id === 'apron' ? '-12 54 466 266' : '0 0 420 420';      // piste et étiquettes en retrait du bord
  let inner = id === 'apron' ? apronSvg(quiz) : id === 'cta' ? ctaSvg(quiz) : areaSvg(layer, quiz);
  if (spots) {
    const list = { apron: APRON, cta: CTA_SPOTS }[id] || AREA;
    Object.keys(list).forEach((k, n) => {
      const [x, y] = list[k];
      const r = k.startsWith('P') ? 10 : id === 'cta' ? 22 : 15;
      const ringEl = `<circle class="ring" cx="${x}" cy="${y}" r="${r}"/>`;
      // Libellé neutre : le nom du point donnerait la réponse aux lecteurs d'écran
      if (quiz) inner += `<g class="spot" data-spot="${k}" tabindex="0" role="button" aria-label="Point ${n + 1}"><circle class="hit" cx="${x}" cy="${y}" r="${r + 6}"/>${ringEl}</g>`;
      else if (spots.good.includes(k) || spots.bad.includes(k)) inner += `<g class="spot ${spots.good.includes(k) ? 'good' : 'bad'}">${ringEl}</g>`;
    });
  }
  const box = h('div');
  box.innerHTML = `<svg class="map" viewBox="${vb}" role="${quiz ? 'group' : 'img'}" aria-label="${MAP_TITLE[id] || MAP_TITLE.area}">${inner}</svg>`;
  return box.firstChild;
}
const MAP_TITLE = { area: 'LEBG reporting points', apron: 'LEBG apron and taxiways', cta: 'Vitoria CTA sectors around the Burgos FIZ' };
const LAYER_TITLE = { dep04: 'Departures from RWY 04', dep22: 'Departures from RWY 22', arr: 'Arrivals' };
const MAP_NOTE = { area: 'LEBG reporting points (schematic). Use the official VAC in flight.', apron: 'LEBG apron and taxiways (schematic). Use the official AIP charts in flight.',
  cta: 'Lower limit of each Vitoria CTA sector, all up to FL095 (schematic, sector edges approximate). Use the official charts in flight.' };
function figure(id, layer) {
  const fig = h('figure', { class: 'figure map-fig' },
    h('figcaption', { class: 'blk-cap' }, glyph('map'), id === 'apron' ? 'Apron and taxiways' : id === 'cta' ? 'Vitoria CTA around the FIZ' : LAYER_TITLE[layer] || 'Reporting points'),
    h('div', { class: 'map-frame' }, mapSvg(id, layer)));
  if (LAYERS[layer]) {
    fig.append(h('div', { class: 'map-legend' }, LEGEND[layer].map((t, i) => h('span', {}, h('i', { style: `background:${['#3B7DD8', '#2E9E6A', '#D9822B', '#9A5BC8'][i]}` }), t))));
  }
  fig.append(h('p', { class: 'fig-note', text: MAP_NOTE[id] || MAP_NOTE.area }));
  return fig;
}

// ----- Questions : préparation, réponses, correction -----
const DAYS = { mon: 'Monday', tue: 'Tuesday', wed: 'Wednesday', thu: 'Thursday', fri: 'Friday', sat: 'Saturday', sun: 'Sunday' };
const toMin = (hhmm) => { const [a, b] = hhmm.split(':').map(Number); return a * 60 + b; };
const hhmm = (m) => { const x = ((m % 1440) + 1440) % 1440; return `${String(Math.floor(x / 60)).padStart(2, '0')}:${String(x % 60).padStart(2, '0')}`; };
const pick = (list) => list[Math.floor(Math.random() * list.length)];

// Questions « générées » : de nouvelles valeurs à chaque fois, même logique que les tableaux du SOP
const GEN = {
  afis(q) {
    const d = q.data;
    const want = pick(['closed', 'afis', 'traffic']);
    for (let tries = 0; tries < 200; tries++) {
      const season = pick(['summer', 'winter']);
      const day = pick(Object.keys(DAYS));
      const local = 5 * Math.floor(Math.random() * (14.5 * 12)) + 7 * 60;          // 07:00 à 21:30 LT
      const open = toMin(d.open[day]); const close = toMin(d.close[day]);
      const afis = d.afis.days.includes(day) && local >= toMin(d.afis.from) && local < toMin(d.afis.to);
      const state = local < open || local >= close ? 'closed' : afis ? 'afis' : 'traffic';
      if (state !== want) continue;
      const utc = local - 60 * d.offset[season];
      const options = [['closed', 'The aerodrome is closed'], ['afis', 'Open with AFIS: call "Burgos Information"'], ['traffic', 'Open without AFIS: call "Burgos Traffic"']];
      return { ...q, type: 'choice', scenario: `It is ${DAYS[day]}, in ${season}, ${hhmm(utc)} UTC.`, fixed: true,
        opts: options.map(([k, t]) => ({ t, ok: k === state })),
        explain: `${hhmm(utc)} UTC is ${hhmm(local)} local time (UTC + ${d.offset[season]} in ${season}). On ${DAYS[day]} LEBG is open ${d.open[day]}–${d.close[day]} LT`
          + (d.afis.days.includes(day) ? `, with AFIS ${d.afis.from}–${d.afis.to} LT.` : ', without AFIS.') };
    }
    return null;
  },
  ifr(q) {
    const d = q.data;
    const t = 5 * Math.floor(Math.random() * 120) + 8 * 60;                        // 08:00 à 17:55
    const time = hhmm(t).replace(':', '');
    if (Math.random() < 0.5) {
      const options = [[`${hhmm(t - d.depBefore)} to ${hhmm(t + d.depAfter)}`, true], [`${hhmm(t - 30)} to ${hhmm(t + d.depAfter)}`, false],
        [`${hhmm(t - d.depBefore)} to ${hhmm(t)}`, false], [`${hhmm(t - d.depBefore)} to ${hhmm(t + 15)}`, false]];
      return { ...q, type: 'choice', scenario: `An IFR aircraft (code letter C) has an EOBT of ${time}. You are on the apron, ready to taxi.`,
        prompt: 'During which period may you not start taxiing?', opts: shuffle(options.map(([x, ok]) => ({ t: x, ok }))),
        explain: `No outbound VFR traffic starts taxiing from ${d.depBefore} min before the IFR EOBT until ${d.depAfter} min after its departure: ${options[0][0]} if it departs on time.` };
    }
    const options = [[`From ${hhmm(t - d.arrBefore)} until it has landed`, true], [`From ${hhmm(t - 15)} until it has landed`, false],
      [`From ${hhmm(t - d.arrBefore)} until ${hhmm(t)}`, false], [`From ${hhmm(t - d.arrBefore)} until ${hhmm(t + 5)}`, false]];
    return { ...q, type: 'choice', scenario: `An IFR aircraft (code letter B) is expected at LEBG with an ETA of ${time}. You are coming back to the field.`,
      prompt: 'When may you not enter the FIZ?', opts: shuffle(options.map(([x, ok]) => ({ t: x, ok }))),
      explain: `No inbound VFR traffic enters the FIZ from ${d.arrBefore} min before the IFR ETA until it has landed. Meanwhile, stay outside 15 NM from BUR.` };
  },
};

/** Question prête à poser : options mélangées, ordre de départ, valeurs générées. */
function instantiate(q) {
  if (q.type === 'gen') return GEN[q.gen] ? GEN[q.gen](q) : null;
  const inst = { ...q };
  if (q.type === 'choice') inst.opts = shuffle(q.options.map((t, i) => ({ t, ok: q.answer.includes(i) })));
  if (q.type === 'order') {
    if (!Array.isArray(q.items) || q.items.length < 2) return null;     // rien à remettre dans l'ordre (sinon boucle sans fin)
    let start;
    do { start = shuffle(q.items.map((_, i) => i)); } while (start.every((v, i) => v === i));
    inst.start = start;
  }
  return inst;
}
const isMulti = (inst) => inst.type === 'choice' && inst.opts.filter((o) => o.ok).length > 1;
const blank = (inst) => (inst.type === 'order' ? { order: [...inst.start], touched: false } : inst.type === 'choice' || inst.type === 'map' ? [] : '');
const answered = (inst, r) => (inst.type === 'order' ? r !== null && r.touched === true : Array.isArray(r) ? r.length > 0 : String(r ?? '').trim() !== '');
// « Check » : un ordre peut être vérifié tel quel (à l'examen, il ne compte comme répondu qu'une fois touché)
const canCheck = (inst, r) => inst.type === 'order' || answered(inst, r);
/** Nom d'un point de carte, pour les corrections. */
const spotName = (inst, k) => (inst.map === 'cta' ? CTA_SPOTS[k]?.[2] || k : k === 'E1' ? 'E-1' : k === 'TUN' ? 'Tunnels'
  : AREA[k] && k !== 'LEBG' ? `${k} (${AREA[k][2]})` : k.replace(/^P(\d)/, 'Stand $1').replace(/^HP/, 'Holding point ').replace('TWYD', 'Taxiway D'));
/** Consigne « (select all that apply) » : déjà dite par la ligne d'aide sous la question. */
const promptText = (inst) => String(inst.prompt).replace(/\s*\(select all that apply\)/i, '');

// Réponse écrite : minuscules, sans accents ni ponctuation, chiffres séparés des lettres (« FBY33A » = « fby 33 a »),
// groupes de milliers recollés (« 6,500 » = « 6 500 » = « 6500 »)
const norm = (s) => ` ${String(s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '')
  .replace(/([a-z])(\d)/g, '$1 $2').replace(/(\d)([a-z])/g, '$1 $2').replace(/[^a-z0-9]+/g, ' ').trim()
  .replace(/(\d) (?=\d{3}(?!\d))/g, '$1')} `;
function hasVariant(answer, variant) {
  const v = norm(variant).trim();
  if (!v) return false;
  // « not ready » / « unable ready » ne valent pas « ready »
  const a = norm(answer).split(` not yet ${v} `).join(' ').split(` not ${v} `).join(' ').split(` unable ${v} `).join(' ');
  if (a.includes(` ${v} `)) return true;
  const sv = v.replace(/ /g, '');
  return sv.length >= 6 && a.replace(/ /g, '').includes(sv);       // « holdingpointc » = « holding point c »
}
function checksOf(inst, text) { return inst.checks.map((c) => ({ label: c.label, ok: c.any.some((v) => hasVariant(text, v)) })); }

/** Score 0..1 d'une réponse. */
function grade(inst, r) {
  switch (inst.type) {
    case 'choice': {
      const good = inst.opts.map((o, i) => (o.ok ? i : -1)).filter((i) => i >= 0);
      const sel = [...(r || [])].sort((a, b) => a - b);
      return sel.length === good.length && sel.every((v, i) => v === good[i]) ? 1 : 0;
    }
    case 'order': return (r?.order || inst.start).every((v, i) => v === i) ? 1 : 0;
    case 'map': { const a = [...(r || [])].sort(); const b = [...inst.answer].sort(); return a.length === b.length && a.every((v, i) => v === b[i]) ? 1 : 0; }
    case 'number': { const v = parseFloat(String(r ?? '').trim().replace(/\b([1-9]\d{0,2})[ ,](\d{3})\b/g, '$1$2').replace(',', '.')); return Number.isFinite(v) && Math.abs(v - inst.answer) <= inst.tol + 1e-9 ? 1 : 0; }
    case 'written': { const c = checksOf(inst, r || ''); return c.filter((x) => x.ok).length / c.length; }
    default: return 0;
  }
}
const correctText = (inst) => {
  switch (inst.type) {
    case 'choice': return inst.opts.filter((o) => o.ok).map((o) => o.t).join(' · ');
    case 'order': return inst.items.map((t, i) => `${i + 1}. ${t}`).join('  ');
    case 'map': return inst.answer.map((k) => spotName(inst, k)).join(', ');
    case 'number': return `${String(inst.answer).replace(/\.0+$/, '')}${inst.unit ? ` ${inst.unit}` : ''}`;
    case 'written': return inst.model;
    default: return '';
  }
};
const yourText = (inst, r) => {
  if (!(inst.type === 'order' && r?.order) && !answered(inst, r)) return 'No answer';
  switch (inst.type) {
    case 'choice': return r.map((i) => inst.opts[i].t).join(' · ');
    case 'order': return r.order.map((i, n) => `${n + 1}. ${inst.items[i]}`).join('  ');
    case 'map': return r.map((k) => spotName(inst, k)).join(', ');
    default: return String(r);
  }
};

/**
 * Carte d'une question. $ctx : { resp, onChange, locked, number, total }.
 * Renvoie l'élément ; la réponse est tenue à jour dans ctx.resp.
 */
function questionCard(inst, ctx) {
  const topic = topicById(inst.topic);
  const card = h('article', { class: 'card q-card' },
    h('p', { class: 'label q-topic', text: topic ? topic.title : '' }),
    inst.scenario ? h('p', { class: 'q-scenario', text: inst.scenario }) : '',
    h('p', { class: 'q-prompt', html: inline(promptText(inst)) }));
  const help = { choice: isMulti(inst) ? 'Select all that apply.' : 'Select one answer.', order: 'Drag the lines into the right order (or focus a handle and use the arrow keys).',
    map: inst.answer?.length > 1 ? 'Tap all the right places on the map.' : 'Tap the right place on the map.',
    number: 'Type a number.', written: 'Write the call as on the radio, each value with its word (squawk 7232, QNH 1020, RWY 04). Digits or words are fine.' }[inst.type];
  card.append(h('p', { class: 'q-help', text: help }));
  const changed = () => ctx.onChange && ctx.onChange(ctx.resp);
  if (inst.type === 'choice') {
    const multi = isMulti(inst);
    // Une seule réponse : boutons radio (aria-checked) ; plusieurs : boutons à cocher (aria-pressed)
    const state = multi ? 'aria-pressed' : 'aria-checked';
    const box = h('div', { class: 'options', role: multi ? 'group' : 'radiogroup', 'aria-label': 'Answers' });
    inst.opts.forEach((o, i) => {
      const b = h('button', { type: 'button', class: `opt${multi ? ' multi' : ''}${ctx.resp.includes(i) ? ' sel' : ''}`, role: multi ? null : 'radio', [state]: String(ctx.resp.includes(i)) },
        h('span', { class: 'box', 'aria-hidden': 'true' }), h('span', { class: 'opt-text', html: inline(o.t) }));
      b.addEventListener('click', () => {
        if (ctx.locked) return;
        ctx.resp = multi ? (ctx.resp.includes(i) ? ctx.resp.filter((x) => x !== i) : [...ctx.resp, i]) : [i];
        $$('.opt', box).forEach((el, k) => { el.classList.toggle('sel', ctx.resp.includes(k)); el.setAttribute(state, String(ctx.resp.includes(k))); });
        changed();
      });
      box.append(b);
    });
    card.append(box);
  } else if (inst.type === 'order') {
    if (!ctx.resp || !ctx.resp.order) ctx.resp = { order: [...inst.start], touched: false };
    card.append(orderList(inst, ctx, changed));
  } else if (inst.type === 'map') {
    const svg = mapSvg(inst.map, inst.layer, true);
    const multi = inst.answer.length > 1;
    const paint = () => $$('.spot', svg).forEach((g) => g.classList.toggle('sel', ctx.resp.includes(g.dataset.spot)));
    const tap = (g) => {
      if (ctx.locked) return;
      const k = g.dataset.spot;
      ctx.resp = multi ? (ctx.resp.includes(k) ? ctx.resp.filter((x) => x !== k) : [...ctx.resp, k]) : [k];
      paint(); changed();
    };
    $$('.spot', svg).forEach((g) => {
      g.addEventListener('click', () => tap(g));
      g.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); tap(g); } });
    });
    paint();
    card.append(h('figure', { class: 'figure' }, svg));
  } else if (inst.type === 'number') {
    const input = h('input', { type: 'text', inputmode: 'decimal', autocomplete: 'off', value: ctx.resp || '', 'aria-label': 'Your answer', disabled: ctx.locked });
    input.addEventListener('input', () => { ctx.resp = input.value; changed(); });
    // Touche Entrée (Retour de l'iPad) : comme le bouton principal sous la question (Check, ou Next à l'examen)
    input.addEventListener('keydown', (e) => {
      if (e.key !== 'Enter' || e.isComposing) return;
      e.preventDefault();
      $('.q-actions button.primary:not(:disabled)', card)?.click();
    });
    card.append(h('div', { class: 'num-row' }, input, inst.unit ? h('span', { text: inst.unit }) : ''));
  } else if (inst.type === 'written') {
    const ta = h('textarea', { rows: 3, 'aria-label': 'Your answer', placeholder: 'Write the call…', disabled: ctx.locked, spellcheck: 'false', autocorrect: 'off', autocapitalize: 'none' });
    ta.value = ctx.resp || '';
    ta.addEventListener('input', () => { ctx.resp = ta.value; changed(); });
    card.append(ta);
  }
  return card;
}

/**
 * Question « dans l'ordre » : glisser-déposer (souris : toute la ligne ; doigt : la poignée, le reste fait défiler la page)
 * ou flèches haut / bas sur la poignée. Les autres lignes glissent pour faire la place, la ligne posée s'éclaire.
 */
const GRIP = '<svg viewBox="0 0 24 24" aria-hidden="true"><g fill="currentColor"><circle cx="9" cy="6" r="1.6"/><circle cx="15" cy="6" r="1.6"/><circle cx="9" cy="12" r="1.6"/><circle cx="15" cy="12" r="1.6"/><circle cx="9" cy="18" r="1.6"/><circle cx="15" cy="18" r="1.6"/></g></svg>';
function orderList(inst, ctx, changed) {
  const list = h('ol', { class: 'order-list' });
  list.append(...ctx.resp.order.map((item) => h('li', { class: 'order-item', 'data-item': item },
    h('span', { class: 'n' }), h('span', { class: 'txt', html: inline(inst.items[item]) }),
    h('button', { type: 'button', class: 'grip', disabled: ctx.locked, html: GRIP }))));
  const rows = () => [...list.children];
  const renumber = () => rows().forEach((li, pos) => {
    $('.n', li).textContent = pos + 1;
    $('.grip', li).setAttribute('aria-label', `Move "${$('.txt', li).textContent}", position ${pos + 1} of ${list.children.length}. Use the up and down arrow keys.`);
  });
  const commit = (li) => {
    ctx.resp.order = rows().map((x) => Number(x.dataset.item));
    ctx.resp.touched = true;
    renumber();
    li.classList.remove('moved'); void li.offsetWidth; li.classList.add('moved');
    changed();
  };
  renumber();

  // Clavier : la ligne change de place, les autres glissent depuis leur ancienne position (FLIP)
  list.addEventListener('keydown', (e) => {
    const grip = e.target.closest('.grip');
    if (!grip || ctx.locked || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
    e.preventDefault();
    const li = grip.closest('.order-item');
    const other = e.key === 'ArrowUp' ? li.previousElementSibling : li.nextElementSibling;
    if (!other) return;
    const before = new Map(rows().map((x) => [x, x.getBoundingClientRect().top]));
    if (e.key === 'ArrowUp') list.insertBefore(li, other); else list.insertBefore(other, li);
    if (!reduceMotion()) {
      for (const x of rows()) {
        const d = before.get(x) - x.getBoundingClientRect().top;
        if (!d) continue;
        x.style.transition = 'none'; x.style.transform = `translateY(${d}px)`;
        void x.offsetWidth;
        x.style.transition = ''; x.style.transform = '';
      }
    }
    grip.focus();
    commit(li);
  });

  // Glisser-déposer
  let drag = null;
  let busy = false;
  const place = (y) => {
    const { li, all, from, tops, hs, step } = drag;
    const dy = y + window.scrollY - drag.y0;
    li.style.transform = `translateY(${dy}px)`;
    const mid = tops[from] + hs[from] / 2 + dy;
    let to = from;
    all.forEach((x, k) => {
      if (k < from && mid < tops[k] + hs[k] / 2) to = Math.min(to, k);
      if (k > from && mid > tops[k] + hs[k] / 2) to = Math.max(to, k);
    });
    drag.to = to;
    all.forEach((x, k) => {
      const shift = x === li ? 0 : k > from && k <= to ? -1 : k < from && k >= to ? 1 : 0;
      if (x !== li) x.style.transform = shift ? `translateY(${shift * step}px)` : '';
      $('.n', x).textContent = (x === li ? to : k + shift) + 1;   // numéros à jour pendant le glissement
    });
  };
  // Près du haut ou du bas de l'écran, la page défile toute seule
  const autoScroll = () => {
    if (!drag) return;
    const y = drag.y;
    const top = (parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--top-h')) || 64) + 40;
    const v = y < top ? -(top - y) / 5 : y > window.innerHeight - 60 ? (y - window.innerHeight + 60) / 5 : 0;
    if (v) { window.scrollBy(0, v); place(y); }
    requestAnimationFrame(autoScroll);
  };
  list.addEventListener('pointerdown', (e) => {
    const li = e.target.closest('.order-item');
    if (!li || ctx.locked || busy || e.button > 0) return;
    if (e.pointerType !== 'mouse' && !e.target.closest('.grip')) return;
    e.preventDefault();
    const all = rows();
    const gap = parseFloat(getComputedStyle(list).rowGap) || 0;
    drag = { li, all, gap, id: e.pointerId, from: all.indexOf(li), to: all.indexOf(li), y0: e.clientY + window.scrollY, y: e.clientY,
      tops: all.map((x) => x.offsetTop), hs: all.map((x) => x.offsetHeight), step: li.offsetHeight + gap };
    li.setPointerCapture(e.pointerId);
    li.classList.add('dragging');
    list.classList.add('sorting');
    requestAnimationFrame(autoScroll);
  });
  list.addEventListener('pointermove', (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    drag.y = e.clientY;
    place(e.clientY);
  });
  const drop = (e) => {
    if (!drag || e.pointerId !== drag.id) return;
    const { li, all, from, to, hs, gap } = drag;
    drag = null;
    busy = true;
    // La ligne glisse jusqu'à sa place, puis l'ordre réel change sans saut
    const span = (a, b) => hs.slice(a, b).reduce((s, x) => s + x + gap, 0);
    li.classList.remove('dragging');
    li.style.transform = `translateY(${to > from ? span(from + 1, to + 1) : -span(to, from)}px)`;
    const done = () => {
      for (const x of all) { x.style.transition = 'none'; x.style.transform = ''; }
      if (to !== from) list.insertBefore(li, to > from ? all[to].nextSibling : all[to]);
      void list.offsetWidth;
      for (const x of all) x.style.transition = '';
      list.classList.remove('sorting');
      busy = false;
      if (to !== from) commit(li); else renumber();
    };
    if (reduceMotion()) done(); else setTimeout(done, 230);
  };
  list.addEventListener('pointerup', drop);
  list.addEventListener('pointercancel', drop);
  return list;
}

/** Éléments clés d'une réponse écrite, trouvés ou non. */
const checkList = (inst, r) => h('ul', { class: 'checks' }, checksOf(inst, r || '').map((c) => h('li', { class: c.ok ? '' : 'no' },
  h('span', { class: 'sr-only', text: c.ok ? 'Found: ' : 'Missing: ' }), c.label)));
/** Explication, sauf si elle ne fait que répéter la réponse modèle. */
const flat = (s) => String(s ?? '').toLowerCase().replace(/[^a-z0-9]+/g, '');
const explainOf = (inst) => (inst.explain && !(inst.type === 'written' && flat(inst.explain) === flat(inst.model)) ? inst.explain : '');

/** Correction affichée sous la question (entraînement et revue de l'examen). */
function feedback(inst, r, card) {
  const score = grade(inst, r);
  const cls = score === 1 ? '' : score > 0 ? ' part' : ' bad';
  // Marques sur les réponses
  // Marques lisibles sans les couleurs : picto + mot (et texte pour les lecteurs d'écran)
  const tag = (ok, text) => h('span', { class: `opt-tag ${ok ? 'ok' : 'no'}` }, glyph(ok ? 'check' : 'cross'), text);
  if (inst.type === 'choice') {
    const multi = isMulti(inst);
    $$('.opt', card).forEach((el, i) => {
      el.disabled = true;
      if (inst.opts[i].ok) {
        el.classList.add(r.includes(i) ? 'good' : 'missed');
        el.append(tag(true, r.includes(i) ? 'Correct' : multi ? 'Missed' : 'Correct answer'));
      } else if (r.includes(i)) {
        el.classList.add('bad');
        el.append(tag(false, 'Wrong'));
      }
    });
  } else if (inst.type === 'order') {
    $$('.order-item', card).forEach((el, pos) => {
      const ok = r.order[pos] === pos;
      el.classList.add(ok ? 'good' : 'bad');
      $('.n', el).append(h('span', { class: `ord-mark ${ok ? 'ok' : 'no'}` }, glyph(ok ? 'check' : 'cross'), h('span', { class: 'sr-only', text: ok ? 'right place' : 'wrong place' })));
      $$('button', el).forEach((b) => { b.disabled = true; });
    });
  } else if (inst.type === 'map') {
    $$('.spot', card).forEach((g) => {
      const k = g.dataset.spot;
      if (inst.answer.includes(k)) g.classList.add('good'); else if (r.includes(k)) g.classList.add('bad');
    });
  } else {
    $$('input, textarea', card).forEach((el) => { el.disabled = true; });
  }
  const box = h('div', { class: `feedback${cls}`, role: 'status' },
    h('h3', { text: score === 1 ? 'Correct' : score > 0 ? `Partly right (${pct(score)}%)` : 'Not quite' }));
  if (inst.type === 'written') {
    box.append(checkList(inst, r), h('p', { text: 'Model answer:' }), h('p', { class: 'model', text: inst.model }));
  } else if (score < 1) {
    box.append(h('p', {}, h('strong', { text: 'Answer: ' }), correctText(inst)));
  }
  if (explainOf(inst)) box.append(h('p', { html: inline(inst.explain) }));
  box.append(h('p', { class: 'src', text: `Source: ${inst.src}` }));
  return { box, score };
}

// ----- Entraînement -----
function renderPracticeSetup() {
  const saved = store.get('sop-practice') || {};
  const chosen = new Set(saved.topics && saved.topics.length ? saved.topics : S.topics.map((t) => t.id));
  let count = saved.count || 20;
  const q = S.progress.q || {};
  view().append(
    h('p', { class: 'label accent', text: 'Practice' }),
    h('h1', { text: 'Practise by topic' }),
    h('p', { class: 'intro', text: 'Tick the topics you want, choose how many questions, and go. You see the answer and its source after each question.' }));
  // Séance quittée sans la finir (retour, onglet, page rechargée) : on la reprend ou on l'abandonne
  const z = S.quiz;
  if (z && z.i < z.items.length) {
    view().append(h('p', { class: 'gate-msg ok resume' },
      `You have a practice session in progress: question ${z.i + 1} of ${z.items.length}. `,
      h('a', { href: '#practice/run', text: 'Resume it' }), ' · ',
      h('button', { type: 'button', class: 'link', text: 'Discard it', onclick: () => { S.quiz = null; store.del(quizKey()); route(); } })));
  }
  const list = h('div', { class: 'pick-list' }, S.topics.map((t) => {
    const done = t.questions.filter((x) => q[x.id]).length;
    const cb = h('input', { type: 'checkbox', value: t.id, checked: chosen.has(t.id) });
    return h('label', { class: 'pick' }, cb, h('span', { text: t.title }), h('small', { text: `${done} of ${t.questions.length} answered` }));
  }));
  const chips = h('div', { class: 'chips' });
  const counts = [10, 20, 40, 0];
  const drawChips = () => chips.replaceChildren(...counts.map((n) => h('button', { type: 'button', class: `ghost small${n === count ? ' on' : ''}`, text: n || 'All', onclick: () => { count = n; drawChips(); } })));
  drawChips();
  const weakOnly = h('input', { type: 'checkbox', checked: Boolean(saved.weak) });
  const startBtn = h('button', { type: 'button', class: 'primary', text: 'Start' });
  const info = h('span', { class: 'muted' });
  const selected = () => $$('input[type=checkbox][value]', list).filter((c) => c.checked).map((c) => c.value);
  const refresh = () => {
    const n = pool(selected(), weakOnly.checked).length;
    info.textContent = n ? `${plural(n, 'question')} available` : 'No question in this selection';
    startBtn.disabled = n === 0;
  };
  list.addEventListener('change', refresh);
  weakOnly.addEventListener('change', refresh);
  startBtn.addEventListener('click', () => startPractice(selected(), count, weakOnly.checked));
  view().append(h('section', { class: 'card' },
    h('div', { class: 'row between' }, h('h2', { text: 'Topics' }), h('div', { class: 'row pick-all' },
      h('button', { type: 'button', class: 'link', text: 'All', onclick: () => { $$('input[value]', list).forEach((c) => { c.checked = true; }); refresh(); } }),
      h('button', { type: 'button', class: 'link', text: 'None', onclick: () => { $$('input[value]', list).forEach((c) => { c.checked = false; }); refresh(); } }))),
    list,
    h('div', { class: 'setup-row' },
      h('div', {}, h('span', { class: 'label', text: 'Number of questions' }), chips),
      h('label', { class: 'check' }, weakOnly, h('span', { text: 'Only the questions I have not mastered yet' }))),
    h('div', { class: 'row start-row' }, startBtn, info)));
  refresh();
}
function pool(topicIds, weakOnly) {
  const q = S.progress.q || {};
  return S.topics.filter((t) => topicIds.includes(t.id)).flatMap((t) => t.questions)
    .filter((x) => !weakOnly || !q[x.id] || Number(q[x.id].last) < 1);
}
function startPractice(topicIds, count, weakOnly) {
  store.set('sop-practice', { topics: topicIds, count, weak: weakOnly });
  const list = shuffle(pool(topicIds, weakOnly));
  const items = (count ? list.slice(0, count) : list).map(instantiate).filter(Boolean);
  if (!items.length) return;
  newQuiz(items);
}
function newQuiz(items) {
  S.quiz = { items, i: 0, scores: [], resps: [], resp: null, checked: false };
  keepQuiz();
  go('#practice/run');
}
// Séance d'entraînement gardée dans localStorage (par élève) : reprise et résultats après un rechargement
const quizKey = () => `sop-quiz-${S.student}`;
const keepQuiz = () => store.set(quizKey(), S.quiz);
function restoreQuiz() {
  const z = store.get(quizKey());
  return z && Array.isArray(z.items) && z.items.length && Array.isArray(z.scores) ? { resps: [], ...z } : null;
}
function renderQuiz() {
  const z = S.quiz;
  if (z.i >= z.items.length) { renderQuizEnd(); return; }
  const inst = z.items[z.i];
  if (!z.checked) z.resp = blank(inst);
  const fill = h('span', { style: `width:${pct((z.i + (z.checked ? 1 : 0)) / z.items.length)}%` });
  const bar = h('div', { class: 'bar' }, fill);
  const ctx = { resp: z.resp, locked: z.checked, onChange: (r) => { z.resp = r; check.disabled = !canCheck(inst, r); } };
  const card = questionCard(inst, ctx);
  const check = h('button', { type: 'button', class: 'primary', text: 'Check', disabled: !canCheck(inst, ctx.resp) });
  const next = h('button', { type: 'button', class: 'primary', text: z.i + 1 < z.items.length ? 'Next question →' : 'See my results' });
  const actions = h('div', { class: 'q-actions' }, check, h('button', { type: 'button', class: 'ghost', text: 'Stop', onclick: () => { z.i = z.items.length; keepQuiz(); renderQuizNow(); } }));
  const showFeedback = () => {
    const { box, score } = feedback(inst, z.resp, card);
    actions.before(box);
    actions.replaceChildren(next);
    fill.style.width = `${pct((z.i + 1) / z.items.length)}%`;      // la barre compte la réponse qu'on vient de donner
    return score;
  };
  check.addEventListener('click', () => {
    if (!canCheck(inst, ctx.resp)) return;
    z.checked = true;
    z.resp = ctx.resp;
    const score = showFeedback();
    z.scores[z.i] = score;
    z.resps[z.i] = z.resp;
    keepQuiz();
    next.focus();
    save('answers', { results: [{ id: inst.id, score }] });
  });
  next.addEventListener('click', () => { z.i++; z.checked = false; keepQuiz(); renderQuizNow(); });
  card.append(actions);
  if (z.checked) showFeedback();                       // page rechargée après « Check » : la correction revient, sans nouvel envoi
  view().replaceChildren(
    h('div', { class: 'quiz-top' }, h('a', { href: '#practice', class: 'link', text: '← Topics' }), bar, h('span', { class: 'quiz-count', text: `${z.i + 1} / ${z.items.length}` })),
    card);
}
function renderQuizNow() { view().replaceChildren(); renderQuiz(); window.scrollTo({ top: 0, behavior: 'instant' }); }
function renderQuizEnd() {
  const z = S.quiz;
  const done = z.scores.filter((s) => s !== undefined && s !== null);
  const total = done.reduce((a, b) => a + b, 0);
  const rate = done.length ? total / done.length : 0;
  const missed = z.items.map((inst, i) => ({ inst, s: z.scores[i], r: z.resps?.[i] })).filter((x) => typeof x.s === 'number' && x.s < 1);
  // Nouvelle séance avec les questions manquées, tirées à neuf (options remélangées, valeurs régénérées)
  const retry = () => {
    const byId = new Map(allQuestions().map((q) => [q.id, q]));
    const items = missed.map(({ inst }) => byId.get(inst.id)).filter(Boolean).map(instantiate).filter(Boolean);
    if (items.length) newQuiz(items);
  };
  view().replaceChildren(
    h('p', { class: 'label accent', text: 'Practice' }),
    h('h1', { text: done.length ? `${pct(rate)}% correct` : 'Session stopped' }),
    h('p', { class: 'intro', text: done.length ? `${plural(done.length, 'question')} answered, ${missed.length} to review.` : 'No answer this time.' }),
    missed.length ? h('section', { class: 'card' }, h('h2', { text: 'To review' }), h('div', { class: 'review-list' }, missed.map(({ inst, s, r }) => h('div', { class: `review-item ${s > 0 ? 'part' : 'bad'}` },
      statusLabel(s),
      h('p', { html: `<strong>${inline(inst.scenario ? `${inst.scenario} ${promptText(inst)}` : promptText(inst))}</strong>` }),
      r !== undefined && r !== null ? h('p', { class: 'your' }, h('strong', { text: 'Your answer: ' }), yourText(inst, r)) : '',
      h('p', {}, h('strong', { text: inst.type === 'written' ? 'Model answer: ' : 'Answer: ' }), correctText(inst)),
      explainOf(inst) ? h('p', { class: 'muted', html: inline(inst.explain) }) : '', h('p', { class: 'src', text: `Source: ${inst.src}` }))))) : '',
    h('div', { class: 'row' },
      missed.length ? h('button', { type: 'button', class: 'primary', onclick: retry }, glyph('rotate'), 'Retry the ones I missed') : '',
      h('button', { type: 'button', class: missed.length ? 'ghost' : 'primary', text: 'Practise again', onclick: () => go('#practice') }),
      h('a', { class: 'button', href: '#home', text: 'Home', style: 'background:transparent;color:var(--ink);border-color:var(--line-strong)' })));
}
/** Résultat d'une question en mots et en picto (pas seulement la couleur du bord). */
const statusLabel = (s, extra = '') => h('p', { class: `label status ${s === 1 ? 'ok' : s > 0 ? 'part' : 'no'}` },
  glyph(s === 1 ? 'check' : s > 0 ? 'half' : 'cross'), `${s === 1 ? 'Right' : s > 0 ? 'Partly right' : 'Wrong'}${extra}`);

// ----- Examen blanc -----
const runKey = () => `sop-exam-${S.student}`;
function restoreRun() {
  const r = store.get(runKey());
  return r && Array.isArray(r.items) ? r : null;
}
/** Garde l'examen en cours ; jamais par-dessus le même examen déjà fini dans un autre onglet. */
function keepRun() {
  clearTimeout(S.keepTimer);
  const old = store.get(runKey());
  if (old?.done && S.run && old.started === S.run.started && !S.run.done) return;
  store.set(runKey(), S.run);
}
window.addEventListener('pagehide', () => { if (S.run && !S.run.done) keepRun(); });

/** Fenêtre dans la page (à la place de confirm()) : renvoie la valeur du bouton touché, null pour Échap. */
function askDialog(title, text, buttons) {
  return new Promise((resolve) => {
    const dlg = h('dialog', { class: 'dlg', 'aria-labelledby': 'dlgTitle' },
      h('h2', { id: 'dlgTitle', text: title }), text ? h('p', { text }) : '',
      h('div', { class: 'row dlg-actions' }, buttons.map(([label, value, cls]) => h('button', { type: 'button', class: cls || 'ghost', text: label,
        onclick: () => { dlg.close(); resolve(value); } }))));
    dlg.addEventListener('cancel', () => resolve(null));
    dlg.addEventListener('close', () => dlg.remove());
    document.body.append(dlg);
    dlg.showModal();
  });
}

/** Tirage pondéré : chaque chapitre pèse son nombre de questions (plus forts restes). */
function examPick(n) {
  const pools = S.topics.map((t) => ({ t, qs: shuffle(t.questions) })).filter((p) => p.qs.length);
  const total = pools.reduce((a, p) => a + p.qs.length, 0);
  if (n >= total) return shuffle(pools.flatMap((p) => p.qs));
  const quotas = pools.map((p) => { const x = (n * p.qs.length) / total; return { p, k: Math.floor(x), rest: x - Math.floor(x) }; });
  let left = n - quotas.reduce((a, q) => a + q.k, 0);
  for (const q of [...quotas].sort((a, b) => b.rest - a.rest)) { if (left <= 0) break; q.k++; left--; }
  return shuffle(quotas.flatMap((q) => q.p.qs.slice(0, q.k)));
}

function renderExamIntro() {
  const exams = [...(S.progress.exams || [])].reverse();
  view().append(
    h('p', { class: 'label accent', text: 'Exam mode' }),
    h('h1', { text: 'Exam mode' }),
    h('p', { class: 'intro', text: 'Like the exam in class: questions from every topic, more from the bigger chapters. No answers during the exam: you get your score, topic by topic, and the corrections at the end.' }),
    h('ul', { class: 'exam-rules' },
      h('li', {}, h('b', { text: S.exam.count }), h('span', { text: 'questions, all topics' })),
      h('li', {}, h('b', { text: `${S.exam.minutes} min` }), h('span', { text: 'time limit' })),
      h('li', {}, h('b', { text: `${S.exam.pass}%` }), h('span', { text: 'to pass' }))),
  );
  if (S.run && !S.run.done) {
    view().append(h('div', { class: 'row' }, h('a', { class: 'button', href: '#exam/run', text: 'Resume the exam in progress' }),
      h('button', { type: 'button', class: 'ghost', text: 'Abandon it', onclick: async () => {
        if (await askDialog('Abandon this exam?', 'It will not be counted or saved.', [['Keep it', false], ['Abandon it', true, 'primary']])) quitExam();
      } })));
  } else {
    view().append(h('button', { type: 'button', class: 'primary', text: 'Start the exam', onclick: startExam }));
  }
  if (S.run && S.run.done) view().append(h('p', {}, h('a', { href: '#exam/result', class: 'link', text: 'See the results of your last exam' })));
  if (exams.length) {
    view().append(h('section', { class: 'card', style: 'margin-top:1.6rem' }, h('h2', { text: 'Your exams' }), h('div', { class: 'table-wrap' }, h('table', { class: 'history' },
      h('thead', {}, h('tr', {}, h('th', { text: 'Date' }), h('th', { text: 'Score' }), h('th', { text: 'Result' }), h('th', { text: 'Time' }))),
      h('tbody', {}, exams.slice(0, 15).map((e) => h('tr', {},
        h('td', { text: new Date(e.at).toLocaleString('en-GB', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) }),
        h('td', { text: `${e.score}%` }), h('td', { class: e.pass ? 'pass' : 'fail', text: e.pass ? 'Passed' : 'Not passed' }), h('td', {}, hm(e.min)))))))));
  }
}
function startExam() {
  const items = examPick(S.exam.count).map(instantiate).filter(Boolean);
  S.run = { items, resp: items.map(blank), i: 0, started: Date.now(), deadline: Date.now() + S.exam.minutes * 60000, done: false };
  keepRun();
  go('#exam/run');
}
function renderExamRun() {
  const R = S.run;
  const inst = R.items[R.i];
  const timer = h('span', { class: 'timer' });
  const tick = () => {
    const left = Math.max(0, R.deadline - Date.now());
    timer.textContent = `${Math.floor(left / 60000)}:${String(Math.floor((left % 60000) / 1000)).padStart(2, '0')}`;
    timer.classList.toggle('low', left < 5 * 60000);
    if (left <= 0) finishExam(true);
  };
  tick();
  if (R.done) return;                                   // temps écoulé pendant l'absence : résultats
  S.timer = setInterval(tick, 1000);
  const gridLabel = (k) => `Question ${k + 1}${answered(R.items[k], R.resp[k]) ? ', answered' : ''}${k === R.i ? ', current' : ''}`;
  const grid = h('nav', { class: 'qgrid', 'aria-label': 'Questions' }, R.items.map((it, k) => h('button', { type: 'button',
    class: `${answered(it, R.resp[k]) ? 'done' : ''}${k === R.i ? ' cur' : ''}`, text: k + 1, 'aria-label': gridLabel(k),
    'aria-current': k === R.i ? 'step' : null, onclick: () => { R.i = k; keepRun(); rerun(); } })));
  const fill = h('span');
  const drawProgress = () => { fill.style.width = `${pct(R.resp.filter((r, k) => answered(R.items[k], r)).length / R.items.length)}%`; };
  drawProgress();
  // Réponse modifiée : seul le bouton de la question en cours change ; sauvegarde regroupée pendant la frappe
  const ctx = { resp: R.resp[R.i], locked: false, onChange: (r) => {
    R.resp[R.i] = r;
    const b = grid.children[R.i];
    b.classList.toggle('done', answered(inst, r));
    b.setAttribute('aria-label', gridLabel(R.i));
    drawProgress();
    clearTimeout(S.keepTimer);
    S.keepTimer = setTimeout(keepRun, 400);
  } };
  const card = questionCard(inst, ctx);
  card.append(h('div', { class: 'q-actions' },
    h('button', { type: 'button', class: 'ghost', text: '← Previous', disabled: R.i === 0, onclick: () => { R.i--; keepRun(); rerun(); } }),
    R.i + 1 < R.items.length ? h('button', { type: 'button', class: 'primary', text: 'Next →', onclick: () => { R.i++; keepRun(); rerun(); } }) : '',
    h('button', { type: 'button', class: R.i + 1 < R.items.length ? 'ghost' : 'accent', text: 'Finish the exam', onclick: async () => {
      keepRun();
      const missing = R.items.filter((it, k) => !answered(it, R.resp[k])).length;
      const choice = await askDialog('Finish the exam?',
        missing ? `${plural(missing, 'question')} without an answer: ${missing === 1 ? 'it counts' : 'they count'} as wrong.` : 'All questions have an answer. You get your score and the corrections.',
        [['Keep going', null], ['Quit without saving', 'quit'], ['Finish', 'finish', 'primary']]);
      if (S.run !== R || R.done) return;                // temps écoulé pendant la question
      if (choice === 'finish') finishExam(false);
      else if (choice === 'quit' && await askDialog('Quit without saving?', 'This exam is not scored and not added to your history.', [['Keep going', false], ['Quit', true, 'primary']])) quitExam();
    } })));
  view().replaceChildren(
    h('div', { class: 'quiz-top' }, h('span', { class: 'label accent', text: 'Exam mode' }),
      h('div', { class: 'bar' }, fill),
      h('span', { class: 'quiz-count', text: `${R.i + 1} / ${R.items.length}` }), timer),
    card, grid);
}
/** Score d'un examen par chapitre : { chapitre: [points, questions] }. */
function examTopics(R) {
  const topics = {};
  R.items.forEach((it, k) => { topics[it.topic] ??= [0, 0]; topics[it.topic][0] += R.scores[k]; topics[it.topic][1]++; });
  return topics;
}
/** Examen abandonné : ni noté, ni envoyé. */
function quitExam() {
  clearInterval(S.timer);
  clearTimeout(S.keepTimer);
  store.del(runKey());
  S.run = null;
  go('#exam');
}
function rerun() { clearInterval(S.timer); view().replaceChildren(); renderExamRun(); window.scrollTo({ top: 0, behavior: 'instant' }); }

function finishExam(timeUp) {
  clearInterval(S.timer);
  const R = S.run;
  if (!R || R.done) return;
  const old = store.get(runKey());
  if (old?.done && old.started === R.started) { S.run = old; go('#exam/result'); return; }   // déjà fini dans un autre onglet
  R.scores = R.items.map((it, k) => (answered(it, R.resp[k]) ? grade(it, R.resp[k]) : 0));
  const points = R.scores.reduce((a, b) => a + b, 0);
  R.score = Math.round((100 * points) / R.items.length);
  R.pass = R.score >= S.exam.pass;
  R.minutes = Math.max(1, Math.round((Math.min(Date.now(), R.deadline) - R.started) / 60000));
  R.timeUp = timeUp;
  R.topics = examTopics(R);
  R.done = true;
  keepRun();
  // Dans la file, l'examen part avant ses réponses ; « started » (heure de début, ms) : le serveur ignore un examen déjà reçu
  save('exam', { score: R.score, pass: R.pass, n: R.items.length, min: R.minutes, topics: R.topics, started: R.started });
  save('answers', { results: R.items.map((it, k) => ({ id: it.id, score: R.scores[k] })).filter((x, k) => answered(R.items[k], R.resp[k])) });
  go('#exam/result');
}

function renderExamResult() {
  const R = S.run;
  const ring = h('div', { class: `score-ring ${R.pass ? 'pass' : 'fail'}`, style: `--p:${R.score}` }, h('span', { text: `${R.score}%` }));
  const topics = R.topics || examTopics(R);           // examen fini avant cette version : pas encore de R.topics
  view().append(
    h('p', { class: 'label accent', text: 'Exam mode' }),
    h('section', { class: 'card score-hero' }, ring, h('div', {},
      h('p', { class: `verdict ${R.pass ? 'pass' : 'fail'}`, text: R.pass ? 'Passed' : 'Not passed yet' }),
      h('p', { class: 'muted', text: `${R.scores.filter((s) => s === 1).length} of ${R.items.length} questions fully right · pass mark ${S.exam.pass}% · ${R.minutes} min${R.timeUp ? ' (time up)' : ''}` }),
      h('div', { class: 'row' }, h('button', { type: 'button', class: 'primary', text: 'New exam', onclick: startExam }), h('a', { class: 'link', href: '#practice', text: 'Practise my weak topics' })))),
    h('section', { class: 'card' }, h('h2', { text: 'By topic' }), h('ul', { class: 'topic-scores' },
      Object.entries(topics).sort((a, b) => a[1][0] / a[1][1] - b[1][0] / b[1][1]).map(([id, [p, n]]) => {
        const b = h('div', { class: `bar${p / n >= S.exam.pass / 100 ? ' ok' : ''}` }, h('span', { style: `width:${pct(p / n)}%` }));
        return h('li', {}, h('span', { text: `${topicById(id)?.title || id} (${n})` }), b, h('span', { class: 'pct', text: `${pct(p / n)}%` }));
      }))),
    h('h2', { text: 'Corrections', style: 'margin-top:1.6rem' }),
    h('div', { class: 'review-list' }, R.items.map((it, k) => ({ it, k })).sort((a, b) => R.scores[a.k] - R.scores[b.k]).map(({ it, k }) => {
      const s = R.scores[k];
      const r = R.resp[k];
      // Carte : le point touché (rouge s'il est faux) et le bon point (vert), sur la carte avec les noms
      const bad = it.type === 'map' && Array.isArray(r) ? r.filter((x) => !it.answer.includes(x)) : [];
      const map = it.type === 'map' ? h('figure', { class: 'figure review-map' }, mapSvg(it.map, it.layer, { good: it.answer, bad }),
        h('figcaption', { class: 'fig-note', text: `Green ring: the right place.${bad.length ? ' Red ring: where you tapped.' : ''}` })) : '';
      return h('div', { class: `review-item ${s === 1 ? '' : s > 0 ? 'part' : 'bad'}` },
        statusLabel(s, ` · Question ${k + 1} · ${topicById(it.topic)?.title || ''}`),
        h('p', { html: `<strong>${inline(it.scenario ? `${it.scenario} ${promptText(it)}` : promptText(it))}</strong>` }),
        h('p', { class: 'your' }, h('strong', { text: 'Your answer: ' }), yourText(it, r)),
        it.type === 'written' && answered(it, r) ? checkList(it, r) : '',
        s < 1 ? h('p', {}, h('strong', { text: it.type === 'written' ? 'Model answer: ' : 'Answer: ' }), correctText(it)) : '',
        map,
        explainOf(it) ? h('p', { class: 'muted', html: inline(it.explain) }) : '',
        h('p', { class: 'src', text: `Source: ${it.src}` }));
    })));
}

// ----- Nouvelle version en ligne : proposée au retour sur la page -----
async function checkVersion() {
  const mine = $('meta[name="app-version"]')?.content;
  if (!mine || mine === 'dev') return;
  try {
    const v = await (await fetch(`version.json?t=${Date.now()}`, { cache: 'no-store' })).json();
    if (!v.version || v.version === mine) return;
    // Rien à perdre : on recharge. Sinon (entraînement, vérification rapide, examen, texte tapé) : bandeau à toucher
    const typed = $$('input:not([type=checkbox]):not([type=hidden]), textarea').some((el) => el.value.trim() !== '');
    const busy = (S.quiz && S.quiz.i < S.quiz.items.length) || $('.qc[data-busy]') || (S.run && !S.run.done) || typed || $('dialog[open]');
    if (!busy) location.reload();
    else $('#newVersion').hidden = false;
  } catch (e) { /* hors ligne */ }
}
$('#newVersion button').addEventListener('click', () => { if (S.run && !S.run.done) keepRun(); location.reload(); });
document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'visible') checkVersion(); });

// Démarrage : prix de l'achat, puis retour de PayPal (?paypal=return|cancel) ou page normale
loadShop().then(() => {
  const p = new URLSearchParams(location.search);
  if (p.get('paypal') === 'return' && p.get('student')) { paypalReturn(p.get('student')); return; }
  if (p.get('paypal') === 'cancel') {
    history.replaceState(null, '', location.pathname);
    if (!S.token) {
      $('#buyStudent').value = p.get('student') || '';
      gate('Payment cancelled: nothing was charged.');
      gatePanel('buyForm');
      return;
    }
  }
  start();
});
