/* Adapted from Agentree viewer/fan.js. See README.md and LICENSE. */
(function () {
// The fan chart: someone in the middle and their ancestors in rings around them, one generation per ring,
// father's side on the left. Each ring is as wide as its longest name needs, so every name can be read
// once you zoom in; the inner rings write names across the wedge, the outer ones along the spoke. An empty
// wedge is a parent not yet found. Past the last ring you can read, a mark says how far back each line
// still goes. No DOM: this builds the SVG as text, and fanview.js puts it on the page.
// Ported from a working family-tree site and made general.
const relationTo = () => null;
const lifeLine = n => n.years || '';

const FAN = {
  SPAN: 240,              // degrees of the circle the fan covers
  DEEP: 40,               // generations drawn at most (only a guard)
  FIT: 4,                 // generations the starting view fits
  RINGS: [72, 86, 86, 86], // the middle circle's radius, then the rings with names written across
  DIM: 3, CLEAR: 6, HUGE: 50, // names fade in between these sizes on screen (px), and out again past the last
  EM: .56,                // a letter's width, roughly, as a share of the text size
  SIDES: 3,               // the generation whose people each give their ancestors a colour (8 great-grandparents)
};
const FAN_ACROSS = FAN.RINGS.length - 1;

const fanEsc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const fanPt = (r, a) => [r * Math.sin(a * Math.PI / 180), -r * Math.cos(a * Math.PI / 180)];
function fanWedge(r1, r2, a0, a1) {
  const f = n => n.toFixed(4), big = a1 - a0 > 180 ? 1 : 0;
  const [x0, y0] = fanPt(r2, a0), [x1, y1] = fanPt(r2, a1), [x2, y2] = fanPt(r1, a1), [x3, y3] = fanPt(r1, a0);
  return 'M' + f(x0) + ' ' + f(y0) + 'A' + r2 + ' ' + r2 + ' 0 ' + big + ' 1 ' + f(x1) + ' ' + f(y1) +
    'L' + f(x2) + ' ' + f(y2) + 'A' + r1 + ' ' + r1 + ' 0 ' + big + ' 0 ' + f(x3) + ' ' + f(y3) + 'Z';
}

// Father first, then mother; a missing one is null.
function fanParents(M, n) {
  const ps = M.parentsOf(n);
  const dad = ps.find(p => M.sexOf(p) === 'm'), mum = ps.find(p => M.sexOf(p) === 'f');
  const rest = ps.filter(p => p !== dad && p !== mum);
  return [dad || rest.shift() || null, mum || rest.shift() || null];
}

// Everyone's place: generation g, slot i of 2^g, left to right. A missing parent of someone found gets an
// empty slot. side: which of the great-grandparents' lines they're on, by the father's line inward (so the
// person in the middle, their father and his father share the first colour), as the tree view keeps one
// colour up the father's line and starts the next where the climb turns to a mother.
function fanSlots(M, root) {
  const out = [];
  const sideOf = (g, i) => g <= FAN.SIDES ? i << (FAN.SIDES - g) : i >> (g - FAN.SIDES);
  (function walk(n, g, i, trail = []) {
    if (out.length >= 10000) return;
    out.push({ n, g, i, side: sideOf(g, i) });
    if (!n || g >= FAN.DEEP || trail.includes(n)) return;
    fanParents(M, n).forEach((p, k) => walk(p, g + 1, 2 * i + k, trail.concat(n)));
  })(root, 0, 0);
  return out;
}

const FAN_GENS = ['', 'Parents', 'Grandparents', 'Great-grandparents'];
const fanGen = g => FAN_GENS[g] || (g - 2) + '× great-grandparents';
// A name or date tagged with its wedge, so lighting a generation can keep the names on the lit wedges clear.
const inSlot = (g, i, t) => t.replace('<text ', "<text data-s='" + g + ':' + i + "' ");
function fanText(s, x, y, rot, fs, cls) {
  // Out in the deepest rings a slot is a fraction of a unit tall: keep the places fine enough.
  const f = n => n.toFixed(4);
  return "<text x='" + f(x) + "' y='" + f(y) + "' font-size='" + fs.toPrecision(4) + "'" +
    (rot ? " transform='rotate(" + f(rot) + ' ' + f(x) + ' ' + f(y) + ")'" : '') +
    (cls ? " class='" + cls + "'" : '') + '>' + fanEsc(s) + '</text>';
}
// A name on two lines, broken where the lines come out most even.
function fanSplit(s) {
  const w = String(s).split(' ');
  if (w.length < 2) return [s];
  let best = null;
  for (let i = 1; i < w.length; i++) {
    const a = w.slice(0, i).join(' '), b = w.slice(i).join(' ');
    if (!best || Math.max(a.length, b.length) < Math.max(best[0].length, best[1].length)) best = [a, b];
  }
  return best;
}
const fanLong = lines => Math.max(6, ...lines.map((s, k) => s.length * (k === lines.length - 1 && /\d/.test(s) ? .82 : 1)));

// The rings' radii, out from the middle, and the text size for each generation along the spoke. Each outer
// ring is as wide as its longest name or dates needs, at the size the ring's slice leaves room for.
function fanRings(slots) {
  const byGen = [], sizes = [], radii = [0];
  slots.forEach(s => (byGen[s.g] = byGen[s.g] || []).push(s.n));
  FAN.RINGS.forEach(w => radii.push(radii[radii.length - 1] + w));
  for (let g = FAN_ACROSS + 1; g < byGen.length; g++) {
    const r1 = radii[g], arc = r1 * FAN.SPAN / 2 ** g * Math.PI / 180;
    const fs = Math.min(11, arc * .9 / 2.3);
    const long = Math.max(14, ...byGen[g].filter(Boolean).map(n => fanLong([n.n, lifeLine(n)])));
    sizes[g] = fs;
    radii.push(r1 + long * fs * FAN.EM + fs * 1.6);
  }
  return { radii, sizes };
}

// The shortest line of parents from `from` up to `to`, both included, or null.
function pathUp(M, from, to) {
  const prev = new Map([[from, null]]), q = [from];
  while (q.length && !prev.has(to)) { const x = q.shift(); M.parentsOf(x).forEach(p => { if (!prev.has(p)) { prev.set(p, x); q.push(p); } }); }
  if (!prev.has(to)) return null;
  const out = [];
  for (let x = to; x; x = prev.get(x)) out.unshift(x);
  return out;
}

// The way back: under the middle, a thread hanging from the middle circle down to `home` (the person the
// tree is from), a dot and a name for each generation, nearest first, each a step to click. Someone not
// descended to them goes down their own line to home's spouse, then to home.
function fanThread(M, root, home) {
  if (!home || root === home) return [];
  let path = pathUp(M, home, root);
  if (!path) {
    const sp = M.spousesOf(home).find(s => pathUp(M, s, root));
    path = sp ? [home, ...pathUp(M, sp, root)] : [home, root];
  }
  return path.slice(0, -1).reverse();
}
function fanDown(M, root, home) {
  const steps = fanThread(M, root, home);
  if (!steps.length) return { svg: '', h: 0 };
  const fs = 12.5, gap = 25, top = FAN.RINGS[0] + 26, last = top + (steps.length - 1) * gap;
  const out = ["<path class='fan-thread' d='M0 " + FAN.RINGS[0] + 'V' + last + "'/>"];
  steps.forEach((n, k) => {
    const y = top + k * gap, it = n === home, w = String(n.n).length * fs * FAN.EM + 30;
    out.push("<g class='fan-p fan-down" + (it ? ' me' : '') + "' data-uid='" + fanEsc(n.uid) + "' tabindex='0' role='button' aria-label='Back down to " + fanEsc(n.n) + "'>" +
      "<rect x='-10' y='" + (y - 11) + "' width='" + w.toFixed(1) + "' height='22'/>" +
      "<circle r='" + (it ? 5 : 3.5) + "' cy='" + y + "'/>" + fanText(n.n, 13, y + 4.3, 0, fs, it ? 'dn you' : 'dn') + '</g>');
  });
  return { svg: "<g class='fan-downs'>" + out.join('') + '</g>', h: last + 14 };
}

// The whole fan for `root`: the SVG inside its zoom group, the key's text, and what the page needs to fade
// names by zoom, mark lines going further, and fit the view. home: the person the tree is from.
function drawFan(M, root, { home = null, selected = null } = {}) {
  const slots = fanSlots(M, root), { radii, sizes } = fanRings(slots);
  const R = g => radii[Math.min(g, radii.length - 1)];
  const rings = [], texts = [], found = new Map(), people = new Set();
  const put = (arr, g, s) => (arr[g] = arr[g] || []).push(s);
  const note = (g, fs) => { sizes[g] = Math.min(sizes[g] || Infinity, fs); };
  slots.forEach(({ n, g, i, side }) => {
    if (g && n) { found.set(g, (found.get(g) || 0) + 1); people.add(n); }
    const r1 = R(g), r2 = R(g + 1);
    const w = FAN.SPAN / 2 ** g, a0 = -FAN.SPAN / 2 + i * w, a1 = a0 + w, am = (a0 + a1) / 2;
    if (!n) {
      put(rings, g, "<path class='fan-gap' d='" + fanWedge(r1, r2, a0, a1) + "'><title>" + fanGen(g).replace(/s$/, '') + ' not yet found</title></path>');
      return;
    }
    const rel = home && home !== n ? relationTo(M, home, n) : null;
    const tip = fanEsc(n.n) + (lifeLine(n) ? '\n' + fanEsc(lifeLine(n)) : '') + (rel ? '\n' + fanEsc(rel) : '');
    put(rings, g, "<g class='fan-p" + (n === selected ? ' on' : '') + (n === home ? ' me' : '') + "' data-uid='" + fanEsc(n.uid) + "' data-s='" + g + ':' + i +
      "' tabindex='0' role='button' aria-label='" + fanEsc(n.n) + "' style='--c:var(--s" + side + ")'><title>" + tip + '</title>' +
      (g ? "<path d='" + fanWedge(r1, r2, a0, a1) + "'/>" : "<circle r='" + r2 + "'/>") + '</g>');
    const dates = lifeLine(n);
    if (!g) {
      const lines = [...fanSplit(n.n), dates].filter(Boolean), fs = Math.min(14, r2 * 1.75 / fanLong(lines) / FAN.EM * .9);
      note(g, fs);
      lines.forEach((s, k) => {
        const dl = dates && k === lines.length - 1;
        put(texts, g, inSlot(g, i, fanText(s, 0, (k - (lines.length - 1) / 2) * fs * 1.2 + fs * .35, 0, dl ? fs * .82 : fs, dl ? 'y' : 'b')));
      });
    } else if (g <= FAN_ACROSS) {
      // Across the wedge, turned to follow the ring, as big as fits. Never flipped: the outer slots tip only
      // a little past upright, and each side reads the same way all the way round.
      const rm = (r1 + r2) / 2, [x, y] = fanPt(rm, am), rot = am;
      const room = r1 * w * Math.PI / 180 * .9, lines = [...fanSplit(n.n), dates].filter(Boolean);
      const fs = Math.min(13, room / fanLong(lines) / FAN.EM, (r2 - r1) * .85 / (lines.length * 1.15));
      note(g, fs);
      lines.forEach((s, k) => {
        const dl = dates && k === lines.length - 1;
        const off = (k - (lines.length - 1) / 2) * fs * 1.15 + fs * .35, [ox, oy] = fanPt(off, rot + 180);
        put(texts, g, inSlot(g, i, fanText(s, x + ox, y + oy, rot, dl ? fs * .82 : fs, dl ? 'y' : 'b')));
      });
    } else {
      // Along the spoke, reading outward on the right, inward on the left.
      const rm = (r1 + r2) / 2, [x, y] = fanPt(rm, am), rot = am < 0 ? am + 90 : am - 90, fs = sizes[g];
      const lines = [n.n, dates].filter(Boolean);
      lines.forEach((s, k) => {
        const off = (k - (lines.length - 1) / 2) * fs * 1.15 + fs * .35, [ox, oy] = fanPt(off, rot + 180);
        put(texts, g, inSlot(g, i, fanText(s, x + ox, y + oy, rot, k ? fs * .82 : fs, k ? 'y' : 'b')));
      });
    }
  });
  // How far back each slot's line goes (its deepest found ancestor), for the marks past the readable rings.
  const at = new Map(slots.map(s => [s.g + ':' + s.i, s]));
  const deepOf = (g, i) => {
    const s = at.get(g + ':' + i);
    if (!s || !s.n) return -1;
    if (s.D === undefined) s.D = Math.max(g, deepOf(g + 1, 2 * i), deepOf(g + 1, 2 * i + 1));
    return s.D;
  };
  deepOf(0, 0);
  const down = fanDown(M, root, home);
  // Each ring and its names in their own layer, so they can fade by ring; all the names over all the rings.
  const svg = rings.map((r, g) => "<g class='fan-ring' data-g='" + g + "' data-fs='" + sizes[g] + "'>" + r.join('') + '</g>').join('') +
    texts.map((t, g) => "<g class='fan-t' data-g='" + g + "' data-fs='" + sizes[g] + "'>" + t.join('') + '</g>').join('') +
    "<g class='fan-deeps'></g><g class='fan-spots'></g>" + down.svg;
  // The key: how many of each generation are found, out of how many there were.
  const deep = Math.max(...slots.map(s => s.g));
  const key = [];
  let back = 0;
  for (let g = 1; g <= deep; g++) {
    if (found.get(g)) back = g;
    if (found.get(g) || g <= 3) key.push({ g, label: fanGen(g), found: found.get(g) || 0, of: 2 ** g });
  }
  return {
    svg, slots, sizes, radii, key, downH: down.h,
    summary: people.size + (people.size === 1 ? ' ancestor' : ' ancestors') + (back ? ', ' + back + (back > 1 ? ' generations' : ' generation') : ''),
    // Zoom in far enough to read the smallest names.
    kMax: Math.max(8, FAN.CLEAR * 1.6 / Math.min(...sizes.filter(Boolean))),
  };
}

// The starting view: the first generations filling a w × h box, the fan's point a little below the middle.
function fanFit(F, w, h) {
  const R = F.radii[Math.min(FAN.FIT + 1, F.radii.length - 1)];
  const below = -R * Math.cos(FAN.SPAN / 2 * Math.PI / 180);
  const k = Math.min(w / (2 * R), (h - 40) / (R + Math.max(below, F.radii[1], F.downH))) * .96;
  return { x: w / 2, y: 20 + R * k, k };
}

// How opaque each layer is at zoom k: a ring's names show once they're big enough on screen to read, and
// fade again when so big the screen can't use them; until its names show, the ring itself is a little faint.
function fanFade(fs, k, names) {
  const clamp = v => Math.min(1, Math.max(0, v)), px = fs * k;
  const o = px ? clamp((px - FAN.DIM) / (FAN.CLEAR - FAN.DIM)) : 1;
  if (!names) return .7 + .3 * o;
  return px ? o * clamp((FAN.HUGE * 1.6 - px) / (FAN.HUGE * .6)) : 1;
}


window.FamilypediaFan = { drawFan, fanFit, fanFade, fanSlots, fanParents };
}());
