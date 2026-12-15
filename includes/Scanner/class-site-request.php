<?php
/**
 * Site_Request class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTTP requests of the scanner. They go only to this site: the rule applies to the first address and to
 * every redirect target.
 */
final class Site_Request {

	/**
	 * Highest number of redirects that one request follows.
	 */
	private const MAX_REDIRECTS = 3;

	/**
	 * Longest answer that one request reads, in bytes.
	 */
	private const MAX_RESPONSE_SIZE = 5 * MB_IN_BYTES;

	/**
	 * Check whether a URL belongs to this site: same host and same port as the home URL.
	 * A change between http and https on the default ports is allowed.
	 *
	 * @param string $url Absolute URL.
	 */
	public static function is_own_url( string $url ): bool {
		$target = wp_parse_url( trim( $url ) );
		$home   = wp_parse_url( home_url() );
		if ( ! is_array( $target ) || ! is_array( $home ) || empty( $target['host'] ) || empty( $home['host'] ) ) {
			return false;
		}
		if ( isset( $target['user'] ) || isset( $target['pass'] ) ) {
			return false;
		}

		$target_port = self::get_port( $target );
		$home_port   = self::get_port( $home );
		if ( 0 === $target_port || 0 !== strcasecmp( $target['host'], $home['host'] ) ) {
			return false;
		}

		$default_ports = array( 80, 443 );
		return $target_port === $home_port
			|| ( in_array( $target_port, $default_ports, true ) && in_array( $home_port, $default_ports, true ) );
	}

	/**
	 * Send a GET request to this site and follow redirects only to this site.
	 *
	 * @param string               $url  Absolute URL.
	 * @param array<string, mixed> $args Optional. Arguments for wp_safe_remote_get(). Default empty array.
	 * @return array<string, mixed>|\WP_Error The last response, or an error.
	 */
	public static function get( string $url, array $args = array() ): array|\WP_Error {
		$args = array_merge( $args, array( 'redirection' => 0 ) );
		$args = array_merge( array( 'limit_response_size' => self::MAX_RESPONSE_SIZE ), $args );

		for ( $redirects = 0; $redirects <= self::MAX_REDIRECTS; $redirects++ ) {
			if ( ! self::is_own_url( $url ) ) {
				return new \WP_Error( 'tuedion_cookie_foreign_url', 'The scanner sends requests only to this site.' );
			}

			$response = wp_safe_remote_get( $url, $args );
			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = wp_remote_retrieve_header( $response, 'location' );
			$location = is_array( $location ) ? (string) end( $location ) : $location;
			if ( $code < 300 || $code >= 400 || '' === $location ) {
				return $response;
			}

			$url = \WP_Http::make_absolute_url( $location, $url );
		}

		return new \WP_Error( 'tuedion_cookie_too_many_redirects', 'Too many redirects.' );
	}

	/**
	 * Get the port of a parsed URL.
	 *
	 * @param array<string, int|string> $parts Result of wp_parse_url().
	 * @return int Port, or 0 when the scheme is not http or https.
	 */
	private static function get_port( array $parts ): int {
		$default = match ( strtolower( (string) ( $parts['scheme'] ?? '' ) ) ) {
			'http'  => 80,
			'https' => 443,
			default => 0,
		};
		return 0 === $default ? 0 : (int) ( $parts['port'] ?? $default );
	}
}
