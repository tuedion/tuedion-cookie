<?php
/**
 * Client_Ip class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Logs;

use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the visitor IP address for the rate limit and the masked address in the consent log.
 *
 * A visitor can send any header. A header is therefore read only when the site owner selects it
 * and the request comes from an address in the trusted proxy list. The default is off.
 */
final class Client_Ip {

	/**
	 * Headers that the site owner can select: setting value => $_SERVER key.
	 */
	public const HEADERS = array(
		'cf-connecting-ip' => 'HTTP_CF_CONNECTING_IP',
		'x-real-ip'        => 'HTTP_X_REAL_IP',
		'x-forwarded-for'  => 'HTTP_X_FORWARDED_FOR',
	);

	/**
	 * Highest number of trusted proxy ranges that the settings keep.
	 */
	public const MAX_PROXIES = 100;

	/**
	 * Shortest prefix lengths that the trusted proxy list accepts. A wider range would trust
	 * a large part of the internet and make the header forgeable.
	 */
	private const MIN_PREFIX_IPV4 = 8;
	private const MIN_PREFIX_IPV6 = 16;

	/**
	 * Get the visitor IP address of the current request.
	 */
	public static function get(): string {
		$settings = Repository::get_settings();
		$logging  = is_array( $settings['logging'] ?? null ) ? $settings['logging'] : array();
		$header   = (string) ( $logging['client_ip_header'] ?? '' );
		$proxies  = is_array( $logging['trusted_proxies'] ?? null ) ? $logging['trusted_proxies'] : array();

		/**
		 * Filters the IP addresses and CIDR ranges of the proxies whose client IP header is trusted.
		 *
		 * The list has an effect only when a client IP header is selected in the settings.
		 *
		 * @param array<int, string> $proxies IP addresses and CIDR ranges.
		 */
		$proxies = self::sanitize_proxies( (array) apply_filters( 'tuedion_cookie_trusted_proxies', $proxies ) );

		$remote_addr  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$server_key   = self::HEADERS[ $header ] ?? '';
		$header_value = '' !== $server_key && isset( $_SERVER[ $server_key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $server_key ] ) ) : '';

