/**
 * Unit tests for assets/public/js/cookie-cleaner.js, and for the calls to it in bootstrap.js.
 *
 * Run: npm test (node --test, no extra packages).
 * The files run in a VM context after consent-scope.js, with a cookie jar that keeps cookies by name, domain
 * and path, as a browser does.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const JS_DIR = path.join(__dirname, '..', '..', 'assets', 'public', 'js');

/**
 * A cookie jar for one page. The page is at the path "/".
 *
 * @param {string} host Host of the page.
 */
function createJar(host) {
	const jar = new Map();
	return {
		add: (name, domain = '', cookiePath = '/') =>
			jar.set([name, domain, cookiePath].join('|'), name),
		names: () => Array.from(jar.values()),
		get cookie() {
			return Array.from(jar.values(), (name) => name + '=1').join('; ');
		},
		set cookie(text) {
			const [pair, ...attributes] = text.split(/;\s*/);
			const read = (key) =>
				(
					attributes.find((item) => item.startsWith(key + '=')) || ''
				).slice(key.length + 1);
			const domain = read('domain').replace(/^\./, '');
			// A browser refuses another domain and a public suffix.
			if (
				domain &&
				((host !== domain && !host.endsWith('.' + domain)) ||
					!domain.includes('.'))
			) {
				return;
			}
			assert.equal(read('max-age'), '0', 'The cleaner only deletes');
			const name = pair.split('=')[0];
			if (/^__Secure-/.test(name) && !attributes.includes('secure')) {
				return;
			}
			jar.delete([name, domain, read('path')].join('|'));
		},
	};
}

function createConfig() {
	return {
		cookie: { name: 'cc_cookie', path: '/' },
		categories: {
			necessary: {
				readOnly: true,
				autoClear: { cookies: [{ name: 'session' }] },
			},
			analytics: {
				autoClear: {
					cookies: [
						{ name: '/^_ga/' },
						{ name: '/^_hj/' },
						{ name: 'own_id' },
					],
				},
				services: {
					'google-analytics': { cookies: [{ name: '/^_ga/' }] },
					own: { cookies: [{ name: 'own_id' }] },
				},
			},
			marketing: {
				autoClear: {
					cookies: [
						{ name: '/^_fbp/' },
						{ name: 'promo', path: '/shop/' },
					],
				},
			},
		},
	};
}

const EVERYTHING = ['_ga', '_ga_ABC', '_hjid', 'own_id', '_fbp', 'session', 'x'];

/**
 * Load the files for a page.
 *
 * @param {string}   host  Host of the page.
 * @param {string[]} files Files after consent-scope.js.
 * @param {Object}   extra Other properties of the window.
 */
function openPage(host, files, extra = {}) {
	const jar = createJar(host);
	const window = {
		location: { hostname: host, protocol: 'https:', href: '', origin: '' },
		...extra,
	};
	const context = { window, document: jar, RegExp, console };
	vm.createContext(context);
	['consent-scope.js', ...files].forEach((file) =>
		vm.runInContext(fs.readFileSync(path.join(JS_DIR, file), 'utf8'), context)
	);
	return { jar, window, context };
}

/**
 * Delete the cookies that a choice does not cover, and return the names that stay.
 *
 * @param {Object} consent Categories and services that the visitor accepted.
 * @param {Object} options Host, configuration and cookies: [name, domain, path].
 */
function clean(consent, options = {}) {
	const config = options.config || createConfig();
	const { jar, window } = openPage(options.host || 'site.test', [
		'cookie-cleaner.js',
	]);
	(options.cookies || EVERYTHING).forEach((cookie) =>
		jar.add(...[].concat(cookie))
	);
	window.tdccCookieCleaner.prepare(config.categories);
	const services = {};
	Object.keys(config.categories).forEach((id) => {
		services[id] = Object.keys(config.categories[id].services || {});
	});
	window.tdccCookieCleaner.erase(
		config,
		{ services: {}, ...consent },
		services
	);
	return jar.names();
}

test('one service off: its cookies go, the other service keeps its cookies', () => {
	const left = clean({
		categories: ['necessary', 'analytics', 'marketing'],
		services: { analytics: ['own'] },
	});
	// "_hjid" has no service here. Its script needs the whole category, so the script is off too.
	assert.deepEqual(left, ['own_id', '_fbp', 'session', 'x']);
});

test('one category off: only the cookies of this category go', () => {
	assert.deepEqual(clean({ categories: ['necessary', 'marketing'] }), [
		'_fbp',
		'session',
		'x',
	]);
	assert.deepEqual(
		clean({
			categories: ['necessary', 'analytics'],
			services: { analytics: ['google-analytics', 'own'] },
		}),
		['_ga', '_ga_ABC', '_hjid', 'own_id', 'session', 'x']
	);
});

test('everything off: only necessary and unknown cookies stay', () => {
	assert.deepEqual(clean({ categories: ['necessary'] }), ['session', 'x']);
});

test('everything on: every cookie stays', () => {
	const left = clean({
		categories: ['necessary', 'analytics', 'marketing'],
		services: { analytics: ['google-analytics', 'own'] },
	});
	assert.deepEqual(left, EVERYTHING);
});

test('deletes a cookie of the parent domain, of the host and of the page alone', () => {
	const left = clean(
		{ categories: ['necessary'] },
		{
			host: 'shop.example.com',
			cookies: [
				['_ga', 'example.com'],
				['_ga_ABC', 'shop.example.com'],
				['_fbp', ''],
			],
		}
	);
	assert.deepEqual(left, []);
});

