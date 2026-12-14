<?php
/**
 * Consent_Mode_V2 class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations\Google;

use Tuedion\CookieConsent\Consent\Frontend;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Defaults;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google Consent Mode v2 Engine.
 * Responsible for early default state injection in <head> at priority 0 (timing guarantee)
 * and providing client configuration for dynamic consent updates.
 */
final class Consent_Mode_V2 {

	/**
	 * Print the Google Consent Mode default state early in wp_head.
	 */
	public static function register(): void {
		// Inject early default state at the earliest possible hook.
		add_action( 'wp_head', array( self::class, 'render_early_default_state' ), 0 );
	}

	/**
	 * Check if Google Consent Mode v2 is enabled.
	 */
	public static function is_enabled(): bool {
		$settings = Repository::get_settings();
		return ! empty( $settings['gcm']['enabled'] );
	}

	/**
	 * Render the early default gtag('consent', 'default', ...) block.
	 */
	public static function render_early_default_state(): void {
		if ( is_admin() || ! Frontend::should_load() ) {
			return;
		}

		if ( \Tuedion\CookieConsent\Diagnostics\Profiler::is_gcm_disabled() ) {
			return;
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		$settings     = Repository::get_settings();
		$gcm_settings = $settings['gcm'] ?? Defaults::get()['gcm'];
		$mapping      = Gcm_Mapping::get_active_mapping( $gcm_settings );

		// Check if visitor already has a valid consent cookie from a previous session (Early Restore).
		$cookie_name      = isset( $settings['cookie']['name'] ) ? (string) $settings['cookie']['name'] : 'cc_cookie';
		$current_revision = (int) ( $settings['revision'] ?? 1 );

		$default_states = array();
		foreach ( $mapping as $signal => $category ) {
			if ( 'necessary' === $category || Gcm_Mapping::SIGNAL_SECURITY_STORAGE === $signal ) {
				$default_states[ $signal ] = 'granted';
			} else {
				// Page-cache immunity: Non-essential signals default to denied in server HTML
				// Valid returning visitor consent is restored early in browser JS.
				$default_states[ $signal ] = 'denied';
			}
		}

		// Wait for update timeout (default 500ms).
		$wait_for_update                   = max( 100, min( 5000, (int) ( $gcm_settings['wait_for_update'] ?? 500 ) ) );
		$default_states['wait_for_update'] = $wait_for_update;

		$ads_data_redaction = ! empty( $gcm_settings['ads_data_redaction'] );
		$url_passthrough    = ! empty( $gcm_settings['url_passthrough'] );
		$debug_mode         = ! empty( $settings['advanced']['debug_mode'] );

		$client_config = array(
			'enabled'           => true,
			'mapping'           => $mapping,
			'debug'             => $debug_mode,
			'adsDataRedaction'  => $ads_data_redaction,
			'urlPassthrough'    => $url_passthrough,
			'cookieName'        => $cookie_name,
			'revision'          => $current_revision,
			// Signals are derived from the accepted services (consent-scope.js), so the client needs the defined services.
			'categoryServices'  => self::get_category_services(),
			// Only these services, or the whole mapped category, grant the three ad signals.
			'adServices'        => Gcm_Mapping::get_ad_services( $gcm_settings ),
			// Only these services, or the whole mapped category, grant analytics_storage.
			'analyticsServices' => Gcm_Mapping::get_analytics_services( $gcm_settings ),
		);

		// Format early inline JavaScript.
		$json_states = (string) wp_json_encode( $default_states, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		$json_config = (string) wp_json_encode( $client_config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );

		// The consent rules (consent-scope.js) come first, so the early restore below uses the same rules as the bundle.
		$inline_js  = self::get_consent_scope_script() . "\n";
		$inline_js .= "window.dataLayer = window.dataLayer || [];\n";
		$inline_js .= "function gtag(){dataLayer.push(arguments);}\n";
		$inline_js .= "gtag('consent', 'default', {$json_states});\n";

		if ( $ads_data_redaction ) {
			$inline_js .= "gtag('set', 'ads_data_redaction', true);\n";
		}

		if ( $url_passthrough ) {
			$inline_js .= "gtag('set', 'url_passthrough', true);\n";
		}

		$inline_js .= "window.tuedionGcmConfig = {$json_config};\n";

		// Zero-latency early consent hydration for returning visitors. A record from another revision is ignored.
		$inline_js .= "(function(){\n";
		$inline_js .= "    try {\n";
		$inline_js .= "        var scope = window.tdccConsentScope, cfg = window.tuedionGcmConfig;\n";
		$inline_js .= "        if (!scope || !cfg) { return; }\n";
		$inline_js .= "        var consent = scope.read(cfg.cookieName, cfg.revision);\n";
		$inline_js .= "        if (!consent) { return; }\n";
		$inline_js .= "        var defs = scope.withEmbedServices(cfg.categoryServices || {});\n";
		$inline_js .= "        var u = scope.gcmSignals(consent, cfg.mapping, defs, cfg.adServices, cfg.analyticsServices);\n";
		$inline_js .= "        gtag('consent', 'update', u);\n";
		$inline_js .= "        window.dataLayer.push({event: 'tuedion_consent_update', source_event: 'early_head_restore', tuedion_accepted_categories: scope.wholeCategories(consent, defs), tuedion_accepted_services: consent.services, consent_signals: u});\n";
		$inline_js .= "    } catch (e) {}\n";
		$inline_js .= "})();\n";

		if ( $debug_mode ) {
			$inline_js .= "console.log('[Tuedion Cookie] GCM v2 Early Default State Injected (Cache-Immune Denied Default):', {$json_states});\n";
		}

		// Output script tag with Cloudflare and PageSpeed immunity attributes using core function.
		wp_print_inline_script_tag(
			$inline_js,
			array(
				'id'                      => 'tuedion-cookie-gcm-default',
				'data-cfasync'            => 'false',
				'data-pagespeed-no-defer' => '',
				'data-rocketignore'       => 'true',
			)
		);
	}

	/**
	 * Defined services per category, as the CookieConsent configuration lists them.
	 * The client adds the embed services to marketing (consent-scope.js withEmbedServices()).
	 *
	 * @return array<string, string[]> Category ID => service IDs.
	 */
	private static function get_category_services(): array {
		$compiled = Compiler::compile();
		$result   = array();
		foreach ( (array) ( $compiled['categories'] ?? array() ) as $category_id => $category ) {
			$services                        = is_array( $category ) ? (array) ( $category['services'] ?? array() ) : array();
			$result[ (string) $category_id ] = array_map( 'strval', array_keys( $services ) );
		}
		return $result;
	}

	/**
	 * The minified consent-scope.js (built by scripts/build-bundle.js) for the inline head script.
	 * When the file is missing, the early restore does nothing and the denied defaults stay.
	 */
	private static function get_consent_scope_script(): string {
		static $code = null;
		if ( null === $code ) {
			$code = '';
			if ( is_readable( plugin_dir_path( TUEDION_COOKIE_FILE ) . 'assets/public/js/consent-scope.min.js' ) ) {
				$code = (string) file_get_contents( plugin_dir_path( TUEDION_COOKIE_FILE ) . 'assets/public/js/consent-scope.min.js' );
			}
		}
		return $code;
	}

	/**
	 * Inspect existing cookie for returning visitor consent state with revision validation.
	 *
	 * @param string $cookie_name      Name of the consent cookie.
	 * @param int    $current_revision Optional. Current consent revision. Default 1.
	 * @return array<string, mixed>|null
	 */
	public static function get_existing_cookie_consent( string $cookie_name, int $current_revision = 1 ): ?array {
		if ( empty( $_COOKIE[ $cookie_name ] ) ) {
			return null;
		}

		$raw     = sanitize_text_field( wp_unslash( (string) $_COOKIE[ $cookie_name ] ) );
		$decoded = json_decode( $raw, true );

		if ( is_array( $decoded ) && isset( $decoded['categories'] ) && is_array( $decoded['categories'] ) ) {
			// Validate revision.
			$cookie_revision = isset( $decoded['revision'] ) ? (int) $decoded['revision'] : 1;
			if ( $cookie_revision !== $current_revision ) {
				return null;
			}

			return $decoded;
		}

		return null;
	}
}
