// =====================================================================
// Admin : SOP Trainer. Relecture du contenu (data/sop) élément par élément
// — « OK » publie, « Fix » garde caché avec une note — et progression des
// élèves. Utilise api(), el(), when(), showLogin(), ME de admin.js.
// =====================================================================
'use strict';

const sop = { topics: [], state: {}, errors: [], progress: null, activity: null };

async function loadSopReview() {
  const res = await api('sopReview');
  if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
  if (!res.ok) { $('#sopMsg').textContent = `Server error (${res.status}).`; return; }
  acceptSop(await res.json());
}
function acceptSop(data) {
  sop.topics = data.topics;
  sop.state = data.state || {};
  sop.errors = data.errors || [];
  const cur = $('#sopTopic').value;
  $('#sopTopic').replaceChildren(opt('', 'All chapters'), ...sop.topics.map((t) => opt(t.id, t.title)));
  $('#sopTopic').value = sop.topics.some((t) => t.id === cur) ? cur : '';
  renderSopReview();
}

/** Tous les éléments à relire, dans l'ordre des chapitres ; en tête, l'en-tête du chapitre (id Content::INTRO + chapitre). */
function sopItems() {
  return sop.topics.flatMap((t) => [
    { kind: 'intro', topic: t, item: { id: `intro:${t.id}`, title: t.title, summary: t.summary, src: '' } },
    ...t.sections.map((s) => ({ kind: 'section', topic: t, item: s })),
    ...t.questions.map((q) => ({ kind: 'question', topic: t, item: q })),
  ]).map((x) => ({ ...x, st: sop.state[x.item.id] || { status: 'todo', note: '' } }));
}

function renderSopReview() {
  const all = sopItems();
  const count = (s) => all.filter((x) => x.st.status === s).length;
  $('#countSopReview').textContent = count('todo') ? `${count('todo')} to review` : '';
  const stat = (n, label) => el('div', { className: 'stat' }, el('strong', { textContent: n }), el('span', { textContent: label }));
  $('#sopStats').replaceChildren(stat(`${count('ok')} / ${all.length}`, 'approved (visible)'), stat(count('todo'), 'to review'), stat(count('fix'), 'to fix'));
  $('#sopErrors').replaceChildren(...sop.errors.map((e) => el('li', { textContent: `Format error: ${e}` })));
  const topic = $('#sopTopic').value;
  const status = $('#sopStatus').value;
  const kind = $('#sopKind').value;
  const q = $('#sopSearch').value.trim().toLowerCase();
  // « Study sections » montre aussi les en-têtes de chapitre (texte d'étude, eux aussi)
  const shown = all.filter((x) => (!topic || x.topic.id === topic) && (!status || x.st.status === status)
    && (!kind || x.kind === kind || (kind === 'section' && x.kind === 'intro'))
    && (!q || JSON.stringify(x.item).toLowerCase().includes(q)));
  sop.shown = shown;
  $('#sopItems').replaceChildren(...(shown.length ? shown.slice(0, 300).map(sopCard)
    : [el('p', { className: 'hint', textContent: status === 'todo' ? 'Nothing left to review here.' : 'Nothing to show.' })]));
  if (shown.length > 300) $('#sopItems').append(el('p', { className: 'hint', textContent: `${shown.length - 300} more: pick a chapter to see them.` }));
}

