<?php
/**
 * Consent_Logger class.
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
 * Handles incoming consent events, anonymizes data, and logs them to custom database table.
 * Strictly adheres to zero-write principle when logging is disabled.
 */
final class Consent_Logger {

	/**
	 * Highest number of requests per minute from one masked IP address.
	 */
	private const VISITOR_LOG_LIMIT     = 20;
	private const VISITOR_REFRESH_LIMIT = 30;

	/**
	 * Default for the highest number of log requests per minute from all visitors together.
	 */
	private const DEFAULT_SITE_LOG_LIMIT = 600;

	/**
	 * Register the AJAX actions for consent logging and nonce refresh.
	 */
	public static function register(): void {
		add_action( 'wp_ajax_nopriv_tdcc_log_consent', array( self::class, 'handle_ajax_log' ) );
		add_action( 'wp_ajax_tdcc_log_consent', array( self::class, 'handle_ajax_log' ) );
		add_action( 'wp_ajax_nopriv_tdcc_refresh_nonce', array( self::class, 'handle_refresh_nonce' ) );
		add_action( 'wp_ajax_tdcc_refresh_nonce', array( self::class, 'handle_refresh_nonce' ) );
	}

	/**
	 * Check if consent logging is enabled in settings.
	 */
	public static function is_logging_enabled(): bool {
		$settings = Repository::get_settings();
		return ! empty( $settings['logging']['enabled'] );
	}

	/**
	 * Endpoint for refreshing log nonces when cached HTML nonces expire.
	 */
	public static function handle_refresh_nonce(): void {
		if ( ! self::is_logging_enabled() ) {
			wp_send_json_error( array( 'message' => 'Logging disabled' ), 400 );
			return;
		}

		if ( ! Rate_Limiter::allow( 'tdcc_rn_' . md5( Client_Ip::get_anonymized() ), self::VISITOR_REFRESH_LIMIT ) ) {
			wp_send_json_error( array( 'message' => 'Rate limit exceeded' ), 429 );
			return;
		}

		wp_send_json_success(
			array(
				'nonce' => wp_create_nonce( 'tdcc_log_consent_nonce' ),
			)
		);
	}

