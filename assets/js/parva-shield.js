/**
 * Parva Shield form helpers.
 *
 * - Checks attachments before upload, so a visitor is told straight away when
 *   files are too many or too large instead of losing the whole form.
 * - Fetches a fresh security token just before sending, so forms on cached
 *   pages keep working after the cached token has expired.
 *
 * Without this script the forms still work as plain HTML forms.
 */
(function () {
	'use strict';

	function messageBox(form) {
		var box = form.querySelector('.parva-shield-form-message');
		if (!box) {
			box = document.createElement('p');
			box.className = 'parva-shield-error parva-shield-form-message';
			box.setAttribute('role', 'alert');
			form.insertBefore(box, form.firstChild);
		}
		return box;
	}

	function showError(form, message, focusTarget) {
		messageBox(form).textContent = message;
		if (focusTarget && typeof focusTarget.focus === 'function') {
			focusTarget.focus();
		}
	}

	function clearError(form) {
		var box = form.querySelector('.parva-shield-form-message');
		if (box && box.parentNode) {
			box.parentNode.removeChild(box);
		}
	}

	function number(form, name) {
		var value = parseInt(form.getAttribute(name), 10);
		return isNaN(value) ? 0 : value;
	}

	// Returns an error message for the selected files, or an empty string.
	function fileProblem(form) {
		var input = form.querySelector('input[type="file"]');
		if (!input || !input.files || !input.files.length) {
			return '';
		}
		var maxFiles = number(form, 'data-max-files');
		var maxFile = number(form, 'data-max-file-bytes');
		var maxTotal = number(form, 'data-max-total-bytes');
		if (maxFiles && input.files.length > maxFiles) {
			return form.getAttribute('data-message-too-many') || '';
		}
		var total = 0;
		for (var i = 0; i < input.files.length; i++) {
			total += input.files[i].size;
			if (maxFile && input.files[i].size > maxFile) {
				return (form.getAttribute('data-message-file-too-large') || '').replace('%s', input.files[i].name);
			}
		}
		if (maxTotal && total > maxTotal) {
			return form.getAttribute('data-message-total-too-large') || '';
		}
		return '';
	}

	function setBusy(form, busy) {
		var button = form.querySelector('button[type="submit"]');
		form.removeAttribute('data-parva-shield-busy');
		if (busy) {
			form.setAttribute('data-parva-shield-busy', '1');
		}
		if (!button) {
			return;
		}
		if (busy) {
			if (!button.hasAttribute('data-label')) {
				button.setAttribute('data-label', button.textContent);
			}
			button.disabled = true;
			button.textContent = form.getAttribute('data-busy-label') || button.textContent;
		} else if (button.hasAttribute('data-label')) {
			button.disabled = false;
			button.textContent = button.getAttribute('data-label');
		}
	}

	function sendForm(form) {
		HTMLFormElement.prototype.submit.call(form);
	}

	function onSubmit(event) {
		var form = event.currentTarget;
		if (form.getAttribute('data-parva-shield-busy')) {
			event.preventDefault();
			return;
		}
		var problem = fileProblem(form);
		if (problem) {
			event.preventDefault();
			showError(form, problem, form.querySelector('input[type="file"]'));
			return;
		}
		clearError(form);

		var url = form.getAttribute('data-nonce-url');
		var action = form.getAttribute('data-parva-shield-form');
		var nonceField = form.querySelector('input[name="_wpnonce"]');
		if (!url || !action || !nonceField || !window.fetch || !window.FormData) {
			return;
		}

		event.preventDefault();
		setBusy(form, true);
		var sent = false;
		function send() {
			if (!sent) {
				sent = true;
				sendForm(form);
			}
		}
		// Send with the existing token if the refresh is slow or fails.
		var timer = window.setTimeout(send, 8000);
		var body = new window.FormData();
		body.append('action', 'parva_shield_nonces');
		window.fetch(url, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (response) { return response.ok ? response.json() : null; })
			.then(function (data) {
				if (data && data.success && data.data && typeof data.data[action] === 'string') {
					nonceField.value = data.data[action];
				}
			})
			.catch(function () {})
			.then(function () {
				window.clearTimeout(timer);
				send();
			});
	}

	function init() {
		var forms = document.querySelectorAll('form[data-parva-shield-form]');
		for (var i = 0; i < forms.length; i++) {
			var form = forms[i];
			form.addEventListener('submit', onSubmit);
			var input = form.querySelector('input[type="file"]');
			if (input) {
				input.addEventListener('change', function (event) {
					var owner = event.currentTarget.form;
					var problem = fileProblem(owner);
					if (problem) {
						showError(owner, problem);
					} else {
						clearError(owner);
					}
				});
			}
		}
		// Re-enable the button when a visitor comes back to the page with the Back button.
		window.addEventListener('pageshow', function () {
			for (var j = 0; j < forms.length; j++) {
				setBusy(forms[j], false);
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
}());
