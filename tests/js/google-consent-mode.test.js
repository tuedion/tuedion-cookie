/**
 * Unit tests for assets/public/js/google-consent-mode.js.
 *
 * Run: npm test (node --test, no extra packages).
 * The file runs in a VM context after consent-scope.js, with a small window stub.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const JS_DIR = path.join(__dirname, '..', '..', 'assets', 'public', 'js');
const ACCEPTED = {
	categories: ['necessary', 'analytics'],
	services: { necessary: [], analytics: ['google-analytics'] },
	revision: 1,
};
const REJECTED = {
	categories: ['necessary'],
	services: { necessary: [], analytics: [] },
	revision: 1,
};

/**
 * Start a page view: the head script for returning visitors, then the bundle file.
 *
 * @param {Object|null} stored Stored consent record, or null.
 */
function startPage(stored) {
	const listeners = {};
	const window = {
		dataLayer: [],
		addEventListener: (type, callback) => {
			listeners[type] = callback;
		},
		tuedionGcmConfig: {
			enabled: true,
			mapping: {
				ad_storage: 'marketing',
				analytics_storage: 'analytics',
				security_storage: 'necessary',
			},
			cookieName: 'cc_cookie',
			revision: 1,
			categoryServices: {
				necessary: [],
				analytics: ['google-analytics'],
				marketing: ['google-ads'],
			},
			adServices: ['google-ads'],
			analyticsServices: ['google-analytics'],
		},
	};
	const cookie = stored
		? 'cc_cookie=' + encodeURIComponent(JSON.stringify(stored))
		: '';
	const context = { window, document: { cookie } };
	vm.createContext(context);
	const run = (file) =>
		vm.runInContext(
			fs.readFileSync(path.join(JS_DIR, file), 'utf8'),
			context,
			{ filename: file }
		);

	run('consent-scope.js');

	// The same steps as the head script in class-consent-mode-v2.php.
	const scope = window.tdccConsentScope;
	const cfg = window.tuedionGcmConfig;
	const consent = scope.read(cfg.cookieName, cfg.revision);
	if (consent) {
		const defs = scope.withEmbedServices(cfg.categoryServices);
		const signals = scope.gcmSignals(
			consent,
			cfg.mapping,
			defs,
			cfg.adServices,
			cfg.analyticsServices
		);
		const event = scope.updateEvent(
			consent,
			'early_head_restore',
			defs,
			signals
		);
		window.dataLayer.push(event);
		cfg.lastEventKey = scope.eventKey(event);
	}

	run('google-consent-mode.js');

	return {
		fire: (type, record) =>
			listeners[type]({ type, detail: { cookie: record } }),
		events: () =>
			window.dataLayer.filter(
				(item) => item.event === 'tuedion_consent_update'
			),
		updates: () =>
			window.dataLayer.filter(
				(item) => item[0] === 'consent' && item[1] === 'update'
			),
	};
}

test('a returning visitor gets one event per page view', () => {
	const page = startPage(ACCEPTED);
	// CookieConsent reports the stored record with its items in another order.
	page.fire('tuedion:consent', {
		...ACCEPTED,
		categories: ['analytics', 'necessary'],
	});

	assert.equal(page.events().length, 1);
	assert.equal(page.events()[0].source_event, 'early_head_restore');
	assert.equal(
		page.events()[0].consent_signals.analytics_storage,
		'granted'
	);
	assert.ok(page.updates().length > 0, 'the gtag updates stay');
});

test('a first choice gives one event, although two callbacks report it', () => {
	const page = startPage(null);
	assert.equal(page.events().length, 0);
	page.fire('tuedion:consent', ACCEPTED);
	page.fire('tuedion:consent', ACCEPTED);
	assert.equal(page.events().length, 1);
});

test('each change gives a new event, also back to an earlier choice', () => {
	const page = startPage(ACCEPTED);
	page.fire('tuedion:change', REJECTED);
	page.fire('tuedion:change', ACCEPTED);
	assert.deepEqual(
		page.events().map((item) => item.consent_signals.analytics_storage),
		['granted', 'denied', 'granted']
	);
});

test('a stored record that CookieConsent rejects is undone with an event', () => {
	const page = startPage(ACCEPTED);
	page.fire('tuedion:no-consent', null);
	const last = page.events().at(-1);
	assert.equal(page.events().length, 2);
	assert.equal(last.source_event, 'no_valid_consent');
	assert.equal(last.consent_signals.analytics_storage, 'denied');
});
