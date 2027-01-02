/* The base positions the tree; only checkboxes and branch actions change sharing. */
(function () {
	'use strict';
	document.querySelectorAll('[data-sharing-selection]').forEach(function (form, formIndex) {
		var base = form.querySelector('[name="base_person"]');
		var outline = form.querySelector('[data-sharing-outline]');
		var tools = form.querySelector('[data-sharing-tools]');
		var only = form.querySelector('[data-sharing-only]');
		var filter = form.querySelector('[data-sharing-filter]');
		var undo = form.querySelector('[data-sharing-undo]');
		var empty = form.querySelector('[data-sharing-empty]');
		var count = form.querySelector('[data-sharing-count]');
		var status = form.querySelector('[data-sharing-status]');
		var password = form.querySelector('[name="share_password"]');
		var passwordToggle = form.querySelector('[data-sharing-password-toggle]');
		var passwordFeedback = form.querySelector('[data-sharing-password-feedback]');
		if (password && passwordToggle && passwordFeedback) {
			var passwordHint = passwordFeedback.querySelector('[data-sharing-password-hint]');
			var passwordLength = passwordFeedback.querySelector('[data-sharing-password-length]');
			var passwordGuidance = passwordHint.textContent;
			var otherPasswords = new Set(JSON.parse(form.dataset.sharingOtherPasswords || '[]'));
			function updatePassword() {
				var length = Array.from(password.value).length;
				password.setCustomValidity(otherPasswords.has(password.value) ? form.dataset.sharingDuplicate : '');
				passwordLength.hidden = !length;
				passwordLength.value = Math.min(length, 24);
				passwordHint.textContent = length ? passwordFeedback.dataset[length < 15 ? 'short' : 'long'] : passwordGuidance;
				var visible = password.type === 'text';
				passwordToggle.textContent = visible ? passwordToggle.dataset.hide : passwordToggle.dataset.show;
				passwordToggle.setAttribute('aria-label', visible ? passwordToggle.dataset.hideLabel : passwordToggle.dataset.showLabel);
			}
			passwordToggle.hidden = false;
			passwordToggle.setAttribute('aria-controls', password.id);
			passwordToggle.addEventListener('click', function () { password.type = password.type === 'text' ? 'password' : 'text'; updatePassword(); });
			password.addEventListener('input', updatePassword);
			password.addEventListener('change', updatePassword);
			updatePassword();
		}
		var committedBase = base.value;
		var pending = false;
		var collapsed = new Set();
		var history = [];
		var preview = form.querySelector('[data-sharing-preview-tree]');
		var previewEmpty = form.querySelector('[data-sharing-preview-empty]');
		var previewSignature = '';
		function updatePreview() {
			var signature = base.value + ':' + Array.from(selected).sort().join(',');
			if (!preview || signature === previewSignature) { return; }
			previewSignature = signature;
			var explorer = preview.querySelector('[data-tree-explorer]');
			preview.hidden = !selected.size || !explorer;
			previewEmpty.hidden = !preview.hidden;
			if (!preview.hidden) {
				explorer.dispatchEvent(new CustomEvent('familypedia-tree-preview', {detail: {people: Array.from(selected), root: base.value}}));
			}
		}
		function boxes() { return Array.from(outline.querySelectorAll('input[name="people[]"]')); }
		var selected = new Set(boxes().filter(function (box) { return box.checked; }).map(function (box) { return box.value; }));
		function snapshot(structure) {
			return { selected: Array.from(selected), base: committedBase, outline: structure ? outline.innerHTML : null };
		}
		function remember(previous) {
			if (previous.base === committedBase && previous.selected.length === selected.size && previous.selected.every(function (id) { return selected.has(id); })) { return; }
			history.push(previous);
			if (history.length > 20) { history.shift(); }
		}
		function childList(row) { return Array.from(row.parentElement.children).find(function (node) { return node.tagName === 'UL'; }); }
		function prepare() {
			outline.querySelectorAll('[data-sharing-row]').forEach(function (row, index) {
				if (row.querySelector('[data-sharing-branch]')) { return; }
				var list = childList(row);
				if (list) {
					list.id = 'sharing-branch-' + formIndex + '-' + index;
					var collapse = document.createElement('button');
					collapse.type = 'button'; collapse.className = 'familypedia-sharing-collapse';
					collapse.dataset.sharingCollapse = row.dataset.personId;
					collapse.setAttribute('aria-controls', list.id); row.prepend(collapse);
				}
				var actions = document.createElement('details'); actions.className = 'familypedia-sharing-actions';
				actions.setAttribute('data-sharing-menu', '');
				var summary = document.createElement('summary'); summary.textContent = '⋯';
				summary.setAttribute('aria-label', tools.dataset.actions + ': ' + row.dataset.personLabel);
				summary.title = tools.dataset.actions; actions.appendChild(summary);
				var menu = document.createElement('span'); menu.className = 'familypedia-sharing-menu'; actions.appendChild(menu);
				['children', 'parents'].forEach(function (mode) {
					['add', 'remove'].forEach(function (operation) {
						var label = tools.dataset[operation + mode.charAt(0).toUpperCase() + mode.slice(1)];
						var action = document.createElement('button'); action.type = 'button';
						action.textContent = label;
						action.setAttribute('aria-label', label + ': ' + row.dataset.personLabel);
						action.dataset.sharingBranch = mode; action.dataset.sharingOperation = operation; action.dataset.personId = row.dataset.personId;
						menu.appendChild(action);
					});
				});
				row.appendChild(actions);
			});
		}
		function applyFilter() {
			var query = filter.value.trim().toLocaleLowerCase();
			function visit(list) {
				var visible = false;
				Array.from(list.children).forEach(function (item) {
					if (item.tagName !== 'LI') { return; }
					var row = Array.from(item.children).find(function (node) { return node.hasAttribute('data-sharing-row'); });
					if (!row) { return; }
					var children = childList(row);
					var childVisible = children ? visit(children) : false;
					var ownVisible = (!only.checked || (row.querySelector('input[name="people[]"]') && selected.has(row.dataset.personId))) && (!query || row.dataset.personLabel.toLocaleLowerCase().includes(query));
					row.hidden = !ownVisible; item.hidden = !ownVisible && !childVisible;
					visible = visible || !item.hidden;
					if (children) {
						var open = !!query || !ownVisible || !collapsed.has(row.dataset.personId);
						children.hidden = !open;
						var control = row.querySelector('[data-sharing-collapse]');
						control.hidden = !childVisible;
						control.textContent = open ? '−' : '+';
						control.setAttribute('aria-expanded', String(open));
						control.setAttribute('aria-label', open ? tools.dataset.collapse : tools.dataset.expand);
					}
				});
				return visible;
			}
			var visible = false;
			outline.querySelectorAll('.familypedia-tree__list').forEach(function (list) { visible = visit(list) || visible; });
			empty.hidden = visible;
		}
		function display() {
			boxes().forEach(function (box) { box.checked = selected.has(box.value); });
			if (selected.size && status.textContent === form.dataset.selectionRequired) { status.textContent = ''; }
			count.textContent = (selected.size === 1 ? form.dataset.selectionOne : form.dataset.selectionCount).replace('%d', selected.size);
			undo.disabled = pending || !history.length;
			prepare(); applyFilter(); updatePreview();
		}
		async function request(payload, apply, previous) {
			if (pending) { return; }
			pending = true; status.textContent = form.dataset.selectionLoading;
			form.setAttribute('aria-busy', 'true');
			var controls = boxes().concat([base], Array.from(form.querySelectorAll('button')));
			var disabled = controls.map(function (control) { return control.disabled; });
			controls.forEach(function (control) { control.disabled = true; });
			try {
				var response = await fetch(form.dataset.selectionUrl, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': form.dataset.selectionNonce }, body: JSON.stringify(payload)
				});
				var result = await response.json();
				if (!response.ok) { throw new Error(result.message || form.dataset.selectionError); }
				apply(result); remember(previous); status.textContent = '';
			} catch (error) {
				base.value = committedBase; status.textContent = error.message || form.dataset.selectionError;
			} finally {
				controls.forEach(function (control, index) { control.disabled = disabled[index]; });
				pending = false; form.removeAttribute('aria-busy'); display();
			}
		}
		function closeMenus() { outline.querySelectorAll('[data-sharing-menu][open]').forEach(function (menu) { menu.open = false; }); }
		function changeBase() {
			closeMenus();
			if (!base.value) { base.reportValidity(); return; }
			request({ base_person: Number(base.value), people: Array.from(selected) }, function (result) {
				if (!result || !Array.isArray(result.people) || typeof result.outline !== 'string' || result.origin !== Number(base.value)) { throw new Error(form.dataset.selectionError); }
				outline.innerHTML = result.outline;
				selected = new Set(result.people.map(String)); committedBase = base.value;
				collapsed.clear(); only.checked = false; filter.value = '';
			}, snapshot(true));
		}
		base.addEventListener('change', changeBase);
		outline.addEventListener('change', function (event) {
			if (event.target.name !== 'people[]' || pending) { return; }
			var previous = snapshot(false);
			if (event.target.checked) { selected.add(event.target.value); }
			else { selected.delete(event.target.value); }
			remember(previous); display();
		});
		outline.addEventListener('click', function (event) {
			var collapse = event.target.closest('[data-sharing-collapse]');
			if (collapse) {
				var id = collapse.dataset.sharingCollapse;
				if (collapsed.has(id)) { collapsed.delete(id); } else { collapsed.add(id); }
				applyFilter(); return;
			}
			var action = event.target.closest('[data-sharing-branch]');
			if (!action || pending) { return; }
			var menu = action.closest('[data-sharing-menu]');
			menu.open = false; menu.querySelector('summary').focus({ preventScroll: true });
			request({ person_id: Number(action.dataset.personId), mode: action.dataset.sharingBranch }, function (ids) {
				if (!Array.isArray(ids) || !ids.every(Number.isInteger)) { throw new Error(form.dataset.selectionError); }
				var known = new Set(boxes().map(function (box) { return box.value; }));
				var branch = ids.map(String).filter(function (id) { return known.has(id); });
				var include = action.dataset.sharingOperation === 'add';
				branch.forEach(function (id) {
					if (include) { selected.add(id); collapsed.delete(id); } else { selected.delete(id); }
				});
			}, snapshot(false));
		});
		undo.addEventListener('click', function () {
			if (pending || !history.length) { return; }
			var previous = history.pop();
			selected = new Set(previous.selected); base.value = previous.base; committedBase = previous.base;
			if (previous.outline !== null) { outline.innerHTML = previous.outline; }
			status.textContent = ''; display();
		});
		document.addEventListener('click', function (event) {
			outline.querySelectorAll('[data-sharing-menu][open]').forEach(function (menu) { if (!menu.contains(event.target)) { menu.open = false; } });
		});
		outline.addEventListener('keydown', function (event) {
			var menu = outline.querySelector('[data-sharing-menu][open]');
			if (event.key === 'Escape' && menu) { event.preventDefault(); menu.open = false; menu.querySelector('summary').focus(); }
		});
		only.addEventListener('change', function () { closeMenus(); applyFilter(); });
		filter.addEventListener('input', function () { closeMenus(); applyFilter(); });
		form.addEventListener('submit', function (event) {
			if (pending) { event.preventDefault(); return; }
			if (event.submitter && event.submitter.formNoValidate) { return; }
			if (!selected.size) {
				event.preventDefault();
				status.textContent = form.dataset.selectionRequired;
				status.setAttribute('tabindex', '-1'); status.focus();
			}
		});
		display();
	});
}());
