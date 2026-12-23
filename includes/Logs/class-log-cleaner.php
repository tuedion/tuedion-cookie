<?php
/**
 * Log_Cleaner class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Logs;

use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles scheduled daily retention cleanup and manual purge of consent logs.
 */
final class Log_Cleaner {

	public const CRON_HOOK = 'tuedion_cookie_daily_log_cleanup';

	/**
	 * Schedule the daily cleanup and register its callback.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'ensure_cron_scheduled' ) );
		add_action( self::CRON_HOOK, array( self::class, 'run_scheduled_cleanup' ) );
	}

	/**
	 * Schedule daily cron event if not already scheduled.
	 */
	public static function ensure_cron_scheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Cron callback. Actions do not use a return value, so this wrapper returns nothing.
	 */
	public static function run_scheduled_cleanup(): void {
		self::clean_expired_logs();
	}

	/**
	 * Delete consent records exceeding the retention days threshold.
	 *
	 * @return int Number of deleted records.
	 */
	public static function clean_expired_logs(): int {
		if ( Log_Status::is_table_missing() ) {
			return 0;
		}

		$settings       = Repository::get_settings();
		$retention_days = max( 7, min( 730, (int) ( $settings['logging']['retention_days'] ?? 90 ) ) );

		$cutoff_date = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; no WordPress API exists for it.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Consent_Log_Table::get_table_name(), $cutoff_date ) );

		if ( $deleted > 0 ) {
			Consent_Log_Table::forget_row_count();
		}

		return (int) $deleted;
	}

	/**
	 * Manually purge all records from the consent log table.
	 *
	 * @return bool
	 */
	public static function purge_all_logs(): bool {
		if ( Log_Status::is_table_missing() ) {
			return false;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; no WordPress API exists for it.
		$result = $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Consent_Log_Table::get_table_name() ) );

		Consent_Log_Table::forget_row_count();

		return false !== $result;
	}

	/**
	 * Get aggregate statistics on consent logs table.
	 *
	 * @return array{total_count: int, oldest_date: string, newest_date: string}
	 */
	public static function get_log_stats(): array {
		$row = array();
		if ( ! Log_Status::is_table_missing() ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; the numbers must be current.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) as total, MIN(created_at) as oldest, MAX(created_at) as newest FROM %i', Consent_Log_Table::get_table_name() ), ARRAY_A );
		}

		return array(
			'total_count' => (int) ( $row['total'] ?? 0 ),
			'oldest_date' => (string) ( $row['oldest'] ?? '—' ),
			'newest_date' => (string) ( $row['newest'] ?? '—' ),
		);
	}
}
