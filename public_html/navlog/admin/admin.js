// =====================================================================
// Admin Navlog : édition des points et des procédures CTR.
// Connexion Firebase (même compte que l'admin du site), modifications en
// local dans la page, puis « Publish » : le serveur contrôle tout et écrit
// (avec sauvegarde de la version précédente).
// =====================================================================
'use strict';

const API = '../api/admin.php';
const FIREBASE = { apiKey: 'AIzaSyBR6GBbG7f_CuM0VhHVGcoubwGQfxl75GY', authDomain: 'qnh-classes.firebaseapp.com', projectId: 'qnh-classes' };
// Essais locaux : http://localhost:…/admin/?dev=1 (accepté seulement par le serveur de développement PHP)
const DEV = ['localhost', '127.0.0.1'].includes(location.hostname) && new URLSearchParams(location.search).has('dev');

const $ = (sel, root = document) => root.querySelector(sel);
const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
const el = (tag, props = {}, ...children) => { const e = Object.assign(document.createElement(tag), props); e.append(...children); return e; };
const opt = (value, label) => el('option', { value, textContent: label ?? value });

const state = {
  auth: null,
  original: null,       // dernière version publiée (pour « Discard » et le compte des modifications)
  points: [],
  procedures: [],
  codes: [], types: [], uses: [],
  aerodromes: {},       // OACI -> nom (titres des blocs de procédures)
  errors: {}, warnings: [],
  tab: 'points',
  nextKey: 1,
};

// ----- Thème : celui de l'appareil, le bouton ne vaut que pour l'onglet -----
const darkQuery = matchMedia('(prefers-color-scheme: dark)');
function applyTheme() {
  const t = document.documentElement.dataset.theme;
  document.documentElement.classList.toggle('is-dark', t ? t === 'dark' : darkQuery.matches);
}
$('.theme-toggle').addEventListener('click', () => {
  const next = document.documentElement.classList.contains('is-dark') ? 'light' : 'dark';
  document.documentElement.dataset.theme = next;
  try { sessionStorage.setItem('nb-theme', next); } catch (e) { /* rien */ }
  applyTheme();
});
darkQuery.addEventListener('change', applyTheme);
applyTheme();

// ----- Connexion -----
async function token() {
  return DEV ? 'dev' : state.auth.currentUser.getIdToken();
}
async function api(action, body, extra = '') {
  const res = await fetch(`${API}?action=${action}${extra}`, {
    method: body ? 'POST' : 'GET',
    headers: { 'X-Firebase-Token': await token(), ...(body ? { 'Content-Type': 'application/json' } : {}) },
    body: body ? JSON.stringify(body) : undefined,
  });
  return res;
}

function showLogin(message) {
  $('#login').hidden = false;
  $('#panel').hidden = true;
  $('#savebar').hidden = true;
  $('#logout').hidden = true;
  $('#who').textContent = '';
  $('#loginError').hidden = !message;
  $('#loginError').textContent = message || '';
}

$('#login').addEventListener('submit', async (e) => {
  e.preventDefault();
  $('#loginBtn').disabled = true;
  try {
    await state.auth.signInWithEmailAndPassword($('#email').value.trim(), $('#password').value);
    $('#password').value = '';
  } catch (err) {
    showLogin('Sign-in refused: wrong email or password.');
  } finally {
    $('#loginBtn').disabled = false;
  }
});
$('#logout').addEventListener('click', async () => {
  if (hasChanges() && !(await NavModal.confirm('Your unpublished changes will be lost.', { title: 'Sign out?', ok: 'Discard and sign out', danger: true }))) return;
  if (DEV) { location.search = ''; return; }
  state.auth.signOut();
});

async function load() {
  const res = await api('data');
  if (res.status === 403) { showLogin('This account is not allowed to edit the Navlog data.'); return; }
  if (!res.ok) { showLogin(`Server error (${res.status}).`); return; }
  accept(await res.json());
  $('#login').hidden = true;
  $('#panel').hidden = false;
  $('#logout').hidden = false;
  loadMessages();                                  // pastille des nouveaux messages, dès l'ouverture
  loadTowns();
}

// Villes et villages (GeoNames) pris comme waypoints par les élèves : « Add as waypoint » les met dans la liste à publier
async function loadTowns() {
  const res = await api('townsUsed');
  if (!res.ok) return;
  const towns = (await res.json()).towns;
  const cell = (text) => el('td', { textContent: text ?? '' });
  const rows = towns.map((t) => {
    const add = el('button', { type: 'button', className: 'ghost small', textContent: 'Add as waypoint' });
    const published = () => state.points.some((p) => p.name.toLowerCase() === t.name.toLowerCase());
    add.disabled = published();
    add.addEventListener('click', () => {
      if (published()) return;
      addPoint({ name: t.name, type: 'Waypoint', lat: t.lat, lon: t.lon, remark: 'Town (GeoNames)' });
      add.disabled = true;
    });
    return el('tr', {}, cell(t.name), cell(String(t.count)), cell(when(t.last)), cell(t.students.join(', ')),
      cell(String(t.lat)), cell(String(t.lon)), el('td', { className: 'actions' }, add));
  });
  $('#townsTable tbody').replaceChildren(...(rows.length ? rows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 7, className: 'hint', textContent: 'No town used yet.' }))]));
}

function accept(data) {
  state.codes = data.aerodromeCodes;
  state.aerodromes = data.aerodromes || {};
  state.types = data.types;
  state.uses = data.uses;
  state.original = { points: data.points, procedures: data.procedures };
  state.points = data.points.map((p) => ({ ...p, _k: state.nextKey++ }));
  state.procedures = data.procedures.map((r) => ({ ...r, points: [...r.points], _k: state.nextKey++ }));
  state.errors = data.errors || {};
  state.warnings = data.warnings || [];
  $('#source').textContent = data.edited
    ? 'Showing the version edited online. Every publish keeps a backup of the previous version.'
    : 'Showing the original data from the Excel workbook. Every publish keeps a backup of the previous version.';
  fillFilters();
  render();
}

// ----- Données de travail -----
const strip = (list) => list.map(({ _k, ...rest }) => rest);
function snapshot() {
  return JSON.stringify({ points: strip(state.points).map(normPoint), procedures: strip(state.procedures).map(normProc) });
}
function normPoint(p) {
  const num = (v) => (v === '' || v === null || v === undefined || Number.isNaN(Number(v)) ? null : Number(v));
  return { name: p.name ?? '', type: p.type ?? '', airfield: p.type === 'CTR point' ? (p.airfield ?? '') : '', lat: num(p.lat), lon: num(p.lon), var: num(p.var), remark: p.remark ?? '' };
}
function normProc(r) {
  return { airfield: r.airfield ?? '', name: r.name ?? '', points: (r.points || []).filter(Boolean), use: r.use ?? 'BOTH',
    exitAlt: String(r.exitAlt ?? ''), entryAlt: String(r.entryAlt ?? ''), finalAlt: String(r.finalAlt ?? '') };
}
function originalSnapshot() {
  return JSON.stringify({ points: state.original.points.map(normPoint), procedures: state.original.procedures.map(normProc) });
}
function hasChanges() {
  return state.original && snapshot() !== originalSnapshot();
}
function changeCount() {
  const before = new Map(state.original.points.map((p) => [JSON.stringify(normPoint(p)), true]));
  const beforeR = new Map(state.original.procedures.map((r) => [JSON.stringify(normProc(r)), true]));
  const now = state.points.map(normPoint).map((p) => JSON.stringify(p));
  const nowR = state.procedures.map(normProc).map((r) => JSON.stringify(r));
  const changed = now.filter((s) => !before.has(s)).length + nowR.filter((s) => !beforeR.has(s)).length;
  const removed = Math.max(0, state.original.points.length - state.points.length) + Math.max(0, state.original.procedures.length - state.procedures.length);
  return changed + removed;
}
function touched() {
  const n = hasChanges() ? Math.max(1, changeCount()) : 0;
  $('#savebar').hidden = n === 0;
  $('#changes').textContent = `${n} unpublished change${n > 1 ? 's' : ''}`;
}
window.addEventListener('beforeunload', (e) => { if (hasChanges()) { e.preventDefault(); e.returnValue = ''; } });

