<?php
/**
 * Unknown_Resource_Detector class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner\Detection;

use Tuedion\CookieConsent\Database\Cookie_Database;
use Tuedion\CookieConsent\Integrations\Service_Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects, fingerprints, catalogs, and manages unknown external trackers, scripts, and cookies.
 */
final class Unknown_Resource_Detector {

	public const OPTION_KEY = 'tdcc_scanner_unknown_resources';

	public const STATUS_PENDING    = 'pending';
	public const STATUS_IGNORED    = 'ignored';
	public const STATUS_CLASSIFIED = 'classified';

	public const TYPE_SCRIPT  = 'script';
	public const TYPE_IFRAME  = 'iframe';
	public const TYPE_PIXEL   = 'pixel';
	public const TYPE_COOKIE  = 'cookie';
	public const TYPE_NETWORK = 'network';

	/**
	 * Inspect an external resource and register it as unknown if not present in registries.
	 *
	 * @param string $type One of self::TYPE_*.
	 * @param string $identifier URL, cookie name, or request endpoint.
	 * @param string $first_found_url Page URL where detected.
	 * @param string $domain Hostname or domain.
	 * @return array<string, mixed>|null Returns resource record if registered as unknown, or null if known
	 */
	public function inspect_and_record(
		string $type,
		string $identifier,
		string $first_found_url = '',
		string $domain = ''
	): ?array {
		$identifier = trim( $identifier );
		if ( '' === $identifier ) {
			return null;
		}

		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );

		if ( '' === $domain ) {
			$parsed_host = (string) wp_parse_url( $identifier, PHP_URL_HOST );
			$domain      = '' !== $parsed_host ? strtolower( $parsed_host ) : $home_host;
		} else {
			$domain = strtolower( $domain );
		}

		// Ignore internal WordPress scripts/domains. An unknown cookie of the own domain still needs a review.
		if ( self::TYPE_COOKIE !== $type && ( $domain === $home_host || str_ends_with( $domain, '.' . $home_host ) ) ) {
			return null;
		}

		// Ignore core WP / standard CDNs.
		$ignored_domains = array(
			// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Core WordPress emoji CDN domain ignored during audit discovery, not offloaded asset.
			's.w.org',
			'wordpress.org',
			'api.wordpress.org',
			'secure.gravatar.com',
			'0.gravatar.com',
			'1.gravatar.com',
			'2.gravatar.com',
		);
		if ( in_array( $domain, $ignored_domains, true ) ) {
			return null;
		}

		// Check if known in Service_Registry.
		if ( self::TYPE_COOKIE !== $type && $this->is_known_service_domain( $domain ) ) {
			return null;
		}

		// If it's a cookie, check Cookie_Database.
		if ( self::TYPE_COOKIE === $type ) {
			if ( Cookie_Database::find( $identifier ) !== null ) {
				return null;
			}
		}

		$id = md5( $type . ':' . $domain . ':' . $identifier );

		$resource = array(
			'id'                => $id,
			'type'              => $type,
			'identifier'        => $identifier,
			'domain'            => $domain,
			'first_found_url'   => '' !== $first_found_url ? $first_found_url : home_url( '/' ),
			'first_detected_at' => time(),
			'last_seen_at'      => time(),
			'status'            => self::STATUS_PENDING,
			'assigned_service'  => null,
			'notes'             => '',
		);

		$this->save_resource( $resource );

