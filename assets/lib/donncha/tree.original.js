// SPDX-License-Identifier: GPL-2.0-or-later
// The phone version of the tree on index.html: one map of every direct ancestor, to drag and pinch.
// People never change places, so you can always see where you are. Everyone else (brothers, sisters,
// cousins) is shown in the panel, with the relative who joins them to the tree marked on the map.
// Reads the people from #tree-data (sea_tree_json in lib.php). #page-name opens the map at that person.
(() => {
	const host = document.getElementById('phone-tree');
	const people = JSON.parse(document.getElementById('tree-data').textContent);
	const root = host.dataset.root, SVG = 'http://www.w3.org/2000/svg';
	const phone = matchMedia('(max-width: 700px)');
	const W = 124, H = 68, STEP_X = 144, STEP_Y = 78, READABLE = .8, FAR = .5, START = .5;
	document.documentElement.classList.add('js');

	const el = (tag, cls, ...kids) => {
		const e = document.createElement(tag);
		if (cls) e.className = cls;
		e.append(...kids.filter(Boolean));
		return e;
	};
	const button = (cls, label, fn, ...kids) => { const b = el('button', cls, ...kids); b.type = 'button'; if (label) b.setAttribute('aria-label', label); b.onclick = fn; return b; };
	const words = id => [el('b', '', people[id].name), people[id].years && el('small', '', people[id].years)];
	const parents = id => people[id].parents.map((p, i) => [p, i ? 'm' : 'f']).filter(([p]) => p);

	function draw() {
		// Same shape as the wide chart: ancestors to the right, father above mother. Stops at a loop in bad data.
		const nodes = [];
		let rows = 0;
		const place = (id, side, line) => {
			const ups = parents(id).filter(([p]) => !line.includes(p)).map(([p, s]) => place(p, s, [...line, id]));
			const y = ups.length ? (ups[0].y + ups[ups.length - 1].y) / 2 : rows++ * STEP_Y;
			const node = { id, side, ups, x: line.length * STEP_X, y };
			nodes.push(node);
			return node;
		};
		place(root, '', []);
		const width = Math.max(...nodes.map(n => n.x)) + W, height = (rows - 1) * STEP_Y + H;

		const svg = document.createElementNS(SVG, 'svg'), world = el('div', 'pt-world', svg);
		svg.setAttribute('class', 'pt-wires');
		svg.setAttribute('aria-hidden', 'true');
		world.style.width = width + 'px';
		world.style.height = height + 'px';
		// Boxes are small, so notes in brackets are left for the panel.
		const brief = n => n.replace(/\s*\([^)]*\)/g, '');
		const surname = n => (n.match(/((?:Ó|Uí|Ui)\s)?\S+$/) || [n])[0];
		for (const n of nodes) {
			for (const u of n.ups) {
				const p = document.createElementNS(SVG, 'path');
				p.setAttribute('d', `M${n.x + W} ${n.y + H / 2}H${n.x + (W + STEP_X) / 2}V${u.y + H / 2}H${u.x}`);
				p.setAttribute('class', u.side);
				svg.append(p);
			}
			const p = people[n.id];
			n.el = el('div', 'pt-node ' + n.side, el('b', 'pt-full', brief(p.name)), p.years && el('small', 'pt-full', p.years), el('b', 'pt-sur', surname(brief(p.name))));
			n.el.style.cssText = `left:${n.x}px;top:${n.y}px;width:${W}px;height:${H}px`;
			world.append(n.el);
		}

		const map = el('div', 'pt-map', world), panel = el('div', 'pt-panel');
		let scale = 1, x = 0, y = 0, current = null, marked = null;
		panel.hidden = true;

		// The view is kept in the browser's history, so coming back from someone's page changes nothing.
		const remember = () => history.replaceState({ x, y, scale, id: current, w: map.clientWidth }, '', current ? '#' + current : location.pathname + location.search);
		const show = smooth => {
			world.style.transition = smooth ? 'transform .45s ease' : 'none';
			world.style.transform = `translate(${x}px,${y}px) scale(${scale})`;
			map.classList.toggle('pt-far', scale < FAR);
		};
		const fitScale = () => Math.min((map.clientWidth - 16) / width, (map.clientHeight - 16) / height, 1);
		const fit = smooth => {
			scale = fitScale();
			x = (map.clientWidth - width * scale) / 2;
			y = (map.clientHeight - height * scale) / 2;
			show(smooth);
		};
		// Opens on START of the tree's width: the youngest at the left edge, the oldest generations off to the right.
		const open = () => {
			const home = nodes.find(n => n.id === root), tall = map.clientHeight - 16;
			scale = Math.min(READABLE, Math.max(FAR, fitScale() / START)); // Always close enough for full names.
			x = 8;
			y = height * scale <= tall ? (map.clientHeight - height * scale) / 2
				: Math.min(8, Math.max(map.clientHeight - 8 - height * scale, map.clientHeight / 2 - (home.y + H / 2) * scale));
			show();
		};
		const zoom = (by, cx, cy, smooth) => {
			const s = Math.min(1.6, Math.max(fitScale(), scale * by));
			x = cx - (cx - x) * s / scale;
			y = cy - (cy - y) * s / scale;
			scale = s;
			show(smooth);
		};
		// Browsers limit how often the address can change, and a wheel fires many times a second.
		let later;
		const rememberSoon = () => { clearTimeout(later); later = setTimeout(remember, 250); };
		const step = by => () => { zoom(by, map.clientWidth / 2, map.clientHeight / 2, true); remember(); };

		// The shortest way from someone to a person on the map: [ [how, id], ... ], empty if they are on it.
		const route = id => {
			const seen = new Set([id]), queue = [[id, []]];
			while (queue.length) {
				const [p, way] = queue.shift();
				if (nodes.some(n => n.id === p)) return way;
				const q = people[p];
				for (const [how, list] of [['Brother or sister of', q.sibs], ['Married to', q.spouses], ['Child of', q.parents], ['Parent of', q.kids]]) {
					for (const r of list) if (r && !seen.has(r)) { seen.add(r); queue.push([r, [...way, [how, r]]]); }
				}
			}
			return [];
		};

		// Slide the map just enough to bring the marked person out from under the panel, the edges or the buttons.
		const reveal = () => {
			const bottom = map.clientHeight - panel.offsetHeight;
			const nudge = (at, size, low, high) => at < low ? low - at : at + size > high ? high - at - size : 0;
			x += nudge(x + marked.x * scale, W * scale, 12, map.clientWidth - 12);
			y += nudge(y + marked.y * scale, H * scale, 12, bottom - 12);
			if (x + marked.x * scale < buttons.offsetWidth + 16 && y + marked.y * scale < buttons.offsetHeight + 16) x = buttons.offsetWidth + 16 - marked.x * scale;
		};
		const close = () => { panel.hidden = true; marked?.el.classList.remove('sel'); current = marked = null; remember(); };
		const fill = (id, way) => {
			const p = people[id], read = el('a', 'pt-btn', 'Read page');
			read.href = id + '.html';
			const face = p.pic && el('img');
			if (face) { face.src = p.pic; face.alt = ''; }
			const groups = [['Parents', p.parents.filter(Boolean)], ['Married to', p.spouses], ['Children', p.kids], ['Brothers and sisters', p.sibs]].filter(([, l]) => l.length);
			// Only the body scrolls, so the close button stays where it is.
			panel.replaceChildren(button('pt-btn pt-close', 'Close', close, '×'), el('div', 'pt-body',
				el('div', 'pt-who', face, el('div', '', ...words(id), way.length > 0 && el('small', '', way.map(([how, r], i) => (i ? how.toLowerCase() : how) + ' ' + people[r].name).join(', ')), read)),
				groups.length > 0 && el('details', '', el('summary', '', 'Family'), ...groups.map(([title, list]) => el('div', '', el('small', '', title), el('div', 'pt-chips', ...list.map(r => button('pt-chip', '', () => pick(r), ...words(r)))))))));
			const family = panel.querySelector('details');
			if (family) family.ontoggle = () => { if (marked && family.open) { reveal(); show(true); remember(); } };
			panel.hidden = false;
		};
		// Mark a person and open the panel. The map moves only if they would be too small to read or out of sight.
		const pick = id => {
			const way = route(id), on = way.length ? way[way.length - 1][1] : id;
			marked?.el.classList.remove('sel');
			marked = nodes.find(n => n.id === on);
			current = id;
			fill(id, way);
			if (!marked) return remember();
			marked.el.classList.add('sel');
			const bottom = map.clientHeight - panel.offsetHeight;
			if (scale < FAR) {
				scale = READABLE;
				x = map.clientWidth / 2 - (marked.x + W / 2) * scale;
				y = (bottom + 60) / 2 - (marked.y + H / 2) * scale;
			} else {
				reveal();
			}
			show(true);
			remember();
			view.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		};

		// One finger drags, two pinch, a touch that hardly moves is a tap.
		const fingers = new Map();
		let moved = 0, gap = 0;
		const at = e => { const r = map.getBoundingClientRect(); return [e.clientX - r.left, e.clientY - r.top]; };
		map.onpointerdown = e => {
			map.setPointerCapture(e.pointerId);
			if (!fingers.size) moved = 0;
			fingers.set(e.pointerId, at(e));
			gap = 0;
		};
		map.onpointermove = e => {
			const was = fingers.get(e.pointerId);
			if (!was) return;
			const now = at(e);
			fingers.set(e.pointerId, now);
			if (fingers.size === 1) {
				x += now[0] - was[0];
				y += now[1] - was[1];
				moved += Math.hypot(now[0] - was[0], now[1] - was[1]);
				show();
			} else {
				const [a, b] = [...fingers.values()], d = Math.hypot(a[0] - b[0], a[1] - b[1]);
				if (gap && d) zoom(d / gap, (a[0] + b[0]) / 2, (a[1] + b[1]) / 2);
				gap = d;
				moved = Infinity;
			}
		};
		map.onpointerup = e => {
			gap = 0;
			if (!fingers.delete(e.pointerId) || fingers.size) return;
			const hit = moved <= 8 && document.elementsFromPoint(e.clientX, e.clientY).map(t => t.closest('.pt-node')).find(Boolean);
			if (hit) pick(nodes.find(n => n.el === hit).id); else remember();
		};
		map.onpointercancel = e => { fingers.delete(e.pointerId); gap = 0; };
		map.onwheel = e => { e.preventDefault(); zoom(Math.exp(-e.deltaY / 300), ...at(e)); rememberSoon(); };

		const find = el('input', 'pt-find'), hits = el('div', 'pt-chips');
		find.type = 'search';
		find.placeholder = `Find anyone (${Object.keys(people).length} people)`;
		find.setAttribute('aria-label', 'Find anyone');
		// Ignore accents, so "Zoe" finds Zoë.
		const plain = t => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/’/g, "'").toLowerCase();
		find.oninput = () => {
			const q = plain(find.value.trim());
			const found = q.length < 2 ? [] : Object.keys(people).filter(p => plain(people[p].name).includes(q));
			hits.replaceChildren(...found.slice(0, 12).map(p => button('pt-chip', '', () => { find.value = ''; find.blur(); hits.replaceChildren(); pick(p); }, ...words(p))), ...(q.length > 1 && !found.length ? ['No one by that name.'] : []));
		};

		const buttons = el('div', 'pt-zoom', button('pt-btn', 'Zoom in', step(1.5), '+'), button('pt-btn', 'Zoom out', step(1 / 1.5), '−'), button('pt-btn', 'Show the whole tree', () => { fit(true); remember(); }, 'All'));
		const view = el('div', 'pt-view', map, buttons, panel);
		host.replaceChildren(find, hits, view,
			el('small', '', 'Drag and pinch to move around, and tap someone to see who they are. The tree shows direct ancestors; Find has everyone.'));

		// The map fills the screen below the title and search box, so its panel is never off the bottom.
		const size = () => view.style.setProperty('--above', Math.ceil(view.getBoundingClientRect().top + scrollY) + 'px');
		size();
		open();
		const asked = decodeURIComponent(location.hash.slice(1)), was = history.state;
		if (Object.hasOwn(people, asked)) pick(asked);
		if (was?.scale && was.w === map.clientWidth && (was.id || '') === asked) { ({ x, y, scale } = was); show(); remember(); }
		return { pick, refit: () => { size(); open(); if (current) pick(current); } };
	}

	let tree = null;
	const start = () => { if (phone.matches && !tree) tree = draw(); };
	start();
	phone.addEventListener('change', start);
	addEventListener('hashchange', () => { const id = decodeURIComponent(location.hash.slice(1)); if (phone.matches && Object.hasOwn(people, id)) tree?.pick(id); });
	// Phones also fire resize when the address bar hides; only a new width matters.
	let seen = innerWidth;
	addEventListener('resize', () => { if (innerWidth !== seen) { seen = innerWidth; if (phone.matches) tree?.refit(); } });
})();