// Où un point est utilisé (procédures, aérodrome de rattachement)
function usages(name) {
  const key = name.toLowerCase();
  const out = [];
  for (const r of state.procedures) {
    if (r.points.some((p) => (p || '').toLowerCase() === key)) out.push(`procedure ${r.airfield} ${r.name} (${r.use})`);
  }
  for (const p of state.points) {
    if (p.type === 'CTR point' && (p.airfield || '').toLowerCase() === key) out.push(`CTR point ${p.name}`);
  }
  return out;
}
// Renommer un point met à jour les procédures et les points CTR qui y font référence
function rename(oldName, newName) {
  if (!oldName || oldName === newName) return;
  const key = oldName.toLowerCase();
  for (const r of state.procedures) r.points = r.points.map((p) => ((p || '').toLowerCase() === key ? newName : p));
  for (const p of state.points) if ((p.airfield || '').toLowerCase() === key) p.airfield = newName;
  for (const r of state.procedures) if ((r.airfield || '').toLowerCase() === key) r.airfield = newName;
}

// ----- DMS collé dans « Lat » -----
function parseDms(text) {
  let s = String(text).toUpperCase().replace(/[°º'"′″,]/g, ' ').replace(/([NSEW])/g, ' $1 ');
  const t = s.trim().split(/\s+/);
  const hA = t.findIndex((x) => x === 'N' || x === 'S');
  if (hA < 1) return null;
  const rest = t.slice(hA + 1);
  const hB = rest.findIndex((x) => x === 'E' || x === 'W');
  if (hB < 1) return null;
  const sex = (parts) => parts.reduce((acc, p, k) => (acc === null || Number.isNaN(Number(p)) ? null : acc + Number(p) / 60 ** k), 0);
  let lat = sex(t.slice(0, hA));
  let lon = sex(rest.slice(0, hB));
  if (lat === null || lon === null) return null;
  if (t[hA] === 'S') lat = -lat;
  if (rest[hB] === 'W') lon = -lon;
  if (Math.abs(lat) > 90 || Math.abs(lon) > 180) return null;
  return [Math.round(lat * 1e6) / 1e6, Math.round(lon * 1e6) / 1e6];
}

// ----- Affichage -----
function fillFilters() {
  $('#typeFilter').replaceChildren(opt('', 'All types'), ...state.types.map((t) => opt(t)));
  refreshAdFilter();
  refreshPointGroupFilter();
}
function aerodromeNames() {
  return state.points.filter((p) => p.type === 'Aerodrome' && p.name).map((p) => p.name).sort();
}
function refreshAdFilter() {
  const cur = $('#adFilter').value;
  $('#adFilter').replaceChildren(opt('', 'All aerodromes'), ...aerodromeNames().map((a) => opt(a)));
  $('#adFilter').value = aerodromeNames().includes(cur) ? cur : '';
}

function render() {
  $('#countPoints').textContent = state.points.length;
  $('#countProcs').textContent = state.procedures.length;
  renderPoints();
  renderProcs();
  renderMessages();
  touched();
}

function field(path, input) {
  input.dataset.path = path;
  const msg = state.errors[path];
  input.classList.toggle('invalid', Boolean(msg));
  input.title = msg || '';
  return input;
}

// Waypoints groupés : un bloc par aérodrome (le terrain, puis ses points CTR triés
// par nom), puis les points tournants, puis ce qui n'a pas encore d'aérodrome ou de
// type. Seul l'affichage est trié : state.points garde son ordre, donc les erreurs
// du serveur (« points.12.lat ») restent sur la bonne ligne.
function pointOrder(a, b) {
  const pa = state.points[a];
  const pb = state.points[b];
  const rank = (p) => (p.type === 'Aerodrome' ? 0 : 1);           // le terrain en tête de son bloc
  if (rank(pa) !== rank(pb)) return rank(pa) - rank(pb);
  if (!pa.name !== !pb.name) return pa.name ? -1 : 1;              // lignes sans nom à la fin
  return (pa.name || '').localeCompare(pb.name || '', 'en', { numeric: true, sensitivity: 'base' }) || a - b;
}
function pointGroupKey(p, ads) {
  if (p.type === 'Aerodrome' && p.name && ads.includes(p.name)) return `ad:${p.name}`;
  if (p.type === 'CTR point' && ads.includes(p.airfield)) return `ad:${p.airfield}`;
  if (p.type === 'Waypoint') return 'tp';
  return 'other';
}
function pointGroups() {
  const ads = aerodromeNames();
  const groups = new Map([...ads.map((a) => [`ad:${a}`, []]), ['tp', []], ['other', []]]);
  state.points.forEach((p, i) => groups.get(pointGroupKey(p, ads)).push(i));
  return [...groups].map(([key, idx]) => ({ key, indexes: idx.sort(pointOrder) }));
}
function refreshPointGroupFilter() {
  const sel = $('#ptGroup');
  const cur = sel.value;
  const keys = ['', ...aerodromeNames().map((a) => `ad:${a}`), 'tp', 'other'];
  sel.replaceChildren(opt('', 'All groups'), ...aerodromeNames().map((a) => opt(`ad:${a}`, a)), opt('tp', 'Waypoints'), opt('other', 'To sort'));
  sel.value = keys.includes(cur) ? cur : '';
}

function renderPoints(focusKey) {
  const q = $('#q').value.trim().toLowerCase();
  const type = $('#typeFilter').value;
  const only = $('#ptGroup').value;
  const ads = aerodromeNames();
  const matches = (p) => (!type || p.type === type)
    && (!q || [p.name, p.airfield, p.remark].some((v) => (v || '').toLowerCase().includes(q)));
  const blocks = [];
  for (const { key, indexes } of pointGroups()) {
    if (only && key !== only) continue;
    const shown = indexes.filter((i) => matches(state.points[i]));
    // Bloc vide : affiché seulement sans recherche (pour pouvoir y ajouter un point), sauf « To sort »
    if (!shown.length && (q || type || key === 'other')) continue;
    const ad = key.startsWith('ad:') ? key.slice(3) : '';
    const ctrCount = ad ? indexes.filter((i) => state.points[i].type === 'CTR point').length : indexes.length;
    const label = ad ? [ad, state.aerodromes[ad]].filter(Boolean).join(' — ') : (key === 'tp' ? 'Waypoints' : 'To sort: no aerodrome or no type yet');
    const countText = ad ? `${ctrCount} CTR point${ctrCount > 1 ? 's' : ''}` : `${ctrCount} point${ctrCount > 1 ? 's' : ''}`;
    const title = el('div', { className: 'group-title' }, el('span', { className: 'ad', textContent: label }), el('span', { className: 'count', textContent: countText }));
    if (key !== 'other') {
      const add = el('button', { type: 'button', className: 'ghost small', textContent: ad ? '+ Add CTR point' : '+ Add waypoint', ariaLabel: ad ? `Add a CTR point for ${ad}` : 'Add a waypoint' });
      add.addEventListener('click', () => addPoint(ad ? { type: 'CTR point', airfield: ad } : { type: 'Waypoint' }));
      title.append(add);
    }
    const head = el('tr', { className: 'group-head' }, el('th', { colSpan: 8, scope: 'rowgroup' }, title));
    const rows = shown.map((i) => pointRow(i, ads));
    if (!rows.length) rows.push(el('tr', { className: 'empty' }, el('td', { colSpan: 8, className: 'hint', textContent: ad ? 'No CTR point yet.' : 'No point yet.' })));
    blocks.push(el('tbody', { className: 'group' }, head, ...rows));
  }
  $('#pointsTable').replaceChildren($('#pointsTable thead'), ...blocks);
  if (focusKey !== undefined) {
    const tr = $(`#pointsTable tr[data-k="${focusKey}"]`);
    tr?.scrollIntoView({ block: 'center' });
    tr?.classList.add('flash');
    return tr;
  }
  return null;
}

function addPoint(preset) {
  $('#q').value = '';
  $('#typeFilter').value = '';
  const p = { name: '', type: 'Waypoint', airfield: '', lat: '', lon: '', var: '', remark: '', ...preset, _k: state.nextKey++ };
  state.points.push(p);
  const group = pointGroupKey(p, aerodromeNames());
  if ($('#ptGroup').value && $('#ptGroup').value !== group) $('#ptGroup').value = group;
  render();
  renderPoints(p._k)?.querySelector('input')?.focus();
}

// Type ou aérodrome changé : la ligne change de bloc (le filtre de groupe suit)
function movePoint(p) {
  const group = pointGroupKey(p, aerodromeNames());
  if ($('#ptGroup').value && $('#ptGroup').value !== group) $('#ptGroup').value = group;
  renderPoints(p._k)?.querySelector('select')?.focus();
}

// Nom modifié : la ligne reprend sa place dans le tri quand on la quitte, sans redessiner
function placePointRow(tr) {
  const body = tr.parentElement;
  if (!body) return;
  const rows = $$('tr[data-i]', body);
  const sorted = rows.map((x) => Number(x.dataset.i)).sort(pointOrder);
  const next = sorted[sorted.indexOf(Number(tr.dataset.i)) + 1];
  const nextRow = next === undefined ? null : rows.find((x) => Number(x.dataset.i) === next);
  if (tr.nextElementSibling === nextRow) return;
  body.insertBefore(tr, nextRow);
  tr.classList.remove('flash');
  void tr.offsetWidth;
  tr.classList.add('flash');
}

function pointRow(i, ads) {
  const p = state.points[i];
  const base = `points.${i}`;
  const name = field(`${base}.name`, el('input', { value: p.name ?? '', maxLength: 40, ariaLabel: 'Name' }));
  let before = p.name;
  name.addEventListener('focus', () => { before = p.name; });
  name.addEventListener('input', () => { p.name = name.value; touched(); });
  name.addEventListener('change', () => {
    rename(before, name.value.trim());
    p.name = name.value.trim();
    before = p.name;
    refreshAdFilter();
    refreshPointGroupFilter();
    renderProcs();
    touched();
    if (p.type === 'Aerodrome') renderPoints(p._k);   // un terrain renommé change le titre de son bloc
  });

  const typeSel = field(`${base}.type`, el('select', { ariaLabel: 'Type' }, opt('', 'Choose…'), ...state.types.map((t) => opt(t))));
  typeSel.value = p.type ?? '';
  typeSel.addEventListener('change', () => {
    p.type = typeSel.value;
    if (p.type !== 'CTR point') p.airfield = '';
    render();
    refreshPointGroupFilter();
    movePoint(p);
  });

  const adSel = field(`${base}.airfield`, el('select', { ariaLabel: 'Airfield', disabled: p.type !== 'CTR point' }, opt('', '—'), ...ads.map((a) => opt(a))));
  adSel.value = p.airfield ?? '';
  adSel.addEventListener('change', () => { p.airfield = adSel.value; renderProcs(); touched(); movePoint(p); });

  const lat = field(`${base}.lat`, el('input', { value: p.lat ?? '', inputMode: 'decimal', ariaLabel: 'Latitude', placeholder: 'e.g. 42.3581' }));
  const lon = field(`${base}.lat`, el('input', { value: p.lon ?? '', inputMode: 'decimal', ariaLabel: 'Longitude', placeholder: 'e.g. -3.6203' }));
  lat.addEventListener('input', () => {
    const dms = /[NS]/i.test(lat.value) ? parseDms(lat.value) : null;
    if (dms) { [p.lat, p.lon] = dms; lat.value = dms[0]; lon.value = dms[1]; } else { p.lat = lat.value.replace(',', '.'); }
    touched();
  });
  lon.addEventListener('input', () => { p.lon = lon.value.replace(',', '.'); touched(); });

  const v = field(`${base}.var`, el('input', { value: p.var ?? '', inputMode: 'decimal', ariaLabel: 'Variation', placeholder: 'auto' }));
  v.addEventListener('input', () => { p.var = v.value.replace(',', '.'); touched(); });
  const remark = field(`${base}.remark`, el('input', { value: p.remark ?? '', maxLength: 80, ariaLabel: 'Remark' }));
  remark.addEventListener('input', () => { p.remark = remark.value; touched(); });

  const del = el('button', { type: 'button', className: 'icon danger', textContent: '×', ariaLabel: `Delete ${p.name}` });
  del.addEventListener('click', async () => {
    const used = p.name ? usages(p.name) : [];
    if (used.length) { NavModal.alert(`${p.name} is used by:\n\n- ${used.join('\n- ')}\n\nRemove it there first.`, { title: 'Waypoint in use' }); return; }
    if (!(await NavModal.confirm(`Delete ${p.name || 'this waypoint'}?`, { title: 'Delete waypoint', ok: 'Delete', danger: true }))) return;
    state.points.splice(i, 1);
    remapErrors('points', i);
    render();
    refreshPointGroupFilter();
  });

  const orig = state.original.points.find((o) => o.name === p.name);
  const tr = el('tr', { className: !orig ? 'new' : (JSON.stringify(normPoint(orig)) !== JSON.stringify(normPoint(p)) ? 'changed' : '') });
  tr.dataset.k = p._k;
  tr.dataset.i = i;
  if (p.type === 'Aerodrome') tr.classList.add('ad-row');
  for (const c of [name, typeSel, adSel, lat, lon, v, remark, del]) tr.append(el('td', {}, c));
  tr.addEventListener('focusout', (e) => { if (!tr.contains(e.relatedTarget)) placePointRow(tr); });
  return tr;
}

// Procédures groupées par aérodrome (ordre alphabétique), triées par nom puis
// usage. Seul l'affichage est trié : state.procedures garde son ordre, donc les
// erreurs du serveur (« procedures.5.name ») restent sur la bonne ligne.
const USE_ORDER = { BOTH: 0, ENTRY: 1, EXIT: 2 };
function procOrder(a, b) {
  const ra = state.procedures[a];
  const rb = state.procedures[b];
  if (!ra.name !== !rb.name) return ra.name ? -1 : 1;           // nouvelles lignes sans nom à la fin
  return (ra.name || '').localeCompare(rb.name || '', 'en', { numeric: true, sensitivity: 'base' })
    || (USE_ORDER[ra.use] ?? 9) - (USE_ORDER[rb.use] ?? 9)
    || a - b;
}

function procGroups(filter) {
  const ads = aerodromeNames();
  const groups = new Map(ads.map((a) => [a, []]));
  state.procedures.forEach((r, j) => {
    const key = ads.includes(r.airfield) ? r.airfield : '';
    if (!groups.has(key)) groups.set(key, []);
    groups.get(key).push(j);
  });
  // Procédure sans aérodrome connu : bloc à part, en dernier
  const list = [...groups].filter(([ad, idx]) => ad !== '' || idx.length);
  return list
    .filter(([ad]) => !filter || ad === filter)
    .map(([ad, idx]) => ({ airfield: ad, indexes: idx.sort(procOrder) }));
}

function renderProcs(focusKey) {
  const filter = $('#adFilter').value;
  const ads = aerodromeNames();
  const ctr = state.points.filter((p) => p.type === 'CTR point' && p.name);
  const blocks = procGroups(filter).map(({ airfield, indexes }) => {
    const label = airfield
      ? [airfield, state.aerodromes[airfield]].filter(Boolean).join(' — ')
      : 'No aerodrome';
    const add = el('button', { type: 'button', className: 'ghost small', textContent: '+ Add procedure', ariaLabel: `Add a procedure for ${airfield || 'no aerodrome'}` });
    add.addEventListener('click', () => addProcedure(airfield));
    const count = el('span', { className: 'count', textContent: `${indexes.length} procedure${indexes.length > 1 ? 's' : ''}` });
    const head = el('tr', { className: 'group-head' }, el('th', { colSpan: 7, scope: 'rowgroup' },
      el('div', { className: 'group-title' }, el('span', { className: 'ad', textContent: label }), count, add)));
    const rows = indexes.map((j) => procRow(j, ads, ctr));
    if (!rows.length) rows.push(el('tr', { className: 'empty' }, el('td', { colSpan: 10, className: 'hint', textContent: 'No procedure yet.' })));
    return el('tbody', { className: 'group' }, head, ...rows);
  });
  $('#procsTable').replaceChildren($('#procsTable thead'), ...blocks);
  if (focusKey !== undefined) {
    const tr = $(`#procsTable tr[data-k="${focusKey}"]`);
    tr?.scrollIntoView({ block: 'center' });
    tr?.classList.add('flash');
    return tr;
  }
  return null;
}

function addProcedure(airfield) {
  const r = { airfield, name: '', points: [], use: 'BOTH', _k: state.nextKey++ };
  state.procedures.push(r);
  render();
  renderProcs(r._k)?.querySelector('input')?.focus();
}

function procRow(j, ads, ctr) {
  const r = state.procedures[j];
  const base = `procedures.${j}`;
  const adSel = field(`${base}.airfield`, el('select', { ariaLabel: 'Aerodrome' }, opt('', 'Choose…'), ...ads.map((a) => opt(a))));
  adSel.value = r.airfield ?? '';
  // Nouvel aérodrome : la ligne passe dans son bloc (et le filtre suit, sinon elle disparaîtrait)
  adSel.addEventListener('change', () => {
    r.airfield = adSel.value;
    const filter = $('#adFilter');
    if (filter.value && filter.value !== r.airfield) filter.value = aerodromeNames().includes(r.airfield) ? r.airfield : '';
    touched();
    renderProcs(r._k)?.querySelector('select')?.focus();
  });
  const name = field(`${base}.name`, el('input', { value: r.name ?? '', maxLength: 12, ariaLabel: 'Procedure name', placeholder: 'N' }));
  name.addEventListener('input', () => { r.name = name.value.trim(); touched(); });

  // Points CTR : ceux de l'aérodrome d'abord
  const own = ctr.filter((p) => p.airfield === r.airfield).map((p) => p.name).sort();
  const others = ctr.filter((p) => p.airfield !== r.airfield).map((p) => p.name).sort();
  const pointSel = (n) => {
    const s = field(`${base}.points.${n}`, el('select', { ariaLabel: `Point ${n + 1}` }, opt('', n === 0 ? 'Choose…' : '—'),
      el('optgroup', { label: r.airfield || 'This aerodrome' }, ...own.map((p) => opt(p))),
      el('optgroup', { label: 'Other aerodromes' }, ...others.map((p) => opt(p)))));
    s.value = r.points[n] ?? '';
    s.addEventListener('change', () => { r.points[n] = s.value; r.points = r.points.slice(0, 3); touched(); });
    return s;
  };
  // Altitudes de la carte VAC (facultatives) : pré-remplies sur les navs des élèves ; seules celles de l'usage choisi comptent
  const altInput = (f, label) => {
    const i = field(`${base}.${f}`, el('input', { type: 'number', min: 500, max: 15000, step: 100, value: r[f] ?? '', ariaLabel: `${label} (ft)`, placeholder: 'ft', className: 'alt-ft' }));
    i.addEventListener('input', () => { r[f] = i.value.trim(); touched(); });
    return i;
  };
  const exitAlt = altInput('exitAlt', 'Exit altitude');
  const entryAlt = altInput('entryAlt', 'Entry altitude');
  const finalAlt = altInput('finalAlt', 'Final leg altitude');
  const useAlts = () => { exitAlt.disabled = use.value === 'ENTRY'; entryAlt.disabled = finalAlt.disabled = use.value === 'EXIT'; };
  const use = field(`${base}.use`, el('select', { ariaLabel: 'Use' }, ...state.uses.map((u) => opt(u))));
  use.value = r.use ?? 'BOTH';
  use.addEventListener('change', () => { r.use = use.value; useAlts(); touched(); });
  useAlts();
  const del = el('button', { type: 'button', className: 'icon danger', textContent: '×', ariaLabel: `Delete ${r.airfield} ${r.name}` });
  del.addEventListener('click', async () => {
    if (!(await NavModal.confirm(`Delete procedure ${r.airfield} ${r.name || '(no name)'} (${r.use})?`, { title: 'Delete procedure', ok: 'Delete', danger: true }))) return;
    state.procedures.splice(j, 1);
    remapErrors('procedures', j);
    render();
  });
  const orig = state.original.procedures.find((o) => o.airfield === r.airfield && o.name === r.name && o.use === r.use);
  const tr = el('tr', { className: !orig ? 'new' : (JSON.stringify(normProc(orig)) !== JSON.stringify(normProc(r)) ? 'changed' : '') });
  tr.dataset.k = r._k;
  tr.dataset.j = j;
  for (const c of [adSel, name, pointSel(0), pointSel(1), pointSel(2), use, exitAlt, entryAlt, finalAlt, del]) tr.append(el('td', {}, c));
  // Nom ou usage modifié : la ligne reprend sa place dans le tri quand on la quitte
  // (déplacée telle quelle, sans redessiner, pour ne pas perdre le champ cliqué ailleurs)
  tr.addEventListener('focusout', (e) => { if (!tr.contains(e.relatedTarget)) placeRow(tr); });
  return tr;
}

function placeRow(tr) {
  const body = tr.parentElement;
  if (!body) return;
  const rows = $$('tr[data-j]', body);
  const sorted = rows.map((x) => Number(x.dataset.j)).sort(procOrder);
  const next = sorted[sorted.indexOf(Number(tr.dataset.j)) + 1];
  const nextRow = next === undefined ? null : rows.find((x) => Number(x.dataset.j) === next);
  if (tr.nextElementSibling === nextRow) return;                     // déjà à sa place
  body.insertBefore(tr, nextRow);
  tr.classList.remove('flash');
  void tr.offsetWidth;                                                 // relance l'animation
  tr.classList.add('flash');
}

// Après une suppression, les erreurs des lignes suivantes remontent d'un rang
function remapErrors(kind, removed) {
  const out = {};
  for (const [k, v] of Object.entries(state.errors)) {
    const m = new RegExp(`^${kind}\\.(\\d+)(\\..*)$`).exec(k);
    if (!m) { out[k] = v; continue; }
    const i = Number(m[1]);
    if (i === removed) continue;
    out[`${kind}.${i > removed ? i - 1 : i}${m[2]}`] = v;
  }
  state.errors = out;
}

function renderMessages() {
  const items = [];
  const errorCount = Object.keys(state.errors).length;
  if (errorCount) {
    items.push(el('li', { textContent: `${errorCount} error${errorCount > 1 ? 's' : ''} to fix (red fields; hover for details). Nothing was published.` }));
    for (const [k, v] of Object.entries(state.errors).slice(0, 12)) items.push(el('li', { textContent: `${describe(k)}: ${v}` }));
  }
  for (const w of state.warnings) items.push(el('li', { className: 'warn', textContent: w }));
  if (!items.length) items.push(el('li', { className: 'ok', textContent: 'All waypoints and procedures are valid.' }));
  $('#messages').replaceChildren(...items);
}
function describe(key) {
  const [kind, i] = key.split('.');
  if (kind === 'points') return `Waypoint ${state.points[i]?.name || '#' + (Number(i) + 1)}`;
  if (kind === 'procedures') { const r = state.procedures[i]; return r ? `Procedure ${r.airfield} ${r.name}` : 'Procedure'; }
  return 'Data';
}

// ----- Actions -----
$$('.tabs button').forEach((b) => b.addEventListener('click', () => {
  state.tab = b.dataset.tab;
  $$('.tabs button').forEach((x) => x.setAttribute('aria-selected', String(x === b)));
  $$('section[id^="tab-"]').forEach((s) => { s.hidden = s.id !== `tab-${state.tab}`; });
  $('#checks').hidden = !['points', 'procedures'].includes(state.tab);
  if (state.tab === 'activity') loadActivity();
  if (state.tab === 'students') loadStudents();
  if (state.tab === 'messages') loadMessages();
  if (state.tab === 'sopReview') loadSopReview();          // admin-sop.js
  if (state.tab === 'sopProgress') loadSopProgress();
  if (state.tab === 'sopActivity') loadSopActivity();      // admin-sop.js
}));

// ----- Messages : waypoints / villes manquants suggérés par les élèves -----
async function loadMessages() {
  const res = await api('messages');
  if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
  if (!res.ok) return;
  showMessages(await res.json());
}

function showMessages(data) {
  state.messages = data.messages;
  $('#countMessages').hidden = !data.new;
  $('#countMessages').textContent = data.new || '';
  const filter = $('#msgFilter').value;
  const cell = (text) => el('td', { textContent: text || '—' });
  const rows = data.messages.filter((m) => !filter || m.status === filter).map((m) => {
    const done = m.status === 'done';
    const toggle = el('button', { type: 'button', className: done ? 'ghost small' : 'primary small', textContent: done ? 'Reopen' : 'Mark as done' });
    toggle.addEventListener('click', () => messageAction('messageStatus', { id: m.id, status: done ? 'new' : 'done' }));
    const del = el('button', { type: 'button', className: 'icon', textContent: '×', title: 'Delete this message' });
    del.setAttribute('aria-label', 'Delete this message');
    // Bug signalé (« Found a bug? ») : sujet en rouge, écran de la page dans « Near / where », message sur plusieurs lignes
    const bug = m.kind === 'bug';
    del.addEventListener('click', async () => {
      const what = bug ? 'this bug report' : `the suggestion "${m.place}"`;
      if (await NavModal.confirm(`Delete ${what}?`, { title: 'Delete message', ok: 'Delete', danger: true })) messageAction('messageDelete', { id: m.id });
    });
    const place = el('td', {}, el('strong', { className: bug ? 'msg-bug' : '', textContent: m.place }));   // « Bug report » ou « SOP mismatch »
    const note = cell(m.note);
    if (bug) note.className = 'msg-text';
    if (bug && (m.details || m.flight)) note.append(messageDetails(m));
    return el('tr', { className: done ? 'done' : '' }, cell(when(m.t)), cell(m.who), place, cell(m.near), note, el('td', { className: 'actions' }, toggle, del));
  });
  $('#msgTable tbody').replaceChildren(...(rows.length ? rows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 6, className: 'hint', textContent: filter === 'new' ? 'No new message.' : 'No message.' }))]));
}

