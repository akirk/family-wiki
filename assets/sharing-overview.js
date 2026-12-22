/* Copy directly from the administrator's page, preserving the click gesture. */
(function () {
	'use strict';
	function copyFallback(password) {
		var previous = document.activeElement;
		var field = document.createElement('textarea');
		field.value = password; field.readOnly = true;
		field.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0';
		document.body.appendChild(field);
		try {
			field.select(); field.setSelectionRange(0, field.value.length);
			return document.execCommand('copy');
		} finally {
			field.remove();
			if (previous) { previous.focus({preventScroll: true}); }
		}
	}
	document.querySelectorAll('[data-sharing-overview]').forEach(function (overview) {
		var status = overview.querySelector('[data-sharing-copy-status]');
		overview.querySelectorAll('[data-sharing-copy]').forEach(function (button) {
			button.addEventListener('click', async function () {
				var password = button.dataset.sharingPassword;
				if (!password) { status.textContent = overview.dataset.copyUnavailable; return; }
				button.disabled = true;
				try {
					if (navigator.clipboard && window.isSecureContext) {
						try { await navigator.clipboard.writeText(password); }
						catch (error) { if (!copyFallback(password)) { throw error; } }
					} else if (!copyFallback(password)) {
						throw new Error('clipboard');
					}
					button.textContent = overview.dataset.copied;
					status.textContent = overview.dataset.copied;
				} catch (error) {
					button.textContent = overview.dataset.copyLabel;
					status.textContent = overview.dataset.copyError;
				} finally {
					button.disabled = false;
				}
			});
		});
	});
}());
