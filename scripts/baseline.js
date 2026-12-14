#!/usr/bin/env node
/**
 * Behaviour baseline for Tuedion Cookie.
 *
 * Records what the plugin outputs in a local wp-env site, so that a refactor
 * (for example the WordPress coding style conversion) can be checked against
 * the output from before the change. It uses only Node.js, Docker and git.
 *
 * Usage (from the plugin root, with "npx @wordpress/env start" running):
 *   node scripts/baseline.js dist [ref]          Copy the current tree (index included), or a git ref, to dist/tuedion-cookie.
 *   node scripts/baseline.js capture <label> [ref]
 *                                                Run "dist", reset the site, run every scenario,
 *                                                write scripts/baseline/out/<label>/. With a ref (for example HEAD),
 *                                                the work tree can change while the capture runs.
 *   node scripts/baseline.js compare <a> <b>     Compare two captures. Exit code 1 if they differ.
 *
 * Stage new files with "git add" first: "dist" copies tracked and staged files only.
 *
 * What is recorded (one file per item, after normalization of nonces, dates and random IDs):
 *   front-*   Public pages: banner config, blocked scripts and iframes, shortcodes, filter cases.
 *   admin-*   Every plugin admin page, logged in as administrator.
 *   ajax-*    Every AJAX action of the plugin (success and selected error paths).
 *   post-*    Admin-post exports (CSV, support report, translations).
 *   form-*    Every POST form on the plugin admin pages, submitted unchanged.
 *   wp-*      Options, cron events, tables and consent log rows, also after uninstall.
 *
 * Not recorded: the success path of "Update Cookie DB", because it downloads a
 * changing 1.2 MB file from GitHub. Its nonce check is recorded.
 */

'use strict';

const { execFileSync } = require('child_process');
const crypto = require('crypto');
const fs = require('fs');
const path = require('path');

const ROOT = path.resolve(__dirname, '..');
const OUT_ROOT = path.join(__dirname, 'baseline', 'out');
const DIST_DIR = path.join(ROOT, 'dist', 'tuedion-cookie');
const SITE = 'http://localhost:8895';
const ADMIN_USER = 'admin';
// capture installs the test site itself (wp core install), so the admin password is random
// for each run, lives only in memory and is never written to a file.
const ADMIN_PASS = crypto.randomBytes(18).toString('base64url');
const FIXED_UUID = '11111111-2222-4333-8444-555555555555';

const ADMIN_PAGES = [
	'tuedion-cookie',
	'tuedion-cookie-wizard',
	'tuedion-cookie-categories',
	'tuedion-cookie-experience',
	'tuedion-cookie-settings',
	'tuedion-cookie-logs',
	'tuedion-cookie-diagnostics',
	'tuedion-cookie-about',
];

// ---------------------------------------------------------------------------
// Small helpers
// ---------------------------------------------------------------------------

function sleep(ms) {
	return new Promise((resolve) => setTimeout(resolve, ms));
}

function run(cmd, args, options = {}) {
	return execFileSync(cmd, args, { encoding: 'utf8', maxBuffer: 64 * 1024 * 1024, ...options });
}

let cliContainer = null;
function cli() {
	if (cliContainer) {
		return cliContainer;
	}
	const names = run('docker', ['ps', '--format', '{{.Names}}']).split(/\r?\n/);
	cliContainer = names.find((n) => /^wp-env-tuedion-cookie-[0-9a-f]+-cli-1$/.test(n));
	if (!cliContainer) {
		throw new Error('The wp-env cli container of this plugin is not running. Run: npx @wordpress/env start');
	}
	return cliContainer;
}

/** Run WP-CLI in this plugin's own wp-env cli container. */
function wp(args, input) {
	const execArgs = ['exec', '-i', cli(), 'wp', ...args];
	return run('docker', execArgs, { input: input === undefined ? '' : input }).replace(/\r\n/g, '\n');
}

/** Run PHP that uses WordPress functions only (never plugin class names, which a refactor may rename). */
function wpEval(php) {
	return wp(['eval', php]);
}

function setOptionPath(option, keys, value) {
	const php = `$o = get_option(${JSON.stringify(option)}, array()); if (!is_array($o)) { $o = array(); }
$ref = &$o; foreach (json_decode(${JSON.stringify(JSON.stringify(keys))}, true) as $k) { if (!isset($ref[$k]) || !is_array($ref[$k])) { $ref[$k] = isset($ref[$k]) ? $ref[$k] : array(); } $ref = &$ref[$k]; }
$ref = json_decode(${JSON.stringify(JSON.stringify(value))}, true); unset($ref); update_option(${JSON.stringify(option)}, $o);`;
	wpEval(php);
}

