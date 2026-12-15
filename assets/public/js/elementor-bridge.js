/**
 * Elementor bridge: videos of the Elementor Video widget, background videos
 * and popups wait for consent.
 *
 * Elementor prints a YouTube video as an empty element and creates the player
 * in the browser with the YouTube player script. That script alone already
 * sends the IP address of the visitor to YouTube.
 *
 * @package
 */
(function () {
	'use strict';

	// Player services that Elementor loads a script for.
	const PLAYER_SERVICES = ['youtube', 'vimeo'];

	// The same addresses that Elementor accepts for a YouTube video.
	const YOUTUBE_ID =
		/^(?:https?:\/\/)?(?:www\.)?(?:m\.)?(?:youtu\.be\/|youtube\.com\/(?:(?:watch)?\?(?:.*&)?vi?=|(?:embed|v|vi|user|shorts)\/))([^?&"'>]+)/;

	/**
	 * Check the consent for one video service. Other providers need the whole
	 * marketing category.
	 *
	 * @param {string} type Video type of the widget.
	 * @return {boolean} True when the video may load.
	 */
	function isAllowed(type) {
		const api = window.TuedionCookie;
		if (!api) {
			return false;
		}
		return PLAYER_SERVICES.includes(type)
			? api.isServiceAccepted(type, 'marketing')
			: api.isCategoryAllowed('marketing');
	}

	/**
	 * Read the settings that Elementor prints for a widget.
	 *
	 * @param {Element|null} widget Widget element.
	 * @return {Object} Settings, or an empty object.
	 */
	function readSettings(widget) {
		try {
			return (
				JSON.parse(
					(widget && widget.getAttribute('data-settings')) || '{}'
				) || {}
			);
		} catch {
			return {};
		}
	}

	/**
	 * Keep the player scripts of YouTube and Vimeo back until the visitor
	 * accepts the service. Elementor asks again every 350 ms, so the player
	 * starts after consent without more code.
	 *
	 * @param {Object|undefined} utils Property "utils" of elementorFrontend.
	 */
	function holdPlayerScripts(utils) {
		PLAYER_SERVICES.forEach(function (service) {
			const loader = utils && utils[service];
			if (!loader || typeof loader.insertAPI !== 'function') {
				return;
			}
			const insertAPI = loader.insertAPI;
			loader.insertAPI = function () {
				if (isAllowed(service)) {
					insertAPI.call(this);
				}
			};
		});
	}

	/**
	 * Hold the player scripts as soon as Elementor creates its loaders. The
	 * widgets start in the same step, so a later event would be too late.
	 */
	function watchElementor() {
		const frontend = window.elementorFrontend;
		if (!frontend) {
			return;
		}
		if (frontend.utils) {
			holdPlayerScripts(frontend.utils);
			return;
		}
		let utils;
		Object.defineProperty(frontend, 'utils', {
			configurable: true,
			enumerable: true,
			get() {
				return utils;
			},
			set(value) {
				utils = value;
				holdPlayerScripts(value);
			},
		});
	}

	/**
	 * Build the address of the YouTube player from the widget settings.
	 *
	 * @param {Object} settings Widget settings.
	 * @return {string} Address, or an empty string without a video ID.
	 */
	function getYouTubeAddress(settings) {
		const match = String(settings.youtube_url || '').match(YOUTUBE_ID);
		if (!match) {
			return '';
		}
		const params = new URLSearchParams({
			controls: settings.controls ? '1' : '0',
			rel: settings.rel ? '1' : '0',
			playsinline: settings.play_on_mobile ? '1' : '0',
		});
		['autoplay', 'mute', 'cc_load_policy'].forEach(function (name) {
			if (settings[name]) {
				params.set(name, '1');
			}
		});
		['start', 'end'].forEach(function (name) {
			if (parseInt(settings[name], 10) > 0) {
				params.set(name, String(parseInt(settings[name], 10)));
			}
		});
		if (settings.loop) {
			params.set('loop', '1');
			params.set('playlist', match[1]);
		}
		return (
			'https://www.youtube' +
			(settings.yt_privacy ? '-nocookie' : '') +
			'.com/embed/' +
			encodeURIComponent(match[1]) +
			'?' +
			params.toString()
		);
	}

	/**
	 * Show a placeholder in each YouTube widget without a cover image.
	 * Elementor must not start its own player there, so the widget loses its
	 * video type. The iframe becomes a placeholder in bootstrap.js.
	 */
	function coverVideos() {
		if (isAllowed('youtube')) {
			return;
		}
		document
			.querySelectorAll('.elementor-widget-video[data-settings]')
			.forEach(function (widget) {
				const settings = readSettings(widget);
				const box = widget.querySelector('.elementor-video');
				const address = getYouTubeAddress(settings);
				const hasCover =
					settings.show_image_overlay &&
					settings.image_overlay &&
					settings.image_overlay.url;
				if (
					settings.video_type !== 'youtube' ||
					!box ||
					!address ||
					hasCover
				) {
					return;
				}

				delete settings.video_type;
				widget.setAttribute('data-settings', JSON.stringify(settings));

				const iframe = document.createElement('iframe');
				iframe.className = 'elementor-video-iframe';
				iframe.setAttribute('allowfullscreen', '');
				iframe.setAttribute('src', address);
				box.replaceWith(iframe);
			});
	}

	/**
	 * Open the preferences window when a visitor without consent clicks the
	 * cover image of a video. Runs before the click handler of Elementor.
	 *
	 * @param {Event} event Click or key event.
	 */
	function onCoverClick(event) {
		if (
			event.type === 'keydown' &&
			event.key !== 'Enter' &&
			event.key !== ' '
		) {
			return;
		}
		const cover =
			event.target instanceof Element &&
			event.target.closest(
				'.elementor-widget-video .elementor-custom-embed-play, .elementor-widget-video .elementor-custom-embed-image-overlay'
			);
		if (!cover) {
			return;
		}
		const widget = cover.closest('.elementor-widget-video');
		if (isAllowed(String(readSettings(widget).video_type || ''))) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		if (window.TuedionCookie) {
			window.TuedionCookie.showPreferences();
		}
	}

	document.addEventListener('click', onCoverClick, true);
	document.addEventListener('keydown', onCoverClick, true);

	/**
	 * Prepare the page. Elementor starts in a jQuery ready callback, which
	 * runs after the DOMContentLoaded listeners of the document.
	 */
	function start() {
		watchElementor();
		coverVideos();
		if (window.jQuery) {
			window.jQuery(document).on('elementor/popup/show', function () {
				if (window.TuedionCookie) {
					window.TuedionCookie.activateIframes();
				}
			});
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start, true);
	} else {
		start();
	}
})();
