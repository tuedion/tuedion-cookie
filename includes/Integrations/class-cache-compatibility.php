<?php
/**
 * Cache_Compatibility class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations;

use Tuedion\CookieConsent\Settings\Compiler;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Universal Cache and Speed Optimizer Compatibility Layer.
 * Ensures Tuedion Cookie & CookieConsent scripts are excluded from JS delay/defer/combine
 * across all major WordPress performance plugins, CDNs (Cloudflare Rocket Loader),
 * and automatically purges page caches when consent configuration is published.
 */
final class Cache_Compatibility {

	/**
	 * Script identifiers that must not be delayed, deferred, or merged by cache optimizers.
	 */
	public const EXCLUDED_PATTERNS = array(
		'tuedion',
		'tuedion-cookie',
		'tuedion-cookie.bundle.min.js',
		'tuedion-cookie.bundle.min.css',
		'tuedion-cookie-bundle',
		'cookieconsent',
		'cookieconsent.umd.js',
		'tuedion-cookie-cookieconsent',
		'iframemanager',
		'iframemanager.js',
		'iframemanager.css',
		'tuedion-cookie-iframemanager',
		'tdcc-managed',
		'tuedion-cookie-bootstrap',
		'tuedion-cookie-elementor-bridge',
		'tuedion-cookie-event-bridge',
		'tuedion-cookie-persistent-trigger',
		'tuedion-cookie-public',
		'tuedion-cookie-gcm',
		'google-consent-mode.js',
		'tuedion-cookie-consent-scope',
		'consent-scope.js',
		'consent-scope.min.js',
		'tdccConsentScope',
		'tuedion-cookie-placeholder-guard',
		'placeholder-guard.js',
		'tdccPlaceholderGuard',
		'tuedionCookieConfig',
		'tuedionGcmConfig',
		'cc_cookie',
	);

	/**
	 * The exact entries that versions before 1.6.0 wrote into wp_rocket_settings (union of all releases).
	 * Used only to remove them again. Do not change: it must match what was written.
	 */
	private const LEGACY_ROCKET_PATTERNS = array(
		'tuedion',
		'tuedion-cookie',
		'tuedion-cookie.bundle.min.js',
		'tuedion-cookie.bundle.min.css',
		'tuedion-cookie-bundle',
		'cookieconsent',
		'cookieconsent.umd.js',
		'cookieconsent-vendor',
		'iframemanager',
		'iframemanager.js',
		'iframemanager.css',
		'iframemanager-vendor',
		'tdcc-managed',
		'tuedion-cookie-bootstrap',
		'tuedion-cookie-elementor-bridge',
		'tuedion-cookie-event-bridge',
		'tuedion-cookie-persistent-trigger',
		'tuedion-cookie-public',
		'tuedion-cookie-gcm',
		'google-consent-mode.js',
		'tuedionCookieConfig',
		'tuedionGcmConfig',
		'cc_cookie',
	);

	/**
	 * Exclude the plugin scripts and embeds from the delay, combine and lazy load options of cache plugins.
	 */
	public static function register(): void {
		// 1. WP Rocket — Exclude from Delay JS (interaction delay), but allow Defer JS
		add_filter( 'rocket_delay_js_exclusions', array( self::class, 'filter_array_exclusions' ) );
		add_filter( 'rocket_exclude_js', array( self::class, 'filter_array_exclusions' ) );
		add_filter( 'rocket_lazyload_iframe', array( self::class, 'exclude_iframe_from_lazyload' ), 10, 2 );

		// 2. LiteSpeed Cache — Exclude from Delay JS, allow Defer JS
		add_filter( 'litespeed_optm_js_excludes', array( self::class, 'filter_array_exclusions' ) );
		add_filter( 'litespeed_optm_delay_js_excludes', array( self::class, 'filter_array_exclusions' ) );

		// 3. Autoptimize
		add_filter( 'autoptimize_filter_js_exclude', array( self::class, 'filter_comma_string_exclusions' ) );

		// 4. SiteGround Optimizer
		add_filter( 'sgo_javascript_combine_exclude', array( self::class, 'filter_array_exclusions' ) );
		add_filter( 'sgo_js_minify_exclude', array( self::class, 'filter_array_exclusions' ) );

		// 5. Perfmatters — Exclude from Delay JS, allow Defer JS
		add_filter( 'perfmatters_delay_js_exclusions', array( self::class, 'filter_array_exclusions' ) );

		// 6. FlyingPress — Exclude from Delay JS, allow Defer JS
		add_filter( 'flying_press_delay_js_exclude', array( self::class, 'filter_array_exclusions' ) );

		// 7. WP-Optimize
		add_filter( 'wp_optimize_minify_default_exclusions', array( self::class, 'filter_array_exclusions' ) );

		// 8. Hummingbird (WPMU DEV)
		add_filter( 'wphb_combine_js_exclude', array( self::class, 'filter_array_exclusions' ) );
		add_filter( 'wphb_minify_js_exclude', array( self::class, 'filter_array_exclusions' ) );

		// 9. Breeze (Cloudways)
		add_filter( 'breeze_minify_js_exclude', array( self::class, 'filter_array_exclusions' ) );

		// 10. Swift Performance
		add_filter( 'swift_performance_merge_scripts_exclude', array( self::class, 'filter_array_exclusions' ) );

		// Cache Purge hooks on save/publish.
		add_action( 'tuedion_cookie_settings_saved', array( self::class, 'purge_all_caches' ) );
		add_action( 'tuedion_cookie_purge_cache', array( self::class, 'purge_all_caches' ) );

		// WP Rocket settings are never written: the rocket_* filters above apply the exclusions at runtime.
	}

