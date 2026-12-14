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
 * - a Google Consent Mode signal needs an accepted service of its category
 *   that is not a content embed (see categoryGrantsSignals).
 */

(function () {
	'use strict';

	const root = window;

	/**
	 * Content embeds that IframeManager placeholders handle. Each one loads in
	 * its own iframe and sets no storage for Google tags on this site.
	 * bootstrap.js adds them to the marketing category.
	 */
	const EMBED_SERVICES = ['google-maps', 'youtube', 'vimeo'];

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
	 * @param {string} raw              JSON text of the cookie.
	 * @param {number} expectedRevision Current consent revision. A record with another revision is not valid.
	 * @return {{categories: string[], services: Object.<string, string[]>}|null} Normalized record, or null.
	 */
	function parse(raw, expectedRevision) {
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
			} catch {
				raw = '';
			}
		}
		return parse(raw, expectedRevision);
	}

	/**
	 * Copy a category => service IDs map and add the embed services to the
	 * marketing category, as bootstrap.js does for CookieConsent.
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
			for (let i = 0; i < EMBED_SERVICES.length; i++) {
				if (!has(result.marketing, EMBED_SERVICES[i])) {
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
	 * Whether the category and every defined service in it are accepted.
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
			if (!has(consent.services[category], defined[i])) {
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
			return !has(EMBED_SERVICES, service);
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
			if (!has(EMBED_SERVICES, accepted[i])) {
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
	 * Categories that grant their Google Consent Mode signals, in consent order.
	 *
	 * @param {Object} consent          Normalized consent record, or null.
	 * @param {Object} categoryServices Defined services per category.
	 * @return {string[]} Category IDs.
	 */
	function signalCategories(consent, categoryServices) {
		if (!consent) {
			return [];
		}
		return consent.categories.filter(function (category) {
			return categoryGrantsSignals(consent, category, categoryServices);
		});
	}

	/**
	 * Build the gtag('consent', 'update') payload.
	 *
	 * @param {Object}                 consent          Normalized consent record, or null.
	 * @param {Object.<string,string>} mapping          Signal => category ID.
	 * @param {Object}                 categoryServices Defined services per category.
	 * @return {Object.<string,string>} Signal => 'granted' or 'denied'.
	 */
	function gcmSignals(consent, mapping, categoryServices) {
		const result = {};
		const granted = signalCategories(consent, categoryServices);
		for (const signal in mapping) {
			if (!Object.prototype.hasOwnProperty.call(mapping, signal)) {
				continue;
			}
			const category = mapping[signal];
			result[signal] =
				signal === 'security_storage' ||
				category === 'necessary' ||
				has(granted, category)
					? 'granted'
					: 'denied';
		}
		return result;
	}

	root.tdccConsentScope = Object.freeze({
		EMBED_SERVICES: EMBED_SERVICES.slice(),
		normalize,
		parse,
		read,
		withEmbedServices,
		isServiceAccepted,
		isWholeCategoryAccepted,
		isEverythingAccepted,
		allowsCategoryScripts,
		categoryGrantsSignals,
		signalCategories,
		gcmSignals,
	});
})();