// Signalement : détails techniques envoyés par la page, et vol en cours de l'élève s'il l'a joint
const DETAIL_LABELS = { version: 'Version', look: 'Look', theme: 'Theme', browser: 'Browser', screen: 'Screen', alerts: 'Alerts', errors: 'Page errors' };
function messageDetails(m) {
  const box = el('details', { className: 'msg-details' }, el('summary', { textContent: m.flight ? 'Details and flight' : 'Details' }));
  const dl = el('dl');
  for (const [k, label] of Object.entries(DETAIL_LABELS)) if (m.details?.[k]) dl.append(el('dt', { textContent: label }), el('dd', { textContent: m.details[k] }));
  box.append(dl);
  if (m.flight) {
    const f = m.flight.form?.flight || {};
    const t = m.flight.form?.outbound?.trip || {};
    box.append(el('p', { className: 'hint', textContent: `Flight: ${[f.date, f.registration, t.departure && t.arrival ? `${t.departure} → ${t.arrival}` : ''].filter(Boolean).join(' · ') || 'no date, aircraft or route yet'}` }));
    const open = el('button', { type: 'button', className: 'ghost small', textContent: 'Open in Navlog Maker' });
    open.addEventListener('click', async () => {
      // même site que la page élève : le vol devient le vol en cours de ce navigateur
      if (!(await NavModal.confirm("The flight in progress in this browser (if any) will be replaced by this student's flight. Your saved flights in My flights do not change.", { title: "Open the student's flight?", ok: 'Open it' }))) return;
      try {
        localStorage.setItem('navlog-draft', JSON.stringify({ form: m.flight.form, legValues: m.flight.legValues || {}, flightId: '', savedAt: Date.now() }));
        sessionStorage.setItem('navlog-flight-msg', `Flight attached by student ${m.who} to a report of ${when(m.t)}.`);
      } catch (e) { NavModal.alert('This browser does not allow storage: the flight cannot be opened.'); return; }
      window.open(new URL('../', location.href), '_blank');   // sans noopener : l'onglet reçoit la note (sessionStorage), même site
    });
    box.append(open);
  }
  return box;
}

