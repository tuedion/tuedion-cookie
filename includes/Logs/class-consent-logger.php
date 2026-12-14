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

		// Rate limiting per anonymized IP (max 30 refresh requests per minute).
		$remote_ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
		$anonymized_ip = function_exists( 'wp_privacy_anonymize_ip' )
			? wp_privacy_anonymize_ip( $remote_ip )
			: (string) preg_replace( '/\.\d+$/', '.0', $remote_ip );

		$throttle_key = 'tdcc_rn_' . md5( $anonymized_ip );
		$req_count    = (int) get_transient( $throttle_key );
		if ( $req_count >= 30 ) {
			wp_send_json_error( array( 'message' => 'Rate limit exceeded' ), 429 );
			return;
		}
		set_transient( $throttle_key, $req_count + 1, MINUTE_IN_SECONDS );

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

		// 3. Strict IP anonymization (No raw IP default)
		$remote_ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
		$anonymized_ip = function_exists( 'wp_privacy_anonymize_ip' )
			? wp_privacy_anonymize_ip( $remote_ip )
			: (string) preg_replace( '/\.\d+$/', '.0', $remote_ip );

		// Rate limiting per anonymized IP (max 20 log submissions per minute).
		$throttle_key = 'tdcc_rl_' . md5( $anonymized_ip );
		$req_count    = (int) get_transient( $throttle_key );
		if ( $req_count >= 20 ) {
			wp_send_json_error( array( 'message' => 'Rate limit exceeded' ), 429 );
			return;
		}
		set_transient( $throttle_key, $req_count + 1, MINUTE_IN_SECONDS );

		// Strict UUID v4 check to prevent CSV formula injection & malformed data.
		$raw_uuid      = sanitize_text_field( wp_unslash( $_POST['consent_uuid'] ?? '' ) );
		$is_uuid_valid = (bool) preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i', $raw_uuid );
		$consent_uuid  = $is_uuid_valid ? strtolower( $raw_uuid ) : wp_generate_uuid4();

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

		// Deduplication to avoid duplicate logging of the same event within 15 seconds.
		$dup_key = 'tdcc_dup_' . md5( $consent_uuid . $action_type . wp_json_encode( $categories ) . wp_json_encode( $services ) );
		if ( get_transient( $dup_key ) ) {
			wp_send_json_success(
				array(
					'logged'       => true,
					'deduplicated' => true,
					'consent_uuid' => $consent_uuid,
				)
			);
			return;
		}
		set_transient( $dup_key, true, 15 );

		// 4. User agent privacy hash (non-reversible)
		$raw_ua  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$ua_hash = hash( 'sha256', $raw_ua . ( defined( 'AUTH_SALT' ) ? AUTH_SALT : 'tdcc_salt' ) );

		// 5. Insert record into custom table
		global $wpdb;
		$table_name = Consent_Log_Table::get_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom consent log table; no WordPress API exists for it. Values are passed as $wpdb->insert() data.
		$inserted = $wpdb->insert(
			$table_name,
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
			array(
				'%s', // consent_uuid.
				'%s', // action.
				'%s', // categories.
				'%s', // services.
				'%d', // revision.
				'%s', // anonymized_ip.
				'%s', // user_agent_hash.
				'%s', // created_at.
			)
		);

		if ( false === $inserted ) {
			wp_send_json_error( array( 'message' => 'Failed to log consent record' ), 500 );
			return;
		}

		wp_send_json_success(
			array(
				'logged'       => true,
				'consent_uuid' => $consent_uuid,
				'id'           => $wpdb->insert_id,
			)
		);
	}

	/**
	 * Query consent log records for admin list table and export.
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
