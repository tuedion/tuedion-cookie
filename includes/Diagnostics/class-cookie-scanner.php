<?php
/**
 * Cookie_Scanner class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

use Tuedion\CookieConsent\Consent\Cookie_Rules;
use Tuedion\CookieConsent\Consent\Cookie_Table_Builder;
use Tuedion\CookieConsent\Consent\Iframe_Enforcer;
use Tuedion\CookieConsent\Database\Cookie_Database;
use Tuedion\CookieConsent\Database\Cookie_Database_Updater;
use Tuedion\CookieConsent\Detection\Confidence_Scorer;
use Tuedion\CookieConsent\Detection\Detection_Result;
use Tuedion\CookieConsent\Detection\Evidence;
use Tuedion\CookieConsent\Integrations\Recipe_Registry;
use Tuedion\CookieConsent\Integrations\Service_Matcher;
use Tuedion\CookieConsent\Integrations\Service_Registry;
use Tuedion\CookieConsent\Scanner\Audit_Request;
use Tuedion\CookieConsent\Scanner\Diff_Engine;
use Tuedion\CookieConsent\Scanner\Scan_Model;
use Tuedion\CookieConsent\Scanner\Scan_Repository;
use Tuedion\CookieConsent\Scanner\Site_Request;
use Tuedion\CookieConsent\Scanner\Quick\Content_Sampler;
use Tuedion\CookieConsent\Scanner\Smart\Url_Discovery;
use Tuedion\CookieConsent\Scanner\Smart\Crawl_Planner;
use Tuedion\CookieConsent\Scanner\Smart\Change_Watcher;
use Tuedion\CookieConsent\Scanner\Detection\Unknown_Resource_Detector;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enterprise Cookie & Tracking Service Scanner.
 * Crawls live pages, inspects enqueued scripts/styles and active plugins,
 * and identifies real active trackers, embedded media iframes, and cookies in use.
 */
final class Cookie_Scanner {

	/**
	 * Category and source of a cookie that is in no service and not in the Open Cookie Database.
	 */
	public const UNCLASSIFIED = 'unclassified';

	public const OPTION_KEY           = 'tdcc_scanner_results';
	public const CRON_HOOK            = 'tdcc_scheduled_cookie_scan';
	public const KNOWN_COOKIES_OPTION = 'tdcc_known_cookies';

	/**
	 * Limits of one server scan: pages, and seconds for all pages together.
	 */
	private const MAX_SERVER_PAGES   = 20;
	private const MAX_SERVER_SECONDS = 60;

	/**
	 * Register the scanner AJAX actions, the cron hooks, the change watcher and the client-side scanner.
	 */
	public static function register(): void {
		add_action( 'wp_ajax_tdcc_run_cookie_scan', array( self::class, 'handle_ajax_scan' ) );
		add_action( 'wp_ajax_tdcc_plan_scan_urls', array( self::class, 'handle_ajax_plan_urls' ) );
		add_action( 'wp_ajax_tdcc_manage_unknown_resource', array( self::class, 'handle_ajax_manage_unknown_resource' ) );
		add_action( 'wp_ajax_tdcc_get_scan_history', array( self::class, 'handle_ajax_get_scan_history' ) );
		add_action( 'wp_ajax_tdcc_reset_scan_results', array( self::class, 'handle_ajax_reset_scan' ) );
		add_action( 'wp_ajax_tdcc_sync_scanned_services', array( self::class, 'handle_ajax_sync' ) );

		// Register site change listener for theme/plugin switch recommendations.
		( new Change_Watcher() )->register_hooks();

		// Cookie Database Updater Hook.
		Cookie_Database_Updater::register();

		// WP-Cron Scheduled Scanning & Notifications.
		add_filter( 'cron_schedules', array( self::class, 'register_cron_intervals' ) );
		add_action( self::CRON_HOOK, array( self::class, 'run_scheduled_scan' ) );
		add_action( 'tuedion_cookie_settings_saved', array( self::class, 'sync_cron_from_settings' ) );
	}

	/**
	 * Retrieve stored scan results or run a lightweight detection if none exists.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_results(): array {
		$cached = get_option( self::OPTION_KEY, null );
		if ( is_array( $cached ) && ! empty( $cached['timestamp'] ) ) {
			return $cached;
		}

		// Run an initial lightweight scan (enqueued + plugins) without heavy HTTP crawl.
		return self::scan( false );
	}

	/**
	 * Get all public and viewable post types with labels and published counts.
	 *
	 * @return array<string, array{key: string, label: string, count: int, required: bool}>
	 */
	public static function get_available_post_types(): array {
		$types = array(
			'home' => array(
				'key'      => 'home',
				'label'    => __( 'Home Page', 'tuedion-cookie' ),
				'count'    => 1,
				'required' => true,
			),
			'page' => array(
				'key'      => 'page',
				'label'    => __( 'Pages', 'tuedion-cookie' ),
				'count'    => (int) ( wp_count_posts( 'page' )->publish ?? 0 ),
				'required' => false,
			),
			'post' => array(
				'key'      => 'post',
				'label'    => __( 'Blog Posts', 'tuedion-cookie' ),
				'count'    => (int) ( wp_count_posts( 'post' )->publish ?? 0 ),
				'required' => false,
			),
		);

		// Discover Custom Post Types.
		$cpts         = get_post_types(
			array(
				'public'   => true,
				'_builtin' => false,
			),
			'objects'
		);
		$ignored_cpts = array( 'elementor_library', 'e-landing-page', 'wp_block', 'wp_navigation', 'wp_template', 'wp_template_part', 'wp_global_styles' );

		foreach ( $cpts as $slug => $cpt_obj ) {
			if ( in_array( $slug, $ignored_cpts, true ) ) {
				continue;
			}
			if ( empty( $cpt_obj->publicly_queryable ) && empty( $cpt_obj->public ) ) {
				continue;
			}

			$count_obj = wp_count_posts( $slug );
			$pub_count = (int) ( $count_obj->publish ?? 0 );
			$label     = ! empty( $cpt_obj->labels->name ) ? $cpt_obj->labels->name : $cpt_obj->label;

			$types[ $slug ] = array(
				'key'      => $slug,
				'label'    => sprintf( '%s (%s)', $label, $slug ),
				'count'    => $pub_count,
				'required' => false,
			);
		}

		return (array) apply_filters( 'tuedion_cookie_scanner_available_post_types', $types );
	}

	/**
	 * Resolve representative target URLs for selected post types.
	 *
	 * @param string[] $target_keys Optional. Target keys, for example 'home', 'page' or 'post'. Default empty array, which uses the saved scan targets.
	 * @param string   $param       Optional. Query parameter to append. Default 'tdcc_safe=1', which renders the page without the plugin.
	 * @return list<array{key: string, label: string, url: string}>
	 */
	public static function resolve_target_urls( array $target_keys = array(), string $param = 'tdcc_safe=1' ): array {
		if ( empty( $target_keys ) ) {
			$settings    = Repository::get_settings();
			$target_keys = (array) ( $settings['scanner']['scan_targets'] ?? array( 'home', 'page', 'post' ) );
		}

		$results   = array();
		$seen_urls = array();

		// 1. Home Page (Always first)
		$home_url                     = home_url( '/?' . $param );
		$results[]                    = array(
			'key'   => 'home',
			'label' => __( 'Home Page', 'tuedion-cookie' ),
			'url'   => $home_url,
		);
		$seen_urls[ home_url( '/' ) ] = true;

		$front_page_id = (int) get_option( 'page_on_front' );

		foreach ( $target_keys as $key ) {
			if ( 'home' === $key ) {
				continue;
			}

			// A. Standard Pages.
			if ( 'page' === $key ) {
				$pages       = get_posts(
					array(
						'post_type'     => 'page',
						'post_status'   => 'publish',
						'numberposts'   => $front_page_id > 0 ? 2 : 1,
						'orderby'       => 'date',
						'order'         => 'DESC',
						'no_found_rows' => true,
					)
				);
				$target_page = null;
				foreach ( $pages as $p ) {
					if ( $front_page_id <= 0 || (int) $p->ID !== $front_page_id ) {
						$target_page = $p;
						break;
					}
				}
				if ( null !== $target_page ) {
					$permalink = (string) get_permalink( $target_page->ID );
					if ( '' !== $permalink && ! isset( $seen_urls[ $permalink ] ) ) {
						$seen_urls[ $permalink ] = true;
						$sep                     = str_contains( $permalink, '?' ) ? '&' : '?';
						$results[]               = array(
							'key'   => 'page',
							/* translators: %s: Page title */
							'label' => sprintf( __( 'Page: %s', 'tuedion-cookie' ), get_the_title( $target_page ) ),
							'url'   => $permalink . $sep . $param,
						);
					}
				}
				continue;
			}

			// B. Standard Posts.
			if ( 'post' === $key ) {
				$posts = get_posts(
					array(
						'post_type'     => 'post',
						'post_status'   => 'publish',
						'numberposts'   => 1,
						'orderby'       => 'date',
						'order'         => 'DESC',
						'no_found_rows' => true,
					)
				);
				if ( ! empty( $posts[0] ) ) {
					$permalink = (string) get_permalink( $posts[0]->ID );
					if ( '' !== $permalink && ! isset( $seen_urls[ $permalink ] ) ) {
						$seen_urls[ $permalink ] = true;
						$sep                     = str_contains( $permalink, '?' ) ? '&' : '?';
						$results[]               = array(
							'key'   => 'post',
							/* translators: %s: Post title */
							'label' => sprintf( __( 'Blog: %s', 'tuedion-cookie' ), get_the_title( $posts[0] ) ),
							'url'   => $permalink . $sep . $param,
						);
					}
				}
				continue;
			}

			// C. Special WooCommerce Product / Shop Handling.
			if ( 'product' === $key ) {
				if ( class_exists( 'WooCommerce' ) ) {
					$shop_id = (int) get_option( 'woocommerce_shop_page_id' );
					if ( $shop_id > 0 ) {
						$shop_url = (string) get_permalink( $shop_id );
						if ( '' !== $shop_url && ! isset( $seen_urls[ $shop_url ] ) ) {
							$seen_urls[ $shop_url ] = true;
							$sep                    = str_contains( $shop_url, '?' ) ? '&' : '?';
							$results[]              = array(
								'key'   => 'product_shop',
								'label' => __( 'WooCommerce Shop', 'tuedion-cookie' ),
								'url'   => $shop_url . $sep . $param,
							);
						}
					}
				}
			}

			// D. Generic Custom Post Types.
			$cpt_posts = get_posts(
				array(
					'post_type'   => $key,
					'post_status' => 'publish',
					'numberposts' => 1,
					'orderby'     => 'date',
					'order'       => 'DESC',
				)
			);
			if ( ! empty( $cpt_posts[0] ) ) {
				$permalink = (string) get_permalink( $cpt_posts[0]->ID );
				if ( '' !== $permalink && ! isset( $seen_urls[ $permalink ] ) ) {
					$seen_urls[ $permalink ] = true;
					$sep                     = str_contains( $permalink, '?' ) ? '&' : '?';
					$cpt_obj                 = get_post_type_object( $key );
					$cpt_label               = $cpt_obj ? $cpt_obj->labels->singular_name : $key;
					$results[]               = array(
						'key'   => $key,
						'label' => sprintf( '%s: %s', $cpt_label, get_the_title( $cpt_posts[0] ) ),
						'url'   => $permalink . $sep . $param,
					);
				}
			}
		}

		return (array) apply_filters( 'tuedion_cookie_scanner_target_urls', $results, $target_keys, $param );
	}

