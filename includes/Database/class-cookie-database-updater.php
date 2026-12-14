<?php
/**
 * Cookie_Database_Updater class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles manual, fail-safe updates of the Open Cookie Database definitions.
 */
final class Cookie_Database_Updater {

	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Remote open-source cookie definition dataset endpoint, not an offloaded script or style.
	public const REMOTE_DATA_URL = 'https://raw.githubusercontent.com/jkwakman/Open-Cookie-Database/master/open-cookie-database.json';

	/**
	 * Register the AJAX action that updates the cookie database.
	 */
	public static function register(): void {
		add_action( 'wp_ajax_tdcc_update_cookie_database', array( self::class, 'handle_ajax_update' ) );
	}

	/**
	 * AJAX handler for manual database definition update.
	 */
	public static function handle_ajax_update(): void {
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_send_json_error( array( 'message' => __( 'Method not allowed.', 'tuedion-cookie' ) ), 405 );
		}

		check_ajax_referer( 'tuedion_scanner_action', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		$result = self::download_and_apply();
		if ( $result['success'] ) {
			wp_send_json_success( $result );
		} else {
			wp_send_json_error( $result );
		}
	}

	/**
	 * Fetch remote definitions, validate schema, and atomically update the local snapshot.
	 *
	 * @return array{success: bool, message: string, records_count?: int, version?: string}
	 */
	public static function download_and_apply(): array {
		$storage_dir = Cookie_Database::get_custom_storage_dir();
		$target_file = $storage_dir . '/open-cookie-database.json';
		$meta_file   = $storage_dir . '/metadata.json';

		// The request carries no site data: the default WordPress user agent would send the site URL.
		$response = wp_safe_remote_get(
			self::REMOTE_DATA_URL,
			array(
				'timeout'             => 20,
				'redirection'         => 3,
				// Read at most 5 MB. A cut answer is not valid JSON and is rejected below.
				'limit_response_size' => 5 * MB_IN_BYTES,
				'sslverify'           => (bool) apply_filters( 'tuedion_cookie_scanner_sslverify', true ),
				'user-agent'          => 'TuedionCookie/' . TUEDION_COOKIE_VERSION,
				'headers'             => array(
					'Accept' => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				/* translators: %s: Error message */
				'message' => sprintf( __( 'Failed to download remote database: %s', 'tuedion-cookie' ), $response->get_error_message() ),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			return array(
				'success' => false,
				/* translators: %d: HTTP status code */
				'message' => sprintf( __( 'Remote server returned HTTP status %d.', 'tuedion-cookie' ), $code ),
			);
		}

		$body = (string) wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return array(
				'success' => false,
				'message' => __( 'Remote response was empty.', 'tuedion-cookie' ),
			);
		}

		$decoded = json_decode( $body, true );
		if ( ! is_array( $decoded ) || empty( $decoded ) ) {
			return array(
				'success' => false,
				'message' => __( 'Invalid or insufficient JSON structure received.', 'tuedion-cookie' ),
			);
		}

		// Schema validation & sanitization.
		$valid_items = array();
		$seen        = array();

		// The upstream Open Cookie Database is a dictionary of vendor name to a list of cookie records.
		// A flat list of records (with a "cookie" or "name" key) is also accepted.
		foreach ( $decoded as $vendor_or_index => $val ) {
			if ( ! is_array( $val ) ) {
				continue;
			}

			// Case A: Vendor grouped array of cookie definitions.
			if ( isset( $val[0] ) && is_array( $val[0] ) ) {
				$vendor_name = sanitize_text_field( (string) $vendor_or_index );
				foreach ( $val as $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$c_name = trim( (string) ( $item['cookie'] ?? $item['name'] ?? '' ) );
					if ( '' === $c_name ) {
						continue;
					}
					$c_lower = strtolower( $c_name );
					if ( isset( $seen[ $c_lower ] ) ) {
						continue;
					}
					$seen[ $c_lower ] = true;

					$is_wildcard = ( ! empty( $item['wildcardMatch'] ) && '1' === (string) $item['wildcardMatch'] )
						|| ! empty( $item['wildcard'] )
						|| str_contains( $c_name, '*' );

					$category = Cookie_Database_Loader::normalize_category( (string) ( $item['category'] ?? 'analytics' ) );
					$provider = sanitize_text_field( (string) ( $item['dataController'] ?? $item['provider'] ?? $vendor_name ) );

					$valid_items[] = array(
						'name'        => sanitize_text_field( $c_name ),
						'provider'    => '' !== $provider ? $provider : 'Unknown Provider',
						'category'    => $category,
						'domain'      => sanitize_text_field( (string) ( $item['domain'] ?? '' ) ),
						'wildcard'    => $is_wildcard,
						'description' => sanitize_text_field( (string) ( $item['description'] ?? '' ) ),
						'retention'   => sanitize_text_field( (string) ( $item['retentionPeriod'] ?? $item['retention'] ?? 'Session' ) ),
						'controller'  => sanitize_text_field( (string) ( $item['dataController'] ?? $item['controller'] ?? $vendor_name ) ),
						'privacy_url' => esc_url_raw( (string) ( $item['privacyLink'] ?? $item['privacy_url'] ?? '' ) ),
					);
				}
			} else {
				// Case B: Flat list of cookie objects.
				$c_name = trim( (string) ( $val['cookie'] ?? $val['name'] ?? '' ) );
				if ( '' === $c_name ) {
					continue;
				}
				$c_lower = strtolower( $c_name );
				if ( isset( $seen[ $c_lower ] ) ) {
					continue;
				}
				$seen[ $c_lower ] = true;

				$is_wildcard = ( ! empty( $val['wildcardMatch'] ) && '1' === (string) $val['wildcardMatch'] )
					|| ! empty( $val['wildcard'] )
					|| str_contains( $c_name, '*' );

				$category = Cookie_Database_Loader::normalize_category( (string) ( $val['category'] ?? 'analytics' ) );
				$provider = sanitize_text_field( (string) ( $val['dataController'] ?? $val['provider'] ?? 'Unknown Provider' ) );

				$valid_items[] = array(
					'name'        => sanitize_text_field( $c_name ),
					'provider'    => '' !== $provider ? $provider : 'Unknown Provider',
					'category'    => $category,
					'domain'      => sanitize_text_field( (string) ( $val['domain'] ?? '' ) ),
					'wildcard'    => $is_wildcard,
					'description' => sanitize_text_field( (string) ( $val['description'] ?? '' ) ),
					'retention'   => sanitize_text_field( (string) ( $val['retentionPeriod'] ?? $val['retention'] ?? 'Session' ) ),
					'controller'  => sanitize_text_field( (string) ( $val['dataController'] ?? $val['controller'] ?? '' ) ),
					'privacy_url' => esc_url_raw( (string) ( $val['privacyLink'] ?? $val['privacy_url'] ?? '' ) ),
				);
			}
		}

		// Always preserve core first-party and essential WordPress / WooCommerce cookies.
		$core_cookies = array(
			array(
				'name'        => 'cc_cookie',
				'provider'    => 'Tuedion Cookie',
				'category'    => 'necessary',
				'domain'      => '',
				'wildcard'    => false,
				'description' => 'Stores visitor consent preferences and revision status.',
				'retention'   => '182 days',
				'controller'  => 'First-party',
				'privacy_url' => '',
			),
			array(
				'name'        => 'woocommerce_items_in_cart',
				'provider'    => 'WooCommerce',
				'category'    => 'necessary',
				'domain'      => '',
				'wildcard'    => false,
				'description' => 'Helps WooCommerce determine when cart contents and session change.',
				'retention'   => 'Session',
				'controller'  => 'Automattic Inc.',
				'privacy_url' => 'https://automattic.com/privacy/',
			),
			array(
				'name'        => 'woocommerce_cart_hash',
				'provider'    => 'WooCommerce',
				'category'    => 'necessary',
				'domain'      => '',
				'wildcard'    => false,
				'description' => 'Stores a unique cryptographic hash of the cart contents to detect cart modifications.',
				'retention'   => 'Session',
				'controller'  => 'Automattic Inc.',
				'privacy_url' => 'https://automattic.com/privacy/',
			),
			array(
				'name'        => 'wp_woocommerce_session_*',
				'provider'    => 'WooCommerce',
				'category'    => 'necessary',
				'domain'      => '',
				'wildcard'    => true,
				'description' => 'Contains a unique code for each customer to find cart data in the database.',
				'retention'   => '2 days',
				'controller'  => 'Automattic Inc.',
				'privacy_url' => 'https://automattic.com/privacy/',
			),
		);

		foreach ( $core_cookies as $core_c ) {
			$c_key = strtolower( $core_c['name'] );
			if ( ! isset( $seen[ $c_key ] ) ) {
				$seen[ $c_key ] = true;
				array_unshift( $valid_items, $core_c );
			}
		}

		if ( count( $valid_items ) < 10 ) {
			return array(
				'success' => false,
				'message' => __( 'Downloaded dataset failed schema validation.', 'tuedion-cookie' ),
			);
		}

		// Write only to uploads/tuedion-cookie (resolved at runtime), never to the plugin folder.
		$filesystem = self::get_filesystem();
		if ( null === $filesystem || ! wp_mkdir_p( $storage_dir ) ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to write cookie definitions file to disk. Check directory permissions.', 'tuedion-cookie' ),
			);
		}

		self::protect_directory( $filesystem, $storage_dir );

		$encoded_json = wp_json_encode( $valid_items, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
		if ( false === $encoded_json ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to encode sanitized cookie definitions.', 'tuedion-cookie' ),
			);
		}

		$written = $filesystem->put_contents( $target_file, $encoded_json, FS_CHMOD_FILE );

		if ( ! $written ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to write cookie definitions file to disk. Check directory permissions.', 'tuedion-cookie' ),
			);
		}

