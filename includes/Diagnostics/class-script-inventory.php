<?php
/**
 * Script_Inventory class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

use Tuedion\CookieConsent\Integrations\Recipe_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Script Inventory and Unmanaged Tracker Scanner.
 * Scans enqueued WordPress scripts and identifies managed vs unmanaged external tracking scripts.
 */
final class Script_Inventory {

	/**
	 * Core and functional script handles that are inherently exempt from consent blocking.
	 */
	private const CORE_HANDLES = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'wp-embed',
		'wp-polyfill',
		'wp-hooks',
		'wp-i18n',
		'wp-element',
		'react',
		'react-dom',
		'tuedion-cookie-cookieconsent',
		'tuedion-cookie-iframemanager',
		'tuedion-cookie-consent-scope',
		'tuedion-cookie-placeholder-guard',
		'tuedion-cookie-cookie-cleaner',
		'tuedion-cookie-event-bridge',
		'tuedion-cookie-bootstrap',
		'tuedion-cookie-elementor-bridge',
		'tuedion-cookie-persistent-trigger',
		'tuedion-cookie-gcm',
	);

	/**
	 * Known third-party tracking, advertising, and analytics domains that require consent.
	 */
	private const KNOWN_TRACKER_DOMAINS = array(
		'doubleclick.net',
		'googlesyndication.com',
		'adservice.google.',
		'criteo.com',
		'outbrain.com',
		'taboola.com',
		'adnxs.com',
		'adroll.com',
		'yandex.ru',
		'mc.yandex.',
		'crazyegg.com',
		'mouseflow.com',
		'smartlook.com',
		'luckyorange.com',
		'quantserve.com',
		'branch.io',
		'appsflyer.com',
		'mixpanel.com',
		'segment.com',
		'fullstory.com',
		'statcounter.com',
	);

	/**
	 * Scan and categorize all registered and enqueued scripts.
	 *
	 * @return array{
	 *     total: int,
	 *     managed: list<array<string, mixed>>,
	 *     core: list<array<string, mixed>>,
	 *     functional: list<array<string, mixed>>,
	 *     unmanaged: list<array<string, mixed>>
	 * }
	 */
	public static function get_inventory(): array {
		global $wp_scripts;

		$managed    = array();
		$core       = array();
		$functional = array();
		$unmanaged  = array();

		$queue = array();
		if ( $wp_scripts instanceof \WP_Scripts && ! empty( $wp_scripts->registered ) ) {
			$queue = $wp_scripts->registered;
		}

		foreach ( $queue as $handle => $script_obj ) {
			$src        = is_object( $script_obj ) && isset( $script_obj->src ) ? (string) $script_obj->src : '';
			$handle_str = (string) $handle;

			// 1. Core check
			if ( in_array( $handle_str, self::CORE_HANDLES, true ) || str_contains( $src, '/' . WPINC . '/js/' ) ) {
				$core[] = array(
					'handle' => $handle_str,
					'src'    => $src,
					'type'   => 'core',
				);
				continue;
			}

			// 2. Recipe match check
			$recipe = Recipe_Registry::find_recipe_for_script( $handle_str, $src );
			if ( null !== $recipe ) {
				$managed[] = array(
					'handle'   => $handle_str,
					'src'      => $src,
					'type'     => 'managed',
					'recipe'   => $recipe['name'] ?? $recipe['id'],
					'category' => $recipe['category'] ?? 'marketing',
				);
				continue;
			}

			// 3. Check for unmanaged tracking patterns
			$is_known_tracker = false;
			$src_lower        = strtolower( $src );
			foreach ( self::KNOWN_TRACKER_DOMAINS as $domain ) {
				if ( str_contains( $src_lower, $domain ) ) {
					$is_known_tracker = true;
					break;
				}
			}

			if ( $is_known_tracker ) {
				$unmanaged[] = array(
					'handle'             => $handle_str,
					'src'                => $src,
					'type'               => 'unmanaged_tracker',
					'risk'               => 'high',
					'suggested_category' => 'marketing',
				);
				continue;
			}

			// 4. Standard functional theme/plugin script
			$functional[] = array(
				'handle' => $handle_str,
				'src'    => $src,
				'type'   => 'functional',
			);
		}

		return array(
			'total'      => count( $managed ) + count( $core ) + count( $functional ) + count( $unmanaged ),
			'managed'    => $managed,
			'core'       => $core,
			'functional' => $functional,
			'unmanaged'  => $unmanaged,
		);
	}

	/**
	 * Get list of unmanaged trackers requiring attention.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function get_unmanaged_trackers(): array {
		return self::get_inventory()['unmanaged'];
	}
}
