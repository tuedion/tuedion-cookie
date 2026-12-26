/**
 * Unit tests for the banner preview in assets/admin/js/admin.js.
 *
 * Run: npm test (node --test, no extra packages).
 * The file runs in a VM context with a small stand-in for jQuery. It keeps the styles of the elements that the
 * preview creates. Every other jQuery method does nothing.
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

/**
 * Render the banner preview.
 *
 * @param {boolean} hasEqualWeight State of the setting "Equal Button Weight".
 * @return {Object<string, Object>} Styles of each button by its text.
 */
function renderButtons(hasEqualWeight) {
	const buttons = {};
	const checked = {
		'#equal_weight_buttons': hasEqualWeight,
		'#show_reject_button': true,
		'#show_manage_button': true,
	};
	const $ = (target) => {
		let content = '';
		const known = {
			length: 1,
			ready: (callback) => callback(),
			val: () => COLORS[target] || '',
			is: () => Boolean(checked[target]),
			text: (value) => {
				content = value;
				return element;
			},
			html: () => content,
			css: (styles) => {
				const button = /^<button.*>(.*)<\/button>$/.exec(target);
				if (button) {
					buttons[button[1]] = { ...styles };
				}
				return element;
			},
		};
		const element = new Proxy(known, {
			get: (methods, name) =>
				name in methods ? methods[name] : () => element,
		});
		return element;
	};
	const window = { location: { hash: '' } };
	vm.runInNewContext(fs.readFileSync(ADMIN_JS, 'utf8'), {
		window,
		jQuery: $,
		document: { getElementById: () => null },
	});
	return buttons;
}

test('With equal button weight, the preview shows the reject button in the colors of the accept button', () => {
	const buttons = renderButtons(true);
	assert.deepEqual(buttons['Accept All'], PRIMARY);
	assert.deepEqual(buttons['Reject Non-Essential'], PRIMARY);
	assert.deepEqual(buttons['Manage Preferences'], SECONDARY);
});

test('Without equal button weight, the preview shows the reject button in the secondary colors', () => {
	const buttons = renderButtons(false);
	assert.deepEqual(buttons['Accept All'], PRIMARY);
	assert.deepEqual(buttons['Reject Non-Essential'], SECONDARY);
	assert.deepEqual(buttons['Manage Preferences'], SECONDARY);
});
