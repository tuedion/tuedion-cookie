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
 * Counts requests in a fixed time window with one transient per key.
 *
 * The counter is not atomic: parallel requests can pass a few more than the limit. That is
 * enough to stop a flood, and it needs no extra table.
 */
final class Rate_Limiter {

	/**
	 * Count one request and tell whether it is within the limit.
	 *
	 * @param string $key    Transient name. It must start with "tdcc_", so that uninstall removes it.
	 * @param int    $limit  Highest number of requests in one window.
	 * @param int    $window Optional. Window length in seconds. Default 60.
	 */
	public static function allow( string $key, int $limit, int $window = MINUTE_IN_SECONDS ): bool {
		$now   = time();
		$entry = get_transient( $key );
		$start = is_array( $entry ) ? (int) ( $entry['start'] ?? 0 ) : 0;
		$count = is_array( $entry ) ? (int) ( $entry['count'] ?? 0 ) : 0;

		if ( $start > $now || $now - $start >= $window ) {
			$start = $now;
			$count = 0;
		}

		if ( $count >= $limit ) {
			return false;
		}

		// The window keeps its start time. A new full expiration on each request would never end it on a busy site.
		set_transient(
			$key,
			array(
				'start' => $start,
				'count' => $count + 1,
			),
			max( 1, $start + $window - $now )
		);

		return true;
	}
}
