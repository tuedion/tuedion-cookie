<?php
/**
 * Cookie_Database_Loader class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads and compiles the Open Cookie Database snapshot into high-speed lookup indexes.
 */
final class Cookie_Database_Loader {

	/**
	 * Load raw JSON snapshot and parse into indexed exact and wildcard collections.
	 *
	 * @param string $json_path Path to the local JSON file.
	 * @return array{exact: array<string, array<string, mixed>>, wildcard: list<array<string, mixed>>, metadata: array<string, mixed>}
	 */
	public static function load( string $json_path ): array {
		$result = array(
			'exact'    => array(),
			'wildcard' => array(),
			'metadata' => array(
				'source'        => 'Open Cookie Database',
				'records_count' => 0,
				'loaded_at'     => time(),
			),
		);

		if ( ! is_readable( $json_path ) ) {
			return $result;
		}

		// Local read-only file: core JSON reader, no WP_Filesystem credentials needed on the front end.
		$records = wp_json_file_decode( $json_path, array( 'associative' => true ) );
		if ( ! is_array( $records ) ) {
			return $result;
		}

		$exact    = array();
		$wildcard = array();

		// Two formats are supported: a flat list of cookie records, and a dictionary of vendor name to a list of cookie records.
		foreach ( $records as $key => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$items_to_process = array();
			if ( isset( $entry[0] ) && is_array( $entry[0] ) ) {
				$vendor = sanitize_text_field( (string) $key );
				foreach ( $entry as $sub ) {
					if ( is_array( $sub ) ) {
						$items_to_process[] = array(
							'name'        => (string) ( $sub['cookie'] ?? $sub['name'] ?? '' ),
							'provider'    => (string) ( $sub['dataController'] ?? $sub['provider'] ?? $vendor ),
							'category'    => (string) ( $sub['category'] ?? 'analytics' ),
							'domain'      => (string) ( $sub['domain'] ?? '' ),
							'wildcard'    => ( ! empty( $sub['wildcardMatch'] ) && '1' === (string) $sub['wildcardMatch'] ) || ! empty( $sub['wildcard'] ),
							'description' => (string) ( $sub['description'] ?? '' ),
							'retention'   => (string) ( $sub['retentionPeriod'] ?? $sub['retention'] ?? 'Session' ),
							'controller'  => (string) ( $sub['dataController'] ?? $sub['controller'] ?? $vendor ),
							'privacy_url' => (string) ( $sub['privacyLink'] ?? $sub['privacy_url'] ?? '' ),
						);
					}
				}
			} else {
				$items_to_process[] = $entry;
			}

			foreach ( $items_to_process as $item ) {
				$raw_name = (string) ( $item['name'] ?? $item['cookie'] ?? '' );
				$name     = trim( $raw_name );
				if ( '' === $name ) {
					continue;
				}

				$is_wildcard = ! empty( $item['wildcard'] )
					|| ( ! empty( $item['wildcardMatch'] ) && '1' === (string) $item['wildcardMatch'] )
					|| str_contains( $name, '*' );

				$normalized = array(
					'name'        => $name,
					'provider'    => sanitize_text_field( (string) ( $item['provider'] ?? $item['dataController'] ?? 'Unknown Provider' ) ),
					'category'    => self::normalize_category( (string) ( $item['category'] ?? 'analytics' ) ),
					'domain'      => sanitize_text_field( (string) ( $item['domain'] ?? '' ) ),
					'wildcard'    => $is_wildcard,
					'description' => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
					'retention'   => sanitize_text_field( (string) ( $item['retention'] ?? $item['retentionPeriod'] ?? 'Session' ) ),
					'controller'  => sanitize_text_field( (string) ( $item['controller'] ?? $item['dataController'] ?? '' ) ),
					'privacy_url' => esc_url_raw( (string) ( $item['privacy_url'] ?? $item['privacyLink'] ?? '' ) ),
				);

				if ( $is_wildcard ) {
					// Prepare regex pattern for fast matching.
					// The Open Cookie Database marks the start of a name with a flag: "_ga_" stands for "_ga_*".
					// A short start without a separator at its end, such as "cap", would match cookies of other services.
					$is_prefix                   = ! str_contains( $name, '*' ) && 1 === preg_match( '/^(?:.{2,}[^A-Za-z0-9]|.{6,})$/', $name );
					$normalized['pattern']       = $is_prefix ? $name . '*' : $name;
					$escaped                     = preg_quote( $normalized['pattern'], '/' );
					$regex                       = '/^' . str_replace( '\\*', '.*', $escaped ) . '$/i';
					$normalized['pattern_regex'] = $regex;
					$wildcard[]                  = $normalized;
				} else {
					$exact[ strtolower( $name ) ] = $normalized;
				}
			}
		}

		// Check for sibling metadata.json.
		$meta_path = dirname( $json_path ) . '/metadata.json';
		$meta      = array();
		if ( is_readable( $meta_path ) ) {
			$meta_decoded = wp_json_file_decode( $meta_path, array( 'associative' => true ) );
			if ( is_array( $meta_decoded ) ) {
				$meta = $meta_decoded;
			}
		}

		// "_ga_*" must find its own record before a shorter pattern does.
		usort( $wildcard, static fn( array $a, array $b ): int => strlen( $b['name'] ) <=> strlen( $a['name'] ) );

		$result['exact']    = $exact;
		$result['wildcard'] = $wildcard;
		$result['metadata'] = array_merge(
			$result['metadata'],
			$meta,
			array(
				'records_count' => count( $exact ) + count( $wildcard ),
			)
		);

		return $result;
	}

	/**
	 * Map vendor category terms to standard Orest Bida CookieConsent categories.
	 *
	 * @param string $cat Category term from the cookie database.
	 * @return string
	 */
	public static function normalize_category( string $cat ): string {
		$c = strtolower( trim( $cat ) );
		return match ( $c ) {
			'strictly necessary', 'essential', 'necessary', 'security' => 'necessary',
			'functional', 'functionality', 'preferences'               => 'functionality',
			'analytics', 'performance', 'statistics', 'measurement'   => 'analytics',
			'marketing', 'advertising', 'targeting', 'advertisement'   => 'marketing',
			default                                                    => 'analytics',
		};
	}
}