async function messageAction(action, body) {
  const res = await api(action, body);
  if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
  if (!res.ok) { NavModal.alert(`Server error (${res.status}).`); return; }
  showMessages(await res.json());
}
$('#msgFilter').addEventListener('change', () => state.messages && showMessages({ messages: state.messages, new: state.messages.filter((m) => m.status === 'new').length }));
$('#msgRefresh').addEventListener('click', loadMessages);

// ----- Élèves : mot de passe personnel -> numéro d'élève sur la page -----
async function loadStudents() {
  const res = await api('students');
  if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
  if (!res.ok) { stError(`Server error (${res.status}).`); return; }
  renderStudents((await res.json()).students);
}

function stError(message) {
  $('#stError').hidden = !message;
  $('#stError').textContent = message || '';
}

const dayOf = (iso) => (iso ? new Date(iso).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');
// Accès offert ici (s.free) : les deux, Navlog Maker seul, SOP Trainer seul ; absent pour un compte payant
const FREE_LABEL = { both: 'Navlog Maker + SOP Trainer', navlog: 'Navlog Maker only', sop: 'SOP Trainer only' };
const freeNavlogOf = (s) => s.free === 'both' || s.free === 'navlog';
const freeSopOf = (s) => s.free === 'both' || s.free === 'sop';
// Durée de l'accès offert (mois à partir d'aujourd'hui ; 0 = sans fin)
const MONTHS = [['0', 'No end date'], ['1', '1 month'], ['2', '2 months'], ['3', '3 months'], ['6', '6 months'], ['12', '12 months']];

// Navlog Maker : offert, ou abonnement PayPal (mensuel / 6 mois, essai) et son état
function planOf(s) {
  if (freeNavlogOf(s)) return s.freeUntil ? `Offered until ${dayOf(s.freeUntil)}` : 'Offered';
  if (!s.paid) return s.freeUntil ? `Offer ended ${dayOf(s.freeUntil)}` : 'No subscription';
  const d = dayOf;
  const name = `${s.paid.plan === 'sixMonths' ? '6 months' : 'Monthly'} (${s.paid.provider === 'stripe' ? 'Stripe' : 'PayPal'})`;
  const trial = s.paid.trialEnds && new Date(s.paid.trialEnds) > new Date();
  if (trial && s.paid.status === 'active') return `${name} · free trial until ${d(s.paid.trialEnds)}`;
  if (trial && s.paid.status === 'cancelled') return `${name} · trial cancelled, access until ${d(s.paid.paidUntil)}`;
  return {
    active: `${name} · renews ${d(s.paid.nextBilling)}`,
    pending: `${name} · payment not completed`,
    cancelled: `${name} · cancelled, access until ${d(s.paid.paidUntil)}`,
    suspended: `${name} · suspended (payment refused)`,
    expired: `${name} · ended`,
  }[s.paid.status] || `${name} · ${s.paid.status}`;
}

// SOP Trainer : inclus (illimité, abonnement en cours) ou acheté (paiement unique, à vie), code Navlog utilisé
function sopOf(s) {
  const bought = s.sop && s.sop.status === 'paid';
  const code = s.codeUsed ? ` · Navlog code used ${dayOf(s.codeUsed)}` : bought ? ' · Navlog code not used' : '';
  if (bought) return `Bought ${dayOf(s.sop.paidAt)}${s.sop.by === 'admin' ? ' (given by you)' : s.sop.by === 'stripe' ? ' (Stripe)' : ' (PayPal)'}${code}`;
  if (freeSopOf(s)) return s.freeUntil ? `Offered until ${dayOf(s.freeUntil)}` : 'Offered';
  if (s.paid && s.paid.paidUntil && new Date(s.paid.paidUntil) > new Date()) return 'Included in the subscription';
  return {
    pending: 'Payment not completed',
    cancelled: 'Payment cancelled',
    mismatch: 'Wrong amount paid: check Stripe or PayPal',
    revoked: 'Access removed',
  }[s.sop?.status] || '—';
}

function renderStudents(list) {
  state.students = list;
  $('#countStudents').textContent = list.length || '';
  // Numéros proposés : la promotion 26200–26299, plus ceux qui ont déjà un mot de passe
  const numbers = new Set(list.map((s) => s.student));
  for (let n = 26200; n <= 26299; n++) numbers.add(String(n));
  $('#stNumbers').replaceChildren(...[...numbers].sort().map((n) => opt(n, list.some((s) => s.student === n) ? 'has a password' : '')));
  const cell = (text) => el('td', { textContent: text ?? '' });
  const rows = list.map((s) => {
    const change = el('button', { type: 'button', className: 'ghost small', textContent: 'New password' });
    change.addEventListener('click', () => {
      $('#stNumber').value = s.student;
      $('#stPassword').value = '';
      $('#stPassword').focus();
    });
    const paying = s.paid && ['active', 'pending', 'suspended'].includes(s.paid.status);
    const del = el('button', { type: 'button', className: 'icon', textContent: '×', title: `Delete the account of ${s.student}` });
    del.setAttribute('aria-label', `Delete the account of ${s.student}`);
    del.addEventListener('click', async () => {
      const sub = paying ? ' Their subscription is cancelled too: no more payments.' : '';
      if (!(await NavModal.confirm(`They will no longer be able to sign in, and their saved flights are deleted.${sub}`,
        { title: `Delete student ${s.student}?`, ok: 'Delete account', danger: true }))) return;
      const res = await api('studentDelete', { student: s.student });
      if (!res.ok) { stError(`Server error (${res.status}).`); return; }
      renderStudents((await res.json()).students);
    });
    const actions = [change];
    // SOP Trainer à la main : donné (paiement reçu autrement) ou retiré (après un remboursement fait chez PayPal)
    if (!freeSopOf(s)) {
      const has = s.sop && s.sop.status === 'paid';
      const sopBtn = el('button', { type: 'button', className: 'ghost small', textContent: has ? 'Remove SOP' : 'Give SOP' });
      sopBtn.addEventListener('click', async () => {
        if (!(await NavModal.confirm(has
          ? 'They lose their lifetime access to SOP Trainer, and their Navlog Maker code stops working. Refund them first from your Stripe or PayPal account if needed.'
          : 'They get lifetime access to SOP Trainer, and a code for half price on their first month of Navlog Maker.',
        { title: has ? `Remove SOP Trainer from ${s.student}?` : `Give SOP Trainer to ${s.student}?`, ok: has ? 'Remove access' : 'Give access', danger: has }))) return;
        const res = await api(has ? 'sopRevoke' : 'sopGrant', { student: s.student });
        if (!res.ok) { stError(res.status === 422 ? (await res.json()).message : `Server error (${res.status}).`); return; }
        renderStudents((await res.json()).students);
      });
      actions.push(sopBtn);
    }
    if (!s.free) {                                         // compte payant (un compte offert change d'accès dans sa colonne)
      const free = el('button', { type: 'button', className: 'ghost small', textContent: 'Make unlimited' });
      free.addEventListener('click', async () => {
        const sub = paying ? ' Their subscription is cancelled: no more payments.' : '';
        if (!(await NavModal.confirm(`They keep their password and get free access with no end date.${sub}`,
          { title: `Give student ${s.student} unlimited access?`, ok: 'Make unlimited' }))) return;
        const res = await api('studentUnlimited', { student: s.student });
        if (!res.ok) { stError(`Server error (${res.status}).`); return; }
        renderStudents((await res.json()).students);
      });
      actions.push(free);
    }
    // Accès offert pour un temps (élève qui paie en espèces) : fin dans N mois à partir d'aujourd'hui, ou sans fin
    if (s.free || s.freeUntil) {
      const end = el('button', { type: 'button', className: 'ghost small', textContent: 'End date' });
      end.addEventListener('click', async () => {
        const pick = el('select', { className: 'st-months' }, ...MONTHS.map(([v, label]) => opt(v, label)));
        pick.value = '1';
        const ok = await NavModal.open({
          title: `End date of ${s.student}'s free access`,
          text: `${s.freeUntil ? `Now: ${new Date(s.freeUntil) > new Date() ? 'until' : 'ended'} ${dayOf(s.freeUntil)}. ` : 'Now: no end date. '}Counted from today. After that date, they can no longer sign in, like an ended subscription: they can subscribe with PayPal.`,
          content: el('label', {}, 'Access ends after', pick),
          actions: [{ label: 'Cancel', value: false }, { label: 'Save', value: true, kind: 'primary' }],
        });
        if (!ok) return;
        const res = await api('studentUntil', { student: s.student, months: Number(pick.value) });
        if (!res.ok) { stError(res.status === 422 ? (await res.json()).message : `Server error (${res.status}).`); return; }
        renderStudents((await res.json()).students);
      });
      actions.push(end);
    }
    // Compte suspect : pop-up qui demande le vrai numéro d'élève, accès coupé après le délai
    const ask = el('button', { type: 'button', className: 'ghost small', textContent: s.codeCheck ? 'Cancel code request' : 'Ask real code' });
    ask.addEventListener('click', async () => {
      let days = 0;
      if (!s.codeCheck) {
        const input = el('input', { type: 'number', min: 7, max: 60, value: 7, className: 'st-days' });
        const label = el('label', {}, 'Days before access is blocked', input);
        const ok = await NavModal.open({
          title: `Ask ${s.student} for their real student code?`,
          text: 'At each visit, a pop-up asks them for their real student code (promo 23 to 27, batch 1 to 6, student 00 to 50: 23100-23150 … 27600-27650). After the deadline, Navlog Maker and SOP Trainer are blocked until they give it. Their account, flights, progress and payment then move to that code.',
          content: label,
          actions: [{ label: 'Cancel', value: false }, { label: 'Ask real code', value: true, kind: 'primary' }],
        });
        days = Math.round(Number(input.value));
        if (!ok) return;
        if (!(days >= 7 && days <= 60)) { stError('Give 7 to 60 days.'); return; }
      }
      const res = await api('codeAsk', { student: s.student, days });
      if (!res.ok) { stError(res.status === 422 ? (await res.json()).message : `Server error (${res.status}).`); return; }
      renderStudents((await res.json()).students);
    });
    actions.push(ask, del);
    // Accès offert : modifiable ici (l'abonnement ou l'achat déjà payés restent)
    let offered = cell('—');
    if (s.free) {
      const pick = el('select', { className: 'st-access', title: `Access offered to ${s.student}` },
        ...Object.entries({ both: 'Both', navlog: 'Navlog only', sop: 'SOP only' }).map(([v, label]) => opt(v, label)));
      pick.value = s.free;
      pick.addEventListener('change', async () => {
        pick.disabled = true;
        const res = await api('studentAccess', { student: s.student, access: pick.value });
        if (!res.ok) { stError(res.status === 422 ? (await res.json()).message : `Server error (${res.status}).`); pick.value = s.free; pick.disabled = false; return; }
        renderStudents((await res.json()).students);
        $('#stDone').prepend(el('li', { className: 'ok', textContent: `Student ${s.student}: ${FREE_LABEL[pick.value]} offered.` }));
      });
      offered = el('td', {}, pick, s.freeUntil ? el('div', { className: 'hint', textContent: `Until ${dayOf(s.freeUntil)}` }) : '',
        s.mustChange ? el('div', { className: 'hint', textContent: 'Password not chosen yet' }) : '');
    } else if (s.freeUntil) {
      offered = cell(`Ended ${dayOf(s.freeUntil)}`);
    }
    const code = s.codeCheck ? `Real code asked · blocked from ${dayOf(s.codeCheck)}`
      : s.codeChanged ? `Was ${s.codeChanged.from} until ${dayOf(s.codeChanged.at)}` : '';
    const who = el('td', {}, s.student, code ? el('div', { className: 'hint', textContent: code }) : '');
    return el('tr', {}, who, offered, cell(planOf(s)), cell(sopOf(s)), cell(s.email || ''), cell(when(s.updated)), cell(s.lastActivity ? when(s.lastActivity) : '—'),
      el('td', { className: 'actions' }, ...actions));
  });
  $('#stTable tbody').replaceChildren(...(rows.length ? rows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 8, className: 'hint', textContent: 'No student account yet.' }))]));
}

