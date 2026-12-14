/**
 * Tuedion Cookie: placeholder guard.
 *
 * IframeManager builds a consent placeholder for every
 * div[data-service="youtube|vimeo|google-maps"] on the page. Such a div can
 * come from post content, so a user without the unfiltered_html capability
 * can write its attributes. IframeManager:
 * - inserts data-title as HTML;
 * - puts data-id into the embed URL (for Google Maps, data-id is the URL);
 * - copies every data-iframe-* attribute to the iframe;
 * - loads data-thumbnail before consent.
 *
 * bootstrap.js calls guardAll() before each IframeManager run. After it:
 * - data-title holds no markup;
 * - data-id is a YouTube or Vimeo video ID, or an https Google Maps URL;
 * - no data-iframe-* attribute is left;
 * - data-thumbnail is left only for a YouTube image from i.ytimg.com, and
 *   only when the site owner turned video thumbnails on.
 * A div that fails the ID check loses data-service, so IframeManager
 * ignores it.
 */

(function () {
	'use strict';

	const root = window;

	/** Services that IframeManager handles. */
	const SERVICES = ['youtube', 'vimeo', 'google-maps'];

	const YOUTUBE_ID = /^[A-Za-z0-9_-]{11}$/;
	const VIMEO_ID = /^[0-9]{1,15}$/;
	// google.com, a country domain (google.de, google.co.uk, google.com.tr),
	// with an optional www. or maps. prefix. No other top-level domains.
	const GOOGLE_HOST =
		/^(?:www\.|maps\.)?google\.(?:com|[a-z]{2}|co\.[a-z]{2}|com\.[a-z]{2})$/;
	const MAPS_PATH = /^\/maps(?:\/|$)/;
	const IFRAME_PREFIX = 'data-iframe-';

	/**
	 * Make a title safe for insertion as HTML. Without "<" no element can be
	 * created; ">" is escaped as well. The result does not change when it is
	 * escaped again, so repeated IframeManager runs are safe.
	 *
	 * @param {unknown} title Raw title.
	 * @return {string} Title text.
	 */
	function escapeTitle(title) {
		return String(title === null || title === undefined ? '' : title)
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;');
	}

	/**
	 * The normalized Google Maps embed URL (always https), or null when the URL
	 * is not an http(s) URL on a Google host with a /maps path.
	 *
	 * @param {string} value   Raw URL.
	 * @param {string} baseUrl Page URL, for protocol-relative URLs.
	 * @return {string|null} Normalized URL, or null.
	 */
	function normalizeMapUrl(value, baseUrl) {
		let url;
		try {
			url = new URL(String(value || '').trim(), baseUrl);
		} catch {
			return null;
		}
		if (url.protocol !== 'https:' && url.protocol !== 'http:') {
			return null;
		}
		if (url.username || url.password) {
			return null;
		}
		if (!GOOGLE_HOST.test(url.hostname.toLowerCase())) {
			return null;
		}
		if (!MAPS_PATH.test(url.pathname)) {
			return null;
		}
		url.protocol = 'https:';
		// href percent-encodes quotes, spaces and angle brackets.
		return url.href;
	}

	/**
	 * The normalized data-id for the service, or null when it is not valid.
	 *
	 * @param {string} service Service ID.
	 * @param {string} id      Raw data-id.
	 * @param {string} baseUrl Page URL.
	 * @return {string|null} Normalized ID, or null.
	 */
	function normalizeId(service, id, baseUrl) {
		const value = String(id || '').trim();
		if (service === 'youtube') {
			return YOUTUBE_ID.test(value) ? value : null;
		}
		if (service === 'vimeo') {
			return VIMEO_ID.test(value) ? value : null;
		}
		if (service === 'google-maps') {
			return normalizeMapUrl(value, baseUrl);
		}
		return null;
	}

	/**
	 * Whether a data-thumbnail value may stay. Only a YouTube image of the same
	 * video from i.ytimg.com, and only when thumbnails are on.
	 *
	 * @param {string}  service    Service ID.
	 * @param {string}  id         Normalized video ID.
	 * @param {string}  value      Raw data-thumbnail.
	 * @param {boolean} thumbnails Whether the site owner turned thumbnails on.
	 * @return {boolean} True when the thumbnail may stay.
	 */
	function isAllowedThumbnail(service, id, value, thumbnails) {
		if (thumbnails !== true || service !== 'youtube') {
			return false;
		}
		const prefix = 'https://i.ytimg.com/vi/' + id + '/';
		const rest = String(value || '').slice(prefix.length);
		return (
			String(value || '').indexOf(prefix) === 0 &&
			/^[a-z0-9_]{1,32}\.(?:jpg|webp)$/.test(rest)
		);
	}

	/**
	 * Check and clean one placeholder element.
	 *
	 * @param {Element} element            Placeholder element.
	 * @param {Object}  options            Options.
	 * @param {boolean} options.thumbnails Whether video thumbnails are on.
	 * @param {string}  options.baseUrl    Page URL.
	 * @return {boolean} True when the element stays a placeholder.
	 */
	function guard(element, options) {
		const opts = options || {};
		const service = element.getAttribute('data-service');
		if (SERVICES.indexOf(service) === -1) {
			return false;
		}

		const names = element.getAttributeNames();
		for (let i = 0; i < names.length; i++) {
			if (names[i].toLowerCase().indexOf(IFRAME_PREFIX) === 0) {
				element.removeAttribute(names[i]);
			}
		}

		const id = normalizeId(
			service,
			element.getAttribute('data-id'),
			opts.baseUrl
		);
		if (id === null) {
			element.removeAttribute('data-service');
			element.removeAttribute('data-id');
			element.removeAttribute('data-thumbnail');
			element.removeAttribute('data-title');
			element.setAttribute('data-tdcc-invalid-embed', service);
			return false;
		}
		if (element.getAttribute('data-id') !== id) {
			element.setAttribute('data-id', id);
		}

		if (element.hasAttribute('data-thumbnail')) {
			const thumbnail = element.getAttribute('data-thumbnail');
			if (!isAllowedThumbnail(service, id, thumbnail, opts.thumbnails)) {
				element.removeAttribute('data-thumbnail');
			}
		}

		if (element.hasAttribute('data-title')) {
			const title = element.getAttribute('data-title');
			const safe = escapeTitle(title);
			if (safe !== title) {
				element.setAttribute('data-title', safe);
			}
		}
		return true;
	}

	/**
	 * Check and clean every placeholder in the document.
	 *
	 * @param {Document} doc     Document.
	 * @param {Object}   options Options for guard().
	 * @return {number} Number of elements that lost their placeholder role.
	 */
	function guardAll(doc, options) {
		const elements = doc.querySelectorAll('div[data-service]');
		let removed = 0;
		for (let i = 0; i < elements.length; i++) {
			const service = elements[i].getAttribute('data-service');
			if (
				SERVICES.indexOf(service) !== -1 &&
				!guard(elements[i], options)
			) {
				removed++;
			}
		}
		return removed;
	}

	root.tdccPlaceholderGuard = Object.freeze({
		SERVICES: SERVICES.slice(),
		escapeTitle,
		normalizeId,
		isAllowedThumbnail,
		guard,
		guardAll,
	});
})();
