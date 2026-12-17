/**
 * Tuedion Cookie - Audit page client of the cookie scanner.
 *
 * Runs as the first script of an audit page (includes/Scanner/class-audit-request.php). The page is in a frame
 * with the sandbox attribute and without allow-same-origin, so it has no access to the admin screen, to the
 * cookies or to the storage of the site. Trackers need cookies and storage, so this script gives the page its
 * own in memory and reports the names at the end.
 *
 * - It never sends cookie values or storage values, only names.
 * - It sends its result only to the origin of the admin screen.
 * - It starts no form and no click; it only scrolls.
 */
(function () {
	'use strict';

	// Without the sandbox this script does nothing: the isolation is a condition for the scan.
	if (window.parent === window || window.origin !== 'null') {
		return;
	}

	let config = {};
	try {
		config = JSON.parse(
			document.currentScript.getAttribute('data-tdcc-audit') || '{}'
		);
	} catch {
		// Without settings the scan still reports scripts, iframes and cookies of the page.
	}

	const MAX_ITEMS = 100;
	const recordedNetwork = [];
	const recordedPixels = [];
	const recordedDynamicScripts = [];
	const cookieJar = new Map();

	/**
	 * Add a value to a list once, up to the limit.
	 *
	 * @param {Array}  list  Target list.
	 * @param {string} value Value.
	 */
	function addOnce(list, value) {
		if (value && list.length < MAX_ITEMS && list.indexOf(value) === -1) {
			list.push(value);
		}
	}

	// 1. Cookies in memory. The consent of the administrator is copied, so the page blocks the same scripts as usual.
	if (config.consent && config.consentCookie) {
		cookieJar.set(
			String(config.consentCookie),
			encodeURIComponent(JSON.stringify(config.consent))
		);
	}

	function writeCookie(text) {
		const parts = String(text).split(';');
		const separator = parts[0].indexOf('=');
		const name = parts[0].slice(0, separator === -1 ? 0 : separator).trim();
		if (!name) {
			return;
		}
		let isExpired = false;
		let hasMaxAge = false;
		for (let i = 1; i < parts.length; i++) {
			const attribute = parts[i].split('=');
			const key = attribute[0].trim().toLowerCase();
			const value = attribute.slice(1).join('=').trim();
			if (key === 'max-age') {
				hasMaxAge = true;
				isExpired = Number(value) <= 0;
			} else if (key === 'expires' && !hasMaxAge) {
				isExpired = Date.parse(value) <= Date.now();
			}
		}
		if (isExpired) {
			cookieJar.delete(name);
		} else {
			cookieJar.set(name, parts[0].slice(separator + 1).trim());
		}
	}

	function createStorage() {
		const items = new Map();
		const methods = {
			getItem: (key) =>
				items.has(String(key)) ? items.get(String(key)) : null,
			setItem: (key, value) => {
				items.set(String(key), String(value));
			},
			removeItem: (key) => {
				items.delete(String(key));
			},
			clear: () => items.clear(),
			key: (index) => {
				const keys = Array.from(items.keys());
				return index < keys.length ? keys[index] : null;
			},
		};
		const hasMethod = (key) =>
			Object.prototype.hasOwnProperty.call(methods, key);
		// Trackers also use the short form: localStorage.name = value.
		return new Proxy(methods, {
			get(target, key) {
				if (key === 'length') {
					return items.size;
				}
				if (hasMethod(key)) {
					return target[key];
				}
				return items.get(key);
			},
			set(target, key, value) {
				items.set(String(key), String(value));
				return true;
			},
			has: (target, key) => hasMethod(key) || items.has(key),
			deleteProperty(target, key) {
				items.delete(key);
				return true;
			},
			ownKeys: () => Array.from(items.keys()),
			getOwnPropertyDescriptor: (target, key) =>
				items.has(key)
					? {
							value: items.get(key),
							writable: true,
							enumerable: true,
							configurable: true,
						}
					: undefined,
		});
	}

	const storages = [createStorage(), createStorage()];
	try {
		Object.defineProperty(document, 'cookie', {
			configurable: true,
			get: () =>
				Array.from(cookieJar, (entry) => entry.join('=')).join('; '),
			set: writeCookie,
		});
		Object.defineProperty(navigator, 'cookieEnabled', {
			configurable: true,
			get: () => true,
		});
		Object.defineProperty(window, 'localStorage', {
			configurable: true,
			value: storages[0],
		});
		Object.defineProperty(window, 'sessionStorage', {
			configurable: true,
			value: storages[1],
		});
	} catch {
		// Scripts and iframes are still reported.
	}

	// 2. Record requests to other sites.
	function recordRequest(url) {
		if (
			typeof url === 'string' &&
			url.indexOf('http') === 0 &&
			url.indexOf(window.location.origin) !== 0
		) {
			addOnce(recordedNetwork, url.slice(0, 300));
		}
	}

	if (window.fetch) {
		const originalFetch = window.fetch;
		window.fetch = function () {
			const request = arguments[0];
			recordRequest(
				request && request.url ? request.url : String(request)
			);
			return originalFetch.apply(this, arguments);
		};
	}

	if (window.XMLHttpRequest) {
		const originalOpen = window.XMLHttpRequest.prototype.open;
		window.XMLHttpRequest.prototype.open = function (method, url) {
			recordRequest(String(url));
			return originalOpen.apply(this, arguments);
		};
	}

	// 3. Record script elements, also those that the page removes again.
	new MutationObserver(function (mutations) {
		mutations.forEach(function (mutation) {
			mutation.addedNodes.forEach(function (node) {
				if (node.nodeName === 'SCRIPT' && node.src) {
					addOnce(recordedDynamicScripts, node.src);
				}
			});
		});
	}).observe(document.documentElement, { childList: true, subtree: true });

	function collectScripts() {
		const signatures =
			/(?:gtag|dataLayer|fbq|clarity|hjid|_hjSettings|ttq|pintrk|ym\(|_paq|Intercom|\$crisp|Tawk_API|_linkedin_partner_id|twq|uetq|criteo_q|_hsq)/i;
		const sources = [];
		const inline = [];
		document.querySelectorAll('script').forEach(function (element) {
			if (element.src) {
				addOnce(sources, element.src);
			} else if (
				// The consent code of this plugin calls gtag() too, but it is not a tracker.
				element.id.indexOf('tuedion-cookie-') !== 0 &&
				signatures.test(element.textContent)
			) {
				addOnce(inline, element.textContent.slice(0, 300));
			}
		});
		recordedDynamicScripts.forEach((src) => addOnce(sources, src));
		return sources
			.map((value) => ({ type: 'src', value }))
			.concat(inline.map((value) => ({ type: 'inline', value })));
	}

	function collectIframes() {
		const iframes = [];
		document.querySelectorAll('iframe').forEach(function (element) {
			addOnce(iframes, element.src || element.getAttribute('data-src'));
		});
		return iframes;
	}

	function collectPixels() {
		document.querySelectorAll('img').forEach(function (image) {
			const url = image.src || image.getAttribute('data-src') || '';
			const isPixel =
				(image.naturalWidth === 1 && image.naturalHeight === 1) ||
				(image.width === 1 && image.height === 1) ||
				url.indexOf('facebook.com/tr') !== -1 ||
				url.indexOf('google-analytics.com/collect') !== -1 ||
				url.indexOf('linkedin.com/px') !== -1;
			if (url.indexOf('http') === 0 && isPixel) {
				addOnce(recordedPixels, url.slice(0, 300));
			}
		});
		return recordedPixels;
	}

	function collectCookieNames() {
		const names = [];
		(Array.isArray(config.cookieNames) ? config.cookieNames : []).forEach(
			(name) => addOnce(names, String(name))
		);
		Array.from(cookieJar.keys()).forEach((name) =>
			addOnce(names, name.slice(0, 100))
		);
		return names;
	}

	function collectStorageKeys() {
		const keys = [];
		storages.forEach(function (storage) {
			Object.keys(storage).forEach((key) =>
				addOnce(keys, key.slice(0, 100))
			);
		});
		return keys;
	}

	let isSent = false;
	function sendResult() {
		if (isSent) {
			return;
		}
		isSent = true;
		window.parent.postMessage(
			{
				type: 'tdcc_scan_result',
				cookies: collectCookieNames(),
				scripts: collectScripts(),
				iframes: collectIframes(),
				pixels: collectPixels(),
				network: recordedNetwork,
				storage: collectStorageKeys(),
			},
			config.adminOrigin || window.location.origin
		);
	}

	window.addEventListener('load', function () {
		// Scroll, so that the page loads maps, videos and scripts that wait for it.
		window.scrollTo({
			top: Math.min(document.documentElement.scrollHeight / 2, 1000),
			behavior: 'smooth',
		});
		// Trackers often start a short time after the page.
		setTimeout(sendResult, 1800);
	});

	// A file that does not load must not stop the scan of this page.
	setTimeout(sendResult, 14000);
})();