// Sauvegarde : ZIP de _app/var téléchargé sur le PC
$('#backupBtn').addEventListener('click', async () => {
  const button = $('#backupBtn');
  const msg = $('#backupMsg');
  button.disabled = true;
  msg.hidden = true;
  try {
    const res = await api('backup');
    if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
    if (!res.ok) throw new Error(`Server error (${res.status})`);
    const name = /filename="([^"]+)"/.exec(res.headers.get('Content-Disposition') || '')?.[1] || 'navlog-backup.zip';
    const link = document.createElement('a');
    link.href = URL.createObjectURL(await res.blob());
    link.download = name;
    document.body.append(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(link.href), 10000);
    msg.textContent = `${name} downloaded. To restore it, upload its content into navlog/_app/var/ with FileZilla.`;
  } catch (err) {
    msg.textContent = err.message;
  } finally {
    msg.hidden = false;
    button.disabled = false;
  }
});

// Mot de passe facile à dicter : sans 0/O, 1/l/I
$('#stGenerate').addEventListener('click', () => {
  const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  const bytes = crypto.getRandomValues(new Uint8Array(8));
  $('#stPassword').value = [...bytes].map((b) => chars[b % chars.length]).join('');
});

$('#studentForm').addEventListener('submit', async (e) => {
  e.preventDefault();
  const student = $('#stNumber').value.trim().toUpperCase();
  const password = $('#stPassword').value.trim();
  stError('');
  if (!/^(\d{3,10}|U\d{5})$/.test(student)) { stError('The student number is 3 to 10 digits (e.g. 26201), or U and 5 digits for university students (e.g. U24010).'); $('#stNumber').focus(); return; }
  if (password.length < 4) { stError('The password needs at least 4 characters.'); $('#stPassword').focus(); return; }
  const replacing = state.students?.some((s) => s.student === student);
  if (replacing && !(await NavModal.confirm('Their current password stops working. They choose their own password at their next sign-in.',
    { title: `Replace the password of ${student}?`, ok: 'Replace' }))) return;
  $('#stSave').disabled = true;
  try {
    const res = await api('studentSave', { student, password, access: $('#stAccess').value, months: Number($('#stMonths').value) });
    if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
    const data = await res.json();
    if (res.status === 422) { stError(data.message); return; }
    if (!res.ok) throw new Error(`Server error (${res.status})`);
    renderStudents(data.students);
    const until = data.students.find((x) => x.student === student)?.freeUntil;
    const where = replacing ? '' : ` Access: ${FREE_LABEL[$('#stAccess').value]}${until ? `, until ${dayOf(until)}` : ''}.`;
    $('#stDone').prepend(el('li', { className: 'ok', textContent: `Saved: student ${student} signs in with student code ${student} and password "${password}". Give it to them now, it cannot be shown again. They choose their own password at their first sign-in.${where}` }));
    $('#stNumber').value = '';
    $('#stPassword').value = '';
  } catch (err) {
    stError(err.message);
  } finally {
    $('#stSave').disabled = false;
  }
});

