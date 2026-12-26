/**
 * Unit tests for the live preview in assets/admin/js/admin.js: colors, texts and rows of the buttons.
 *
 * Run: npm test (node --test, no extra packages).
 * The file runs in a VM context with a small stand-in for jQuery. It keeps the elements that the preview
 * creates, with their HTML, styles and children. Every other jQuery method does nothing.
 */

'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const ADMIN_JS = path.join(
	__dirname,
	...['..', '..', 'assets', 'admin', 'js', 'admin.js']
);
const LAYOUTS = require('./banner-layouts.json');

const COLORS = {
	'#btn_primary_bg': '#112233',
	'#btn_primary_color': '#fefefe',
	'#btn_secondary_bg': '#ddeeff',
	'#btn_secondary_color': '#445566',
	'#border_color': '#abcdef',
};
const PRIMARY = {
	'background-color': '#112233',
	'border-color': '#112233',
	color: '#fefefe',
};
const SECONDARY = {
	'background-color': '#ddeeff',
	'border-color': '#abcdef',
	color: '#445566',
};
const TEXTS = { acceptAll: 'accept', reject: 'reject', manage: 'manage' };

/**
 * Open the editor and render the preview.
 *
 * @param {Object}  options                Options.
 * @param {boolean} options.hasEqualWeight State of the setting "Equal Button Weight".
 * @param {string}  options.layout         Layout of the banner.
 * @param {string}  options.device         Button of the toolbar to click: desktop, tablet or mobile.
 * @param {string}  options.view           Button of the toolbar to click: banner or preferences.
 * @param {string}  options.lang           Button of the toolbar to click: en or tr.
 * @param {Object}  options.texts          Texts of the site by language.
 * @return {Object} The element that holds the preview.
 */
function render({
	hasEqualWeight = true,
	layout = 'box',
	device,
	view,
	lang,
	texts,
}) {
	const values = { ...COLORS, '#banner_layout': layout };
	const checked = {
		'#equal_weight_buttons': hasEqualWeight,
		'#show_reject_button': true,
		'#show_manage_button': true,
	};
	const clicks = {};
	const stage = { children: [] };
	const escape = (text) =>
		String(text)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;');
	const $ = (target) => {
		const node =
			target === '#tdcc-sandbox-modal-container'
				? stage
				: { html: target, styles: {}, children: [] };
		let content = '';
		const known = {
			node,
			length: 1,
			ready: (callback) => callback(),
			val: () => values[target] || '',
			is: () => Boolean(checked[target]),
			data: (name) => target[name],
			on: (name, callback) => {
				clicks[target] = callback;
				return element;
			},
			empty: () => {
				node.children = [];
				return element;
			},
			append: (child) => {
				node.children.push(child.node || { html: child, children: [] });
				return element;
			},
			text: (value) => {
				content = escape(value);
				return element;
			},
			html: () => content,
			css: (styles) => {
				Object.assign(node.styles, styles);
				return element;
			},
		};
		const element = new Proxy(known, {
			get: (methods, name) =>
				name in methods ? methods[name] : () => element,
		});
		return element;
	};
	vm.runInNewContext(fs.readFileSync(ADMIN_JS, 'utf8'), {
		window: {
			location: { hash: '' },
			tuedionCookieAdminData: { previewTexts: texts },
		},
		jQuery: $,
		document: { getElementById: () => null },
	});
	Object.entries({ view, lang, device }).forEach(([name, value]) => {
		if (value) {
			const button = `.tdcc-preview-toolbar [data-${name}]`;
			clicks[button].call({ [name]: value });
		}
	});
	return stage;
}

/**
 * Give an element and everything in it, in the order of the page.
 *
 * @param {Object} node Element.
 * @return {Object[]} Elements.
 */
const all = (node) => [node, ...node.children.flatMap(all)];

/**
 * Give the HTML of the preview.
 *
 * @param {Object} stage Result of render().
 * @return {string} HTML.
 */
const htmlOf = (stage) =>
	all(stage)
		.map((node) => node.html || '')
		.join('\n');

