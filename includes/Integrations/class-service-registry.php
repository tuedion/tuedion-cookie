<?php
/**
 * Service_Registry class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations;

use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enterprise Service Registry cataloging global third-party services, domains, scripts, and handles.
 */
final class Service_Registry {

	/**
	 * The built-in services by ID, or null before the first load.
	 *
	 * @var array<string, Service_Definition>|null
	 */
	private static ?array $catalogue = null;

	/**
	 * The built-in services and the services of this site, by ID.
	 *
	 * @var array<string, Service_Definition>
	 */
	private static array $services = array();

	/**
	 * The recipes and the service settings from which $services was made.
	 *
	 * @var array{array<mixed>, array<mixed>}|null
	 */
	private static ?array $services_source = null;

	/**
	 * All services by ID: the built-in ones, the recipes of other plugins, and the services that the site
	 * owner added with a domain. A built-in service keeps its definition when another one has the same ID.
	 *
	 * @return array<string, Service_Definition>
	 */
	public static function get_all(): array {
		/**
		 * Filter the service recipes that other plugins add. See Custom_Recipe_Manager::register_recipe().
		 *
		 * @param array<string, array<string, mixed>> $recipes Recipes by service ID.
		 */
		$recipes    = (array) apply_filters( 'tuedion_cookie_recipes', array() );
		$configured = (array) ( Repository::get_settings()['services'] ?? array() );
		$source     = array( $recipes, $configured );
		if ( self::$services_source === $source ) {
			return self::$services;
		}

		$services = self::get_catalogue();
		foreach ( $recipes as $id => $recipe ) {
			if ( is_array( $recipe ) && ! isset( $services[ $id ] ) ) {
				$services[ $id ] = self::from_recipe( (string) $id, $recipe );
			}
		}
		foreach ( $configured as $service ) {
			if ( is_array( $service ) && ! empty( $service['domains'] ) && ! isset( $services[ $service['id'] ] ) ) {
				$services[ $service['id'] ] = new Service_Definition(
					id: $service['id'],
					name: $service['label'],
					category: $service['category'],
					provider: '',
					domains: $service['domains'],
					iframe_patterns: $service['domains'],
					description: $service['description'] ?? ''
				);
			}
		}

		self::$services        = $services;
		self::$services_source = $source;
		return $services;
	}

	/**
	 * The service definition for a recipe of another plugin.
	 *
	 * @param string               $id     Service ID.
	 * @param array<string, mixed> $recipe Recipe, as Custom_Recipe_Manager::register_recipe() stores it.
	 */
	private static function from_recipe( string $id, array $recipe ): Service_Definition {
		$list      = static fn( string $key ): array => array_values( array_filter( (array) ( $recipe[ $key ] ?? array() ), 'is_string' ) );
		$is_iframe = 'iframe' === ( $recipe['type'] ?? '' );
		return new Service_Definition(
			id: $id,
			name: (string) ( $recipe['name'] ?? $id ),
			category: (string) ( $recipe['category'] ?? 'marketing' ),
			provider: (string) ( $recipe['provider'] ?? '' ),
			domains: $list( 'domains' ),
			script_patterns: $is_iframe ? array() : $list( 'patterns' ),
			iframe_patterns: $is_iframe ? $list( 'patterns' ) : array(),
			wp_handles: $list( 'handles' ),
			auto_clear: $list( 'auto_clear' ),
			description: (string) ( $recipe['description'] ?? '' ),
			type: $is_iframe ? 'iframe' : 'script'
		);
	}