		$new_version = current_time( 'Y-m-d' );
		$meta        = array(
			'source'        => 'Open Cookie Database (GitHub)',
			'version'       => $new_version,
			'updated_at'    => gmdate( 'c' ),
			'license'       => 'Apache-2.0',
			'records_count' => count( $valid_items ),
		);

		$filesystem->put_contents( $meta_file, (string) wp_json_encode( $meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ), FS_CHMOD_FILE );

		Cookie_Database::clear_cache();

		return array(
			'success'       => true,
			'message'       => sprintf(
				/* translators: 1: Count of records, 2: Version */
				__( 'Cookie definitions updated successfully. %1$d cookie patterns loaded (%2$s).', 'tuedion-cookie' ),
				count( $valid_items ),
				$new_version
			),
			'records_count' => count( $valid_items ),
			'version'       => $new_version,
		);
	}

	/**
	 * Initialize the WordPress filesystem API. Returns null when it cannot connect
	 * (for example when the host needs FTP credentials).
	 */
	private static function get_filesystem(): ?\WP_Filesystem_Base {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( ! WP_Filesystem() || ! ( $wp_filesystem instanceof \WP_Filesystem_Base ) ) {
			return null;
		}

		return $wp_filesystem;
	}

	/**
	 * Add index.php and .htaccess guards to the storage directory when they are missing.
	 *
	 * @param \WP_Filesystem_Base $filesystem WordPress filesystem object.
	 * @param string              $dir        Directory path.
	 */
	private static function protect_directory( \WP_Filesystem_Base $filesystem, string $dir ): void {
		$index_file = $dir . '/index.php';
		if ( ! $filesystem->exists( $index_file ) ) {
			$filesystem->put_contents( $index_file, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}

		$htaccess_file = $dir . '/.htaccess';
		if ( ! $filesystem->exists( $htaccess_file ) ) {
			$rules = "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
				. "<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n";
			$filesystem->put_contents( $htaccess_file, $rules, FS_CHMOD_FILE );
		}
	}
}
