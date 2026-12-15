<?php
/**
 * System_Report class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

use Tuedion\CookieConsent\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects system and configuration data for the Diagnostics page and the support report.
 */
final class System_Report {

	/**
	 * Gather system health and environment metrics.
	 *
	 * @return array<string, string|bool|int>
	 */
	public static function compile(): array {
		$theme         = wp_get_theme();
		$settings      = \Tuedion\CookieConsent\Settings\Repository::get_settings();
		$advanced      = $settings['advanced'] ?? array();
		$gcm           = $settings['gcm'] ?? array();
		$cache_plugins = \Tuedion\CookieConsent\Integrations\Cache_Compatibility::get_active_cache_plugins();
		$recipes       = \Tuedion\CookieConsent\Integrations\Recipe_Registry::get_all();
		$site_kit      = \Tuedion\CookieConsent\Integrations\Google\Site_Kit_Detector::get_diagnostics();

		$memory_limit = ini_get( 'memory_limit' );

		return array(
			'plugin_version'        => TUEDION_COOKIE_VERSION,
			'schema_version'        => (string) get_option( Schema::SCHEMA_VERSION_OPTION, 'not_installed' ),
			'bundled_cookieconsent' => TUEDION_COOKIE_COOKIECONSENT_VERSION,
			'bundled_iframemanager' => TUEDION_COOKIE_IFRAMEMANAGER_VERSION,
			'script_blocking'       => ! empty( $advanced['script_blocking'] ) ? 'Active (Deny-Before-Consent)' : 'Disabled',
			'iframe_blocking'       => ! empty( $advanced['iframe_blocking'] ) ? 'Active (Placeholder Mode)' : 'Browser only (embeds contact their provider before consent)',
			'reload_on_revoke'      => ! empty( $advanced['reload_on_revoke'] ) ? 'Enabled' : 'Disabled',
			'video_thumbnails'      => ! empty( $advanced['video_thumbnails'] ) ? 'Enabled (loads i.ytimg.com before consent)' : 'Disabled',
			'gcm_v2_status'         => ! empty( $gcm['enabled'] ) ? 'Enabled (Early Default in <head>)' : 'Disabled',
			'gcm_wait_for_update'   => sprintf( '%d ms', (int) ( $gcm['wait_for_update'] ?? 500 ) ),
			'google_site_kit'       => $site_kit['active'] ? sprintf( 'Active (%s)%s', $site_kit['version'], $site_kit['has_duplicate_risk'] ? ' - DUPLICATE RISK' : '' ) : 'Not Installed',
			'registered_recipes'    => (string) count( $recipes ),
			'detected_cache_layers' => ! empty( $cache_plugins ) ? implode( ', ', $cache_plugins ) : 'None detected',
			'php_version'           => PHP_VERSION,
			'php_memory_limit'      => $memory_limit ? $memory_limit : 'N/A',
			'wordpress_version'     => get_bloginfo( 'version' ),
			'is_multisite'          => is_multisite() ? 'Yes' : 'No',
			'is_ssl'                => is_ssl() ? 'Yes' : 'No',
			'web_server'            => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'Unknown',
			'active_theme'          => sprintf( '%s (%s)', $theme->get( 'Name' ), $theme->get( 'Version' ) ),
			'site_locale'           => get_locale(),
		);
	}
}
