/* global iframemanager */
/**
 * Tuedion Cookie — Public Bootstrap
 * Connects Orest Bida vanilla-cookieconsent with Tuedion Event Bridge,
 * handles dynamic iframe placeholder unlocking, and manages reload on revoke.
 */

(function () {
	'use strict';

	const config = window.tuedionCookieConfig || {};
	// Consent rules shared with Google Consent Mode (consent-scope.js).
	const scope = window.tdccConsentScope || null;
	const cleaner = window.tdccCookieCleaner;
	let lastAcceptedCategories = [];
	let lastAcceptedServices = {};
	// True after CookieConsent has read the consent record. Before that, the
	// cookie is read directly.
	let consentApiReady = false;

	if (config.disableModal) {
		// eslint-disable-next-line no-console -- Debug switch ?tdcc_disable_modal=1: tell the developer why no banner shows.
		console.warn(
			'[Tuedion Cookie] Modal & CookieConsent execution bypassed (?tdcc_disable_modal=1).'
		);
		return;
	}

	if (!scope) {
		// Fail closed: blocked scripts and embeds stay blocked.
		// eslint-disable-next-line no-console -- Report a broken install to the site owner.
		console.error(
			'[Tuedion Cookie] consent-scope.js did not load. Consent features are off.'
		);
		return;
	}

	// Post content can copy every class name and attribute of this plugin. So
	// the elements that IframeManager built on this page are known by object
	// (covers) or by a random value that the page HTML cannot contain (frames).
	const ownCovers = new WeakSet();

	// CookieConsent and IframeManager do not start when these flags are set. An
	// element with such an id in the page content would set them.
	['_ccRun', '_imRun'].forEach(function (flag) {
		if (window[flag] !== true) {
			window[flag] = false;
		}
	});

	const ownFrameToken = Math.random().toString(36).slice(2);

	/**
	 * 0. PostMessage Shield: Prevents DOMException flood from Elementor / YouTube API polling.
	 * When an unconsented embed frame is blocked or about:blank, third-party scripts (Elementor, YT API)
	 * continuously send postMessage to 'https://www.youtube.com' or 'https://player.vimeo.com'.
	 * The browser checks recipient window origin against targetOrigin and throws DOMException if mismatched.
	 * We intercept postMessage and silently absorb attempts directed to unconsented same-origin / blank frames.
	 */
	function setupPostMessageProtection() {
		if (
			typeof Window === 'undefined' ||
			!Window.prototype ||
			!Window.prototype.postMessage
		) {
			return;
		}

		const nativePostMessage = Window.prototype.postMessage;
		// The third native parameter (transfer) reaches nativePostMessage through arguments.
		Window.prototype.postMessage = function (message, targetOrigin) {
			try {
				if (
					targetOrigin &&
					targetOrigin !== '*' &&
					targetOrigin !== '/'
				) {
					const targetStr = String(targetOrigin).toLowerCase();
					if (
						targetStr.indexOf('youtube') !== -1 ||
						targetStr.indexOf('vimeo') !== -1
					) {
						try {
							// If this window is about:blank or on the current domain, origins do not match targetOrigin
							const winLoc = this.location.href;
							if (
								winLoc === 'about:blank' ||
								winLoc === '' ||
								winLoc.indexOf(window.location.origin) === 0
							) {
								// Silently absorb postMessage to neutralized frame
								return;
							}
						} catch {
							// Accessing this.location throws cross-origin error only when the iframe
							// is already a REAL cross-origin frame (e.g. real youtube.com embed after consent).
							// In this case, pass through to native postMessage!
						}
					}
				}
				return nativePostMessage.apply(this, arguments);
			} catch (err) {
				// Absorb target origin mismatch DOMException cleanly
				if (
					err &&
					err.name === 'DOMException' &&
					typeof targetOrigin === 'string' &&
					(targetOrigin.indexOf('youtube') !== -1 ||
						targetOrigin.indexOf('vimeo') !== -1)
				) {
					return;
				}
				throw err;
			}
		};
	}

	// Execute postMessage protection immediately before any vendor script attaches listeners
	setupPostMessageProtection();

	// A page cache can keep a page from before version 1.6.4. Its visitors were told
	// that marketing opens YouTube, Vimeo and Google Maps, whatever category lists them.
	if (!config.embedsFollowCategory) {
		Object.values(config.categories || {}).forEach(function (category) {
			const services = (category && category.services) || {};
			scope.EMBED_SERVICES.forEach(function (service) {
				delete services[service];
			});
		});
	}

	/**
	 * The embed services of this page: YouTube, Vimeo and Google Maps, and the
	 * others that Iframe_Enforcer::get_other_embeds() (PHP) lists.
	 */
	const otherEmbeds = config.embeds || {};
	const embedServices = scope.EMBED_SERVICES.concat(Object.keys(otherEmbeds));

	/**
	 * Embed services that the visitor accepted on this page only. CookieConsent
	 * does not know an embed that another script added after the start.
	 */
	const acceptedHere = new Set();

	/**
	 * The consent category of an embed service: the one that lists the service
	 * in the configuration, as Cookie_Rules::get_service_category() (PHP).
	 *
	 * @param {string} service Embed service ID.
	 * @return {string} Category ID.
	 */
	function embedCategory(service) {
		const has = function (map, key) {
			return Object.prototype.hasOwnProperty.call(map || {}, key);
		};
		const categories = config.categories || {};
		const listed = Object.keys(categories).find(function (id) {
			return has(categories[id] && categories[id].services, service);
		});
		if (listed) {
			return listed;
		}
		return has(otherEmbeds, service) &&
			has(categories, otherEmbeds[service].category)
			? otherEmbeds[service].category
			: 'marketing';
	}

	/**
	 * Options for the placeholder guard.
	 *
	 * @return {Object} Options.
	 */
	function guardOptions() {
		return {
			thumbnails: config.videoThumbnails === true,
			baseUrl: window.location.href,
			mapsDomains: config.mapsDomains,
			embeds: otherEmbeds,
		};
	}

	/**
	 * Defined services per category, as CookieConsent sees them (with the
	 * embed services that prepareConfig() adds).
	 *
	 * @return {Object.<string, string[]>} Category ID => service IDs.
	 */
	function categoryServices() {
		const map = {};
		const categories = config.categories || {};
		for (const id in categories) {
			if (Object.prototype.hasOwnProperty.call(categories, id)) {
				const services = categories[id] && categories[id].services;
				map[id] =
					services && typeof services === 'object'
						? Object.keys(services)
						: [];
			}
		}
		return scope.withEmbedServices(map);
	}

	/**
	 * The visitor's consent record. Before CookieConsent has started, it is read
	 * from the cookie, and a record from another revision does not count.
	 *
	 * @return {Object|null} Normalized consent record, or null.
	 */
	function currentConsent() {
		const cc = window.CookieConsent;
		if (
			consentApiReady &&
			cc &&
			typeof cc.getUserPreferences === 'function'
		) {
			if (
				typeof cc.validConsent === 'function' &&
				!cc.validConsent() &&
				config.mode !== 'opt-out'
			) {
				return null;
			}
			return scope.normalize(cc.getUserPreferences());
		}
		const cookie = config.cookie || {};
		return scope.read(
			cookie.name || 'cc_cookie',
			typeof config.revision === 'number' ? config.revision : undefined
		);
	}

	/**
	 * Whether the visitor accepted the service.
	 *
	 * @param {string} service  Service ID.
	 * @param {string} category Category ID.
	 * @return {boolean} True when the service is accepted.
	 */
	function isServiceAccepted(service, category) {
		return scope.isServiceAccepted(currentConsent(), category, service);
	}

	/**
	 * Whether consent covers the whole category, so that scripts without a
	 * data-service attribute may run (consent-scope.js allowsCategoryScripts).
	 *
	 * @param {string} category Category ID.
	 * @return {boolean} True when the category is allowed as a whole.
	 */
	function isCategoryAllowed(category) {
		return scope.allowsCategoryScripts(
			currentConsent(),
			category,
			categoryServices()
		);
	}

	/**
	 * Whether embeds may load. Consent is per service: accepting one video
	 * service does not open the other embed services.
	 *
	 * @param {string} [service] Embed service ID. Without it: whether every embed service is accepted.
	 * @return {boolean} Whether the visitor accepted it.
	 */
	function hasEmbedConsent(service) {
		return (service ? [service] : embedServices).every(function (id) {
			const category = embedCategory(id);
			return (
				category === 'necessary' ||
				acceptedHere.has(id) ||
				isServiceAccepted(id, category)
			);
		});
	}

	/**
	 * Accept one service from a placeholder button. The services that the
	 * visitor accepted before in the category stay accepted. The category as a
	 * whole is never accepted here.
	 *
	 * @param {string} service  Service ID.
	 * @param {string} category Category ID.
	 * @return {boolean} False when CookieConsent does not know the service or category.
	 */
	function acceptPlaceholderService(service, category) {
		const cc = window.CookieConsent;
		if (
			!service ||
			!category ||
			!cc ||
			typeof cc.acceptService !== 'function'
		) {
			return false;
		}
		const prefs =
			typeof cc.getUserPreferences === 'function'
				? cc.getUserPreferences()
				: null;
		const current =
			prefs &&
			prefs.acceptedServices &&
			Array.isArray(prefs.acceptedServices[category])
				? prefs.acceptedServices[category]
				: [];
		const wanted =
			current.indexOf(service) === -1
				? current.concat([service])
				: current.slice();
		// acceptService() returns false for an unknown service or category and
		// undefined after it has saved the choice.
		return cc.acceptService(wanted, category) !== false;
	}

	/**
	 * Accept one embed service after a click on its placeholder.
	 *
	 * @param {string} service Embed service ID.
	 */
	function acceptEmbed(service) {
		const category = embedCategory(service);
		acceptPlaceholderService(service, category);
		if (
			consentApiReady &&
			Object.prototype.hasOwnProperty.call(otherEmbeds, service) &&
			!isServiceAccepted(service, category)
		) {
			acceptedHere.add(service);
		}
	}

	/**
	 * Accept one whole category and keep every other choice of the visitor.
	 * CookieConsent's acceptCategory('x') replaces the accepted categories with
	 * [x], and acceptCategory([...]) resets every listed category to all its
	 * services. So:
	 * - a category with services is accepted with acceptService('all', x);
	 * - a category without services is added with acceptCategory([...]) only
	 *   when no accepted category has a partial service choice. Otherwise the
	 *   preferences window opens and the visitor decides.
	 *
	 * @param {string} category Category ID.
	 * @return {boolean} True when the category is accepted now.
	 */
	function unlockCategory(category) {
		const cc = window.CookieConsent;
		const defs = categoryServices();
		if (
			!cc ||
			!category ||
			!Object.prototype.hasOwnProperty.call(defs, category)
		) {
			return false;
		}
		if (defs[category].length > 0) {
			return cc.acceptService('all', category) !== false;
		}
		const consent = currentConsent();
		const accepted = consent ? consent.categories.slice() : [];
		if (accepted.indexOf(category) !== -1) {
			return true;
		}
		const partial = accepted.some(function (id) {
			return (
				defs[id] &&
				defs[id].length > 0 &&
				!scope.isWholeCategoryAccepted(consent, id, defs)
			);
		});
		if (partial) {
			cc.showPreferences();
			return false;
		}
		cc.acceptCategory(accepted.concat([category]));
		return true;
	}

	/**
	 * Scripts with data-category but without data-service, in a category that
	 * has services. CookieConsent runs such a script as soon as one service of
	 * its category is accepted, for example one video. They are taken from
	 * CookieConsent and run only when the whole category is allowed.
	 */
	const heldScripts = [];

	/**
	 * Take the scripts described above from CookieConsent. Call before run().
	 *
	 * @param {Object} cfg Processed CookieConsent configuration.
	 */
	function holdCategoryScripts(cfg) {
		const categories = (cfg && cfg.categories) || {};
		const nodes = document.querySelectorAll(
			'script[type="text/plain"][data-category]:not([data-service])'
		);
		for (let i = 0; i < nodes.length; i++) {
			const el = nodes[i];
			const category = el.getAttribute('data-category') || '';
			const definition = Object.prototype.hasOwnProperty.call(
				categories,
				category
			)
				? categories[category]
				: null;
			// Negated categories ("!marketing"), read-only categories and
			// categories without services stay with CookieConsent.
			if (
				!definition ||
				definition.readOnly ||
				!definition.services ||
				Object.keys(definition.services).length === 0
			) {
				continue;
			}
			el.removeAttribute('data-category');
			el.setAttribute('data-tdcc-held-category', category);
			heldScripts.push({ el, category, done: false });
		}
	}

	/**
	 * Replace a held script with a runnable copy, as CookieConsent does.
	 *
	 * @param {HTMLScriptElement} el   Held script element.
	 * @param {function(): void}  done Called when the next script may start.
	 */
	function activateHeldScript(el, done) {
		const script = document.createElement('script');
		const originalType = el.getAttribute('data-type');
		const dataSrc = el.getAttribute('data-src');
		const skip = [
			'type',
			'data-type',
			'data-src',
			'data-tdcc-held-category',
		];
		for (let i = 0; i < el.attributes.length; i++) {
			const attr = el.attributes[i];
			if (skip.indexOf(attr.name) === -1) {
				script.setAttribute(attr.name, attr.value);
			}
		}
		if (originalType) {
			script.type = originalType;
		}
		if (dataSrc) {
			script.src = dataSrc;
		}
		script.textContent = el.textContent;
		const src = script.getAttribute('src');
		// External classic scripts run one after another, so their order stays.
		const waits =
			!!src &&
			(!originalType ||
				originalType === 'text/javascript' ||
				originalType === 'module');
		if (waits) {
			script.onload = done;
			script.onerror = done;
		}
		if (el.parentNode) {
			el.parentNode.replaceChild(script, el);
		}
		if (!waits || !script.parentNode) {
			done();
		}
	}

	// Runs the held scripts whose category is now allowed as a whole.
	const runHeldScripts = scope.createQueue(
		heldScripts,
		isCategoryAllowed,
		activateHeldScript
	);

	/**
	 * Parse an URL into known embed service, data-id and player parameters. The
	 * same rules as Iframe_Enforcer::parse_embed_source() (PHP).
	 *
	 * @param {string} address Embed URL.
	 * @return {{service: string, id: string, params: string, originalSrc: string}|null} Embed, or null.
	 */
	function parseEmbedSource(address) {
		if (!address || /^\s*(?:about|data|javascript):/i.test(address)) {
			return null;
		}
		let url;
		try {
			url = new URL(String(address), window.location.href);
		} catch {
			return null;
		}
		const host = url.hostname.replace(/^(?:www|m)\./, '');
		const path = url.pathname;
		const query = url.search.slice(1);
		const embed = function (service, id, params) {
			return { service, id, params, originalSrc: url.href };
		};

		// 1. YouTube
		const noCookie = host === 'youtube-nocookie.com';
		if (host === 'youtube.com' || noCookie || host === 'youtu.be') {
			const short = host === 'youtu.be';
			const match = short
				? /^\/([A-Za-z0-9_-]{11})/.exec(path)
				: /^\/(?:embed|v|shorts|live)\/([A-Za-z0-9_-]{11})/.exec(path);
			let id = match && match[1];
			if (!id && !short && path === '/watch') {
				const watch = /^[A-Za-z0-9_-]{11}/.exec(
					url.searchParams.get('v') || ''
				);
				id = watch && watch[0];
			}
			if (!id && !short && query && /^\/embed\/*$/.test(path)) {
				// A playlist without a first video.
				id = 'videoseries';
			}
			if (id) {
				return embed(
					'youtube',
					noCookie
						? 'https://www.youtube-nocookie.com/embed/' + id
						: id,
					query
				);
			}
		}

		// 2. Vimeo
		if (host === 'vimeo.com' || host === 'player.vimeo.com') {
			const match = /^\/(?:video\/)?([0-9]+)(?:\/([0-9a-f]+))?/.exec(
				path
			);
			if (match) {
				// The path can hold the key of a private video. The player
				// needs it as "h".
				const key =
					match[2] && !url.searchParams.has('h')
						? 'h=' + match[2]
						: '';
				return embed(
					'vimeo',
					match[1],
					[key, query].filter(Boolean).join('&')
				);
			}
			if (
				host === 'vimeo.com' &&
				/^\/(?:(?:showcase|album)\/[0-9]+\/embed2?|event\/[0-9]+\/embed(?:\/[0-9a-f]+)?(?:\/interaction)?)\/?$/.test(
					path
				)
			) {
				return embed(
					'vimeo',
					'https://vimeo.com' + path.replace(/\/$/, ''),
					query
				);
			}
		}

		// 3. Google Maps and the other services. Without the guard file, every
		// address that looks like a map counts.
		const placeholderGuard = window.tdccPlaceholderGuard;
		if (!placeholderGuard) {
			return /google\.[a-z.]+\/maps|maps\.google\./i.test(url.href)
				? embed('google-maps', url.href, '')
				: null;
		}
		const service = ['google-maps']
			.concat(Object.keys(otherEmbeds))
			.find(function (id) {
				const options = guardOptions();
				return (
					placeholderGuard.embedUrl(
						id,
						url.href,
						options.baseUrl,
						options.mapsDomains,
						options.embeds
					) !== null
				);
			});
		return service ? embed(service, url.href, '') : null;
	}

	/**
	 * Whether IframeManager created the iframe on this page after consent.
	 *
	 * @param {HTMLIFrameElement} iframe Iframe element.
	 * @return {boolean} True for such an iframe.
	 */
	function isOwnFrame(iframe) {
		return iframe.getAttribute('data-tdcc-consented') === ownFrameToken;
	}

	/**
	 * Find the embed that an iframe loads. Lazy-load plugins use more than one
	 * address attribute, so one known embed address is enough. An iframe without
	 * any address takes the video of the Elementor widget around it.
	 *
	 * @param {HTMLIFrameElement} iframe Iframe element.
	 * @return {Object|null} Result of parseEmbedSource(), or null.
	 */
	function findEmbed(iframe) {
		let urls = [
			'data-tdcc-blocked-src',
			'data-original-src',
			'data-lazy-src',
			'data-src',
			'src',
		]
			.map(function (name) {
				return iframe.getAttribute(name);
			})
			.filter(function (url) {
				return url && !/^\s*(?:about|data):/i.test(url);
			});

		const widget = iframe.closest('.elementor-widget-video');
		if (widget && urls.length === 0) {
			try {
				const settings = JSON.parse(
					widget.getAttribute('data-settings')
				);
				urls = [settings.youtube_url, settings.vimeo_url];
			} catch {}
		}

		for (let i = 0; i < urls.length; i++) {
			const embed = parseEmbedSource(urls[i]);
			if (embed) {
				return embed;
			}
		}
		return null;
	}

	/**
	 * The name of an embed service.
	 *
	 * @param {string} service Embed service ID.
	 * @return {string} Name.
	 */
	function embedLabel(service) {
		const labels = {
			'google-maps': 'Google Maps',
			youtube: 'YouTube',
			vimeo: 'Vimeo',
		};
		return (
			labels[service] ||
			(otherEmbeds[service] && otherEmbeds[service].label) ||
			service
		);
	}

	/**
	 * Transform an unmanaged iframe element into an Orest Bida iframemanager DIV.
	 * Instantly stops any ongoing browser network request and replaces iframe in DOM.
	 *
	 * @param {HTMLIFrameElement} iframe Iframe element.
	 */
	function transformIframeToDiv(iframe) {
		if (!iframe || !iframe.parentNode || isOwnFrame(iframe)) {
			return null;
		}

		const parsed = findEmbed(iframe);
		if (!parsed || hasEmbedConsent(parsed.service)) {
			return null;
		}

		// Immediately abort browser network request
		try {
			iframe.src = 'about:blank';
		} catch {}

		const div = document.createElement('div');
		div.className =
			(iframe.className ? iframe.className + ' ' : '') + 'tdcc-managed';
		div.setAttribute('data-service', parsed.service);
		div.setAttribute('data-id', parsed.id);
		if (parsed.params) {
			div.setAttribute('data-params', parsed.params);
		}
		div.setAttribute('data-autoscale', '');
		div.setAttribute('data-no-lazy', '1');
		div.setAttribute('data-original-src', parsed.originalSrc);

		// The guard adds the cover image of a YouTube video when the site owner
		// turned it on.
		div.setAttribute(
			'data-title',
			iframe.getAttribute('title') || embedLabel(parsed.service)
		);

		if (iframe.getAttribute('style')) {
			div.setAttribute('style', iframe.getAttribute('style'));
		} else if (iframe.getAttribute('height')) {
			const h = iframe.getAttribute('height');
			if (h) {
				div.style.minHeight = /^\d+$/.test(h) ? h + 'px' : h;
			}
		}

		iframe.parentNode.replaceChild(div, iframe);

		return div;
	}

	/**
	 * Monkey-patch native HTMLIFrameElement APIs to intercept iframe src assignments
	 * before the browser initiates unconsented network requests (Elementor, WP Rocket, AJAX).
	 */
	function setupPrototypeInterception() {
		if (typeof HTMLIFrameElement === 'undefined') {
			return;
		}

		const origSetAttribute = HTMLIFrameElement.prototype.setAttribute;

		/**
		 * Keep back the address of an embed without consent and replace the
		 * iframe with a placeholder when it is in the page.
		 *
		 * @param {HTMLIFrameElement} iframe Iframe element.
		 * @param {string}            value  New address.
		 * @return {boolean} True when the address must not be set.
		 */
		function holdBack(iframe, value) {
			if (isOwnFrame(iframe)) {
				return false;
			}
			const parsed = parseEmbedSource(value);
			if (!parsed || hasEmbedConsent(parsed.service)) {
				return false;
			}
			origSetAttribute.call(iframe, 'data-tdcc-blocked-src', value);
			setTimeout(function () {
				if (
					iframe.parentNode &&
					transformIframeToDiv(iframe) &&
					window.iframemanager
				) {
					initIframeManager();
				}
			}, 0);
			return true;
		}

		HTMLIFrameElement.prototype.setAttribute = function (name, val) {
			const attribute = String(name).toLowerCase();
			if (
				(attribute === 'src' || attribute === 'data-lazy-src') &&
				holdBack(this, val)
			) {
				if (attribute === 'src') {
					origSetAttribute.call(this, 'src', 'about:blank');
				}
				return;
			}
			return origSetAttribute.call(this, name, val);
		};

		const srcDesc = Object.getOwnPropertyDescriptor(
			HTMLIFrameElement.prototype,
			'src'
		);
		if (srcDesc && srcDesc.set) {
			Object.defineProperty(HTMLIFrameElement.prototype, 'src', {
				set(val) {
					srcDesc.set.call(
						this,
						holdBack(this, val) ? 'about:blank' : val
					);
				},
				get() {
					return (
						this.getAttribute('data-tdcc-blocked-src') ||
						srcDesc.get.call(this)
					);
				},
				configurable: true,
			});
		}
	}

	// Execute prototype interception immediately
	setupPrototypeInterception();

	function cloneServices(servicesObj) {
		const clone = {};
		if (servicesObj && typeof servicesObj === 'object') {
			for (const k in servicesObj) {
				if (Object.prototype.hasOwnProperty.call(servicesObj, k)) {
					clone[k] = Array.isArray(servicesObj[k])
						? servicesObj[k].slice()
						: [];
				}
			}
		}
		return clone;
	}

	/**
	 * Resilient waiter for CookieConsent vendor library.
	 * Prevents race conditions with asynchronous or delayed script execution engines (WP Rocket, Cloudflare).
	 *
	 * @param {function(Object): void} callback    Called with window.CookieConsent when it is ready.
	 * @param {number}                 [maxWaitMs] Maximum wait in milliseconds. Default 5000.
	 */
	function waitForCookieConsent(callback, maxWaitMs) {
		const start = Date.now();
		const timeout = maxWaitMs || 5000;

		function check() {
			if (window.CookieConsent) {
				callback(window.CookieConsent);
			} else if (Date.now() - start < timeout) {
				setTimeout(check, 50);
			} else {
				// eslint-disable-next-line no-console -- Without the library the banner cannot work; report it.
				console.error(
					'[Tuedion Cookie] CookieConsent vendor library failed to load within ' +
						timeout +
						'ms.'
				);
			}
		}

		check();
	}

	/**
	 * Synchronize all embedded iframes according to current consent status.
	 * Uses Orest Bida iframemanager if available.
	 */
	function syncIframes() {
		if (!window.CookieConsent || !window.tdccIframeManager) {
			return;
		}

		// Per service only. CookieConsent marks marketing as accepted when one
		// embed service is accepted; that must not load the other embeds.
		const knownServices = embedServices;
		let closed = false;
		for (let s = 0; s < knownServices.length; s++) {
			const svc = knownServices[s];
			if (hasEmbedConsent(svc)) {
				window.tdccIframeManager.acceptService(svc);
			} else {
				window.tdccIframeManager.rejectService(svc);
				closed = closeKeptEmbeds(svc) || closed;
			}
		}
		if (closed) {
			initIframeManager();
		}
	}

	// Alias for backward compatibility
	const activateConsentedIframes = syncIframes;

	/** State classes that IframeManager sets on a placeholder. */
	const STATE_CLASSES = ['c-h-n', 'c-h-b', 'show-ph'];

	/**
	 * Placeholders with a loaded embed from an earlier IframeManager run. The
	 * current run does not know them.
	 */
	let keptEmbeds = [];

	/**
	 * All embed placeholders of the page.
	 *
	 * @return {HTMLElement[]} Placeholder elements.
	 */
	function findPlaceholders() {
		const selector = embedServices
			.map(function (service) {
				return 'div[data-service="' + service + '"]';
			})
			.join(',');
		return Array.from(document.querySelectorAll(selector));
	}

	/**
	 * The cover (notice, buttons and iframe) that IframeManager built in the
	 * placeholder, or null.
	 *
	 * @param {HTMLElement} placeholder Placeholder element.
	 * @return {HTMLElement|null} Cover element, or null.
	 */
	function ownCoverOf(placeholder) {
		const cover = Array.from(placeholder.children).find(function (child) {
			return ownCovers.has(child);
		});
		return cover || null;
	}

	/**
	 * Remove the cover and the state of a placeholder. The next IframeManager
	 * run builds them again.
	 *
	 * @param {HTMLElement} placeholder Placeholder element.
	 */
	function clearPlaceholder(placeholder) {
		const cover = ownCoverOf(placeholder);
		if (cover) {
			cover.remove();
		}
		placeholder.classList.remove.apply(
			placeholder.classList,
			STATE_CLASSES
		);
	}

	/**
	 * Whether the styles of the page take an element out of the normal flow.
	 *
	 * @param {HTMLElement} element Element.
	 * @return {boolean} True for position: absolute.
	 */
	function isAbsolute(element) {
		return window.getComputedStyle(element).position === 'absolute';
	}

	/**
	 * The nearest element around a placeholder that absolute positions refer to.
	 * offsetParent has no value inside a hidden tab.
	 *
	 * @param {HTMLElement} placeholder Placeholder element.
	 * @return {HTMLElement|null} Element below the body, or null.
	 */
	function positionedBox(placeholder) {
		let box = placeholder.parentElement;
		while (box && box !== document.body) {
			if (window.getComputedStyle(box).position !== 'static') {
				return box;
			}
			box = box.parentElement;
		}
		return null;
	}

	/**
	 * Put a placeholder where its iframe would be. Many wrappers keep the ratio
	 * with padding and position the iframe on top of it (Vimeo embed code,
	 * Bootstrap, themes). Their styles apply to iframes only, so a placeholder
	 * would start below the padding. An iframe without an address shows whether
	 * the page does this. It makes no request and stays in the page only for
	 * this check.
	 *
	 * @param {HTMLElement[]} placeholders Placeholder elements.
	 */
	function fillWrappers(placeholders) {
		const checks = placeholders.filter(function (placeholder) {
			return !isAbsolute(placeholder) && positionedBox(placeholder);
		});
		const frames = checks.map(function (placeholder) {
			const frame = document.createElement('iframe');
			frame.className = placeholder.className;
			frame.classList.remove('tdcc-managed');
			frame.style.cssText = placeholder.style.cssText;
			placeholder.parentNode.insertBefore(frame, placeholder);
			return frame;
		});
		const results = frames.map(isAbsolute);
		checks.forEach(function (placeholder, index) {
			frames[index].remove();
			if (results[index]) {
				placeholder.classList.add('tdcc-fill');
			}
		});
	}

	/**
	 * Fit the placeholders to the page: the position of the iframe, and enough
	 * height for the text and the buttons in a small box, for example on a
	 * phone. The style sheet uses the height only until the embed is loaded.
	 *
	 * @param {HTMLElement[]} placeholders Placeholder elements.
	 */
	function fitPlaceholders(placeholders) {
		const hasSelector =
			!!window.CSS &&
			!!window.CSS.supports &&
			window.CSS.supports('selector(:has(*))');
		const targets = placeholders.filter(function (placeholder) {
			// The style sheet handles the embed block of WordPress.
			return !(
				hasSelector &&
				placeholder.closest('.wp-embed-responsive .wp-has-aspect-ratio')
			);
		});
		fillWrappers(targets);

		targets
			.map(function (placeholder) {
				const text = placeholder.querySelector('.cll .c-t-cn');
				// The text has 24 pixels of space above and below.
				const height =
					text && text.offsetHeight ? text.offsetHeight + 48 : 0;
				return {
					height,
					box: isAbsolute(placeholder)
						? positionedBox(placeholder)
						: height > placeholder.offsetHeight && placeholder,
				};
			})
			.forEach(function (item) {
				if (item.box && item.height) {
					item.box.classList.add('tdcc-text-box');
					item.box.style.setProperty(
						'--tdcc-text-height',
						item.height + 'px'
					);
				}
			});
	}

	/**
	 * Run IframeManager on the placeholders of the page.
	 * - A placeholder with a loaded embed is left out, so a playing video does
	 *   not start again or load twice.
	 * - A ".cll" element that IframeManager did not build comes from the page
	 *   content, for example with a copy of the consent button. It is removed.
	 *
	 * @param {Object} im      IframeManager.
	 * @param {Object} options Options for run().
	 */
	function runIframeManager(im, options) {
		const placeholders = findPlaceholders();
		const services = new Map();
		keptEmbeds = [];
		placeholders.forEach(function (placeholder) {
			placeholder.querySelectorAll('.cll').forEach(function (cover) {
				if (!ownCovers.has(cover)) {
					cover.remove();
				}
			});
			const cover = ownCoverOf(placeholder);
			if (cover && cover.querySelector('iframe')) {
				keptEmbeds.push(placeholder);
				services.set(
					placeholder,
					placeholder.getAttribute('data-service')
				);
				placeholder.removeAttribute('data-service');
			} else {
				clearPlaceholder(placeholder);
			}
		});

		im.run(options);

		placeholders.forEach(function (placeholder) {
			if (services.has(placeholder)) {
				placeholder.setAttribute(
					'data-service',
					services.get(placeholder)
				);
				return;
			}
			const cover = placeholder.firstElementChild;
			if (cover && cover.classList.contains('cll')) {
				ownCovers.add(cover);
			}
		});
		fitPlaceholders(placeholders);
	}

	/**
	 * Close the kept embeds of a service after a withdrawal.
	 *
	 * @param {string} service Service ID.
	 * @return {boolean} True when an embed was closed.
	 */
	function closeKeptEmbeds(service) {
		const closing = keptEmbeds.filter(function (placeholder) {
			return placeholder.getAttribute('data-service') === service;
		});
		closing.forEach(clearPlaceholder);
		keptEmbeds = keptEmbeds.filter(function (placeholder) {
			return closing.indexOf(placeholder) === -1;
		});
		return closing.length > 0;
	}

	/**
	 * The placeholder texts for a service without its own texts.
	 *
	 * @param {string} name Service name.
	 * @return {Object} Texts per language.
	 */
	function otherEmbedTexts(name) {
		// IframeManager inserts the notice as HTML.
		const label = window.tdccPlaceholderGuard.escapeTitle(name);
		const texts = {
			tr: [
				'Bu içeriği görüntülemek için lütfen çerezleri kabul edin. Bu içerik %s tarafından sağlanmaktadır.',
				'İçeriği Yükle',
				'Her Zaman İzin Ver',
			],
			en: [
				'To view this content, please accept cookies. This content is hosted by %s.',
				'Load Content',
				'Always Allow',
			],
			de: [
				'Um diesen Inhalt anzusehen, akzeptieren Sie bitte die Cookies. Dieser Inhalt wird von %s bereitgestellt.',
				'Inhalt laden',
				'Immer erlauben',
			],
			fr: [
				'Pour afficher ce contenu, veuillez accepter les cookies. Ce contenu est hébergé par %s.',
				'Charger le contenu',
				'Toujours autoriser',
			],
			es: [
				'Para ver este contenido, por favor acepte las cookies. Este contenido está alojado en %s.',
				'Cargar contenido',
				'Permitir siempre',
			],
			it: [
				'Per visualizzare questo contenuto, accetta i cookie. Questo contenuto è ospitato da %s.',
				'Carica contenuto',
				'Consenti sempre',
			],
			nl: [
				'Om deze inhoud te bekijken, dient u cookies te accepteren. Deze inhoud wordt gehost door %s.',
				'Inhoud laden',
				'Altijd toestaan',
			],
			ar: [
				'لعرض هذا المحتوى، يرجى قبول ملفات تعريف الارتباط. هذا المحتوى مستضاف بواسطة %s.',
				'تحميل المحتوى',
				'السماح دائمًا',
			],
			ru: [
				'Чтобы просмотреть этот контент, пожалуйста, примите файлы cookie. Этот контент предоставлен %s.',
				'Загрузить контент',
				'Всегда разрешать',
			],
		};
		const languages = {};
		Object.keys(texts).forEach(function (code) {
			languages[code] = {
				notice: texts[code][0].split('%s').join(label),
				loadBtn: texts[code][1],
				loadAllBtn: texts[code][2],
			};
		});
		return languages;
	}

	/**
	 * Initialize Orest Bida IframeManager for dynamic iframe interception.
	 */
	function initIframeManager() {
		if (!window.iframemanager) {
			return;
		}
		// IframeManager inserts placeholder attributes as HTML and URLs, and
		// post content can set them. Without the guard, no placeholder runs.
		const placeholderGuard = window.tdccPlaceholderGuard;
		if (!placeholderGuard) {
			// eslint-disable-next-line no-console -- Visible setup error.
			console.error(
				'[Tuedion Cookie] placeholder-guard.js is missing; embeds stay blocked.'
			);
			return;
		}
		placeholderGuard.guardAll(document, guardOptions());

		const im = iframemanager();
		window.tdccIframeManager = im;

		const docLang =
			(document.documentElement && document.documentElement.lang) || 'tr';
		let currentLang = docLang.substring(0, 2).toLowerCase();
		if (
			['tr', 'en', 'de', 'fr', 'es', 'it', 'nl', 'ar', 'ru'].indexOf(
				currentLang
			) === -1
		) {
			currentLang = 'en';
		}

		// iframemanager 1.3+ ignores run() after the first call unless reset() runs first.
		// reset() without an argument clears only the internal state and keeps the DOM, so a
		// repeated run() works as in 1.2.x and picks up placeholders added after page load.
		if (initIframeManager.hasRun && typeof im.reset === 'function') {
			im.reset();
		}
		initIframeManager.hasRun = true;

		const otherServices = {};
		Object.keys(otherEmbeds).forEach(function (service) {
			otherServices[service] = {
				embedUrl: '{data-id}',
				iframe: {
					allow: 'autoplay; encrypted-media; fullscreen;',
					'data-tdcc-consented': ownFrameToken,
				},
				languages: otherEmbedTexts(embedLabel(service)),
			};
		});

		runIframeManager(im, {
			currLang: currentLang,
			onChange(data) {
				// "Always allow" on a placeholder: record consent for these services only.
				if (
					data.eventSource &&
					data.eventSource.type === 'click' &&
					data.eventSource.action === 'accept'
				) {
					const changed = data.changedServices || [];
					for (let i = 0; i < changed.length; i++) {
						acceptEmbed(changed[i]);
					}
				}
			},
			services: Object.assign(otherServices, {
				youtube: {
					// The guard writes the whole address to data-id, for every service.
					embedUrl: '{data-id}',
					iframe: {
						allow: 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; fullscreen;',
						'data-tdcc-consented': ownFrameToken,
					},
					languages: {
						tr: {
							notice: 'Bu videoyu izlemek için lütfen çerezleri kabul edin. Bu içerik YouTube tarafından sağlanmaktadır.',
							loadBtn: 'Çerezleri Kabul Et ve İzle',
							loadAllBtn: 'Her Zaman İzin Ver',
						},
						en: {
							notice: 'To watch this video, please accept cookies. This content is hosted by YouTube.',
							loadBtn: 'Accept Cookies & Watch',
							loadAllBtn: 'Always Allow',
						},
						de: {
							notice: 'Um dieses Video anzusehen, akzeptieren Sie bitte die Cookies. Dieser Inhalt wird von YouTube bereitgestellt.',
							loadBtn: 'Cookies akzeptieren und ansehen',
							loadAllBtn: 'Immer erlauben',
						},
						fr: {
							notice: 'Pour regarder cette vidéo, veuillez accepter les cookies. Ce contenu est hébergé par YouTube.',
							loadBtn: 'Accepter les cookies et regarder',
							loadAllBtn: 'Toujours autoriser',
						},
						es: {
							notice: 'Para ver este vídeo, por favor acepte las cookies. Este contenido está alojado en YouTube.',
							loadBtn: 'Aceptar cookies y ver',
							loadAllBtn: 'Permitir siempre',
						},
						it: {
							notice: 'Per guardare questo video, accetta i cookie. Questo contenuto è ospitato da YouTube.',
							loadBtn: 'Accetta i cookie e guarda',
							loadAllBtn: 'Consenti sempre',
						},
						nl: {
							notice: 'Om deze video te bekijken, dient u cookies te accepteren. Deze inhoud wordt gehost door YouTube.',
							loadBtn: 'Cookies accepteren en bekijken',
							loadAllBtn: 'Altijd toestaan',
						},
						ar: {
							notice: 'لمشاهدة هذا الفيديو، يرجى قبول ملفات تعريف الارتباط. هذا المحتوى مستضاف بواسطة YouTube.',
							loadBtn: 'قبول ملفات تعريف الارتباط والمشاهدة',
							loadAllBtn: 'السماح دائمًا',
						},
						ru: {
							notice: 'Чтобы посмотреть это видео, пожалуйста, примите файлы cookie. Этот контент предоставлен YouTube.',
							loadBtn: 'Принять файлы cookie и смотреть',
							loadAllBtn: 'Всегда разрешать',
						},
					},
				},
				vimeo: {
					embedUrl: '{data-id}',
					iframe: {
						allow: 'autoplay; fullscreen; picture-in-picture;',
						'data-tdcc-consented': ownFrameToken,
					},
					languages: {
						tr: {
							notice: 'Bu videoyu izlemek için lütfen çerezleri kabul edin. Bu içerik Vimeo tarafından sağlanmaktadır.',
							loadBtn: 'Çerezleri Kabul Et ve İzle',
							loadAllBtn: 'Her Zaman İzin Ver',
						},
						en: {
							notice: 'To watch this video, please accept cookies. This content is hosted by Vimeo.',
							loadBtn: 'Accept Cookies & Watch',
							loadAllBtn: 'Always Allow',
						},
						de: {
							notice: 'Um dieses Video anzusehen, akzeptieren Sie bitte die Cookies. Dieser Inhalt wird von Vimeo bereitgestellt.',
							loadBtn: 'Cookies akzeptieren und ansehen',
							loadAllBtn: 'Immer erlauben',
						},
						fr: {
							notice: 'Pour regarder cette vidéo, veuillez accepter les cookies. Ce contenu est hébergé par Vimeo.',
							loadBtn: 'Accepter les cookies et regarder',
							loadAllBtn: 'Toujours autoriser',
						},
						es: {
							notice: 'Para ver este vídeo, por favor acepte las cookies. Este contenido está alojado en Vimeo.',
							loadBtn: 'Aceptar cookies y ver',
							loadAllBtn: 'Permitir siempre',
						},
						it: {
							notice: 'Per guardare questo video, accetta i cookie. Questo contenuto è ospitato da Vimeo.',
							loadBtn: 'Accetta i cookie e guarda',
							loadAllBtn: 'Consenti sempre',
						},
						nl: {
							notice: 'Om deze video te bekijken, dient u cookies te accepteren. Deze inhoud wordt gehost door Vimeo.',
							loadBtn: 'Cookies accepteren en bekijken',
							loadAllBtn: 'Altijd toestaan',
						},
						ar: {
							notice: 'لمشاهدة هذا الفيديو، يرجى قبول ملفات تعريف الارتباط. هذا المحتوى مستضاف بواسطة Vimeo.',
							loadBtn: 'قبول ملفات تعريف الارتباط والمشاهدة',
							loadAllBtn: 'السماح دائمًا',
						},
						ru: {
							notice: 'Чтобы посмотреть это видео, пожалуйста, примите файлы cookie. Этот контент предоставлен Vimeo.',
							loadBtn: 'Принять файлы cookie и смотреть',
							loadAllBtn: 'Всегда разрешать',
						},
					},
				},
				'google-maps': {
					embedUrl: '{data-id}',
					iframe: {
						allow: 'fullscreen;',
						'data-tdcc-consented': ownFrameToken,
					},
					languages: {
						tr: {
							notice: 'Haritayı görüntülemek için lütfen çerezleri kabul edin. Bu içerik Google Haritalar tarafından sağlanmaktadır.',
							loadBtn: 'Haritayı Yükle',
							loadAllBtn: 'Her Zaman İzin Ver',
						},
						en: {
							notice: 'To view this map, please accept cookies. This map is hosted by Google Maps.',
							loadBtn: 'Load Map',
							loadAllBtn: 'Always Allow',
						},
						de: {
							notice: 'Um diese Karte anzusehen, akzeptieren Sie bitte die Cookies. Diese Karte wird von Google Maps bereitgestellt.',
							loadBtn: 'Karte laden',
							loadAllBtn: 'Immer erlauben',
						},
						fr: {
							notice: 'Pour afficher cette carte, veuillez accepter les cookies. Cette carte est hébergée par Google Maps.',
							loadBtn: 'Charger la carte',
							loadAllBtn: 'Toujours autoriser',
						},
						es: {
							notice: 'Para ver este mapa, por favor acepte las cookies. Este mapa está alojado en Google Maps.',
							loadBtn: 'Cargar mapa',
							loadAllBtn: 'Permitir siempre',
						},
						it: {
							notice: 'Per visualizzare questa mappa, accetta i cookie. Questa mappa è ospitata da Google Maps.',
							loadBtn: 'Carica mappa',
							loadAllBtn: 'Consenti sempre',
						},
						nl: {
							notice: 'Om deze kaart te bekijken, dient u cookies te accepteren. Deze kaart wordt gehost door Google Maps.',
							loadBtn: 'Kaart laden',
							loadAllBtn: 'Altijd toestaan',
						},
						ar: {
							notice: 'لعرض هذه الخريطة، يرجى قبول ملفات تعريف الارتباط. هذه الخريطة مستضافة بواسطة Google Maps.',
							loadBtn: 'تحميل الخريطة',
							loadAllBtn: 'السماح دائمًا',
						},
						ru: {
							notice: 'Чтобы просмотреть эту карту, пожалуйста, примите файлы cookie. Эта карта предоставлена Google Maps.',
							loadBtn: 'Загрузить карту',
							loadAllBtn: 'Всегда разрешать',
						},
					},
				},
			}),
		});

		// Load the embeds whose service the visitor accepted before. The cookie
		// of IframeManager (im_*) alone opens nothing: it can be older than the
		// consent record.
		const knownServices = embedServices;
		for (let ks = 0; ks < knownServices.length; ks++) {
			if (hasEmbedConsent(knownServices[ks])) {
				im.acceptService(knownServices[ks]);
			} else {
				im.rejectService(knownServices[ks]);
			}
		}
	}

	/**
	 * Record consent after a click on a button that IframeManager built.
	 *
	 * @param {HTMLElement} placeholder Placeholder element.
	 */
	function acceptFromCover(placeholder) {
		// The service of this placeholder only. There is no fallback to the
		// whole category.
		acceptEmbed(placeholder.getAttribute('data-service'));

		// Resilient fallback: ensure iframe container becomes visible even if onload is delayed
		setTimeout(function () {
			const frame = placeholder.querySelector('iframe');
			if (frame && frame.src && frame.src !== 'about:blank') {
				placeholder.classList.add('c-h-b');
			}
		}, 1200);
	}

	/**
	 * Attach delegated click listeners for inline iframe unlock and preferences buttons.
	 */
	function setupIframeDelegation() {
		document.addEventListener('click', function (e) {
			// Load buttons that IframeManager built on this page. A button with
			// the same classes in the page content gives no consent.
			const loadButton = e.target.closest('.c-l-b, .c-la-b');
			const cover = loadButton && loadButton.closest('.cll');
			if (cover && ownCovers.has(cover)) {
				acceptFromCover(cover.parentNode);
				return;
			}

			const pageButton = e.target.closest(
				'[data-tdcc-unlock-category], [data-tdcc-open-preferences]'
			);
			if (!pageButton) {
				return;
			}
			e.preventDefault();
			if (!window.CookieConsent) {
				return;
			}
			const cat = pageButton.getAttribute('data-tdcc-unlock-category');
			if (!cat || config.pageAcceptButtons !== true) {
				window.CookieConsent.showPreferences();
				return;
			}
			const svc = pageButton.getAttribute('data-tdcc-service');
			if (svc) {
				// A service button accepts its service only, never the category.
				acceptPlaceholderService(svc, cat);
			} else {
				unlockCategory(cat);
			}
			syncIframes();
		});
	}

	/**
	 * Let accept buttons in the page open the preferences window instead.
	 * CookieConsent connects every element with data-cc="accept-all" or
	 * "accept-custom", also in post content, where the button text can be
	 * anything. The site owner can allow them with pageAcceptButtons: true in
	 * the filter tuedion_cookie_public_config.
	 */
	function guardPageButtons() {
		if (config.pageAcceptButtons === true) {
			return;
		}
		document
			.querySelectorAll(
				'[data-cc="accept-all"], [data-cc="accept-custom"]'
			)
			.forEach(function (button) {
				button.setAttribute('data-cc', 'show-preferencesModal');
			});
	}

	/**
	 * Show the consent ID on pages with the cookie declaration shortcode. The
	 * visitor needs it for an access or erasure request.
	 */
	function showConsentId() {
		const lines = document.querySelectorAll('[data-tdcc-consent-id]');
		if (!lines.length || !window.CookieConsent) {
			return;
		}
		const consentId = window.CookieConsent.getCookie('consentId') || '';
		for (let i = 0; i < lines.length; i++) {
			const value = lines[i].querySelector('code');
			if (value) {
				value.textContent = consentId;
				lines[i].hidden = !consentId;
			}
		}
	}

	/**
	 * Keep the receipt of the first log record in the consent cookie. The next
	 * record sends it back and proves that it comes from the same browser.
	 *
	 * @param {Object} data Data of the log answer.
	 */
	function storeReceipt(data) {
		const cc = window.CookieConsent;
		if (
			data &&
			typeof data.receipt === 'string' &&
			/^[0-9a-f]{32}$/.test(data.receipt) &&
			cc &&
			cc.getCookie('consentId') === data.consent_uuid
		) {
			cc.setCookieData({
				value: { tdccReceipt: data.receipt },
				mode: 'update',
			});
		}
	}

	/** How often a log record is sent when the server cannot take it. */
	const MAX_LOG_TRIES = 5;

	/**
	 * Keep in the consent cookie that the log record of the current choice is
	 * not stored yet, or remove that note.
	 *
	 * @param {string} note Number of tries and log action, for example '1:accept_all', or ''.
	 */
	function notePendingLog(note) {
		const cc = window.CookieConsent;
		if (cc && (note || pendingLog())) {
			cc.setCookieData({
				value: { tdccLogPending: note },
				mode: 'update',
			});
		}
	}

	/**
	 * The note of notePendingLog().
	 *
	 * @return {{tries: number, action: string}|null} Note, or null.
	 */
	function pendingLog() {
		const cc = window.CookieConsent;
		const data = cc && cc.getCookie('data');
		const match = /^([0-9]):([a-z_]{1,32})$/.exec(
			(data && data.tdccLogPending) || ''
		);
		return match ? { tries: Number(match[1]), action: match[2] } : null;
	}

	/**
	 * Send a log record again that the server could not take.
	 *
	 * @param {number} seconds Shortest wait. The real wait is up to 1.5 times as long, so that not all visitors come back at once.
	 */
	function retryLogAfter(seconds) {
		if (!config.loggingEnabled || !pendingLog()) {
			return;
		}
		setTimeout(
			function () {
				const pending = pendingLog();
				if (pending) {
					logConsent(
						pending.action,
						{ cookie: window.CookieConsent.getCookie() },
						pending.tries + 1
					);
				}
			},
			seconds * 1000 * (1 + Math.random() / 2)
		);
	}

	/**
	 * Transmit anonymized consent audit log to server if logging is enabled.
	 *
	 * @param {string} actionType Log action, for example 'first_consent' or 'change'.
	 * @param {Object} detail     Consent event detail.
	 * @param {number} [tries]    How often this record was sent, with this time.
	 * @return {Promise<void>} Resolves when the server has answered or the request failed.
	 */
	function logConsent(actionType, detail, tries = 1) {
		if (
			!config.loggingEnabled ||
			!config.ajaxUrl ||
			!config.logNonce ||
			typeof fetch !== 'function'
		) {
			return Promise.resolve();
		}

		const cookie = (detail && detail.cookie) || {};
		const categories = cookie.categories || [];
		const servicesObj = cookie.services || {};

		// Derive aligned action type
		const prefs =
			window.CookieConsent &&
			typeof window.CookieConsent.getUserPreferences === 'function'
				? window.CookieConsent.getUserPreferences()
				: null;
		let acceptType = prefs ? prefs.acceptType : null;
		// CookieConsent counts categories only. One accepted service in each
		// category is not "Accept all".
		if (
			acceptType === 'all' &&
			!scope.isEverythingAccepted(
				scope.normalize(cookie),
				categoryServices()
			)
		) {
			acceptType = 'custom';
		}
		let computedAction = actionType;
		if (actionType === 'first_consent' || actionType === 'consent') {
			if (acceptType === 'all') {
				computedAction = 'accept_all';
			} else if (acceptType === 'necessary') {
				computedAction = 'accept_necessary';
			} else if (acceptType === 'custom') {
				computedAction = 'custom';
			}
		} else if (actionType === 'change') {
			if (acceptType === 'all') {
				computedAction = 'accept_all';
			} else if (acceptType === 'necessary') {
				computedAction = 'accept_necessary';
			} else {
				computedAction = 'change';
			}
		}

		const formData = new FormData();
		formData.append('action', 'tdcc_log_consent');
		formData.append('nonce', config.logNonce);
		formData.append('action_type', computedAction);
		formData.append('consent_uuid', cookie.consentId || '');
		if (cookie.data && typeof cookie.data.tdccReceipt === 'string') {
			formData.append('receipt', cookie.data.tdccReceipt);
		}

		for (let i = 0; i < categories.length; i++) {
			formData.append('categories[]', categories[i]);
		}

		// Send all selected services
		if (Array.isArray(servicesObj)) {
			for (let s = 0; s < servicesObj.length; s++) {
				formData.append('services[]', servicesObj[s]);
			}
		} else if (servicesObj && typeof servicesObj === 'object') {
			for (const cat in servicesObj) {
				if (
					Object.prototype.hasOwnProperty.call(servicesObj, cat) &&
					Array.isArray(servicesObj[cat])
				) {
					for (let j = 0; j < servicesObj[cat].length; j++) {
						formData.append('services[]', servicesObj[cat][j]);
					}
				}
			}
		}

		function refreshNonce() {
			return fetch(config.ajaxUrl + '?action=tdcc_refresh_nonce', {
				method: 'GET',
				credentials: 'same-origin',
			})
				.then(function (res) {
					return res.json();
				})
				.then(function (answer) {
					return (answer && answer.data && answer.data.nonce) || '';
				});
		}

		function sendLog(nonceToUse, isRetry) {
			formData.set('nonce', nonceToUse);
			return fetch(config.ajaxUrl, {
				method: 'POST',
				body: formData,
				credentials: 'same-origin',
				// The browser finishes the request when the visitor leaves the page.
				keepalive: true,
			}).then(function (res) {
				// 403: the nonce in a cached page has expired. Try once with a new one.
				if (res.status === 403 && !isRetry) {
					return refreshNonce().then(function (nonce) {
						if (nonce) {
							config.logNonce = nonce;
							return sendLog(nonce, true);
						}
					});
				}
				if (res.status === 429 || res.status >= 500) {
					throw new Error('The log is busy.');
				}
				notePendingLog('');
				if (res.ok) {
					return res.json().then(
						function (answer) {
							storeReceipt(answer && answer.data);
						},
						// The record is stored, only the answer is not readable.
						function () {}
					);
				}
			});
		}

		return sendLog(config.logNonce, false).catch(function () {
			notePendingLog(
				tries < MAX_LOG_TRIES ? tries + ':' + computedAction : ''
			);
			retryLogAfter(60);
		});
	}

	/**
	 * Reload the page after a withdrawal. Wait for the log record first, but for
	 * one second at most: scripts of the withdrawn services still run until then.
	 *
	 * @param {Promise<void>} logged Promise from logConsent().
	 */
	function reloadAfterLog(logged) {
		const minimumDelay = new Promise(function (resolve) {
			setTimeout(resolve, 200);
		});
		const maximumDelay = new Promise(function (resolve) {
			setTimeout(resolve, 1000);
		});
		Promise.race([Promise.all([logged, minimumDelay]), maximumDelay]).then(
			function () {
				window.location.reload();
			}
		);
	}

	/**
	 * Delete the cookies that the consent of the visitor does not cover.
	 */
	function eraseRefusedCookies() {
		const consent = currentConsent();
		if (cleaner && consent) {
			cleaner.erase(config, consent, categoryServices());
		}
	}

	/**
	 * Note in the consent record that the next page must delete the cookies again.
	 *
	 * @param {boolean} isWaiting Whether the next page must do it.
	 */
	function noteErase(isWaiting) {
		window.CookieConsent.setCookieData({
			value: { tdccErase: isWaiting },
			mode: 'update',
		});
	}

	// Preserve and wire upstream callbacks to Tuedion Event Bridge
	config.onFirstConsent = function (detail) {
		consentApiReady = true;
		lastAcceptedCategories =
			(detail.cookie && detail.cookie.categories) || [];
		lastAcceptedServices = cloneServices(
			detail.cookie && detail.cookie.services
		);

		if (window.TuedionCookieEventBridge) {
			window.TuedionCookieEventBridge.dispatch(
				'tuedion:first_consent',
				detail
			);
			window.TuedionCookieEventBridge.dispatch('tuedion:consent', detail);
		}

		eraseRefusedCookies();
		logConsent('first_consent', detail);
		showConsentId();
		syncIframes();
		runHeldScripts();
	};

	config.onConsent = function (detail) {
		consentApiReady = true;
		lastAcceptedCategories =
			(detail.cookie && detail.cookie.categories) || [];
		lastAcceptedServices = cloneServices(
			detail.cookie && detail.cookie.services
		);

		if (window.TuedionCookieEventBridge) {
			window.TuedionCookieEventBridge.dispatch('tuedion:consent', detail);
		}

		showConsentId();
		syncIframes();
		runHeldScripts();
	};

	config.onChange = function (detail) {
		consentApiReady = true;
		const currentCategories =
			(detail.cookie && detail.cookie.categories) || [];
		const currentServices = (detail.cookie && detail.cookie.services) || {};

		let categoryRevoked = false;
		for (let i = 0; i < lastAcceptedCategories.length; i++) {
			const prevCat = lastAcceptedCategories[i];
			if (currentCategories.indexOf(prevCat) === -1) {
				categoryRevoked = true;
				break;
			}
		}

		// Detect if any previously accepted service was revoked
		let serviceRevoked = false;
		if (lastAcceptedServices && typeof lastAcceptedServices === 'object') {
			for (const c in lastAcceptedServices) {
				if (
					Object.prototype.hasOwnProperty.call(
						lastAcceptedServices,
						c
					) &&
					Array.isArray(lastAcceptedServices[c])
				) {
					const currentCatServices =
						currentServices && Array.isArray(currentServices[c])
							? currentServices[c]
							: [];
					for (let s = 0; s < lastAcceptedServices[c].length; s++) {
						const prevSvc = lastAcceptedServices[c][s];
						if (currentCatServices.indexOf(prevSvc) === -1) {
							serviceRevoked = true;
							break;
						}
					}
				}
				if (serviceRevoked) {
					break;
				}
			}
		}

		const hasRevocation = categoryRevoked || serviceRevoked;
		if (hasRevocation) {
			acceptedHere.clear();
			eraseRefusedCookies();
			// The scripts of this page still run and can write their cookies again.
			noteErase(true);
		}

		lastAcceptedCategories = currentCategories;
		lastAcceptedServices = cloneServices(currentServices);

		if (window.TuedionCookieEventBridge) {
			window.TuedionCookieEventBridge.dispatch('tuedion:change', detail);
		}

		const logged = logConsent('change', detail);

		if (hasRevocation && config.reloadOnRevoke) {
			reloadAfterLog(logged);
			return;
		}

		syncIframes();
		runHeldScripts();
	};

	// Public namespace reference
	window.TuedionCookie = {
		api: window.CookieConsent,
		config,
		unlockCategory(category) {
			const unlocked = unlockCategory(category);
			syncIframes();
			return unlocked;
		},
		activateIframes: syncIframes,
		syncIframes,
		isServiceAccepted(service, category) {
			return category
				? isServiceAccepted(service, category)
				: !!service && hasEmbedConsent(service);
		},
		isCategoryAllowed,
		showPreferences() {
			if (window.CookieConsent) {
				window.CookieConsent.showPreferences();
			}
		},
	};

	/**
	 * Define embed services in the CookieConsent configuration.
	 *
	 * @param {Object}   cfg      Configuration.
	 * @param {string[]} services Embed service IDs.
	 */
	function addEmbeds(cfg, services) {
		services.forEach(function (service) {
			const category = cfg.categories[embedCategory(service)];
			if (!category) {
				return;
			}
			if (!category.services || typeof category.services !== 'object') {
				category.services = {};
			}
			if (!category.services[service]) {
				category.services[service] = { label: embedLabel(service) };
			}
		});
	}

	function prepareConfig(cfg) {
		if (!cfg || !cfg.categories) {
			return cfg;
		}

		if (cleaner) {
			cleaner.prepare(cfg.categories);
		}

		// CookieConsent.acceptService() works only for a service that a category lists.
		addEmbeds(cfg, scope.EMBED_SERVICES);

		// The other embeds only on a page that has one. The preferences window
		// would otherwise list services that the site does not use.
		addEmbeds(
			cfg,
			Object.keys(otherEmbeds).filter(function (service) {
				return document.querySelector(
					'div[data-service="' + service + '"]'
				);
			})
		);

		return cfg;
	}

	function initCookieConsent() {
		if (!document.body) {
			return;
		}

		waitForCookieConsent(function (cc) {
			try {
				const processedConfig = prepareConfig(config);
				if (config.debug) {
					// eslint-disable-next-line no-console -- Debug mode only.
					console.log(
						'[Tuedion Cookie] Invoking CookieConsent.run() with config:',
						processedConfig
					);
				}
				holdCategoryScripts(processedConfig);
				guardPageButtons();
				const runResult = cc.run(processedConfig);
				const markReady = function () {
					consentApiReady = true;
					// CookieConsent found no valid consent, for example an
					// expired or incomplete record. Signals restored early
					// from that record must go back to denied.
					if (
						typeof cc.validConsent === 'function' &&
						!cc.validConsent() &&
						config.mode !== 'opt-out'
					) {
						window.dispatchEvent(
							new CustomEvent('tuedion:no-consent')
						);
					}
					if ((cc.getCookie('data') || {}).tdccErase) {
						eraseRefusedCookies();
						noteErase(false);
					}
					syncIframes();
					runHeldScripts();
					retryLogAfter(20);
				};
				if (runResult && typeof runResult.then === 'function') {
					runResult.then(markReady);
				} else {
					markReady();
				}
				if (runResult && typeof runResult.catch === 'function') {
					runResult.catch(function (err) {
						// eslint-disable-next-line no-console -- Report a failed CookieConsent start.
						console.error(
							'[Tuedion Cookie] CookieConsent run failed:',
							err
						);
					});
				}
				activateConsentedIframes();
			} catch (err) {
				// eslint-disable-next-line no-console -- Report a failed CookieConsent start.
				console.error(
					'[Tuedion Cookie] Exception during CookieConsent initialization:',
					err
				);
			}
		}, 5000);
	}

	/**
	 * Scan the DOM synchronously for any unmanaged iframes (from static page cache or late inline HTML)
	 * and convert them into iframemanager compliant DIVs before network requests continue.
	 */
	function scanAndTransformExistingIframes() {
		if (hasEmbedConsent()) {
			return;
		}

		const iframes = document.querySelectorAll('iframe');
		let transformedCount = 0;
		for (let i = 0; i < iframes.length; i++) {
			if (transformIframeToDiv(iframes[i])) {
				transformedCount++;
			}
		}

		if (transformedCount > 0 && window.iframemanager) {
			initIframeManager();
		}
	}

	/**
	 * Intercept dynamically injected iframes (Elementor/WP Rocket/AJAX)
	 */
	function setupDynamicIframeInterceptor() {
		scanAndTransformExistingIframes();

		if (!window.MutationObserver) {
			return;
		}

		const observer = new MutationObserver(function (mutations) {
			if (hasEmbedConsent()) {
				return;
			}

			let needsReinit = false;
			for (let m = 0; m < mutations.length; m++) {
				const mutation = mutations[m];

				// Handle attribute mutations (e.g. WP Rocket swapping data-lazy-src or src)
				if (
					mutation.type === 'attributes' &&
					mutation.target &&
					mutation.target.tagName === 'IFRAME'
				) {
					if (transformIframeToDiv(mutation.target)) {
						needsReinit = true;
					}
					continue;
				}

				// Handle newly added nodes
				for (let n = 0; n < mutation.addedNodes.length; n++) {
					const node = mutation.addedNodes[n];
					if (node.nodeType !== 1) {
						continue;
					}

					const frames =
						node.tagName === 'IFRAME'
							? [node]
							: node.querySelectorAll('iframe');
					for (let j = 0; j < frames.length; j++) {
						if (transformIframeToDiv(frames[j])) {
							needsReinit = true;
						}
					}
				}
			}

			if (needsReinit && window.iframemanager) {
				initIframeManager();
			}
		});

		const targetRoot = document.documentElement || document.body;
		if (targetRoot) {
			observer.observe(targetRoot, {
				childList: true,
				subtree: true,
				attributes: true,
				attributeFilter: ['src', 'data-src', 'data-lazy-src'],
			});
		}
	}

	// Start observer and immediate scan as early as possible
	setupDynamicIframeInterceptor();

	function boot() {
		scanAndTransformExistingIframes();
		initIframeManager();
		setupIframeDelegation();

		if (document.body) {
			initCookieConsent();
		} else {
			document.addEventListener('DOMContentLoaded', initCookieConsent);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
		window.addEventListener('load', scanAndTransformExistingIframes);
	} else {
		boot();
	}
})();
