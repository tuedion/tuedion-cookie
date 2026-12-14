/**
 * Tuedion Cookie — Google Consent Mode v2 Client Engine
 * Dynamically dispatches gtag('consent', 'update') and pushes GTM dataLayer events
 * upon user consent interactions.
 */

(function () {
	'use strict';

	const gcmConfig = window.tuedionGcmConfig || null;
	if (!gcmConfig || !gcmConfig.enabled) {
		return;
	}

	const mapping = gcmConfig.mapping || {};
	const isDebug = Boolean(gcmConfig.debug);

	/**
	 * Compute GCM v2 update payload based on accepted category list.
	 *
	 * @param {string[]} acceptedCategories
	 * @return {Object.<string, string>} Consent signals for gtag('consent', 'update').
	 */
	function buildUpdatePayload(acceptedCategories) {
		const payload = {};

		for (const signal in mapping) {
			if (!Object.prototype.hasOwnProperty.call(mapping, signal)) {
				continue;
			}

			const category = mapping[signal];

			// security_storage is always granted
			if (signal === 'security_storage' || category === 'necessary') {
				payload[signal] = 'granted';
				continue;
			}

			if (
				acceptedCategories &&
				acceptedCategories.indexOf(category) !== -1
			) {
				payload[signal] = 'granted';
			} else {
				payload[signal] = 'denied';
			}
		}

		return payload;
	}

	/**
	 * Dispatch consent update to Google tags and Google Tag Manager.
	 *
	 * @param {string[]} acceptedCategories
	 * @param {string}   sourceEvent
	 */
	function updateGoogleConsent(acceptedCategories, sourceEvent) {
		if (typeof window.gtag !== 'function') {
			window.dataLayer = window.dataLayer || [];
			window.gtag = function () {
				window.dataLayer.push(arguments);
			};
		}

		const updatePayload = buildUpdatePayload(acceptedCategories);

		// 1. Core gtag update
		window.gtag('consent', 'update', updatePayload);

		// 2. Push event for Google Tag Manager (GTM) custom triggers
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({
			event: 'tuedion_consent_update',
			source_event: sourceEvent,
			tuedion_accepted_categories: acceptedCategories,
			consent_signals: updatePayload,
		});

		if (isDebug) {
			// eslint-disable-next-line no-console -- Debug mode only.
			console.log(
				'[Tuedion Cookie] GCM v2 Update Dispatched (' +
					sourceEvent +
					'):',
				updatePayload
			);
		}
	}

	/**
	 * Restore returning visitor consent state early from cookie or localStorage.
	 * Guarantees returning visitors have their consent restored before third-party tags run,
	 * without polluting full-page static HTML caches.
	 */
	function restoreExistingConsent() {
		const cookieName = gcmConfig.cookieName || 'cc_cookie';
		const expectedRevision =
			typeof gcmConfig.revision === 'number' ? gcmConfig.revision : 1;

		let raw = '';
		const match = document.cookie.match(
			new RegExp(
				'(?:^|; )' +
					cookieName.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') +
					'=([^;]*)'
			)
		);
		if (match) {
			try {
				raw = decodeURIComponent(match[1]);
			} catch {
				raw = match[1];
			}
		} else if (window.localStorage) {
			try {
				raw = window.localStorage.getItem(cookieName) || '';
			} catch {}
		}

		if (!raw) {
			return;
		}

		try {
			const parsed = JSON.parse(raw);
			// Validate policy revision
			if (
				parsed &&
				typeof parsed === 'object' &&
				Array.isArray(parsed.categories)
			) {
				if (
					typeof parsed.revision === 'number' &&
					parsed.revision !== expectedRevision
				) {
					if (isDebug) {
						// eslint-disable-next-line no-console -- Debug mode only.
						console.log(
							'[Tuedion Cookie] GCM: Cookie revision outdated (' +
								parsed.revision +
								' vs ' +
								expectedRevision +
								'). Awaiting renewed consent.'
						);
					}
					return;
				}
				updateGoogleConsent(parsed.categories, 'early_restore');
			}
		} catch {}
	}

	restoreExistingConsent();

	/**
	 * Handle Tuedion Event Bridge callbacks.
	 *
	 * @param {CustomEvent} e Consent event.
	 */
	function onConsentEvent(e) {
		const detail = e.detail || {};
		const cookie = detail.cookie || {};
		let categories = cookie.categories || [];

		// Fallback to CookieConsent API if detail is empty
		if (
			(!categories || categories.length === 0) &&
			window.CookieConsent &&
			typeof window.CookieConsent.getUserPreferences === 'function'
		) {
			const prefs = window.CookieConsent.getUserPreferences();
			if (prefs && prefs.acceptedCategories) {
				categories = prefs.acceptedCategories;
			}
		}

		updateGoogleConsent(categories, e.type);
	}

	// Listen strictly to single-channel native CustomEvents to prevent duplicate updates
	window.addEventListener('tuedion:consent', onConsentEvent);
	window.addEventListener('tuedion:change', onConsentEvent);

	if (isDebug) {
		// eslint-disable-next-line no-console -- Debug mode only.
		console.log(
			'[Tuedion Cookie] GCM v2 Client Listener Registered with Mapping:',
			mapping
		);
	}
})();
