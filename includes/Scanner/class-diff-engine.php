<?php
/**
 * Diff_Engine class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calculates deterministic diffs between two scanner runs.
 */
final class Diff_Engine {

	/**
	 * Compute differences between current scan findings and previous baseline findings.
	 *
	 * @param array<string, mixed>      $current_findings  Findings of the current scan.
	 * @param array<string, mixed>|null $previous_findings Optional. Findings of the previous scan. Default null (first scan).
	 * @return array<string, mixed>
	 */
	public static function compute( array $current_findings, ?array $previous_findings = null ): array {
		if ( null === $previous_findings || empty( $previous_findings ) ) {
			$curr_services = array_keys( (array) ( $current_findings['detected_services'] ?? array() ) );
			$curr_cookies  = self::extract_cookie_names( (array) ( $current_findings['detected_cookies'] ?? array() ) );
			$curr_unknowns = self::extract_unknown_identifiers( (array) ( $current_findings['unknown_resources'] ?? array() ) );

			return array(
				'has_changes'      => ! empty( $curr_services ) || ! empty( $curr_cookies ),
				'new_services'     => $curr_services,
				'removed_services' => array(),
				'new_cookies'      => $curr_cookies,
				'removed_cookies'  => array(),
				'new_unknowns'     => $curr_unknowns,
				'summary'          => sprintf(
					/* translators: 1: service count, 2: cookie count */
					__( 'Initial baseline: %1$d active services and %2$d cookies identified.', 'tuedion-cookie' ),
					count( $curr_services ),
					count( $curr_cookies )
				),
			);
		}

		$current_services  = array_keys( (array) ( $current_findings['detected_services'] ?? array() ) );
		$previous_services = array_keys( (array) ( $previous_findings['detected_services'] ?? array() ) );

		$new_services     = array_values( array_diff( $current_services, $previous_services ) );
		$removed_services = array_values( array_diff( $previous_services, $current_services ) );

		$current_cookies  = self::extract_cookie_names( (array) ( $current_findings['detected_cookies'] ?? array() ) );
		$previous_cookies = self::extract_cookie_names( (array) ( $previous_findings['detected_cookies'] ?? array() ) );

		$new_cookies     = array_values( array_diff( $current_cookies, $previous_cookies ) );
		$removed_cookies = array_values( array_diff( $previous_cookies, $current_cookies ) );

		$current_unknowns  = self::extract_unknown_identifiers( (array) ( $current_findings['unknown_resources'] ?? array() ) );
		$previous_unknowns = self::extract_unknown_identifiers( (array) ( $previous_findings['unknown_resources'] ?? array() ) );

		$new_unknowns = array_values( array_diff( $current_unknowns, $previous_unknowns ) );

		$has_changes = ! empty( $new_services ) || ! empty( $removed_services ) || ! empty( $new_cookies ) || ! empty( $removed_cookies ) || ! empty( $new_unknowns );

		$summary_parts = array();
		if ( ! empty( $new_services ) ) {
			/* translators: %d: count of new services */
			$summary_parts[] = sprintf( _n( '+%d new service', '+%d new services', count( $new_services ), 'tuedion-cookie' ), count( $new_services ) );
		}
		if ( ! empty( $removed_services ) ) {
			/* translators: %d: count of removed services */
			$summary_parts[] = sprintf( _n( '-%d removed service', '-%d removed services', count( $removed_services ), 'tuedion-cookie' ), count( $removed_services ) );
		}
		if ( ! empty( $new_cookies ) ) {
			/* translators: %d: count of new cookies */
			$summary_parts[] = sprintf( _n( '+%d new cookie', '+%d new cookies', count( $new_cookies ), 'tuedion-cookie' ), count( $new_cookies ) );
		}
		if ( ! empty( $removed_cookies ) ) {
			/* translators: %d: count of removed cookies */
			$summary_parts[] = sprintf( _n( '-%d removed cookie', '-%d removed cookies', count( $removed_cookies ), 'tuedion-cookie' ), count( $removed_cookies ) );
		}
		if ( ! empty( $new_unknowns ) ) {
			/* translators: %d: count of new unknown resources */
			$summary_parts[] = sprintf( _n( '+%d unknown resource', '+%d unknown resources', count( $new_unknowns ), 'tuedion-cookie' ), count( $new_unknowns ) );
		}

		$summary_text = $has_changes
			? implode( ', ', $summary_parts )
			: __( 'No tracker or cookie changes detected since previous scan.', 'tuedion-cookie' );

		return array(
			'has_changes'      => $has_changes,
			'new_services'     => $new_services,
			'removed_services' => $removed_services,
			'new_cookies'      => $new_cookies,
			'removed_cookies'  => $removed_cookies,
			'new_unknowns'     => $new_unknowns,
			'summary'          => $summary_text,
		);
	}

	/**
	 * Get the names from a list of cookie records.
	 *
	 * @param list<array<string, mixed>> $cookies Cookie records.
	 * @return list<string>
	 */
	private static function extract_cookie_names( array $cookies ): array {
		$names = array();
		foreach ( $cookies as $c ) {
			$name = (string) ( $c['name'] ?? '' );
			if ( '' !== $name && ! in_array( $name, $names, true ) ) {
				$names[] = $name;
			}
		}
		return $names;
	}

	/**
	 * Get the identifiers from a list of unknown resource records.
	 *
	 * @param list<array<string, mixed>> $resources Unknown resource records.
	 * @return list<string>
	 */
	private static function extract_unknown_identifiers( array $resources ): array {
		$ids = array();
		foreach ( $resources as $r ) {
			$id = (string) ( $r['identifier'] ?? $r['domain'] ?? '' );
			if ( '' !== $id && ! in_array( $id, $ids, true ) ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}
}
