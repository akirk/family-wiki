/* The checked people are exactly the people saved in the shared view. */
(function () {
	'use strict';
	document.querySelectorAll('[data-sharing-selection]').forEach(function (form) {
		var boxes = Array.from(form.querySelectorAll('input[name="people[]"]'));
		var generations = form.querySelector('[name="generations"]');
		var rules = form.querySelector('[data-sharing-rules]');
		var count = form.querySelector('[data-sharing-count]');
		var status = form.querySelector('[data-sharing-status]');
		var selected = new Set(boxes.filter(function (box) { return box.checked; }).map(function (box) { return box.value; }));
		var known = new Set(boxes.map(function (box) { return box.value; }));
		var roots = new Set(Array.from(rules.querySelectorAll('[name="roots[]"]')).map(function (input) { return input.value; }));
		var pending = false;
		function display() {
			boxes.forEach(function (box) { box.checked = selected.has(box.value); });
			count.textContent = form.dataset.selectionCount.replace('%d', selected.size);
		}
		function writeRoots() {
			rules.replaceChildren();
			roots.forEach(function (id) {
				var input = document.createElement('input');
				input.type = 'hidden'; input.name = 'roots[]'; input.value = id;
				rules.appendChild(input);
			});
		}
		async function update(event) {
			var id = event.target.value;
			var checked = event.target.checked;
			pending = true;
			status.textContent = form.dataset.selectionLoading;
			form.setAttribute('aria-busy', 'true');
			var controls = boxes.concat([generations], Array.from(form.querySelectorAll('button[type="submit"]')));
			controls.forEach(function (control) { control.disabled = true; });
			try {
				var response = await fetch(form.dataset.selectionUrl, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': form.dataset.selectionNonce },
					body: JSON.stringify({ roots: [id], excluded: [], generations: checked ? Number(generations.value) : 0 })
				});
				if (!response.ok) { throw new Error('Selection failed'); }
				var ids = await response.json();
				if (!Array.isArray(ids) || !ids.every(function (value) { return Number.isInteger(value); })) { throw new Error('Invalid selection'); }
				ids.forEach(function (value) {
					var key = String(value);
					if (known.has(key)) { if (checked) { selected.add(key); } else { selected.delete(key); } }
				});
				if (checked) { roots.add(id); }
				roots.forEach(function (root) { if (!selected.has(root)) { roots.delete(root); } });
				writeRoots();
				status.textContent = '';
			} catch (error) {
				status.textContent = form.dataset.selectionError;
			} finally {
				display();
				controls.forEach(function (control) { control.disabled = false; });
				form.removeAttribute('aria-busy');
				pending = false;
			}
		}
		boxes.forEach(function (box) { box.addEventListener('change', update); });
		form.addEventListener('submit', function (event) { if (pending) { event.preventDefault(); } });
	});
}());