const sopText = (s) => String(s ?? '').replace(/\*\*(.+?)\*\*/g, '$1');
function sopBody(kind, item) {
  const box = el('div', { className: 'sop-body' });
  if (kind === 'intro') {
    box.append(el('p', {}, el('strong', { textContent: 'Chapter title: ' }), sopText(item.title)),
      el('p', {}, el('strong', { textContent: 'Summary: ' }), sopText(item.summary) || '(none)'),
      el('p', { className: 'hint', textContent: 'Shown on the chapter card and at the top of the chapter. Students see none of this chapter until this is OK.' }));
    return box;
  }
  if (kind === 'section') {
    for (const b of item.blocks) {
      if (b.t === 'p') box.append(el('p', { textContent: sopText(b.text) }));
      else if (b.t === 'ul' || b.t === 'ol') box.append(el(b.t, {}, ...b.items.map((x) => el('li', { textContent: sopText(x) }))));
      else if (b.t === 'note') box.append(el('p', { className: `sop-note${b.warn ? ' warn' : ''}`, textContent: sopText(b.text) }));
      else if (b.t === 'table') box.append(el('table', { className: 'sop-table' }, ...b.rows.map((r, i) => el('tr', {}, ...r.map((c) => el(i ? 'td' : 'th', { textContent: sopText(c) }))))));
      else if (b.t === 'radio') box.append(el('div', { className: 'sop-radio' }, ...b.lines.map((l) => el('p', { textContent: `${l.who === 'P' ? 'Pilot' : l.who === 'A' ? 'AFIS/ATC' : '—'}: ${l.text}` }))));
      else if (b.t === 'map') box.append(el('p', { className: 'hint', textContent: `[Map: ${b.map}${b.layer ? `, ${b.layer}` : ''}: see it on /sop]` }));
      else if (b.t === 'h') box.append(el('p', {}, el('strong', { textContent: sopText(b.text) })));
      else if (b.t === 'facts') box.append(el('table', { className: 'sop-table' }, ...b.items.map((f) => el('tr', {}, el('th', { textContent: sopText(f.label) }), el('td', { textContent: sopText(f.value) })))));
    }
    if (item.check?.length) box.append(el('p', { className: 'hint', textContent: `Quick check: ${item.check.join(', ')}` }));
    return box;
  }
  box.append(el('p', { className: 'sop-prompt', textContent: sopText(item.prompt) }));
  if (item.type === 'choice') box.append(el('ul', { className: 'sop-opts' }, ...item.options.map((o, i) => el('li', { className: item.answer.includes(i) ? 'right' : '', textContent: sopText(o) }))));
  if (item.type === 'order') box.append(el('ol', {}, ...item.items.map((x) => el('li', { textContent: sopText(x) }))));
  if (item.type === 'map') box.append(el('p', { textContent: `Map "${item.map}" · correct place: ${item.answer.join(', ')}` }));
  if (item.type === 'number') box.append(el('p', { textContent: `Answer: ${item.answer}${item.unit ? ` ${item.unit}` : ''}${item.tol ? ` (± ${item.tol})` : ''}` }));
  if (item.type === 'written') {
    box.append(el('p', { className: 'sop-model', textContent: `Model answer: ${item.model}` }),
      el('ul', {}, ...item.checks.map((c) => el('li', { textContent: `${c.label}: ${c.any.join(' / ')}` }))));
  }
  if (item.type === 'gen') box.append(el('p', { className: 'hint', textContent: `Generated each time (${item.gen}) with: ${JSON.stringify(item.data)}` }));
  if (item.explain) box.append(el('p', { className: 'sop-explain', textContent: `Explanation: ${sopText(item.explain)}` }));
  return box;
}

