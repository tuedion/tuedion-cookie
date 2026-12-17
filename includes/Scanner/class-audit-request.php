<?php
/**
 * Audit_Request class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner;

use Tuedion\CookieConsent\Integrations\Google\Consent_Mode_V2;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end page that the cookie scanner opens in a frame of the Categories screen.
 *
 * WordPress renders the page as a visitor who is not logged in. The frame has the sandbox attribute without
 * allow-same-origin, so scripts of the page cannot reach the admin screen, the cookies or the storage of the
 * administrator. scanner-client.js gives the page its own cookies and storage in memory.
 *
 * Only an administrator gets a signed audit address. The signature gives no rights: it only removes them.
 */
final class Audit_Request {

	private const QUERY_ARG = 'tdcc_audit';
	private const SCRIPT_ID = 'tdcc-scanner-client';

	/**
	 * Cookies of the login and of the admin screens. The scanner never reports them.
	 */
	public const PRIVATE_COOKIE_PREFIXES = array( 'wordpress_', 'wp-settings-' );

	/**
	 * The script element that print_client() printed on this page.
	 *
	 * @var string
	 */
	private static string $printed_tag = '';

	/**
	 * Prepare the request when it is an audit page. Runs on plugins_loaded, before the theme loads.
	 */
	public static function register(): void {
		if ( ! self::is_active() ) {
			return;
		}

		wp_set_current_user( 0 );

		// Cache and optimization plugins read these constants. A delayed script would be missing in the scan.
		foreach ( array( 'DONOTCACHEPAGE', 'DONOTROCKETOPTIMIZE' ) as $constant ) {
			if ( ! defined( $constant ) ) {
				define( $constant, true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- Names that cache plugins define.
			}
		}

		add_action( 'send_headers', 'nocache_headers' );
		// The client must run before every other script, because they would find no cookies and no storage.
		add_action( 'wp_head', array( self::class, 'print_client' ), PHP_INT_MIN );
		add_filter( 'wp_template_enhancement_output_buffer', array( self::class, 'filter_buffered_html' ), 101 );
	}

	/**
	 * Check whether this request is a front-end page with a valid audit signature.
	 */
	public static function is_active(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The value is a signature and is checked below.
		$token = isset( $_GET[ self::QUERY_ARG ] ) && is_string( $_GET[ self::QUERY_ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) : '';
		if ( '' === $token || is_admin() || wp_doing_ajax() ) {
			return false;
		}

		$parts = explode( '-', $token );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || (int) $parts[0] < time() ) {
			return false;
		}
		return hash_equals( self::sign( $parts[0] ), $parts[1] );
	}

	/**
	 * Get the signed query parameter for an audit address. It is valid for one hour.
	 *
	 * @return string For example "tdcc_audit=1765800000-0123456789abcdef".
	 */
	public static function get_query_param(): string {
		$expires = (string) ( time() + HOUR_IN_SECONDS );
		return self::QUERY_ARG . '=' . $expires . '-' . self::sign( $expires );
	}

	/**
	 * Remove the audit parameter from a URL, for storage and display.
	 *
	 * @param string $url URL with or without the parameter.
	 */
	public static function remove_from_url( string $url ): string {
		return remove_query_arg( self::QUERY_ARG, $url );
	}

	/**
	 * Print the scanner client as the first script of wp_head().
	 */
	public static function print_client(): void {
		$attributes        = self::get_client_attributes();
		self::$printed_tag = wp_get_script_tag( $attributes );
		wp_print_script_tag( $attributes );
	}

	/**
	 * Move the scanner client before the first script of the page and add the cookies that the server set
	 * after wp_head().
	 *
	 * @param string $html Full page HTML from the core output buffer.
	 */
	public static function filter_buffered_html( string $html ): string {
		if ( '' === self::$printed_tag ) {
			return $html;
		}
		$html = str_replace( self::$printed_tag, wp_get_script_tag( self::get_client_attributes() ), $html );
		return Consent_Mode_V2::move_script_first( $html, self::SCRIPT_ID );
	}

	/**
	 * Attributes of the script element of the scanner client, with its settings.
	 *
	 * @return array<string, string>
	 */
	private static function get_client_attributes(): array {
		$path     = TUEDION_COOKIE_PATH . 'assets/public/js/scanner-client.js';
		$settings = Repository::get_settings();
		$admin    = wp_parse_url( admin_url() );
		$cookie   = (string) ( $settings['cookie']['name'] ?? 'cc_cookie' );
		$consent  = Consent_Mode_V2::get_existing_cookie_consent( $cookie, (int) ( $settings['revision'] ?? 1 ) );
		if ( null !== $consent ) {
			// The receipt of the consent log stays out of the page.
			$consent['data'] = null;
		}
		$config = array(
			'cookieNames'   => self::get_cookie_names(),
			'consentCookie' => $cookie,
			'consent'       => $consent,
			'adminOrigin'   => ( $admin['scheme'] ?? 'http' ) . '://' . ( $admin['host'] ?? '' ) . ( isset( $admin['port'] ) ? ':' . $admin['port'] : '' ),
		);

		return array(
			'id'                => self::SCRIPT_ID,
			'src'               => add_query_arg( 'ver', is_readable( $path ) ? (string) filemtime( $path ) : TUEDION_COOKIE_VERSION, TUEDION_COOKIE_URL . 'assets/public/js/scanner-client.js' ),
			'data-cfasync'      => 'false',
			'data-tdcc-audit'   => (string) wp_json_encode( $config ),
			'data-rocketignore' => 'true',
		);
	}

	/**
	 * Names of the cookies that the browser sent and that the server sets on this page. Never values.
	 * The page itself cannot read them, because its frame has no access to the cookies of the site.
	 *
	 * @return list<string>
	 */
	private static function get_cookie_names(): array {
		// The raw header keeps names such as "example.id", which PHP changes in its cookie array.
		$raw_header = isset( $_SERVER['HTTP_COOKIE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_COOKIE'] ) ) : '';
		$pairs      = explode( ';', $raw_header );
		foreach ( headers_list() as $header ) {
			if ( 0 === stripos( $header, 'set-cookie:' ) ) {
				$pairs[] = explode( ';', substr( $header, 11 ) )[0];
			}
		}

		$names = array();
		foreach ( $pairs as $pair ) {
			$name = trim( explode( '=', $pair )[0] );
			if ( 1 === preg_match( '/^[A-Za-z0-9!#$%&\'*+.^_`|~-]{1,100}$/', $name ) && ! self::is_private_cookie( $name ) ) {
				$names[ $name ] = true;
			}
		}
		return array_map( 'strval', array_slice( array_keys( $names ), 0, 100 ) );
	}

	/**
	 * Check whether a cookie belongs to the login or to the admin screens.
	 *
	 * @param string $name Cookie name.
	 */
	public static function is_private_cookie( string $name ): bool {
		foreach ( self::PRIVATE_COOKIE_PREFIXES as $prefix ) {
			if ( str_starts_with( $name, $prefix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sign the end of the validity period.
	 *
	 * @param string $expires Unix time.
	 */
	private static function sign( string $expires ): string {
		return substr( hash_hmac( 'sha256', 'tdcc_audit|' . $expires, wp_salt( 'nonce' ) ), 0, 32 );
	}
}
