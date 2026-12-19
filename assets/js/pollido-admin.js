/*!
 * Pollido admin interactions.
 */
(function () {
	'use strict';

	function copyText(text) {
		if (window.navigator && window.navigator.clipboard && window.navigator.clipboard.writeText) {
			return window.navigator.clipboard.writeText(text);
		}

		return new Promise(function (resolve, reject) {
			var textarea = document.createElement('textarea');
			textarea.value = text;
			textarea.setAttribute('readonly', 'readonly');
			textarea.style.position = 'fixed';
			textarea.style.opacity = '0';
			document.body.appendChild(textarea);
			textarea.select();

			try {
				var copied = document.execCommand('copy');
				document.body.removeChild(textarea);
				if (copied) {
					resolve();
					return;
				}
			} catch (error) {
				document.body.removeChild(textarea);
			}

			reject(new Error('copy_failed'));
		});
	}

	document.addEventListener('click', function (event) {
		var button = event.target && event.target.closest ? event.target.closest('[data-pollido-copy]') : null;
		if (!button) {
			return;
		}

		var target = document.getElementById(button.getAttribute('data-pollido-copy'));
		if (!target) {
			return;
		}

		event.preventDefault();
		var original = button.textContent;

		copyText(target.textContent || '').then(function () {
			button.textContent = '\u2713';
			button.classList.add('is-copied');
		}, function () {
			button.textContent = '\u2715';
		}).then(function () {
			window.setTimeout(function () {
				button.textContent = original;
				button.classList.remove('is-copied');
			}, 1600);
		});
	});
})();