// ----- Activité : qui utilise le site -----
const ACTION_LABEL = { open: 'Opened the page', nav: 'Downloaded navlogs', wb: 'Downloaded M&B sheets', all: 'Downloaded everything', standard: 'Downloaded standard M&B (1h30)' };
const whatOf = (e) => (e.action === 'open' ? ACTION_LABEL.open : ACTION_LABEL[e.parts || 'all']);
const when = (iso) => new Date(iso).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });

// Compte de l'administrateur (connexions de contrôle) : masqué de l'activité, sauf s'il est choisi dans la liste
const ME = '26201';
try { $('#actHideMe').checked = localStorage.getItem('navlog-admin-hide-me') !== '0'; } catch (e) { /* rien */ }
// Lignes du journal gardées : l'élève choisi, sinon tout le monde (moins mon compte si la case est cochée)
const actShown = (who) => {
  const pick = $('#actWho').value;
  return pick ? who === pick : !($('#actHideMe').checked && who === ME);
};

async function loadActivity() {
  const res = await api('activity', null, `&days=${$('#actDays').value}`);
  if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
  if (!res.ok) { $('#actStats').textContent = `Server error (${res.status}).`; return; }
  state.activity = await res.json();
  const cur = $('#actWho').value;
  const students = state.activity.students.map((s) => s.who).sort();
  $('#actWho').replaceChildren(opt('', 'All students'), ...students.map((w) => opt(w)));
  $('#actWho').value = students.includes(cur) ? cur : '';
  renderActivity();
}

