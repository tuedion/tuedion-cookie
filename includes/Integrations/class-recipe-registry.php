<?php
/**
 * Recipe_Registry class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations;

use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapter facade providing backward-compatible access to the unified Service_Registry.
 *
 * NOTE: This registry does NOT initiate any external HTTP requests, remote API calls, or load
 * third-party scripts. It acts strictly as an offline dictionary of known script handles,
 * domain signatures, and iframe embed patterns to detect and BLOCK them until explicit consent is granted.
 */
final class Recipe_Registry {

	/**
	 * Retrieve all registered recipes formatted for backward compatibility.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_all(): array {
		$services = Service_Registry::get_all();
		$recipes  = array();

		foreach ( $services as $id => $service ) {
			$data             = $service->to_array();
			$data['category'] = self::resolve_service_category( $id, $service->category );
			$recipes[ $id ]   = $data;
		}

		return $recipes;
	}

	/**
	 * Retrieve a specific recipe by service ID or alias.
	 *
	 * @param string $id Service ID or alias.
	 * @return array<string, mixed>|null
	 */
	public static function get( string $id ): ?array {
		$service = Service_Registry::get( $id );
		if ( null === $service ) {
			return null;
		}

		$data             = $service->to_array();
		$data['category'] = self::resolve_service_category( $service->id, $service->category );

		return $data;
	}

	/**
	 * Check if a recipe exists by ID or alias.
	 *
	 * @param string $id Service ID or alias.
	 * @return bool
	 */
	public static function has( string $id ): bool {
		return Service_Registry::get( $id ) !== null;
	}

	/**
	 * Resolve effective category for a service ID, respecting user-customized category assignments.
	 *
	 * @param string $service_id       Service ID.
	 * @param string $default_category Category to use when the site owner did not set one.
	 * @return string
	 */
	public static function resolve_service_category( string $service_id, string $default_category ): string {
		$settings            = Repository::get_settings();
		$configured_services = $settings['services'] ?? array();

		if ( is_array( $configured_services ) ) {
			foreach ( $configured_services as $configured ) {
				if ( is_array( $configured ) && isset( $configured['id'] ) && $configured['id'] === $service_id ) {
					if ( ! empty( $configured['category'] ) && is_string( $configured['category'] ) ) {
						return sanitize_key( $configured['category'] );
					}
				}
			}
		}

		return $default_category;
	}

	/**
	 * Whether the site owner set up the service (Categories & Services). Only such a service is
	 * listed in the CookieConsent configuration and known to the consent rules (consent-scope.js).
	 *
	 * @param string $service_id Service ID.
	 */
	public static function is_configured_service( string $service_id ): bool {
		if ( '' === $service_id ) {
			return false;
		}
		$settings = Repository::get_settings();
		foreach ( (array) ( $settings['services'] ?? array() ) as $configured ) {
			if ( is_array( $configured ) && ( $configured['id'] ?? null ) === $service_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a script URL or inline code holds a Google Ads or Floodlight tag ID (AW-, DC-).
	 * Such a tag loads through gtag.js like Google Analytics, but it is an advertising tag.
	 *
	 * @param string $text Script URL or inline code.
	 */
	public static function has_google_ads_id( string $text ): bool {
		return 1 === preg_match( '/(?:[?&]id=|[\'"`])(?:AW|DC)-[A-Za-z0-9_-]+/', $text );
	}

	/**
	 * Identify a recipe matching an enqueued script handle or src URL.
	 *
	 * @param string $handle Script handle.
	 * @param string $src    Optional. Script URL. Default empty.
	 * @return array<string, mixed>|null
	 */
	public static function find_recipe_for_script( string $handle, string $src = '' ): ?array {
		$match = Service_Matcher::match_script( $handle, $src );
		if ( null === $match ) {
			return null;
		}

		$service = $match['service'];

		// A gtag.js tag with a Google Ads ID is a google-ads tag, not Google Analytics.
		if ( in_array( $service->id, array( 'google-analytics', 'google-tag-manager' ), true ) && self::has_google_ads_id( $src ) ) {
			$service = Service_Registry::get( 'google-ads' ) ?? $service;
		}

		$recipe             = $service->to_array();
		$recipe['category'] = self::resolve_service_category( $service->id, $service->category );

		return $recipe;
	}

	/**
	 * Identify a recipe matching an iframe src embed.
	 *
	 * @param string $src Iframe URL.
	 * @return array<string, mixed>|null
	 */
	public static function find_recipe_for_iframe( string $src ): ?array {
		$match = Service_Matcher::match_iframe( $src );
		if ( null === $match ) {
			return null;
		}

		$service            = $match['service'];
		$recipe             = $service->to_array();
		$recipe['category'] = self::resolve_service_category( $service->id, $service->category );

		return $recipe;
	}

	/**
	 * Collect all autoClear cookie patterns registered for a given category.
	 *
	 * @param string $category_id Category ID.
	 * @return list<array{name: string}>
	 */
	public static function get_auto_clear_for_category( string $category_id ): array {
		$recipes  = self::get_all();
		$patterns = array();

		foreach ( $recipes as $id => $recipe ) {
			$effective_category = (string) ( $recipe['category'] ?? '' );
			if ( $effective_category !== $category_id ) {
				continue;
			}

			if ( ! empty( $recipe['auto_clear'] ) && is_array( $recipe['auto_clear'] ) ) {
				foreach ( $recipe['auto_clear'] as $cookie_pattern ) {
					$patterns[] = array(
						'name' => (string) $cookie_pattern,
					);
				}
			}
		}

		return $patterns;
	}
}