/**
 * Give the text of a button, or nothing for another element.
 *
 * @param {Object} node Element.
 * @return {string|undefined} Text.
 */
const buttonText = (node) =>
	(/^<button.*>(.*)<\/button>$/.exec(node.html || '') || [])[1];

/**
 * Give the styles of a button.
 *
 * @param {Object} stage Result of render().
 * @param {string} text  Text of the button.
 * @return {Object} Styles.
 */
const stylesOf = (stage, text) => ({
	...all(stage).find((node) => buttonText(node) === text).styles,
});

/**
 * Give the rows of buttons that the browser makes of the flex boxes.
 *
 * @param {Object} node Button or flex box.
 * @return {string[]} Rows, each with the texts of its buttons.
 */
function rowsOf(node) {
	const text = buttonText(node);
	if (text) {
		return [text];
	}
	const rows = node.children.map(rowsOf);
	if (node.styles['flex-direction'] === 'column') {
		return rows.flat();
	}
	assert.equal(node.styles['flex-direction'], 'row');
	assert.ok(
		rows.every((row) => row.length === 1),
		'A row holds no column'
	);
	return [rows.flat().join(' ')];
}

test('With equal button weight, the preview shows the reject button in the colors of the accept button', () => {
	const stage = render({ hasEqualWeight: true });
	assert.deepEqual(stylesOf(stage, 'Accept All'), PRIMARY);
	assert.deepEqual(stylesOf(stage, 'Reject Non-Essential'), PRIMARY);
	assert.deepEqual(stylesOf(stage, 'Manage Preferences'), SECONDARY);
});

test('Without equal button weight, the preview shows the reject button in the secondary colors', () => {
	const stage = render({ hasEqualWeight: false });
	assert.deepEqual(stylesOf(stage, 'Accept All'), PRIMARY);
	assert.deepEqual(stylesOf(stage, 'Reject Non-Essential'), SECONDARY);
	assert.deepEqual(stylesOf(stage, 'Manage Preferences'), SECONDARY);
});

test('The preview shows the texts of the site in the selected language', () => {
	const texts = {
		en: { bannerTitle: 'Our cookies', acceptAll: 'Fine' },
		tr: { bannerTitle: 'Bizim çerezler' },
	};
	const english = htmlOf(render({ texts }));
	assert.match(english, />Our cookies</);
	assert.match(english, />Fine</);
	assert.match(english, />Reject Non-Essential</, 'A missing text');
	const turkish = htmlOf(render({ texts, lang: 'tr' }));
	assert.match(turkish, />Bizim çerezler</);
	assert.doesNotMatch(turkish, /Our cookies/);
	assert.match(turkish, />Tümünü Kabul Et</, 'A missing text');
});

test('HTML in a text of the site is shown as text', () => {
	const attack = '<img src=x onerror=alert(1)>';
	const keys = {
		banner: ['bannerTitle', 'bannerDesc', 'acceptAll', 'reject', 'manage'],
		preferences: [
			'prefTitle',
			'prefDesc',
			'prefSave',
			'catNecessary',
			'catAnalytics',
			'catMarketing',
		],
	};
	Object.entries(keys).forEach(([view, names]) => {
		names.forEach((name) => {
			const html = htmlOf(
				render({ view, texts: { en: { [name]: attack } } })
			);
			assert.doesNotMatch(html, /<img/, name);
			assert.match(html, /&lt;img src=x onerror=alert\(1\)&gt;/, name);
		});
	});
});

['desktop', 'tablet', 'mobile'].forEach((device) => {
	Object.entries(LAYOUTS[device]).forEach(([layout, rows]) => {
		test(`The preview places the buttons as the real banner: ${layout}, ${device}`, () => {
			[true, false].forEach((hasEqualWeight) => {
				const stage = render({
					layout,
					device,
					hasEqualWeight,
					texts: { en: TEXTS },
				});
				const box = all(stage).find((node) =>
					/class="tdcc-mock-btns"/.test(node.html || '')
				);
				assert.deepEqual(rowsOf(box), rows);
			});
		});
	});
});