/** Keep only lines about this plugin: WordPress core adds and removes one-time cron events on its own schedule. */
function pluginLines(text) {
	return text.split('\n').filter((l) => /tdcc|tuedion/i.test(l)).sort().join('\n') + '\n';
}

function setFixtureFlags(flags) {
	wpEval(`update_option('baseline_fixture_flags', json_decode(${JSON.stringify(JSON.stringify(flags))}, true));`);
}

// ---------------------------------------------------------------------------
// Normalization: remove values that change between two runs of the same code
// ---------------------------------------------------------------------------

const MONTHS = 'January|February|March|April|May|June|July|August|September|October|November|December|Jan|Feb|Mar|Apr|Jun|Jul|Aug|Sep|Oct|Nov|Dec';

function normalize(text) {
	return String(text)
		.replace(/\r\n/g, '\n')
		// UUIDs and scan IDs.
		.replace(/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/gi, '<UUID>')
		.replace(/scan_[a-z0-9]{6,32}/g, 'scan_<ID>')
		// Date and time forms.
		.replace(/\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?/g, '<DATETIME>')
		.replace(/\d{4}-\d{2}-\d{2}/g, '<DATE>')
		.replace(new RegExp(`\\b(?:${MONTHS}) \\d{1,2}, \\d{4}(?:,? (?:at )?\\d{1,2}:\\d{2}(?::\\d{2})? ?(?:am|pm|AM|PM)?)?`, 'g'), '<HUMANDATE>')
		.replace(/\b\d{1,2}:\d{2}(?::\d{2})? ?(?:am|pm|AM|PM)\b/g, '<TIME>')
		.replace(/\b1[6-9]\d{8}(?:\.\d+)?\b/g, '<TS>')
		// Nonces by context first: a nonce can be digits only, so the general rule below misses some.
		.replace(/((?:nonce|Nonce|NONCE)[\w-]*["']?\s*[:=]\s*["']?)[0-9a-f]{10}\b/g, '$1<NONCE>')
		.replace(/(name=["'][^"']*nonce[^"']*["'][^>]*?\bvalue=["'])[0-9a-f]{10}\b/gi, '$1<NONCE>')
		// Other nonces: 10 lowercase hex characters with at least one digit and one letter.
		.replace(/\b(?=[0-9a-f]{10}\b)(?=[0-9a-f]*[0-9])(?=[0-9a-f]*[a-f])[0-9a-f]{10}\b/g, '<NONCE>')
		// Hashes that include a timestamp or a random salt.
		.replace(/\b[0-9a-f]{32}\b/g, '<MD5>')
		.replace(/\b[0-9a-f]{64}\b/g, '<SHA256>')
		// Timings and memory figures.
		.replace(/\b\d+(?:\.\d+)?\s?(?:ms|MB|KB|kB|bytes|seconds|sec|s)\b/g, '<NUM><UNIT>')
		.replace(/[ \t]+$/gm, '');
}

// ---------------------------------------------------------------------------
// HTTP with a small cookie jar
// ---------------------------------------------------------------------------

class Client {
	constructor() {
		this.cookies = new Map();
	}

	cookieHeader() {
		return [...this.cookies].map(([k, v]) => `${k}=${v}`).join('; ');
	}

	store(res) {
		const list = typeof res.headers.getSetCookie === 'function' ? res.headers.getSetCookie() : [];
		for (const c of list) {
			const [pair] = c.split(';');
			const eq = pair.indexOf('=');
			const name = pair.slice(0, eq).trim();
			const value = pair.slice(eq + 1).trim();
			if (/expires=Thu, 01[- ]Jan[- ]1970/i.test(c) || value === 'deleted') {
				this.cookies.delete(name);
			} else {
				this.cookies.set(name, value);
			}
		}
	}

	async request(url, { method = 'GET', form = null, redirect = 'follow' } = {}) {
		// No keep-alive: a reused socket that Apache already closed makes fetch fail.
		const headers = { Cookie: this.cookieHeader(), Connection: 'close' };
		let body;
		if (form) {
			body = toForm(form);
			headers['Content-Type'] = 'application/x-www-form-urlencoded';
		}
		const target = url.startsWith('http') ? url : SITE + url;
		let res;
		try {
			res = await fetch(target, { method, headers, body, redirect });
		} catch (err) {
			if (method !== 'GET') {
				throw new Error(`${method} ${url}: ${err.cause ? err.cause.code || err.cause.message : err.message}`);
			}
			await sleep(1000);
			res = await fetch(target, { method, headers, body, redirect });
		}
		this.store(res);
		const text = await res.text();
		return { status: res.status, type: res.headers.get('content-type') || '', text };
	}

	async login() {
		this.cookies.set('wordpress_test_cookie', 'WP%20Cookie%20check');
		const res = await this.request('/wp-login.php', {
			method: 'POST',
			redirect: 'manual',
			form: { log: ADMIN_USER, pwd: ADMIN_PASS, 'wp-submit': 'Log In', testcookie: '1', redirect_to: SITE + '/wp-admin/' },
		});
		if (![...this.cookies.keys()].some((k) => k.startsWith('wordpress_logged_in_'))) {
			throw new Error(`Login failed (HTTP ${res.status}).`);
		}
	}
}

function toForm(obj) {
	const p = new URLSearchParams();
	for (const [k, v] of Object.entries(obj)) {
		if (Array.isArray(v)) {
			v.forEach((item) => p.append(k, item));
		} else if (v !== undefined && v !== null) {
			p.append(k, String(v));
		}
	}
	return p.toString();
}

// ---------------------------------------------------------------------------
// HTML form extraction (enough for WordPress admin forms)
// ---------------------------------------------------------------------------

function attr(tag, name) {
	const m = tag.match(new RegExp(`\\s${name}\\s*=\\s*("([^"]*)"|'([^']*)')`, 'i'));
	return m ? decodeEntities(m[2] !== undefined ? m[2] : m[3]) : null;
}

function decodeEntities(s) {
	return s
		.replace(/&#x([0-9a-f]+);/gi, (_, h) => String.fromCodePoint(parseInt(h, 16)))
		.replace(/&#(\d+);/g, (_, d) => String.fromCodePoint(parseInt(d, 10)))
		.replace(/&quot;/g, '"').replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&amp;/g, '&');
}

function extractForms(html) {
	const forms = [];
	const re = /<form\b([^>]*)>([\s\S]*?)<\/form>/gi;
	let m;
	while ((m = re.exec(html))) {
		const open = `<form${m[1]}>`;
		if ((attr(open, 'method') || 'get').toLowerCase() !== 'post') {
			continue;
		}
		const inner = m[2];
		const fields = [];
		const submits = [];
		for (const t of inner.match(/<input\b[^>]*>/gi) || []) {
			const name = attr(t, 'name');
			const type = (attr(t, 'type') || 'text').toLowerCase();
			if (!name || type === 'file') {
				continue;
			}
			if (type === 'submit' || type === 'image') {
				submits.push([name, attr(t, 'value') || '']);
			} else if (type === 'checkbox' || type === 'radio') {
				if (/\schecked\b/i.test(t)) {
					fields.push([name, attr(t, 'value') || 'on']);
				}
			} else {
				fields.push([name, attr(t, 'value') || '']);
			}
		}
		for (const t of inner.match(/<button\b[^>]*>/gi) || []) {
			const name = attr(t, 'name');
			if (name && (attr(t, 'type') || 'submit').toLowerCase() === 'submit') {
				submits.push([name, attr(t, 'value') || '']);
			}
		}
		for (const s of inner.match(/<select\b[^>]*>[\s\S]*?<\/select>/gi) || []) {
			const name = attr(s.match(/<select\b[^>]*>/i)[0], 'name');
			if (!name) {
				continue;
			}
			const options = s.match(/<option\b[^>]*>/gi) || [];
			const chosen = options.filter((o) => /\sselected\b/i.test(o));
			const pick = /\smultiple\b/i.test(s.match(/<select\b[^>]*>/i)[0]) ? chosen : [chosen[0] || options[0]].filter(Boolean);
			pick.forEach((o) => fields.push([name, attr(o, 'value') ?? '']));
		}
		for (const t of inner.match(/<textarea\b[^>]*>[\s\S]*?<\/textarea>/gi) || []) {
			const name = attr(t.match(/<textarea\b[^>]*>/i)[0], 'name');
			if (name) {
				fields.push([name, decodeEntities(t.replace(/^<textarea\b[^>]*>/i, '').replace(/<\/textarea>$/i, ''))]);
			}
		}
		forms.push({ action: attr(open, 'action') || '', fields, submits, multipart: /multipart/i.test(attr(open, 'enctype') || '') });
	}
	return forms;
}

function formBody(fields, submit) {
	const p = new URLSearchParams();
	fields.forEach(([k, v]) => p.append(k, v));
	if (submit) {
		p.append(submit[0], submit[1]);
	}
	return p.toString();
}

// ---------------------------------------------------------------------------
// Commands
// ---------------------------------------------------------------------------

/** One SHA-1 over the relative paths and contents of every file under dir. */
function hashTree(dir) {
	const hash = crypto.createHash('sha1');
	const walk = (d) => {
		for (const entry of fs.readdirSync(d, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name))) {
			const full = path.join(d, entry.name);
			if (entry.isDirectory()) {
				walk(full);
			} else {
				hash.update(path.relative(dir, full)).update(fs.readFileSync(full));
			}
		}
	};
	walk(dir);
	return hash.digest('hex');
}

function cmdDist(givenRef) {
	// "git stash create" writes a commit object of the index and work tree without touching either.
	const ref = givenRef || run('git', ['stash', 'create'], { cwd: ROOT }).trim() || 'HEAD';
	const sha = run('git', ['rev-parse', '--short', `${ref}^{commit}`], { cwd: ROOT }).trim();
	fs.mkdirSync(DIST_DIR, { recursive: true });
	// Empty the folder but keep it: wp-env mounts this exact directory.
	for (const entry of fs.readdirSync(DIST_DIR)) {
		fs.rmSync(path.join(DIST_DIR, entry), { recursive: true, force: true });
	}
	const tarFile = path.join(ROOT, 'dist', 'release.tar');
	run('git', ['archive', '--format=tar', `--output=${tarFile}`, ref], { cwd: ROOT });
	// Relative paths: GNU tar reads "D:" in an absolute Windows path as a remote host name.
	run('tar', ['-xf', 'release.tar', '-C', 'tuedion-cookie'], { cwd: path.dirname(DIST_DIR) });
	fs.rmSync(tarFile);
	console.log(`dist: ${givenRef ? `${givenRef} (${sha})` : `work tree (${sha})`} copied to dist/tuedion-cookie`);
	return sha;
}

async function cmdCapture(label, givenRef) {
	if (!label || !/^[\w.-]+$/.test(label)) {
		throw new Error('Give a label: letters, digits, dot, dash or underscore.');
	}
	const sha = cmdDist(givenRef);
	const distHashBefore = hashTree(DIST_DIR);
	await sleep(2500); // Let OPcache see the new file times.

	const outDir = path.join(OUT_ROOT, label);
	fs.rmSync(outDir, { recursive: true, force: true });
	fs.mkdirSync(outDir, { recursive: true });
	const save = (name, content) => fs.writeFileSync(path.join(outDir, name), normalize(content));
	const saveRes = (name, res) => save(name, `HTTP ${res.status}\n${res.type}\n\n${res.text}`);

	// 1. Reset the site to a known state.
	wp(['db', 'reset', '--yes']);
	wp(['core', 'install', `--url=${SITE}`, '--title=Baseline', `--admin_user=${ADMIN_USER}`, `--admin_password=${ADMIN_PASS}`, '--admin_email=admin@example.com', '--skip-email']);
	wp(['option', 'update', 'timezone_string', 'UTC']);
	wp(['option', 'update', 'permalink_structure', '/%postname%/']);
	wp(['rewrite', 'flush']);
	setFixtureFlags({});
	wp(['plugin', 'activate', 'tuedion-cookie']);
	save('wp-options-after-activation.txt', wp(['option', 'list', '--search=*tdcc*', '--fields=option_name,autoload', '--format=csv']) + wp(['option', 'list', '--search=*tuedion*', '--fields=option_name,autoload', '--format=csv']));
	save('wp-settings-default.json', wp(['option', 'get', 'tuedion_cookie_settings', '--format=json']));

	const content = [
		'<!-- wp:paragraph --><p>Baseline fixture page.</p><!-- /wp:paragraph -->',
		'<!-- wp:html --><iframe width="560" height="315" src="https://www.youtube.com/embed/M7lc1UVf-VE" title="Block YouTube"></iframe><!-- /wp:html -->',
		'<!-- wp:html --><iframe src="https://player.vimeo.com/video/1084537" width="640" height="360"></iframe><!-- /wp:html -->',
		'<!-- wp:shortcode -->[tuedion_cookie_policy_link]<!-- /wp:shortcode -->',
		'<!-- wp:shortcode -->[tuedion_cookie_table category="analytics"]<!-- /wp:shortcode -->',
		'<!-- wp:shortcode -->[tuedion_cookie_declaration]<!-- /wp:shortcode -->',
	].join('\n');
	wp(['post', 'create', '-', '--post_type=page', '--post_status=publish', '--post_title=Baseline fixture', '--post_name=baseline-fixture', '--post_date=2026-01-01 00:00:00', `--user=${ADMIN_USER}`], content);
	const anon = new Client();

	// 2. Draft status (the default): visitors get no plugin output.
	saveRes('front-draft-anonymous.html', await anon.request('/baseline-fixture/'));
	saveRes('front-draft-preview.html', await anon.request('/baseline-fixture/?tuedion_cookie_preview=1'));

	// 3. Enabled, with consent logging.
	setOptionPath('tuedion_cookie_settings', ['status'], 'enabled');
	setOptionPath('tuedion_cookie_settings', ['logging', 'enabled'], true);
	saveRes('front-home.html', await anon.request('/'));
	const fixture = await anon.request('/baseline-fixture/');
	saveRes('front-fixture.html', fixture);

	// 4. Filter cases for tuedion_cookie_immune_script_handles.
	setFixtureFlags({ immune_filter: true });
	saveRes('front-fixture-immune-filter.html', await anon.request('/baseline-fixture/'));
	setFixtureFlags({ immune_filter_invalid: true });
	saveRes('front-fixture-immune-filter-invalid.html', await anon.request('/baseline-fixture/'));
	setFixtureFlags({});

	// 5. Optional YouTube thumbnails.
	setOptionPath('tuedion_cookie_settings', ['advanced', 'video_thumbnails'], true);
	saveRes('front-fixture-thumbnails.html', await anon.request('/baseline-fixture/'));
	setOptionPath('tuedion_cookie_settings', ['advanced', 'video_thumbnails'], false);

	// 6. Public AJAX: nonce refresh and consent logging.
	const ajax = '/wp-admin/admin-ajax.php';
	const logNonce = (fixture.text.match(/"logNonce":"([0-9a-f]{10})"/) || [])[1] || '';
	saveRes('ajax-refresh-nonce.json', await anon.request(ajax, { method: 'POST', form: { action: 'tdcc_refresh_nonce' } }));
	saveRes('ajax-log-consent-accept.json', await anon.request(ajax, { method: 'POST', form: { action: 'tdcc_log_consent', nonce: logNonce, consent_uuid: FIXED_UUID, action_type: 'accept_all', 'categories[]': ['necessary', 'analytics', 'marketing'], 'services[]': ['google-analytics'] } }));
	saveRes('ajax-log-consent-duplicate.json', await anon.request(ajax, { method: 'POST', form: { action: 'tdcc_log_consent', nonce: logNonce, consent_uuid: FIXED_UUID, action_type: 'accept_all', 'categories[]': ['necessary', 'analytics', 'marketing'], 'services[]': ['google-analytics'] } }));
	saveRes('ajax-log-consent-bad-nonce.json', await anon.request(ajax, { method: 'POST', form: { action: 'tdcc_log_consent', nonce: 'bad', consent_uuid: FIXED_UUID, action_type: 'reject_all' } }));
	saveRes('ajax-admin-action-anonymous.txt', await anon.request(ajax, { method: 'POST', form: { action: 'tdcc_add_preset_service', nonce: 'bad', preset_key: 'google-analytics' } }));

	// 7. Admin pages.
	const admin = new Client();
	await admin.login();
	const pages = {};
	for (const slug of ADMIN_PAGES) {
		pages[slug] = await admin.request(`/wp-admin/admin.php?page=${slug}`);
		saveRes(`admin-${slug}.html`, pages[slug]);
	}
	const allHtml = Object.values(pages).map((p) => p.text).join('\n');
	const adminNonce = (allHtml.match(/tuedionCookieAdminData\s*=\s*\{[^;]*?"nonce":"([0-9a-f]{10})"/) || [])[1] || '';
	const scannerNonce = (allHtml.match(/tdccScannerConfig\s*=\s*\{[^;]*?"nonce":"([0-9a-f]{10})"/) || [])[1] || '';
	save('wp-found-nonces.txt', `admin=${adminNonce ? 'found' : 'MISSING'}\nscanner=${scannerNonce ? 'found' : 'MISSING'}\nlog=${logNonce ? 'found' : 'MISSING'}\n`);

	// 8. Admin AJAX, in a fixed order on a fixed state.
	const post = (name, form) => admin.request(ajax, { method: 'POST', form }).then((r) => saveRes(name, r));
	await post('ajax-01-add-preset.json', { action: 'tdcc_add_preset_service', nonce: adminNonce, preset_key: 'google-analytics' });
	await post('ajax-02-add-preset-unknown.json', { action: 'tdcc_add_preset_service', nonce: adminNonce, preset_key: 'no-such-service' });
	await post('ajax-03-plan-urls.json', { action: 'tdcc_plan_scan_urls', nonce: scannerNonce, mode: 'quick', 'targets[]': ['home', 'page'], strategy: 'representative', sample_size: '1' });
	await post('ajax-04-run-scan.json', {
		action: 'tdcc_run_cookie_scan',
		nonce: scannerNonce,
		payload: JSON.stringify({
			scanned_urls: [`${SITE}/`, `${SITE}/baseline-fixture/`],
			cookies: [{ name: '_ga' }, { name: '_fbp' }, { name: 'wordpress_logged_in_abc' }],
			scripts: [{ src: 'https://www.googletagmanager.com/gtag/js?id=G-BASELINE1' }, { src: 'https://unknown-tracker.example.net/t.js' }],
			iframes: [{ src: 'https://www.youtube.com/embed/M7lc1UVf-VE' }],
		}),
	});
	await post('ajax-05-scan-history.json', { action: 'tdcc_get_scan_history', nonce: scannerNonce });
	saveRes('admin-categories-after-scan.html', await admin.request('/wp-admin/admin.php?page=tuedion-cookie-categories'));
	await post('ajax-06-sync-services.json', { action: 'tdcc_sync_scanned_services', nonce: adminNonce });
	await post('ajax-07-unknown-clear-all.json', { action: 'tdcc_manage_unknown_resource', nonce: scannerNonce, sub_action: 'clear_all' });
	await post('ajax-08-delete-service.json', { action: 'tdcc_delete_service', nonce: adminNonce, service_id: 'google-analytics' });
	await post('ajax-09-reset-scan.json', { action: 'tdcc_reset_scan_results', nonce: scannerNonce });
	await post('ajax-10-update-db-bad-nonce.txt', { action: 'tdcc_update_cookie_database', nonce: 'bad' });
	save('wp-settings-after-ajax.json', wp(['option', 'get', 'tuedion_cookie_settings', '--format=json']));

	// 9. Admin-post exports. Links are read from the pages.
	for (const [name, action] of [['logs-csv', 'tdcc_export_logs_csv'], ['support-report', 'tdcc_export_support_report'], ['translations', 'tdcc_export_translations']]) {
		const href = (allHtml.match(new RegExp(`(?:href|action)="([^"]*action=${action}[^"]*)"`)) || [])[1];
		if (href) {
			saveRes(`post-${name}.txt`, await admin.request(decodeEntities(href)));
		} else {
			// The action may be a form: find a form that posts this action.
			const form = extractForms(allHtml).find((f) => f.fields.some(([k, v]) => k === 'action' && v === action));
			saveRes(`post-${name}.txt`, form
				? await admin.request(form.action || '/wp-admin/admin-post.php', { method: 'POST', form: Object.fromEntries(form.fields) })
				: { status: 0, type: '', text: 'NOT FOUND ON ANY ADMIN PAGE' });
		}
	}

	// 10. Every POST form on every plugin page, submitted unchanged, in a fixed order.
	//     The settings are read once per page: each WP-CLI call costs seconds on a Windows bind mount.
	let formIndex = 0;
	for (const slug of ADMIN_PAGES) {
		const page = await admin.request(`/wp-admin/admin.php?page=${slug}`);
		const forms = extractForms(page.text);
		for (const form of forms) {
			const submits = form.submits.length ? form.submits : [null];
			for (const submit of submits) {
				formIndex += 1;
				const id = `${String(formIndex).padStart(2, '0')}-${slug}-${submit ? submit[0] : 'nosubmit'}`;
				const target = form.action ? decodeEntities(form.action) : `/wp-admin/admin.php?page=${slug}`;
				const real = await fetch(target.startsWith('http') ? target : SITE + target, {
					method: 'POST',
					headers: { Cookie: admin.cookieHeader(), 'Content-Type': 'application/x-www-form-urlencoded', Connection: 'close' },
					body: formBody(form.fields, submit),
				});
				admin.store(real);
				save(`form-${id}.html`, `HTTP ${real.status}\n\n${await real.text()}`);
			}
		}
		if (forms.length) {
			save(`form-${slug}-settings-after.json`, wp(['option', 'get', 'tuedion_cookie_settings', '--format=json']));
		}
	}

	// 11. Public output after all admin changes.
	saveRes('front-fixture-after-admin.html', await anon.request('/baseline-fixture/'));
	saveRes('admin-privacy-policy-guide.html', await admin.request('/wp-admin/options-privacy.php?tab=policyguide'));

	// Personal data exporter and eraser, called through the core filters (no plugin class names).
	save('wp-privacy-export-erase.json', wpEval(`
$out = array();
foreach (apply_filters('wp_privacy_personal_data_exporters', array()) as $key => $exporter) {
	if (strpos($key, 'tuedion') !== false) { $out['export'][$key] = call_user_func($exporter['callback'], 'admin@example.com', 1); }
}
foreach (apply_filters('wp_privacy_personal_data_erasers', array()) as $key => $eraser) {
	if (strpos($key, 'tuedion') !== false) {
		$out['erase_unknown_email'][$key] = call_user_func($eraser['callback'], 'nobody@example.com', 1);
	}
}
echo wp_json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);`));

	// Raw stored values: data keys must not change, and no value may hold a serialized object ("O:").
	save('wp-options-raw.txt', wpEval(`
global $wpdb;
$rows = $wpdb->get_results("SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE '%tdcc%' OR option_name LIKE '%tuedion%' ORDER BY option_name");
foreach ($rows as $row) {
	// Rate-limit and duplicate guards live 15 to 60 seconds; whether one still exists depends on timing.
	if (preg_match('/^_transient(_timeout)?_tdcc_(rn|rl|dup)_/', $row->option_name)) { continue; }
	$value = $row->option_value;
	$objects = preg_match('/(^|[;{])O:\\d+:"/', $value) ? ' CONTAINS-SERIALIZED-OBJECT' : '';
	if (strlen($value) > 100000) { $value = 'length ' . strlen($value) . ' sha1 ' . sha1($value); }
	echo $row->option_name, ' [', $row->autoload, ']', $objects, "\n", $value, "\n\n";
}`));
	save('wp-consent-log-rows.txt', wp(['db', 'query', 'SELECT id, consent_uuid, action, categories, services, revision, anonymized_ip, user_agent_hash FROM wp_tuedion_consent_logs ORDER BY id']));
	save('wp-cron-before-uninstall.txt', pluginLines(wp(['cron', 'event', 'list', '--fields=hook,recurrence', '--format=csv'])));
	save('wp-options-before-uninstall.txt', wp(['option', 'list', '--search=*tdcc*', '--fields=option_name', '--format=csv']) + wp(['option', 'list', '--search=*tuedion*', '--fields=option_name', '--format=csv']));

	// 12. Uninstall with "Delete all data on uninstall" on.
	setOptionPath('tuedion_cookie_settings', ['advanced', 'clean_on_uninstall'], true);
	wp(['plugin', 'deactivate', 'tuedion-cookie']);
	wp(['plugin', 'uninstall', 'tuedion-cookie', '--skip-delete']);
	save('wp-after-uninstall.txt', [
		'# options *tdcc*', wp(['option', 'list', '--search=*tdcc*', '--fields=option_name', '--format=csv']),
		'# options *tuedion*', wp(['option', 'list', '--search=*tuedion*', '--fields=option_name', '--format=csv']),
		'# tables', wp(['db', 'query', "SHOW TABLES LIKE '%tuedion%'"]),
		'# cron (plugin hooks only)', pluginLines(wp(['cron', 'event', 'list', '--fields=hook', '--format=csv'])),
		'# uploads/tuedion-cookie', run('docker', ['exec', cli(), 'sh', '-c', 'ls -A wp-content/uploads/tuedion-cookie 2>/dev/null || echo absent']),
	].join('\n'));

	// 13. PHP notices and warnings written during the run.
	const log = run('docker', ['exec', cli(), 'sh', '-c', 'cat wp-content/debug.log 2>/dev/null; rm -f wp-content/debug.log']);
	save('wp-debug-log.txt', log.split('\n').map((l) => l.replace(/^\[[^\]]+\]\s*/, '')).join('\n'));

	// A tool that writes into dist/ during the run (for example phpcbf without a dist exclusion) makes the capture useless.
	if (hashTree(DIST_DIR) !== distHashBefore) {
		throw new Error(`dist/tuedion-cookie changed during capture "${label}". Do not use this capture.`);
	}

	const files = fs.readdirSync(outDir);
	fs.writeFileSync(path.join(OUT_ROOT, `${label}.commit`), `${sha}\n`);
	console.log(`capture "${label}" of ${sha}: ${files.length} files in scripts/baseline/out/${label}`);
}

function cmdCompare(a, b) {
	const dirA = path.join(OUT_ROOT, a);
	const dirB = path.join(OUT_ROOT, b);
	const names = [...new Set([...fs.readdirSync(dirA), ...fs.readdirSync(dirB)])].sort();
	let differing = 0;
	const whitespaceOnly = [];
	for (const name of names) {
		const fa = path.join(dirA, name);
		const fb = path.join(dirB, name);
		if (!fs.existsSync(fa) || !fs.existsSync(fb)) {
			differing += 1;
			console.log(`ONLY IN ${fs.existsSync(fa) ? a : b}: ${name}`);
			continue;
		}
		const textA = fs.readFileSync(fa, 'utf8');
		const textB = fs.readFileSync(fb, 'utf8');
		if (textA !== textB && sameIgnoringLayout(textA, textB)) {
			whitespaceOnly.push(name);
			continue;
		}
		if (textA !== textB) {
			differing += 1;
			console.log(`DIFFERS: ${name}`);
			try {
				run('git', ['diff', '--no-index', '--no-color', '--unified=1', fa, fb]);
			} catch (e) {
				const lines = String(e.stdout || '').split('\n').filter((l) => /^[-+@]/.test(l) && !/^(---|\+\+\+)/.test(l));
				console.log(lines.slice(0, 40).map((l) => `    ${l.slice(0, 200)}`).join('\n'));
			}
		}
	}
	if (whitespaceOnly.length) {
		console.log(`WHITESPACE ONLY (a run of spaces, tabs or new lines changed form; <textarea>, <pre> and attribute values are identical): ${whitespaceOnly.join(', ')}`);
	}
	console.log(`compare ${a} -> ${b}: ${names.length} files, ${differing} differ, ${whitespaceOnly.length} differ in layout whitespace only`);
	process.exitCode = differing ? 1 : 0;
}

/**
 * True when two outputs differ only in whitespace that a browser does not show:
 * runs of spaces, tabs and new lines collapse to one space. The contents of
 * <textarea> and <pre> keep every character, so those must match exactly.
 */
function sameIgnoringLayout(a, b) {
	// Exact parts: <textarea> and <pre> contents, and every quoted attribute value (a browser keeps their whitespace).
	const keep = (t) => [
		...(t.match(/<(textarea|pre)\b[^>]*>[\s\S]*?<\/\1>/gi) || []),
		...(t.match(/(?<=\s)[\w:-]+="[^"]*"/g) || []),
	].join('\n');
	if (keep(a) !== keep(b)) {
		return false;
	}
	// Whitespace that exists on both sides may change form (tabs, new lines); added or removed whitespace still counts.
	const squash = (t) => t.replace(/\s+/g, ' ').trim();
	return squash(a) === squash(b);
}

async function main() {
	const [command, ...args] = process.argv.slice(2);
	if (command === 'dist') {
		cmdDist(args[0]);
	} else if (command === 'capture') {
		await cmdCapture(args[0], args[1]);
	} else if (command === 'compare') {
		cmdCompare(args[0], args[1]);
	} else {
		console.log('Usage: node scripts/baseline.js dist [ref] | capture <label> [ref] | compare <a> <b>');
		process.exitCode = 2;
	}
}

main().catch((err) => {
	console.error(err.stack || err.message || err);
	if (err.cause) {
		console.error('cause:', err.cause.code || err.cause.message || err.cause);
	}
	process.exitCode = 1;
});