function renderActivity() {
  const events = state.activity.events.filter((e) => actShown(e.who));
  const students = state.activity.students.filter((s) => actShown(s.who));
  const downloads = events.filter((e) => e.action === 'download');
  const stat = (n, label) => el('div', { className: 'stat' }, el('strong', { textContent: n }), el('span', { textContent: label }));
  $('#actStats').replaceChildren(
    stat(students.length, students.length > 1 ? 'students' : 'student'),
    stat(events.filter((e) => e.action === 'open').length, 'page opens'),
    stat(downloads.length, 'PDF downloads'),
  );
  const cell = (text) => el('td', { textContent: text ?? '' });
  const studentRows = students.map((s) => {
    const name = el('button', { type: 'button', className: 'link', textContent: s.who });
    name.addEventListener('click', () => { $('#actWho').value = s.who; renderActivity(); });
    return el('tr', {}, el('td', {}, name), cell(s.opens), cell(s.navlogs), cell(s.wb), cell(when(s.last)), cell(s.lastFlight || '—'));
  });
  $('#actStudents tbody').replaceChildren(...(studentRows.length ? studentRows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 6, className: 'hint', textContent: 'No activity in this period.' }))]));
  const logRows = events.slice(0, 500).map((e) => el('tr', {}, cell(when(e.t)), cell(e.who), cell(whatOf(e)), cell(e.reg || ''), cell(e.flightDate || ''), cell(e.route || '')));
  $('#actLog tbody').replaceChildren(...(logRows.length ? logRows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 6, className: 'hint', textContent: 'Nothing yet.' }))]));
}

