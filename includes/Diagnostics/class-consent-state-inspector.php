<?php
/**
 * Consent_State_Inspector class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Integrations\Google\Gcm_Mapping;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Consent State Inspector.
 * Inspects and evaluates the current visitor's consent cookie, revision freshness,
 * and active Google Consent Mode signal states.
 */
final class Consent_State_Inspector {

	public const COOKIE_NAME = 'cc_cookie';

	/**
	 * Inspect current visitor consent state.
	 *
	 * @return array{
	 *     has_cookie: bool,
	 *     raw_cookie: string,
	 *     consent_uuid: string,
	 *     accepted_categories: list<string>,
	 *     accepted_services: list<string>,
	 *     revision: int,
	 *     is_revision_current: bool,
	 *     gcm_signals: array<string, string>
	 * }
	 */
	public static function inspect(): array {
		$settings         = Repository::get_settings();
		$current_revision = (int) ( $settings['revision'] ?? 1 );
		$cookie_name      = isset( $settings['cookie']['name'] ) ? (string) $settings['cookie']['name'] : self::COOKIE_NAME;

		$raw_cookie = isset( $_COOKIE[ $cookie_name ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ $cookie_name ] ) ) : '';

		$accepted_categories = array();
		$accepted_services   = array();
		$consent_uuid        = '';
		$cookie_revision     = 0;

		if ( '' !== $raw_cookie ) {
			$decoded = json_decode( stripslashes( $raw_cookie ), true );
			if ( is_array( $decoded ) ) {
				$accepted_categories = (array) ( $decoded['categories'] ?? array() );
				// The cookie is visitor input: keep the ID only when it is a UUID.
				$raw_uuid        = (string) ( $decoded['consentId'] ?? '' );
				$consent_uuid    = 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $raw_uuid ) ? strtolower( $raw_uuid ) : '';
				$cookie_revision = (int) ( $decoded['revision'] ?? 0 );

				// CookieConsent 3.x stores services as an object: category name to a list of service names.
				$raw_services = $decoded['services'] ?? array();
				if ( is_array( $raw_services ) ) {
					foreach ( $raw_services as $cat_services ) {
						if ( is_array( $cat_services ) ) {
							foreach ( $cat_services as $svc ) {
								if ( is_string( $svc ) ) {
									$accepted_services[] = $svc;
								}
							}
						} elseif ( is_string( $cat_services ) ) {
							$accepted_services[] = $cat_services;
						}
					}
				}
			}
		}

		// Calculate GCM signal states.
		$gcm_settings = $settings['gcm'] ?? array();
		$mapping      = Gcm_Mapping::get_active_mapping( $gcm_settings );
		$gcm_signals  = array();

		foreach ( Gcm_Mapping::ALL_SIGNALS as $signal ) {
			$cat = $mapping[ $signal ] ?? 'marketing';
			if ( 'necessary' === $cat ) {
				$gcm_signals[ $signal ] = 'granted';
			} elseif ( ! empty( $accepted_categories ) && in_array( $cat, $accepted_categories, true ) ) {
				$gcm_signals[ $signal ] = 'granted';
			} else {
				$gcm_signals[ $signal ] = 'denied';
			}
		}

		return array(
			'has_cookie'          => '' !== $raw_cookie,
			'raw_cookie'          => $raw_cookie,
			'consent_uuid'        => $consent_uuid,
			'accepted_categories' => array_values( array_map( 'strval', $accepted_categories ) ),
			'accepted_services'   => array_values( array_map( 'strval', $accepted_services ) ),
			'revision'            => $cookie_revision,
			'is_revision_current' => '' !== $raw_cookie && ( $cookie_revision === $current_revision ),
			'gcm_signals'         => $gcm_signals,
		);
	}
}
