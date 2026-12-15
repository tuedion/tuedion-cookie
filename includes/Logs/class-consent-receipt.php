<?php
/**
 * Consent_Receipt class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Logs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Signs consent IDs, so that the log can tell whether a later record comes from the same browser.
 *
 * CookieConsent creates the consent ID in the browser. The server returns a receipt with the first
 * record of an ID, and the browser keeps it in the consent cookie. A later record for the same ID
 * without the correct receipt is still stored, but it is marked as not confirmed: the log must not
 * lose a withdrawal because a browser did not receive its receipt.
 */
final class Consent_Receipt {

	/**
	 * Create the receipt of a consent ID.
	 *
	 * @param string $consent_uuid Consent ID in lower case.
	 */
	public static function create( string $consent_uuid ): string {
		$message = 'tdcc-consent-receipt|' . get_current_blog_id() . '|' . $consent_uuid;
		return substr( hash_hmac( 'sha256', $message, wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Check the receipt of a consent ID.
	 *
	 * @param string $consent_uuid Consent ID in lower case.
	 * @param string $receipt      Receipt from the browser.
	 */
	public static function verify( string $consent_uuid, string $receipt ): bool {
		return '' !== $receipt && hash_equals( self::create( $consent_uuid ), $receipt );
	}
}
