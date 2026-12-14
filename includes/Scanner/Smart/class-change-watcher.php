<?php
/**
 * Change_Watcher class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner\Smart;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Monitors WordPress plugin and theme activation/deactivation events to recommend re-scanning.
 */
final class Change_Watcher {

	public const OPTION_KEY = 'tdcc_site_changes_detected';

	/**
	 * Register WordPress action hooks for change monitoring.
	 */
	public function register_hooks(): void {
		add_action( 'activated_plugin', array( $this, 'on_plugin_activated' ), 10, 2 );
		add_action( 'deactivated_plugin', array( $this, 'on_plugin_deactivated' ), 10, 2 );
		add_action( 'after_switch_theme', array( $this, 'on_theme_switched' ), 10, 0 );
	}

	/**
	 * Record a plugin activation.
	 *
	 * @param string $plugin       Plugin file path relative to wp-content/plugins.
	 * @param bool   $network_wide Optional. Whether the plugin was network activated. Default false.
	 */
	public function on_plugin_activated( string $plugin, bool $network_wide = false ): void {
		// Ignore self-activation.
		if ( str_contains( $plugin, 'tuedion-cookie' ) ) {
			return;
		}

		$this->record_change(
			'plugin_activated',
			array(
				'plugin'       => $plugin,
				'network_wide' => $network_wide,
			)
		);
	}

	/**
	 * Record a plugin deactivation.
	 *
	 * @param string $plugin       Plugin file path relative to wp-content/plugins.
	 * @param bool   $network_wide Optional. Whether the plugin was network deactivated. Default false.
	 */
	public function on_plugin_deactivated( string $plugin, bool $network_wide = false ): void {
		if ( str_contains( $plugin, 'tuedion-cookie' ) ) {
			return;
		}

		$this->record_change(
			'plugin_deactivated',
			array(
				'plugin'       => $plugin,
				'network_wide' => $network_wide,
			)
		);
	}

	/**
	 * Record a theme switch. after_switch_theme passes the previous theme, so the new theme is read directly.
	 */
	public function on_theme_switched(): void {
		$this->record_change(
			'theme_switched',
			array(
				'theme' => (string) wp_get_theme()->get( 'Name' ),
			)
		);
	}

	/**
	 * Records a detected change in WordPress options.
	 *
	 * @param string               $type    Change type.
	 * @param array<string, mixed> $context Optional. Details of the change. Default empty array.
	 */
	public function record_change( string $type, array $context = array() ): void {
		$data = array(
			'type'      => $type,
			'context'   => $context,
			'timestamp' => time(),
			'date'      => current_time( 'mysql' ),
			'dismissed' => false,
		);

		update_option( self::OPTION_KEY, $data, false );
	}

	/**
	 * Checks whether pending structural changes exist on the site.
	 */
	public function has_changes(): bool {
		$data = get_option( self::OPTION_KEY );
		if ( ! is_array( $data ) || empty( $data['timestamp'] ) ) {
			return false;
		}

		return empty( $data['dismissed'] );
	}

	/**
	 * Returns change details if any exist.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_pending_change(): ?array {
		$data = get_option( self::OPTION_KEY );
		if ( ! is_array( $data ) || empty( $data['timestamp'] ) ) {
			return null;
		}

		return $data;
	}

	/**
	 * Acknowledges or dismisses the change notification without clearing historical record.
	 */
	public function acknowledge_changes(): void {
		$data = get_option( self::OPTION_KEY );
		if ( is_array( $data ) ) {
			$data['dismissed'] = true;
			update_option( self::OPTION_KEY, $data, false );
		}
	}

	/**
	 * Clears the change flag upon completing a scan.
	 */
	public function mark_scanned(): void {
		delete_option( self::OPTION_KEY );
	}
}
