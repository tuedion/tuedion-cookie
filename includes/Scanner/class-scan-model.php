<?php
/**
 * Scan_Model class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Type-safe Data Model for a Scanner Execution Run.
 */
final class Scan_Model {

	public const MODE_QUICK = 'quick';
	public const MODE_SMART = 'smart';
	public const MODE_FULL  = 'full';

	public const STATUS_PENDING   = 'pending';
	public const STATUS_RUNNING   = 'running';
	public const STATUS_COMPLETED = 'completed';
	public const STATUS_FAILED    = 'failed';

	/**
	 * Allowed scan run identifier format: "scan_" followed by lowercase letters and digits.
	 */
	public const ID_PATTERN = '/^scan_[a-z0-9]{6,32}$/';

	/**
	 * Generate a new scan run identifier that matches ID_PATTERN.
	 */
	public static function generate_id(): string {
		return 'scan_' . strtolower( wp_generate_password( 12, false, false ) );
	}

	/**
	 * Return a valid identifier: the stored one if it matches ID_PATTERN, else a new one.
	 * Older versions stored mixed-case identifiers, so the value is lowercased before the check.
	 *
	 * @param mixed $id Stored identifier.
	 */
	public static function normalize_id( mixed $id ): string {
		$candidate = is_string( $id ) ? strtolower( trim( $id ) ) : '';
		return preg_match( self::ID_PATTERN, $candidate ) === 1 ? $candidate : self::generate_id();
	}

	/**
	 * Create a scan run.
	 *
	 * @param string                     $id                Unique scan run identifier (e.g. 'scan_65f8a...').
	 * @param string                     $mode              One of Scan_Model::MODE_*.
	 * @param string                     $status            One of Scan_Model::STATUS_*.
	 * @param string                     $started_at        ISO 8601 or formatted date string.
	 * @param string|null                $completed_at      Completion timestamp or null if running.
	 * @param int                        $duration_seconds  Scan execution duration in seconds.
	 * @param string[]                   $discovered_urls   List of all URLs discovered during planning.
	 * @param string[]                   $scanned_urls      List of URLs successfully crawled.
	 * @param string[]                   $failed_urls       List of URLs that encountered errors.
	 * @param array<string, mixed>       $detected_services Map of detected service records.
	 * @param list<array<string, mixed>> $detected_cookies  List of discovered cookie records.
	 * @param list<array<string, mixed>> $unknown_resources List of unidentified external resources.
	 * @param array<string, mixed>       $diff              Differences compared to the preceding scan run.
	 * @param array<string, mixed>       $settings          Configuration options used for this scan run.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $mode = self::MODE_QUICK,
		public string $status = self::STATUS_PENDING,
		public readonly string $started_at = '',
		public ?string $completed_at = null,
		public int $duration_seconds = 0,
		public array $discovered_urls = array(),
		public array $scanned_urls = array(),
		public array $failed_urls = array(),
		public array $detected_services = array(),
		public array $detected_cookies = array(),
		public array $unknown_resources = array(),
		public array $diff = array(),
		public array $settings = array()
	) {
	}

	/**
	 * Create a Scan_Model instance from an array representation.
	 *
	 * @param array<string, mixed> $data Scan data, as returned by to_array().
	 */
	public static function from_array( array $data ): self {
		$raw_discovered   = (array) ( $data['discovered_urls'] ?? array() );
		$clean_discovered = array();
		foreach ( $raw_discovered as $u ) {
			if ( is_string( $u ) ) {
				$clean = esc_url_raw( trim( $u ) );
				if ( '' !== $clean ) {
					$clean_discovered[] = $clean;
				}
			}
		}

		$raw_scanned   = (array) ( $data['scanned_urls'] ?? array() );
		$clean_scanned = array();
		foreach ( $raw_scanned as $u ) {
			if ( is_string( $u ) ) {
				$clean = esc_url_raw( trim( $u ) );
				if ( '' !== $clean ) {
					$clean_scanned[] = $clean;
				}
			}
		}

		$raw_settings   = (array) ( $data['settings'] ?? array() );
		$clean_settings = array();
		foreach ( $raw_settings as $k => $v ) {
			$ck = sanitize_key( (string) $k );
			if ( '' === $ck ) {
				continue;
			}
			if ( is_bool( $v ) ) {
				$clean_settings[ $ck ] = $v;
			} elseif ( is_numeric( $v ) ) {
				$clean_settings[ $ck ] = (int) $v;
			} elseif ( is_string( $v ) ) {
				$clean_settings[ $ck ] = sanitize_text_field( $v );
			}
		}

		return new self(
			id: self::normalize_id( $data['id'] ?? null ),
			mode: sanitize_key( (string) ( $data['mode'] ?? self::MODE_QUICK ) ),
			status: sanitize_key( (string) ( $data['status'] ?? self::STATUS_COMPLETED ) ),
			started_at: sanitize_text_field( (string) ( $data['started_at'] ?? current_time( 'mysql' ) ) ),
			completed_at: isset( $data['completed_at'] ) ? sanitize_text_field( (string) $data['completed_at'] ) : null,
			duration_seconds: max( 0, (int) ( $data['duration_seconds'] ?? 0 ) ),
			discovered_urls: $clean_discovered,
			scanned_urls: $clean_scanned,
			failed_urls: (array) ( $data['failed_urls'] ?? array() ),
			detected_services: (array) ( $data['detected_services'] ?? array() ),
			detected_cookies: (array) ( $data['detected_cookies'] ?? array() ),
			unknown_resources: (array) ( $data['unknown_resources'] ?? array() ),
			diff: (array) ( $data['diff'] ?? array() ),
			settings: $clean_settings
		);
	}

	/**
	 * Serialize to array for storage in wp_options or JSON transport.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'                => $this->id,
			'mode'              => $this->mode,
			'status'            => $this->status,
			'started_at'        => $this->started_at,
			'completed_at'      => $this->completed_at,
			'duration_seconds'  => $this->duration_seconds,
			'discovered_urls'   => $this->discovered_urls,
			'scanned_urls'      => $this->scanned_urls,
			'failed_urls'       => $this->failed_urls,
			'detected_services' => $this->detected_services,
			'detected_cookies'  => $this->detected_cookies,
			'unknown_resources' => $this->unknown_resources,
			'diff'              => $this->diff,
			'settings'          => $this->settings,
			'stats'             => array(
				'urls_discovered' => count( $this->discovered_urls ),
				'urls_scanned'    => count( $this->scanned_urls ),
				'urls_failed'     => count( $this->failed_urls ),
				'service_count'   => count( $this->detected_services ),
				'cookie_count'    => count( $this->detected_cookies ),
				'unknown_count'   => count( $this->unknown_resources ),
				'new_count'       => count( $this->diff['new_services'] ?? array() ) + count( $this->diff['new_cookies'] ?? array() ),
			),
		);
	}
}
