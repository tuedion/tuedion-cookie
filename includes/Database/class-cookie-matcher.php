<?php
/**
 * Cookie_Matcher class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * High-performance matcher for identifying cookies against exact and wildcard definitions.
 */
final class Cookie_Matcher {

	/**
	 * Match a cookie name against exact and wildcard catalogs.
	 *
	 * @param string                              $cookie_name   Cookie name.
	 * @param array<string, array<string, mixed>> $exact_map     Cookie records by exact name.
	 * @param list<array<string, mixed>>          $wildcard_list Cookie records with a wildcard name.
	 * @return array<string, mixed>|null
	 */
	public static function match( string $cookie_name, array $exact_map, array $wildcard_list ): ?array {
		$name_trimmed = trim( $cookie_name );
		if ( '' === $name_trimmed ) {
			return null;
		}

		$lower_name = strtolower( $name_trimmed );

		// 1. O(1) Exact Match Check
		if ( isset( $exact_map[ $lower_name ] ) ) {
			$record               = $exact_map[ $lower_name ];
			$record['matched_by'] = 'exact';
			return $record;
		}

		// 2. Wildcard Pattern Check
		foreach ( $wildcard_list as $item ) {
			$regex = $item['pattern_regex'] ?? null;
			if ( is_string( $regex ) && preg_match( $regex, $name_trimmed ) ) {
				$record               = $item;
				$record['matched_by'] = 'wildcard';
				return $record;
			}
		}

		return null;
	}
}
