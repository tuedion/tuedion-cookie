<?php
/**
 * Rate_Limiter class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Logs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Counts requests in fixed time windows. One window has one counter per key.
 *
 * The counter goes up in one step in the object cache or in the database, so parallel requests
 * cannot read the same number and pass the limit together.
 */
final class Rate_Limiter {

	private const CACHE_GROUP = 'tdcc_limits';

	/**
	 * Count one request and tell whether it is within the limit.
	 *
	 * @param string $key    Counter name. It must start with "tdcc_", so that uninstall removes it.
	 * @param int    $limit  Highest number of requests in one window.
	 * @param int    $window Optional. Window length in seconds. Default 60.
	 */
	public static function allow( string $key, int $limit, int $window = MINUTE_IN_SECONDS ): bool {
		$name = self::get_counter_name( $key, $window );

		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $name, 0, self::CACHE_GROUP, $window );
			$count = wp_cache_incr( $name, 1, self::CACHE_GROUP );
			if ( false !== $count ) {
				return $count <= $limit;
			}
		}

		return self::count_in_database( $name, $window ) <= $limit;
	}

	/**
	 * Check whether a limit is already used up, without counting the request.
	 *
	 * @param string $key    Counter name, as in allow().
	 * @param int    $limit  Highest number of requests in one window.
	 * @param int    $window Optional. Window length in seconds. Default 60.
	 */
	public static function is_used_up( string $key, int $limit, int $window = MINUTE_IN_SECONDS ): bool {
		$name = self::get_counter_name( $key, $window );

		if ( wp_using_ext_object_cache() ) {
			$count = wp_cache_get( $name, self::CACHE_GROUP );
			if ( false !== $count ) {
				return (int) $count >= $limit;
			}
		}

		return self::read_from_database( $name ) >= $limit;
	}

	/**
	 * Add the number of the current window to the counter name. A new window starts with a new counter.
	 *
	 * @param string $key    Counter name.
	 * @param int    $window Window length in seconds.
	 */
	private static function get_counter_name( string $key, int $window ): string {
		return $key . '_' . intdiv( time(), max( 1, $window ) );
	}

	/**
	 * Raise a counter in the options table by one and return its value.
	 *
	 * The two rows have the names of a transient, so the daily cleanup of WordPress deletes them.
	 *
	 * @param string $name   Counter name with the window number.
	 * @param int    $window Window length in seconds.
	 */
	private static function count_in_database( string $name, int $window ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The options API reads and writes in two steps, so parallel requests would lose counts.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (option_name, option_value, autoload) VALUES (%s, '1', 'off'), (%s, %s, 'off')
				ON DUPLICATE KEY UPDATE option_value = IF(option_name = %s, option_value + 1, option_value)",
				$wpdb->options,
				'_transient_' . $name,
				'_transient_timeout_' . $name,
				(string) ( time() + $window ),
				'_transient_' . $name
			)
		);

		return self::read_from_database( $name );
	}

	/**
	 * Read a counter from the options table.
	 *
	 * @param string $name Counter name with the window number.
	 */
	private static function read_from_database( string $name ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See count_in_database(). The value must be current.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, '_transient_' . $name ) );
	}
}