test('uses the path of the rule and the path of the consent cookie', () => {
	const config = createConfig();
	config.cookie.path = '/blog/';
	const left = clean(
		{ categories: ['necessary'] },
		{
			config,
			cookies: [
				['promo', '', '/shop/'],
				['promo', '', '/'],
				['_ga', '', '/blog/'],
				['_ga_ABC', '', '/'],
			],
		}
	);
	assert.deepEqual(left, []);
});

test('deletes a cookie with the __Secure- prefix', () => {
	const config = createConfig();
	config.categories.marketing.autoClear.cookies.push({ name: '__Secure-x' });
	assert.deepEqual(
		clean({ categories: ['necessary'] }, { config, cookies: ['__Secure-x'] }),
		[]
	);
});

test('a page from a cache still has plain names for the services', () => {
	const config = createConfig();
	config.categories.analytics.services.own.cookies = ['own_id'];
	const left = clean(
		{
			categories: ['necessary', 'analytics', 'marketing'],
			services: { analytics: ['google-analytics'] },
		},
		{ config, cookies: ['own_id', '_ga'] }
	);
	assert.deepEqual(left, ['_ga']);
	assert.equal(config.categories.analytics.services.own.cookies[0].name, 'own_id');
});

test('a category that the visitor cannot refuse keeps the cookies of its services', () => {
	const config = createConfig();
	config.categories.necessary.services = { login: { cookies: ['session'] } };
	assert.deepEqual(clean({ categories: ['necessary'] }, { config }), [
		'session',
		'x',
	]);
});

test('an expression that is not valid matches nothing and stops nothing', () => {
	const config = createConfig();
	config.categories.marketing.autoClear.cookies.unshift({ name: '/^(/' });
	assert.deepEqual(clean({ categories: ['necessary'] }, { config }), [
		'session',
		'x',
	]);
});

/**
 * Start bootstrap.js with a stand-in for CookieConsent and a stored choice.
 *
 * @param {Object} record Consent record: categories, services, data.
 */
function startBootstrap(record) {
	const state = { record, config: null, reloads: 0 };
	const config = {
		...createConfig(),
		reloadOnRevoke: true,
		loggingEnabled: false,
		revision: 1,
	};
	const page = openPage('site.test', ['cookie-cleaner.js'], {
		tuedionCookieConfig: config,
		addEventListener: () => {},
		dispatchEvent: () => {},
		CookieConsent: {
			run: (given) => {
				state.config = given;
			},
			validConsent: () => true,
			getCookie: () => state.record.data,
			setCookieData: ({ value }) => {
				state.record.data = { ...state.record.data, ...value };
			},
			getUserPreferences: () => ({
				acceptedCategories: state.record.categories,
				acceptedServices: state.record.services,
			}),
		},
	});
	page.window.location.reload = () => {
		state.reloads++;
	};
	Object.assign(page.jar, {
		readyState: 'complete',
		body: {},
		documentElement: {},
		addEventListener: () => {},
		querySelector: () => null,
		querySelectorAll: () => [],
		getElementById: () => null,
	});
	Object.assign(page.context, {
		setTimeout: (callback) => callback(),
		clearTimeout: () => {},
		setInterval: () => 0,
		clearInterval: () => {},
		CustomEvent: class {},
	});
	state.start = () => {
		vm.runInContext(
			fs.readFileSync(path.join(JS_DIR, 'bootstrap.js'), 'utf8'),
			page.context
		);
	};
	return { ...page, state };
}

const ALL_ON = {
	categories: ['necessary', 'analytics', 'marketing'],
	services: {
		analytics: ['google-analytics', 'own'],
		marketing: ['youtube', 'vimeo', 'google-maps'],
	},
	data: null,
};
const ALL_OFF = { categories: ['necessary'], services: {}, data: null };

test('bootstrap.js gives CookieConsent converted names for categories and services', () => {
	const { state } = startBootstrap(ALL_ON);
	state.start();
	const { analytics } = state.config.categories;
	assert.ok(analytics.autoClear.cookies[0].name instanceof RegExp);
	assert.ok(
		analytics.services['google-analytics'].cookies[0].name instanceof RegExp
	);
	assert.equal(analytics.services.own.cookies[0].name, 'own_id');
});

test('bootstrap.js deletes the cookies at the withdrawal and once more on the next page', async () => {
	const first = startBootstrap({ ...ALL_ON });
	EVERYTHING.forEach((name) => first.jar.add(name));
	first.state.start();
	first.state.config.onConsent({ cookie: ALL_ON });
	assert.deepEqual(first.jar.names(), EVERYTHING);

	first.state.record = { ...ALL_OFF };
	first.state.config.onChange({ cookie: ALL_OFF });
	assert.deepEqual(first.jar.names(), ['session', 'x']);
	assert.equal(first.state.record.data.tdccErase, true);
	await new Promise((resolve) => setImmediate(resolve));
	assert.equal(first.state.reloads, 1);

	// A script wrote its cookie again before the page closed.
	const next = startBootstrap(first.state.record);
	next.jar.add('_ga');
	next.jar.add('session');
	next.state.start();
	assert.deepEqual(next.jar.names(), ['session']);
	assert.equal(next.state.record.data.tdccErase, false);

	// Without a withdrawal, a page does not touch the cookies.
	const later = startBootstrap(next.state.record);
	later.jar.add('_ga');
	later.state.start();
	assert.deepEqual(later.jar.names(), ['_ga']);
});

test('bootstrap.js deletes the cookies of a refused category at the first choice', () => {
	const { state, jar } = startBootstrap({ ...ALL_OFF });
	EVERYTHING.forEach((name) => jar.add(name));
	state.start();
	state.config.onFirstConsent({ cookie: ALL_OFF });
	assert.deepEqual(jar.names(), ['session', 'x']);
});
