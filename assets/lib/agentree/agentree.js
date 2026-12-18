/* Generated from model.js and connect.js. See README.md and LICENSE. */
(function () {
// The tree file (skills/research-method/tree.md) as linked people, for the viewer: parents, marriages,
// children in birth order, ancestors, and how two people are related. No imports and no DOM, so it runs
// in the page and in Node tests. Extracted from a working family-tree site and made general.

// Ledger entries come in as a map of id -> entry (only those the tree's sources list).
function buildModel(tree, ledger = {}) {
  const people = [], byId = new Map(), byUid = new Map();
  (tree.people || []).forEach((p, i) => {
    const n = { ...p, uid: 'n' + i, order: i, n: p.name, b: p.birth && p.birth.date, d: p.death && p.death.date, src: [] };
    people.push(n);
    byId.set(p.id, n);
    byUid.set(n.uid, n);
  });
  const places = tree.places || {};
  const families = (tree.families || []).map(f => ({
    ...f,
    partners: (f.partners || []).map(id => byId.get(id)).filter(Boolean),
    children: (f.children || []).map(id => byId.get(id)).filter(Boolean),
  }));
  const parentFam = new Map(), partnerFams = new Map();
  for (const f of families) {
    for (const c of f.children) if (!parentFam.has(c)) parentFam.set(c, f);
    for (const p of f.partners) { if (!partnerFams.has(p)) partnerFams.set(p, []); partnerFams.get(p).push(f); }
  }
  const sources = (tree.sources || []).map(s => ({ ...s, entries: (s.ledger || []).map(id => ledger[id] ? { id, ...ledger[id] } : { id }) }));
  for (const s of sources) for (const c of s.cites || []) { const n = byId.get(c.person); if (n) n.src.push({ source: s, event: c.event, date: c.date }); }

  const sexOf = n => n && (n.sex === 'm' || n.sex === 'f') ? n.sex : 'u';
  const yearOf = s => { const m = s && String(s).match(/\d{4}/); return m ? +m[0] : null; };
  // Fathers first, so "the father's line" is the default climb.
  const parentsOf = n => {
    const f = parentFam.get(n);
    return f ? f.partners.slice().sort((a, b) => (sexOf(a) === 'm' ? 0 : 1) - (sexOf(b) === 'm' ? 0 : 1)) : [];
  };
  // Children in birth order: dated ones sorted into the places dated ones hold in the list; undated keep theirs.
  const birthKey = n => {
    const m = /(\d{4})(?:-(\d\d))?(?:-(\d\d))?/.exec(String(n.b || '').replace(/\?/g, '0'));
    return m ? +m[1] * 10000 + +(m[2] || 0) * 100 + +(m[3] || 0) : null;
  };
  const inBirthOrder = kids => {
    const dated = kids.filter(k => birthKey(k) !== null).sort((a, b) => birthKey(a) - birthKey(b));
    let i = 0;
    return kids.map(k => birthKey(k) !== null ? dated[i++] : k);
  };
  // Each of someone's marriages: the spouse and their children, oldest marriage first.
  const famCache = new Map();
  const fams = n => {
    if (famCache.has(n)) return famCache.get(n);
    const fs = (partnerFams.get(n) || []).slice().sort((a, b) => (yearOf(a.marriage && a.marriage.date) ?? 9999) - (yearOf(b.marriage && b.marriage.date) ?? 9999));
    const out = fs.map(f => ({ fam: f, spouse: f.partners.find(p => p !== n) || null, kids: inBirthOrder(f.children) }));
    famCache.set(n, out);
    return out;
  };
  const spousesOf = n => fams(n).map(f => f.spouse).filter(Boolean);
  const unwed = (a, b) => fams(a).some(f => f.spouse === b && f.fam.unmarried);
  const siblingsOf = n => { const f = parentFam.get(n); return f ? f.children.filter(k => k !== n) : []; };

  // Every ancestor with how many generations up; 0 is the person.
  const ancCache = new Map();
  const ancestors = n => {
    if (ancCache.has(n)) return ancCache.get(n);
    const m = new Map([[n, 0]]), q = [n];
    while (q.length) { const c = q.shift(); parentsOf(c).forEach(p => { if (!m.has(p)) { m.set(p, m.get(c) + 1); q.push(p); } }); }
    ancCache.set(n, m);
    return m;
  };
  // Generations from each of two people up to their nearest shared ancestor. Half when only one of a couple is shared.
  const blood = (a, t) => {
    const A = ancestors(a), B = ancestors(t);
    let best = null;
    A.forEach((x, anc) => {
      if (!B.has(anc)) return;
      const y = B.get(anc);
      if (!best || x + y < best.a + best.b) best = { a: x, b: y, n: 1, ancs: [anc] };
      else if (x === best.a && y === best.b) { best.n++; best.ancs.push(anc); }
    });
    if (!best) return null;
    best.half = best.a > 0 && best.b > 0 && best.n < 2;
    return best;
  };

  const shortName = n => n.nick || (String(n.n).match(/“([^”]+)”/) || [])[1] || String(n.n).split(' ')[0];
  const surnameOf = n => {
    if (n.surname) return n.surname;
    const w = String(n.n).replace(/“[^”]*”/g, '').replace(/\([^)]*\)/g, '').replace(/\*/g, '').trim().split(/\s+/);
    if (w.length < 2) return '';
    const i = w.length > 2 && /^(di|de|d'|da|del|della|lo|la|li|van|von|der|du|le)$/i.test(w[w.length - 2]) ? w.length - 2 : w.length - 1;
    return w.slice(i).join(' ');
  };
  // Birth order among all of a parent's children, every marriage.
  const rankOf = n => {
    const p = parentsOf(n)[0];
    if (!p) return null;
    const sibs = [...new Set(fams(p).flatMap(f => f.kids))];
    return sibs.length > 1 && sibs.includes(n) ? { i: inBirthOrder(sibs).indexOf(n) + 1, of: sibs.length } : null;
  };

  return { tree, people, byId, byUid, families, sources, places, sexOf, yearOf, parentsOf, fams, spousesOf, siblingsOf,
    unwed, ancestors, blood, shortName, surnameOf, inBirthOrder, rankOf };
}

const ORD = ['', 'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth'];
const TIMES = ['', 'once', 'twice', 'three times', 'four times', 'five times', 'six times', 'seven times'];
const ordinal = i => i + ((i % 100 >= 11 && i % 100 <= 13) ? 'th' : ({ 1: 'st', 2: 'nd', 3: 'rd' }[i % 10] || 'th'));
const bySex = (sex, f, m, x) => sex === 'f' ? f : sex === 'm' ? m : x;
// Three or more greats read as a number: "3rd-great-grandfather".
const greats = k => k >= 3 ? ordinal(k) + '-great-' : 'great-'.repeat(Math.max(0, k));

// The kin word for { a, b } (generations up from each side to the shared ancestor).
function kinTerm(r, sex) {
  const { a, b } = r;
  let t;
  if (b === 0) t = a === 1 ? bySex(sex, 'mother', 'father', 'parent') : greats(a - 2) + 'grand' + bySex(sex, 'mother', 'father', 'parent');
  else if (a === 0) t = b === 1 ? bySex(sex, 'daughter', 'son', 'child') : greats(b - 2) + 'grand' + bySex(sex, 'daughter', 'son', 'child');
  else if (a === 1 && b === 1) t = bySex(sex, 'sister', 'brother', 'sibling');
  else if (b === 1) t = greats(a - 2) + bySex(sex, 'aunt', 'uncle', 'aunt or uncle');
  else if (a === 1) t = (b === 2 ? '' : greats(b - 3) + 'grand') + bySex(sex, 'niece', 'nephew', 'niece or nephew');
  else {
    const deg = Math.min(a, b) - 1, rem = Math.abs(a - b);
    t = (ORD[deg] || deg + 'th') + ' cousin' + (rem ? ' ' + (TIMES[rem] || rem + ' times') + ' removed' : '');
  }
  if (r.half) t = (/[ -]/.test(t) ? 'half ' : 'half-') + t;
  return t;
}

// How `t` is related to `me`, as a phrase ("Giovanni’s great-grandfather"), or null.
// Blood first, then by marriage, then, for someone who married in, through their spouse.
function relationTo(M, me, t) {
  if (!me || !t) return null;
  if (me === t) return null;
  const O = M.shortName(me) + '’s', sex = M.sexOf(t);
  const r = M.blood(me, t);
  if (r) return O + ' ' + kinTerm(r, sex);
  if (M.spousesOf(me).includes(t)) return O + ' ' + (M.unwed(me, t) ? 'partner' : bySex(sex, 'wife', 'husband', 'spouse'));
  for (const s of M.spousesOf(t)) {
    const rs = M.blood(me, s);
    if (!rs) continue;
    if (M.unwed(t, s)) return 'Partner of ' + O + ' ' + kinTerm(rs, M.sexOf(s)) + ' ' + M.shortName(s);
    if (rs.b === 0) return O + ' step' + (rs.a === 1 ? '' : '-') + kinTerm(rs, sex);
    if (rs.a === 0 && rs.b === 1) return O + ' ' + bySex(sex, 'daughter', 'son', 'child') + '-in-law';
    if (rs.a === 1 && rs.b === 1) return O + ' ' + bySex(sex, 'sister', 'brother', 'sibling') + '-in-law';
    return 'Married to ' + O + ' ' + kinTerm(rs, M.sexOf(s)) + ' ' + M.shortName(s);
  }
  for (const s of M.spousesOf(me)) {
    const rt = M.blood(s, t);
    if (!rt) continue;
    if (rt.a === 1 && rt.b === 0) return O + ' ' + kinTerm(rt, sex) + '-in-law';
    if (rt.a === 1 && rt.b === 1) return O + ' ' + bySex(sex, 'sister', 'brother', 'sibling') + '-in-law';
    if (rt.a === 0 && rt.b === 1) return O + ' step' + bySex(sex, 'daughter', 'son', 'child');
    return M.shortName(s) + '’s ' + kinTerm(rt, sex);
  }
  return null;
}

// "1815 – 1881", "b. ~1820", "d. 1938", "": years only; ~ < > kept.
function lifeLine(n) {
  const y = s => { const m = s && /^([~<>]?)(\d{4})/.exec(s); return m ? m[1] + m[2] : s && /^\d{3}\?|^\d{4}\/\d{4}/.test(s) ? s : ''; };
  const b = y(n.b), d = y(n.d);
  return b && d ? b + ' – ' + d : b ? 'b. ' + b : d ? 'd. ' + d : '';
}

// How two people are connected: the path between them, in words, and where each card goes on its chart.
// No DOM, so it runs in the page and in Node tests. Ported from a working family-tree site and made general.

// Each person's children by blood, worked out once per model.
const kidsCache = new WeakMap();
function kidsOf(M) {
  if (!kidsCache.has(M)) {
    const m = new Map();
    M.people.forEach(n => M.parentsOf(n).forEach(p => { if (!m.has(p)) m.set(p, []); m.get(p).push(n); }));
    kidsCache.set(M, m);
  }
  return kidsCache.get(M);
}

// The path between two people: fewest marriages first, then fewest steps. Within one family the path goes up
// to a shared ancestor and back down; a marriage crosses into another family, where it can climb again.
// Returns the stretches between marriages, each [first person, last person], or null when nothing joins them.
function kinStretches(M, from, to) {
  const kids = kidsOf(M), up = new Set(), down = new Set();
  let met = [{ n: from, start: from, prev: null, d: 0 }];
  while (met.length) {
    // Everyone within this many marriages, nearest first: near[d] is d steps away.
    const near = [], far = [];
    const add = s => {
      if ((s.falling ? down : up).has(s.n)) return;
      (near[s.d] = near[s.d] || []).push(s);
    };
    met.forEach(s => { if (!down.has(s.n)) add(s); });
    for (let d = 0; d < near.length; d++) for (const s of near[d] || []) {
      const seen = s.falling ? down : up;
      if (seen.has(s.n)) continue;
      seen.add(s.n);
      if (s.n === to) {
        const out = [];
        for (let x = s; x; x = x.prev) out.unshift([x.start, x.n]);
        return out;
      }
      const step = (n, falling) => add({ n, start: s.start, prev: s.prev, d: d + 1, falling });
      if (!s.falling) M.parentsOf(s.n).forEach(p => step(p, false));
      (kids.get(s.n) || []).forEach(k => step(k, true));
      M.spousesOf(s.n).forEach(w => far.push({ n: w, start: w, prev: s, d: d + 1 }));
    }
    met = far;
  }
  return null;
}

// One stretch by blood: the people from `a` up to the shared ancestor (left), from `b` up to it (right), and
// the ancestor's partner when both are shared (mate).
function bloodPath(M, a, b) {
  const r = M.blood(a, b);
  if (!r) return null;
  const A = M.ancestors(a), B = M.ancestors(b);
  // Each way up from n to the ancestor, one generation at a time.
  const ways = (n, top, left) => left === 0 ? (n === top ? [[n]] : [])
    : M.parentsOf(n).flatMap(p => ways(p, top, left - 1).map(w => [n, ...w]));
  let best = null;
  for (const [top, g] of A) {
    if (g !== r.a || B.get(top) !== r.b) continue;
    const left = ways(a, top, r.a), right = ways(b, top, r.b);
    if (!r.a || !r.b) return { r, left: left[0], right: right[0], mate: null };
    for (const l of left) for (const t of right) {
      const mate = M.parentsOf(l[l.length - 2]).find(p => p !== top && M.parentsOf(t[t.length - 2]).includes(p)) || null;
      if (mate) return { r, left: l, right: t, mate };
      best = best || { r, left: l, right: t, mate };
    }
  }
  return best;
}

// The path in words: a heading, and for marriages a sentence on each.
function kinWords(M, a, b, stretches) {
  // Two people with the same short name go by their full names.
  const named = [...new Set(stretches.flat())];
  const nm = n => named.some(x => x !== n && M.shortName(x) === M.shortName(n)) ? n.n : M.shortName(n);
  const term = (from, n) => kinTerm(M.blood(from, n), M.sexOf(n));
  const both = nm(a) + ' and ' + nm(b);
  if (stretches.length === 1) {
    const r = M.blood(a, b);
    if (r.a === 0 && r.b === 0) return { head: 'That’s the same person', say: '' };
    if (r.a > 1 && r.b > 1) return { head: both + ' are ' + kinTerm(r).replace(' cousin', ' cousins'), say: '' };
    if (r.a === 1 && r.b === 1) {
      const x = M.sexOf(a), y = M.sexOf(b), half = r.half ? 'half-' : '';
      const kin = x !== 'u' && x === y ? half + bySex(x, 'sisters', 'brothers') : half ? 'half-siblings' : x !== 'u' && y !== 'u' ? 'brother and sister' : 'siblings';
      return { head: both + ' are ' + kin, say: '' };
    }
    // Otherwise the older generation is named first: "Giovanni is Paolo’s great-grandfather".
    const [old, young] = r.a < r.b ? [a, b] : [b, a];
    return { head: nm(old) + ' is ' + nm(young) + '’s ' + term(young, old), say: '' };
  }
  const last = stretches.length - 1;
  if (last === 1 && stretches.every(([x, y]) => x === y)) return { head: both + (M.unwed(a, b) ? ' were partners' : ' married'), say: '' };
  const say = stretches.slice(0, -1).map(([s, e], i) => {
    const next = stretches[i + 1][0], wed = M.unwed(e, next);
    let t = s === e ? nm(e) + (i ? ' also' : '') : nm(s) + '’s ' + term(s, e) + ', ' + nm(e) + ',';
    t += wed ? ' was the partner of ' + nm(next) : ' married ' + nm(next);
    if (i + 1 === last && next !== b) t += ', ' + nm(b) + '’s ' + term(b, next);
    return t + '.';
  }).join(' ');
  return { head: both + ' are related by marriage', say };
}

// Where everyone on the path goes: cards by column and row (a half column is the middle of two), the lines
// from parents to a child, and the marriages. Row 0 is the top. Each card's `part` is its stretch, so each
// family joined by a marriage can have its own colour.
function kinLayout(M, stretches) {
  const cards = [], lines = [], weds = [];
  let col = 0, row = 0, prev = null;
  stretches.forEach(([a, b], part) => {
    const { r, left, right, mate } = bloodPath(M, a, b);
    const put = (n, c, y) => { const k = { n, c, y, part }; cards.push(k); return k; };
    const first = cards.length;
    let end;
    if (!r.a || !r.b) {
      // Straight up, straight down, or one person between two marriages.
      const run = r.a ? left : right.slice().reverse();
      const set = run.map((n, i) => put(n, col, row + (r.a ? -i : i)));
      set.slice(1).forEach((k, i) => lines.push(r.a ? { top: [k], kid: set[i] } : { top: [set[i]], kid: k }));
      end = set[set.length - 1];
    } else {
      const top = row - r.a;
      const l = left.slice(0, -1).map((n, i) => put(n, col, row - i));
      const t = right.slice(0, -1).map((n, i) => put(n, col + 1, top + r.b - i));
      const peak = left[left.length - 1];
      // The couple sits over the two lines, the husband on the left.
      const pair = mate && M.sexOf(peak) === 'f' ? [mate, peak] : [peak, mate];
      const heads = mate ? [put(pair[0], col, top), put(pair[1], col + 1, top)] : [put(peak, col + .5, top)];
      [l, t].forEach(side => {
        side.slice(1).forEach((k, i) => lines.push({ top: [k], kid: side[i] }));
        lines.push({ top: heads, kid: side[side.length - 1] });
      });
      end = t[0];
      col++;
    }
    if (prev) weds.push({ a: prev, b: cards[first], unwed: M.unwed(prev.n, cards[first].n) });
    prev = end;
    row = end.y;
    col++;
  });
  const min = Math.min(...cards.map(k => k.y));
  cards.forEach(k => { k.y -= min; });
  return { cards, lines, weds, cols: col, rows: Math.max(...cards.map(k => k.y)) + 1 };
}

window.FamilypediaKinship = { buildModel, kinStretches, bloodPath, kinLayout };
}());
