/**
 * Unit tests for assets/public/js/consent-scope.js.
 *
 * Run: npm test (node --test, no extra packages).
 * The file is loaded in a VM context with a small window and document stub.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const SOURCE = path.join(
	__dirname,
	'..',
	'..',
	'assets',
	'public',
	'js',
	'consent-scope.js'
);
const MINIFIED = path.join(
	__dirname,
	'..',
	'..',
	'assets',
	'public',
	'js',
	'consent-mode-head.min.js'
);

function load(file, cookie) {
	const store = {};
	const window = {
		localStorage: {
			getItem: (k) => (k in store ? store[k] : null),
			setItem: (k, v) => {
				store[k] = String(v);
			},
		},
	};
	const context = {
		window,
		document: { cookie: cookie || '' },
	};
	vm.createContext(context);
	vm.runInContext(fs.readFileSync(file, 'utf8'), context, { filename: file });
	return { scope: window.tdccConsentScope, window, context };
}

// Default plugin setup: marketing has the Facebook Pixel, analytics has GA4.
const DEFINED = {
	necessary: [],
	functionality: [],
	analytics: ['google-analytics'],
	marketing: ['facebook-pixel'],
};
const MAPPING = {
	ad_storage: 'marketing',
	ad_user_data: 'marketing',
	ad_personalization: 'marketing',
	analytics_storage: 'analytics',
	functionality_storage: 'functionality',
	personalization_storage: 'functionality',
	security_storage: 'necessary',
};
const ALL_CATEGORIES = ['necessary', 'functionality', 'analytics', 'marketing'];
// Default of the "Google Advertising Services" setting.
const AD_SERVICES = ['google-ads'];
const AD_SIGNALS = ['ad_storage', 'ad_user_data', 'ad_personalization'];
// Default of the "Google Analytics Services" setting.
const ANALYTICS_SERVICES = ['google-analytics'];
// Analytics with a second, non-Google tool.
const DEFINED_WITH_HOTJAR = { ...DEFINED, analytics: ['google-analytics', 'hotjar'] };

for (const [label, file] of [
	['source', SOURCE],
	['minified build', MINIFIED],
]) {
	test(label + ': only YouTube accepted keeps every ad signal denied', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED);
		// What CookieConsent stores after acceptService(['youtube'], 'marketing').
		const consent = scope.normalize({
			categories: ['necessary', 'marketing'],
			services: { marketing: ['youtube'] },
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		assert.equal(signals.ad_storage, 'denied');
		assert.equal(signals.ad_user_data, 'denied');
		assert.equal(signals.ad_personalization, 'denied');
		assert.equal(signals.analytics_storage, 'denied');
		assert.equal(signals.security_storage, 'granted');
		assert.deepEqual([...scope.wholeCategories(consent, defs)], ['necessary']);
		assert.equal(scope.isServiceAccepted(consent, 'marketing', 'youtube'), true);
		assert.equal(
			scope.isServiceAccepted(consent, 'marketing', 'facebook-pixel'),
			false
		);
		assert.equal(scope.isServiceAccepted(consent, 'marketing', 'vimeo'), false);
		assert.equal(scope.allowsCategoryScripts(consent, 'marketing', defs), false);
	});

	test(label + ': every embed unlocked one by one still keeps ad signals denied', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED);
		const consent = scope.normalize({
			categories: ['necessary', 'marketing'],
			services: { marketing: ['youtube', 'vimeo', 'google-maps'] },
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		assert.equal(signals.ad_storage, 'denied');
		assert.equal(scope.allowsCategoryScripts(consent, 'marketing', defs), false);
	});

	test(label + ': an embed that the site owner put into another category grants no signal', () => {
		const { scope } = load(file);
		for (const embed of ['youtube', 'vimeo', 'google-maps']) {
			for (const category of ['functionality', 'analytics']) {
				const defs = scope.withEmbedServices({
					...DEFINED,
					[category]: [...DEFINED[category], embed],
				});
				assert.deepEqual(
					Object.keys(defs).filter((id) => defs[id].includes(embed)),
					[category],
					embed
				);
				const signals = scope.gcmSignals(
					scope.normalize({
						categories: ['necessary', category],
						services: { [category]: [embed] },
					}),
					MAPPING,
					defs,
					AD_SERVICES,
					ANALYTICS_SERVICES
				);
				for (const signal of Object.keys(MAPPING)) {
					assert.equal(
						signals[signal],
						signal === 'security_storage' ? 'granted' : 'denied',
						embed + ' in ' + category + ': ' + signal
					);
				}
			}
		}
	});

	test(label + ': only the Meta Pixel accepted keeps every ad signal denied', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED);
		const consent = scope.normalize({
			categories: ['necessary', 'marketing'],
			services: { marketing: ['facebook-pixel'] },
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		for (const signal of AD_SIGNALS) {
			assert.equal(signals[signal], 'denied', signal);
		}
		assert.equal(signals.analytics_storage, 'denied');
		assert.equal(scope.isServiceAccepted(consent, 'marketing', 'youtube'), false);
		assert.deepEqual([...scope.wholeCategories(consent, defs)], ['necessary']);
	});

	test(label + ': an accepted Google advertising service grants the ad signals', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices({
			...DEFINED,
			marketing: ['facebook-pixel', 'google-ads'],
		});
		const consent = scope.normalize({
			categories: ['necessary', 'marketing'],
			services: { marketing: ['google-ads'] },
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		for (const signal of AD_SIGNALS) {
			assert.equal(signals[signal], 'granted', signal);
		}
		assert.equal(signals.analytics_storage, 'denied');
		// Without a Google advertising service list, only the whole category grants them.
		const none = scope.gcmSignals(consent, MAPPING, defs);
		assert.equal(none.ad_storage, 'denied');
	});

	test(label + ': a Google advertising service in another category still grants the ad signals', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices({
			...DEFINED,
			analytics: ['google-analytics', 'google-ads'],
		});
		const consent = scope.normalize({
			categories: ['necessary', 'analytics'],
			services: { analytics: ['google-ads'] },
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		assert.equal(signals.ad_storage, 'granted');
	});

	test(label + ': the whole marketing category grants the ad signals', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED);
		// What the category switch in the preferences window stores.
		const consent = scope.normalize({
			categories: ['necessary', 'marketing'],
			services: {
				marketing: ['facebook-pixel', 'google-maps', 'youtube', 'vimeo'],
			},
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		for (const signal of AD_SIGNALS) {
			assert.equal(signals[signal], 'granted', signal);
		}
		assert.deepEqual(
			[...scope.wholeCategories(consent, defs)],
			['necessary', 'marketing']
		);
	});

	test(label + ': Accept all grants every signal and every category', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED);
		const consent = scope.normalize({
			categories: ALL_CATEGORIES,
			services: {
				necessary: [],
				functionality: [],
				analytics: ['google-analytics'],
				marketing: ['facebook-pixel', 'google-maps', 'youtube', 'vimeo'],
			},
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		for (const signal of Object.keys(MAPPING)) {
			assert.equal(signals[signal], 'granted', signal);
		}
		for (const category of ALL_CATEGORIES) {
			assert.equal(
				scope.allowsCategoryScripts(consent, category, defs),
				true,
				category
			);
		}
	});

	test(label + ': only Hotjar accepted keeps analytics_storage denied', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED_WITH_HOTJAR);
		const consent = scope.normalize({
			categories: ['necessary', 'analytics'],
			services: { analytics: ['hotjar'] },
		});
		const signals = scope.gcmSignals(
			consent,
			MAPPING,
			defs,
			AD_SERVICES,
			ANALYTICS_SERVICES
		);
		assert.equal(signals.analytics_storage, 'denied');
		for (const signal of AD_SIGNALS) {
			assert.equal(signals[signal], 'denied', signal);
		}
		assert.equal(scope.isServiceAccepted(consent, 'analytics', 'hotjar'), true);
		assert.deepEqual([...scope.wholeCategories(consent, defs)], ['necessary']);
	});

	test(label + ': an accepted Google analytics service grants analytics_storage', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED_WITH_HOTJAR);
		const consent = scope.normalize({
			categories: ['necessary', 'analytics'],
			services: { analytics: ['google-analytics'] },
		});
		const signals = scope.gcmSignals(
			consent,
			MAPPING,
			defs,
			AD_SERVICES,
			ANALYTICS_SERVICES
		);
		assert.equal(signals.analytics_storage, 'granted');
		assert.equal(signals.ad_storage, 'denied');
		assert.equal(signals.functionality_storage, 'denied');
		// Without a Google analytics service list, only the whole category grants it.
		const none = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES);
		assert.equal(none.analytics_storage, 'denied');
	});

	test(label + ': the whole analytics category grants analytics_storage', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED_WITH_HOTJAR);
		const consent = scope.normalize({
			categories: ['necessary', 'analytics'],
			services: { analytics: ['google-analytics', 'hotjar'] },
		});
		const signals = scope.gcmSignals(
			consent,
			MAPPING,
			defs,
			AD_SERVICES,
			[]
		);
		assert.equal(signals.analytics_storage, 'granted');
		assert.deepEqual(
			[...scope.wholeCategories(consent, defs)],
			['necessary', 'analytics']
		);
	});

	test(label + ': a category without services follows the category', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED);
		const consent = scope.normalize({
			categories: ['necessary', 'functionality'],
			services: { functionality: [] },
		});
		const signals = scope.gcmSignals(consent, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		assert.equal(signals.functionality_storage, 'granted');
		assert.equal(signals.personalization_storage, 'granted');
		assert.equal(signals.ad_storage, 'denied');
	});

	test(label + ': marketing with only embed services needs Accept all', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices({
			necessary: [],
			analytics: [],
			marketing: [],
		});
		const onlyEmbeds = scope.normalize({
			categories: ['necessary', 'marketing'],
			services: { marketing: ['youtube', 'vimeo', 'google-maps'] },
		});
		assert.equal(
			scope.gcmSignals(onlyEmbeds, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES).ad_storage,
			'denied'
		);
		const all = scope.normalize({
			categories: ['necessary', 'analytics', 'marketing'],
			services: {
				analytics: [],
				marketing: ['youtube', 'vimeo', 'google-maps'],
			},
		});
		assert.equal(scope.gcmSignals(all, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES).ad_storage, 'granted');
	});

	test(label + ': no consent denies everything except security', () => {
		const { scope } = load(file);
		const defs = scope.withEmbedServices(DEFINED);
		const signals = scope.gcmSignals(null, MAPPING, defs, AD_SERVICES, ANALYTICS_SERVICES);
		assert.equal(signals.security_storage, 'granted');
		assert.equal(signals.ad_storage, 'denied');
		assert.equal(signals.analytics_storage, 'denied');
	});

	test(label + ': read() checks the revision', () => {
		const value = encodeURIComponent(
			JSON.stringify({
				categories: ['necessary', 'marketing'],
				services: { marketing: ['youtube'] },
				revision: 1,
			})
		);
		const { scope } = load(file, 'other=1; cc_cookie=' + value);
		assert.equal(scope.read('cc_cookie', 2), null);
		const consent = scope.read('cc_cookie', 1);
		assert.deepEqual([...consent.categories], ['necessary', 'marketing']);
		assert.deepEqual([...consent.services.marketing], ['youtube']);
		assert.equal(scope.read('missing_cookie', 1), null);
	});

	test(label + ': read() ignores a localStorage record after its expirationTime', () => {
		const record = {
			categories: ['necessary', 'analytics'],
			services: { analytics: ['google-analytics'] },
			revision: 1,
		};
		const expired = JSON.stringify({ ...record, expirationTime: Date.now() - 1000 });
		const valid = JSON.stringify({ ...record, expirationTime: Date.now() + 60000 });

		// localStorage: the same rule as CookieConsent (no expirationTime counts as expired).
		let loaded = load(file);
		loaded.window.localStorage.setItem('cc_cookie', expired);
		assert.equal(loaded.scope.read('cc_cookie', 1), null);
		loaded = load(file);
		loaded.window.localStorage.setItem('cc_cookie', JSON.stringify(record));
		assert.equal(loaded.scope.read('cc_cookie', 1), null);
		loaded = load(file);
		loaded.window.localStorage.setItem('cc_cookie', valid);
		assert.notEqual(loaded.scope.read('cc_cookie', 1), null);

		// Cookie: the browser ends the cookie, so expirationTime is not checked.
		loaded = load(file, 'cc_cookie=' + encodeURIComponent(expired));
		assert.notEqual(loaded.scope.read('cc_cookie', 1), null);
	});

	test(label + ': an optional embed neither opens nor closes its category', () => {
		const { scope, window } = load(file);
		window.tuedionCookieConfig = { embeds: { 'own-player': {} } };
		const defs = scope.withEmbedServices({
			...DEFINED,
			marketing: ['facebook-pixel', 'spotify', 'own-player'],
		});
		const consent = (services) => ({
			categories: ['necessary', 'marketing'],
			services: { marketing: services },
		});
		// "Accept all" on a page without the optional embeds.
		const all = ['facebook-pixel', 'google-maps', 'youtube', 'vimeo'];
		assert.equal(
			scope.allowsCategoryScripts(consent(all), 'marketing', defs),
			true
		);
		assert.equal(
			scope.allowsCategoryScripts(
				consent(['spotify', 'own-player', 'youtube']),
				'marketing',
				defs
			),
			false
		);
		for (const embed of ['spotify', 'own-player']) {
			assert.equal(
				scope.categoryGrantsSignals(consent([embed]), 'marketing', defs),
				false,
				embed
			);
		}
		assert.equal(
			scope.categoryGrantsSignals(
				consent(['facebook-pixel']),
				'marketing',
				defs
			),
			true
		);
	});

	test(
		label + ': createQueue() keeps the order when it is called again',
		() => {
			const { scope } = load(file);
			const started = [];
			const waiting = [];
			const items = ['library', 'user', 'last'].map((el) => ({
				el,
				category: 'marketing',
				done: false,
			}));
			const run = scope.createQueue(
				items,
				() => true,
				(el, done) => {
					started.push(el);
					waiting.push(done);
				}
			);
			// CookieConsent reports the first consent twice: onFirstConsent and onConsent.
			run();
			run();
			assert.deepEqual(started, ['library']);
			waiting.shift()();
			assert.deepEqual(started, ['library', 'user']);
			waiting.shift()();
			waiting.shift()();
			run();
			assert.deepEqual(started, ['library', 'user', 'last']);
		}
	);

	test(
		label + ': createQueue() follows the consent and skips a broken item',
		() => {
			const { scope } = load(file);
			const allowed = new Set(['analytics']);
			const started = [];
			const run = scope.createQueue(
				[
					{ el: 'ad', category: 'marketing', done: false },
					{ el: 'broken', category: 'analytics', done: false },
					{ el: 'stats', category: 'analytics', done: false },
				],
				(category) => allowed.has(category),
				(el, done) => {
					if (el === 'broken') {
						throw new Error('broken');
					}
					started.push(el);
					done();
				}
			);
			run();
			assert.deepEqual(started, ['stats']);
			allowed.add('marketing');
			run();
			assert.deepEqual(started, ['stats', 'ad']);
		}
	);

	test(label + ': withEmbedServices() does not change its input', () => {
		const { scope } = load(file);
		const input = { marketing: ['facebook-pixel'] };
		const result = scope.withEmbedServices(input);
		assert.deepEqual(input, { marketing: ['facebook-pixel'] });
		assert.deepEqual(
			[...result.marketing],
			['facebook-pixel', 'google-maps', 'youtube', 'vimeo']
		);
	});
}