function sopCard(x) {
  const { kind, topic, item, st } = x;
  const note = el('textarea', { rows: 2, placeholder: 'What is wrong? (kept with the item, copied with "Copy the fix notes")', value: st.note || '' });
  note.hidden = st.status !== 'fix' && !st.note;
  const ok = el('button', { type: 'button', className: `small ${st.status === 'ok' ? 'primary' : 'ghost'}`, textContent: st.status === 'ok' ? '✓ OK' : 'OK' });
  const fix = el('button', { type: 'button', className: `small ${st.status === 'fix' ? 'primary' : 'ghost'}`, textContent: 'Fix' });
  const reset = el('button', { type: 'button', className: 'link', textContent: 'Back to review' });
  reset.hidden = st.status === 'todo';
  const card = el('article', { className: `sop-item ${st.status}` },
    el('div', { className: 'sop-head' },
      el('span', { className: `sop-kind ${kind}`, textContent: kind === 'intro' ? 'Chapter' : kind === 'section' ? 'Study' : `Q · ${item.type}` }),
      el('strong', { textContent: kind === 'question' ? item.id : kind === 'intro' ? 'Title and summary' : item.title }),
      el('span', { className: 'hint', textContent: topic.title }),
      st.changed ? el('span', { className: 'sop-changed', textContent: 'Changed since your review' }) : ''),
    item.src ? el('p', { className: 'sop-src', textContent: `Source: ${item.src}` }) : '',
    sopBody(kind, item),
    note,
    el('div', { className: 'row' }, ok, fix, reset));
  const send = async (status) => {
    const res = await api('sopReviewSet', { changes: [{ id: item.id, status, note: note.value }] });
    if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
    if (!res.ok) { NavModal.alert(`Server error (${res.status}).`); return; }
    const data = await res.json();
    sop.state = data.state;
    // La carte reste à sa place jusqu'au prochain filtre : on ne fait que la repeindre
    const fresh = sopCard({ ...x, st: sop.state[item.id] });
    card.replaceWith(fresh);
    renderSopStatsOnly();
  };
  ok.addEventListener('click', () => send('ok'));
  fix.addEventListener('click', () => {
    if (note.hidden || !note.value.trim()) { note.hidden = false; note.focus(); if (!note.value.trim()) return; }
    send('fix');
  });
  note.addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) send('fix'); });
  reset.addEventListener('click', () => send('todo'));
  return card;
}
function renderSopStatsOnly() {
  const all = sopItems();
  const count = (s) => all.filter((x) => x.st.status === s).length;
  $('#countSopReview').textContent = count('todo') ? `${count('todo')} to review` : '';
  const stat = (n, label) => el('div', { className: 'stat' }, el('strong', { textContent: n }), el('span', { textContent: label }));
  $('#sopStats').replaceChildren(stat(`${count('ok')} / ${all.length}`, 'approved (visible)'), stat(count('todo'), 'to review'), stat(count('fix'), 'to fix'));
}

['#sopTopic', '#sopStatus', '#sopKind'].forEach((s) => $(s).addEventListener('change', renderSopReview));
$('#sopSearch').addEventListener('input', renderSopReview);
$('#sopRefresh').addEventListener('click', loadSopReview);
$('#sopApproveShown').addEventListener('click', async () => {
  const list = (sop.shown || []).filter((x) => x.st.status !== 'ok');
  if (!list.length) return;
  if (!(await NavModal.confirm(`${list.length} item(s) will be visible to the students. Only do this if you have read them all.`,
    { title: 'Approve all shown?', ok: 'Approve' }))) return;
  const res = await api('sopReviewSet', { changes: list.map((x) => ({ id: x.item.id, status: 'ok', note: x.st.note || '' })) });
  if (!res.ok) { NavModal.alert(`Server error (${res.status}).`); return; }
  acceptSop(await res.json());
});
$('#sopCopy').addEventListener('click', async () => {
  const fixes = sopItems().filter((x) => x.st.status === 'fix');
  const text = fixes.length
    ? fixes.map((x) => `[${x.item.id}] (${x.topic.title}, ${x.kind === 'intro' ? `chapter title and summary in ${x.topic.file}` : `source: ${x.item.src}`})\n${x.st.note || '(no note)'}`).join('\n\n')
    : 'No item to fix.';
  try {
    await navigator.clipboard.writeText(text);
    $('#sopMsg').textContent = `${fixes.length} fix note(s) copied: paste them into your request for corrections.`;
  } catch (e) {
    NavModal.alert(text);
  }
});

