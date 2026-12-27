/**
 * Tuedion Cookie: consent scope rules.
 *
 * One copy of the rules that decide what a consent record allows. The inline
 * Google Consent Mode script in the page head, google-consent-mode.js and
 * bootstrap.js all use it. It reads no DOM except the consent cookie.
 *
 * Consent is decided per service. CookieConsent marks a category as accepted
 * when one of its services is accepted, for example after a visitor unlocks
 * one video. That alone must not open the rest of the category, so:
 * - an embed placeholder opens only for its own accepted service;
 * - a script without data-service needs consent for the whole category;
 * - the Google Consent Mode ad signals need an accepted Google advertising
 *   service or the whole category, and analytics_storage needs an accepted
 *   Google analytics service or the whole category (see isSignalGranted);
 * - the other signals need an accepted service of their category that is
 *   not a content embed (see categoryGrantsSignals).
 */

(function () {
	'use strict';

	const root = window;

	/**
	 * Content embeds that IframeManager placeholders handle. Each one loads in
	 * its own iframe and sets no storage for Google tags on this site.
	 * They belong to marketing until the site owner gives them another category.
	 */
	const EMBED_SERVICES = ['google-maps', 'youtube', 'vimeo'];

	/**
	 * Content embeds that bootstrap.js adds only on a page with such an embed.
	 */
	const OPTIONAL_EMBED_SERVICES = ['openstreetmap', 'spotify', 'soundcloud'];

	/**
	 * The Google Consent Mode signals for advertising. Consent for another
	 * advertiser (for example the Meta Pixel) does not grant them.
	 */
	const AD_SIGNALS = ['ad_storage', 'ad_user_data', 'ad_personalization'];

	/**
	 * The Google Consent Mode signal for analytics. Consent for another
	 * analytics tool (for example Hotjar) does not grant it.
	 */
	const ANALYTICS_SIGNALS = ['analytics_storage'];

	/**
	 * Return the value when it is an array, otherwise an empty array.
	 *
	 * @param {unknown} value Any value.
	 * @return {Array} The array, or an empty array.
	 */
	function toList(value) {
		return Array.isArray(value) ? value : [];
	}

	/**
	 * Whether the list contains the value.
	 *
	 * @param {unknown} list  List.
	 * @param {string}  value Value.
	 * @return {boolean} True when the list contains the value.
	 */
	function has(list, value) {
		return toList(list).indexOf(value) !== -1;
	}

	/**
	 * Whether the service is an optional content embed. Other plugins and the
	 * site owner can add more of them; bootstrap.js has their list.
	 *
	 * @param {string} service Service ID.
	 * @return {boolean} True for an optional embed.
	 */
	function isOptionalEmbed(service) {
		const config = root.tuedionCookieConfig || {};
		return (
			has(OPTIONAL_EMBED_SERVICES, service) ||
			has(Object.keys(config.embeds || {}), service)
		);
	}

	/**
	 * Whether the service is a content embed.
	 *
	 * @param {string} service Service ID.
	 * @return {boolean} True for an embed.
	 */
	function isEmbed(service) {
		return has(EMBED_SERVICES, service) || isOptionalEmbed(service);
	}

	/**
	 * Normalize a consent record: the cc_cookie object or the result of
	 * CookieConsent.getUserPreferences().
	 *
	 * @param {Object} record Consent record.
	 * @return {{categories: string[], services: Object.<string, string[]>}|null} Normalized record, or null.
	 */
	function normalize(record) {
		if (!record || typeof record !== 'object') {
			return null;
		}
		const categories = toList(
			record.categories || record.acceptedCategories
		);
		const rawServices = record.services || record.acceptedServices || {};
		const services = {};
		for (const category in rawServices) {
			if (Object.prototype.hasOwnProperty.call(rawServices, category)) {
				services[category] = toList(rawServices[category]);
			}
		}
		return { categories, services };
	}

	/**
	 * Parse the stored consent cookie value.
	 *
	 * @param {string}  raw              JSON text of the cookie.
	 * @param {number}  expectedRevision Current consent revision. A record with another revision is not valid.
	 * @param {boolean} fromLocalStorage Whether the record comes from localStorage.
	 * @return {{categories: string[], services: Object.<string, string[]>}|null} Normalized record, or null.
	 */
	function parse(raw, expectedRevision, fromLocalStorage) {
		if (!raw) {
			return null;
		}
		let data;
		try {
			data = JSON.parse(raw);
		} catch {
			return null;
		}
		if (!data || !Array.isArray(data.categories)) {
			return null;
		}
		if (
			typeof expectedRevision === 'number' &&
			data.revision !== expectedRevision
		) {
			return null;
		}
		// The browser ends a cookie, but not a record in localStorage. Like
		// CookieConsent, ignore such a record after its expirationTime.
		if (fromLocalStorage && Date.now() > (data.expirationTime || 0)) {
			return null;
		}
		return normalize(data);
	}

	/**
	 * Read the consent record from the cookie, or from localStorage when the
	 * site stores it there.
	 *
	 * @param {string} cookieName       Consent cookie name.
	 * @param {number} expectedRevision Current consent revision.
	 * @return {{categories: string[], services: Object.<string, string[]>}|null} Normalized record, or null.
	 */
	function read(cookieName, expectedRevision) {
		const name = String(cookieName || 'cc_cookie');
		let raw = '';
		let fromLocalStorage = false;
		const match = document.cookie.match(
			new RegExp(
				'(?:^|; )' +
					name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') +
					'=([^;]*)'
			)
		);
		if (match) {
			try {
				raw = decodeURIComponent(match[1]);
			} catch {
				raw = match[1];
			}
		} else {
			try {
				raw = root.localStorage ? root.localStorage.getItem(name) : '';
				fromLocalStorage = true;
			} catch {
				raw = '';
			}
		}
		return parse(raw, expectedRevision, fromLocalStorage);
	}

	/**
	 * Copy a category => service IDs map and add the embed services that no
	 * category has to marketing, as bootstrap.js does for CookieConsent.
	 *
	 * @param {Object.<string, string[]>} categoryServices Defined services per category.
	 * @return {Object.<string, string[]>} The completed copy.
	 */
	function withEmbedServices(categoryServices) {
		const result = {};
		const source = categoryServices || {};
		for (const category in source) {
			if (Object.prototype.hasOwnProperty.call(source, category)) {
				result[category] = toList(source[category]).slice();
			}
		}
		if (result.marketing) {
			const defined = [].concat.apply([], Object.values(result));
			for (let i = 0; i < EMBED_SERVICES.length; i++) {
				if (!has(defined, EMBED_SERVICES[i])) {
					result.marketing.push(EMBED_SERVICES[i]);
				}
			}
		}
		return result;
	}

	/**
	 * Whether the visitor accepted the service in the category.
	 *
	 * @param {Object} consent  Normalized consent record, or null.
	 * @param {string} category Category ID.
	 * @param {string} service  Service ID.
	 * @return {boolean} True when the service is accepted.
	 */
	function isServiceAccepted(consent, category, service) {
		return (
			!!consent &&
			has(consent.categories, category) &&
			has(consent.services[category], service)
		);
	}

	/**
	 * Whether the visitor accepted every defined service of every category.
	 *
	 * @param {Object} consent          Normalized consent record, or null.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {boolean} True when everything is accepted.
	 */
	function isEverythingAccepted(consent, categoryServices) {
		if (!consent) {
			return false;
		}
		for (const category in categoryServices) {
			if (
				Object.prototype.hasOwnProperty.call(
					categoryServices,
					category
				) &&
				!isWholeCategoryAccepted(consent, category, categoryServices)
			) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether the category and every defined service in it are accepted. An
	 * optional embed does not count: it is not defined on every page, so
	 * "Accept all" on another page could not include it.
	 *
	 * @param {Object} consent          Normalized consent record, or null.
	 * @param {string} category         Category ID.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {boolean} True when the whole category is accepted.
	 */
	function isWholeCategoryAccepted(consent, category, categoryServices) {
		if (!consent || !has(consent.categories, category)) {
			return false;
		}
		const defined = toList(categoryServices[category]);
		for (let i = 0; i < defined.length; i++) {
			if (
				!has(consent.services[category], defined[i]) &&
				!isOptionalEmbed(defined[i])
			) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Defined services of the category that are not content embeds.
	 *
	 * @param {string} category         Category ID.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {string[]} Service IDs.
	 */
	function nonEmbedServices(category, categoryServices) {
		return toList(categoryServices[category]).filter(function (service) {
			return !isEmbed(service);
		});
	}

	/**
	 * Whether scripts without a data-service attribute in this category may run.
	 * They are not tied to one service, so they need the whole category. When
	 * the category holds only embed services, unlocking every embed one by one
	 * is not enough: the visitor must have accepted everything.
	 *
	 * @param {Object} consent          Normalized consent record, or null.
	 * @param {string} category         Category ID.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {boolean} True when the scripts may run.
	 */
	function allowsCategoryScripts(consent, category, categoryServices) {
		if (!isWholeCategoryAccepted(consent, category, categoryServices)) {
			return false;
		}
		const defined = toList(categoryServices[category]);
		if (
			defined.length === 0 ||
			nonEmbedServices(category, categoryServices).length > 0
		) {
			return true;
		}
		return isEverythingAccepted(consent, categoryServices);
	}

	/**
	 * Whether consent for the category grants its Google Consent Mode signals.
	 * Rules, in order:
	 * 1. The category is not accepted: no.
	 * 2. An accepted service of the category is not a content embed: yes.
	 * 3. The category has no defined services: yes (only the banner or the
	 *    preferences can accept such a category).
	 * 4. The category has only embed services: yes only when the visitor
	 *    accepted everything ("Accept all").
	 * 5. Otherwise (only embeds accepted): no.
	 *
	 * @param {Object} consent          Normalized consent record, or null.
	 * @param {string} category         Category ID.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {boolean} True when the signals are granted.
	 */
	function categoryGrantsSignals(consent, category, categoryServices) {
		if (!consent || !has(consent.categories, category)) {
			return false;
		}
		const accepted = toList(consent.services[category]);
		for (let i = 0; i < accepted.length; i++) {
			if (!isEmbed(accepted[i])) {
				return true;
			}
		}
		const defined = toList(categoryServices[category]);
		if (defined.length === 0) {
			return true;
		}
		if (nonEmbedServices(category, categoryServices).length === 0) {
			return isEverythingAccepted(consent, categoryServices);
		}
		return false;
	}

	/**
	 * Whether the visitor accepted at least one of the services, in any
	 * accepted category.
	 *
	 * @param {Object}   consent  Normalized consent record, or null.
	 * @param {string[]} services Service IDs.
	 * @return {boolean} True when one of them is accepted.
	 */
	function isAnyServiceAccepted(consent, services) {
		if (!consent) {
			return false;
		}
		const wanted = toList(services);
		for (const category in consent.services) {
			if (
				Object.prototype.hasOwnProperty.call(
					consent.services,
					category
				) &&
				has(consent.categories, category)
			) {
				const accepted = toList(consent.services[category]);
				for (let i = 0; i < accepted.length; i++) {
					if (has(wanted, accepted[i])) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Categories that the visitor accepted as a whole (the rule of
	 * allowsCategoryScripts), in consent order. The tuedion_consent_update
	 * dataLayer event lists them, because a tag manager tag that waits for a
	 * category is not tied to one service.
	 *
	 * @param {Object} consent          Normalized consent record, or null.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {string[]} Category IDs.
	 */
	function wholeCategories(consent, categoryServices) {
		if (!consent) {
			return [];
		}
		return consent.categories.filter(function (category) {
			return allowsCategoryScripts(consent, category, categoryServices);
		});
	}

	/**
	 * The Google services whose consent grants the signal, or null when the
	 * signal does not depend on Google services.
	 *
	 * @param {string}   signal            Signal name.
	 * @param {string[]} adServices        Google advertising service IDs.
	 * @param {string[]} analyticsServices Google analytics service IDs.
	 * @return {string[]|null} Service IDs, or null.
	 */
	function googleServicesFor(signal, adServices, analyticsServices) {
		if (has(AD_SIGNALS, signal)) {
			return toList(adServices);
		}
		if (has(ANALYTICS_SIGNALS, signal)) {
			return toList(analyticsServices);
		}
		return null;
	}

	/**
	 * Whether one Google Consent Mode signal is granted. Rules, in order:
	 * 1. security_storage, and a signal mapped to "necessary": granted.
	 * 2. ad_storage, ad_user_data, ad_personalization: granted when the
	 *    visitor accepted a service from adServices (in any category), or
	 *    accepted the mapped category as a whole (allowsCategoryScripts).
	 * 3. analytics_storage: the same rule with analyticsServices.
	 * 4. Any other signal: categoryGrantsSignals.
	 *
	 * @param {Object}   consent             Normalized consent record, or null.
	 * @param {string}   signal              Signal name.
	 * @param {string}   category            Category ID the signal is mapped to.
	 * @param {Object}   categoryServices    Defined services per category.
	 * @param {string[]} [adServices]        Google advertising service IDs. Missing means none.
	 * @param {string[]} [analyticsServices] Google analytics service IDs. Missing means none.
	 * @return {boolean} True when the signal is granted.
	 */
	function isSignalGranted(
		consent,
		signal,
		category,
		categoryServices,
		adServices,
		analyticsServices
	) {
		if (signal === 'security_storage' || category === 'necessary') {
			return true;
		}
		const googleServices = googleServicesFor(
			signal,
			adServices,
			analyticsServices
		);
		if (googleServices) {
			return (
				isAnyServiceAccepted(consent, googleServices) ||
				allowsCategoryScripts(consent, category, categoryServices)
			);
		}
		return categoryGrantsSignals(consent, category, categoryServices);
	}

	/**
	 * Build the gtag('consent', 'update') payload.
	 *
	 * @param {Object}                 consent             Normalized consent record, or null.
	 * @param {Object.<string,string>} mapping             Signal => category ID.
	 * @param {Object}                 categoryServices    Defined services per category.
	 * @param {string[]}               [adServices]        Google advertising service IDs. Missing means none.
	 * @param {string[]}               [analyticsServices] Google analytics service IDs. Missing means none.
	 * @return {Object.<string,string>} Signal => 'granted' or 'denied'.
	 */
	function gcmSignals(
		consent,
		mapping,
		categoryServices,
		adServices,
		analyticsServices
	) {
		const result = {};
		for (const signal in mapping) {
			if (!Object.prototype.hasOwnProperty.call(mapping, signal)) {
				continue;
			}
			result[signal] = isSignalGranted(
				consent,
				signal,
				mapping[signal],
				categoryServices,
				adServices,
				analyticsServices
			)
				? 'granted'
				: 'denied';
		}
		return result;
	}

	/**
	 * Build the tuedion_consent_update event for Google Tag Manager.
	 * tuedion_accepted_categories lists only the categories accepted as a
	 * whole; tuedion_accepted_services has the choice per service.
	 *
	 * @param {Object}                 consent          Normalized consent record, or null.
	 * @param {string}                 sourceEvent      Event that caused the update.
	 * @param {Object}                 categoryServices Defined services per category.
	 * @param {Object.<string,string>} signals          Result of gcmSignals().
	 * @return {Object} dataLayer event.
	 */
	function updateEvent(consent, sourceEvent, categoryServices, signals) {
		return {
			event: 'tuedion_consent_update',
			source_event: sourceEvent,
			tuedion_accepted_categories: wholeCategories(
				consent,
				categoryServices
			),
			tuedion_accepted_services: consent ? consent.services : {},
			consent_signals: signals,
		};
	}

	/**
	 * Text that is equal for two update events with the same consent state.
	 * The source event and the order of the items do not count.
	 *
	 * @param {Object} event Result of updateEvent().
	 * @return {string} Comparison key.
	 */
	function eventKey(event) {
		const signals = event.consent_signals || {};
		const services = event.tuedion_accepted_services || {};
		return JSON.stringify([
			Object.keys(signals)
				.sort()
				.map(function (signal) {
					return [signal, signals[signal]];
				}),
			toList(event.tuedion_accepted_categories).slice().sort(),
			Object.keys(services)
				.filter(function (category) {
					return toList(services[category]).length > 0;
				})
				.sort()
				.map(function (category) {
					return [category, services[category].slice().sort()];
				}),
		]);
	}

	/**
	 * Run held scripts one after another, in page order. A call during a run
	 * starts no second run: a script could then start before the script that it
	 * needs has loaded.
	 *
	 * @param {{el: HTMLScriptElement, category: string, done: boolean}[]} items     Held scripts.
	 * @param {function(string): boolean}                                  isAllowed Whether the category may run now.
	 * @param {function(HTMLScriptElement, function(): void): void}        start     Starts one script and calls back when it has loaded.
	 * @return {function(): void} Runs all scripts that are allowed now.
	 */
	function createQueue(items, isAllowed, start) {
		let running = false;
		function next() {
			const item = items.find(function (entry) {
				return !entry.done && isAllowed(entry.category);
			});
			running = !!item;
			if (!item) {
				return;
			}
			item.done = true;
			try {
				start(item.el, next);
			} catch {
				next();
			}
		}
		return function () {
			if (!running) {
				next();
			}
		};
	}

	root.tdccConsentScope = Object.freeze({
		EMBED_SERVICES: EMBED_SERVICES.slice(),
		AD_SIGNALS: AD_SIGNALS.slice(),
		ANALYTICS_SIGNALS: ANALYTICS_SIGNALS.slice(),
		normalize,
		parse,
		read,
		withEmbedServices,
		isServiceAccepted,
		isAnyServiceAccepted,
		isWholeCategoryAccepted,
		isEverythingAccepted,
		allowsCategoryScripts,
		categoryGrantsSignals,
		wholeCategories,
		isSignalGranted,
		gcmSignals,
		updateEvent,
		eventKey,
		createQueue,
	});
})();
