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
	 * Get the stored status.
	 *
	 * @return array{rows: string, limited_at: int}
	 */
	public static function get(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'rows'       => (string) ( $stored['rows'] ?? self::ROWS_OK ),
			'limited_at' => (int) ( $stored['limited_at'] ?? 0 ),
		);
	}

	/**
	 * Show the notice on the WordPress dashboard and on the screens of this plugin.
	 */
	public static function render_notice(): void {
		$screen = get_current_screen();
		if ( null === $screen || ! current_user_can( 'manage_options' ) || ! Consent_Logger::is_logging_enabled() ) {
			return;
		}
		if ( 'dashboard' !== $screen->id && ! str_contains( $screen->id, 'tuedion-cookie' ) ) {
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