$('#actDays').addEventListener('change', loadActivity);
$('#actRefresh').addEventListener('click', loadActivity);
$('#actWho').addEventListener('change', renderActivity);
$('#actHideMe').addEventListener('change', () => {
  try { localStorage.setItem('navlog-admin-hide-me', $('#actHideMe').checked ? '1' : '0'); } catch (e) { /* rien */ }
  if (state.activity) renderActivity();
});
$('#actCsv').addEventListener('click', () => {
  // Valeur saisie par un élève qui commence par = + - @ : Excel la lirait comme une formule, on la garde en texte
  const quote = (v) => `"${String(v ?? '').replace(/^[=+\-@\t\r]/, "'$&").replace(/"/g, '""')}"`;
  const lines = [['When (UTC)', 'Student', 'What', 'Aircraft', 'Flight date', 'Route', 'Student code typed'].map(quote).join(',')];
  for (const e of (state.activity?.events || []).filter((x) => actShown(x.who))) {
    lines.push([e.t, e.who, whatOf(e), e.reg, e.flightDate, e.route, e.studentCode].map(quote).join(','));
  }
  const link = el('a', { href: URL.createObjectURL(new Blob([lines.join('\r\n')], { type: 'text/csv' })), download: `navlog-activity-${new Date().toISOString().slice(0, 10)}.csv` });
  document.body.append(link);
  link.click();
  link.remove();
});
$('#q').addEventListener('input', () => renderPoints());
$('#typeFilter').addEventListener('change', () => renderPoints());
$('#ptGroup').addEventListener('change', () => renderPoints());
$('#adFilter').addEventListener('change', () => renderProcs());

// Nouvel aérodrome : il aura son bloc dès qu'il a un nom
$('#addPoint').addEventListener('click', () => addPoint({ type: 'Aerodrome' }));
$('#discard').addEventListener('click', async () => {
  if (!(await NavModal.confirm('All your unpublished changes will be lost.', { title: 'Discard changes?', ok: 'Discard', danger: true }))) return;
  accept({ ...state.original, aerodromeCodes: state.codes, aerodromes: state.aerodromes, types: state.types, uses: state.uses, errors: {}, warnings: state.warnings, edited: true });
});

$('#publish').addEventListener('click', async () => {
  const button = $('#publish');
  button.disabled = true;
  button.textContent = 'Publishing…';
  try {
    const res = await api('save', { points: strip(state.points).map(normPoint), procedures: strip(state.procedures).map(normProc) });
    const data = await res.json();
    if (res.status === 422) {
      state.errors = data.errors || {};
      state.warnings = data.warnings || [];
      render();
      $('#messages').scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
    if (!res.ok) throw new Error(`Server error (${res.status})`);
    accept(data);
    $('#messages').prepend(el('li', { className: 'ok', textContent: 'Published. Pilots see the new data immediately.' }));
  } catch (err) {
    NavModal.alert(err.message, { title: 'Not published' });
  } finally {
    button.disabled = false;
    button.textContent = 'Publish changes';
  }
});

$$('[data-export]').forEach((b) => b.addEventListener('click', async () => {
  const res = await api('export', null, `&file=${b.dataset.export}`);
  if (!res.ok) { NavModal.alert(`Server error (${res.status}).`); return; }
  const link = el('a', { href: URL.createObjectURL(await res.blob()), download: `${b.dataset.export}.json` });
  document.body.append(link);
  link.click();
  link.remove();
}));

// ----- Démarrage -----
if (DEV) {
  $('#who').textContent = 'local test mode';
  load();
} else {
  firebase.initializeApp(FIREBASE);
  state.auth = firebase.auth();
  state.auth.onAuthStateChanged((user) => {
    if (!user) { showLogin(); return; }
    $('#who').textContent = user.email || '';
    load();
  });
}
