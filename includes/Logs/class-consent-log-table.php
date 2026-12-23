<?php
/**
 * Consent_Log_Table class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Logs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages the custom database table schema for consent logs (records that can show when and how consent was given).
 */
final class Consent_Log_Table {

	public const TABLE_NAME = 'tuedion_consent_logs';

	/**
	 * Default limit for the number of records. At the limit the log stops; it does not delete records,
	 * because a flood of forged requests could then push out real ones.
	 */
	public const DEFAULT_MAX_ROWS = 1000000;

	private const ROW_COUNT_TRANSIENT = 'tdcc_log_row_count';

	private const RAISED_LIMIT_OPTION = 'tuedion_cookie_log_raised_limit';

	/**
	 * Get prefixed table name.
	 */
	public static function get_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_NAME;
	}

	/**
	 * Install or update the table schema using dbDelta.
	 *
	 * Column "verified": 1 = first record of the consent ID or a valid receipt, 0 = the receipt is missing
	 * or wrong, NULL = stored before version 1.6.1, when the log had no receipts.
	 *
	 * This runs at activation, which must not print anything. A database error goes only to the error log.
	 * Log_Status tells the administrator when the table is missing.
	 *
	 * @return bool False when the table does not have all columns afterwards, for example because the
	 *              database user may not create or change tables.
	 */
	public static function install(): bool {
		global $wpdb;

		$table_name      = self::get_table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            consent_uuid varchar(64) NOT NULL DEFAULT '',
            action varchar(32) NOT NULL DEFAULT 'consent',
            categories text NOT NULL,
            services text NOT NULL,
            revision int(11) NOT NULL DEFAULT 1,
            anonymized_ip varchar(45) NOT NULL DEFAULT '',
            user_agent_hash varchar(64) NOT NULL DEFAULT '',
            verified tinyint(1) DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY consent_uuid (consent_uuid),
            KEY action (action),
            KEY revision (revision),
            KEY created_at (created_at)
        ) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$were_errors_shown = $wpdb->hide_errors();
		dbDelta( $sql );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- dbDelta() does not report a failed change.
		$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table_name ) );
		$wpdb->show_errors( $were_errors_shown );

		Log_Status::note_table( array() !== $columns );
		return in_array( 'verified', $columns, true );
	}

	/**
	 * Take the database lock for a change of the table. The settings lock ends after 30 seconds, but a
	 * change can take longer. This lock stays until the connection of the request closes. Lock names count
	 * for the whole database server.
	 *
	 * @return bool False when another request changes the table now.
	 */
	public static function lock_changes(): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database lock. NULL means that the server has no such locks; then the settings lock is enough.
		return '0' !== $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(MD5(CONCAT(DATABASE(), %s)), 0)', self::get_table_name() ) );
	}

	/**
	 * Release the database lock.
	 */
	public static function unlock_changes(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Database lock.
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(MD5(CONCAT(DATABASE(), %s)))', self::get_table_name() ) );
	}

	/**
	 * Raise the record limit once for a site that already stores many records. Version 1.6.0 had no limit,
	 * and the log must not stop because of the update. This does not wait for the migration, because the
	 * table change can come later or fail.
	 */
	private static function adapt_limit_to_stored_rows(): void {
		if ( false === get_option( self::RAISED_LIMIT_OPTION ) ) {
			$count = self::count_rows();
			update_option( self::RAISED_LIMIT_OPTION, $count > self::DEFAULT_MAX_ROWS / 2 ? 2 * $count : 0, false );
		}
	}

	/**
	 * Get the highest number of records that the log stores. 0 means no limit.
	 */
	public static function get_max_rows(): int {
		$max_rows = max( self::DEFAULT_MAX_ROWS, (int) get_option( self::RAISED_LIMIT_OPTION, 0 ) );

		/**
		 * Filters the highest number of consent log records.
		 *
		 * @param int $max_rows Number of records. 0 removes the limit.
		 */
		return max( 0, (int) apply_filters( 'tuedion_cookie_log_max_rows', $max_rows ) );
	}

	/**
	 * Check whether the log has reached its record limit.
	 *
	 * The count is kept for five minutes, because COUNT(*) is slow on a large table. At the limit the
	 * expired records are deleted first, in case the daily cleanup does not run on this site.
	 */
	public static function is_full(): bool {
		self::adapt_limit_to_stored_rows();
		$max_rows = self::get_max_rows();
		if ( 0 === $max_rows ) {
			return false;
		}

		$count = get_transient( self::ROW_COUNT_TRANSIENT );
		if ( false === $count ) {
			$count = self::count_rows();
			if ( $count >= $max_rows && Log_Cleaner::clean_expired_logs() > 0 ) {
				$count = self::count_rows();
			}
			set_transient( self::ROW_COUNT_TRANSIENT, $count, 5 * MINUTE_IN_SECONDS );
			Log_Status::note_rows( $count, $max_rows );
		}

		return (int) $count >= $max_rows;
	}

	/**
	 * Count the stored records.
	 */
	public static function count_rows(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; is_full() caches the result.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::get_table_name() ) );
	}

	/**
	 * Forget the cached record count after records were deleted.
	 */
	public static function forget_row_count(): void {
		delete_transient( self::ROW_COUNT_TRANSIENT );
		Log_Status::note_rows( 0, 0 );
	}

	/**
	 * Drop table upon uninstall if clean_on_uninstall is enabled.
	 */
	public static function drop(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Removes the custom log table; no WordPress API exists for it.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::get_table_name() ) );
	}
}
