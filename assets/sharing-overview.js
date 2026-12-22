/* Copy a share password on demand; the overview contains no password values. */
(function () {
	'use strict';
	document.querySelectorAll('[data-sharing-overview]').forEach(function (overview) {
		var status = overview.querySelector('[data-sharing-copy-status]');
		overview.querySelectorAll('[data-sharing-copy]').forEach(function (button) {
			button.addEventListener('click', async function () {
				button.disabled = true;
				status.textContent = overview.dataset.copyLoading;
				try {
					var body = new FormData();
					body.set('familypedia_manage_share', '1'); body.set('copy_share', '1');
					body.set('share_key', button.dataset.sharingCopy); body.set('_wpnonce', overview.dataset.copyNonce);
					var response = await fetch(overview.dataset.copyUrl, {method: 'POST', credentials: 'same-origin', cache: 'no-store', body: body});
					var result = await response.json();
					if (!response.ok || !result.success || !result.data || typeof result.data.password !== 'string') {
						throw new Error(result.data && result.data.message || overview.dataset.copyError);
					}
					try {
						if (!navigator.clipboard) { throw new Error('clipboard'); }
						await navigator.clipboard.writeText(result.data.password);
						button.textContent = overview.dataset.copied;
						status.textContent = overview.dataset.copied;
					} catch (error) {
						window.prompt(overview.dataset.copyManual, result.data.password);
						status.textContent = '';
					}
				} catch (error) {
					button.textContent = overview.dataset.copyLabel;
					status.textContent = error.message || overview.dataset.copyError;
				} finally {
					button.disabled = false;
				}
			});
		});
	});
}());
