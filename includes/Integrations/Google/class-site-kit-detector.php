<?php
/**
 * Site_Kit_Detector class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects Google Site Kit and analyzes compatibility / duplicate tag risks.
 */
final class Site_Kit_Detector {

	/**
	 * Check if Google Site Kit is installed and active.
	 */
	public static function is_site_kit_active(): bool {
		if ( defined( 'GOOGLESITEKIT_VERSION' ) ) {
			return true;
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( 'google-site-kit/google-site-kit.php' );
	}

	/**
	 * Check if Site Kit's native Consent Mode feature is enabled.
	 */
	public static function is_site_kit_consent_mode_enabled(): bool {
		if ( ! self::is_site_kit_active() ) {
			return false;
		}

		// Site Kit stores module settings in options.
		$analytics_settings = get_option( 'googlesitekit_analytics-4_settings' );
		if ( is_array( $analytics_settings ) && ! empty( $analytics_settings['consentModeEnabled'] ) ) {
			return true;
		}

		$core_settings = get_option( 'googlesitekit_consent_mode_settings' );
		if ( is_array( $core_settings ) && ! empty( $core_settings['enabled'] ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Get diagnostic status and duplicate warnings.
	 *
	 * @return array{active: bool, version: string, consent_mode_enabled: bool, has_duplicate_risk: bool, warning_message: string}
	 */
	public static function get_diagnostics(): array {
		$active       = self::is_site_kit_active();
		$version      = defined( 'GOOGLESITEKIT_VERSION' ) ? (string) GOOGLESITEKIT_VERSION : 'Not Active';
		$site_kit_gcm = self::is_site_kit_consent_mode_enabled();

		$has_duplicate_risk = $active && $site_kit_gcm;
		$warning_message    = '';

		if ( $has_duplicate_risk ) {
			$warning_message = __(
				'Both Tuedion Cookie and Google Site Kit have Google Consent Mode enabled. To avoid duplicate default states and timing conflicts, disable Consent Mode in Google Site Kit settings (Site Kit > Settings > Analytics > Consent Mode).',
				'tuedion-cookie'
			);
		}

		return array(
			'active'               => $active,
			'version'              => $version,
			'consent_mode_enabled' => $site_kit_gcm,
			'has_duplicate_risk'   => $has_duplicate_risk,
			'warning_message'      => $warning_message,
		);
	}
}