	/**
	 * Execute site scan and identify active tracking services and cookies.
	 *
	 * @param bool              $deep_http Whether to make a live HTTP request to crawl page HTML.
	 * @param list<string>|null $target_keys Optional specific target keys to scan.
	 * @return array<string, mixed>
	 */
	public static function scan( bool $deep_http = true, ?array $target_keys = null ): array {
		$detected_services = array();
		$target_objects    = self::resolve_target_urls( $target_keys ?? array(), 'tdcc_safe=1' );
		$scanned_urls      = array();

		// 1. Scan Enqueued Scripts & Styles
		$enqueued_detections = self::scan_enqueued_assets();
		foreach ( $enqueued_detections as $key => $data ) {
			$detected_services[ $key ] = $data;
		}

		// 2. Scan Active WordPress Plugins
		$plugin_detections = self::scan_active_plugins();
		foreach ( $plugin_detections as $key => $data ) {
			if ( ! isset( $detected_services[ $key ] ) ) {
				$detected_services[ $key ] = $data;
			} else {
				$detected_services[ $key ]['sources'][] = $data['source'];
			}
		}

		// 3. Live HTTP Page Crawler across resolved target URLs (if enabled)
		$all_http_cookies = array();
		if ( $deep_http ) {
			$deadline = microtime( true ) + self::MAX_SERVER_SECONDS;
			foreach ( array_slice( $target_objects, 0, self::MAX_SERVER_PAGES ) as $t_obj ) {
				if ( microtime( true ) >= $deadline ) {
					break;
				}
				$target_url     = $t_obj['url'];
				$scanned_urls[] = $target_url;
				$crawl_result   = self::crawl_url( $target_url );

				foreach ( $crawl_result['services'] as $key => $data ) {
					if ( ! isset( $detected_services[ $key ] ) ) {
						$detected_services[ $key ] = $data;
					} else {
						$detected_services[ $key ]['sources'][] = $data['source'];
					}
				}
				foreach ( $crawl_result['cookies'] as $c_name ) {
					if ( ! in_array( $c_name, $all_http_cookies, true ) ) {
						$all_http_cookies[] = $c_name;
					}
				}
			}
		} else {
			$scanned_urls = array_column( $target_objects, 'url' );
		}

		// 4. Enrich Detected Cookies Catalog
		$detected_cookies = self::build_cookies_catalog( array_keys( $detected_services ), $all_http_cookies );

		// 5. Build Stats & Summary
		$all_recipes           = Recipe_Registry::get_all();
		$total_catalogue_count = count( $all_recipes );
		$detected_count        = count( $detected_services );

		$results = array(
			'timestamp'         => time(),
			'last_scan_date'    => current_time( 'mysql' ),
			'scanned_urls'      => $scanned_urls,
			'detected_services' => $detected_services,
			'detected_cookies'  => $detected_cookies,
			'stats'             => array(
				'detected_services_count' => $detected_count,
				'detected_cookies_count'  => count( $detected_cookies ),
				'catalogue_total_count'   => $total_catalogue_count,
				'coverage_percent'        => $total_catalogue_count > 0 ? (int) round( ( $detected_count / $total_catalogue_count ) * 100 ) : 0,
			),
		);

		update_option( self::OPTION_KEY, $results, false );
		Compiler::clear_cache();

		return $results;
	}

