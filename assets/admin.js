document.addEventListener('DOMContentLoaded', () => {
	const input = document.getElementById('eventrise_embed_origin');
	if (input) {
		input.addEventListener('click', () => input.select());
	}
	const copyBtn = document.querySelector('[data-eventrise-copy-target]');
	if (copyBtn) {
		copyBtn.addEventListener('click', async (event) => {
			event.preventDefault();
			const targetSel = copyBtn.getAttribute(
				'data-eventrise-copy-target'
			);
			const target = document.querySelector(targetSel);
			if (target && navigator.clipboard) {
				try {
					await navigator.clipboard.writeText(target.value);
					copyBtn.textContent = '✓ Copied';
					setTimeout(
						() =>
							(copyBtn.textContent =
								copyBtn.dataset.originalText || 'Copy'),
						2000
					);
				} catch {
					/* fall through */
				}
			}
		});
	}
});
