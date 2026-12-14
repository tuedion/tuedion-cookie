<?php
/**
 * Import_Export class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports and imports the plugin settings as JSON.
 */
final class Import_Export {

	/**
	 * Export all settings as a versioned JSON string.
	 */
	public static function export(): string {
		$payload = array(
			'generator'      => 'Tuedion Cookie',
			'version'        => TUEDION_COOKIE_VERSION,
			'schema_version' => TUEDION_COOKIE_SCHEMA_VERSION,
			'exported_at'    => current_time( 'mysql' ),
			'settings'       => Repository::get_settings(),
		);

		return (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Validate and import settings from JSON string.
	 *
	 * @param string $json Settings JSON.
	 * @return array{success: bool, errors: list<string>}
	 */
	public static function import( string $json ): array {
		$data = json_decode( $json, true );

		if ( ! is_array( $data ) ) {
			return array(
				'success' => false,
				'errors'  => array( esc_html__( 'Invalid JSON payload provided.', 'tuedion-cookie' ) ),
			);
		}

		$raw_settings = $data['settings'] ?? $data;
		if ( ! is_array( $raw_settings ) ) {
			return array(
				'success' => false,
				'errors'  => array( esc_html__( 'Settings object missing from import payload.', 'tuedion-cookie' ) ),
			);
		}

		$validation = Validator::validate( $raw_settings );
		if ( ! $validation['valid'] ) {
			return array(
				'success' => false,
				'errors'  => $validation['errors'],
			);
		}

		$updated = Repository::update_settings( $validation['sanitized'] );
		if ( $updated ) {
			Compiler::clear_cache();
		}

		return array(
			'success' => $updated,
			'errors'  => $updated ? array() : array( esc_html__( 'Failed to save imported settings to database.', 'tuedion-cookie' ) ),
		);
	}
}