	/**
	 * Filter array-based exclusion lists (WP Rocket, LiteSpeed, Perfmatters, Breeze, etc.).
	 *
	 * @param mixed $exclusions Exclusion list from the cache plugin. A value that is not an array counts as an empty list.
	 * @return array<int, string>
	 */
	public static function filter_array_exclusions( mixed $exclusions ): array {
		$list = is_array( $exclusions ) ? $exclusions : array();
		return array_unique( array_merge( $list, self::EXCLUDED_PATTERNS ) );
	}

	/**
	 * Filter comma-separated string exclusion lists (Autoptimize).
	 *
	 * @param mixed $exclude_str Comma-separated exclusion list from Autoptimize.
	 * @return string
	 */
	public static function filter_comma_string_exclusions( mixed $exclude_str ): string {
		$current_str = is_string( $exclude_str ) ? $exclude_str : '';
		$current     = array_filter( array_map( 'trim', explode( ',', $current_str ) ) );
		$merged      = array_unique( array_merge( $current, self::EXCLUDED_PATTERNS ) );
		return implode( ', ', $merged );
	}

	/**
	 * Exclude Tuedion-managed embed containers from WP Rocket iframe lazyload.
	 *
	 * @param bool   $load Whether WP Rocket lazy loads the iframe.
	 * @param string $html Iframe HTML.
	 * @return bool
	 */
	public static function exclude_iframe_from_lazyload( bool $load, string $html ): bool {
		if ( str_contains( $html, 'data-service' ) || str_contains( $html, 'tdcc-managed' ) || str_contains( $html, 'data-no-lazy' ) ) {
			return false;
		}

		return $load;
	}

	/**
	 * Remove the exclusion entries that versions before 1.6.0 wrote into WP Rocket's saved settings.
	 *
	 * Those versions merged LEGACY_ROCKET_PATTERNS into the delay_js_exclusions and exclude_js
	 * lists of the wp_rocket_settings option. The plugin now uses only the rocket_* filters, which
	 * change nothing in the database. This removes exact matches of the old entries; every other
	 * entry stays. Runs once from Migration_Runner (schema 1.0.2) and on a fresh install.
	 */
	public static function remove_legacy_wp_rocket_exclusions(): void {
		$rocket_options = get_option( 'wp_rocket_settings' );
		if ( ! is_array( $rocket_options ) ) {
			return;
		}

		$dirty = false;
		foreach ( array( 'delay_js_exclusions', 'exclude_js' ) as $list_key ) {
			if ( ! isset( $rocket_options[ $list_key ] ) || ! is_array( $rocket_options[ $list_key ] ) ) {
				continue;
			}

			$kept = array_values(
				array_filter(
					$rocket_options[ $list_key ],
					static fn( mixed $entry ): bool => ! in_array( $entry, self::LEGACY_ROCKET_PATTERNS, true )
				)
			);

			if ( count( $kept ) !== count( $rocket_options[ $list_key ] ) ) {
				$rocket_options[ $list_key ] = $kept;
				$dirty                       = true;
			}
		}

		if ( $dirty ) {
			update_option( 'wp_rocket_settings', $rocket_options );
		}
	}

