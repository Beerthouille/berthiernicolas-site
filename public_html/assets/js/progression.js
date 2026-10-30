// =====================================================================
// Progression de la formation : source unique pour le site, le dossier
// de partenariat et la page d'admin.
//
// Les chiffres sont stockés dans Firebase (projet qnh-classes, noeud
// /portfolio/progression) et se modifient depuis berthiernicolas.fr/admin/.
// DEFAULTS sert de secours si Firebase ne répond pas (ou n'a encore rien).
// =====================================================================
window.NB_PROGRESSION = (() => {
  const FIREBASE = {
    apiKey: 'AIzaSyBR6GBbG7f_CuM0VhHVGcoubwGQfxl75GY',
    authDomain: 'qnh-classes.firebaseapp.com',
    databaseURL: 'https://qnh-classes-default-rtdb.europe-west1.firebasedatabase.app',
    projectId: 'qnh-classes'
  };
  const PATH = '/portfolio/progression.json';

  const DEFAULTS = {
    examsPassed: 7,
    examsTotal: 13,
    hoursDone: 47,
    hoursTotal: 218,
    start: '2026-03-01',
    end: '2027-05-31',
    updated: '2026-10-17'
  };

  // Chiffres affichés dans les pages (innerHTML) : seulement des nombres et des dates AAAA-MM-JJ,
  // sinon la valeur de secours. Rien de ce qui vient de la base ne peut devenir du HTML.
  function clean(data) {
    const out = { ...DEFAULTS };
    for (const k of ['examsPassed', 'examsTotal', 'hoursDone', 'hoursTotal']) {
      const n = Number(data[k]);
      if (data[k] !== '' && data[k] !== null && Number.isFinite(n) && n >= 0) out[k] = n;
    }
    for (const k of ['start', 'end', 'updated']) {
      if (typeof data[k] === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(data[k])) out[k] = data[k];
    }
    return out;
  }

  async function load() {
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), 4000);
    try {
      const res = await fetch(FIREBASE.databaseURL + PATH, { cache: 'no-store', signal: ctrl.signal });
      if (!res.ok) return { ...DEFAULTS };
      const data = await res.json();
      return data && typeof data === 'object' ? clean(data) : { ...DEFAULTS };
    } catch (e) {
      return { ...DEFAULTS };
    } finally {
      clearTimeout(timer);
    }
  }

  // 'AAAA-MM-JJ' -> Date locale (sans décalage de fuseau)
  const toDate = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };

  return { FIREBASE, PATH, DEFAULTS, load, toDate };
})();
