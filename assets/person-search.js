/** Bounded relative suggestions, shared by the facts form and dynamic family cards. */
(function () {
	'use strict';
	var states = new WeakMap();
	var selections = new WeakMap();
	var active = null;

	function picker(input) {
		if (!(input instanceof HTMLInputElement) || !input.list || !input.list.hasAttribute('data-person-search')) { return null; }
		var list = input.list;
		if (!states.has(list)) {
			var message = document.createElement('span');
			message.setAttribute('role', 'status');
			list.after(message);
			states.set(list, { list: list, results: [], timer: null, controller: null, version: 0, message: message });
		}
		return states.get(list);
	}

	function select(input, person) {
		var previous = selections.get(input);
		if (person && previous && person.id === previous.id && person.label === previous.label) { return; }
		if (person) { selections.set(input, person); }
		else { selections.delete(input); }
		input.dispatchEvent(new CustomEvent('familypedia-person-selected', { bubbles: true, detail: person }));
	}

	function cancel(state) {
		clearTimeout(state.timer);
		if (state.controller) { state.controller.abort(); }
		state.version++;
	}

	document.addEventListener('focusin', function (event) {
		var state = picker(event.target);
		if (active === event.target) { return; }
		if (active) {
			var previous = picker(active);
			if (previous) { cancel(previous); }
		}
		active = state ? event.target : null;
		if (!state) { return; }
		state.list.replaceChildren();
		state.results = [];
		state.message.textContent = '';
	});

	document.addEventListener('input', function (event) {
		var input = event.target;
		var state = picker(input);
		if (!state) { return; }
		cancel(state);
		state.message.textContent = '';
		var selected = selections.get(input);
		if (!selected || selected.label !== input.value) {
			selected = state.results.find(function (person) { return person.label === input.value; });
		}
		if (selected) {
			select(input, selected);
			return;
		}
		select(input, null);
		state.list.replaceChildren();
		var search = input.value.trim();
		if (search.length < 2 || search.length > 100) { return; }
		var version = state.version;
		state.timer = setTimeout(async function () {
			state.controller = new AbortController();
			var url = new URL(state.list.dataset.personSearch, window.location.href);
			url.searchParams.set('search', search);
			url.searchParams.set('exclude', state.list.dataset.personExclude || '0');
			var relationship = input.dataset.personRelationship || '';
			var row = input.closest('[data-family-row]');
			if (row) {
				var field = row.querySelector('[data-family-field="relationship"]');
				var value = field ? field.value : '';
				relationship = value === 'father' || value === 'mother' ? 'parent' : (value.indexOf('child') === 0 ? 'child' : '');
			}
			var birth = input.form && input.form.querySelector('[name="birth_date"]');
			url.searchParams.set('relationship', relationship);
			url.searchParams.set('birth_date', birth ? birth.value : (state.list.dataset.personBirth || ''));

			try {
				var response = await fetch(url, {
					credentials: 'same-origin', cache: 'no-store', signal: state.controller.signal,
					headers: { 'X-WP-Nonce': state.list.dataset.personNonce }
				});
				if (!response.ok) { throw new Error('Search failed'); }
				var people = await response.json();
				if (!Array.isArray(people)) { throw new Error('Invalid search response'); }
				if (state.version !== version || active !== input || !input.isConnected || input.value.trim() !== search) { return; }
				state.results = people;
				// Choosing an option whose label is already typed may not emit input.
				var exact = people.find(function (person) { return person.label === input.value; });
				if (exact) { select(input, exact); }
				var options = people.map(function (person) {
					var option = document.createElement('option');
					option.value = person.label;
					return option;
				});
				state.list.replaceChildren.apply(state.list, options);
			} catch (error) {
				if (error.name !== 'AbortError' && state.version === version && active === input) {
					state.message.textContent = state.list.dataset.personError;
				}
			}
		}, 250);
	});

	document.addEventListener('change', function (event) {
		var state = picker(event.target);
		if (!state) { return; }
		var selected = state.results.find(function (person) { return person.label === event.target.value; });
		if (selected) { select(event.target, selected); }
	});

	// FormData is used by both native submission and the family-card AJAX save.
	// Keep the readable label on screen while submitting selected IDs. Rebuild
	// repeated names together so children retain their order and array shape.
	document.addEventListener('formdata', function (event) {
		var groups = new Map();
		Array.from(event.target.elements).forEach(function (input) {
			if (!picker(input) || !input.name || input.disabled) { return; }
			if (!groups.has(input.name)) { groups.set(input.name, []); }
			var selected = selections.get(input);
			groups.get(input.name).push(selected && selected.label === input.value ? '#' + selected.id : input.value);
		});
		groups.forEach(function (values, name) {
			event.formData.delete(name);
			values.forEach(function (value) { event.formData.append(name, value); });
		});
	});
}());
