<?php
/**
 * Frontend class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Consent;

use Tuedion\CookieConsent\Diagnostics\Profiler;
use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Schema;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Theme_Manager;
use Tuedion\CookieConsent\Settings\Defaults;
use Tuedion\CookieConsent\Scanner\Audit_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the CookieConsent assets and configuration on the front end.
 */
final class Frontend {

	/**
	 * Register the front-end hooks.
	 */
	public static function register(): void {
		Profiler::init();
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
		// Just before core starts the buffer (priority 1000).
		add_action( 'wp_before_include_template', array( self::class, 'request_page_buffer' ), 999 );
		Persistent_Trigger::register();
	}

	/**
	 * Ask WordPress for the output buffer of this page. The script and iframe blockers need it.
	 *
	 * Other plugins can turn the buffer off. Elementor does this on every page, because WordPress also moves
	 * block styles when it finds the buffer on. That decision is already made at this point, so it does not
	 * change here. A later priority than 1000 can still turn the buffer off.
	 */
	public static function request_page_buffer(): void {
		if ( self::should_load() || Audit_Request::is_active() ) {
			add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_true', 1000 );
		}
	}

	/**
	 * Check whether the consent banner loads on this request.
	 *
	 * @return bool True when the status is enabled, or when it is draft and the visitor is an administrator or uses the preview link.
	 */
	public static function should_load(): bool {
		if ( is_admin() ) {
			return false;
		}

		if ( Profiler::is_bypassed() ) {
			return false;
		}

		$status = Repository::get_status();

		// If disabled, never load.
		if ( Schema::STATUS_DISABLED === $status ) {
			$should_load = false;
		} elseif ( Schema::STATUS_DRAFT === $status ) {
			// In draft mode, only load for administrators. A query parameter alone does not open the draft.
			$should_load = current_user_can( 'manage_options' );
		} else {
			// Enabled mode.
			$should_load = true;
		}

		/**
		 * Filter whether Tuedion Cookie frontend assets should load.
		 *
		 * @param bool $should_load
		 * @param string $status Current plugin status.
		 */
		return (bool) apply_filters( 'tuedion_cookie_should_load', $should_load, $status );
	}

	/**
	 * Enqueue the CookieConsent scripts, styles and runtime configuration.
	 */
	public static function enqueue_assets(): void {
		if ( ! self::should_load() ) {
			return;
		}

		$settings = Repository::get_settings();
		$is_debug = ! empty( $settings['advanced']['debug_mode'] ) || ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG );

		// Theme dynamic CSS variables.
		$theme     = (array) ( $settings['theme'] ?? Defaults::get()['theme'] );
		$theme_css = Theme_Manager::generate_css( $theme );

		// Native script loading strategy (always available: the plugin requires WordPress 6.9+).
		$defer_strategy_args = array(
			'strategy'  => 'defer',
			'in_footer' => false,
		);