	/**
	 * Handle incoming AJAX consent log payload with abuse protection and allowlist validation.
	 */
	public static function handle_ajax_log(): void {
		// 1. Zero writes when disabled: exit immediately
		if ( ! self::is_logging_enabled() ) {
			wp_send_json_success(
				array(
					'logged' => false,
					'reason' => 'logging_disabled',
				)
			);
			return;
		}

		// 2. Validate nonce
		if ( ! check_ajax_referer( 'tdcc_log_consent_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => 'Invalid nonce' ), 403 );
			return;
		}

		$settings = Repository::get_settings();
		$revision = (int) ( $settings['revision'] ?? 1 );

		// Strict UUID v4 check to prevent CSV formula injection & malformed data.
		$consent_uuid = self::sanitize_uuid( sanitize_text_field( wp_unslash( $_POST['consent_uuid'] ?? '' ) ) );
		$has_receipt  = '' !== $consent_uuid && Consent_Receipt::verify( $consent_uuid, sanitize_key( wp_unslash( $_POST['receipt'] ?? '' ) ) );
		if ( '' === $consent_uuid ) {
			$consent_uuid = wp_generate_uuid4();
		}

		// 3. Rate limits. Only the masked IP address is used and stored.
		$anonymized_ip = Client_Ip::get_anonymized();
		if ( ! self::is_within_rate_limits( $anonymized_ip, $has_receipt ) ) {
			wp_send_json_error( array( 'message' => 'Rate limit exceeded' ), 429 );
			return;
		}

		// Validate and sanitize actionType against allowlist.
		$action_raw    = sanitize_key( (string) wp_unslash( $_POST['action_type'] ?? 'consent' ) );
		$valid_actions = array( 'first_consent', 'consent', 'change', 'accept_all', 'accept_necessary', 'custom' );
		$action_type   = in_array( $action_raw, $valid_actions, true ) ? $action_raw : 'consent';

		// Sanitize and allowlist categories.
		$sanitized_categories = isset( $_POST['categories'] ) && is_array( $_POST['categories'] )
			? array_values( array_filter( (array) map_deep( wp_unslash( $_POST['categories'] ), 'sanitize_key' ) ) )
			: array();

		$allowed_categories = array( 'necessary' );
		if ( ! empty( $settings['categories'] ) && is_array( $settings['categories'] ) ) {
			foreach ( $settings['categories'] as $cat ) {
				if ( is_array( $cat ) && ! empty( $cat['id'] ) ) {
					$allowed_categories[] = sanitize_key( (string) $cat['id'] );
				}
			}
		}
		$allowed_categories = array_unique( $allowed_categories );
		$categories         = array_slice( array_values( array_intersect( $sanitized_categories, $allowed_categories ) ), 0, 20 );

		// Sanitize and allowlist services.
		$sanitized_services = isset( $_POST['services'] ) && is_array( $_POST['services'] )
			? array_values( array_filter( (array) map_deep( wp_unslash( $_POST['services'] ), 'sanitize_key' ) ) )
			: array();

		$allowed_services = array_keys( \Tuedion\CookieConsent\Integrations\Recipe_Registry::get_all() );
		if ( ! empty( $settings['services'] ) && is_array( $settings['services'] ) ) {
			foreach ( $settings['services'] as $svc ) {
				if ( is_array( $svc ) && ! empty( $svc['id'] ) ) {
					$allowed_services[] = sanitize_key( (string) $svc['id'] );
				}
			}
		}
		$allowed_services = array_unique( $allowed_services );
		$services         = array_slice( array_values( array_intersect( $sanitized_services, $allowed_services ) ), 0, 50 );

		// The same choice twice within 15 seconds is one event. Only the last choice counts: a visitor who
		// refuses, accepts and refuses again has three records, and the last one is the refusal.
		$last_choice_key = 'tdcc_last_' . md5( $consent_uuid );
		$choice          = md5( $action_type . wp_json_encode( $categories ) . wp_json_encode( $services ) );
		if ( get_transient( $last_choice_key ) === $choice ) {
			wp_send_json_success(
				array(
					'logged'       => true,
					'deduplicated' => true,
					'consent_uuid' => $consent_uuid,
				)
			);
			return;
		}

		if ( Consent_Log_Table::is_full() ) {
			wp_send_json_error( array( 'message' => 'Consent log is full' ), 503 );
			return;
		}
		set_transient( $last_choice_key, $choice, 15 );

		// The first record of an ID gets a receipt. Later records must send it back to count as confirmed.
		$is_verified = $has_receipt || ! self::has_confirmed_record( $consent_uuid );

		// 4. User agent privacy hash (non-reversible)
		$raw_ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ua_hash = hash( 'sha256', $raw_ua . ( defined( 'AUTH_SALT' ) ? AUTH_SALT : 'tdcc_salt' ) );

		// 5. Insert record into custom table
		$is_stored = self::insert_record(
			array(
				'consent_uuid'    => $consent_uuid,
				'action'          => $action_type,
				'categories'      => (string) wp_json_encode( $categories ),
				'services'        => (string) wp_json_encode( $services ),
				'revision'        => $revision,
				'anonymized_ip'   => $anonymized_ip,
				'user_agent_hash' => $ua_hash,
				'created_at'      => current_time( 'mysql', true ),
			),
			$is_verified
		);

		if ( ! $is_stored ) {
			delete_transient( $last_choice_key );
			wp_send_json_error( array( 'message' => 'Failed to log consent record' ), 500 );
			return;
		}

		wp_send_json_success(
			array(
				'logged'       => true,
				'consent_uuid' => $consent_uuid,
				'receipt'      => $is_verified ? Consent_Receipt::create( $consent_uuid ) : '',
			)
		);
	}

	/**
	 * Store one record.
	 *
	 * The column "verified" is missing while the update to version 1.6.1 runs, or when the database user
	 * may not change tables. A consent record must not be lost then, so it is stored without the column.
	 *
	 * @param array<string, int|string> $record      Column values without "verified".
	 * @param bool                      $is_verified Value for the column "verified".
	 */
	private static function insert_record( array $record, bool $is_verified ): bool {
		global $wpdb;
		$table_name = Consent_Log_Table::get_table_name();
		$formats    = array_map( static fn( int|string $value ): string => is_int( $value ) ? '%d' : '%s', $record );

		// Only the second attempt may report a database error.
		$was_suppressed = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom consent log table; no WordPress API exists for it. Values are passed as $wpdb->insert() data.
		$inserted = $wpdb->insert( $table_name, $record + array( 'verified' => $is_verified ? 1 : 0 ), array_merge( array_values( $formats ), array( '%d' ) ) );
		$wpdb->suppress_errors( $was_suppressed );

		if ( false === $inserted ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- See above.
			$inserted = $wpdb->insert( $table_name, $record, array_values( $formats ) );
		}

		return false !== $inserted;
	}

	/**
	 * Return a consent ID in lower case, or an empty string when it is not a UUID version 4.
	 *
	 * @param string $value Raw consent ID.
	 */
	public static function sanitize_uuid( string $value ): string {
		$value = strtolower( trim( $value ) );
		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $value ) ? $value : '';
	}