		return $resource;
	}

	/**
	 * Batch process candidate resources and persist unrecognized ones.
	 *
	 * @param list<array{type: string, url?: string, name?: string, domain?: string, source_url?: string}> $candidates Candidate resources.
	 * @return list<array<string, mixed>>
	 */
	public function process_batch( array $candidates ): array {
		$recorded = array();

		foreach ( $candidates as $cand ) {
			$type       = (string) ( $cand['type'] ?? self::TYPE_SCRIPT );
			$identifier = (string) ( $cand['url'] ?? $cand['name'] ?? '' );
			$domain     = (string) ( $cand['domain'] ?? '' );
			$source_url = (string) ( $cand['source_url'] ?? '' );

			$res = $this->inspect_and_record( $type, $identifier, $source_url, $domain );
			if ( null !== $res ) {
				$recorded[] = $res;
			}
		}

		return $recorded;
	}

	/**
	 * Retrieve all cataloged unknown resources.
	 *
	 * @param string|null $status_filter Optional filter: 'pending', 'ignored', 'classified'.
	 * @return list<array<string, mixed>>
	 */
	public function get_all( ?string $status_filter = null ): array {
		$all = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $all ) ) {
			return array();
		}

		if ( null === $status_filter ) {
			return array_values( $all );
		}

		return array_values( array_filter( $all, static fn( array $item ): bool => ( $item['status'] ?? self::STATUS_PENDING ) === $status_filter ) );
	}

	/**
	 * Get one unknown resource.
	 *
	 * @param string $id Resource ID.
	 * @return array<string, mixed>|null
	 */
	public function find( string $id ): ?array {
		$all = get_option( self::OPTION_KEY, array() );
		return is_array( $all ) && is_array( $all[ $id ] ?? null ) ? $all[ $id ] : null;
	}

	/**
	 * Update the status of a specific unknown resource.
	 *
	 * @param string               $id     Resource ID.
	 * @param string               $status New status: 'pending', 'ignored' or 'classified'.
	 * @param array<string, mixed> $extra  Optional. Extra fields to store. Default empty array.
	 * @return bool
	 */
	public function update_status( string $id, string $status, array $extra = array() ): bool {
		$all = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $id ] ) ) {
			return false;
		}

		$all[ $id ]['status'] = $status;
		if ( isset( $extra['assigned_service'] ) ) {
			$all[ $id ]['assigned_service'] = sanitize_text_field( (string) $extra['assigned_service'] );
		}
		if ( isset( $extra['notes'] ) ) {
			$all[ $id ]['notes'] = sanitize_textarea_field( (string) $extra['notes'] );
		}

		return update_option( self::OPTION_KEY, $all, false );
	}

	/**
	 * Delete an unknown resource record by ID.
	 *
	 * @param string $id Resource ID.
	 */
	public function delete( string $id ): bool {
		$all = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $all ) || ! isset( $all[ $id ] ) ) {
			return false;
		}

		unset( $all[ $id ] );
		return update_option( self::OPTION_KEY, $all, false );
	}

	/**
	 * Clear all recorded unknown resources.
	 */
	public function clear_all(): bool {
		return delete_option( self::OPTION_KEY );
	}

	/**
	 * Save or merge a single unknown resource record.
	 *
	 * @param array<string, mixed> $record Resource record.
	 */
	private function save_resource( array $record ): void {
		$all = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}

		$id = $record['id'];

		if ( isset( $all[ $id ] ) ) {
			// Preserve user-configured status and update last seen.
			$all[ $id ]['last_seen_at'] = time();
			if ( empty( $all[ $id ]['first_found_url'] ) && ! empty( $record['first_found_url'] ) ) {
				$all[ $id ]['first_found_url'] = $record['first_found_url'];
			}
		} else {
			$all[ $id ] = $record;
		}

		update_option( self::OPTION_KEY, $all, false );
	}

	/**
	 * Checks if a domain belongs to a registered service definition.
	 *
	 * @param string $domain Hostname.
	 */
	private function is_known_service_domain( string $domain ): bool {
		$all_services = Service_Registry::get_all();
		$domain_lower = strtolower( $domain );

		foreach ( $all_services as $svc ) {
			foreach ( $svc->domains as $svc_domain ) {
				$svc_domain_lower = strtolower( $svc_domain );
				if ( $domain_lower === $svc_domain_lower || str_ends_with( $domain_lower, '.' . $svc_domain_lower ) ) {
					return true;
				}
			}
		}

		return false;
	}
}
