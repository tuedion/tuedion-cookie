<?php
/**
 * Cookie_Database class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central repository managing the local Open Cookie Database and cached index.
 */
final class Cookie_Database {

	public const TRANSIENT_KEY = 'tdcc_cookie_db_index_v160';

	/**
	 * Cookie database from the JSON file, or null before the first load.
	 *
	 * @var array{exact: array<string, array<string, mixed>>, wildcard: list<array<string, mixed>>, metadata: array<string, mixed>}|null
	 */
	private static ?array $data = null;

	/**
	 * Get the active database instance, loading from memory cache, transient, or disk.
	 *
	 * @return array{exact: array<string, array<string, mixed>>, wildcard: list<array<string, mixed>>, metadata: array<string, mixed>}
	 */
	public static function get_data(): array {
		if ( null !== self::$data ) {
			return self::$data;
		}

		$cached = get_transient( self::TRANSIENT_KEY );
		if ( is_array( $cached ) && ! empty( $cached['exact'] ) ) {
			self::$data = $cached;
			return self::$data;
		}

		$json_path  = self::get_database_file_path();
		self::$data = Cookie_Database_Loader::load( $json_path );

		// A damaged or empty downloaded file must not leave the scanner without definitions.
		$bundled_path = self::get_bundled_file_path();
		if ( $json_path !== $bundled_path && empty( self::$data['exact'] ) && empty( self::$data['wildcard'] ) ) {
			self::$data = Cookie_Database_Loader::load( $bundled_path );
		}

		// Cache in transient for 24 hours (or until manual update/cache clear).
		set_transient( self::TRANSIENT_KEY, self::$data, DAY_IN_SECONDS );

		return self::$data;
	}

	/**
	 * Resolve path to the cookie database JSON file (uploads directory if updated, else bundled seed).
	 */
	public static function get_database_file_path(): string {
		$custom_file = self::get_custom_storage_dir() . '/open-cookie-database.json';
		if ( is_readable( $custom_file ) ) {
			return $custom_file;
		}

		return self::get_bundled_file_path();
	}

	/**
	 * Path to the read-only seed file shipped with the plugin. The plugin never writes to it.
	 */
	public static function get_bundled_file_path(): string {
		return TUEDION_COOKIE_PATH . 'data/cookies/open-cookie-database.json';
	}

	/**
	 * Runtime storage directory for downloaded cookie definitions: uploads/tuedion-cookie,
	 * resolved with wp_upload_dir() for the current site (per site on multisite).
	 */
	public static function get_custom_storage_dir(): string {
		$upload_dir = wp_upload_dir( null, false );
		return trailingslashit( $upload_dir['basedir'] ) . 'tuedion-cookie';
	}

	/**
	 * Find cookie metadata by name.
	 *
	 * @param string $cookie_name Cookie name.
	 * @return array<string, mixed>|null
	 */
	public static function find( string $cookie_name ): ?array {
		$db = self::get_data();
		return Cookie_Matcher::match( $cookie_name, $db['exact'], $db['wildcard'] );
	}

	/**
	 * Total count of indexed cookie patterns.
	 *
	 * @return int
	 */
	public static function count(): int {
		$db = self::get_data();
		return count( $db['exact'] ) + count( $db['wildcard'] );
	}

	/**
	 * Get dataset metadata (version, records count, source).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_metadata(): array {
		$db = self::get_data();
		return $db['metadata'] ?? array();
	}

	/**
	 * Invalidate in-memory and transient caches.
	 */
	public static function clear_cache(): void {
		self::$data = null;
		delete_transient( self::TRANSIENT_KEY );
	}
}