	/**
	 * Flush all known caching engines upon settings update or manual purge.
	 */
	public static function purge_all_caches(): void {
		// 1. Purge internal transient
		Compiler::clear_cache();

		// 2. WP Rocket
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}

		// 3. LiteSpeed Cache
		if ( defined( 'LSCWP_V' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party cache plugin purge action.
			do_action( 'litespeed_purge_all' );
		}

		// 4. Autoptimize
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}

		// 5. WP Super Cache
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}

		// 6. W3 Total Cache
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}

		// 7. WP Fastest Cache
		if ( class_exists( 'WpFastestCache' ) && isset( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
		}

		// 8. WP-Optimize
		if ( function_exists( 'WP_Optimize' ) ) {
			$wp_optimize = \WP_Optimize();
			if ( $wp_optimize && method_exists( $wp_optimize, 'get_page_cache' ) ) {
				$page_cache = $wp_optimize->get_page_cache();
				if ( $page_cache && method_exists( $page_cache, 'purge' ) ) {
					$page_cache->purge();
				}
			}
		} elseif ( class_exists( 'WP_Optimize' ) && method_exists( 'WP_Optimize', 'instance' ) ) {
			$wp_optimize = \WP_Optimize::instance();
			if ( $wp_optimize && method_exists( $wp_optimize, 'get_page_cache' ) ) {
				$page_cache = $wp_optimize->get_page_cache();
				if ( $page_cache && method_exists( $page_cache, 'purge' ) ) {
					$page_cache->purge();
				}
			}
		}

		// 9. Hummingbird
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party cache plugin purge action.
		do_action( 'wphb_clear_page_cache' );

		// 10. Breeze (Cloudways)
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Third-party cache plugin purge action.
		do_action( 'breeze_clear_all_cache' );

		// 11. FlyingPress
		if ( class_exists( 'FlyingPress\Purge' ) && method_exists( 'FlyingPress\Purge', 'purge_everything' ) ) {
			\FlyingPress\Purge::purge_everything();
		}

		// 12. NitroPack
		if ( function_exists( 'nitropack_purge_cache' ) ) {
			nitropack_purge_cache();
		}
	}

	/**
	 * Detect all active performance and caching layers in the current environment.
	 *
	 * @return list<string>
	 */
	public static function get_active_cache_plugins(): array {
		$detected = array();

		if ( function_exists( 'rocket_clean_domain' ) || defined( 'WP_ROCKET_VERSION' ) ) {
			$detected[] = 'WP Rocket (' . ( defined( 'WP_ROCKET_VERSION' ) ? WP_ROCKET_VERSION : 'Active' ) . ')';
		}

		if ( defined( 'LSCWP_V' ) ) {
			$detected[] = 'LiteSpeed Cache (v' . LSCWP_V . ')';
		}

		if ( class_exists( 'autoptimizeCache' ) ) {
			$detected[] = 'Autoptimize';
		}

		if ( defined( 'W3TC' ) ) {
			$detected[] = 'W3 Total Cache';
		}

		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			$detected[] = 'WP Super Cache';
		}

		if ( class_exists( 'WpFastestCache' ) ) {
			$detected[] = 'WP Fastest Cache';
		}

		if ( class_exists( 'WP_Optimize' ) ) {
			$detected[] = 'WP-Optimize';
		}

		if ( class_exists( 'SiteGround_Optimizer\Helper\Helper' ) ) {
			$detected[] = 'SiteGround Optimizer';
		}

		if ( defined( 'PERFMATTERS_VERSION' ) ) {
			$detected[] = 'Perfmatters (v' . PERFMATTERS_VERSION . ')';
		}

		if ( class_exists( 'FlyingPress\Plugin' ) ) {
			$detected[] = 'FlyingPress';
		}

		if ( defined( 'BREEZE_VERSION' ) ) {
			$detected[] = 'Breeze (v' . BREEZE_VERSION . ')';
		}

		if ( function_exists( 'wphb_clear_page_cache' ) ) {
			$detected[] = 'Hummingbird';
		}

		if ( function_exists( 'nitropack_purge_cache' ) ) {
			$detected[] = 'NitroPack';
		}

		return $detected;
	}
}
