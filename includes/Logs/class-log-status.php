<?php
/**
 * Log_Status class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Logs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tells the administrator when consent records are missing or will be missing.
 */
final class Log_Status {

	public const OPTION = 'tuedion_cookie_log_status';

	public const ROWS_OK   = 'ok';
	public const ROWS_NEAR = 'near';
	public const ROWS_FULL = 'full';

	/**
	 * Register the admin notice.
	 */
	public static function register(): void {
		add_action( 'admin_notices', array( self::class, 'render_notice' ) );
	}

	/**
	 * Remember how full the log is.
	 *
	 * @param int $count    Number of stored records.
	 * @param int $max_rows Record limit. 0 means no limit.
	 */
	public static function note_rows( int $count, int $max_rows ): void {
		$rows = self::ROWS_OK;
		if ( $max_rows > 0 && $count >= $max_rows ) {
			$rows = self::ROWS_FULL;
		} elseif ( $max_rows > 0 && $count >= 0.8 * $max_rows ) {
			$rows = self::ROWS_NEAR;
		}

		$status = self::get();
		if ( $rows !== $status['rows'] ) {
			$status['rows'] = $rows;
			update_option( self::OPTION, $status );
		}
	}

	/**
	 * Remember that the limit for the whole site refused a record. Writes at most once per hour.
	 */
	public static function note_site_limit(): void {
		$status = self::get();
		if ( time() - $status['limited_at'] >= HOUR_IN_SECONDS ) {
			$status['limited_at'] = time();
			update_option( self::OPTION, $status );
		}
	}

	/**
	 * Remember whether the log table exists.
	 *
	 * @param bool $exists Whether the table was found after the last attempt to create or change it.
	 */
	public static function note_table( bool $exists ): void {
		$status = self::get();
		if ( $exists === $status['table_missing'] ) {
			$status['table_missing'] = ! $exists;
			update_option( self::OPTION, $status );
		}
	}

	/**
	 * Check whether the last attempt to create the log table failed. Code that uses the table asks this
	 * first, because every query on a missing table is a database error.
	 */
	public static function is_table_missing(): bool {
		return self::get()['table_missing'];
	}

	/**
	 * Get the stored status.
	 *
	 * @return array{rows: string, limited_at: int, table_missing: bool}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'rows'          => (string) ( $stored['rows'] ?? self::ROWS_OK ),
			'limited_at'    => (int) ( $stored['limited_at'] ?? 0 ),
			'table_missing' => ! empty( $stored['table_missing'] ),
		);
	}

	/**
	 * Show the notice on the WordPress dashboard and on the screens of this plugin.
	 */
	public static function render_notice(): void {
		$screen = get_current_screen();
		if ( null === $screen || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$is_plugin_screen = str_contains( $screen->id, 'tuedion-cookie' );
		if ( 'dashboard' !== $screen->id && ! $is_plugin_screen ) {
			return;
		}

		// While logging is off nothing uses the table, so only the screens of this plugin show the message.
		$is_logging_enabled = Consent_Logger::is_logging_enabled();
		if ( self::is_table_missing() && ( $is_logging_enabled || $is_plugin_screen ) ) {
			printf(
				'<div class="notice notice-error"><p><strong>Tuedion Cookie:</strong> %s</p></div>',
				esc_html__( 'The database table of the consent log is missing, and the plugin could not create it. Consent records are not stored. Ask your hosting provider to give the WordPress database user the permission to create tables. The plugin tries again every hour. To try again now, deactivate and activate the plugin.', 'tuedion-cookie' )
			);
			return;
		}
		if ( ! $is_logging_enabled ) {
			return;
		}

		$status   = self::get();
		$messages = array();
		// The Consent Logs screen shows its own message with the numbers.
		if ( ! str_contains( $screen->id, 'tuedion-cookie-logs' ) ) {
			if ( self::ROWS_FULL === $status['rows'] ) {
				$messages[] = __( 'The consent log is full and does not store new records.', 'tuedion-cookie' );
			} elseif ( self::ROWS_NEAR === $status['rows'] ) {
				$messages[] = __( 'The consent log has almost reached its record limit.', 'tuedion-cookie' );
			}
		}
		if ( time() - $status['limited_at'] < WEEK_IN_SECONDS ) {
			$messages[] = sprintf(
				/* translators: %s: Date and time */
				__( 'On %s the consent log received more requests per minute than its limit. Some consent records can be missing.', 'tuedion-cookie' ),
				wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $status['limited_at'] )
			);
		}
		if ( array() === $messages ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>Tuedion Cookie:</strong> %1$s <a href="%2$s">%3$s</a></p></div>',
			esc_html( implode( ' ', $messages ) ),
			esc_url( admin_url( 'admin.php?page=tuedion-cookie-logs' ) ),
			esc_html__( 'Open the consent log', 'tuedion-cookie' )
		);
	}
}