		if ( ! $is_debug ) {
			// =========================================================================
			// PRODUCTION MODE: Unified High-Performance Bundles (0ms Render-Blocking)
			// =========================================================================

			// 1. Single Consolidated CSS (CookieConsent + IframeManager + Public CSS)
			wp_enqueue_style(
				'tuedion-cookie-public',
				TUEDION_COOKIE_URL . 'assets/public/css/tuedion-cookie.bundle.min.css',
				array(),
				TUEDION_COOKIE_VERSION
			);
			wp_add_inline_style( 'tuedion-cookie-public', $theme_css );

			// Register dummy styles for backwards compatibility with plugins checking vendor handles.
			wp_register_style( 'tuedion-cookie-cookieconsent', false, array( 'tuedion-cookie-public' ), TUEDION_COOKIE_COOKIECONSENT_VERSION );
			wp_register_style( 'tuedion-cookie-iframemanager', false, array( 'tuedion-cookie-public' ), TUEDION_COOKIE_IFRAMEMANAGER_VERSION );

			// 2. Single Consolidated JS (CookieConsent + IframeManager + EventBridge + GCM + Bootstrap + Trigger)
			wp_enqueue_script(
				'tuedion-cookie-bootstrap',
				TUEDION_COOKIE_URL . 'assets/public/js/tuedion-cookie.bundle.min.js',
				array(),
				TUEDION_COOKIE_VERSION,
				$defer_strategy_args
			);

			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'tuedion-cookie-bootstrap', 'strategy', 'defer' );
			}

			// Register aliases/dummy scripts for vendor handles so Elementor and theme scripts don't break or double-enqueue.
			wp_register_script( 'tuedion-cookie-cookieconsent', false, array( 'tuedion-cookie-bootstrap' ), TUEDION_COOKIE_COOKIECONSENT_VERSION, true );
			wp_register_script( 'tuedion-cookie-iframemanager', false, array( 'tuedion-cookie-bootstrap' ), TUEDION_COOKIE_IFRAMEMANAGER_VERSION, true );
			wp_register_script( 'tuedion-cookie-consent-scope', false, array( 'tuedion-cookie-bootstrap' ), TUEDION_COOKIE_VERSION, true );
			wp_register_script( 'tuedion-cookie-placeholder-guard', false, array( 'tuedion-cookie-bootstrap' ), TUEDION_COOKIE_VERSION, true );
			wp_register_script( 'tuedion-cookie-event-bridge', false, array( 'tuedion-cookie-bootstrap' ), TUEDION_COOKIE_VERSION, true );
			wp_register_script( 'tuedion-cookie-persistent-trigger', false, array( 'tuedion-cookie-bootstrap' ), TUEDION_COOKIE_VERSION, true );
			wp_register_script( 'tuedion-cookie-gcm', false, array( 'tuedion-cookie-bootstrap' ), TUEDION_COOKIE_VERSION, true );

		} else {
			// =========================================================================
			// DEBUG / DEV MODE: Separate Unbundled Assets (still using defer)
			// =========================================================================

			// 1. Vendor CookieConsent CSS
			wp_enqueue_style(
				'tuedion-cookie-cookieconsent',
				TUEDION_COOKIE_URL . 'assets/vendor/cookieconsent/' . TUEDION_COOKIE_COOKIECONSENT_VERSION . '/cookieconsent.css',
				array(),
				TUEDION_COOKIE_COOKIECONSENT_VERSION
			);

			// 2. IframeManager Vendor CSS
			wp_enqueue_style(
				'tuedion-cookie-iframemanager',
				TUEDION_COOKIE_URL . 'assets/vendor/iframemanager/' . TUEDION_COOKIE_IFRAMEMANAGER_VERSION . '/iframemanager.css',
				array(),
				TUEDION_COOKIE_IFRAMEMANAGER_VERSION
			);

			// 2.5 Tuedion Public Integration CSS
			wp_enqueue_style(
				'tuedion-cookie-public',
				TUEDION_COOKIE_URL . 'assets/public/css/tuedion-cookie.css',
				array( 'tuedion-cookie-cookieconsent', 'tuedion-cookie-iframemanager' ),
				TUEDION_COOKIE_VERSION
			);
			wp_add_inline_style( 'tuedion-cookie-public', $theme_css );

			// 3. Vendor CookieConsent UMD JS
			wp_enqueue_script(
				'tuedion-cookie-cookieconsent',
				TUEDION_COOKIE_URL . 'assets/vendor/cookieconsent/' . TUEDION_COOKIE_COOKIECONSENT_VERSION . '/cookieconsent.umd.js',
				array(),
				TUEDION_COOKIE_COOKIECONSENT_VERSION,
				$defer_strategy_args
			);
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'tuedion-cookie-cookieconsent', 'strategy', 'defer' );
			}

			// 3.5 IframeManager JS
			wp_enqueue_script(
				'tuedion-cookie-iframemanager',
				TUEDION_COOKIE_URL . 'assets/vendor/iframemanager/' . TUEDION_COOKIE_IFRAMEMANAGER_VERSION . '/iframemanager.js',
				array(),
				TUEDION_COOKIE_IFRAMEMANAGER_VERSION,
				$defer_strategy_args
			);
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'tuedion-cookie-iframemanager', 'strategy', 'defer' );
			}

			// 3.8 Consent rules shared by the bootstrap and Google Consent Mode.
			wp_enqueue_script(
				'tuedion-cookie-consent-scope',
				TUEDION_COOKIE_URL . 'assets/public/js/consent-scope.js',
				array(),
				TUEDION_COOKIE_VERSION,
				$defer_strategy_args
			);
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'tuedion-cookie-consent-scope', 'strategy', 'defer' );
			}

			// 3.9 Placeholder guard: checks embed placeholder attributes before IframeManager runs.
			wp_enqueue_script(
				'tuedion-cookie-placeholder-guard',
				TUEDION_COOKIE_URL . 'assets/public/js/placeholder-guard.js',
				array(),
				TUEDION_COOKIE_VERSION,
				$defer_strategy_args
			);
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'tuedion-cookie-placeholder-guard', 'strategy', 'defer' );
			}

			// 4. Tuedion Event Bridge JS
			wp_enqueue_script(
				'tuedion-cookie-event-bridge',
				TUEDION_COOKIE_URL . 'assets/public/js/event-bridge.js',
				array(),
				TUEDION_COOKIE_VERSION,
				$defer_strategy_args
			);
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'tuedion-cookie-event-bridge', 'strategy', 'defer' );
			}

			// 5. Tuedion Bootstrap JS
			wp_enqueue_script(
				'tuedion-cookie-bootstrap',
				TUEDION_COOKIE_URL . 'assets/public/js/bootstrap.js',
				array( 'tuedion-cookie-cookieconsent', 'tuedion-cookie-consent-scope', 'tuedion-cookie-placeholder-guard', 'tuedion-cookie-event-bridge', 'tuedion-cookie-iframemanager' ),
				TUEDION_COOKIE_VERSION,
				$defer_strategy_args
			);
			if ( function_exists( 'wp_script_add_data' ) ) {
				wp_script_add_data( 'tuedion-cookie-bootstrap', 'strategy', 'defer' );
			}

			// 6. Persistent Privacy Trigger JS
			wp_enqueue_script(
				'tuedion-cookie-persistent-trigger',
				TUEDION_COOKIE_URL . 'assets/public/js/persistent-trigger.js',
				array( 'tuedion-cookie-cookieconsent', 'tuedion-cookie-event-bridge' ),
				TUEDION_COOKIE_VERSION,
				true // in footer.
			);

			// 7. Google Consent Mode v2 JS
			if ( \Tuedion\CookieConsent\Integrations\Google\Consent_Mode_V2::is_enabled() ) {
				wp_enqueue_script(
					'tuedion-cookie-gcm',
					TUEDION_COOKIE_URL . 'assets/public/js/google-consent-mode.js',
					array( 'tuedion-cookie-consent-scope', 'tuedion-cookie-event-bridge' ),
					TUEDION_COOKIE_VERSION,
					$defer_strategy_args
				);
				if ( function_exists( 'wp_script_add_data' ) ) {
					wp_script_add_data( 'tuedion-cookie-gcm', 'strategy', 'defer' );
				}
			}
		}

		// Apply script loader tag filter to guarantee defer and immunity attributes.
		add_filter( 'script_loader_tag', array( self::class, 'exclude_scripts_from_optimization' ), 10, 2 );

		// 8. Compile and inject deterministic runtime configuration
		$config                   = Compiler::compile();
		$is_logging_enabled       = ! empty( $settings['logging']['enabled'] );
		$config['ajaxUrl']        = admin_url( 'admin-ajax.php' );
		$config['logNonce']       = $is_logging_enabled ? wp_create_nonce( 'tdcc_log_consent_nonce' ) : '';
		$config['loggingEnabled'] = $is_logging_enabled;
		$config['disableModal']   = Profiler::is_modal_disabled();
		$config['debug']          = Profiler::is_debug_active();
		// Placeholder thumbnails are loaded from i.ytimg.com before consent, so they need an explicit opt-in.
		$config['videoThumbnails'] = ! empty( $settings['advanced']['video_thumbnails'] );
		// placeholder-guard.js has the built-in list; send the list only when a filter changed it.
		$maps_domains = Iframe_Enforcer::get_maps_domains();
		if ( Iframe_Enforcer::get_default_maps_domains() !== $maps_domains ) {
			$config['mapsDomains'] = $maps_domains;
		}
		$config['embeds'] = (object) Iframe_Enforcer::get_other_embeds();

		$inline_script = sprintf(
			'window.tuedionCookieConfig = %s;',
			wp_json_encode( $config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP )
		);

		wp_add_inline_script( 'tuedion-cookie-bootstrap', $inline_script, 'before' );
	}

	/**
	 * Prevent caching/optimization plugins (like WP Rocket, Autoptimize, Litespeed)
	 * from delaying or breaking the core consent logic while guaranteeing defer.
	 *
	 * @param string $tag    Script tag HTML.
	 * @param string $handle Script handle.
	 */
	public static function exclude_scripts_from_optimization( string $tag, string $handle ): string {
		$our_scripts = array(
			'tuedion-cookie-cookieconsent',
			'tuedion-cookie-iframemanager',
			'tuedion-cookie-consent-scope',
			'tuedion-cookie-placeholder-guard',
			'tuedion-cookie-event-bridge',
			'tuedion-cookie-bootstrap',
			'tuedion-cookie-elementor-bridge',
			'tuedion-cookie-persistent-trigger',
			'tuedion-cookie-gcm',
		);

		if ( in_array( $handle, $our_scripts, true ) ) {
			// Ensure defer attribute is explicitly present so PageSpeed and all browsers treat it as non-blocking.
			if ( ! str_contains( $tag, ' defer' ) ) {
				$tag = str_replace( '<script ', '<script defer ', $tag );
			}

			// Exclude from Cloudflare Rocket Loader and WP Rocket delay, but allow browser defer.
			return str_replace( '<script ', '<script data-cfasync="false" data-pagespeed-no-defer="false" ', $tag );
		}

		return $tag;
	}
}
