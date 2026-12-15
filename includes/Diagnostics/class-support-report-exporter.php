<?php
/**
 * Support_Report_Exporter class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Schema;
use Tuedion\CookieConsent\Integrations\Google\Site_Kit_Detector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Support Report Exporter.
 * Compiles a comprehensive diagnostics package with sensitive data automatically masked.
 */
final class Support_Report_Exporter {

	/**
	 * Keys that must be masked in configuration dumps.
	 */
	private const SENSITIVE_KEYS = array(
		'password',
		'secret',
		'salt',
		'auth_key',
		'api_key',
		'token',
		'email',
		'nonce',
	);

	/**
	 * Compile complete sanitized system diagnostics data.
	 *
	 * @return array<string, mixed>
	 */
	public static function compile_package(): array {
		$theme           = wp_get_theme();
		$settings        = Repository::get_settings();
		$masked_settings = self::mask_sensitive_values( $settings );

		// The report goes to other people. Proxy addresses can show the internal network, so it holds only their number.
		if ( is_array( $masked_settings['logging']['trusted_proxies'] ?? null ) ) {
			$masked_settings['logging']['trusted_proxies'] = count( $masked_settings['logging']['trusted_proxies'] );
		}

		$active_plugins = array();
		if ( function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			$all_plugins = get_plugins();
			$active_list = (array) get_option( 'active_plugins', array() );

			foreach ( $active_list as $plugin_file ) {
				if ( isset( $all_plugins[ $plugin_file ] ) ) {
					$active_plugins[] = array(
						'name'    => $all_plugins[ $plugin_file ]['Name'] ?? $plugin_file,
						'version' => $all_plugins[ $plugin_file ]['Version'] ?? 'unknown',
						'file'    => $plugin_file,
					);
				}
			}
		}

		$config_report   = Config_Inspector::inspect();
		$cache_report    = Cache_Inspector::inspect();
		$script_report   = Script_Inventory::get_inventory();
		$site_kit_report = Site_Kit_Detector::get_diagnostics();

		return array(
			'generator'      => 'Tuedion Cookie Support Exporter',
			'generated_at'   => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
			'environment'    => array(
				'tuedion_cookie_version' => TUEDION_COOKIE_VERSION,
				'schema_version'         => get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' ),
				'wordpress_version'      => get_bloginfo( 'version' ),
				'php_version'            => PHP_VERSION,
				'server_software'        => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : 'unknown',
				'php_memory_limit'       => ini_get( 'memory_limit' ),
				'php_max_execution_time' => ini_get( 'max_execution_time' ),
				'multisite'              => is_multisite(),
				'locale'                 => get_locale(),
			),
			'theme'          => array(
				'name'     => $theme->get( 'Name' ),
				'version'  => $theme->get( 'Version' ),
				'is_child' => $theme->parent() !== false,
			),
			'active_plugins' => $active_plugins,
			'settings'       => $masked_settings,
			'config_summary' => $config_report['summary'],
			'cache'          => $cache_report,
			'google_stack'   => $site_kit_report,
			'scripts'        => array(
				'total_scanned' => $script_report['total'],
				'managed_count' => count( $script_report['managed'] ),
				'core_count'    => count( $script_report['core'] ),
				'unmanaged'     => $script_report['unmanaged'],
			),
		);
	}

	/**
	 * Recursively mask sensitive fields.
	 *
	 * @param mixed $data Value to mask. Arrays are processed recursively.
	 * @return mixed
	 */
	public static function mask_sensitive_values( mixed $data ): mixed {
		if ( is_array( $data ) ) {
			$cleaned = array();
			foreach ( $data as $k => $v ) {
				$key_lower    = strtolower( (string) $k );
				$is_sensitive = false;

				foreach ( self::SENSITIVE_KEYS as $sensitive ) {
					if ( str_contains( $key_lower, $sensitive ) ) {
						$is_sensitive = true;
						break;
					}
				}

				if ( $is_sensitive && is_string( $v ) && '' !== $v ) {
					$cleaned[ $k ] = '***MASKED***';
				} else {
					$cleaned[ $k ] = self::mask_sensitive_values( $v );
				}
			}
			return $cleaned;
		}

		return $data;
	}

	/**
	 * Stream JSON download of the support package.
	 */
	public static function stream_download(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'tuedion-cookie' ) );
		}

		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$package  = self::compile_package();
		$json     = wp_json_encode( $package, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$filename = 'tuedion-support-report-' . gmdate( 'Y-m-d' ) . '.json';

		header( 'Content-Description: File Transfer' );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Transfer-Encoding: binary' );
		header( 'Expires: 0' );
		header( 'Cache-Control: must-revalidate, post-check=0, pre-check=0, no-cache' );
		header( 'Pragma: public' );
		header( 'Content-Length: ' . strlen( $json ) );

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Direct JSON stream for file download.
		echo $json;
		exit;
	}
}
