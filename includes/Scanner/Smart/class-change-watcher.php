<?php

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
	public function registerHooks(): void {
		add_action( 'activated_plugin', array( $this, 'onPluginActivated' ), 10, 2 );
		add_action( 'deactivated_plugin', array( $this, 'onPluginDeactivated' ), 10, 2 );
		add_action( 'after_switch_theme', array( $this, 'onThemeSwitched' ), 10, 0 );
	}

	/**
	 * @param string $plugin Plugin file path relative to wp-content/plugins
	 * @param bool   $network_wide
	 */
	public function onPluginActivated( string $plugin, bool $network_wide = false ): void {
		// Ignore self-activation
		if ( str_contains( $plugin, 'tuedion-cookie' ) ) {
			return;
		}

		$this->recordChange(
			'plugin_activated',
			array(
				'plugin'       => $plugin,
				'network_wide' => $network_wide,
			)
		);
	}

	/**
	 * @param string $plugin
	 * @param bool   $network_wide
	 */
	public function onPluginDeactivated( string $plugin, bool $network_wide = false ): void {
		if ( str_contains( $plugin, 'tuedion-cookie' ) ) {
			return;
		}

		$this->recordChange(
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
	public function onThemeSwitched(): void {
		$this->recordChange(
			'theme_switched',
			array(
				'theme' => (string) wp_get_theme()->get( 'Name' ),
			)
		);
	}

	/**
	 * Records a detected change in WordPress options.
	 *
	 * @param string               $type
	 * @param array<string, mixed> $context
	 */
	public function recordChange( string $type, array $context = array() ): void {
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
	public function hasChanges(): bool {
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
	public function getPendingChange(): ?array {
		$data = get_option( self::OPTION_KEY );
		if ( ! is_array( $data ) || empty( $data['timestamp'] ) ) {
			return null;
		}

		return $data;
	}

	/**
	 * Acknowledges or dismisses the change notification without clearing historical record.
	 */
	public function acknowledgeChanges(): void {
		$data = get_option( self::OPTION_KEY );
		if ( is_array( $data ) ) {
			$data['dismissed'] = true;
			update_option( self::OPTION_KEY, $data, false );
		}
	}

	/**
	 * Clears the change flag upon completing a scan.
	 */
	public function markScanned(): void {
		delete_option( self::OPTION_KEY );
	}
}
