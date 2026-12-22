/* Select a side from a base person, then save exactly the checked people. */
(function () {
	'use strict';
	document.querySelectorAll('[data-sharing-selection]').forEach(function (form) {
		var base = form.querySelector('[name="base_person"]');
		var side = form.querySelector('[name="family_side"]');
		var outline = form.querySelector('[data-sharing-outline]');
		var buttons = Array.from(form.querySelectorAll('[data-sharing-side]'));
		var count = form.querySelector('[data-sharing-count]');
		var status = form.querySelector('[data-sharing-status]');
		var committedBase = base.value;
		var pending = false;
		function boxes() { return Array.from(outline.querySelectorAll('input[name="people[]"]')); }
		function display() {
			count.textContent = form.dataset.selectionCount.replace('%d', boxes().filter(function (box) { return box.checked; }).length);
			buttons.forEach(function (button) {
				var active = button.dataset.sharingSide === side.value;
				button.setAttribute('aria-pressed', String(active));
				button.classList.toggle('familypedia-button--primary', active);
			});
		}
		async function chooseSide(value) {
			if (!base.value) { base.reportValidity(); return; }
			pending = true;
			status.textContent = form.dataset.selectionLoading;
			form.setAttribute('aria-busy', 'true');
			var controls = boxes().concat([base], buttons, Array.from(form.querySelectorAll('button[type="submit"]')));
			controls.forEach(function (control) { control.disabled = true; });
			try {
				var response = await fetch(form.dataset.selectionUrl, {
					method: 'POST', credentials: 'same-origin', cache: 'no-store',
					headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': form.dataset.selectionNonce },
					body: JSON.stringify({ base_person: Number(base.value), side: value })
				});
				var selection = await response.json();
				if (!response.ok) { throw new Error(selection.message || form.dataset.selectionError); }
				if (!selection || !Array.isArray(selection.people) || typeof selection.outline !== 'string' || selection.origin !== Number(base.value)) {
					throw new Error(form.dataset.selectionError);
				}
				// This HTML is escaped by the same server renderer used on page load.
				outline.innerHTML = selection.outline;
				committedBase = base.value;
				side.value = value;
				status.textContent = '';
			} catch (error) {
				base.value = committedBase;
				status.textContent = error.message || form.dataset.selectionError;
			} finally {
				controls.forEach(function (control) { control.disabled = false; });
				form.removeAttribute('aria-busy');
				pending = false;
				display();
			}
		}
		buttons.forEach(function (button) { button.addEventListener('click', function () { chooseSide(button.dataset.sharingSide); }); });
		base.addEventListener('change', function () { if (side.value) { chooseSide(side.value); } else { committedBase = base.value; } });
		outline.addEventListener('change', function (event) {
			if (event.target.name !== 'people[]') { return; }
			if (event.target.value === base.value) { event.target.checked = true; }
			display();
		});
		form.addEventListener('submit', function (event) { if (pending) { event.preventDefault(); } });
		display();
	});
}());
