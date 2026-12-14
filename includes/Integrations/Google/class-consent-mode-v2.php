<?php
/**
 * Consent_Mode_V2 class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations\Google;

use Tuedion\CookieConsent\Consent\Frontend;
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
			'enabled'          => true,
			'mapping'          => $mapping,
			'debug'            => $debug_mode,
			'adsDataRedaction' => $ads_data_redaction,
			'urlPassthrough'   => $url_passthrough,
			'cookieName'       => $cookie_name,
			'revision'         => $current_revision,
		);

		// Format early inline JavaScript.
		$json_states         = (string) wp_json_encode( $default_states, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		$json_config         = (string) wp_json_encode( $client_config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		$json_mapping        = (string) wp_json_encode( $mapping, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP );
		$escaped_cookie_name = esc_js( $cookie_name );

		$inline_js  = "window.dataLayer = window.dataLayer || [];\n";
		$inline_js .= "function gtag(){dataLayer.push(arguments);}\n";
		$inline_js .= "gtag('consent', 'default', {$json_states});\n";

		if ( $ads_data_redaction ) {
			$inline_js .= "gtag('set', 'ads_data_redaction', true);\n";
		}

		if ( $url_passthrough ) {
			$inline_js .= "gtag('set', 'url_passthrough', true);\n";
		}

		$inline_js .= "window.tuedionGcmConfig = {$json_config};\n";

		// Zero-latency early consent hydration for returning visitors.
		$inline_js .= "(function(){\n";
		$inline_js .= "    try {\n";
		$inline_js .= '        var c = document.cookie.match(/(?:^|; )\\s*' . $escaped_cookie_name . "\\s*=\\s*([^;]+)/);\n";
		$inline_js .= "        var raw = c ? decodeURIComponent(c[1]) : (window.localStorage ? window.localStorage.getItem('" . $escaped_cookie_name . "') : null);\n";
		$inline_js .= "        if (raw) {\n";
		$inline_js .= "            var p = JSON.parse(raw);\n";
		$inline_js .= '            if (p && Array.isArray(p.categories) && (p.revision === undefined || p.revision === ' . $current_revision . ")) {\n";
		$inline_js .= "                var u = {};\n";
		$inline_js .= "                var m = {$json_mapping};\n";
		$inline_js .= "                for (var s in m) {\n";
		$inline_js .= "                    var cat = m[s];\n";
		$inline_js .= "                    u[s] = (cat === 'necessary' || s === 'security_storage' || p.categories.indexOf(cat) !== -1) ? 'granted' : 'denied';\n";
		$inline_js .= "                }\n";
		$inline_js .= "                gtag('consent', 'update', u);\n";
		$inline_js .= "                window.dataLayer.push({event: 'tuedion_consent_update', source_event: 'early_head_restore', tuedion_accepted_categories: p.categories, consent_signals: u});\n";
		$inline_js .= "            }\n";
		$inline_js .= "        }\n";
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
