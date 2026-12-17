'use strict';

/**
 * Tests for assets/public/js/scanner-client.js: the audit page gets its own cookies and storage, and only
 * names leave the page. Run: npm test
 */
const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(
	path.join(__dirname, '../../assets/public/js/scanner-client.js'),
	'utf8'
);

/**
 * Run the client in a page. page.load() ends the page load and returns the messages to the admin screen.
 *
 * @param {Object} config  Value of data-tdcc-audit.
 * @param {Object} options Page options: origin, isTop, elements.
 */
function openPage(config = {}, options = {}) {
	const messages = [];
	const timers = [];
	const listeners = {};
	const elements = { script: [], iframe: [], img: [], ...options.elements };
	const document = {
		currentScript: { getAttribute: () => JSON.stringify(config) },
		documentElement: { scrollHeight: 2000 },
		querySelectorAll: (name) => elements[name],
	};
	const window = {
		origin: options.origin || 'null',
		location: { origin: 'https://site.test' },
		fetch: () => 'answer',
		addEventListener: (type, callback) => {
			listeners[type] = callback;
		},
		scrollTo() {},
	};
	window.parent = options.isTop
		? window
		: { postMessage: (data, target) => messages.push({ data, target }) };
	for (const name of ['localStorage', 'sessionStorage']) {
		Object.defineProperty(window, name, {
			configurable: true,
			get() {
				throw new Error('SecurityError');
			},
		});
	}
	const context = {
		window,
		document,
		navigator: {},
		MutationObserver: class {
			observe() {}
		},
		setTimeout: (callback) => timers.push(callback),
	};
	vm.runInNewContext(source, context);
	return {
		window,
		document,
		messages,
		load() {
			if (listeners.load) {
				listeners.load();
			}
			timers.forEach((callback) => callback());
			return JSON.parse(JSON.stringify(messages));
		},
	};
}

test('does nothing without the sandbox or outside a frame', () => {
	assert.equal(
		openPage({}, { origin: 'https://site.test' }).load().length,
		0
	);
	assert.equal(openPage({}, { isTop: true }).load().length, 0);
});

test('cookies of the page live in memory and behave like browser cookies', () => {
	const { document } = openPage();
	document.cookie = '_ga=GA1.1.5=x; path=/; max-age=600';
	document.cookie = 'b = 2 ';
	assert.equal(document.cookie, '_ga=GA1.1.5=x; b=2');
	document.cookie = '_ga=; expires=Thu, 01 Jan 1970 00:00:00 GMT';
	assert.equal(document.cookie, 'b=2');
	document.cookie = 'b=3; max-age=0; expires=Fri, 01 Jan 2100 00:00:00 GMT';
	document.cookie = 'no-separator';
	document.cookie = '=no-name';
	assert.equal(document.cookie, '');
});

test('storage of the page lives in memory, also with the short form', () => {
	const { localStorage, sessionStorage } = openPage().window;
	localStorage.setItem('a', 1);
	localStorage._hjid = 'x';
	assert.equal(localStorage.getItem('a'), '1');
	assert.equal(localStorage._hjid, 'x');
	assert.equal(localStorage.length, 2);
	assert.equal(localStorage.key(1), '_hjid');
	assert.equal(localStorage.key(2), null);
	assert.equal(localStorage.getItem('missing'), null);
	assert.equal(sessionStorage.length, 0);
	delete localStorage.a;
	assert.deepEqual(Object.keys(localStorage), ['_hjid']);
	localStorage.clear();
	assert.equal(localStorage.length, 0);
});

test('the stored consent of the administrator is readable for CookieConsent', () => {
	const consent = { categories: ['necessary', 'analytics'], revision: 2 };
	const { document } = openPage({ consent, consentCookie: 'cc_cookie' });
	const value = document.cookie.split('=')[1];
	assert.deepEqual(JSON.parse(decodeURIComponent(value)), consent);
});

test('reports names only, once, and only to the admin origin', () => {
	const page = openPage(
		{
			cookieNames: ['PHPSESSID', '_ga'],
			adminOrigin: 'https://admin.test',
		},
		{
			elements: {
				script: [
					{ src: 'https://t.test/a.js' },
					{ src: 'https://t.test/a.js' },
					{ id: '', src: '', textContent: 'fbq("init", 1)' },
					{ id: '', src: '', textContent: 'var unrelated = 1;' },
					{
						id: 'tuedion-cookie-gcm-default',
						src: '',
						textContent: "gtag('consent', 'default', {});",
					},
				],
			},
		}
	);
	page.document.cookie = '_ga=SECRET-VALUE';
	page.window.localStorage.setItem('_hjid', 'SECRET-VALUE');
	page.window.fetch('https://t.test/collect?x=1');
	page.window.fetch('https://site.test/own');
	const messages = page.load();

	assert.equal(messages.length, 1);
	assert.equal(messages[0].target, 'https://admin.test');
	assert.deepEqual(messages[0].data, {
		type: 'tdcc_scan_result',
		cookies: ['PHPSESSID', '_ga'],
		scripts: [
			{ type: 'src', value: 'https://t.test/a.js' },
			{ type: 'inline', value: 'fbq("init", 1)' },
		],
		iframes: [],
		pixels: [],
		network: ['https://t.test/collect?x=1'],
		storage: ['_hjid'],
	});
	assert.ok(!JSON.stringify(messages).includes('SECRET-VALUE'));
});
