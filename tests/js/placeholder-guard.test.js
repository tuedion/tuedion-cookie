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
	closest() {
		return this.parent || null;
	}
}

function load() {
	const window = {};
	const context = { window, URL, URLSearchParams };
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
		assert.notEqual(
			guard.embedUrl('google-maps', url, BASE_URL),
			null,
			url
		);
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
		assert.equal(
			guard.embedUrl('google-maps', url, BASE_URL),
			null,
			url
		);
	}
	// Angle brackets and quotes in the query are percent-encoded.
	const encoded = guard.embedUrl(
		'google-maps',
		'https://www.google.com/maps?q=<img src=x>"',
		BASE_URL
	);
	assert.equal(/[<>"]/.test(encoded), false);
	// An http URL is upgraded to https.
	assert.equal(
		guard.embedUrl(
			'google-maps',
			'http://maps.google.com/maps?q=Izmir',
			BASE_URL
		),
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
	const left = el
		.getAttributeNames()
		.filter((n) => n.indexOf('data-iframe-') === 0);
	assert.deepEqual(left, []);
	assert.equal(el.getAttribute('class'), 'tdcc-managed');
	assert.equal(el.hasAttribute('data-autoscale'), true);
});

test('data-thumbnail: only i.ytimg.com for the same video, and only when thumbnails are on', () => {
	const guard = load();
	const own = 'https://i.ytimg.com/vi/' + VIDEO_ID + '/hqdefault.jpg';
	// With thumbnails on, the image of the video replaces another one.
	const cases = [
		[{ thumbnails: true }, own, own],
		[{ thumbnails: false }, own, null],
		[
			{ thumbnails: true },
			'http://localhost:8895/?tdcc-thumb-probe=1',
			own,
		],
		[
			{ thumbnails: true },
			'https://i.ytimg.com/vi/AAAAAAAAAAA/hqdefault.jpg',
			own,
		],
		[{ thumbnails: true }, own + "') ; background:url('x", own],
		[{ thumbnails: false }, 'https://other.test/x.jpg', null],
	];
	for (const [opts, value, kept] of cases) {
		const el = new FakeElement({
			'data-service': 'youtube',
			'data-id': VIDEO_ID,
			'data-thumbnail': value,
		});
		guard.guard(el, { ...opts, baseUrl: BASE_URL });
		assert.equal(el.getAttribute('data-thumbnail'), kept, value);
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
	const youtube = 'https://www.youtube.com/embed/' + VIDEO_ID;
	const noCookie = 'https://www.youtube-nocookie.com/embed/' + VIDEO_ID;
	const cases = [
		['youtube', VIDEO_ID, youtube],
		['youtube', youtube, youtube],
		['youtube', noCookie, noCookie],
		['youtube', 'x" onload="1', null],
		['youtube', VIDEO_ID + '?a=1', null],
		['youtube', youtube + '?autoplay=1', null],
		['youtube', 'https://www.youtube.com.evil.test/embed/' + VIDEO_ID, null],
		['youtube', 'javascript:1//' + youtube, null],
		['vimeo', '1084537', 'https://player.vimeo.com/video/1084537'],
		[
			'vimeo',
			'https://vimeo.com/showcase/5/embed',
			'https://vimeo.com/showcase/5/embed',
		],
		[
			'vimeo',
			'https://vimeo.com/event/5/embed/a1',
			'https://vimeo.com/event/5/embed/a1',
		],
		['vimeo', 'https://vimeo.com/log_in', null],
		['vimeo', '1084537/abc', null],
	];
	for (const [service, id, expected] of cases) {
		assert.equal(guard.embedUrl(service, id, BASE_URL), expected, id);
	}
	const el = new FakeElement({
		'data-service': 'youtube',
		'data-id': '../x',
	});
	assert.equal(guard.guard(el, OPTIONS), false);
	assert.equal(el.hasAttribute('data-service'), false);
});

test('guardAll: checks only the three embed services', () => {
	const guard = load();
	const bad = new FakeElement({
		'data-service': 'google-maps',
		'data-id': 'javascript:1',
	});
	const good = new FakeElement({
		'data-service': 'youtube',
		'data-id': VIDEO_ID,
	});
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

test('data-params: only documented player parameters stay', () => {
	const guard = load();
	const params = (service, value) =>
		guard.normalizeParams(service, value, BASE_URL);
	assert.equal(
		params('youtube', '?start=30&rel=0&si=abc&feature=oembed&v=x'),
		'start=30&rel=0'
	);
	assert.equal(
		params('youtube', 'list=PL_a-1&listType=playlist'),
		'list=PL_a-1&listType=playlist'
	);
	assert.equal(
		params('vimeo', 'h=0a1b2c&dnt=1&utm_source=x'),
		'h=0a1b2c&dnt=1'
	);
	// No fragment, no second address, no markup.
	assert.equal(params('youtube', 'start=1#x'), '');
	assert.equal(params('youtube', 'hl="><img>&end=5'), 'end=5');
	assert.equal(params('youtube', 'hl=' + 'a'.repeat(201)), '');
	// "origin" opens the player API for that site.
	assert.equal(
		params('youtube', 'enablejsapi=1&origin=https://evil.test'),
		'enablejsapi=1'
	);
	assert.equal(
		params('youtube', 'origin=https%3A%2F%2Fexample.test'),
		'origin=https%3A%2F%2Fexample.test'
	);
	// A map address is complete. Names of object properties are not parameters.
	assert.equal(params('google-maps', 'start=1'), '');
	assert.equal(params('youtube', 'constructor=1&=1&__proto__=2'), '');

	const el = new FakeElement({
		'data-service': 'youtube',
		'data-id': VIDEO_ID,
		'data-params': 'si=1',
	});
	guard.guard(el, OPTIONS);
	assert.equal(el.hasAttribute('data-params'), false);
});

test('Google Maps: fixed domain list, the same in PHP and JS', () => {
	const guard = load();
	const id = (url, domains) =>
		guard.embedUrl('google-maps', url, BASE_URL, domains);
	const php = fs.readFileSync(
		path.join(
			__dirname,
			'../../includes/Consent/class-iframe-enforcer.php'
		),
		'utf8'
	);
	const list = (source, end) =>
		source
			.slice(source.indexOf('const GOOGLE_DOMAINS = '))
			.split(end)[0]
			.match(/'[^']*'/g)
			.map((part) => part.slice(1, -1))
			.join('')
			.split(' ');
	const phpList = list(php, ';');
	assert.equal(phpList.length, 187);
	assert.deepEqual(list(fs.readFileSync(SOURCE, 'utf8'), '.split'), phpList);
	for (const domain of phpList) {
		const url = 'https://www.google.' + domain + '/maps/embed?pb=1';
		assert.equal(id(url), url);
	}
	for (const domain of ['xy', 'co.zz', 'com.evil.test', 'dev', 'co']) {
		assert.equal(id('https://www.google.' + domain + '/maps'), null);
	}
	assert.equal(id('https://www.maps.google.de/maps'), null);
	// The filter tuedion_cookie_google_maps_domains replaces the list.
	assert.equal(id('https://www.google.de/maps', ['google.com']), null);
	assert.equal(
		id('https://maps.proxy.test/maps', ['proxy.test']),
		'https://maps.proxy.test/maps'
	);
});

test('other services: only an address on one of their hosts passes', () => {
	const guard = load();
	const embeds = { spotify: { label: 'Spotify', hosts: ['open.spotify.com'] } };
	const address = (value, service = 'spotify') =>
		guard.embedUrl(service, value, BASE_URL, undefined, embeds);
	const track = 'https://open.spotify.com/embed/track/1?theme=0';
	assert.equal(address(track), track);
	assert.equal(address('http:' + track.slice(6)), track);
	assert.equal(address(track.slice(6)), track);
	assert.equal(
		address('https://a.open.spotify.com/x'),
		'https://a.open.spotify.com/x'
	);
	for (const bad of [
		'https://notopen.spotify.com/x',
		'https://open.spotify.com.evil.test/x',
		'https://user@open.spotify.com/x',
		'javascript:alert(1)',
		'data:text/html,x',
		'/embed/track/1',
		'',
	]) {
		assert.equal(address(bad), null, bad);
	}
	assert.equal(address(track, 'unknown'), null);
	assert.equal(address(track, 'toString'), null);

	const el = new FakeElement({
		'data-service': 'spotify',
		'data-id': track,
		'data-params': 'autoplay=1',
		'data-iframe-srcdoc': 'x',
		'data-thumbnail': 'https://i.scdn.co/1.jpg',
	});
	assert.equal(guard.guard(el, { ...OPTIONS, embeds }), true);
	assert.deepEqual(el.getAttributeNames(), ['data-service', 'data-id']);
	// Without the list from the server, the element is not an embed.
	assert.equal(guard.guard(el, OPTIONS), false);
	assert.equal(el.getAttribute('data-service'), 'spotify');
});

test('a placeholder in a label loses its role', () => {
	const guard = load();
	const el = new FakeElement({
		'data-service': 'youtube',
		'data-id': VIDEO_ID,
	});
	el.parent = {};
	assert.equal(guard.guard(el, OPTIONS), false);
	assert.equal(el.hasAttribute('data-service'), false);
});

test('a second run changes nothing', () => {
	const guard = load();
	const el = new FakeElement({
		'data-service': 'youtube',
		'data-id': VIDEO_ID,
		'data-params': 'channel=UC1&clip=a&clipt=b&si=x',
	});
	const opts = { thumbnails: true, baseUrl: BASE_URL };
	guard.guard(el, opts);
	const once = [...el.attributes];
	assert.equal(el.getAttribute('data-params'), 'channel=UC1&clip=a&clipt=b');
	assert.equal(guard.guard(el, opts), true);
	assert.deepEqual([...el.attributes], once);
});
