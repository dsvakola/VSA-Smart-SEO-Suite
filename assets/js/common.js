(function (window) {
	'use strict';

	const LONG_OPEN = 'This page has been open for a long time. Copy what you have not saved yet, reload the page and try again.';
	const NOT_JSON = 'Your server returned a web page instead of data. A firewall or another plugin may be interfering. Please try again in a few minutes.';
	const PROPERTIES = ['checked', 'indeterminate', 'disabled', 'selected', 'hidden', 'open'];

	/**
	 * Builds an element: el('a', { href: url, onClick: fn }, 'Text'). Children can be a text, a number, a node or
	 * lists of these; null, undefined and false are left out.
	 */
	function el(tag, attrs, children) {
		const node = document.createElement(tag);
		Object.keys(attrs || {}).forEach(function (key) {
			const value = attrs[key];
			if (key === 'className') {
				node.className = value;
			} else if (PROPERTIES.indexOf(key) !== -1) {
				node[key] = Boolean(value);
			} else if (key.indexOf('on') === 0 && typeof value === 'function') {
				node.addEventListener(key.slice(2).toLowerCase(), value);
			} else if (value !== null && value !== undefined) {
				node.setAttribute(key, String(value));
			}
		});
		[children].flat(Infinity).forEach(function (child) {
			if (child !== null && child !== undefined && child !== false) {
				node.append(child instanceof Node ? child : String(child));
			}
		});
		return node;
	}

	let fieldCount = 0;

	/** Puts a label above a control and a hint below it. */
	function field(label, control, hint) {
		control.id = control.id || 'vsa-seo-field-' + (++fieldCount);
		if (hint) {
			control.setAttribute('aria-describedby', control.id + '-hint');
		}
		return el('div', { className: 'vsa-seo-field-stack' }, [
			el('label', { for: control.id }, label),
			control,
			hint ? el('p', { id: control.id + '-hint', className: 'vsa-seo-help' }, hint) : null
		]);
	}

	/** Builds a list to choose from. "options" is an object or a list of [value, name]. */
	function select(options, value, onChange) {
		const pairs = Array.isArray(options) ? options : Object.keys(options).map(function (key) { return [key, options[key]]; });
		return el('select', { onChange: function (e) { onChange(e.target.value); } }, pairs.map(function (pair) {
			return el('option', { value: pair[0], selected: String(value) === String(pair[0]) }, pair[1]);
		}));
	}

	// Works with pretty permalinks (/wp-json/...) and plain ones (?rest_route=...).
	function restUrl(base, endpoint) {
		return base.indexOf('?') !== -1 ? base + endpoint.replace('?', '&') : base + endpoint;
	}

	function parseJson(text) {
		try { return JSON.parse(text); } catch (e) { /* Tried again below. */ }
		// Another plugin may print a script before our data: read the data that follows it.
		const at = text.search(/[{[]/);
		if (at > 0) {
			try { return JSON.parse(text.slice(at)); } catch (e) { /* There is no data. */ }
		}
		return null;
	}

	/**
	 * Sends a request to this plugin on the server and returns its answer. The message of an error is meant for the
	 * user. "cfg" holds the address ("restUrl") and the security code ("nonce").
	 */
	async function request(cfg, method, endpoint, data) {
		// The block editor gets a new code when the old one has run out.
		const middleware = window.wp && window.wp.apiFetch && window.wp.apiFetch.nonceMiddleware;
		const options = { method: method, credentials: 'same-origin', headers: { 'X-WP-Nonce': (middleware && middleware.nonce) || cfg.nonce } };
		if (data) {
			options.headers['Content-Type'] = 'application/json';
			options.body = JSON.stringify(data);
		}

		let response;
		try {
			response = await window.fetch(restUrl(cfg.restUrl, endpoint), options);
		} catch (e) {
			throw new Error('Your website could not be reached. Check your internet connection and try again.');
		}
		const answer = parseJson(await response.text());
		if (answer === null) {
			const error = new Error(NOT_JSON);
			error.notJson = true;
			throw error;
		}
		if (!response.ok) {
			throw new Error(answer.code === 'rest_cookie_invalid_nonce' ? LONG_OPEN : (answer.message || 'That did not work. Please try again.'));
		}
		return answer;
	}

	// Copies a text and says so on the button. "navigator.clipboard" exists on https sites only.
	function copyText(text, button) {
		const done = function () {
			const label = button.textContent;
			button.textContent = 'Copied!';
			window.setTimeout(function () { button.textContent = label; }, 1500);
		};
		if (window.navigator.clipboard && window.navigator.clipboard.writeText) {
			window.navigator.clipboard.writeText(text).then(done, function () {});
			return;
		}
		const field = document.createElement('textarea');
		field.value = text;
		document.body.appendChild(field);
		field.select();
		try {
			if (document.execCommand('copy')) {
				done();
			}
		} catch (e) { /* The browser does not allow it. The text can still be copied by hand. */ }
		field.remove();
	}

	/**
	 * Opens a dialog on top of the page. Escape, a click beside it and close() end it, and the focus goes back to
	 * where it was. show(body, footer) sets the content, "box" is the element that holds everything.
	 */
	function openDialog(id, className, title) {
		const opener = document.activeElement;
		const old = document.getElementById(id);
		if (old) {
			old.remove();
		}
		const box = el('div', { className: 'vsa-seo-modal ' + className, role: 'dialog', 'aria-modal': 'true', 'aria-label': title, tabindex: '-1' });
		const backdrop = el('div', { id: id, className: 'vsa-seo-modal-backdrop' }, box);

		function close() {
			backdrop.remove();
			document.removeEventListener('keydown', onKey, true);
			if (opener && opener.isConnected) {
				opener.focus();
			}
		}

		function show(body, footer) {
			box.replaceChildren(
				el('div', { className: 'vsa-seo-modal-header' }, [
					el('h2', null, title),
					el('button', { type: 'button', className: 'vsa-seo-modal-close', onClick: close, 'aria-label': 'Close' }, '\u00d7')
				]),
				el('div', { className: 'vsa-seo-modal-body' }, body),
				el('div', { className: 'vsa-seo-modal-footer' }, footer)
			);
		}

		function onKey(e) {
			if (!backdrop.contains(document.activeElement) && document.activeElement !== document.body) {
				return; // The media library is open on top of the dialog.
			}
			if (e.key === 'Escape') {
				e.stopPropagation();
				close();
			} else if (e.key === 'Tab') {
				const fields = Array.from(box.querySelectorAll('button, input, select, textarea, a[href], summary')).filter(function (field) {
					return !field.disabled && field.offsetParent !== null;
				});
				const edge = e.shiftKey ? fields[0] : fields[fields.length - 1];
				if (document.activeElement === edge || !box.contains(document.activeElement)) {
					e.preventDefault();
					(e.shiftKey ? fields[fields.length - 1] : fields[0]).focus();
				}
			}
		}

		// A click that began inside, for example while marking a text, does not close the dialog.
		let isPressedOutside = false;
		backdrop.addEventListener('mousedown', function (e) { isPressedOutside = e.target === backdrop; });
		backdrop.addEventListener('click', function (e) {
			if (isPressedOutside && e.target === backdrop) {
				close();
			}
		});
		document.addEventListener('keydown', onKey, true);
		document.body.appendChild(backdrop);
		box.focus();
		return { box: box, show: show, close: close };
	}

	window.VsaSeoCommon = {
		el: el,
		field: field,
		select: select,
		request: request,
		copyText: copyText,
		openDialog: openDialog
	};
})(window);
