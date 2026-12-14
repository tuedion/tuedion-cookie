<?php
/**
 * Scan_Repository class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persistent Storage & History Repository for Tuedion Cookie Scanner.
 * Guarantees non-autoloaded options and protects manual administrator overrides.
 */
final class Scan_Repository {

	public const OPTION_LATEST    = 'tdcc_scanner_results';
	public const OPTION_HISTORY   = 'tdcc_scan_history';
	public const OPTION_OVERRIDES = 'tdcc_scanner_manual_overrides';
	public const MAX_HISTORY_RUNS = 10;

	/**
	 * Persist a completed or in-progress scan run.
	 *
	 * @param Scan_Model $scan Scan run.
	 */
	public static function save_scan( Scan_Model $scan ): void {
		$scan_array = $scan->to_array();

		// 1. Save latest scan results (non-autoloaded)
		update_option( self::OPTION_LATEST, $scan_array, false );

		// 2. Append to scan history if completed or failed
		if ( in_array( $scan->status, array( Scan_Model::STATUS_COMPLETED, Scan_Model::STATUS_FAILED ), true ) ) {
			$history = self::get_history( self::MAX_HISTORY_RUNS );

			// Prepend new scan.
			array_unshift(
				$history,
				array(
					'id'               => $scan->id,
					'mode'             => $scan->mode,
					'status'           => $scan->status,
					'started_at'       => $scan->started_at,
					'completed_at'     => $scan->completed_at,
					'duration_seconds' => $scan->duration_seconds,
					'urls_scanned'     => count( $scan->scanned_urls ),
					'services_count'   => count( $scan->detected_services ),
					'cookies_count'    => count( $scan->detected_cookies ),
					'unknown_count'    => count( $scan->unknown_resources ),
					'diff_summary'     => $scan->diff['summary'] ?? '',
					'has_changes'      => ! empty( $scan->diff['has_changes'] ),
				)
			);

			// Keep max history.
			if ( count( $history ) > self::MAX_HISTORY_RUNS ) {
				$history = array_slice( $history, 0, self::MAX_HISTORY_RUNS );
			}

			update_option( self::OPTION_HISTORY, $history, false );
		}
	}

	/**
	 * Retrieve the latest scan run.
	 */
	public static function get_latest_scan(): ?Scan_Model {
		$raw = get_option( self::OPTION_LATEST, null );
		if ( ! is_array( $raw ) || empty( $raw['id'] ) ) {
			return null;
		}

		return Scan_Model::from_array( $raw );
	}

	/**
	 * Retrieve scan history entries.
	 *
	 * @param int $limit Optional. Maximum number of entries. Default 10.
	 * @return list<array<string, mixed>>
	 */
	public static function get_history( int $limit = 10 ): array {
		$history = get_option( self::OPTION_HISTORY, array() );
		if ( ! is_array( $history ) ) {
			return array();
		}

		return array_slice( $history, 0, $limit );
	}

	/**
	 * Clear all recorded scan history.
	 */
	public static function clear_history(): void {
		delete_option( self::OPTION_HISTORY );
	}

	/**
	 * Retrieve manual overrides defined by the administrator.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_manual_overrides(): array {
		$overrides = get_option( self::OPTION_OVERRIDES, array() );
		return is_array( $overrides ) ? $overrides : array();
	}

	/**
	 * Save a manual override for a service or unknown resource.
	 *
	 * @param string               $key Resource or service identifier.
	 * @param array<string, mixed> $override_data e.g. ['action' => 'ignore', 'category' => 'analytics', 'notes' => '...'].
	 */
	public static function set_manual_override( string $key, array $override_data ): void {
		$key = sanitize_key( $key );
		if ( '' === $key ) {
			return;
		}

		$overrides         = self::get_manual_overrides();
		$overrides[ $key ] = array_merge(
			$overrides[ $key ] ?? array(),
			$override_data,
			array(
				'updated_at' => current_time( 'mysql' ),
			)
		);

		update_option( self::OPTION_OVERRIDES, $overrides, false );
	}

	/**
	 * Remove a manual override.
	 *
	 * @param string $key Resource or service identifier.
	 */
	public static function remove_manual_override( string $key ): void {
		$key       = sanitize_key( $key );
		$overrides = self::get_manual_overrides();
		if ( isset( $overrides[ $key ] ) ) {
			unset( $overrides[ $key ] );
			update_option( self::OPTION_OVERRIDES, $overrides, false );
		}
	}

	/**
	 * Apply manual administrator overrides onto detected findings.
	 *
	 * @param array<string, mixed>       $detected_services Detected services by ID.
	 * @param list<array<string, mixed>> $unknown_resources Unknown resource records.
	 * @return array{services: array<string, mixed>, unknowns: list<array<string, mixed>>}
	 */
	public static function apply_manual_overrides( array $detected_services, array $unknown_resources ): array {
		$overrides = self::get_manual_overrides();
		if ( empty( $overrides ) ) {
			return array(
				'services' => $detected_services,
				'unknowns' => $unknown_resources,
			);
		}

		// Apply to detected services.
		foreach ( $detected_services as $s_id => &$svc ) {
			if ( isset( $overrides[ $s_id ] ) ) {
				$ov = $overrides[ $s_id ];
				if ( ! empty( $ov['category'] ) ) {
					$svc['category']        = sanitize_key( $ov['category'] );
					$svc['manual_override'] = true;
				}
				if ( ! empty( $ov['name'] ) ) {
					$svc['name'] = sanitize_text_field( $ov['name'] );
				}
			}
		}
		unset( $svc );

		// Apply to unknown resources (filter ignored or mapped).
		$clean_unknowns = array();
		foreach ( $unknown_resources as $res ) {
			$id = sanitize_key( (string) ( $res['identifier'] ?? $res['domain'] ?? '' ) );
			if ( isset( $overrides[ $id ] ) ) {
				$ov = $overrides[ $id ];
				if ( ! empty( $ov['action'] ) && 'ignore' === $ov['action'] ) {
					continue; // Skipped per admin choice.
				}
			}
			$clean_unknowns[] = $res;
		}

		return array(
			'services' => $detected_services,
			'unknowns' => $clean_unknowns,
		);
	}
}
