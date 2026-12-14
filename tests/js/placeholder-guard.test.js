/**
 * Unit tests for assets/public/js/placeholder-guard.js.
 *
 * Run: npm test (node --test, no extra packages).
 * The file is loaded in a VM context with a small element stub.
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
	'placeholder-guard.js'
);
const BASE_URL = 'https://example.test/post/';
const VIDEO_ID = 'M7lc1UVf-VE';

class FakeElement {
	constructor(attributes) {
		this.attributes = new Map(Object.entries(attributes));
	}
	getAttribute(name) {
		return this.attributes.has(name) ? this.attributes.get(name) : null;
	}
	setAttribute(name, value) {
		this.attributes.set(name, String(value));
	}
	removeAttribute(name) {
		this.attributes.delete(name);
	}
	hasAttribute(name) {
		return this.attributes.has(name);
	}
	getAttributeNames() {
		return [...this.attributes.keys()];
	}
}

function load() {
	const window = {};
	const context = { window, URL };
	vm.createContext(context);
	vm.runInContext(fs.readFileSync(SOURCE, 'utf8'), context, {
		filename: SOURCE,
	});
	return window.tdccPlaceholderGuard;
}

const OPTIONS = { thumbnails: false, baseUrl: BASE_URL };

test('data-title: markup becomes text, and a second run changes nothing', () => {
	const guard = load();
	const el = new FakeElement({
		'data-service': 'youtube',
		'data-id': VIDEO_ID,
		'data-title': '<img src=x onerror=window.tdccXssTitle=1>',
	});
	assert.equal(guard.guard(el, OPTIONS), true);
	const once = el.getAttribute('data-title');
	assert.equal(once.indexOf('<'), -1);
	assert.equal(once, '&lt;img src=x onerror=window.tdccXssTitle=1&gt;');
	guard.guard(el, OPTIONS);
	assert.equal(el.getAttribute('data-title'), once);
	// A plain title stays as it is.
	const plain = new FakeElement({
		'data-service': 'vimeo',
		'data-id': '1084537',
		'data-title': 'Tom & Jerry',
	});
	guard.guard(plain, OPTIONS);
	assert.equal(plain.getAttribute('data-title'), 'Tom & Jerry');
});

test('Maps data-id: a javascript: URL removes the placeholder role', () => {
	const guard = load();
	const el = new FakeElement({
		'data-service': 'google-maps',
		'data-id': 'javascript:parent.tdccXssMaps=1',
		'data-title': 'Map',
	});
	assert.equal(guard.guard(el, OPTIONS), false);
	assert.equal(el.hasAttribute('data-service'), false);
	assert.equal(el.hasAttribute('data-id'), false);
	assert.equal(el.getAttribute('data-tdcc-invalid-embed'), 'google-maps');
});

test('Maps data-id: only http(s) Google hosts with a /maps path pass', () => {
	const guard = load();
	const ok = [
		'https://www.google.com/maps/embed?pb=!1m18',
		'http://maps.google.com/maps?q=Izmir&output=embed',
		'//www.google.com/maps/embed?pb=x',
		'https://www.google.com.tr/maps/embed?pb=x',
		'https://www.google.de/maps/embed?pb=x',
		'https://www.google.co.uk/maps/d/embed?mid=x',
	];
	for (const url of ok) {
		assert.notEqual(guard.normalizeId('google-maps', url, BASE_URL), null, url);
	}
	const bad = [
		'javascript:alert(1)',
		'data:text/html,<script>1</script>',
		'https://evil.example/google.com/maps',
		'https://google.com.evil.example/maps',
		'https://user:pass@www.google.com/maps/embed',
		'https://www.google.com/search?q=maps',
		'https://www.google.com/mapsfoo',
		'https://www.google.xyz/maps/embed?pb=x',
		'https://www.google.info/maps/embed?pb=x',
		'',
	];
	for (const url of bad) {
		assert.equal(guard.normalizeId('google-maps', url, BASE_URL), null, url);
	}
	// Angle brackets and quotes in the query are percent-encoded.
	const encoded = guard.normalizeId(
		'google-maps',
		'https://www.google.com/maps?q=<img src=x>"',
		BASE_URL
	);
	assert.equal(/[<>"]/.test(encoded), false);
	// An http URL is upgraded to https.
	assert.equal(
		guard.normalizeId('google-maps', 'http://maps.google.com/maps?q=Izmir', BASE_URL),
		'https://maps.google.com/maps?q=Izmir'
	);
});

test('data-iframe-*: every such attribute is removed, others stay', () => {
	const guard = load();
	const el = new FakeElement({
		'data-service': 'vimeo',
		'data-id': '1084537',
		'data-iframe-srcdoc': '<script>parent.tdccXssSrcdoc=1</script>',
		'data-iframe-onmouseover': 'parent.x=1',
		'data-iframe-loading': 'lazy',
		'data-autoscale': '',
		class: 'tdcc-managed',
	});
	assert.equal(guard.guard(el, OPTIONS), true);
	const left = el.getAttributeNames().filter((n) => n.indexOf('data-iframe-') === 0);
	assert.deepEqual(left, []);
	assert.equal(el.getAttribute('class'), 'tdcc-managed');
	assert.equal(el.hasAttribute('data-autoscale'), true);
});

test('data-thumbnail: only i.ytimg.com for the same video, and only when thumbnails are on', () => {
	const guard = load();
	const own = 'https://i.ytimg.com/vi/' + VIDEO_ID + '/hqdefault.jpg';
	const cases = [
		[{ thumbnails: true }, own, true],
		[{ thumbnails: false }, own, false],
		[{ thumbnails: true }, 'http://localhost:8895/?tdcc-thumb-probe=1', false],
		[{ thumbnails: true }, 'https://i.ytimg.com/vi/AAAAAAAAAAA/hqdefault.jpg', false],
		[{ thumbnails: true }, own + "') ; background:url('x", false],
	];
	for (const [opts, value, kept] of cases) {
		const el = new FakeElement({
			'data-service': 'youtube',
			'data-id': VIDEO_ID,
			'data-thumbnail': value,
		});
		guard.guard(el, { ...opts, baseUrl: BASE_URL });
		assert.equal(el.hasAttribute('data-thumbnail'), kept, value);
	}
	const vimeo = new FakeElement({
		'data-service': 'vimeo',
		'data-id': '1084537',
		'data-thumbnail': 'https://i.vimeocdn.com/video/1.jpg',
	});
	guard.guard(vimeo, { thumbnails: true, baseUrl: BASE_URL });
	assert.equal(vimeo.hasAttribute('data-thumbnail'), false);
});

test('video IDs: YouTube needs 11 ID characters, Vimeo needs digits', () => {
	const guard = load();
	assert.equal(guard.normalizeId('youtube', VIDEO_ID), VIDEO_ID);
	assert.equal(guard.normalizeId('youtube', 'x" onload="1'), null);
	assert.equal(guard.normalizeId('youtube', VIDEO_ID + '?a=1'), null);
	assert.equal(guard.normalizeId('vimeo', '1084537'), '1084537');
	assert.equal(guard.normalizeId('vimeo', '1084537/abc'), null);
	const el = new FakeElement({ 'data-service': 'youtube', 'data-id': '../x' });
	assert.equal(guard.guard(el, OPTIONS), false);
	assert.equal(el.hasAttribute('data-service'), false);
});

test('guardAll: checks only the three embed services', () => {
	const guard = load();
	const bad = new FakeElement({
		'data-service': 'google-maps',
		'data-id': 'javascript:1',
	});
	const good = new FakeElement({ 'data-service': 'youtube', 'data-id': VIDEO_ID });
	const other = new FakeElement({
		'data-service': 'facebook-pixel',
		'data-id': 'javascript:1',
		'data-iframe-srcdoc': 'x',
	});
	const doc = { querySelectorAll: () => [bad, good, other] };
	assert.equal(guard.guardAll(doc, OPTIONS), 1);
	assert.equal(good.getAttribute('data-service'), 'youtube');
	assert.equal(other.getAttribute('data-id'), 'javascript:1');
	assert.equal(other.hasAttribute('data-iframe-srcdoc'), true);
});