		return self::resolve( $remote_addr, $header_value, $proxies );
	}

	/**
	 * Check whether this request came through a proxy whose address counts as the visitor.
	 *
	 * All visitors then share one request limit. The check is for the Diagnostics screen: it finds a proxy
	 * header that names another address than the direct connection, while no header is selected.
	 */
	public static function is_behind_unknown_proxy(): bool {
		$settings = Repository::get_settings();
		if ( '' !== (string) ( $settings['logging']['client_ip_header'] ?? '' ) ) {
			return false;
		}

		$remote_addr = self::normalize( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$forwarded   = array();
		foreach ( self::HEADERS as $server_key ) {
			$value     = isset( $_SERVER[ $server_key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $server_key ] ) ) : '';
			$forwarded = array_merge( $forwarded, array_filter( array_map( array( self::class, 'normalize' ), explode( ',', $value ) ) ) );
		}
		return array() !== $forwarded && ! in_array( $remote_addr, $forwarded, true );
	}

	/**
	 * Get the visitor IP address without its last part (IPv4 /24, IPv6 /64).
	 */
	public static function get_anonymized(): string {
		return wp_privacy_anonymize_ip( self::get() );
	}

	/**
	 * Select the visitor address from the connection address and the header value.
	 *
	 * The header is read from right to left, because each proxy adds the address it saw at the
	 * end. The first address that is not a trusted proxy is the visitor. Everything to the left
	 * of it was sent by the visitor and is not used.
	 *
	 * @param string             $remote_addr Address of the direct connection.
	 * @param string             $header_value Value of the selected header. An empty string when there is none.
	 * @param array<int, string> $proxies      Trusted IP addresses and CIDR ranges.
	 */
	public static function resolve( string $remote_addr, string $header_value, array $proxies ): string {
		$current = self::normalize( $remote_addr );
		if ( '' === $current ) {
			return '127.0.0.1';
		}

		if ( '' === $header_value || ! self::is_trusted( $current, $proxies ) ) {
			return $current;
		}

		foreach ( array_reverse( explode( ',', $header_value ) ) as $entry ) {
			$ip = self::normalize( $entry );
			if ( '' === $ip ) {
				break;
			}

			$current = $ip;
			if ( ! self::is_trusted( $ip, $proxies ) ) {
				break;
			}
		}

		return $current;
	}

	/**
	 * Keep the valid IP addresses and CIDR ranges of a list.
	 *
	 * @param array<mixed> $raw Values from the settings form, an import or the filter.
	 * @return list<string>
	 */
	public static function sanitize_proxies( array $raw ): array {
		$clean = array();

		foreach ( $raw as $value ) {
			if ( ! is_string( $value ) ) {
				continue;
			}

			$parts  = explode( '/', trim( $value ), 2 );
			$ip     = self::normalize( $parts[0] );
			$is_ip6 = str_contains( $ip, ':' );
			if ( '' === $ip ) {
				continue;
			}

			if ( ! isset( $parts[1] ) ) {
				$clean[] = $ip;
				continue;
			}

			$prefix = ctype_digit( $parts[1] ) ? (int) $parts[1] : -1;
			$min    = $is_ip6 ? self::MIN_PREFIX_IPV6 : self::MIN_PREFIX_IPV4;
			$max    = $is_ip6 ? 128 : 32;
			if ( $prefix >= $min && $prefix <= $max ) {
				$clean[] = $ip . '/' . $prefix;
			}
		}

		return array_slice( array_values( array_unique( $clean ) ), 0, self::MAX_PROXIES );
	}

	/**
	 * Check whether an address is in the trusted proxy list.
	 *
	 * @param string             $ip      Normalized IP address.
	 * @param array<int, string> $proxies Trusted IP addresses and CIDR ranges.
	 */
	private static function is_trusted( string $ip, array $proxies ): bool {
		foreach ( $proxies as $range ) {
			if ( self::in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check whether an address is in a CIDR range. A range without a prefix is one address.
	 *
	 * @param string $ip    Normalized IP address.
	 * @param string $range IP address or CIDR range from sanitize_proxies().
	 */
	private static function in_range( string $ip, string $range ): bool {
		$parts   = explode( '/', $range, 2 );
		$address = inet_pton( $ip );
		$network = inet_pton( $parts[0] );
		if ( false === $address || false === $network || strlen( $address ) !== strlen( $network ) ) {
			return false;
		}

		$bits       = isset( $parts[1] ) ? (int) $parts[1] : strlen( $network ) * 8;
		$full_bytes = intdiv( $bits, 8 );
		if ( substr( $address, 0, $full_bytes ) !== substr( $network, 0, $full_bytes ) ) {
			return false;
		}

		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}

		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $address[ $full_bytes ] ) & $mask ) === ( ord( $network[ $full_bytes ] ) & $mask );
	}

	/**
	 * Return the canonical form of an IP address, or an empty string when it is not valid.
	 *
	 * Some proxies add a port ("192.0.2.1:443", "[2001:db8::1]:443"). An IPv4 address mapped to
	 * IPv6 ("::ffff:192.0.2.1") becomes the IPv4 address.
	 *
	 * @param string $value Raw address.
	 */
	private static function normalize( string $value ): string {
		$value = trim( $value );
		if ( 1 === preg_match( '/^\[([0-9a-f:.]+)\](?::\d+)?$/i', $value, $match )
			|| 1 === preg_match( '/^(\d+\.\d+\.\d+\.\d+):\d+$/', $value, $match )
		) {
			$value = $match[1];
		}
		if ( 1 === preg_match( '/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $value, $match ) ) {
			$value = $match[1];
		}

		if ( false === filter_var( $value, FILTER_VALIDATE_IP ) ) {
			return '';
		}

		return (string) inet_ntop( (string) inet_pton( $value ) );
	}
}