// ----- Progression des élèves -----
async function loadSopProgress() {
  const res = await api('sopProgress');
  if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
  if (!res.ok) { $('#sopProgStats').textContent = `Server error (${res.status}).`; return; }
  sop.progress = await res.json();
  renderSopProgress();
}
function renderSopProgress() {
  const titles = Object.fromEntries(sop.progress.topics.map((t) => [t.id, t.title]));
  const list = sop.progress.students.filter((s) => !($('#sopHideMe').checked && s.student === ME));
  const stat = (n, label) => el('div', { className: 'stat' }, el('strong', { textContent: n }), el('span', { textContent: label }));
  const exams = list.reduce((a, s) => a + s.exams, 0);
  $('#sopProgStats').replaceChildren(stat(list.length, list.length === 1 ? 'student' : 'students'),
    stat(exams, 'exams taken'), stat(list.reduce((a, s) => a + s.passed, 0), 'passed'));
  const cell = (text) => el('td', { textContent: text ?? '—' });
  const rows = [];
  for (const s of list) {
    const name = el('button', { type: 'button', className: 'link', textContent: s.student });
    const detail = el('tr', { className: 'sop-detail', hidden: true }, el('td', { colSpan: 9 },
      el('ul', { className: 'sop-topic-rates' }, ...Object.entries(s.topics).sort((a, b) => a[1].rate - b[1].rate)
        .map(([id, v]) => el('li', {}, el('span', { textContent: titles[id] || id }), el('strong', { textContent: `${v.rate}%` }), el('span', { className: 'hint', textContent: `${v.n} answered` }))))));
    name.addEventListener('click', () => { detail.hidden = !detail.hidden; });
    rows.push(el('tr', {}, el('td', {}, name), cell(`${s.read} / ${s.chapters}`), cell(s.answered), cell(s.accuracy === null ? null : `${s.accuracy}%`),
      cell(s.weakest ? `${titles[s.weakest.topic] || s.weakest.topic} (${s.weakest.rate}%)` : null),
      cell(s.exams ? `${s.exams} (${s.passed} passed)` : '0'), cell(s.best === null ? null : `${s.best}%`), cell(s.last === null ? null : `${s.last}%`),
      cell(s.updated ? when(s.updated) : null)), detail);
  }
  $('#sopProgTable tbody').replaceChildren(...(rows.length ? rows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 9, className: 'hint', textContent: 'No student has used SOP Trainer yet.' }))]));
}
// ----- Activité SOP Trainer : qui l'utilise, quand, pour quoi -----
const sopActShown = (who) => {
  const pick = $('#sopActWho').value;
  return pick ? who === pick : !($('#sopActHideMe').checked && who === ME);
};
async function loadSopActivity() {
  const res = await api('sopActivity', null, `&days=${$('#sopActDays').value}`);
  if (res.status === 403) { showLogin('Session expired: please sign in again.'); return; }
  if (!res.ok) { $('#sopActStats').textContent = `Server error (${res.status}).`; return; }
  sop.activity = await res.json();
  const cur = $('#sopActWho').value;
  const students = sop.activity.students.map((s) => s.who).sort();
  $('#sopActWho').replaceChildren(opt('', 'All students'), ...students.map((w) => opt(w)));
  $('#sopActWho').value = students.includes(cur) ? cur : '';
  renderSopActivity();
}
// Ligne du journal en mots : [quoi, détails]
function sopActText(e) {
  const titles = Object.fromEntries(sop.activity.topics.map((t) => [t.id, t.title]));
  const mins = (m) => `${m} min`;
  switch (e.action) {
    case 'open': return ['Opened SOP Trainer', ''];
    case 'read': return ['Read a chapter', titles[e.topic] || e.topic];
    case 'practice': {
      const span = Math.round((new Date(e.t) - new Date(e.from)) / 60000);
      const topics = e.topics.slice(0, 3).map((t) => titles[t] || t).join(', ') + (e.topics.length > 3 ? '…' : '');
      return [`Practice: ${e.n} question${e.n > 1 ? 's' : ''}, ${e.score}% correct`, [topics, span ? mins(span) : ''].filter(Boolean).join(' · ')];
    }
    case 'exam': return [`Exam: ${e.score}%, ${e.pass ? 'passed' : 'failed'}`, `${e.n} questions · ${mins(e.min)}`];
    case 'buy': return ['Bought SOP Trainer', e.by === 'admin' ? 'given by you' : 'PayPal'];
    default: return [e.action, ''];
  }
}
function renderSopActivity() {
  const events = sop.activity.events.filter((e) => sopActShown(e.who));
  const students = sop.activity.students.filter((s) => sopActShown(s.who));
  const sum = (k) => students.reduce((a, s) => a + s[k], 0);
  const stat = (n, label) => el('div', { className: 'stat' }, el('strong', { textContent: n }), el('span', { textContent: label }));
  $('#sopActStats').replaceChildren(
    stat(students.length, students.length === 1 ? 'student' : 'students'),
    stat(sum('opens'), 'page opens'),
    stat(sum('read'), 'chapters read'),
    stat(sum('answered'), 'practice questions'),
    stat(`${sum('exams')} (${sum('passed')})`, 'exams (passed)'),
    stat(students.filter((s) => s.bought).length, 'purchases'),
  );
  const cell = (text) => el('td', { textContent: text ?? '—' });
  const studentRows = students.map((s) => {
    const name = el('button', { type: 'button', className: 'link', textContent: s.who });
    name.addEventListener('click', () => { $('#sopActWho').value = s.who; renderSopActivity(); });
    return el('tr', {}, el('td', {}, name), cell(s.opens), cell(s.read),
      cell(s.sessions ? `${s.answered} questions in ${s.sessions} session${s.sessions > 1 ? 's' : ''}` : '0'),
      cell(s.accuracy === null ? null : `${s.accuracy}%`),
      cell(s.exams ? `${s.exams} (${s.passed} passed)` : '0'), cell(s.best === null ? null : `${s.best}%`),
      cell(s.bought ? dayOf(s.bought) : null), cell(when(s.last)));
  });
  $('#sopActStudents tbody').replaceChildren(...(studentRows.length ? studentRows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 9, className: 'hint', textContent: 'No activity in this period.' }))]));
  const logRows = events.slice(0, 500).map((e) => {
    const [what, details] = sopActText(e);
    return el('tr', { className: e.action === 'buy' ? 'act-buy' : '' }, cell(when(e.t)), cell(e.who), cell(what), cell(details || ''));
  });
  $('#sopActLog tbody').replaceChildren(...(logRows.length ? logRows
    : [el('tr', { className: 'empty' }, el('td', { colSpan: 4, className: 'hint', textContent: 'Nothing yet.' }))]));
}
$('#sopActDays').addEventListener('change', loadSopActivity);
$('#sopActRefresh').addEventListener('click', loadSopActivity);
$('#sopActWho').addEventListener('change', renderSopActivity);
$('#sopActHideMe').addEventListener('change', () => {
  try { localStorage.setItem('navlog-admin-hide-me', $('#sopActHideMe').checked ? '1' : '0'); } catch (e) { /* rien */ }
  if (sop.activity) renderSopActivity();
});
$('#sopActCsv').addEventListener('click', () => {
  const quote = (v) => `"${String(v ?? '').replace(/^[=+\-@\t\r]/, "'$&").replace(/"/g, '""')}"`;
  const lines = [['When (UTC)', 'Student', 'What', 'Details'].map(quote).join(',')];
  for (const e of (sop.activity?.events || []).filter((x) => sopActShown(x.who))) lines.push([e.t, e.who, ...sopActText(e)].map(quote).join(','));
  const link = el('a', { href: URL.createObjectURL(new Blob([lines.join('\r\n')], { type: 'text/csv' })), download: `sop-activity-${new Date().toISOString().slice(0, 10)}.csv` });
  document.body.append(link);
  link.click();
  link.remove();
});

try {
  const hide = localStorage.getItem('navlog-admin-hide-me') !== '0';
  $('#sopHideMe').checked = hide;
  $('#sopActHideMe').checked = hide;
} catch (e) { /* rien */ }
$('#sopHideMe').addEventListener('change', () => sop.progress && renderSopProgress());
$('#sopProgRefresh').addEventListener('click', loadSopProgress);
