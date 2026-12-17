/**
 * Tuedion Cookie: Google Consent Mode, early restore.
 *
 * Class Consent_Mode_V2 prints this file in the page head, after the denied
 * defaults and after consent-scope.js. A returning visitor then has the stored
 * consent before the first Google tag runs. Without this file the defaults
 * stay denied, and google-consent-mode.js restores the consent later.
 */

(function () {
	'use strict';

	const scope = window.tdccConsentScope;
	const config = window.tuedionGcmConfig;
	if (!scope || !config) {
		return;
	}

	if (config.debug) {
		// eslint-disable-next-line no-console -- Debug mode only.
		console.log(
			'[Tuedion Cookie] GCM v2: the denied defaults are set. Mapping:',
			config.mapping
		);
	}

	try {
		// read() returns null for a record from another revision.
		const consent = scope.read(config.cookieName, config.revision);
		if (!consent) {
			return;
		}
		const categoryServices = scope.withEmbedServices(
			config.categoryServices || {}
		);
		const signals = scope.gcmSignals(
			consent,
			config.mapping,
			categoryServices,
			config.adServices,
			config.analyticsServices
		);
		window.gtag('consent', 'update', signals);

		const event = scope.updateEvent(
			consent,
			'early_head_restore',
			categoryServices,
			signals
		);
		window.dataLayer.push(event);
		// google-consent-mode.js sends the event again only when the consent is different.
		config.lastEventKey = scope.eventKey(event);
	} catch {
		// The defaults stay denied.
	}
})();
