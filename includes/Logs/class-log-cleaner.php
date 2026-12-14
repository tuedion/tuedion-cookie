<?php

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

	public static function register(): void {
		add_action( 'init', array( self::class, 'ensureCronScheduled' ) );
		add_action( self::CRON_HOOK, array( self::class, 'runScheduledCleanup' ) );
	}

	/**
	 * Schedule daily cron event if not already scheduled.
	 */
	public static function ensureCronScheduled(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Cron callback. Actions do not use a return value, so this wrapper returns nothing.
	 */
	public static function runScheduledCleanup(): void {
		self::cleanExpiredLogs();
	}

	/**
	 * Delete consent records exceeding the retention days threshold.
	 *
	 * @return int Number of deleted records.
	 */
	public static function cleanExpiredLogs(): int {
		$settings       = Repository::getSettings();
		$retention_days = max( 7, min( 730, (int) ( $settings['logging']['retention_days'] ?? 90 ) ) );

		$cutoff_date = gmdate( 'Y-m-d H:i:s', time() - ( $retention_days * DAY_IN_SECONDS ) );

		global $wpdb;
		$table_name = esc_sql( Consent_Log_Table::getTableName() );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name escaped and cannot be parameterized in SQL.
		$deleted = $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table_name} WHERE created_at < %s", $cutoff_date )
		);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return (int) $deleted;
	}

	/**
	 * Manually purge all records from the consent log table.
	 *
	 * @return bool
	 */
	public static function purgeAllLogs(): bool {
		global $wpdb;
		$table_name = esc_sql( Consent_Log_Table::getTableName() );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name escaped and cannot be parameterized in SQL.
		$result = $wpdb->query( "TRUNCATE TABLE {$table_name}" );

		return $result !== false;
	}

	/**
	 * Get aggregate statistics on consent logs table.
	 *
	 * @return array{total_count: int, oldest_date: string, newest_date: string}
	 */
	public static function getLogStats(): array {
		global $wpdb;
		$table_name = esc_sql( Consent_Log_Table::getTableName() );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name escaped and cannot be parameterized in SQL.
		$row = $wpdb->get_row(
			"SELECT COUNT(*) as total, MIN(created_at) as oldest, MAX(created_at) as newest FROM {$table_name}",
			ARRAY_A
		);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

		return array(
			'total_count' => (int) ( $row['total'] ?? 0 ),
			'oldest_date' => (string) ( $row['oldest'] ?? '—' ),
			'newest_date' => (string) ( $row['newest'] ?? '—' ),
		);
	}
}