	/**
	 * The built-in services by ID.
	 *
	 * @return array<string, Service_Definition>
	 */
	public static function get_catalogue(): array {
		if ( null !== self::$catalogue ) {
			return self::$catalogue;
		}

		$list = array(
			// ==========================================
			// ANALYTICS SERVICES
			// ==========================================
			new Service_Definition(
				id: 'google-analytics',
				name: 'Google Analytics 4 / gtag.js',
				category: 'analytics',
				provider: 'Google LLC',
				domains: array(
					'googletagmanager.com',
					'google-analytics.com',
					'analytics.google.com',
				),
				script_patterns: array(
					'/gtag/js',
					'/analytics.js',
					'/ga.js',
				),
				inline_patterns: array(
					'gtag(',
					'ga(',
					'GoogleAnalyticsObject',
				),
				wp_handles: array(
					'google-analytics',
					'gtag',
					'ga4',
					'google-gtag',
					'google_gtagjs',
					'site-kit-analytics',
					'site-kit-analytics-4',
				),
				auto_clear: array(
					'/^_ga/',
					'/^_gid/',
					'/^_gat/',
					'/^_gac_/',
				),
				description: 'Google Analytics visitor metrics and tracking.'
			),
			new Service_Definition(
				id: 'google-tag-manager',
				name: 'Google Tag Manager',
				category: 'analytics',
				provider: 'Google LLC',
				domains: array(
					'googletagmanager.com',
				),
				script_patterns: array(
					'/gtm.js',
				),
				inline_patterns: array(
					'dataLayer.push',
					'googletagmanager.com/gtm.js',
				),
				wp_handles: array(
					'google-tag-manager',
					'gtm',
					'site-kit-tagmanager',
				),
				auto_clear: array(
					'/^_gcl_/',
				),
				description: 'Google Tag Manager script container.'
			),
			new Service_Definition(
				id: 'microsoft-clarity',
				name: 'Microsoft Clarity',
				category: 'analytics',
				provider: 'Microsoft Corporation',
				domains: array(
					'clarity.ms',
					'www.clarity.ms',
				),
				script_patterns: array(
					'/tag/',
					'/s/',
				),
				inline_patterns: array(
					'clarity("init"',
					"clarity('init'",
				),
				wp_handles: array(
					'clarity',
					'ms-clarity',
					'microsoft-clarity',
				),
				auto_clear: array(
					'/^_clck/',
					'/^_clsk/',
					'/^CLARITY/',
				),
				description: 'Microsoft Clarity heatmaps and user recordings.'
			),
			new Service_Definition(
				id: 'hotjar',
				name: 'Hotjar',
				category: 'analytics',
				provider: 'Hotjar Ltd',
				domains: array(
					'static.hotjar.com',
					'script.hotjar.com',
				),
				script_patterns: array(
					'/c/hotjar-',
				),
				inline_patterns: array(
					'hjid:',
					'hjsv:',
					'_hjSettings',
				),
				wp_handles: array(
					'hotjar',
				),
				auto_clear: array(
					'/^_hj/',
				),
				description: 'Hotjar user heatmaps, session recordings, and feedback surveys.'
			),
			new Service_Definition(
				id: 'matomo',
				name: 'Matomo Analytics',
				category: 'analytics',
				provider: 'InnoCraft Ltd',
				domains: array(
					'matomo.cloud',
				),
				script_patterns: array(
					'/matomo.js',
					'/piwik.js',
				),
				inline_patterns: array(
					'_paq.push',
				),
				wp_handles: array(
					'matomo',
					'wp-matomo',
				),
				auto_clear: array(
					'/^_pk_/',
				),
				description: 'Privacy-focused Matomo open analytics engine.',
				own_host_files: array(
					'/matomo.js',
					'/piwik.js',
				)
			),
			new Service_Definition(
				id: 'yandex-metrica',
				name: 'Yandex Metrica',
				category: 'analytics',
				provider: 'Yandex LLC',
				domains: array(
					'mc.yandex.ru',
				),
				script_patterns: array(
					'/metrika/tag.js',
					'/metrika/watch.js',
				),
				inline_patterns: array(
					'ym(',
				),
				wp_handles: array(
					'yandex-metrica',
				),
				auto_clear: array(
					'/^_ym_/',
				),
				description: 'Yandex Metrica traffic stats, click maps, and session recordings.'
			),
			new Service_Definition(
				id: 'plausible',
				name: 'Plausible Analytics',
				category: 'analytics',
				provider: 'Plausible Insights OÜ',
				domains: array(
					'plausible.io',
				),
				script_patterns: array(
					'/js/script.js',
					'/js/plausible.js',
				),
				inline_patterns: array(
					'plausible(',
				),
				wp_handles: array(
					'plausible-analytics',
				),
				auto_clear: array(),
				description: 'Lightweight, privacy-first analytics with zero cookies.'
			),

			// ==========================================
			// MARKETING & ADVERTISING SERVICES
			// ==========================================
			new Service_Definition(
				id: 'facebook-pixel',
				name: 'Meta Pixel (Facebook)',
				category: 'marketing',
				provider: 'Meta Platforms, Inc.',
				domains: array(
					'connect.facebook.net',
				),
				script_patterns: array(
					'/fbevents.js',
				),
				inline_patterns: array(
					'fbq("init"',
					"fbq('init'",
				),
				wp_handles: array(
					'facebook-pixel',
					'fbevents',
					'pixelyoursite',
					'official-facebook-pixel',
				),
				auto_clear: array(
					'/^_fbp/',
					'/^_fbc/',
					'/^fr$/',
				),
				description: 'Meta conversion tracking and audience targeting.'
			),
			new Service_Definition(
				id: 'google-ads',
				name: 'Google Ads / DoubleClick',
				category: 'marketing',
				provider: 'Google LLC',
				domains: array(
					'googleadservices.com',
					'googlesyndication.com',
					'googletagservices.com',
					'doubleclick.net',
				),
				script_patterns: array(
					'/pagead/conversion.js',
					'/pagead/conversion_async.js',
					'/pagead/show_ads.js',
					'/pagead/js/adsbygoogle.js',
					'/tag/js/gpt.js',
				),
				inline_patterns: array(
					'google_ad_client',
				),
				wp_handles: array(
					'google-ads',
					'google-conversion',
				),
				auto_clear: array(
					'/^_gcl_aw/',
					'/^_gcl_dc/',
					'/^IDE$/',
				),
				description: 'Google Ads remarketing and conversion tracking.'
			),
			new Service_Definition(
				id: 'tiktok-pixel',
				name: 'TikTok Pixel',
				category: 'marketing',
				provider: 'TikTok Inc.',
				domains: array(
					'analytics.tiktok.com',
				),
				script_patterns: array(
					'/i18n/pixel/events.js',
					'/i18n/pixel/sdk.js',
				),
				inline_patterns: array(
					'ttq.load',
					'ttq.page',
				),
				wp_handles: array(
					'tiktok-pixel',
				),
				auto_clear: array(
					'/^_ttp/',
				),
				description: 'TikTok advertising performance tracking.'
			),
			new Service_Definition(
				id: 'linkedin-insight',
				name: 'LinkedIn Insight Tag',
				category: 'marketing',
				provider: 'LinkedIn Corporation',
				domains: array(
					'snap.licdn.com',
				),
				script_patterns: array(
					'/li.lms-analytics/insight.min.js',
				),
				inline_patterns: array(
					'_linkedin_partner_id',
				),
				wp_handles: array(
					'linkedin-insight',
				),
				auto_clear: array(
					'/^bcookie$/',
					'/^li_sugr$/',
					'/^lidc$/',
				),
				description: 'LinkedIn advertising and visitor demographics.'
			),
			new Service_Definition(
				id: 'pinterest-tag',
				name: 'Pinterest Tag',
				category: 'marketing',
				provider: 'Pinterest, Inc.',
				domains: array(
					's.pinimg.com',
				),
				script_patterns: array(
					'/ct/core.js',
				),
				inline_patterns: array(
					'pintrk(',
				),
				wp_handles: array(
					'pinterest-tag',
				),
				auto_clear: array(
					'/^_pin_unauth/',
				),
				description: 'Pinterest conversion optimization and campaign measurement.'
			),
			new Service_Definition(
				id: 'twitter-pixel',
				name: 'X / Twitter Ads Pixel',
				category: 'marketing',
				provider: 'Twitter, Inc. (X Corp)',
				domains: array(
					'static.ads-twitter.com',
				),
				script_patterns: array(
					'/uwt.js',
				),
				inline_patterns: array(
					'twq("init"',
					"twq('init'",
				),
				wp_handles: array(
					'twitter-pixel',
				),
				auto_clear: array(
					'/^personalization_id$/',
					'/^muc_ads$/',
				),
				description: 'Twitter/X conversion tracking pixel.'
			),
			new Service_Definition(
				id: 'microsoft-ads',
				name: 'Microsoft Advertising (UET)',
				category: 'marketing',
				provider: 'Microsoft Corporation',
				domains: array(
					'bat.bing.com',
				),
				script_patterns: array(
					'/bat.js',
				),
				inline_patterns: array(
					'uetq',
				),
				wp_handles: array(
					'bing-uet',
				),
				auto_clear: array(
					'/^_uetsid/',
					'/^_uetvid/',
				),
				description: 'Microsoft Universal Event Tracking (UET) tag.'
			),
			new Service_Definition(
				id: 'criteo',
				name: 'Criteo OneTag',
				category: 'marketing',
				provider: 'Criteo SA',
				domains: array(
					'static.criteo.net',
				),
				script_patterns: array(
					'/js/ld/ld.js',
				),
				inline_patterns: array(
					'criteo_q.push',
				),
				wp_handles: array(
					'criteo',
				),
				auto_clear: array(
					'/^cto_bundle$/',
					'/^cto_bidid$/',
				),
				description: 'Criteo dynamic retargeting and display ads.'
			),
			new Service_Definition(
				id: 'woocommerce-attribution',
				name: 'WooCommerce Order Attribution',
				category: 'marketing',
				provider: 'Automattic Inc.',
				// WooCommerce puts these scripts behind the marketing consent too, but only with the WP Consent API plugin.
				wp_handles: array(
					'sourcebuster-js',
					'wc-order-attribution',
					'wp-consent-api-integration',
				),
				auto_clear: array(
					'/^sbjs_/',
				),
				description: 'Records the campaign or website that brought a customer to the shop.',
				own_host_files: array(
					'/sourcebuster.min.js',
					'/sourcebuster.js',
					'/frontend/order-attribution.min.js',
					'/frontend/order-attribution.js',
				)
			),

			// ==========================================
			// MEDIA EMBEDS & IFRAMES
			// ==========================================
			new Service_Definition(
				id: 'youtube',
				name: 'YouTube',
				category: 'marketing',
				provider: 'Google LLC',
				domains: array(
					'youtube.com',
					'www.youtube.com',
					'youtube-nocookie.com',
					'www.youtube-nocookie.com',
					'youtu.be',
				),
				iframe_patterns: array(
					'youtube.com/embed/',
					'youtube-nocookie.com/embed/',
					'youtu.be/',
				),
				auto_clear: array(
					'/^VISITOR_INFO1_LIVE$/',
					'/^YSC$/',
					'/^PREF$/',
				),
				description: 'Embedded YouTube video player.',
				type: 'iframe'
			),
			new Service_Definition(
				id: 'vimeo',
				name: 'Vimeo',
				category: 'analytics',
				provider: 'Vimeo, Inc.',
				domains: array(
					'player.vimeo.com',
					'vimeo.com',
				),
				iframe_patterns: array(
					'player.vimeo.com/video/',
				),
				auto_clear: array(
					'/^vuid$/',
					'/^player$/',
				),
				description: 'Embedded Vimeo video player.',
				type: 'iframe'
			),
			new Service_Definition(
				id: 'google-maps',
				name: 'Google Maps Embed',
				category: 'functionality',
				provider: 'Google LLC',
				domains: array(
					'google.com',
					'maps.google.com',
				),
				script_patterns: array(
					'/maps/',
				),
				iframe_patterns: array(
					'google.com/maps',
					'maps.google.com',
				),
				auto_clear: array(
					'/^NID$/',
					'/^1P_JAR$/',
				),
				description: 'Interactive Google Maps location embed.',
				type: 'iframe'
			),
			new Service_Definition(
				id: 'openstreetmap',
				name: 'OpenStreetMap',
				category: 'functionality',
				provider: 'OpenStreetMap Foundation',
				domains: array(
					'openstreetmap.org',
				),
				iframe_patterns: array(
					'openstreetmap.org/export/embed.html',
				),
				auto_clear: array(),
				description: 'OpenStreetMap interactive map embed.',
				type: 'iframe'
			),
			new Service_Definition(
				id: 'spotify',
				name: 'Spotify Embed',
				category: 'marketing',
				provider: 'Spotify AB',
				domains: array(
					'open.spotify.com',
				),
				iframe_patterns: array(
					'open.spotify.com/embed/',
				),
				auto_clear: array(
					'/^sp_/',
				),
				description: 'Embedded Spotify music and podcast player.',
				type: 'iframe'
			),
			new Service_Definition(
				id: 'soundcloud',
				name: 'SoundCloud Player',
				category: 'marketing',
				provider: 'SoundCloud Global Ltd.',
				domains: array(
					'w.soundcloud.com',
				),
				iframe_patterns: array(
					'w.soundcloud.com/player/',
				),
				auto_clear: array(
					'/^sc_anonymous_id$/',
				),
				description: 'Embedded SoundCloud audio player.',
				type: 'iframe'
			),

			// ==========================================
			// LIVE CHAT & CRM SERVICES
			// ==========================================
			new Service_Definition(
				id: 'intercom',
				name: 'Intercom Messenger',
				category: 'functionality',
				provider: 'Intercom, Inc.',
				domains: array(
					'widget.intercom.io',
				),
				script_patterns: array(
					'/widget/',
				),
				inline_patterns: array(
					'Intercom("boot"',
					"Intercom('boot'",
				),
				wp_handles: array(
					'intercom',
				),
				auto_clear: array(
					'/^intercom-id-/',
					'/^intercom-session-/',
				),
				description: 'Intercom customer support live chat and messaging widget.'
			),
			new Service_Definition(
				id: 'crisp',
				name: 'Crisp Live Chat',
				category: 'functionality',
				provider: 'Crisp IM SARL',
				domains: array(
					'client.crisp.chat',
				),
				script_patterns: array(
					'/l.js',
				),
				inline_patterns: array(
					'$crisp',
				),
				wp_handles: array(
					'crisp',
				),
				auto_clear: array(
					'/^crisp-client/',
				),
				description: 'Crisp customer support chat widget.'
			),
			new Service_Definition(
				id: 'tawkto',
				name: 'Tawk.to Live Chat',
				category: 'functionality',
				provider: 'Tawk.to Inc.',
				domains: array(
					'embed.tawk.to',
				),
				inline_patterns: array(
					'Tawk_API',
				),
				wp_handles: array(
					'tawk-to',
					'tawkto',
				),
				auto_clear: array(
					'/^__tawkuuid$/',
					'/^TawkConnectionTime$/',
				),
				description: 'Tawk.to free live chat widget.'
			),
			new Service_Definition(
				id: 'hubspot',
				name: 'HubSpot Tracking & Forms',
				category: 'marketing',
				provider: 'HubSpot, Inc.',
				domains: array(
					'hs-scripts.com',
					'hs-analytics.net',
					'hsanalytics.net',
					'hsadspixel.net',
				),
				inline_patterns: array(
					'_hsq.push',
				),
				wp_handles: array(
					'hubspot',
					'leadin-script-loader',
				),
				auto_clear: array(
					'/^hubspotutk$/',
					'/^__hss/',
					'/^__hstc$/',
				),
				description: 'HubSpot inbound marketing, CRM forms, and lead tracking.'
			),
			new Service_Definition(
				id: 'google-recaptcha',
				name: 'Google reCAPTCHA',
				category: 'necessary',
				provider: 'Google LLC',
				domains: array(
					'google.com',
					'recaptcha.net',
					// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Domain signature for Google reCAPTCHA tracker blocking, not offloaded asset.
					'gstatic.com',
				),
				script_patterns: array(
					'/recaptcha/api.js',
					'recaptcha/releases',
				),
				inline_patterns: array(
					'grecaptcha.execute',
					'grecaptcha.render',
					'grecaptcha.ready',
				),
				wp_handles: array(
					'google-recaptcha',
					'recaptcha',
					'wpcf7-recaptcha',
				),
				auto_clear: array(
					'/^_GRECAPTCHA$/',
				),
				description: 'Google reCAPTCHA spam and bot prevention service.'
			),
		);

		self::$catalogue = array();
		foreach ( $list as $service ) {
			self::$catalogue[ $service->id ] = $service;
		}

		return self::$catalogue;
	}

