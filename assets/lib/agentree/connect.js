// How two people are connected: the path between them, in words, and where each card goes on its chart.
// No DOM, so it runs in the page and in Node tests. Ported from a working family-tree site and made general.
import { kinTerm, bySex } from './model.js';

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
export function kinStretches(M, from, to) {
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
export function bloodPath(M, a, b) {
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
export function kinWords(M, a, b, stretches) {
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
export function kinLayout(M, stretches) {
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