	/**
	 * Scan enqueued scripts and styles registered in WordPress memory.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function scan_enqueued_assets(): array {
		global $wp_scripts, $wp_styles;

		$detected = array();

		if ( $wp_scripts instanceof \WP_Scripts && ! empty( $wp_scripts->registered ) ) {
			foreach ( $wp_scripts->registered as $handle => $script_obj ) {
				$handle_str = (string) $handle;
				$src        = is_object( $script_obj ) && isset( $script_obj->src ) ? (string) $script_obj->src : '';

				$match = Service_Matcher::match_script( $handle_str, $src );
				if ( null !== $match ) {
					$service = $match['service'];
					$key     = $service->id;
					/* translators: %s: Enqueued script handle */
					$script_notice = sprintf( __( 'Enqueued script: "%s"', 'tuedion-cookie' ), $handle_str );
					$res           = new Detection_Result(
						id: $key,
						name: $service->name,
						category: Recipe_Registry::resolve_service_category( $key, $service->category ),
						provider: $service->provider,
						type: $service->type,
						auto_clear: $service->auto_clear,
						is_managed: true
					);
					$res->add_evidence(
						new Evidence(
							$match['evidence_type'],
							$match['matched_value'],
							$match['weight'],
							$script_notice
						)
					);
					$detected[ $key ] = $res->to_array();
				}
			}
		}

		// Check Google Fonts in styles.
		if ( $wp_styles instanceof \WP_Styles && ! empty( $wp_styles->registered ) ) {
			foreach ( $wp_styles->registered as $handle => $style_obj ) {
				$src = is_object( $style_obj ) && isset( $style_obj->src ) ? (string) $style_obj->src : '';
				if ( str_contains( $src, 'fonts.googleapis.com' ) || str_contains( $src, 'fonts.gstatic.com' ) ) {
					/* translators: %s: Enqueued stylesheet handle */
					$style_notice             = sprintf( __( 'Enqueued stylesheet: "%s"', 'tuedion-cookie' ), (string) $handle );
					$detected['google-fonts'] = array(
						'id'         => 'google-fonts',
						'name'       => 'Google Fonts',
						'category'   => 'functionality',
						'type'       => 'style',
						'source'     => $style_notice,
						'sources'    => array( $style_notice ),
						'auto_clear' => array(),
						'is_managed' => false,
					);
				}
			}
		}

		return $detected;
	}

	/**
	 * Detect known tracking/cookie-setting plugins.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function scan_active_plugins(): array {
		$detected       = array();
		$active_plugins = (array) get_option( 'active_plugins', array() );
		if ( function_exists( 'is_multisite' ) && is_multisite() ) {
			$network_plugins = array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) );
			$active_plugins  = array_merge( $active_plugins, $network_plugins );
		}

		$plugin_map = array(
			'google-site-kit/google-site-kit.php' => array(
				'id'       => 'google-analytics',
				'name'     => 'Google Analytics 4 (via Site Kit)',
				'category' => 'analytics',
				'source'   => 'Active Plugin: Google Site Kit',
			),
			'pixelyoursite/facebook-pixel.php'    => array(
				'id'       => 'facebook-pixel',
				'name'     => 'Meta Pixel (via PixelYourSite)',
				'category' => 'marketing',
				'source'   => 'Active Plugin: PixelYourSite',
			),
			'duracelltomi-google-tag-manager/duracelltomi-google-tag-manager.php' => array(
				'id'       => 'google-tag-manager',
				'name'     => 'Google Tag Manager (GTM4WP)',
				'category' => 'analytics',
				'source'   => 'Active Plugin: GTM4WP',
			),
			'clarity/clarity.php'                 => array(
				'id'       => 'microsoft-clarity',
				'name'     => 'Microsoft Clarity',
				'category' => 'analytics',
				'source'   => 'Active Plugin: Microsoft Clarity',
			),
			'hotjar/hotjar.php'                   => array(
				'id'       => 'hotjar',
				'name'     => 'Hotjar',
				'category' => 'analytics',
				'source'   => 'Active Plugin: Hotjar Official',
			),
			'woocommerce/woocommerce.php'         => array(
				'id'       => 'woocommerce',
				'name'     => 'WooCommerce Core Commerce',
				'category' => 'necessary',
				'source'   => 'Active Plugin: WooCommerce',
			),
			'elementor/elementor.php'             => array(
				'id'       => 'elementor',
				'name'     => 'Elementor Page Builder Embeds',
				'category' => 'marketing',
				'source'   => 'Active Plugin: Elementor Core',
			),
		);

		foreach ( $plugin_map as $plugin_path => $info ) {
			if ( in_array( $plugin_path, $active_plugins, true ) ) {
				$id          = $info['id'];
				$all_recipes = Recipe_Registry::get_all();
				$recipe      = $all_recipes[ $id ] ?? array();

				$detected[ $id ] = array(
					'id'         => $id,
					'name'       => $info['name'],
					'category'   => $info['category'],
					'type'       => $recipe['type'] ?? 'plugin',
					'source'     => $info['source'],
					'sources'    => array( $info['source'] ),
					'auto_clear' => (array) ( $recipe['auto_clear'] ?? array() ),
					'is_managed' => true,
				);
			}
		}

		return $detected;
	}

	/**
	 * Crawl a live page HTML and detect rendered scripts, iframes, and response cookies.
	 *
	 * @param string $url Page URL.
	 * @return array{services: array<string, array<string, mixed>>, cookies: list<string>}
	 */
	private static function crawl_url( string $url ): array {
		$services = array();
		$cookies  = array();

		// A filter can add other addresses to the list: Site_Request accepts only this site, also after a redirect.
		$response = Site_Request::get(
			$url,
			array(
				'timeout'   => 8,
				'sslverify' => (bool) apply_filters( 'tuedion_cookie_scanner_sslverify', true ),
				'headers'   => array(
					'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/128.0.0.0 Safari/537.36 TuedionCookieScanner/1.0',
					'Accept'     => 'text/html,application/xhtml+xml',
				),
			)
		);

		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return array(
				'services' => $services,
				'cookies'  => $cookies,
			);
		}

		// Extract Set-Cookie headers.
		$header_cookies = wp_remote_retrieve_header( $response, 'set-cookie' );
		if ( ! empty( $header_cookies ) ) {
			$raw_list = is_array( $header_cookies ) ? $header_cookies : array( $header_cookies );
			foreach ( $raw_list as $c_header ) {
				$parts       = explode( ';', (string) $c_header );
				$cookie_pair = trim( $parts[0] );
				$c_name      = explode( '=', $cookie_pair )[0];
				if ( ! empty( $c_name ) && ! in_array( $c_name, $cookies, true ) ) {
					$cookies[] = sanitize_text_field( $c_name );
				}
			}
		}

		$html = (string) wp_remote_retrieve_body( $response );
		if ( empty( $html ) ) {
			return array(
				'services' => $services,
				'cookies'  => $cookies,
			);
		}

		// 1. Check Script Tags (Src & Inline)
		if ( preg_match_all( '/<script\b([^>]*?)>(.*?)<\/script>/is', $html, $script_matches, PREG_SET_ORDER ) ) {
			foreach ( $script_matches as $m ) {
				$attr_str    = $m[1];
				$inline_code = $m[2];

				$src = '';
				if ( preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attr_str, $src_m ) ) {
					$src = trim( $src_m[2] );
				}

				// Check external src.
				if ( '' !== $src ) {
					$recipe = Recipe_Registry::find_recipe_for_script( '', $src );
					if ( null !== $recipe ) {
						$key = $recipe['id'];
						/* translators: %s: Truncated script source URL */
						$script_tag_notice = sprintf( __( 'Found &lt;script&gt; tag on page: "%s"', 'tuedion-cookie' ), substr( $src, 0, 60 ) . '...' );
						$services[ $key ]  = array(
							'id'         => $key,
							'name'       => $recipe['name'] ?? $key,
							'category'   => $recipe['category'] ?? 'marketing',
							'type'       => 'script',
							'source'     => $script_tag_notice,
							'sources'    => array( $script_tag_notice ),
							'auto_clear' => (array) ( $recipe['auto_clear'] ?? array() ),
							'is_managed' => true,
						);
					}
				}

				// Check inline code patterns.
				if ( ! empty( $inline_code ) ) {
					self::detect_inline_tracking_signatures( $inline_code, $services );
				}
			}
		}

		// 2. Check Iframe Tags
		if ( preg_match_all( '/<iframe\b([^>]*?)>/is', $html, $iframe_matches ) ) {
			foreach ( $iframe_matches[1] as $attr_str ) {
				if ( preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/i', $attr_str, $src_m ) ) {
					$src    = trim( $src_m[2] );
					$recipe = Recipe_Registry::find_recipe_for_iframe( $src );
					if ( null !== $recipe ) {
						$key = $recipe['id'];
						/* translators: %s: Truncated iframe source URL */
						$iframe_embed_notice = sprintf( __( 'Found &lt;iframe&gt; embed on page: "%s"', 'tuedion-cookie' ), substr( $src, 0, 60 ) . '...' );
						$services[ $key ]    = array(
							'id'         => $key,
							'name'       => $recipe['name'] ?? $key,
							'category'   => $recipe['category'] ?? 'marketing',
							'type'       => 'iframe',
							'source'     => $iframe_embed_notice,
							'sources'    => array( $iframe_embed_notice ),
							'auto_clear' => (array) ( $recipe['auto_clear'] ?? array() ),
							'is_managed' => true,
						);
					}
				}
			}
		}

		return array(
			'services' => $services,
			'cookies'  => $cookies,
		);
	}

	/**
	 * Detect inline script signatures for well-known trackers.
	 *
	 * @param string                              $inline_code Inline script code.
	 * @param array<string, array<string, mixed>> $services    By-reference accumulator.
	 */
	private static function detect_inline_tracking_signatures( string $inline_code, array &$services ): void {
		$signatures = array(
			'google-analytics'   => array(
				'pattern'  => '/(?:gtag\s*\(\s*[\'"]config[\'"]|ga\s*\(\s*[\'"]create[\'"])/i',
				'name'     => 'Google Analytics (gtag/inline)',
				'category' => 'analytics',
				'note'     => 'Inline gtag config call',
			),
			'google-tag-manager' => array(
				'pattern'  => '/(?:googletagmanager\.com\/gtm\.js|dataLayer\.push)/i',
				'name'     => 'Google Tag Manager',
				'category' => 'analytics',
				'note'     => 'Inline GTM container / dataLayer',
			),
			'facebook-pixel'     => array(
				'pattern'  => '/fbq\s*\(\s*[\'"]init[\'"]/i',
				'name'     => 'Meta Pixel',
				'category' => 'marketing',
				'note'     => 'Inline fbq init call',
			),
			'microsoft-clarity'  => array(
				'pattern'  => '/clarity\s*\(\s*[\'"]init[\'"]/i',
				'name'     => 'Microsoft Clarity',
				'category' => 'analytics',
				'note'     => 'Inline Clarity snippet',
			),
			'hotjar'             => array(
				'pattern'  => '/hjid\s*:\s*[0-9]+/i',
				'name'     => 'Hotjar',
				'category' => 'analytics',
				'note'     => 'Inline Hotjar snippet',
			),
			'tiktok-pixel'       => array(
				'pattern'  => '/ttq\.load\s*\(/i',
				'name'     => 'TikTok Pixel',
				'category' => 'marketing',
				'note'     => 'Inline TikTok Pixel loader',
			),
		);

		foreach ( $signatures as $key => $sig ) {
			if ( isset( $services[ $key ] ) ) {
				continue;
			}

			if ( preg_match( $sig['pattern'], $inline_code ) ) {
				$all_recipes = Recipe_Registry::get_all();
				$recipe      = $all_recipes[ $key ] ?? array();

				/* translators: %s: Inline tracking signature note */
				$source_desc = sprintf( __( 'Detected in inline page script: %s', 'tuedion-cookie' ), $sig['note'] );

				$services[ $key ] = array(
					'id'         => $key,
					'name'       => $sig['name'],
					'category'   => $sig['category'],
					'type'       => 'script',
					'source'     => $source_desc,
					'sources'    => array( $source_desc ),
					'auto_clear' => (array) ( $recipe['auto_clear'] ?? array() ),
					'is_managed' => true,
				);
			}
		}
	}

	/**
	 * Build detailed cookies list based on detected services, WordPress core, and HTTP headers.
	 *
	 * @param string[] $detected_service_ids IDs of the detected services.
	 * @param string[] $raw_http_cookies     Cookie names from the Set-Cookie response headers.
	 * @return list<array<string, mixed>>
	 */
	private static function build_cookies_catalog( array $detected_service_ids, array $raw_http_cookies ): array {
		$cookies = array();
		$seen    = array();

		// 1. Core Tuedion & WordPress Cookies (Always Present)
		$standard_cookies = array(
			array(
				'name'        => 'cc_cookie',
				'service'     => 'Tuedion Cookie',
				'category'    => 'necessary',
				'domain'      => sanitize_text_field( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
				'duration'    => '182 days',
				'description' => __( 'Stores visitor consent preferences and revision status.', 'tuedion-cookie' ),
				'source'      => 'system',
			),
		);

		if ( in_array( 'woocommerce', $detected_service_ids, true ) || class_exists( 'WooCommerce' ) ) {
			$standard_cookies[] = array(
				'name'        => 'woocommerce_items_in_cart',
				'service'     => 'WooCommerce',
				'category'    => 'necessary',
				'domain'      => sanitize_text_field( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
				'duration'    => 'Session',
				'description' => __( 'Helps WooCommerce determine when cart contents and session change.', 'tuedion-cookie' ),
				'source'      => 'system',
			);
			$standard_cookies[] = array(
				'name'        => 'wp_woocommerce_session_*',
				'service'     => 'WooCommerce',
				'category'    => 'necessary',
				'domain'      => sanitize_text_field( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ),
				'duration'    => '2 days',
				'description' => __( 'Contains a unique code for each customer to find cart data in the database.', 'tuedion-cookie' ),
				'source'      => 'system',
			);
		}

		foreach ( $standard_cookies as $sc ) {
			$cookies[]           = $sc;
			$seen[ $sc['name'] ] = true;
		}

		// Other cookies of this plugin. The public cookie table describes them.
		$seen[ (string) ( Repository::get_settings()['cookie']['name'] ?? '' ) ] = true;
		foreach ( array( 'youtube', 'vimeo', 'google-maps', ...array_keys( Iframe_Enforcer::get_other_embeds() ) ) as $embed_id ) {
			$seen[ 'im_' . $embed_id ] = true;
		}

		// 2. Cookies derived from Detected Services
		$service_cookie_map = array(
			'google-analytics'   => array(
				array(
					'name'     => '_ga',
					'duration' => '2 years',
					'desc'     => 'Used by Google Analytics to distinguish unique users.',
				),
				array(
					'name'     => '_gid',
					'duration' => '24 hours',
					'desc'     => 'Used by Google Analytics to distinguish users over a 24-hour window.',
				),
				array(
					'name'     => '_ga_*',
					'duration' => '2 years',
					'desc'     => 'Maintains session state for Google Analytics 4.',
				),
				array(
					'name'     => '_gat',
					'duration' => '1 minute',
					'desc'     => 'Used to throttle request rate to Google Analytics servers.',
				),
			),
			'google-tag-manager' => array(
				array(
					'name'     => '_gcl_au',
					'duration' => '90 days',
					'desc'     => 'Used by Google AdSense and Tag Manager for experiment conversion rates.',
				),
			),
			'facebook-pixel'     => array(
				array(
					'name'     => '_fbp',
					'duration' => '90 days',
					'desc'     => 'Stores and tracks visits across websites for Meta advertising.',
				),
				array(
					'name'     => '_fbc',
					'duration' => '90 days',
					'desc'     => 'Stores last click identifier for Meta conversion attribution.',
				),
			),
			'microsoft-clarity'  => array(
				array(
					'name'     => '_clck',
					'duration' => '1 year',
					'desc'     => 'Persists the Clarity user ID and settings unique to that website.',
				),
				array(
					'name'     => '_clsk',
					'duration' => '24 hours',
					'desc'     => 'Connects multiple page views by a user into a single Clarity session.',
				),
			),
			'hotjar'             => array(
				array(
					'name'     => '_hjSessionUser_*',
					'duration' => '1 year',
					'desc'     => 'Hotjar cookie that persists user journey and unique ID.',
				),
				array(
					'name'     => '_hjSession_*',
					'duration' => '30 minutes',
					'desc'     => 'Holds current session data for Hotjar heatmaps and recordings.',
				),
			),
			'tiktok-pixel'       => array(
				array(
					'name'     => '_ttp',
					'duration' => '13 months',
					'desc'     => 'Tracks performance of TikTok advertising campaigns and visitor events.',
				),
			),
			'youtube'            => array(
				array(
					'name'     => 'VISITOR_INFO1_LIVE',
					'duration' => '180 days',
					'desc'     => 'Estimates bandwidth on pages with embedded YouTube videos.',
				),
				array(
					'name'     => 'YSC',
					'duration' => 'Session',
					'desc'     => 'Registers a unique ID to keep statistics of what videos from YouTube the user has seen.',
				),
			),
		);

		$site_host   = sanitize_text_field( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$all_recipes = Recipe_Registry::get_all();

		foreach ( $detected_service_ids as $svc_id ) {
			if ( isset( $service_cookie_map[ $svc_id ] ) ) {
				$svc_info = $all_recipes[ $svc_id ] ?? array();
				$svc_name = $svc_info['name'] ?? $svc_id;
				$cat      = $svc_info['category'] ?? 'marketing';

				foreach ( $service_cookie_map[ $svc_id ] as $item ) {
					if ( isset( $seen[ $item['name'] ] ) ) {
						continue;
					}
					$seen[ $item['name'] ] = true;
					$cookies[]             = array(
						'name'        => $item['name'],
						'service'     => $svc_name,
						'category'    => $cat,
						'domain'      => '.' . $site_host,
						'duration'    => $item['duration'],
						'description' => $item['desc'],
						'source'      => 'service',
					);
				}
			}
		}

		// 3. Any extra cookies caught directly in HTTP response headers or client scan
		$blocked_cookie_prefixes = array(
			'wordpress_',
			'wordpress_logged_in_',
			'wordpress_sec_',
			'wp-settings-',
			'wp-settings-time-',
			'wordpress_test_cookie',
		);

		foreach ( $raw_http_cookies as $raw_name ) {
			$raw_clean = sanitize_text_field( trim( (string) $raw_name ) );
			if ( '' === $raw_clean ) {
				continue;
			}

			$is_blocked = false;
			foreach ( $blocked_cookie_prefixes as $prefix ) {
				if ( str_starts_with( $raw_clean, $prefix ) ) {
					$is_blocked = true;
					break;
				}
			}

			if ( $is_blocked || isset( $seen[ $raw_clean ] ) ) {
				continue;
			}

			$seen[ $raw_clean ] = true;

			// Query Open Cookie Database for rich metadata.
			$db_cookie = Cookie_Database::find( $raw_clean );
			if ( null !== $db_cookie ) {
				$cookies[] = array(
					'name'        => $raw_clean,
					'service'     => '' !== $db_cookie['provider'] ? $db_cookie['provider'] : __( 'Detected Cookie', 'tuedion-cookie' ),
					'category'    => $db_cookie['category'],
					'domain'      => '' !== $db_cookie['domain'] ? $db_cookie['domain'] : $site_host,
					'duration'    => '' !== $db_cookie['retention'] ? $db_cookie['retention'] : 'Session',
					'description' => '' !== $db_cookie['description'] ? $db_cookie['description'] : __( 'Identified in Open Cookie Database.', 'tuedion-cookie' ),
					'source'      => 'database',
				);
			} else {
				$cookies[] = array(
					'name'        => $raw_clean,
					'service'     => __( 'Detected Cookie', 'tuedion-cookie' ),
					// Nobody knows its purpose yet. Visitors see it after the administrator has added it to a service.
					'category'    => self::UNCLASSIFIED,
					'domain'      => $site_host,
					'duration'    => 'Session',
					'description' => __( 'Detected active on site during scanner audit.', 'tuedion-cookie' ),
					'source'      => self::UNCLASSIFIED,
				);
			}
		}

		return $cookies;
	}

	/**
	 * Synchronize all detected services into the active plugin configuration ($settings['services']).
	 *
	 * @return int|null Number of newly synchronized services, or null when the settings were not saved.
	 */
	public static function sync_detected_services_to_settings(): ?int {
		$results  = self::get_results();
		$detected = $results['detected_services'] ?? array();
		if ( empty( $detected ) ) {
			return 0;
		}

		$settings     = Repository::get_settings();
		$services     = $settings['services'] ?? array();
		$existing_ids = array_column( $services, 'id' );
		$added_count  = 0;

		foreach ( $detected as $svc_id => $svc_data ) {
			if ( in_array( $svc_id, $existing_ids, true ) ) {
				continue;
			}

			$clean_cookies = array();
			if ( ! empty( $svc_data['auto_clear'] ) ) {
				foreach ( (array) $svc_data['auto_clear'] as $pat ) {
					$clean_pat = Cookie_Rules::to_name( (string) $pat );
					if ( '' !== $clean_pat ) {
						$clean_cookies[] = $clean_pat;
					}
				}
			}

			$services[] = array(
				'id'       => $svc_id,
				'label'    => $svc_data['name'] ?? $svc_id,
				'category' => $svc_data['category'] ?? 'marketing',
				'cookies'  => $clean_cookies,
			);

			++$added_count;
		}

		if ( $added_count > 0 ) {
			$settings['services'] = $services;
			if ( ! Repository::update_settings( $settings ) ) {
				return null;
			}
		}

		return $added_count;
	}

	/**
	 * AJAX endpoint to trigger real-time scan with strict validation.
	 */
	public static function handle_ajax_scan(): void {
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_send_json_error( array( 'message' => __( 'Method not allowed.', 'tuedion-cookie' ) ), 405 );
		}

		check_ajax_referer( 'tuedion_scanner_action', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		// The payload is JSON: sanitize_scan_payload() decodes it and sanitizes every field.
		$payload = filter_var(
			isset( $_POST['payload'] ) && is_string( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '',
			FILTER_CALLBACK,
			array( 'options' => array( self::class, 'sanitize_scan_payload' ) )
		);
		if ( is_wp_error( $payload ) ) {
			wp_send_json_error( array( 'message' => $payload->get_error_message() ), (int) $payload->get_error_data() );
		}

		try {
			$results = self::process_client_scan( $payload );
			wp_send_json_success( $results );
		} catch ( \Throwable $e ) {
			// The details can hold file paths or SQL. They go only to the debug log.
			wp_trigger_error( __METHOD__, $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() );
			wp_send_json_error( array( 'message' => __( 'The scan results could not be processed. Turn on WP_DEBUG_LOG to see the details.', 'tuedion-cookie' ) ), 500 );
		}
	}

	/**
	 * Decode the scan data of the browser and sanitize every field with the function for its type.
	 * Unknown fields are dropped.
	 *
	 * @param string $json JSON text from the browser, without slashes.
	 * @return array{mode: string, started_at: string, duration: int, scanned_urls: list<string>, discovered_urls: list<string>, cookies: list<string>, storage: list<string>, script_urls: list<string>, inline_scripts: list<string>, iframes: list<string>, pixels: list<string>, network: list<string>, settings: array<string, bool|int|string>}|\WP_Error Clean data, or an error with the HTTP status as its data.
	 */
	private static function sanitize_scan_payload( string $json ): array|\WP_Error {
		// A very large payload would need too much memory.
		if ( strlen( $json ) > 200000 ) {
			return new \WP_Error( 'tdcc_payload_too_large', __( 'Payload size exceeds allowed limit.', 'tuedion-cookie' ), 413 );
		}

		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return new \WP_Error( 'tdcc_payload_invalid', __( 'Invalid JSON payload received from client scanner.', 'tuedion-cookie' ), 400 );
		}

		$mode          = is_string( $data['mode'] ?? null ) ? sanitize_key( $data['mode'] ) : '';
		$started_at    = is_string( $data['started_at'] ?? null ) ? sanitize_text_field( $data['started_at'] ) : '';
		$scanned_urls  = self::clean_page_urls( (array) ( $data['scanned_urls'] ?? array() ) );
		$scanned_urls  = $scanned_urls ? $scanned_urls : array( home_url( '/' ) );
		$planned_urls  = self::clean_page_urls( (array) ( $data['discovered_urls'] ?? array() ) );
		$cookies       = array();
		$scripts       = array();
		$inline        = array();
		$scan_settings = array();

		// Names only, also when the browser sends "name=value" or an object.
		foreach ( (array) ( $data['cookies'] ?? array() ) as $item ) {
			$name = is_array( $item ) ? ( $item['name'] ?? '' ) : $item;
			if ( is_string( $name ) ) {
				$cookies[] = sanitize_text_field( explode( '=', $name )[0] );
			}
		}

		foreach ( (array) ( $data['scripts'] ?? array() ) as $item ) {
			$value = is_array( $item ) ? ( $item['value'] ?? '' ) : $item;
			if ( ! is_string( $value ) ) {
				continue;
			}
			if ( is_array( $item ) ? 'src' === ( $item['type'] ?? '' ) : str_starts_with( $value, 'http' ) ) {
				$scripts[] = esc_url_raw( $value );
			} else {
				$inline[] = substr( sanitize_text_field( $value ), 0, 300 );
			}
		}

		foreach ( (array) ( $data['settings'] ?? array() ) as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$scan_settings[ $key ] = $value;
			} elseif ( is_numeric( $value ) ) {
				$scan_settings[ $key ] = (int) $value;
			} elseif ( is_string( $value ) ) {
				$scan_settings[ $key ] = sanitize_text_field( $value );
			}
		}

		return array(
			'mode'            => '' !== $mode ? $mode : Scan_Model::MODE_QUICK,
			'started_at'      => '' !== $started_at ? $started_at : current_time( 'mysql' ),
			'duration'        => max( 1, is_numeric( $data['duration'] ?? null ) ? (int) $data['duration'] : 1 ),
			'scanned_urls'    => $scanned_urls,
			'discovered_urls' => $planned_urls ? $planned_urls : $scanned_urls,
			'cookies'         => array_values( array_unique( array_filter( $cookies, 'strlen' ) ) ),
			'storage'         => self::sanitize_string_list( $data['storage'] ?? array(), static fn( string $key ): string => sanitize_text_field( substr( $key, 0, 80 ) ) ),
			'script_urls'     => array_values( array_filter( $scripts, 'strlen' ) ),
			'inline_scripts'  => array_values( array_filter( $inline, 'strlen' ) ),
			'iframes'         => self::sanitize_string_list( $data['iframes'] ?? array(), 'esc_url_raw' ),
			'pixels'          => self::sanitize_string_list( $data['pixels'] ?? array(), 'esc_url_raw' ),
			'network'         => self::sanitize_string_list( $data['network'] ?? array(), 'esc_url_raw' ),
			'settings'        => $scan_settings,
		);
	}

	/**
	 * Sanitize a list of texts. Other types and empty results are dropped.
	 *
	 * @param mixed                    $items    List from the browser.
	 * @param callable(string): string $sanitize Sanitize function for one text.
	 * @return list<string>
	 */
	private static function sanitize_string_list( mixed $items, callable $sanitize ): array {
		$clean = array();
		foreach ( (array) $items as $item ) {
			$value = is_string( $item ) ? $sanitize( $item ) : '';
			if ( '' !== $value ) {
				$clean[] = $value;
			}
		}
		return $clean;
	}

	/**
	 * Turn the scan data of the browser into scan results and store them.
	 *
	 * @param array<string, mixed> $payload Result of sanitize_scan_payload().
	 * @return array<string, mixed>
	 */
	private static function process_client_scan( array $payload ): array {
		$scanned_urls      = $payload['scanned_urls'];
		$raw_cookies_list  = array();
		$unknown_resources = array();

		/**
		 * Detection results by service ID.
		 *
		 * @var array<string, Detection_Result> $accumulator
		 */
		$accumulator = array();

		// 1. Scan Enqueued Scripts & Styles (Server Side fallback)
		$enqueued_detections = self::scan_enqueued_assets();
		foreach ( $enqueued_detections as $key => $data ) {
			$service = Service_Registry::get( $key );
			$res     = new Detection_Result(
				id: $key,
				name: $data['name'] ?? $key,
				category: $data['category'] ?? 'marketing',
				provider: $service ? $service->provider : '',
				type: $data['type'] ?? 'script',
				auto_clear: (array) ( $data['auto_clear'] ?? array() ),
				is_managed: (bool) ( $data['is_managed'] ?? true )
			);
			$res->add_evidence(
				new Evidence(
					'wp_handle',
					$key,
					25,
					(string) ( $data['source'] ?? $key )
				)
			);
			$accumulator[ $key ] = $res;
		}

		// 2. Scan Active WordPress Plugins (Server Side)
		$plugin_detections = self::scan_active_plugins();
		foreach ( $plugin_detections as $key => $data ) {
			if ( ! isset( $accumulator[ $key ] ) ) {
				$service             = Service_Registry::get( $key );
				$accumulator[ $key ] = new Detection_Result(
					id: $key,
					name: $data['name'] ?? $key,
					category: $data['category'] ?? 'marketing',
					provider: $service ? $service->provider : '',
					type: $data['type'] ?? 'plugin',
					auto_clear: (array) ( $data['auto_clear'] ?? array() ),
					is_managed: true
				);
			}
			$accumulator[ $key ]->add_evidence(
				new Evidence(
					'plugin',
					$key,
					50,
					(string) ( $data['source'] ?? $key )
				)
			);
		}

		// 3. Cookies of the browser, without the cookies of WordPress itself.
		foreach ( $payload['cookies'] as $cookie_name ) {
			if ( ! Audit_Request::is_private_cookie( $cookie_name ) ) {
				$raw_cookies_list[] = $cookie_name;
			}
		}

		// 4. Match Client Scripts against Service Registry
		$site_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		foreach ( $payload['script_urls'] as $clean_url ) {
			$match = Service_Matcher::match_script( '', $clean_url );
			if ( null !== $match ) {
				$svc = $match['service'];
				$key = $svc->id;
				if ( ! isset( $accumulator[ $key ] ) ) {
					$accumulator[ $key ] = new Detection_Result(
						id: $key,
						name: $svc->name,
						category: Recipe_Registry::resolve_service_category( $key, $svc->category ),
						provider: $svc->provider,
						type: 'script',
						auto_clear: $svc->auto_clear,
						is_managed: true
					);
				}
				$accumulator[ $key ]->add_evidence(
					new Evidence(
						$match['evidence_type'],
						$match['matched_value'],
						$match['weight'],
						'Client Scan (JS): ' . substr( $clean_url, 0, 60 )
					)
				);
			} else {
				$script_host = strtolower( (string) wp_parse_url( $clean_url, PHP_URL_HOST ) );
				if ( '' !== $script_host && $script_host !== $site_host && ! str_ends_with( $script_host, '.' . $site_host ) ) {
					$unknown_resources[] = array(
						'type'   => 'script',
						'url'    => $clean_url,
						'domain' => $script_host,
					);
				}
			}
		}
		foreach ( $payload['inline_scripts'] as $snippet ) {
			$match = Service_Matcher::match_inline( $snippet );
			if ( null !== $match ) {
				$svc = $match['service'];
				$key = $svc->id;
				if ( ! isset( $accumulator[ $key ] ) ) {
					$accumulator[ $key ] = new Detection_Result(
						id: $key,
						name: $svc->name,
						category: Recipe_Registry::resolve_service_category( $key, $svc->category ),
						provider: $svc->provider,
						type: 'script',
						auto_clear: $svc->auto_clear,
						is_managed: true
					);
				}
				$accumulator[ $key ]->add_evidence(
					new Evidence(
						'inline_signature',
						$match['matched_value'],
						$match['weight'],
						/* translators: %s: Matched tracking signature */
						sprintf( __( 'Detected inline tracking snippet: %s', 'tuedion-cookie' ), $match['matched_value'] )
					)
				);
			}
		}

		// 5. Match Client Iframes against Service Registry
		foreach ( $payload['iframes'] as $iframe_src ) {
			$match = Service_Matcher::match_iframe( $iframe_src );
			if ( null !== $match ) {
				$svc = $match['service'];
				$key = $svc->id;
				if ( ! isset( $accumulator[ $key ] ) ) {
					$accumulator[ $key ] = new Detection_Result(
						id: $key,
						name: $svc->name,
						category: Recipe_Registry::resolve_service_category( $key, $svc->category ),
						provider: $svc->provider,
						type: 'iframe',
						auto_clear: $svc->auto_clear,
						is_managed: true
					);
				}
				$accumulator[ $key ]->add_evidence(
					new Evidence(
						$match['evidence_type'],
						$match['matched_value'],
						$match['weight'],
						'Client Scan (Iframe): ' . substr( $iframe_src, 0, 60 )
					)
				);
			} else {
				$iframe_host = strtolower( (string) wp_parse_url( $iframe_src, PHP_URL_HOST ) );
				if ( '' !== $iframe_host && $iframe_host !== $site_host && ! str_ends_with( $iframe_host, '.' . $site_host ) ) {
					$unknown_resources[] = array(
						'type'   => 'iframe',
						'url'    => $iframe_src,
						'domain' => $iframe_host,
					);
				}
			}
		}

		// 6. Process Client-Side Pixels and Dynamic Network Requests
		$request_lists = array(
			Unknown_Resource_Detector::TYPE_PIXEL   => $payload['pixels'],
			Unknown_Resource_Detector::TYPE_NETWORK => $payload['network'],
		);
		foreach ( $request_lists as $request_type => $request_urls ) {
			foreach ( $request_urls as $request_url ) {
				$request_host = strtolower( (string) wp_parse_url( $request_url, PHP_URL_HOST ) );
				if ( '' !== $request_host && $request_host !== $site_host && ! str_ends_with( $request_host, '.' . $site_host ) ) {
					$unknown_resources[] = array(
						'type'   => $request_type,
						'url'    => $request_url,
						'domain' => $request_host,
					);
				}
			}
		}

		// 7. Process Client-Side Storage Keys
		foreach ( $payload['storage'] as $clean_key ) {
			// Check matching service for storage key.
			if ( str_starts_with( $clean_key, '_ga' ) || str_starts_with( $clean_key, 'google_' ) ) {
				if ( isset( $accumulator['google-analytics'] ) ) {
					$accumulator['google-analytics']->add_evidence( new Evidence( 'storage', $clean_key, 20, "Storage key: $clean_key" ) );
				}
			} elseif ( str_starts_with( $clean_key, '_cl' ) || str_starts_with( $clean_key, 'clarity' ) ) {
				if ( isset( $accumulator['microsoft-clarity'] ) ) {
					$accumulator['microsoft-clarity']->add_evidence( new Evidence( 'storage', $clean_key, 20, "Storage key: $clean_key" ) );
				}
			} elseif ( str_starts_with( $clean_key, '_hj' ) ) {
				if ( isset( $accumulator['hotjar'] ) ) {
					$accumulator['hotjar']->add_evidence( new Evidence( 'storage', $clean_key, 20, "Storage key: $clean_key" ) );
				}
			}
		}

		// 8. Link Detected Cookies as Evidence to Corresponding Services
		foreach ( $raw_cookies_list as $cookie_name ) {
			$db_cookie = Cookie_Database::find( $cookie_name );
			if ( null !== $db_cookie ) {
				$provider = $db_cookie['provider'];
				foreach ( $accumulator as $svc_id => $res ) {
					if ( str_contains( strtolower( $res->name ), strtolower( $provider ) )
						|| str_contains( strtolower( $provider ), strtolower( $svc_id ) ) ) {
						$res->add_evidence( new Evidence( 'cookie', $cookie_name, 50, "Associated cookie: $cookie_name" ) );
					}
				}
			}
		}

		// Convert Accumulator to array format.
		$detected_services = array();
		foreach ( $accumulator as $key => $res ) {
			$detected_services[ $key ] = $res->to_array();
		}

		// 9. Record Unknown Resources into Detector
		$detector = new Unknown_Resource_Detector();
		foreach ( $unknown_resources as $u_res ) {
			$detector->inspect_and_record(
				(string) ( $u_res['type'] ?? Unknown_Resource_Detector::TYPE_SCRIPT ),
				(string) ( $u_res['url'] ?? $u_res['identifier'] ?? '' ),
				(string) ( $scanned_urls[0] ?? home_url( '/' ) ),
				(string) ( $u_res['domain'] ?? '' )
			);
		}
		foreach ( self::build_cookies_catalog( array_keys( $detected_services ), $raw_cookies_list ) as $found_cookie ) {
			if ( self::UNCLASSIFIED === $found_cookie['source'] ) {
				$detector->inspect_and_record(
					Unknown_Resource_Detector::TYPE_COOKIE,
					(string) $found_cookie['name'],
					(string) ( $scanned_urls[0] ?? home_url( '/' ) )
				);
			}
		}

		// 10. Apply Manual Administrator Overrides
		$all_unknowns      = $detector->get_all();
		$override_result   = Scan_Repository::apply_manual_overrides( $detected_services, $all_unknowns );
		$detected_services = $override_result['services'];
		$all_unknowns      = $override_result['unknowns'];

		// 11. Enrich Detected Cookies Catalog
		$detected_cookies = self::build_cookies_catalog( array_keys( $detected_services ), $raw_cookies_list );

		// 12. Diff Engine Calculation against baseline
		$previous_scan     = Scan_Repository::get_latest_scan();
		$previous_findings = $previous_scan ? $previous_scan->to_array() : null;
		$current_findings  = array(
			'detected_services' => $detected_services,
			'detected_cookies'  => $detected_cookies,
			'unknown_resources' => $all_unknowns,
		);
		$diff              = Diff_Engine::compute( $current_findings, $previous_findings );

		// 13. Build Stats & Summary
		$all_services          = Service_Registry::get_all();
		$total_catalogue_count = count( $all_services );
		$detected_count        = count( $detected_services );

		$scan_id = Scan_Model::generate_id();
		$mode    = $payload['mode'];

		$results = array(
			'scan_id'           => $scan_id,
			'mode'              => $mode,
			'timestamp'         => time(),
			'last_scan_date'    => current_time( 'mysql' ),
			'scanned_urls'      => $scanned_urls,
			'detected_services' => $detected_services,
			'detected_cookies'  => $detected_cookies,
			'unknown_resources' => $all_unknowns,
			'diff'              => $diff,
			'database_meta'     => Cookie_Database::get_metadata(),
			'stats'             => array(
				'detected_services_count' => $detected_count,
				'detected_cookies_count'  => count( $detected_cookies ),
				'unknown_count'           => count( $all_unknowns ),
				'catalogue_total_count'   => $total_catalogue_count,
				'coverage_percent'        => $total_catalogue_count > 0 ? (int) round( ( $detected_count / $total_catalogue_count ) * 100 ) : 0,
			),
		);

		// Persist to Scan_Repository and update backward-compatible option.
		$scan_model = new Scan_Model(
			id: $scan_id,
			mode: $mode,
			status: Scan_Model::STATUS_COMPLETED,
			started_at: $payload['started_at'],
			completed_at: current_time( 'mysql' ),
			duration_seconds: $payload['duration'],
			discovered_urls: $payload['discovered_urls'],
			scanned_urls: $scanned_urls,
			detected_services: $detected_services,
			detected_cookies: $detected_cookies,
			unknown_resources: $all_unknowns,
			diff: $diff,
			settings: $payload['settings']
		);
		Scan_Repository::save_scan( $scan_model );

		// Acknowledge structural changes since site was successfully audited.
		( new Change_Watcher() )->mark_scanned();

		update_option( self::OPTION_KEY, $results, false );
		Compiler::clear_cache();

		return $results;
	}

	/**
	 * Clean a list of page addresses from the browser: http and https only, without the audit signature.
	 *
	 * @param array<int|string, mixed> $urls Addresses from the browser.
	 * @return list<string>
	 */
	private static function clean_page_urls( array $urls ): array {
		$clean_urls = array();
		foreach ( $urls as $url ) {
			$clean = is_string( $url ) ? esc_url_raw( Audit_Request::remove_from_url( trim( $url ) ), array( 'http', 'https' ) ) : '';
			if ( '' !== $clean ) {
				$clean_urls[ $clean ] = true;
			}
		}
		return array_map( 'strval', array_keys( $clean_urls ) );
	}

	/**
	 * AJAX endpoint to plan and resolve candidate URLs based on selected scan mode & options.
	 */
	public static function handle_ajax_plan_urls(): void {
		check_ajax_referer( 'tuedion_scanner_action', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		$mode        = sanitize_key( wp_unslash( (string) ( $_POST['mode'] ?? Scan_Model::MODE_QUICK ) ) );
		$targets     = array();
		$audit_param = Audit_Request::get_query_param();

		try {
			if ( Scan_Model::MODE_SMART === $mode ) {
				$discovery  = new Url_Discovery();
				$discovered = $discovery->discover(
					array(
						'include_sitemap'  => ! empty( $_POST['include_sitemap'] ),
						'include_menus'    => ! empty( $_POST['include_menus'] ),
						'include_critical' => ! empty( $_POST['include_critical'] ),
					)
				);

				$planner           = new Crawl_Planner();
				$max_urls          = isset( $_POST['max_urls'] ) ? absint( wp_unslash( $_POST['max_urls'] ) ) : 30;
				$max_urls          = max( 3, min( 100, $max_urls ) );
				$raw_exclude_rules = isset( $_POST['exclude_rules'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['exclude_rules'] ) ) : '';
				$exclude_rules     = '' !== $raw_exclude_rules
					? array_filter( array_map( 'trim', explode( "\n", $raw_exclude_rules ) ) )
					: array();
				$raw_include_rules = isset( $_POST['include_rules'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['include_rules'] ) ) : '';
				$include_rules     = '' !== $raw_include_rules
					? array_filter( array_map( 'trim', explode( "\n", $raw_include_rules ) ) )
					: array();

				$planned_urls = $planner->plan_queue(
					$discovered['all'],
					array(
						'max_urls'         => $max_urls,
						'exclude_patterns' => $exclude_rules,
						'include_patterns' => $include_rules,
					)
				);

				foreach ( $planned_urls as $idx => $u ) {
					$sep       = str_contains( $u, '?' ) ? '&' : '?';
					$url_path  = wp_parse_url( $u, PHP_URL_PATH );
					$targets[] = array(
						'key'   => 'smart_' . $idx,
						'label' => $url_path ? $url_path : '/',
						'url'   => $u . $sep . $audit_param,
					);
				}
			} elseif ( Scan_Model::MODE_FULL === $mode ) {
				// Full Website Scan runtime discovery.
				$discovery    = new Url_Discovery();
				$discovered   = $discovery->discover();
				$planner      = new Crawl_Planner();
				$planned_urls = $planner->plan_queue(
					$discovered['all'],
					array(
						'max_urls' => 50,
					)
				);

				foreach ( $planned_urls as $idx => $u ) {
					$sep       = str_contains( $u, '?' ) ? '&' : '?';
					$url_path  = wp_parse_url( $u, PHP_URL_PATH );
					$targets[] = array(
						'key'   => 'full_' . $idx,
						'label' => $url_path ? $url_path : '/',
						'url'   => $u . $sep . $audit_param,
					);
				}
			} else {
				// Quick Scan using Content_Sampler.
				$post_types  = isset( $_POST['targets'] ) && is_array( $_POST['targets'] )
					? array_map( 'sanitize_key', wp_unslash( $_POST['targets'] ) )
					: array( 'home', 'page', 'post' );
				$strategy    = sanitize_key( wp_unslash( (string) ( $_POST['strategy'] ?? Content_Sampler::STRATEGY_REPRESENTATIVE ) ) );
				$sample_size = isset( $_POST['sample_size'] ) ? absint( wp_unslash( $_POST['sample_size'] ) ) : 1;
				$sample_size = max( 1, min( 5, $sample_size ) );
				$limit       = max( 1, $sample_size * max( 1, count( $post_types ) ) + 1 );

				$sampled = Content_Sampler::sample(
					$post_types,
					$strategy,
					$limit,
					$audit_param
				);

				foreach ( $sampled as $s_item ) {
					$u = (string) ( $s_item['url'] ?? '' );
					// A filter can change the list: open only pages of this site.
					if ( ! Site_Request::is_own_url( $u ) ) {
						continue;
					}
					$u         = Audit_Request::remove_from_url( $u );
					$sep       = str_contains( $u, '?' ) ? '&' : '?';
					$targets[] = array(
						'key'   => (string) ( $s_item['key'] ?? 'page' ),
						'label' => (string) ( $s_item['label'] ?? __( 'Page', 'tuedion-cookie' ) ),
						'url'   => $u . $sep . $audit_param,
					);
				}
			}
		// phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- Keep the targets planned before the error; the front page fallback below runs when none were planned.
		} catch ( \Throwable $e ) {
			// Planning error caught; fall back cleanly.
		}

		// Fallback to front page if no target resolved.
		if ( empty( $targets ) ) {
			$targets[] = array(
				'key'   => 'home',
				'label' => __( 'Front Page', 'tuedion-cookie' ),
				'url'   => home_url( '/?' . $audit_param ),
			);
		}

		wp_send_json_success(
			array(
				'mode'    => $mode,
				'targets' => $targets,
				'total'   => count( $targets ),
			)
		);
	}

	/**
	 * AJAX endpoint to ignore, categorize, or delete an unknown resource finding.
	 */
	public static function handle_ajax_manage_unknown_resource(): void {
		check_ajax_referer( 'tuedion_scanner_action', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		$sub_action  = sanitize_key( wp_unslash( (string) ( $_POST['sub_action'] ?? '' ) ) );
		$resource_id = sanitize_key( wp_unslash( (string) ( $_POST['resource_id'] ?? '' ) ) );
		$detector    = new Unknown_Resource_Detector();

		if ( 'ignore' === $sub_action ) {
			$detector->update_status( $resource_id, Unknown_Resource_Detector::STATUS_IGNORED );
			Scan_Repository::set_manual_override( $resource_id, array( 'action' => 'ignore' ) );
			wp_send_json_success( array( 'message' => __( 'Resource marked as ignored.', 'tuedion-cookie' ) ) );
		}

		if ( 'unignore' === $sub_action ) {
			$detector->update_status( $resource_id, Unknown_Resource_Detector::STATUS_PENDING );
			Scan_Repository::remove_manual_override( $resource_id );
			wp_send_json_success( array( 'message' => __( 'Resource restored to pending.', 'tuedion-cookie' ) ) );
		}

		if ( 'delete' === $sub_action ) {
			$detector->delete( $resource_id );
			Scan_Repository::remove_manual_override( $resource_id );
			wp_send_json_success( array( 'message' => __( 'Resource deleted.', 'tuedion-cookie' ) ) );
		}

		if ( 'clear_all' === $sub_action ) {
			$detector->clear_all();
			wp_send_json_success( array( 'message' => __( 'Unknown resources cleared.', 'tuedion-cookie' ) ) );
		}

		if ( 'categorize' === $sub_action ) {
			$name = isset( $_POST['service_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['service_name'] ) ) : '';
			$cat  = isset( $_POST['service_category'] ) ? sanitize_key( wp_unslash( (string) $_POST['service_category'] ) ) : 'marketing';

			if ( '' === $name ) {
				wp_send_json_error( array( 'message' => __( 'Service name cannot be empty.', 'tuedion-cookie' ) ) );
			}

			if ( ! Repository::lock_settings() ) {
				wp_send_json_error( array( 'message' => Repository::get_lock_message() ) );
			}
			$settings          = Repository::get_settings();
			$existing_services = $settings['services'] ?? array();
			$slug              = sanitize_title( $name );
			$resource          = $detector->find( $resource_id );
			$is_cookie         = null !== $resource && Unknown_Resource_Detector::TYPE_COOKIE === $resource['type'];
			$cookies           = $is_cookie ? array( (string) $resource['identifier'] ) : array();
			// The plugin blocks the scripts and iframes from this domain from now on.
			$domains = null !== $resource && ! $is_cookie ? Validator::sanitize_domains( array( $resource['domain'] ) ) : array();
			if ( $domains && isset( Service_Registry::get_catalogue()[ $slug ] ) ) {
				// A built-in service keeps its own domains.
				$slug .= '-custom';
			}

			// Several unknown cookies can belong to one service.
			$index = array_search( $slug, array_map( static fn( $service ) => $service['id'] ?? null, $existing_services ), true );
			if ( false === $index ) {
				$existing_services[] = array(
					'id'          => $slug,
					'label'       => $name,
					'category'    => $cat,
					'cookies'     => $cookies,
					'domains'     => $domains,
					/* translators: %s: Service domain name */
					'description' => sprintf( __( 'Custom service for %s', 'tuedion-cookie' ), $resource['domain'] ?? '' ),
				);
			} else {
				$existing_services[ $index ]['domains'] = array_merge( (array) ( $existing_services[ $index ]['domains'] ?? array() ), $domains );
				$existing_services[ $index ]['cookies'] = array_values( array_unique( array_merge( (array) ( $existing_services[ $index ]['cookies'] ?? array() ), $cookies ) ) );
			}

			$settings['services'] = $existing_services;
			$errors               = Repository::save_settings( $settings );
			if ( $errors ) {
				wp_send_json_error( array( 'message' => implode( ' ', $errors ) ) );
			}

			$detector->update_status(
				$resource_id,
				Unknown_Resource_Detector::STATUS_CLASSIFIED,
				array(
					'assigned_service' => $slug,
				)
			);
			Scan_Repository::set_manual_override(
				$resource_id,
				array(
					'action'   => 'categorized',
					'category' => $cat,
					'name'     => $name,
				)
			);

			wp_send_json_success(
				array(
					/* translators: %s: Service name */
					'message' => sprintf( __( 'Service "%s" created and added to preferences.', 'tuedion-cookie' ), $name ),
					'service' => $existing_services[ false === $index ? array_key_last( $existing_services ) : $index ],
				)
			);
		}

		wp_send_json_error( array( 'message' => __( 'Invalid action specified.', 'tuedion-cookie' ) ) );
	}

	/**
	 * AJAX endpoint to retrieve historical scan records and diff metrics.
	 */
	public static function handle_ajax_get_scan_history(): void {
		check_ajax_referer( 'tuedion_scanner_action', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		$history = Scan_Repository::get_history( 10 );
		$latest  = Scan_Repository::get_latest_scan();

		wp_send_json_success(
			array(
				'history' => $history,
				'latest'  => $latest ? $latest->to_array() : null,
			)
		);
	}

	/**
	 * AJAX endpoint to completely clear and reset all scanner findings, discovered cookies, and history.
	 */
	public static function handle_ajax_reset_scan(): void {
		check_ajax_referer( 'tuedion_scanner_action', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		if ( ! Repository::lock_settings() ) {
			wp_send_json_error( array( 'message' => Repository::get_lock_message() ) );
		}

		// 1. Clear core scanner results and database options
		delete_option( self::OPTION_KEY );
		delete_option( self::KNOWN_COOKIES_OPTION );
		Scan_Repository::clear_history();
		delete_option( Scan_Repository::OPTION_OVERRIDES );
		( new Unknown_Resource_Detector() )->clear_all();
		( new Change_Watcher() )->mark_scanned();

		// 2. Clean static cookieTable dumps from custom translations
		\Tuedion\CookieConsent\I18n\Translation_Manager::purge_custom_cookie_tables();

		// 3. Clean configured services and categories of any stray admin/auth cookies
		$settings          = Repository::get_settings();
		$settings_modified = false;

		if ( ! empty( $settings['services'] ) && is_array( $settings['services'] ) ) {
			$updated_services = array();
			foreach ( $settings['services'] as $svc ) {
				if ( ! is_array( $svc ) ) {
					continue;
				}
				$s_id = strtolower( (string) ( $svc['id'] ?? '' ) );
				// If service is itself an auth cookie or WP core service, omit it.
				// phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- Lowercase cookie name prefixes set by WordPress core, not prose.
				if ( str_starts_with( $s_id, 'wordpress_' ) || str_starts_with( $s_id, 'wp-settings-' ) || 'wordpress' === $s_id ) {
					$settings_modified = true;
					continue;
				}
				// Strip auth cookies from cookies list.
				if ( ! empty( $svc['cookies'] ) && is_array( $svc['cookies'] ) ) {
					$orig_cookie_count = count( $svc['cookies'] );
					$svc['cookies']    = array_values(
						array_filter(
							$svc['cookies'],
							static function ( $c ): bool {
								$c_str = strtolower( (string) $c );
								return ! str_starts_with( $c_str, 'wordpress_' ) && ! str_starts_with( $c_str, 'wp-settings-' );
							}
						)
					);
					if ( count( $svc['cookies'] ) !== $orig_cookie_count ) {
						$settings_modified = true;
					}
				}
				$updated_services[] = $svc;
			}
			$settings['services'] = $updated_services;
		}

		if ( ! empty( $settings['categories'] ) && is_array( $settings['categories'] ) ) {
			foreach ( $settings['categories'] as &$cat ) {
				if ( ! is_array( $cat ) ) {
					continue;
				}
				if ( ! empty( $cat['autoClear'] ) && is_array( $cat['autoClear'] ) ) {
					$orig_count       = count( $cat['autoClear'] );
					$cat['autoClear'] = array_values(
						array_filter(
							$cat['autoClear'],
							static function ( $c ): bool {
								$name = strtolower( is_array( $c ) ? ( $c['name'] ?? '' ) : (string) $c );
								return ! str_starts_with( $name, 'wordpress_' ) && ! str_starts_with( $name, 'wp-settings-' );
							}
						)
					);
					if ( count( $cat['autoClear'] ) !== $orig_count ) {
						$settings_modified = true;
					}
				}
			}
			unset( $cat );
		}

		if ( $settings_modified ) {
			$errors = Repository::save_settings( $settings );
			if ( $errors ) {
				wp_send_json_error( array( 'message' => implode( ' ', $errors ) ) );
			}
		}

		// 4. Re-initialize empty clean baseline for scanner results
		$clean_results = array(
			'timestamp'         => time(),
			'last_scan_date'    => '',
			'scanned_urls'      => array(),
			'detected_services' => array(),
			'detected_cookies'  => array(),
			'unknown_resources' => array(),
			'diff'              => array(
				'has_changes'      => false,
				'new_services'     => array(),
				'removed_services' => array(),
				'new_cookies'      => array(),
				'removed_cookies'  => array(),
				'new_unknowns'     => array(),
				'summary'          => __( 'All scan findings cleared.', 'tuedion-cookie' ),
			),
			'database_meta'     => Cookie_Database::get_metadata(),
			'stats'             => array(
				'detected_services_count' => 0,
				'detected_cookies_count'  => 0,
				'unknown_count'           => 0,
				'catalogue_total_count'   => count( Service_Registry::get_all() ),
				'coverage_percent'        => 0,
			),
		);
		update_option( self::OPTION_KEY, $clean_results, false );

		// 5. Invalidate all runtime compiler caches across languages and external caching plugins
		Compiler::clear_cache();
		\Tuedion\CookieConsent\Integrations\Cache_Compatibility::purge_all_caches();

		wp_send_json_success(
			array(
				'message' => __( 'All scan results, discovered cookies, and history have been cleared successfully.', 'tuedion-cookie' ),
			)
		);
	}

	/**
	 * AJAX endpoint to 1-click sync detected services to configuration.
	 */
	public static function handle_ajax_sync(): void {
		check_ajax_referer( 'tuedion_cookie_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		// Serialize settings writes: a second request at the same time must not remove this change.
		if ( ! Repository::lock_settings() ) {
			wp_send_json_error( array( 'message' => Repository::get_lock_message() ) );
		}

		$synced_count = self::sync_detected_services_to_settings();
		if ( null === $synced_count ) {
			wp_send_json_error( array( 'message' => __( 'The settings were not saved. Reload the page and try again.', 'tuedion-cookie' ) ) );
		}
		/* translators: %d: Number of synchronized services */
		$sync_message = sprintf( __( '%d services synchronized to cookie preferences.', 'tuedion-cookie' ), $synced_count );
		wp_send_json_success(
			array(
				'synced'  => $synced_count,
				'message' => $sync_message,
			)
		);
	}

	/**
	 * Register the monthly interval for WP-Cron. WordPress has no such interval of its own.
	 *
	 * @param array<string, array{interval: int, display: string}> $schedules Cron schedules.
	 * @return array<string, array{interval: int, display: string}>
	 */
	public static function register_cron_intervals( array $schedules ): array {
		$schedules['tdcc_monthly'] = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => __( 'Once Monthly', 'tuedion-cookie' ),
		);
		return $schedules;
	}

	/**
	 * Synchronize WP-Cron hook state with saved settings.
	 *
	 * @param array<string, mixed>|null $settings Optional. Settings to read. Default null, which reads the saved settings.
	 */
	public static function sync_cron_from_settings( ?array $settings = null ): void {
		if ( null === $settings ) {
			$settings = Repository::get_settings();
		}
		$scanner  = (array) ( $settings['scanner'] ?? array() );
		$enabled  = ! empty( $scanner['cron_enabled'] );
		$schedule = (string) ( $scanner['schedule'] ?? 'weekly' );
		if ( 'monthly' === $schedule ) {
			$schedule = 'tdcc_monthly';
		}

		if ( ! $enabled ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}

		$next             = wp_next_scheduled( self::CRON_HOOK );
		$current_schedule = wp_get_schedule( self::CRON_HOOK );

		if ( ! $next || $current_schedule !== $schedule ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			wp_schedule_event( time() + HOUR_IN_SECONDS, $schedule, self::CRON_HOOK );
		}
	}

	/**
	 * Scheduled cron runner: execute site crawl and send email alert on newly detected cookies.
	 */
	public static function run_scheduled_scan(): void {
		$settings       = Repository::get_settings();
		$scanner_config = (array) ( $settings['scanner'] ?? array() );
		if ( empty( $scanner_config['cron_enabled'] ) ) {
			return;
		}

		$scan_targets = (array) ( $scanner_config['scan_targets'] ?? array( 'home', 'page', 'post' ) );

		// Run full site scan on configured targets.
		$scan_results     = self::scan( true, $scan_targets );
		$detected_cookies = (array) ( $scan_results['detected_cookies'] ?? array() );

		// Load previously known cookies.
		$known_cookies = (array) get_option( self::KNOWN_COOKIES_OPTION, array() );
		$new_cookies   = array();

		foreach ( $detected_cookies as $c ) {
			if ( ! is_array( $c ) ) {
				continue;
			}
			$c_name = (string) ( $c['name'] ?? '' );
			if ( '' === $c_name ) {
				continue;
			}
			if ( ! in_array( $c_name, $known_cookies, true ) ) {
				$new_cookies[]   = $c;
				$known_cookies[] = $c_name;
			}
		}

		// Persist updated known cookies.
		update_option( self::KNOWN_COOKIES_OPTION, array_values( array_unique( $known_cookies ) ), false );

		// If newly discovered cookies detected, dispatch email alert.
		if ( ! empty( $new_cookies ) ) {
			self::send_new_cookie_alert_email( $new_cookies, $settings );
		}
	}

	/**
	 * Send email alert to admin when unclassified/new cookies are discovered by the scheduled scan.
	 *
	 * @param list<array<string, mixed>> $new_cookies New cookies found by the scan.
	 * @param array<string, mixed>       $settings    Plugin settings.
	 */
	private static function send_new_cookie_alert_email( array $new_cookies, array $settings ): void {
		$to = ! empty( $settings['scanner']['alert_email'] )
			? (string) $settings['scanner']['alert_email']
			: (string) get_option( 'admin_email' );

		if ( ! is_string( $to ) || ! is_email( $to ) ) {
			return;
		}

		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		/* translators: %s: site name */
		$subject = sprintf( __( '[%s] Alert: New Cookies Detected by Tuedion Cookie Scanner', 'tuedion-cookie' ), $site_name );

		$cookie_list_str = '';
		foreach ( $new_cookies as $c ) {
			$name             = (string) ( $c['name'] ?? 'unknown' );
			$category         = (string) ( $c['category'] ?? 'unclassified' );
			$domain           = (string) ( $c['domain'] ?? 'current' );
			$cookie_list_str .= sprintf( "- %s (Domain: %s, Category: %s)\n", $name, $domain, $category );
		}

		$review_url = admin_url( 'admin.php?page=tuedion-cookie-categories' );

		$message = sprintf(
			/* translators: 1: site name, 2: count of cookies, 3: cookie list, 4: review url */
			__( "Hello,\n\nThe automated Tuedion Cookie background crawler has completed a scheduled scan on %1\$s and detected %2\$d new cookie(s):\n\n%3\$s\nTo ensure your cookie consent banner and GDPR/ePrivacy compliance declarations remain accurate, please review and synchronize these cookies in your WordPress admin panel:\n%4\$s\n\nBest regards,\nTuedion Cookie Consent Management", 'tuedion-cookie' ),
			$site_name,
			count( $new_cookies ),
			$cookie_list_str,
			$review_url
		);

		wp_mail( $to, $subject, $message, array( 'Content-Type: text/plain; charset=UTF-8' ) );
	}
}
