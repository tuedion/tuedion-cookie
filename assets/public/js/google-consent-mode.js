/**
 * Tuedion Cookie — Google Consent Mode v2 Client Engine
 * Dynamically dispatches gtag('consent', 'update') and pushes GTM dataLayer events
 * upon user consent interactions.
 */

(function () {
	'use strict';

	const gcmConfig = window.tuedionGcmConfig || null;
	// consent-scope.js holds the decision rules. Without it, no update is sent
	// and the denied defaults from the page head stay in force.
	const scope = window.tdccConsentScope || null;
	if (!gcmConfig || !gcmConfig.enabled || !scope) {
		return;
	}

	const mapping = gcmConfig.mapping || {};
	const categoryServices = scope.withEmbedServices(
		gcmConfig.categoryServices || {}
	);
	const adServices = Array.isArray(gcmConfig.adServices)
		? gcmConfig.adServices
		: [];
	const analyticsServices = Array.isArray(gcmConfig.analyticsServices)
		? gcmConfig.analyticsServices
		: [];
	const isDebug = Boolean(gcmConfig.debug);

	/**
	 * Dispatch consent update to Google tags and Google Tag Manager.
	 * The signals come from the accepted services (consent-scope.js).
	 *
	 * @param {Object} consent     Normalized consent record, or null.
	 * @param {string} sourceEvent Event that caused the update.
	 */
	function updateGoogleConsent(consent, sourceEvent) {
		if (typeof window.gtag !== 'function') {
			window.dataLayer = window.dataLayer || [];
			window.gtag = function () {
				window.dataLayer.push(arguments);
			};
		}

		const updatePayload = scope.gcmSignals(
			consent,
			mapping,
			categoryServices,
			adServices,
			analyticsServices
		);

		// 1. Core gtag update
		window.gtag('consent', 'update', updatePayload);

		// 2. Push event for Google Tag Manager (GTM) custom triggers.
		// tuedion_accepted_categories lists only the categories accepted as a
		// whole; tuedion_accepted_services has the choice per service.
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push({
			event: 'tuedion_consent_update',
			source_event: sourceEvent,
			tuedion_accepted_categories: scope.wholeCategories(
				consent,
				categoryServices
			),
			tuedion_accepted_services: consent ? consent.services : {},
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

	// True after restoreExistingConsent() sent an update from a stored record.
	let restoredEarly = false;

	/**
	 * Restore returning visitor consent state early from cookie or localStorage.
	 * Guarantees returning visitors have their consent restored before third-party tags run,
	 * without polluting full-page static HTML caches.
	 */
	function restoreExistingConsent() {
		const expectedRevision =
			typeof gcmConfig.revision === 'number' ? gcmConfig.revision : 1;
		// read() returns null for a missing record and for one from another revision.
		const consent = scope.read(
			gcmConfig.cookieName || 'cc_cookie',
			expectedRevision
		);
		if (!consent) {
			if (isDebug) {
				// eslint-disable-next-line no-console -- Debug mode only.
				console.log(
					'[Tuedion Cookie] GCM: No valid consent for revision ' +
						expectedRevision +
						'. Defaults stay denied.'
				);
			}
			return;
		}
		restoredEarly = true;
		updateGoogleConsent(consent, 'early_restore');
	}

	restoreExistingConsent();

	/**
	 * Handle Tuedion Event Bridge callbacks.
	 *
	 * @param {CustomEvent} e Consent event.
	 */
	function onConsentEvent(e) {
		const detail = e.detail || {};
		let consent = scope.normalize(detail.cookie);

		// Fallback to CookieConsent API if detail is empty
		if (
			(!consent || consent.categories.length === 0) &&
			window.CookieConsent &&
			typeof window.CookieConsent.getUserPreferences === 'function'
		) {
			consent = scope.normalize(
				window.CookieConsent.getUserPreferences()
			);
		}

		updateGoogleConsent(consent, e.type);
	}

	// Listen strictly to single-channel native CustomEvents to prevent duplicate updates
	window.addEventListener('tuedion:consent', onConsentEvent);
	window.addEventListener('tuedion:change', onConsentEvent);
	// CookieConsent did not accept the stored record: undo the early restore.
	window.addEventListener('tuedion:no-consent', function () {
		if (restoredEarly) {
			restoredEarly = false;
			updateGoogleConsent(null, 'no_valid_consent');
		}
	});

	if (isDebug) {
		// eslint-disable-next-line no-console -- Debug mode only.
		console.log(
			'[Tuedion Cookie] GCM v2 Client Listener Registered with Mapping:',
			mapping
		);
	}
})();
