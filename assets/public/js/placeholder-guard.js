/**
 * Tuedion Cookie: placeholder guard.
 *
 * IframeManager builds a consent placeholder for every
 * div[data-service="youtube|vimeo|google-maps|..."] on the page. Such a div can
 * come from post content, so a user without the unfiltered_html capability
 * can write its attributes. IframeManager:
 * - inserts data-title as HTML;
 * - uses data-id as the embed URL;
 * - copies every data-iframe-* attribute to the iframe;
 * - puts data-params after the embed URL;
 * - loads data-thumbnail before consent.
 *
 * bootstrap.js calls guardAll() before each IframeManager run. After it:
 * - data-title holds no markup;
 * - data-id is an https URL of the service. The guard makes it from the video
 *   ID of a YouTube or Vimeo placeholder;
 * - no data-iframe-* attribute is left;
 * - data-params holds only documented player parameters, and none for a map;
 * - data-thumbnail is left only for a YouTube image from i.ytimg.com, and
 *   only when the site owner turned video thumbnails on.
 * A div that fails the ID check loses data-service, so IframeManager
 * ignores it. The same applies to a div in a <label>: a click on the text of
 * the label would press the consent button.
 */

(function () {
	'use strict';

	const root = window;

	/**
	 * Services with their own rules. Others come from options.embeds, see
	 * Iframe_Enforcer::get_other_embeds() (PHP).
	 */
	const SERVICES = ['youtube', 'vimeo', 'google-maps'];

	const YOUTUBE_ID = /^[A-Za-z0-9_-]{11}$/;
	const VIMEO_ID = /^[0-9]{1,15}$/;
	const YOUTUBE_URL =
		/^https:\/\/www\.youtube(?:-nocookie)?\.com\/embed\/([A-Za-z0-9_-]{11})$/;
	const VIMEO_URL =
		/^https:\/\/(?:player\.vimeo\.com\/video\/[0-9]{1,15}|vimeo\.com\/(?:(?:showcase|album)\/[0-9]+\/embed2?|event\/[0-9]+\/embed(?:\/[0-9a-f]+)?(?:\/interaction)?))$/;
	/** Values in the place of a video ID that have no cover image. */
	const NO_COVER = ['videoseries', 'live_stream'];
	// Google's country domains without the "google." part. The same list as
	// Iframe_Enforcer::GOOGLE_DOMAINS (PHP); a test compares them.
	const GOOGLE_DOMAINS = (
		'com ad ae com.af com.ag al am co.ao com.ar as at com.au az ba com.bd ' +
		'be bf bg com.bh bi bj com.bn com.bo com.br bs bt co.bw by com.bz ca ' +
		'cd cf cg ch ci co.ck cl cm cn com.co co.cr com.cu cv com.cy cz de dj ' +
		'dk dm com.do dz com.ec ee com.eg es com.et fi com.fj fm fr ga ge gg ' +
		'com.gh com.gi gl gm gr com.gt gy com.hk hn hr ht hu co.id ie co.il ' +
		'im co.in iq is it je com.jm jo co.jp co.ke com.kh ki kg co.kr com.kw ' +
		'kz la com.lb li lk co.ls lt lu lv com.ly co.ma md me mg mk ml com.mm ' +
		'mn com.mt mu mv mw com.mx com.my co.mz com.na com.ng com.ni ne nl no ' +
		'com.np nr nu co.nz com.om com.pa com.pe com.pg com.ph com.pk pl pn ' +
		'com.pr ps pt com.py com.qa ro ru rw com.sa com.sb sc se com.sg sh si ' +
		'sk com.sl sn so sm sr st com.sv td tg co.th com.tj tl tm tn to ' +
		'com.tr tt com.tw co.tz com.ua co.ug co.uk com.uy co.uz com.vc co.ve ' +
		'co.vi com.vn vu ws rs co.za co.zm co.zw cat'
	)
		.split(' ')
		.map(function (domain) {
			return 'google.' + domain;
		});
	const MAPS_PATH = /^\/maps(?:\/|$)/;
	const IFRAME_PREFIX = 'data-iframe-';

	/**
	 * Player parameters that may stay, per service: the names in the player
	 * documentation of YouTube and Vimeo, plus "mute" (YouTube) and the private
	 * video hash "h", the API names and the time range (Vimeo). Others are
	 * removed, for example the share ID "si" of YouTube.
	 */
	const PLAYER_PARAMS = {
		youtube:
			'autoplay cc_lang_pref cc_load_policy channel clip clipt color controls disablekb enablejsapi end fs hl iv_load_policy list listType loop modestbranding mute origin playlist playsinline rel start',
		vimeo: 'h airplay api app_id ask_ai audio_track audiotrack autopause autoplay background badge byline cc chapter_id chapters chromecast color colors controls dnt end_time fullscreen initial_quality interactive_markers interactive_params keyboard loop max_quality min_quality muted pip play_button_position player_id playsinline portrait preload progress_bar quality quality_selector responsive skipping_forward speed start_time texttrack thumbnail_id title transcript transparent unmute_button vimeo_logo volume watch_full_video',
	};
	const PARAM_VALUE = /^[\w.,:=/~+ -]{0,200}$/;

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
	 * @param {string}   value     Raw URL.
	 * @param {string}   baseUrl   Page URL, for protocol-relative URLs.
	 * @param {string[]} [domains] Allowed domains, default GOOGLE_DOMAINS.
	 * @return {string|null} Normalized URL, or null.
	 */
	function normalizeMapUrl(value, baseUrl, domains) {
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
		const host = url.hostname.toLowerCase();
		const domain = host.replace(/^(?:www|maps)\./, '');
		if ((domains || GOOGLE_DOMAINS).indexOf(domain) === -1) {
			return null;
		}
		// On maps.google.com the address can have no path.
		const isMapsHome =
			host.indexOf('maps.') === 0 && /^\/*$/.test(url.pathname);
		if (!MAPS_PATH.test(url.pathname) && !isMapsHome) {
			return null;
		}
		url.protocol = 'https:';
		// href percent-encodes quotes, spaces and angle brackets.
		return url.href;
	}

	/**
	 * The https URL when it is on one of the hosts or below it, or null.
	 *
	 * @param {string}   value   Raw URL.
	 * @param {string}   baseUrl Page URL, for protocol-relative URLs.
	 * @param {string[]} hosts   Hosts of the service.
	 * @return {string|null} Normalized URL, or null.
	 */
	function normalizeHostUrl(value, baseUrl, hosts) {
		let url;
		try {
			url = new URL(value, baseUrl);
		} catch {
			return null;
		}
		const host = url.hostname.toLowerCase();
		if (
			(url.protocol !== 'https:' && url.protocol !== 'http:') ||
			url.username ||
			url.password ||
			!hosts.some(function (allowed) {
				return (
					host === allowed ||
					host.slice(-allowed.length - 1) === '.' + allowed
				);
			})
		) {
			return null;
		}
		url.protocol = 'https:';
		return url.href;
	}

	/**
	 * The embed URL for a data-id, or null when the data-id is not valid.
	 *
	 * @param {string}                             service       Service ID.
	 * @param {string}                             id            Raw data-id: a video ID or a URL.
	 * @param {string}                             baseUrl       Page URL.
	 * @param {string[]}                           [mapsDomains] Allowed domains for a map.
	 * @param {Object.<string, {hosts: string[]}>} [embeds]      Other services.
	 * @return {string|null} Embed URL without player parameters, or null.
	 */
	function embedUrl(service, id, baseUrl, mapsDomains, embeds) {
		const value = String(id || '').trim();
		if (service === 'youtube') {
			if (YOUTUBE_ID.test(value)) {
				return 'https://www.youtube.com/embed/' + value;
			}
			return YOUTUBE_URL.test(value) ? value : null;
		}
		if (service === 'vimeo') {
			if (VIMEO_ID.test(value)) {
				return 'https://player.vimeo.com/video/' + value;
			}
			return VIMEO_URL.test(value) ? value : null;
		}
		if (service === 'google-maps') {
			return normalizeMapUrl(value, baseUrl, mapsDomains);
		}
		if (isOtherEmbed(service, embeds)) {
			return normalizeHostUrl(value, baseUrl, embeds[service].hosts);
		}
		return null;
	}

	/**
	 * Whether the service is one of the other services with iframes.
	 *
	 * @param {string} service  Service ID.
	 * @param {Object} [embeds] Other services.
	 * @return {boolean} True for such a service.
	 */
	function isOtherEmbed(service, embeds) {
		return (
			!!embeds &&
			Object.prototype.hasOwnProperty.call(embeds, service) &&
			Array.isArray(embeds[service].hosts)
		);
	}

	/**
	 * The player parameters that may follow the embed URL.
	 *
	 * @param {string} service Service ID.
	 * @param {string} params  Raw data-params.
	 * @param {string} baseUrl Page URL. "origin" stays only for the page itself.
	 * @return {string} Query string without "?", empty when nothing is left.
	 */
	function normalizeParams(service, params, baseUrl) {
		const names = (PLAYER_PARAMS[service] || '').split(' ');
		const result = new URLSearchParams();
		new URLSearchParams(String(params || '')).forEach(
			function (value, name) {
				if (
					names.indexOf(name) !== -1 &&
					PARAM_VALUE.test(value) &&
					(name !== 'origin' || value === new URL(baseUrl).origin)
				) {
					result.set(name, value);
				}
			}
		);
		return result.toString();
	}

	/**
	 * Whether a data-thumbnail value may stay. Only a YouTube image of the same
	 * video from i.ytimg.com, and only when thumbnails are on.
	 *
	 * @param {string}  service    Service ID.
	 * @param {string}  id         Video ID.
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
	 * @param {Element}  element               Placeholder element.
	 * @param {Object}   options               Options.
	 * @param {boolean}  options.thumbnails    Whether video thumbnails are on.
	 * @param {string}   options.baseUrl       Page URL.
	 * @param {string[]} [options.mapsDomains] Allowed domains for a map.
	 * @param {Object}   [options.embeds]      Other services with their hosts.
	 * @return {boolean} True when the element stays a placeholder.
	 */
	function guard(element, options) {
		const opts = options || {};
		const service = element.getAttribute('data-service');
		if (
			SERVICES.indexOf(service) === -1 &&
			!isOtherEmbed(service, opts.embeds)
		) {
			return false;
		}

		const names = element.getAttributeNames();
		for (let i = 0; i < names.length; i++) {
			if (names[i].toLowerCase().indexOf(IFRAME_PREFIX) === 0) {
				element.removeAttribute(names[i]);
			}
		}

		const url = element.closest('label')
			? null
			: embedUrl(
					service,
					element.getAttribute('data-id'),
					opts.baseUrl,
					opts.mapsDomains,
					opts.embeds
				);
		if (url === null) {
			element.removeAttribute('data-service');
			element.removeAttribute('data-id');
			element.removeAttribute('data-thumbnail');
			element.removeAttribute('data-title');
			element.setAttribute('data-tdcc-invalid-embed', service);
			return false;
		}
		if (element.getAttribute('data-id') !== url) {
			element.setAttribute('data-id', url);
		}

		if (element.hasAttribute('data-params')) {
			const params = normalizeParams(
				service,
				element.getAttribute('data-params'),
				opts.baseUrl
			);
			if (params) {
				element.setAttribute('data-params', params);
			} else {
				element.removeAttribute('data-params');
			}
		}

		const video = YOUTUBE_URL.exec(url);
		const thumbnail = element.getAttribute('data-thumbnail');
		if (
			thumbnail !== null &&
			!isAllowedThumbnail(
				service,
				video && video[1],
				thumbnail,
				opts.thumbnails
			)
		) {
			element.removeAttribute('data-thumbnail');
		}
		if (
			opts.thumbnails === true &&
			video &&
			NO_COVER.indexOf(video[1]) === -1 &&
			!element.hasAttribute('data-thumbnail')
		) {
			element.setAttribute(
				'data-thumbnail',
				'https://i.ytimg.com/vi/' + video[1] + '/hqdefault.jpg'
			);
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
			if (
				!guard(elements[i], options) &&
				elements[i].hasAttribute('data-tdcc-invalid-embed')
			) {
				removed++;
			}
		}
		return removed;
	}

	root.tdccPlaceholderGuard = Object.freeze({
		SERVICES: SERVICES.slice(),
		escapeTitle,
		embedUrl,
		normalizeParams,
		isAllowedThumbnail,
		guard,
		guardAll,
	});
})();
