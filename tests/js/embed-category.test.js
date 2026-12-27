/**
 * Unit tests for the rule "YouTube, Vimeo and Google Maps wait for the category that the site owner gave them".
 *
 * Run: npm test (node --test, no extra packages).
 * bootstrap.js and elementor-bridge.js run in a VM context with a stand-in for CookieConsent and IframeManager.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const JS_DIR = path.join(__dirname, '..', '..', 'assets', 'public', 'js');
const EMBEDS = ['google-maps', 'youtube', 'vimeo'];
const CATEGORIES = ['necessary', 'functionality', 'analytics', 'marketing'];

/**
 * Open a page of a site.
 *
 * @param {Object.<string, string[]>} services   Services that the site owner set up, by category.
 * @param {string[]}                  categories Categories of the site.
 * @param {Object}                    extra      Other entries of the category list.
 * @param {boolean}                   isOld      Whether a page cache kept the page from before version 1.6.4.
 */
function openPage(services = {}, categories = CATEGORIES, extra = {}, isOld = false) {
	const config = { cookie: { name: 'cc_cookie' }, revision: 1, categories: { ...extra } };
	if (!isOld) {
		config.embedsFollowCategory = true;
	}
	categories.forEach((id) => {
		config.categories[id] = { services: {} };
		(services[id] || []).forEach((service) => {
			config.categories[id].services[service] = { label: service };
		});
	});
	let given = config;
	let record = { acceptedCategories: ['necessary'], acceptedServices: {} };
	const opened = new Set();
	const players = [];
	const window = {
		location: { hostname: 'site.test', protocol: 'https:', href: '' },
		tuedionCookieConfig: config,
		addEventListener: () => {},
		dispatchEvent: () => {},
		CookieConsent: {
			run: (runConfig) => {
				given = runConfig;
			},
			validConsent: () => true,
			getCookie: () => null,
			setCookieData: () => {},
			getUserPreferences: () => record,
		},
		tdccIframeManager: {
			acceptService: (service) => opened.add(service),
			rejectService: (service) => opened.delete(service),
		},
		elementorFrontend: {
			utils: {
				youtube: { insertAPI: () => players.push('youtube') },
				vimeo: { insertAPI: () => players.push('vimeo') },
			},
		},
	};
	const context = {
		window,
		console,
		document: {
			cookie: '',
			readyState: 'complete',
			body: {},
			documentElement: {},
			addEventListener: () => {},
			querySelector: () => null,
			querySelectorAll: () => [],
			getElementById: () => null,
		},
		setTimeout: (callback) => callback(),
		clearTimeout: () => {},
		setInterval: () => 0,
		clearInterval: () => {},
		CustomEvent: class {},
	};
	vm.createContext(context);
	['consent-scope.js', 'bootstrap.js', 'elementor-bridge.js'].forEach((file) =>
		vm.runInContext(fs.readFileSync(path.join(JS_DIR, file), 'utf8'), context)
	);
	const servicesOf = (id) => Object.keys(given.categories[id].services || {});
	return {
		/** Categories whose list in the preferences window has the service. */
		listedIn: (service) =>
			Object.keys(given.categories).filter((id) =>
				servicesOf(id).includes(service)
			),
		/** Turn on these categories and no others, as the preferences window does. */
		accept: (...ids) => {
			record = {
				acceptedCategories: ['necessary', ...ids],
				acceptedServices: Object.fromEntries(
					ids.map((id) => [id, servicesOf(id)])
				),
			};
			window.TuedionCookie.syncIframes();
		},
		/** Whether the embed is open for the placeholder, for the public function and for Elementor. */
		isOpen: (service) => {
			const answers = [
				opened.has(service),
				window.TuedionCookie.isServiceAccepted(service),
			];
			if (window.elementorFrontend.utils[service]) {
				players.length = 0;
				window.elementorFrontend.utils[service].insertAPI();
				answers.push(players.length === 1);
			}
			assert.equal(new Set(answers).size, 1, service + ': ' + answers);
			return answers[0];
		},
		window,
	};
}

for (const service of EMBEDS) {
	const inFunctionality = () => openPage({ functionality: [service] });

	test(service + ' in functionality: only functionality accepted opens it', () => {
		const page = inFunctionality();
		assert.deepEqual(page.listedIn(service), ['functionality']);
		page.accept('functionality');
		assert.equal(page.isOpen(service), true);
	});

	test(service + ' in functionality: only marketing accepted keeps it closed', () => {
		const page = inFunctionality();
		page.accept('marketing');
		assert.equal(page.isOpen(service), false);
		// The two others stay in marketing.
		EMBEDS.filter((other) => other !== service).forEach((other) => {
			assert.deepEqual(page.listedIn(other), ['marketing']);
			assert.equal(page.isOpen(other), true);
		});
	});

	test(service + ' in functionality: both refused keeps it closed', () => {
		const page = inFunctionality();
		page.accept();
		assert.deepEqual(page.listedIn(service), ['functionality']);
		assert.equal(page.isOpen(service), false);
	});

	test(service + ' in functionality: a withdrawal closes it', () => {
		const page = inFunctionality();
		page.accept('functionality', 'marketing');
		assert.equal(page.isOpen(service), true);
		page.accept('marketing');
		assert.equal(page.isOpen(service), false);
	});

	test(service + ' without a setting: marketing opens it', () => {
		const page = openPage();
		assert.deepEqual(page.listedIn(service), ['marketing']);
		page.accept('functionality', 'analytics');
		assert.equal(page.isOpen(service), false);
		page.accept('marketing');
		assert.equal(page.isOpen(service), true);
	});

	test(service + ' after its category was deleted: marketing opens it', () => {
		const page = openPage({}, ['necessary', 'analytics', 'marketing']);
		assert.deepEqual(page.listedIn(service), ['marketing']);
		page.accept('analytics');
		assert.equal(page.isOpen(service), false);
		page.accept('marketing');
		assert.equal(page.isOpen(service), true);
	});

	test(service + ' in necessary: open without consent, like the other embeds', () => {
		const page = openPage({ necessary: [service] });
		page.accept();
		assert.deepEqual(page.listedIn(service), ['necessary']);
		assert.equal(page.isOpen(service), true);
	});
}

for (const service of EMBEDS) {
	for (const category of ['necessary', 'functionality']) {
		test(`${service} in ${category} on an old page from a cache: marketing opens it, as before`, () => {
			const page = openPage({ [category]: [service] }, CATEGORIES, {}, true);
			assert.equal(page.isOpen(service), false);
			page.accept('functionality');
			assert.equal(page.isOpen(service), false);
			page.accept('marketing');
			assert.equal(page.isOpen(service), true);
			assert.deepEqual(page.listedIn(service), ['marketing']);
		});
	}
}

test('the page tells the script that the embeds follow their category', () => {
	const source = fs.readFileSync(path.join(JS_DIR, '..', '..', '..', 'includes', 'Consent', 'class-frontend.php'), 'utf8');
	assert.match(source, /\$config\['embedsFollowCategory'\]\s*= true;/);
});

test('an empty category in the configuration stops nothing', () => {
	assert.equal(openPage({}, CATEGORIES, { empty: null }).isOpen('youtube'), false);
	assert.equal(openPage({}, CATEGORIES, { empty: null }, true).isOpen('youtube'), false);
});

test('isServiceAccepted() without a service answers no', () => {
	const page = openPage();
	page.accept('functionality', 'analytics', 'marketing');
	assert.equal(page.window.TuedionCookie.isServiceAccepted(), false);
	assert.equal(page.window.TuedionCookie.isServiceAccepted('youtube', 'analytics'), false);
});