	/**
	 * Delete all records of one consent ID.
	 *
	 * @param string $consent_uuid Consent ID from sanitize_uuid().
	 * @return int Number of deleted records.
	 */
	public static function delete_by_uuid( string $consent_uuid ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; no WordPress API exists for it.
		$deleted = (int) $wpdb->delete( Consent_Log_Table::get_table_name(), array( 'consent_uuid' => $consent_uuid ), array( '%s' ) );
		if ( $deleted > 0 ) {
			Consent_Log_Table::forget_row_count();
		}
		return $deleted;
	}

	/**
	 * Count the request against the visitor limit and the site-wide limit.
	 *
	 * The site-wide limit has three separate counters: visitors with a receipt, new visitors, and requests
	 * that another website sends. A flood of one kind does not stop the records of the other kinds. When the
	 * site-wide limit is used up, the request ends before it creates a counter for its address.
	 *
	 * @param string $anonymized_ip Masked IP address.
	 * @param bool   $has_receipt   Whether the request has a valid receipt for its consent ID.
	 */
	private static function is_within_rate_limits( string $anonymized_ip, bool $has_receipt ): bool {
		/**
		 * Filters the highest number of consent log requests per minute for the whole site.
		 *
		 * @param int $limit Number of requests. 0 removes the limit.
		 */
		$site_limit = (int) apply_filters( 'tuedion_cookie_log_site_limit', self::DEFAULT_SITE_LOG_LIMIT );

		$site_key = 'tdcc_rl_site';
		if ( $has_receipt ) {
			$site_key = 'tdcc_rl_site_known';
		} elseif ( isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) && 'cross-site' === $_SERVER['HTTP_SEC_FETCH_SITE'] ) {
			$site_key = 'tdcc_rl_site_cross';
		}

		$is_allowed = $site_limit <= 0 || ! Rate_Limiter::is_used_up( $site_key, $site_limit );
		if ( $is_allowed ) {
			// The visitor limit comes first, so that one blocked visitor cannot use up the site-wide limit.
			if ( ! Rate_Limiter::allow( 'tdcc_rl_' . md5( $anonymized_ip ), self::VISITOR_LOG_LIMIT ) ) {
				return false;
			}
			$is_allowed = $site_limit <= 0 || Rate_Limiter::allow( $site_key, $site_limit );
		}

