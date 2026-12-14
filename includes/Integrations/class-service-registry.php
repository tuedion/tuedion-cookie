<?php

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
	 * @var array<string, Service_Definition>|null
	 */
	private static ?array $services = null;

	/**
	 * Retrieve all registered services indexed by ID.
	 *
	 * @return array<string, Service_Definition>
	 */
	public static function getAll(): array {
		if ( self::$services !== null ) {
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
				scriptPatterns: array(
					'/gtag/js',
					'/analytics.js',
					'/ga.js',
				),
				inlinePatterns: array(
					'gtag(',
					'ga(',
					'GoogleAnalyticsObject',
				),
				wpHandles: array(
					'google-analytics',
					'gtag',
					'ga4',
					'google-gtag',
					'google_gtagjs',
					'site-kit-analytics',
					'site-kit-analytics-4',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/gtm.js',
				),
				inlinePatterns: array(
					'dataLayer.push',
					'googletagmanager.com/gtm.js',
				),
				wpHandles: array(
					'google-tag-manager',
					'gtm',
					'site-kit-tagmanager',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/tag/',
					'/s/',
				),
				inlinePatterns: array(
					'clarity("init"',
					"clarity('init'",
				),
				wpHandles: array(
					'clarity',
					'ms-clarity',
					'microsoft-clarity',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/c/hotjar-',
				),
				inlinePatterns: array(
					'hjid:',
					'hjsv:',
					'_hjSettings',
				),
				wpHandles: array(
					'hotjar',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/matomo.js',
					'/piwik.js',
				),
				inlinePatterns: array(
					'_paq.push',
				),
				wpHandles: array(
					'matomo',
					'wp-matomo',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/metrika/tag.js',
					'/metrika/watch.js',
				),
				inlinePatterns: array(
					'ym(',
				),
				wpHandles: array(
					'yandex-metrica',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/js/script.js',
					'/js/plausible.js',
				),
				inlinePatterns: array(
					'plausible(',
				),
				wpHandles: array(
					'plausible-analytics',
				),
				autoClear: array(),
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
				scriptPatterns: array(
					'/fbevents.js',
				),
				inlinePatterns: array(
					'fbq("init"',
					"fbq('init'",
				),
				wpHandles: array(
					'facebook-pixel',
					'fbevents',
					'pixelyoursite',
					'official-facebook-pixel',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/pagead/conversion.js',
					'/pagead/show_ads.js',
				),
				inlinePatterns: array(
					'google_ad_client',
				),
				wpHandles: array(
					'google-ads',
					'google-conversion',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/i18n/pixel/events.js',
					'/i18n/pixel/sdk.js',
				),
				inlinePatterns: array(
					'ttq.load',
					'ttq.page',
				),
				wpHandles: array(
					'tiktok-pixel',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/li.lms-analytics/insight.min.js',
				),
				inlinePatterns: array(
					'_linkedin_partner_id',
				),
				wpHandles: array(
					'linkedin-insight',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/ct/core.js',
				),
				inlinePatterns: array(
					'pintrk(',
				),
				wpHandles: array(
					'pinterest-tag',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/uwt.js',
				),
				inlinePatterns: array(
					'twq("init"',
					"twq('init'",
				),
				wpHandles: array(
					'twitter-pixel',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/bat.js',
				),
				inlinePatterns: array(
					'uetq',
				),
				wpHandles: array(
					'bing-uet',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/js/ld/ld.js',
				),
				inlinePatterns: array(
					'criteo_q.push',
				),
				wpHandles: array(
					'criteo',
				),
				autoClear: array(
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
				iframePatterns: array(
					'youtube.com/embed/',
					'youtube-nocookie.com/embed/',
					'youtu.be/',
				),
				autoClear: array(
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
				iframePatterns: array(
					'player.vimeo.com/video/',
				),
				autoClear: array(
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
				iframePatterns: array(
					'google.com/maps',
					'maps.google.com',
				),
				autoClear: array(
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
				iframePatterns: array(
					'openstreetmap.org/export/embed.html',
				),
				autoClear: array(),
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
				iframePatterns: array(
					'open.spotify.com/embed/',
				),
				autoClear: array(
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
				iframePatterns: array(
					'w.soundcloud.com/player/',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/widget/',
				),
				inlinePatterns: array(
					'Intercom("boot"',
					"Intercom('boot'",
				),
				wpHandles: array(
					'intercom',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/l.js',
				),
				inlinePatterns: array(
					'$crisp',
				),
				wpHandles: array(
					'crisp',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/tawk.to',
				),
				inlinePatterns: array(
					'Tawk_API',
				),
				wpHandles: array(
					'tawk-to',
					'tawkto',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/analytics/',
				),
				inlinePatterns: array(
					'_hsq.push',
				),
				wpHandles: array(
					'hubspot',
					'leadin-script-loader',
				),
				autoClear: array(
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
				scriptPatterns: array(
					'/recaptcha/api.js',
					'recaptcha/releases',
				),
				inlinePatterns: array(
					'grecaptcha.execute',
					'grecaptcha.render',
					'grecaptcha.ready',
				),
				wpHandles: array(
					'google-recaptcha',
					'recaptcha',
					'wpcf7-recaptcha',
				),
				autoClear: array(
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
	 * @param string $id
	 * @return Service_Definition|null
	 */
	public static function get( string $id ): ?Service_Definition {
		$all = self::getAll();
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
		if ( $target_id !== null && isset( $all[ $target_id ] ) ) {
			return $all[ $target_id ];
		}

		return null;
	}
}
