/**
 * Tuedion Cookie: debug report in the browser console.
 *
 * Class Profiler loads this file only in debug mode and only for an
 * administrator. The data is in the JSON element that it prints in the footer.
 * Nothing is sent anywhere.
 */

/* eslint-disable no-console -- The console is the output of this file. */
(function () {
	'use strict';

	window.addEventListener('error', function (event) {
		const body = document.getElementById('tdcc-debug-body');
		if (!body) {
			return;
		}
		const message = document.createElement('div');
		message.style.cssText =
			'background:#7f1d1d;color:#fecaca;padding:8px;border-radius:6px;margin-top:8px;font-size:11px;word-break:break-word;';
		message.textContent =
			'❌ Uncaught JS Error: ' +
			(event.message || 'Unknown Error') +
			' (' +
			(event.filename || '') +
			':' +
			(event.lineno || '') +
			')';
		body.prepend(message);
	});

	window.addEventListener('load', function () {
		const navigation = performance.getEntriesByType('navigation')[0];
		if (navigation) {
			console.log('⏱️ [Browser Navigation Timings]', {
				'TTFB (Response Start)':
					Math.round(navigation.responseStart) + 'ms',
				'DOM Interactive': Math.round(navigation.domInteractive) + 'ms',
				'DOM Complete': Math.round(navigation.domComplete) + 'ms',
				'Load Event End': Math.round(navigation.loadEventEnd) + 'ms',
			});
		}
	});

	const element = document.getElementById('tuedion-cookie-debug-data');
	if (!element) {
		return;
	}
	const summary = JSON.parse(element.textContent);

	console.group('🛡️ [Tuedion Cookie debug report]');
	console.log('⚡ Execution Time:', summary.elapsed_ms + ' ms');
	console.log('💾 Peak PHP Memory:', summary.peak_memory_mb + ' MB');
	console.log('🚀 Cache Plugins:', summary.cache_plugins);
	console.log(
		'🚫 Scripts Blocked:',
		summary.scripts_blocked,
		'of',
		summary.scripts_total
	);
	console.table(summary.script_events);
	if (summary.iframe_events && summary.iframe_events.length > 0) {
		console.log('🖼️ Iframes Blocked:', summary.iframes_blocked);
		console.table(summary.iframe_events);
	}
	console.groupEnd();
})();