	/**
	 * Get single service by ID or alias.
	 *
	 * @param string $id Service ID or alias.
	 * @return Service_Definition|null
	 */
	public static function get( string $id ): ?Service_Definition {
		$all = self::get_all();
		if ( isset( $all[ $id ] ) ) {
			return $all[ $id ];
		}

		$aliases = array(
			'meta-pixel'       => 'facebook-pixel',
			'facebook'         => 'facebook-pixel',
			'gtm'              => 'google-tag-manager',
			'ga'               => 'google-analytics',
			'ga4'              => 'google-analytics',
			'gads'             => 'google-ads',
			'clarity'          => 'microsoft-clarity',
			'tiktok'           => 'tiktok-pixel',
			'pinterest'        => 'pinterest-tag',
			'linkedin'         => 'linkedin-insight',
			'twitter'          => 'twitter-pixel',
			'x-pixel'          => 'twitter-pixel',
			'osm'              => 'openstreetmap',
			'gmaps'            => 'google-maps',
			'recaptcha'        => 'google-recaptcha',
			'grecaptcha'       => 'google-recaptcha',
			'google_recaptcha' => 'google-recaptcha',
		);

		$target_id = $aliases[ $id ] ?? null;
		if ( null !== $target_id && isset( $all[ $target_id ] ) ) {
			return $all[ $target_id ];
		}

		return null;
	}
}
