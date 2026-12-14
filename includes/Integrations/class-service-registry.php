<?php
/**
 * Service_Registry class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enterprise Service Registry cataloging global third-party services, domains, scripts, and handles.
 */
final class Service_Registry {

	/**
	 * Service definitions by ID, or null before the first load.
	 *
	 * @var array<string, Service_Definition>|null
	 */
	private static ?array $services = null;

	/**
	 * Retrieve all registered services indexed by ID.
	 *
	 * @return array<string, Service_Definition>
	 */
	public static function get_all(): array {
		if ( null !== self::$services ) {
			return self::$services;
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
				description: 'Privacy-focused Matomo open analytics engine.'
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
					'doubleclick.net',
				),
				script_patterns: array(
					'/pagead/conversion.js',
					'/pagead/show_ads.js',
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
				script_patterns: array(
					'/tawk.to',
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
					'js.hs-scripts.com',
					'js.hsanalytics.net',
				),
				script_patterns: array(
					'/analytics/',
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

		self::$services = array();
		foreach ( $list as $service ) {
			self::$services[ $service->id ] = $service;
		}

		return self::$services;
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