		if ( ! $is_allowed && 'tdcc_rl_site_cross' !== $site_key ) {
			Log_Status::note_site_limit();
		}
		return $is_allowed;
	}

	/**
	 * Check whether the log holds a confirmed record of a consent ID.
	 *
	 * Records from before version 1.6.1 are not confirmed. The next record of such an ID is treated as
	 * its first one and gets a receipt. The same applies while the column is missing (see insert_record()).
	 *
	 * @param string $consent_uuid Consent ID from sanitize_uuid().
	 */
	private static function has_confirmed_record( string $consent_uuid ): bool {
		global $wpdb;
		$was_suppressed = $wpdb->suppress_errors();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom log table; the answer must be current.
		$found = $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE consent_uuid = %s AND verified = 1 LIMIT 1', Consent_Log_Table::get_table_name(), $consent_uuid ) );
		$wpdb->suppress_errors( $was_suppressed );
		return null !== $found;
	}

	/**
	 * Get one batch of records for the CSV export, newest first.
	 *
	 * @param int    $before_id    Return only records with a lower ID than this one.
	 * @param int    $limit        Number of records.
	 * @param string $consent_uuid Optional. Return only the records of this consent ID. Default empty string (all records).
	 * @return list<array<string, mixed>>
	 */
	public static function get_export_batch( int $before_id, int $limit, string $consent_uuid = '' ): array {
		global $wpdb;
		$table_name = Consent_Log_Table::get_table_name();
		$query      = '' === $consent_uuid
			? $wpdb->prepare( 'SELECT * FROM %i WHERE id < %d ORDER BY id DESC LIMIT %d', $table_name, $before_id, $limit )
			: $wpdb->prepare( 'SELECT * FROM %i WHERE consent_uuid = %s AND id < %d ORDER BY id DESC LIMIT %d', $table_name, $consent_uuid, $before_id, $limit );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom log table; both queries are prepared above.
		return array_values( (array) $wpdb->get_results( $query, ARRAY_A ) );
	}

	/**
	 * Query consent log records for the admin list table.
	 *
	 * @param array<string, mixed> $args Optional. Query arguments: page, per_page, search, action and revision. Default empty array.
	 * @return array{items: list<array<string, mixed>>, total: int}
	 */
	public static function query_logs( array $args = array() ): array {
		global $wpdb;
		$table_name = Consent_Log_Table::get_table_name();

		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = max( 1, min( 200, (int) ( $args['per_page'] ?? 20 ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		$search   = sanitize_text_field( (string) ( $args['search'] ?? '' ) );
		$action   = sanitize_key( (string) ( $args['action'] ?? '' ) );
		$revision = isset( $args['revision'] ) && '' !== $args['revision'] ? (int) $args['revision'] : null;

		$where  = array( '1=1' );
		$params = array();

		if ( '' !== $search ) {
			$where[]  = '(consent_uuid LIKE %s OR anonymized_ip LIKE %s)';
			$wildcard = '%' . $wpdb->esc_like( $search ) . '%';
			$params[] = $wildcard;
			$params[] = $wildcard;
		}

		if ( '' !== $action ) {
			$where[]  = 'action = %s';
			$params[] = $action;
		}

		if ( null !== $revision ) {
			$where[]  = 'revision = %d';
			$params[] = $revision;
		}

		$where_clause = implode( ' AND ', $where );

		// Count total matching.
		$count_sql = "SELECT COUNT(*) FROM {$table_name} WHERE {$where_clause}";
		if ( ! empty( $params ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom log table; SQL is built from fixed fragments with placeholders and values are bound by prepare(); the table name is $wpdb->prefix plus a constant.
			$total = (int) $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom log table; SQL is built from fixed fragments with placeholders and values are bound by prepare(); the table name is $wpdb->prefix plus a constant.
			$total = (int) $wpdb->get_var( $count_sql );
		}

		// Fetch paginated items.
		$data_sql     = "SELECT * FROM {$table_name} WHERE {$where_clause} ORDER BY id DESC LIMIT %d OFFSET %d";
		$fetch_params = array_merge( $params, array( $per_page, $offset ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom log table; SQL is built from fixed fragments with placeholders and values are bound by prepare(); the table name is $wpdb->prefix plus a constant.
		$items = (array) $wpdb->get_results( $wpdb->prepare( $data_sql, $fetch_params ), ARRAY_A );

		return array(
			'items' => $items,
			'total' => $total,
		);
	}
}
