<?php
/**
 * Categories_Page class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Admin\Pages;

use Tuedion\CookieConsent\Consent\Cookie_Rules;
use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Defaults;
use Tuedion\CookieConsent\Diagnostics\Cookie_Scanner;
use Tuedion\CookieConsent\Integrations\Recipe_Registry;
use Tuedion\CookieConsent\Integrations\Service_Registry;
use Tuedion\CookieConsent\Settings\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Categories admin page and handles its form and AJAX actions.
 */
final class Categories_Page {

	/**
	 * Register the AJAX actions of the Categories page.
	 */
	public static function register(): void {
		add_action( 'wp_ajax_tdcc_add_preset_service', array( self::class, 'handle_ajax_add_preset' ) );
		add_action( 'wp_ajax_tdcc_delete_service', array( self::class, 'handle_ajax_delete_service' ) );
	}

	/**
	 * AJAX endpoint to asynchronously add a service preset or detected tracker to configuration.
	 */
	public static function handle_ajax_add_preset(): void {
		check_ajax_referer( 'tuedion_cookie_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		$preset_key = sanitize_key( wp_unslash( (string) ( $_POST['preset_key'] ?? '' ) ) );
		if ( '' === $preset_key ) {
			wp_send_json_error( array( 'message' => __( 'Invalid service preset identifier.', 'tuedion-cookie' ) ) );
		}

		// Serialize settings writes: a second request at the same time must not remove this change.
		if ( ! Repository::lock_settings() ) {
			wp_send_json_error( array( 'message' => Repository::get_lock_message() ) );
		}

		$all_recipes = Recipe_Registry::get_all();
		$recipe      = $all_recipes[ $preset_key ] ?? null;

		// If not in standard recipes, check detected services from Cookie_Scanner.
		if ( null === $recipe ) {
			$scan_results      = Cookie_Scanner::get_results();
			$detected_services = (array) ( $scan_results['detected_services'] ?? array() );
			if ( isset( $detected_services[ $preset_key ] ) ) {
				$ds     = $detected_services[ $preset_key ];
				$recipe = array(
					'name'        => $ds['name'] ?? $preset_key,
					'category'    => $ds['category'] ?? 'marketing',
					'auto_clear'  => $ds['auto_clear'] ?? array(),
					'description' => $ds['description'] ?? '',
				);
			}
		}

		if ( null === $recipe ) {
			wp_send_json_error( array( 'message' => __( 'Preset not found in recipe catalogue.', 'tuedion-cookie' ) ) );
		}

		$settings          = Repository::get_settings();
		$existing_services = $settings['services'] ?? array();

		foreach ( $existing_services as $es ) {
			if ( ( $es['id'] ?? '' ) === $preset_key ) {
				wp_send_json_success(
					array(
						'already_exists' => true,
						/* translators: %s: Service name */
						'message'        => sprintf( __( 'Service "%s" is already configured.', 'tuedion-cookie' ), $recipe['name'] ?? $preset_key ),
						'service'        => $es,
						'preset_key'     => $preset_key,
					)
				);
				return;
			}
		}

		$clean_cookies = array();
		foreach ( (array) ( $recipe['auto_clear'] ?? array() ) as $pat ) {
			$clean_pat = Cookie_Rules::to_name( (string) $pat );
			if ( '' !== $clean_pat ) {
				$clean_cookies[] = $clean_pat;
			}
		}

		$new_service = array(
			'id'          => $preset_key,
			'label'       => $recipe['name'] ?? $preset_key,
			'category'    => $recipe['category'] ?? 'marketing',
			'cookies'     => $clean_cookies,
			'description' => $recipe['description'] ?? '',
		);

		$existing_services[]  = $new_service;
		$settings['services'] = $existing_services;

		$errors = Repository::save_settings( $settings );
		if ( $errors ) {
			wp_send_json_error( array( 'message' => implode( ' ', $errors ) ) );
		}

		// The validator can give the service another category.
		foreach ( Repository::get_settings()['services'] as $stored_service ) {
			if ( $stored_service['id'] === $preset_key ) {
				$new_service = $stored_service;
			}
		}
		$new_service['blocking'] = self::describe_blocking( $new_service );

		// A raw URL: admin.js escapes it when it builds the link. wp_nonce_url() would return it HTML-escaped (&amp;).
		$delete_url = add_query_arg(
			array(
				'action'   => 'delete_svc',
				'svc_id'   => $preset_key,
				'_wpnonce' => wp_create_nonce( 'tuedion_delete_service' ),
			),
			admin_url( 'admin.php?page=tuedion-cookie-categories' )
		);

		/* translators: %s: Service name */
		$added_msg = sprintf( __( 'Service "%s" added to your cookie preferences.', 'tuedion-cookie' ), $new_service['label'] );

		wp_send_json_success(
			array(
				'message'        => $added_msg,
				'service'        => $new_service,
				'preset_key'     => $preset_key,
				'delete_url'     => $delete_url,
				'total_services' => count( $existing_services ),
			)
		);
	}

	/**
	 * AJAX endpoint to asynchronously delete a service from configuration.
	 */
	public static function handle_ajax_delete_service(): void {
		check_ajax_referer( 'tuedion_cookie_admin_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized permission.', 'tuedion-cookie' ) ), 403 );
		}

		$svc_id = sanitize_key( wp_unslash( (string) ( $_POST['service_id'] ?? '' ) ) );
		if ( '' === $svc_id ) {
			wp_send_json_error( array( 'message' => __( 'Invalid service identifier.', 'tuedion-cookie' ) ) );
		}

		// Serialize settings writes: a second request at the same time must not remove this change.
		if ( ! Repository::lock_settings() ) {
			wp_send_json_error( array( 'message' => Repository::get_lock_message() ) );
		}

		$settings          = Repository::get_settings();
		$services          = $settings['services'] ?? array();
		$found_cat         = null;
		$filtered_services = array();

		foreach ( $services as $s ) {
			if ( ( $s['id'] ?? '' ) === $svc_id ) {
				$found_cat = $s['category'] ?? null;
			} else {
				$filtered_services[] = $s;
			}
		}

		if ( null === $found_cat ) {
			wp_send_json_error( array( 'message' => __( 'Service not found in configuration.', 'tuedion-cookie' ) ) );
		}

		$settings['services'] = array_values( $filtered_services );
		$errors               = Repository::save_settings( $settings );
		if ( $errors ) {
			wp_send_json_error( array( 'message' => implode( ' ', $errors ) ) );
		}
		\Tuedion\CookieConsent\I18n\Translation_Manager::purge_custom_cookie_tables();
		\Tuedion\CookieConsent\Integrations\Cache_Compatibility::purge_all_caches();

		wp_send_json_success(
			array(
				'message'        => __( 'Service removed from cookie preferences.', 'tuedion-cookie' ),
				'service_id'     => $svc_id,
				'category'       => $found_cat,
				'total_services' => count( $settings['services'] ),
			)
		);
	}

	/**
	 * Carry out the change that the request asks for.
	 *
	 * @return array{string|null, string} Notice for the administrator (null: nothing to say) and its type.
	 */
	private static function handle_request(): array {
		// Run Site Scan. A scan can take longer than the settings lock lasts and does not need it.
		if ( isset( $_POST['tuedion_run_scanner'] ) && check_admin_referer( 'tuedion_scanner_action', 'tuedion_scanner_nonce' ) ) {
			$scan_result  = Cookie_Scanner::scan( true );
			$svc_count    = (int) ( $scan_result['stats']['detected_services_count'] ?? 0 );
			$cookie_count = (int) ( $scan_result['stats']['detected_cookies_count'] ?? 0 );
			return array(
				sprintf(
					/* translators: 1: Number of services, 2: Number of cookies */
					esc_html__( 'Website scan completed! Detected %1$d active services and %2$d cookies on your site.', 'tuedion-cookie' ),
					$svc_count,
					$cookie_count
				),
				'success',
			);
		}

		// Every change below reads and saves the settings under one lock. It ends with the request.
		$is_change = isset( $_GET['action'] ) || ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] );
		if ( ! $is_change ) {
			return array( null, 'success' );
		}
		if ( ! Repository::lock_settings() ) {
			return array( Repository::get_lock_message(), 'error' );
		}

		// 1. Handle Add / Edit Category
		if ( isset( $_POST['tuedion_save_category'] ) && check_admin_referer( 'tuedion_category_action', 'tuedion_category_nonce' ) ) {
			$cat_id       = sanitize_key( wp_unslash( (string) ( $_POST['cat_id'] ?? '' ) ) );
			$cat_label    = sanitize_text_field( wp_unslash( (string) ( $_POST['cat_label'] ?? '' ) ) );
			$cat_desc     = wp_kses_post( wp_unslash( (string) ( $_POST['cat_description'] ?? '' ) ) );
			$is_read_only = ! empty( $_POST['cat_read_only'] ) || 'necessary' === $cat_id;
			$is_enabled   = $is_read_only || ! empty( $_POST['cat_enabled'] );

			if ( ! empty( $cat_id ) && ! empty( $cat_label ) ) {
				$settings   = Repository::get_settings();
				$categories = $settings['categories'] ?? array();
				$found      = false;

				foreach ( $categories as &$cat ) {
					if ( $cat['id'] === $cat_id ) {
						$cat['label']       = $cat_label;
						$cat['description'] = $cat_desc;
						$cat['readOnly']    = $is_read_only;
						$cat['enabled']     = $is_enabled;
						$found              = true;
						break;
					}
				}
				unset( $cat );

				if ( ! $found ) {
					$categories[] = array(
						'id'          => $cat_id,
						'label'       => $cat_label,
						'description' => $cat_desc,
						'readOnly'    => $is_read_only,
						'enabled'     => $is_enabled,
						'autoClear'   => array(),
					);
				}

				$settings['categories'] = $categories;
				return self::save_with_notice( $settings, esc_html__( 'Category saved successfully.', 'tuedion-cookie' ) );
			}
		}

		// The address keeps "action=delete_..." after a deletion. A form that is sent from that page must not delete again.
		$is_get = isset( $_SERVER['REQUEST_METHOD'] ) && 'GET' === $_SERVER['REQUEST_METHOD'];

		// 2. Handle Delete Category
		if ( $is_get && isset( $_GET['action'], $_GET['cat_id'] ) && 'delete_cat' === $_GET['action'] ) {
			check_admin_referer( 'tuedion_delete_category' );
			$del_id = sanitize_key( wp_unslash( $_GET['cat_id'] ) );

			if ( 'necessary' === $del_id ) {
				return array( esc_html__( 'The "necessary" category is strictly required by consent regulations and cannot be deleted.', 'tuedion-cookie' ), 'error' );
			}

			$settings               = Repository::get_settings();
			$settings['categories'] = array_values( array_filter( $settings['categories'], fn( $c ) => $c['id'] !== $del_id ) );
			// Remove orphaned services.
			$settings['services'] = array_values( array_filter( $settings['services'], fn( $s ) => ( $s['category'] ?? '' ) !== $del_id ) );
			return self::save_with_notice( $settings, esc_html__( 'Category and its attached services removed successfully.', 'tuedion-cookie' ) );
		}

		// 2b. Handle Reset Categories
		if ( isset( $_POST['tuedion_reset_categories'] ) && check_admin_referer( 'tuedion_reset_action', 'tuedion_reset_nonce' ) ) {
			$settings               = Repository::get_settings();
			$defaults               = \Tuedion\CookieConsent\Settings\Defaults::get();
			$settings['categories'] = $defaults['categories'];

			return self::save_with_notice( $settings, esc_html__( 'Categories have been reset to their default values.', 'tuedion-cookie' ) );
		}

		// 3. Handle Add / Edit Service
		if ( isset( $_POST['tuedion_save_service'] ) && check_admin_referer( 'tuedion_service_action', 'tuedion_service_nonce' ) ) {
			$svc_id       = sanitize_key( wp_unslash( (string) ( $_POST['svc_id'] ?? '' ) ) );
			$svc_label    = sanitize_text_field( wp_unslash( (string) ( $_POST['svc_label'] ?? '' ) ) );
			$svc_category = sanitize_key( wp_unslash( (string) ( $_POST['svc_category'] ?? '' ) ) );
			$raw_cookies  = sanitize_text_field( wp_unslash( (string) ( $_POST['svc_cookies'] ?? '' ) ) );
			$cookies_list = array_values( array_filter( array_map( 'trim', explode( ',', $raw_cookies ) ) ) );

			$raw_domains = array_values( array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( (string) ( $_POST['svc_domains'] ?? '' ) ) ) ) ) ) );
			$domains     = Validator::sanitize_domains( $raw_domains );
			if ( count( $domains ) < count( array_unique( $raw_domains ) ) ) {
				return array( esc_html__( 'A domain is not valid. Enter host names such as tracker.example.com. The domain of this site cannot be blocked.', 'tuedion-cookie' ), 'error' );
			}

			if ( ! in_array( $svc_category, array_column( Repository::get_settings()['categories'] ?? array(), 'id' ), true ) ) {
				return array( esc_html__( 'The service was not saved. Select a category for it.', 'tuedion-cookie' ), 'error' );
			}

			if ( ! empty( $svc_id ) && ! empty( $svc_label ) ) {
				$settings = Repository::get_settings();
				$services = $settings['services'] ?? array();
				$found    = false;

				foreach ( $services as &$svc ) {
					if ( $svc['id'] === $svc_id ) {
						$svc['label']    = $svc_label;
						$svc['category'] = $svc_category;
						$svc['cookies']  = $cookies_list;
						$svc['domains']  = $domains;
						$found           = true;
						break;
					}
				}
				unset( $svc );

				if ( ! $found ) {
					$services[] = array(
						'id'       => $svc_id,
						'label'    => $svc_label,
						'category' => $svc_category,
						'cookies'  => $cookies_list,
						'domains'  => $domains,
					);
				}

				$settings['services'] = $services;
				return self::save_with_notice( $settings, esc_html__( 'Service saved successfully.', 'tuedion-cookie' ) );
			}
		}

		// 4. Handle Delete Service
		if ( $is_get && isset( $_GET['action'], $_GET['svc_id'] ) && 'delete_svc' === $_GET['action'] ) {
			check_admin_referer( 'tuedion_delete_service' );
			$del_svc_id           = sanitize_key( wp_unslash( $_GET['svc_id'] ) );
			$settings             = Repository::get_settings();
			$settings['services'] = array_values( array_filter( $settings['services'], fn( $s ) => $s['id'] !== $del_svc_id ) );
			$result               = self::save_with_notice( $settings, esc_html__( 'Service deleted successfully.', 'tuedion-cookie' ) );
			if ( 'success' === $result[1] ) {
				\Tuedion\CookieConsent\I18n\Translation_Manager::purge_custom_cookie_tables();
				\Tuedion\CookieConsent\Integrations\Cache_Compatibility::purge_all_caches();
			}
			return $result;
		}

		// 5. Handle Auto-Sync Detected Services to Configuration
		if ( isset( $_POST['tuedion_sync_detected_services'] ) && check_admin_referer( 'tuedion_sync_action', 'tuedion_sync_nonce' ) ) {
			$synced_count = Cookie_Scanner::sync_detected_services_to_settings();
			if ( null === $synced_count ) {
				return array( Repository::get_lock_message(), 'error' );
			}
			return array(
				sprintf(
					/* translators: %d: Number of synchronized services */
					esc_html__( '%d detected services have been synchronized to your active cookie preferences!', 'tuedion-cookie' ),
					$synced_count
				),
				'success',
			);
		}

		// 6. Handle 1-Click Add Preset/Detected Service
		if ( isset( $_POST['tuedion_add_preset_service'] ) && check_admin_referer( 'tuedion_add_preset_action', 'tuedion_add_preset_nonce' ) ) {
			$preset_key  = sanitize_key( wp_unslash( (string) ( $_POST['preset_key'] ?? '' ) ) );
			$all_recipes = Recipe_Registry::get_all();
			if ( isset( $all_recipes[ $preset_key ] ) ) {
				$recipe            = $all_recipes[ $preset_key ];
				$settings          = Repository::get_settings();
				$existing_services = $settings['services'] ?? array();
				$already_exists    = false;
				foreach ( $existing_services as $es ) {
					if ( ( $es['id'] ?? '' ) === $preset_key ) {
						$already_exists = true;
						break;
					}
				}
				if ( ! $already_exists ) {
					$clean_cookies = array();
					foreach ( (array) ( $recipe['auto_clear'] ?? array() ) as $pat ) {
						$clean_pat = Cookie_Rules::to_name( (string) $pat );
						if ( '' !== $clean_pat ) {
							$clean_cookies[] = $clean_pat;
						}
					}
					$existing_services[]  = array(
						'id'       => $preset_key,
						'label'    => $recipe['name'] ?? $preset_key,
						'category' => $recipe['category'] ?? 'marketing',
						'cookies'  => $clean_cookies,
					);
					$settings['services'] = $existing_services;
					/* translators: %s: Service name */
					return self::save_with_notice( $settings, sprintf( esc_html__( 'Service "%s" added to your cookie preferences.', 'tuedion-cookie' ), $recipe['name'] ) );
				}
			}
		}

		return array( null, 'success' );
	}

	/**
	 * Tell the administrator what the plugin blocks for a service.
	 *
	 * @param array<string, mixed> $service Service settings.
	 */
	private static function describe_blocking( array $service ): string {
		foreach ( Repository::get_settings()['categories'] as $category ) {
			if ( $category['id'] === $service['category'] && ! empty( $category['readOnly'] ) ) {
				return __( 'Not blocked: the category needs no consent', 'tuedion-cookie' );
			}
		}
		if ( isset( Service_Registry::get_catalogue()[ $service['id'] ] ) ) {
			return __( 'Built-in rules', 'tuedion-cookie' );
		}
		return empty( $service['domains'] ) ? __( 'Only listed, not blocked', 'tuedion-cookie' ) : implode( ', ', $service['domains'] );
	}

	/**
	 * Save the settings and report the result.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 * @param string               $success  Notice for a successful save.
	 * @return array{string, string} Notice and its type.
	 */
	private static function save_with_notice( array $settings, string $success ): array {
		$errors = Repository::save_settings( $settings );
		return $errors ? array( implode( ' ', $errors ), 'error' ) : array( $success, 'success' );
	}

	/**
	 * Render the Categories admin page and handle its form submissions.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'tuedion-cookie' ) );
		}

		[ $notice, $notice_type ] = self::handle_request();

		$settings   = Repository::get_settings();
		$categories = $settings['categories'] ?? array();
		$services   = $settings['services'] ?? array();
		?>
		<div class="wrap tdcc-admin-wrap">
			<header class="tdcc-header">
				<h1><?php echo esc_html__( 'Categories & Tracking Services Manager', 'tuedion-cookie' ); ?></h1>
			</header>

			<?php if ( null !== $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice_type ); ?> is-dismissible tdcc-notice">
					<p><?php echo esc_html( $notice ); ?></p>
				</div>
			<?php endif; ?>

			<div class="tdcc-warning-box">
				<span class="dashicons dashicons-warning"></span>
				<p>
					<?php echo esc_html__( 'Modifying categories or assigned services alters consent purposes. After making changes here, please visit the Experience editor to increment the revision and re-prompt existing visitors.', 'tuedion-cookie' ); ?>
				</p>
			</div>

			<!-- Categories Section -->
			<div class="tdcc-card">
				<h2><?php echo esc_html__( 'Configured Categories', 'tuedion-cookie' ); ?></h2>
				<table class="widefat striped" role="presentation">
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html__( 'ID', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Label', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Description', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Type', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Services', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Actions', 'tuedion-cookie' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						foreach ( $categories as $cat ) :
							$svc_count    = count( array_filter( $services, fn( $s ) => ( $s['category'] ?? '' ) === $cat['id'] ) );
							$is_read_only = ! empty( $cat['readOnly'] );
							?>
							<tr data-cat-id="<?php echo esc_attr( $cat['id'] ); ?>">
								<td><code><?php echo esc_html( $cat['id'] ); ?></code></td>
								<td><strong><?php echo esc_html( $cat['label'] ); ?></strong></td>
								<td><?php echo wp_kses_post( $cat['description'] ); ?></td>
								<td>
									<?php if ( $is_read_only ) : ?>
										<span class="tdcc-badge tdcc-badge-enabled"><?php echo esc_html__( 'Strictly Necessary', 'tuedion-cookie' ); ?></span>
									<?php else : ?>
										<span class="tdcc-badge tdcc-badge-draft"><?php echo esc_html__( 'Optional', 'tuedion-cookie' ); ?></span>
									<?php endif; ?>
								</td>
								<td class="tdcc-cat-service-count" data-cat-count="<?php echo esc_attr( $cat['id'] ); ?>"><?php echo esc_html( (string) $svc_count ); ?></td>
								<td>
									<?php
									if ( ! $is_read_only ) :
										$delete_cat_url = wp_nonce_url(
											add_query_arg(
												array(
													'action' => 'delete_cat',
													'cat_id' => $cat['id'],
												)
											),
											'tuedion_delete_category'
										);
										?>
										<a href="<?php echo esc_url( $delete_cat_url ); ?>" class="button button-link-delete" onclick="return confirm('<?php echo esc_attr__( 'Are you sure you want to delete this category?', 'tuedion-cookie' ); ?>');">
											<?php echo esc_html__( 'Delete', 'tuedion-cookie' ); ?>
										</a>
									<?php else : ?>
										<em><?php echo esc_html__( 'Protected', 'tuedion-cookie' ); ?></em>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 2rem;">
					<h3 class="tdcc-subheading" style="margin: 0;"><?php echo esc_html__( 'Add or Update Category', 'tuedion-cookie' ); ?></h3>
					<form method="post" action="" style="display:inline-block; margin: 0;">
						<?php wp_nonce_field( 'tuedion_reset_action', 'tuedion_reset_nonce' ); ?>
						<input type="hidden" name="tuedion_reset_categories" value="1">
						<input type="submit" class="button button-link-delete" value="<?php echo esc_attr__( 'Restore Default Categories', 'tuedion-cookie' ); ?>" onclick="return confirm('<?php echo esc_attr__( 'This will overwrite your categories with the 4 default categories. Are you sure?', 'tuedion-cookie' ); ?>');">
					</form>
				</div>
				<form method="post" action="" class="tdcc-inline-form">
					<?php wp_nonce_field( 'tuedion_category_action', 'tuedion_category_nonce' ); ?>
					<input type="hidden" name="tuedion_save_category" value="1">

					<div class="tdcc-form-row">
						<label for="cat_id"><?php echo esc_html__( 'Category ID (slug):', 'tuedion-cookie' ); ?></label>
						<input type="text" name="cat_id" id="cat_id" placeholder="e.g. personalization" required class="regular-text">

						<label for="cat_label"><?php echo esc_html__( 'Public Label:', 'tuedion-cookie' ); ?></label>
						<input type="text" name="cat_label" id="cat_label" placeholder="e.g. Personalization Cookies" required class="regular-text">
					</div>

					<div class="tdcc-form-row">
						<label for="cat_description"><?php echo esc_html__( 'Description / Purpose:', 'tuedion-cookie' ); ?></label>
						<textarea name="cat_description" id="cat_description" rows="2" class="large-text" placeholder="<?php echo esc_attr__( 'Explain why these cookies are stored...', 'tuedion-cookie' ); ?>"></textarea>
					</div>

					<p class="submit">
						<input type="submit" class="button button-secondary" value="<?php echo esc_attr__( 'Save Category', 'tuedion-cookie' ); ?>">
					</p>
				</form>
			</div>

			<!-- Services Section -->
			<div class="tdcc-card">
				<h2><?php echo esc_html__( 'Tracking Services (Granular Control)', 'tuedion-cookie' ); ?></h2>
				<table class="widefat striped" role="presentation">
					<thead>
						<tr>
							<th scope="col"><?php echo esc_html__( 'Service Key', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Label', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Parent Category', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Associated Cookies', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Blocking', 'tuedion-cookie' ); ?></th>
							<th scope="col"><?php echo esc_html__( 'Actions', 'tuedion-cookie' ); ?></th>
						</tr>
					</thead>
					<tbody id="tdcc-configured-services-tbody">
						<?php if ( empty( $services ) ) : ?>
							<tr class="tdcc-no-services-row">
								<td colspan="6"><em><?php echo esc_html__( 'No granular services defined yet. Trackers will be governed at category level.', 'tuedion-cookie' ); ?></em></td>
							</tr>
						<?php else : ?>
							<?php
							foreach ( $services as $svc ) :
								$delete_svc_url = wp_nonce_url(
									add_query_arg(
										array(
											'action' => 'delete_svc',
											'svc_id' => $svc['id'],
										)
									),
									'tuedion_delete_service'
								);
								?>
								<tr data-service-id="<?php echo esc_attr( $svc['id'] ); ?>" data-category="<?php echo esc_attr( $svc['category'] ?? '' ); ?>">
									<td><code><?php echo esc_html( $svc['id'] ); ?></code></td>
									<td><strong><?php echo esc_html( $svc['label'] ); ?></strong></td>
									<td><code><?php echo esc_html( $svc['category'] ); ?></code></td>
									<td><code><?php echo esc_html( implode( ', ', (array) ( $svc['cookies'] ?? array() ) ) ); ?></code></td>
									<td><?php echo esc_html( self::describe_blocking( $svc ) ); ?></td>
									<td>
										<a href="<?php echo esc_url( $delete_svc_url ); ?>" class="button button-link-delete tdcc-delete-svc-btn" data-service-id="<?php echo esc_attr( $svc['id'] ); ?>" data-confirm="<?php echo esc_attr__( 'Delete this service?', 'tuedion-cookie' ); ?>">
											<?php echo esc_html__( 'Delete', 'tuedion-cookie' ); ?>
										</a>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>

				<h3 class="tdcc-subheading"><?php echo esc_html__( 'Add Tracking Service', 'tuedion-cookie' ); ?></h3>
				<form method="post" action="" class="tdcc-inline-form">
					<?php wp_nonce_field( 'tuedion_service_action', 'tuedion_service_nonce' ); ?>
					<input type="hidden" name="tuedion_save_service" value="1">

					<div class="tdcc-form-row">
						<label for="svc_id"><?php echo esc_html__( 'Service ID (slug):', 'tuedion-cookie' ); ?></label>
						<input type="text" name="svc_id" id="svc_id" placeholder="e.g. google-analytics" required class="regular-text">

						<label for="svc_label"><?php echo esc_html__( 'Display Label:', 'tuedion-cookie' ); ?></label>
						<input type="text" name="svc_label" id="svc_label" placeholder="e.g. Google Analytics 4" required class="regular-text">

						<label for="svc_category"><?php echo esc_html__( 'Category:', 'tuedion-cookie' ); ?></label>
						<select name="svc_category" id="svc_category" required>
							<option value=""><?php echo esc_html__( 'Select a category', 'tuedion-cookie' ); ?></option>
							<?php foreach ( $categories as $cat ) : ?>
								<option value="<?php echo esc_attr( $cat['id'] ); ?>">
									<?php echo esc_html( $cat['label'] ); ?> (<?php echo esc_html( $cat['id'] ); ?>)
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="tdcc-form-row">
						<label for="svc_cookies"><?php echo esc_html__( 'Associated Cookie Names (comma-separated):', 'tuedion-cookie' ); ?></label>
						<input type="text" name="svc_cookies" id="svc_cookies" placeholder="_ga, _gid, _gat" class="large-text">
					</div>

					<div class="tdcc-form-row">
						<label for="svc_domains"><?php echo esc_html__( 'Domains to Block (comma-separated):', 'tuedion-cookie' ); ?></label>
						<input type="text" name="svc_domains" id="svc_domains" placeholder="tracker.example.com" class="large-text" aria-describedby="svc_domains_help">
					</div>
					<p class="description" id="svc_domains_help">
						<?php echo esc_html__( 'Scripts and iframes from these domains load only after consent. The plugin already knows the domains of the services in the catalogue. Another service without a domain is only listed in the preferences: the plugin does not block it.', 'tuedion-cookie' ); ?>
					</p>

					<p class="submit">
						<input type="submit" class="button button-secondary" value="<?php echo esc_attr__( 'Add Service', 'tuedion-cookie' ); ?>">
					</p>
				</form>
			</div>

			<!-- Ecosystem Adapters & Service Directory Section -->
			<?php
			$wc_active    = \Tuedion\CookieConsent\Integrations\Adapters\WooCommerce_Adapter::is_active();
			$elem_active  = \Tuedion\CookieConsent\Integrations\Adapters\Elementor_Adapter::is_active();
			$form_plugins = \Tuedion\CookieConsent\Integrations\Adapters\Forms_Adapter::get_active_form_plugins();
			$all_recipes  = \Tuedion\CookieConsent\Integrations\Recipe_Registry::get_all();
			?>
			<div class="tdcc-card">
				<h2><?php echo esc_html__( 'Ecosystem Adapters & Integration Catalogue', 'tuedion-cookie' ); ?></h2>
				<p class="description">
					<?php echo esc_html__( 'Tuedion Cookie automatically interfaces with the active WordPress ecosystem to protect core site functions, avoid broken checkouts or forms, and govern third-party trackers declaratively.', 'tuedion-cookie' ); ?>
				</p>

				<!-- Adapter Status Badges -->
				<div class="tdcc-adapters-grid">
					<div class="tdcc-adapter-card">
						<div class="tdcc-adapter-header">
							<strong><?php echo esc_html__( 'WooCommerce', 'tuedion-cookie' ); ?></strong>
							<?php if ( $wc_active ) : ?>
								<span class="tdcc-badge tdcc-badge-enabled"><?php echo esc_html__( 'Active & Protected', 'tuedion-cookie' ); ?></span>
							<?php else : ?>
								<span class="tdcc-badge tdcc-badge-neutral"><?php echo esc_html__( 'Not Installed', 'tuedion-cookie' ); ?></span>
							<?php endif; ?>
						</div>
						<p class="tdcc-adapter-desc">
							<?php echo esc_html__( 'Cart session & checkout cookies are strictly protected under necessary category with zero checkout disruption.', 'tuedion-cookie' ); ?>
						</p>
					</div>

					<div class="tdcc-adapter-card">
						<div class="tdcc-adapter-header">
							<strong><?php echo esc_html__( 'Elementor', 'tuedion-cookie' ); ?></strong>
							<?php if ( $elem_active ) : ?>
								<span class="tdcc-badge tdcc-badge-enabled"><?php echo esc_html__( 'Active & Protected', 'tuedion-cookie' ); ?></span>
							<?php else : ?>
								<span class="tdcc-badge tdcc-badge-neutral"><?php echo esc_html__( 'Not Installed', 'tuedion-cookie' ); ?></span>
							<?php endif; ?>
						</div>
						<p class="tdcc-adapter-desc">
							<?php echo esc_html__( 'Video & map widgets automatically converted to consent placeholder cards with popup reactivation support.', 'tuedion-cookie' ); ?>
						</p>
					</div>

					<div class="tdcc-adapter-card">
						<div class="tdcc-adapter-header">
							<strong><?php echo esc_html__( 'Form Plugins (CF7 / WPForms / GF)', 'tuedion-cookie' ); ?></strong>
							<?php if ( in_array( true, $form_plugins, true ) ) : ?>
								<span class="tdcc-badge tdcc-badge-enabled"><?php echo esc_html__( 'Active & Guarded', 'tuedion-cookie' ); ?></span>
							<?php else : ?>
								<span class="tdcc-badge tdcc-badge-neutral"><?php echo esc_html__( 'Standard Core Forms', 'tuedion-cookie' ); ?></span>
							<?php endif; ?>
						</div>
						<p class="tdcc-adapter-desc">
							<?php echo esc_html__( 'Anti-spam verification and CAPTCHA challenges guarded with accessible unlock notices to prevent silent form failures.', 'tuedion-cookie' ); ?>
						</p>
					</div>

					<div class="tdcc-adapter-card">
						<div class="tdcc-adapter-header">
							<strong><?php echo esc_html__( 'Speed & Cache Engines', 'tuedion-cookie' ); ?></strong>
							<span class="tdcc-badge tdcc-badge-enabled"><?php echo esc_html__( '12 Engines Supported', 'tuedion-cookie' ); ?></span>
						</div>
						<p class="tdcc-adapter-desc">
							<?php echo esc_html__( 'WP Rocket, LiteSpeed, Autoptimize, FlyingPress, Perfmatters & Cloudflare Rocket Loader exclusions active.', 'tuedion-cookie' ); ?>
						</p>
					</div>
				</div>

				<!-- Scanner v3 Professional Console -->
				<?php
				$scan_results            = Cookie_Scanner::get_results();
				$detected_services       = (array) ( $scan_results['detected_services'] ?? array() );
				$detected_cookies        = (array) ( $scan_results['detected_cookies'] ?? array() );
				$scan_stats              = (array) ( $scan_results['stats'] ?? array() );
				$last_scan_date          = (string) ( $scan_results['last_scan_date'] ?? '' );
				$last_scan_time          = (int) ( $scan_results['timestamp'] ?? 0 );
				$last_scan_mode          = (string) ( $scan_results['mode'] ?? 'quick' );
				$configured_service_ids  = array_column( $services, 'id' );
				$detected_count          = count( $detected_services );
				$scanner_config          = (array) ( $settings['scanner'] ?? Defaults::get()['scanner'] );
				$cron_enabled            = ! empty( $scanner_config['cron_enabled'] );
				$cron_schedule           = (string) ( $scanner_config['schedule'] ?? 'weekly' );
				$schedule_labels         = array(
					'daily'   => __( 'Daily', 'tuedion-cookie' ),
					'weekly'  => __( 'Weekly', 'tuedion-cookie' ),
					'monthly' => __( 'Monthly', 'tuedion-cookie' ),
				);
				$cron_schedule_label     = $schedule_labels[ $cron_schedule ] ?? __( 'Weekly', 'tuedion-cookie' );
				$available_post_types    = Cookie_Scanner::get_available_post_types();
				$configured_scan_targets = (array) ( $scanner_config['scan_targets'] ?? array( 'home', 'page', 'post' ) );

				// The time since the last scan is computed on each page load, so it does not stay at the value of the scan time.
				$last_scan_human = '';
				if ( $last_scan_time > 0 ) {
					/* translators: %s: Time since the last scan, for example "5 mins" or "2 days". */
					$last_scan_human = sprintf( __( '%s ago', 'tuedion-cookie' ), human_time_diff( $last_scan_time, time() ) );
				}

				// Scanner v3 Intelligence Layer Data.
				$unknown_detector  = new \Tuedion\CookieConsent\Scanner\Detection\Unknown_Resource_Detector();
				$unknown_resources = $unknown_detector->get_all();
				$unknown_count     = count( $unknown_resources );

				$scan_history = \Tuedion\CookieConsent\Scanner\Scan_Repository::get_history( 10 );
				$latest_scan  = \Tuedion\CookieConsent\Scanner\Scan_Repository::get_latest_scan();
				$latest_diff  = $latest_scan ? $latest_scan->diff : ( $scan_results['diff'] ?? array() );

				$change_watcher         = new \Tuedion\CookieConsent\Scanner\Smart\Change_Watcher();
				$has_structural_changes = $change_watcher->has_changes();
				$pending_change         = $change_watcher->get_pending_change();
				?>

				<?php if ( $has_structural_changes && $pending_change ) : ?>
					<div class="tdcc-notice-banner tdcc-notice-warning" id="tdcc-drift-banner">
						<div class="tdcc-notice-content">
							<span class="dashicons dashicons-warning tdcc-notice-icon"></span>
							<div>
								<strong><?php echo esc_html__( 'Structural Site Changes Detected:', 'tuedion-cookie' ); ?></strong>
								<?php
								$c_type = (string) ( $pending_change['type'] ?? '' );
								if ( 'plugin_activated' === $c_type ) {
									/* translators: %s: Plugin file */
									echo esc_html( sprintf( __( 'A WordPress plugin (%s) was recently activated.', 'tuedion-cookie' ), $pending_change['context']['plugin'] ?? '' ) );
								} elseif ( 'plugin_deactivated' === $c_type ) {
									/* translators: %s: Plugin file */
									echo esc_html( sprintf( __( 'A WordPress plugin (%s) was recently deactivated.', 'tuedion-cookie' ), $pending_change['context']['plugin'] ?? '' ) );
								} elseif ( 'theme_switched' === $c_type ) {
									/* translators: %s: Theme name */
									echo esc_html( sprintf( __( 'The active theme was switched to "%s".', 'tuedion-cookie' ), $pending_change['context']['theme'] ?? '' ) );
								} else {
									echo esc_html__( 'Plugins or theme configurations have recently changed.', 'tuedion-cookie' );
								}
								?>
								<span class="tdcc-notice-sub"><?php echo esc_html__( 'We recommend running a Smart Scan to detect any newly introduced cookies or third-party tracking scripts.', 'tuedion-cookie' ); ?></span>
							</div>
						</div>
						<button type="button" class="button button-small button-secondary tdcc-client-scan-btn" data-mode="smart" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tuedion_scanner_action' ) ); ?>">
							<?php echo esc_html__( 'Run Smart Scan Now', 'tuedion-cookie' ); ?>
						</button>
					</div>
				<?php endif; ?>

				<div class="tdcc-scanner-hero">
					<div class="tdcc-scanner-header">
						<div class="tdcc-scanner-title">
							<span class="dashicons dashicons-search"></span>
							<div>
								<h3>
									<?php echo esc_html__( 'Website Tracker & Service Scanner v3', 'tuedion-cookie' ); ?>
								</h3>
								<p>
									<?php if ( ! empty( $last_scan_date ) ) : ?>
										<?php
										/* translators: 1: Scan date, 2: Human readable relative time, 3: Scan mode */
										echo esc_html( sprintf( __( 'Last scan: %1$s (%2$s) via %3$s Scan', 'tuedion-cookie' ), $last_scan_date, $last_scan_human, ucfirst( $last_scan_mode ) ) );
										?>
									<?php else : ?>
										<?php echo esc_html__( 'No scan executed yet. Run a site scan to detect active services and cookies.', 'tuedion-cookie' ); ?>
									<?php endif; ?>
								</p>
								<div class="tdcc-scanner-badges">
									<?php if ( $cron_enabled ) : ?>
										<span class="tdcc-badge tdcc-badge-inline tdcc-badge-cron-on">
											<span class="dashicons dashicons-backup"></span>
											<?php
											/* translators: %s: Cron schedule frequency label */
											echo esc_html( sprintf( __( 'WP-Cron Auto-Scan: Active (%s)', 'tuedion-cookie' ), $cron_schedule_label ) );
											?>
										</span>
									<?php else : ?>
										<span class="tdcc-badge tdcc-badge-inline tdcc-badge-cron-off">
											<span class="dashicons dashicons-backup"></span>
											<?php echo esc_html__( 'WP-Cron Auto-Scan: Off', 'tuedion-cookie' ); ?>
										</span>
									<?php endif; ?>
									<span class="tdcc-badge tdcc-badge-inline tdcc-badge-database">
										<span class="dashicons dashicons-database"></span>
										<?php
										$db_meta = \Tuedion\CookieConsent\Database\Cookie_Database::get_metadata();
										/* translators: 1: Record count, 2: Version date */
										echo esc_html( sprintf( __( 'Open Cookie DB: %1$d patterns (%2$s)', 'tuedion-cookie' ), $db_meta['records_count'] ?? 0, $db_meta['version'] ?? 'bundled' ) );
										?>
									</span>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=tuedion-cookie-settings#tdcc-scanner-settings' ) ); ?>" class="tdcc-scanner-badge-link">
										<span class="dashicons dashicons-admin-generic"></span>
										<?php echo esc_html__( 'Configure Scheduled Scans & Email Alerts', 'tuedion-cookie' ); ?> &rarr;
									</a>
								</div>
							</div>
						</div>

						<div class="tdcc-scanner-actions">
							<button type="button" class="button button-primary tdcc-client-scan-btn" id="tdcc-primary-scan-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tuedion_scanner_action' ) ); ?>">
								<span class="dashicons dashicons-update"></span>
								<?php echo esc_html__( 'Scan Website Now', 'tuedion-cookie' ); ?>
							</button>

							<button type="button" class="button button-secondary" id="tdcc-update-cookie-db-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tuedion_scanner_action' ) ); ?>" title="<?php echo esc_attr__( 'Fetch latest open cookie definitions from Open Cookie Database', 'tuedion-cookie' ); ?>">
								<span class="dashicons dashicons-cloud"></span>
								<?php echo esc_html__( 'Update Cookie DB', 'tuedion-cookie' ); ?>
							</button>

							<button type="button" class="button button-secondary tdcc-btn-danger" id="tdcc-reset-scan-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tuedion_scanner_action' ) ); ?>" title="<?php echo esc_attr__( 'Reset all scanned services, discovered cookies, and history', 'tuedion-cookie' ); ?>">
								<span class="dashicons dashicons-trash"></span>
								<?php echo esc_html__( 'Clear Scan Results', 'tuedion-cookie' ); ?>
							</button>

							<?php if ( $detected_count > 0 ) : ?>
								<form method="post" action="" class="tdcc-sync-detected-form">
									<?php wp_nonce_field( 'tuedion_sync_action', 'tuedion_sync_nonce' ); ?>
									<button type="submit" name="tuedion_sync_detected_services" class="button button-secondary" id="tdcc-sync-detected-btn" title="<?php echo esc_attr__( 'Automatically add all detected services to your visitor cookie preferences', 'tuedion-cookie' ); ?>">
										<span class="dashicons dashicons-yes-alt"></span>
										<?php echo esc_html__( 'Sync Detected to Preferences', 'tuedion-cookie' ); ?>
									</button>
								</form>
							<?php endif; ?>
						</div>
					</div>

					<!-- 3 Scan Modes Selector Cards -->
					<div class="tdcc-scan-modes-wrap">
						<div class="tdcc-modes-header">
							<strong><?php echo esc_html__( 'Select Scan Mode:', 'tuedion-cookie' ); ?></strong>
						</div>
						<div class="tdcc-scan-modes-grid" id="tdcc-scan-modes-container">
							<div class="tdcc-mode-card is-active" data-mode="quick">
								<div class="tdcc-mode-radio">
									<input type="radio" name="active_scan_mode" id="tdcc-mode-radio-quick" value="quick" checked>
								</div>
								<div class="tdcc-mode-content">
									<div class="tdcc-mode-title-row">
										<span class="dashicons dashicons-clock tdcc-mode-icon"></span>
										<span class="tdcc-mode-name"><?php echo esc_html__( 'Quick Scan', 'tuedion-cookie' ); ?></span>
										<span class="tdcc-mode-pill"><?php echo esc_html__( 'Fast Sampling', 'tuedion-cookie' ); ?></span>
									</div>
									<p class="tdcc-mode-desc">
										<?php echo esc_html__( 'Audits representative pages and selected custom post types via intelligent WordPress sampling.', 'tuedion-cookie' ); ?>
									</p>
								</div>
							</div>

							<div class="tdcc-mode-card" data-mode="smart">
								<div class="tdcc-mode-radio">
									<input type="radio" name="active_scan_mode" id="tdcc-mode-radio-smart" value="smart">
								</div>
								<div class="tdcc-mode-content">
									<div class="tdcc-mode-title-row">
										<span class="dashicons dashicons-networking tdcc-mode-icon"></span>
										<span class="tdcc-mode-name"><?php echo esc_html__( 'Smart Scan', 'tuedion-cookie' ); ?></span>
										<span class="tdcc-mode-pill tdcc-pill-smart"><?php echo esc_html__( 'Recommended', 'tuedion-cookie' ); ?></span>
									</div>
									<p class="tdcc-mode-desc">
										<?php echo esc_html__( 'Discovers URLs from XML Sitemaps, Navigation Menus, and WooCommerce/WordPress critical pages.', 'tuedion-cookie' ); ?>
									</p>
								</div>
							</div>

							<div class="tdcc-mode-card" data-mode="full">
								<div class="tdcc-mode-radio">
									<input type="radio" name="active_scan_mode" id="tdcc-mode-radio-full" value="full">
								</div>
								<div class="tdcc-mode-content">
									<div class="tdcc-mode-title-row">
										<span class="dashicons dashicons-admin-site-alt3 tdcc-mode-icon"></span>
										<span class="tdcc-mode-name"><?php echo esc_html__( 'Full Website Scan', 'tuedion-cookie' ); ?></span>
										<span class="tdcc-mode-pill tdcc-pill-full"><?php echo esc_html__( 'Browser Runtime', 'tuedion-cookie' ); ?></span>
									</div>
									<p class="tdcc-mode-desc">
										<?php echo esc_html__( 'Deep runtime audit with simulated scroll, delayed tracker detection, and network beacon interception.', 'tuedion-cookie' ); ?>
									</p>
								</div>
							</div>
						</div>
					</div>

					<!-- Dynamic Configuration Drawer per Mode -->
					<div class="tdcc-mode-settings-drawer">
						<!-- Quick Scan Settings Panel -->
						<div class="tdcc-mode-panel is-active" id="tdcc-panel-mode-quick">
							<div class="tdcc-panel-options-row">
								<div class="tdcc-option-group">
									<label for="tdcc-quick-strategy"><strong><?php echo esc_html__( 'Sampling Strategy:', 'tuedion-cookie' ); ?></strong></label>
									<select id="tdcc-quick-strategy" name="quick_strategy" class="tdcc-custom-select">
										<option value="representative" selected><?php echo esc_html__( 'Representative Sample (Default)', 'tuedion-cookie' ); ?></option>
										<option value="recently_modified"><?php echo esc_html__( 'Recently Modified Pages', 'tuedion-cookie' ); ?></option>
										<option value="recently_published"><?php echo esc_html__( 'Recently Published Pages', 'tuedion-cookie' ); ?></option>
										<option value="random"><?php echo esc_html__( 'Random Uniform Sample', 'tuedion-cookie' ); ?></option>
									</select>
								</div>
								<div class="tdcc-option-group">
									<label for="tdcc-quick-sample-size"><strong><?php echo esc_html__( 'Sample Size per Type:', 'tuedion-cookie' ); ?></strong></label>
									<select id="tdcc-quick-sample-size" name="quick_sample_size" class="tdcc-custom-select">
										<option value="1" selected>1 <?php echo esc_html__( 'page per type', 'tuedion-cookie' ); ?></option>
										<option value="2">2 <?php echo esc_html__( 'pages per type', 'tuedion-cookie' ); ?></option>
										<option value="3">3 <?php echo esc_html__( 'pages per type', 'tuedion-cookie' ); ?></option>
										<option value="5">5 <?php echo esc_html__( 'pages per type', 'tuedion-cookie' ); ?></option>
									</select>
								</div>
							</div>

							<div class="tdcc-scanner-scope-bar">
								<div class="tdcc-scope-title">
									<span class="dashicons dashicons-category"></span>
									<strong><?php echo esc_html__( 'Target Post Types:', 'tuedion-cookie' ); ?></strong>
									<span class="tdcc-scope-hint"><?php echo esc_html__( 'Check post types to include in sampling', 'tuedion-cookie' ); ?></span>
								</div>
								<div class="tdcc-scope-chips" id="tdcc-scanner-scope-items">
									<?php
									foreach ( $available_post_types as $pt_key => $pt_info ) :
										$is_home    = ( 'home' === $pt_key );
										$is_checked = $is_home || in_array( $pt_key, $configured_scan_targets, true );
										?>
										<label class="tdcc-scope-chip <?php echo $is_checked ? 'is-checked' : ''; ?> <?php echo $is_home ? 'is-required' : ''; ?>">
											<input type="checkbox" name="scan_scope[]" value="<?php echo esc_attr( $pt_key ); ?>" <?php checked( $is_checked ); ?> <?php disabled( $is_home ); ?>>
											<span class="tdcc-chip-icon dashicons <?php echo esc_attr( $pt_info['icon'] ?? 'dashicons-admin-post' ); ?>"></span>
											<span class="tdcc-chip-label"><?php echo esc_html( $pt_info['label'] ); ?></span>
											<?php if ( ! $is_home && isset( $pt_info['count'] ) ) : ?>
												<?php
												/* translators: %d: Number of published posts */
												$published_count_title = sprintf( __( '%d published', 'tuedion-cookie' ), $pt_info['count'] );
												?>
												<span class="tdcc-chip-count" title="<?php echo esc_attr( $published_count_title ); ?>"><?php echo esc_html( (string) $pt_info['count'] ); ?></span>
											<?php endif; ?>
										</label>
									<?php endforeach; ?>
								</div>
							</div>
						</div>

						<!-- Smart Scan Settings Panel -->
						<div class="tdcc-mode-panel" id="tdcc-panel-mode-smart">
							<div class="tdcc-panel-options-row">
								<div class="tdcc-option-group">
									<strong><?php echo esc_html__( 'URL Discovery Sources:', 'tuedion-cookie' ); ?></strong>
									<div class="tdcc-checkbox-group">
										<label>
											<input type="checkbox" id="tdcc-smart-sitemap" name="smart_sitemap" value="1" checked>
											<?php echo esc_html__( 'XML Sitemaps', 'tuedion-cookie' ); ?>
										</label>
										<label>
											<input type="checkbox" id="tdcc-smart-menus" name="smart_menus" value="1" checked>
											<?php echo esc_html__( 'WordPress Navigation Menus', 'tuedion-cookie' ); ?>
										</label>
										<label>
											<input type="checkbox" id="tdcc-smart-critical" name="smart_critical" value="1" checked>
											<?php echo esc_html__( 'Critical Pages (Shop, Privacy, Front Page)', 'tuedion-cookie' ); ?>
										</label>
									</div>
								</div>
								<div class="tdcc-option-group">
									<label for="tdcc-smart-max-urls"><strong><?php echo esc_html__( 'Max Discovered URLs:', 'tuedion-cookie' ); ?></strong></label>
									<select id="tdcc-smart-max-urls" name="smart_max_urls" class="tdcc-custom-select">
										<option value="15">15 <?php echo esc_html__( 'URLs', 'tuedion-cookie' ); ?></option>
										<option value="30" selected>30 <?php echo esc_html__( 'URLs (Recommended)', 'tuedion-cookie' ); ?></option>
										<option value="50">50 <?php echo esc_html__( 'URLs', 'tuedion-cookie' ); ?></option>
										<option value="100">100 <?php echo esc_html__( 'URLs', 'tuedion-cookie' ); ?></option>
									</select>
								</div>
							</div>

							<div class="tdcc-panel-filters-row">
								<div class="tdcc-filter-col">
									<label for="tdcc-smart-exclude"><strong><?php echo esc_html__( 'Exclude URL Patterns (One per line):', 'tuedion-cookie' ); ?></strong></label>
									<textarea id="tdcc-smart-exclude" name="smart_exclude" rows="2" class="large-text code" placeholder="/private/*&#10;/members/*"></textarea>
								</div>
								<div class="tdcc-filter-col">
									<label for="tdcc-smart-include"><strong><?php echo esc_html__( 'Include Only Patterns (Optional):', 'tuedion-cookie' ); ?></strong></label>
									<textarea id="tdcc-smart-include" name="smart_include" rows="2" class="large-text code" placeholder="/shop/*&#10;/blog/*"></textarea>
								</div>
							</div>
						</div>

						<!-- Full Website Scan Settings Panel -->
						<div class="tdcc-mode-panel" id="tdcc-panel-mode-full">
							<div class="tdcc-panel-options-row">
								<div class="tdcc-option-group">
									<label for="tdcc-full-delay"><strong><?php echo esc_html__( 'Delayed Tracker Wait Time:', 'tuedion-cookie' ); ?></strong></label>
									<select id="tdcc-full-delay" name="full_delay" class="tdcc-custom-select">
										<option value="1500">1.5 <?php echo esc_html__( 'seconds', 'tuedion-cookie' ); ?></option>
										<option value="2500" selected>2.5 <?php echo esc_html__( 'seconds (GTM & Meta Beacons)', 'tuedion-cookie' ); ?></option>
										<option value="4000">4.0 <?php echo esc_html__( 'seconds (Heavy scripts)', 'tuedion-cookie' ); ?></option>
									</select>
								</div>
								<div class="tdcc-option-group">
									<strong><?php echo esc_html__( 'Runtime Interactions:', 'tuedion-cookie' ); ?></strong>
									<div class="tdcc-checkbox-group">
										<label>
											<input type="checkbox" id="tdcc-full-scroll" name="full_scroll" value="1" checked>
											<?php echo esc_html__( 'Simulate Smooth Scroll to trigger lazy-loaded iframes and scripts', 'tuedion-cookie' ); ?>
										</label>
									</div>
								</div>
							</div>
						</div>
					</div>

					<!-- Live Scanner Multi-Step Progress Bar -->
					<div class="tdcc-scanner-progress" id="tdcc-scanner-progress" aria-hidden="true">
						<div class="tdcc-progress-header">
							<div class="tdcc-progress-status">
								<span class="dashicons dashicons-update tdcc-spin"></span>
								<span class="tdcc-progress-label" id="tdcc-progress-label"><?php echo esc_html__( 'Initializing scan audit...', 'tuedion-cookie' ); ?></span>
							</div>
							<div class="tdcc-progress-percent" id="tdcc-progress-percent">0%</div>
						</div>
						<div class="tdcc-progress-track">
							<div class="tdcc-progress-bar" id="tdcc-progress-bar"></div>
						</div>
						<div class="tdcc-progress-meta">
							<span class="tdcc-progress-step" id="tdcc-progress-step"><?php echo esc_html__( 'Planning crawl targets...', 'tuedion-cookie' ); ?></span>
							<span class="tdcc-progress-url" id="tdcc-progress-url"></span>
						</div>
					</div>

					<!-- Metrics -->
					<div class="tdcc-scanner-metrics">
						<div class="tdcc-scanner-stat">
							<div class="tdcc-scanner-stat-num is-active" id="tdcc-metric-services">
								<?php echo esc_html( (string) $detected_count ); ?>
							</div>
							<div class="tdcc-scanner-stat-label">
								<?php echo esc_html__( 'Active Services on Site', 'tuedion-cookie' ); ?>
							</div>
						</div>

						<div class="tdcc-scanner-stat">
							<div class="tdcc-scanner-stat-num is-discovered" id="tdcc-metric-cookies">
								<?php echo esc_html( (string) count( $detected_cookies ) ); ?>
							</div>
							<div class="tdcc-scanner-stat-label">
								<?php echo esc_html__( 'Discovered Cookies', 'tuedion-cookie' ); ?>
							</div>
						</div>

						<div class="tdcc-scanner-stat">
							<div class="tdcc-scanner-stat-num <?php echo $unknown_count > 0 ? 'is-warning' : 'is-neutral'; ?>" id="tdcc-metric-unknowns">
								<?php echo esc_html( (string) $unknown_count ); ?>
							</div>
							<div class="tdcc-scanner-stat-label">
								<?php echo esc_html__( 'Unknown Resources', 'tuedion-cookie' ); ?>
							</div>
						</div>

						<div class="tdcc-scanner-stat">
							<div class="tdcc-scanner-stat-num is-catalogue">
								<?php echo esc_html( (string) count( $all_recipes ) ); ?>
							</div>
							<div class="tdcc-scanner-stat-label">
								<?php echo esc_html__( 'Global Recipes Catalogue', 'tuedion-cookie' ); ?>
							</div>
						</div>
					</div>
				</div>

				<!-- 5 Consolidated Navigation Tabs -->
				<div class="tdcc-catalogue-nav">
					<div class="tdcc-nav-pills">
						<button type="button" class="tdcc-nav-pill is-active" data-target="pane-detected">
							<span class="dashicons dashicons-yes"></span>
							<?php echo esc_html__( 'Detected Services', 'tuedion-cookie' ); ?>
							<span class="count"><?php echo esc_html( (string) $detected_count ); ?></span>
						</button>

						<button type="button" class="tdcc-nav-pill" data-target="pane-cookies">
							<span class="dashicons dashicons-database"></span>
							<?php echo esc_html__( 'Discovered Cookies', 'tuedion-cookie' ); ?>
							<span class="count"><?php echo esc_html( (string) count( $detected_cookies ) ); ?></span>
						</button>

						<button type="button" class="tdcc-nav-pill <?php echo $unknown_count > 0 ? 'has-badge-alert' : ''; ?>" data-target="pane-unknowns">
							<span class="dashicons dashicons-flag"></span>
							<?php echo esc_html__( 'Unknown Resources', 'tuedion-cookie' ); ?>
							<span class="count"><?php echo esc_html( (string) $unknown_count ); ?></span>
						</button>

						<button type="button" class="tdcc-nav-pill" data-target="pane-history">
							<span class="dashicons dashicons-backup"></span>
							<?php echo esc_html__( 'Scan History & Diffs', 'tuedion-cookie' ); ?>
							<span class="count"><?php echo esc_html( (string) count( $scan_history ) ); ?></span>
						</button>

						<button type="button" class="tdcc-nav-pill" data-target="pane-catalogue">
							<span class="dashicons dashicons-category"></span>
							<?php echo esc_html__( 'All Supported Presets', 'tuedion-cookie' ); ?>
							<span class="count"><?php echo esc_html( (string) count( $all_recipes ) ); ?></span>
						</button>
					</div>

					<div class="tdcc-search-wrap">
						<input type="search" id="tdcc-preset-search" placeholder="<?php echo esc_attr__( 'Search services, cookies, domains...', 'tuedion-cookie' ); ?>" class="regular-text tdcc-search-input">
					</div>
				</div>

				<!-- Pane 1: Detected Services on This Site -->
				<div id="pane-detected" class="tdcc-catalogue-pane is-active">
					<?php if ( empty( $detected_services ) ) : ?>
						<div class="tdcc-scanner-empty">
							<span class="dashicons dashicons-search"></span>
							<h4><?php echo esc_html__( 'No Active Services Detected Yet', 'tuedion-cookie' ); ?></h4>
							<p><?php echo esc_html__( 'Run a real-time crawl to scan your pages, enqueued scripts, and embedded iframes (e.g. YouTube, Vimeo, Google Maps, GA4).', 'tuedion-cookie' ); ?></p>
							<button type="button" class="button button-primary tdcc-client-scan-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tuedion_scanner_action' ) ); ?>">
								<?php echo esc_html__( 'Run First Website Scan', 'tuedion-cookie' ); ?>
							</button>
						</div>
					<?php else : ?>
						<table class="widefat striped tdcc-searchable-table" role="presentation">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html__( 'Active Service', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Category', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Detection Origin / Evidence', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Cookie Patterns', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Preferences Status', 'tuedion-cookie' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ( $detected_services as $ds_id => $ds ) :
									$is_configured = in_array( $ds_id, $configured_service_ids, true );
									?>
									<tr data-preset-row="<?php echo esc_attr( $ds_id ); ?>">
										<td>
											<strong><?php echo esc_html( $ds['name'] ?? $ds_id ); ?></strong>
											<br><code class="tdcc-code-id"><?php echo esc_html( $ds_id ); ?></code>
											<span class="tdcc-badge tdcc-badge-type">
												<?php echo esc_html( strtoupper( $ds['type'] ?? 'SCRIPT' ) ); ?>
											</span>
											<?php if ( ! empty( $ds['confidence_label'] ) ) : ?>
												<?php
												/* translators: %d: Confidence score percentage */
												$confidence_title = sprintf( __( 'Confidence score: %d%%', 'tuedion-cookie' ), $ds['confidence_score'] ?? 100 );
												?>
												<span class="tdcc-confidence-badge <?php echo esc_attr( $ds['badge_class'] ?? 'tdcc-badge-confirmed' ); ?>" title="<?php echo esc_attr( $confidence_title ); ?>">
													<?php echo esc_html( $ds['confidence_label'] ); ?> (<?php echo esc_html( (string) ( $ds['confidence_score'] ?? 100 ) ); ?>%)
												</span>
											<?php endif; ?>
										</td>
										<td>
											<code><?php echo esc_html( $ds['category'] ?? 'marketing' ); ?></code>
										</td>
										<td class="tdcc-source-cell">
											<?php if ( ! empty( $ds['evidence'] ) && is_array( $ds['evidence'] ) ) : ?>
												<?php foreach ( $ds['evidence'] as $ev ) : ?>
													<div class="tdcc-source-line tdcc-evidence-line">
														<span class="dashicons dashicons-yes-alt"></span>
														<strong><?php echo esc_html( ucfirst( str_replace( '_', ' ', (string) ( $ev['type'] ?? 'signal' ) ) ) ); ?>:</strong>
														<span><?php echo esc_html( (string) ( $ev['value'] ?? '' ) ); ?></span>
													</div>
												<?php endforeach; ?>
											<?php else : ?>
												<?php
												$sources = (array) ( $ds['sources'] ?? array( $ds['source'] ?? '' ) );
												foreach ( $sources as $src_line ) :
													?>
													<div class="tdcc-source-line">
														<span class="dashicons dashicons-yes"></span>
														<span><?php echo esc_html( (string) $src_line ); ?></span>
													</div>
												<?php endforeach; ?>
											<?php endif; ?>
										</td>
										<td>
											<?php
											$auto_clear = (array) ( $ds['auto_clear'] ?? array() );
											if ( empty( $auto_clear ) ) :
												?>
												<em><?php echo esc_html__( 'Third-party session', 'tuedion-cookie' ); ?></em>
											<?php else : ?>
												<code><?php echo esc_html( implode( ', ', $auto_clear ) ); ?></code>
											<?php endif; ?>
										</td>
										<td class="tdcc-action-cell" data-preset-cell="<?php echo esc_attr( $ds_id ); ?>">
											<?php if ( $is_configured ) : ?>
												<span class="tdcc-badge tdcc-badge-enabled tdcc-status-in-prefs">
													<span class="dashicons dashicons-yes"></span>
													<?php echo esc_html__( 'Configured in Preferences', 'tuedion-cookie' ); ?>
												</span>
											<?php else : ?>
												<form method="post" action="" class="tdcc-add-preset-form" data-preset="<?php echo esc_attr( $ds_id ); ?>">
													<?php wp_nonce_field( 'tuedion_add_preset_action', 'tuedion_add_preset_nonce' ); ?>
													<input type="hidden" name="preset_key" value="<?php echo esc_attr( $ds_id ); ?>">
													<button type="submit" name="tuedion_add_preset_service" class="button button-small button-secondary tdcc-add-preset-btn" data-preset="<?php echo esc_attr( $ds_id ); ?>" data-context="detected">
														<?php echo esc_html__( '+ Add to Preferences', 'tuedion-cookie' ); ?>
													</button>
												</form>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<!-- Pane 2: Discovered Cookies Inventory Table -->
				<div id="pane-cookies" class="tdcc-catalogue-pane">
					<?php if ( empty( $detected_cookies ) ) : ?>
						<p class="tdcc-empty-notice">
							<?php echo esc_html__( 'No cookies mapped yet. Run a site scan to discover active cookies.', 'tuedion-cookie' ); ?>
						</p>
					<?php else : ?>
						<div class="tdcc-pane-actions-bar">
							<span class="tdcc-pane-count-info">
								<?php
								/* translators: %d: Discovered cookie count */
								echo esc_html( sprintf( __( 'Found %d cookies across scanned pages.', 'tuedion-cookie' ), count( $detected_cookies ) ) );
								?>
							</span>
							<button type="button" class="button button-secondary button-small tdcc-btn-danger tdcc-trigger-reset-scan" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tuedion_scanner_action' ) ); ?>" title="<?php echo esc_attr__( 'Clear all discovered cookie records', 'tuedion-cookie' ); ?>">
								<span class="dashicons dashicons-trash"></span>
								<?php echo esc_html__( 'Clear All Discovered Cookies', 'tuedion-cookie' ); ?>
							</button>
						</div>
						<table class="widefat striped tdcc-searchable-table" role="presentation">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html__( 'Cookie Identifier', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Provider / Service', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Category', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Domain', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Duration', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Description / Purpose', 'tuedion-cookie' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $detected_cookies as $c ) : ?>
									<tr>
										<td>
											<strong class="tdcc-cookie-name"><?php echo esc_html( $c['name'] ); ?></strong>
											<?php if ( ! empty( $c['source'] ) && 'database' === $c['source'] ) : ?>
												<span class="tdcc-badge-db" title="<?php echo esc_attr__( 'Verified via Open Cookie Database', 'tuedion-cookie' ); ?>">
													<?php echo esc_html__( 'Open Cookie DB', 'tuedion-cookie' ); ?>
												</span>
											<?php endif; ?>
										</td>
										<td><?php echo esc_html( $c['service'] ); ?></td>
										<td><code><?php echo esc_html( Cookie_Rules::get_category( (string) $c['name'], (string) $c['category'] ) ); ?></code></td>
										<td><code><?php echo esc_html( $c['domain'] ); ?></code></td>
										<td><?php echo esc_html( $c['duration'] ); ?></td>
										<td class="tdcc-desc-cell">
											<?php echo esc_html( $c['description'] ); ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<!-- Pane 3: Unknown Resources Management -->
				<div id="pane-unknowns" class="tdcc-catalogue-pane">
					<?php if ( empty( $unknown_resources ) ) : ?>
						<div class="tdcc-scanner-empty">
							<span class="dashicons dashicons-shield-alt"></span>
							<h4><?php echo esc_html__( 'No Unknown Resources Detected', 'tuedion-cookie' ); ?></h4>
							<p><?php echo esc_html__( 'All external scripts, iframes, pixels, and cookies found on this site match recognized entries in the Service Registry and Open Cookie Database.', 'tuedion-cookie' ); ?></p>
						</div>
					<?php else : ?>
						<div class="tdcc-pane-top-actions">
							<p class="tdcc-pane-intro">
								<?php echo esc_html__( 'The following resources were detected during scans but do not match known global service recipes. You can convert them into custom services or mark them as ignored.', 'tuedion-cookie' ); ?>
							</p>
							<button type="button" class="button button-small button-link-delete" id="tdcc-clear-unknowns-btn" data-nonce="<?php echo esc_attr( wp_create_nonce( 'tuedion_scanner_action' ) ); ?>">
								<?php echo esc_html__( 'Clear All Unknown Resources', 'tuedion-cookie' ); ?>
							</button>
						</div>
						<table class="widefat striped tdcc-searchable-table" role="presentation">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html__( 'Type', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Resource Identifier / Domain', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'First Found On', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Status', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Actions', 'tuedion-cookie' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ( $unknown_resources as $u ) :
									$u_id     = (string) $u['id'];
									$u_status = (string) ( $u['status'] ?? 'pending' );
									$u_type   = (string) ( $u['type'] ?? 'script' );
									?>
									<tr data-unknown-row="<?php echo esc_attr( $u_id ); ?>">
										<td>
											<span class="tdcc-badge tdcc-badge-type tdcc-badge-<?php echo esc_attr( $u_type ); ?>">
												<?php echo esc_html( strtoupper( $u_type ) ); ?>
											</span>
										</td>
										<td>
											<strong><?php echo esc_html( $u['domain'] ?? '' ); ?></strong>
											<br><code class="tdcc-code-url"><?php echo esc_html( $u['identifier'] ?? '' ); ?></code>
										</td>
										<td>
											<?php
											if ( ! empty( $u['first_found_url'] ) ) :
												$first_found_path = wp_parse_url( $u['first_found_url'], PHP_URL_PATH );
												?>
												<a href="<?php echo esc_url( $u['first_found_url'] ); ?>" target="_blank" rel="noopener noreferrer" class="tdcc-url-link">
													<?php echo esc_html( $first_found_path ? $first_found_path : '/' ); ?>
													<span class="dashicons dashicons-external"></span>
												</a>
											<?php else : ?>
												&mdash;
											<?php endif; ?>
										</td>
										<td>
											<?php if ( 'ignored' === $u_status ) : ?>
												<span class="tdcc-badge tdcc-badge-not-detected"><?php echo esc_html__( 'Ignored', 'tuedion-cookie' ); ?></span>
											<?php elseif ( 'classified' === $u_status ) : ?>
												<span class="tdcc-badge tdcc-badge-enabled"><?php echo esc_html__( 'Classified', 'tuedion-cookie' ); ?></span>
											<?php else : ?>
												<span class="tdcc-badge tdcc-badge-type"><?php echo esc_html__( 'Pending Review', 'tuedion-cookie' ); ?></span>
											<?php endif; ?>
										</td>
										<td class="tdcc-action-cell">
											<div class="tdcc-action-btn-group">
												<button type="button" class="button button-small button-secondary tdcc-categorize-unknown-btn" data-id="<?php echo esc_attr( $u_id ); ?>" data-domain="<?php echo esc_attr( $u['domain'] ?? '' ); ?>">
													<?php echo esc_html__( '+ Add Service', 'tuedion-cookie' ); ?>
												</button>
												<?php if ( 'ignored' === $u_status ) : ?>
													<button type="button" class="button button-small button-link tdcc-unignore-unknown-btn" data-id="<?php echo esc_attr( $u_id ); ?>">
														<?php echo esc_html__( 'Restore', 'tuedion-cookie' ); ?>
													</button>
												<?php else : ?>
													<button type="button" class="button button-small button-link tdcc-ignore-unknown-btn" data-id="<?php echo esc_attr( $u_id ); ?>">
														<?php echo esc_html__( 'Ignore', 'tuedion-cookie' ); ?>
													</button>
												<?php endif; ?>
												<button type="button" class="button button-small button-link-delete tdcc-delete-unknown-btn" data-id="<?php echo esc_attr( $u_id ); ?>" title="<?php echo esc_attr__( 'Delete Record', 'tuedion-cookie' ); ?>">
													<span class="dashicons dashicons-trash"></span>
												</button>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<!-- Pane 4: Scan History & Diffs -->
				<div id="pane-history" class="tdcc-catalogue-pane">
					<?php if ( empty( $scan_history ) ) : ?>
						<div class="tdcc-scanner-empty">
							<span class="dashicons dashicons-backup"></span>
							<h4><?php echo esc_html__( 'No Scan History Recorded Yet', 'tuedion-cookie' ); ?></h4>
							<p><?php echo esc_html__( 'Run your first website scan to begin logging execution duration, drift summaries, and discovered trackers.', 'tuedion-cookie' ); ?></p>
						</div>
					<?php else : ?>
						<table class="widefat striped tdcc-searchable-table" role="presentation">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html__( 'Scan Run ID & Mode', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Timestamp', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Duration', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Pages Crawled', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Findings (Services / Cookies / Unknowns)', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Diff & Drift Summary', 'tuedion-cookie' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $scan_history as $h ) : ?>
									<tr>
										<td>
											<code class="tdcc-code-id"><?php echo esc_html( (string) ( $h['id'] ?? 'scan_run' ) ); ?></code>
											<span class="tdcc-badge tdcc-badge-mode-<?php echo esc_attr( (string) ( $h['mode'] ?? 'quick' ) ); ?>">
												<?php echo esc_html( strtoupper( (string) ( $h['mode'] ?? 'quick' ) ) ); ?>
											</span>
										</td>
										<td>
											<strong><?php echo esc_html( (string) ( $h['completed_at'] ?? $h['started_at'] ?? '' ) ); ?></strong>
										</td>
										<td>
											<?php echo esc_html( (string) ( $h['duration_seconds'] ?? 0 ) ); ?>s
										</td>
										<td>
											<?php echo esc_html( (string) ( $h['urls_scanned'] ?? 1 ) ); ?> <?php echo esc_html__( 'pages', 'tuedion-cookie' ); ?>
										</td>
										<td>
											<span class="tdcc-stat-chip is-active" title="<?php echo esc_attr__( 'Active Services', 'tuedion-cookie' ); ?>">
												<?php echo esc_html( (string) ( $h['services_count'] ?? 0 ) ); ?> <?php echo esc_html__( 'Services', 'tuedion-cookie' ); ?>
											</span>
											<span class="tdcc-stat-chip is-discovered" title="<?php echo esc_attr__( 'Discovered Cookies', 'tuedion-cookie' ); ?>">
												<?php echo esc_html( (string) ( $h['cookies_count'] ?? 0 ) ); ?> <?php echo esc_html__( 'Cookies', 'tuedion-cookie' ); ?>
											</span>
											<span class="tdcc-stat-chip is-neutral" title="<?php echo esc_attr__( 'Unknown Resources', 'tuedion-cookie' ); ?>">
												<?php echo esc_html( (string) ( $h['unknown_count'] ?? 0 ) ); ?> <?php echo esc_html__( 'Unknowns', 'tuedion-cookie' ); ?>
											</span>
										</td>
										<td>
											<?php if ( ! empty( $h['diff_summary'] ) ) : ?>
												<span class="tdcc-diff-summary <?php echo ! empty( $h['has_changes'] ) ? 'has-changes' : 'no-changes'; ?>">
													<?php echo esc_html( (string) $h['diff_summary'] ); ?>
												</span>
											<?php else : ?>
												<span class="tdcc-diff-summary no-changes"><?php echo esc_html__( 'Baseline scan', 'tuedion-cookie' ); ?></span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<!-- Pane 5: All Supported Presets (22) -->
				<div id="pane-catalogue" class="tdcc-catalogue-pane">
					<table class="widefat striped tdcc-searchable-table" role="presentation">
						<thead>
							<tr>
								<th scope="col"><?php echo esc_html__( 'Service / Preset', 'tuedion-cookie' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Site Status', 'tuedion-cookie' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Type', 'tuedion-cookie' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Default Category', 'tuedion-cookie' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Auto-Cleared Cookie Patterns', 'tuedion-cookie' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Description', 'tuedion-cookie' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Action', 'tuedion-cookie' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php
							foreach ( $all_recipes as $rec_key => $rec ) :
								$is_detected_on_site = isset( $detected_services[ $rec_key ] );
								$is_configured       = in_array( $rec_key, $configured_service_ids, true );
								?>
								<tr data-preset-row="<?php echo esc_attr( $rec_key ); ?>">
									<td>
										<strong><?php echo esc_html( $rec['name'] ?? $rec_key ); ?></strong>
										<br><code class="tdcc-code-id"><?php echo esc_html( $rec_key ); ?></code>
									</td>
									<td>
										<?php if ( $is_detected_on_site ) : ?>
											<span class="tdcc-badge tdcc-badge-enabled">
												<?php echo esc_html__( 'Active on Site', 'tuedion-cookie' ); ?>
											</span>
										<?php else : ?>
											<span class="tdcc-badge tdcc-badge-not-detected">
												<?php echo esc_html__( 'Not Detected', 'tuedion-cookie' ); ?>
											</span>
										<?php endif; ?>
									</td>
									<td>
										<span class="tdcc-badge tdcc-badge-type">
											<?php echo esc_html( $rec['type'] ?? 'script' ); ?>
										</span>
									</td>
									<td>
										<code><?php echo esc_html( $rec['category'] ?? 'marketing' ); ?></code>
									</td>
									<td>
										<?php
										$auto_clear = (array) ( $rec['auto_clear'] ?? array() );
										if ( empty( $auto_clear ) ) :
											?>
											<em><?php echo esc_html__( 'None / Third-party', 'tuedion-cookie' ); ?></em>
										<?php else : ?>
											<code><?php echo esc_html( implode( ', ', $auto_clear ) ); ?></code>
										<?php endif; ?>
									</td>
									<td class="tdcc-desc-cell">
										<?php echo esc_html( $rec['description'] ?? '' ); ?>
									</td>
									<td class="tdcc-action-cell" data-preset-cell="<?php echo esc_attr( $rec_key ); ?>">
										<?php if ( $is_configured ) : ?>
											<span class="tdcc-badge-in-prefs tdcc-status-in-prefs">
												<span class="dashicons dashicons-yes"></span>
												<?php echo esc_html__( 'In Preferences', 'tuedion-cookie' ); ?>
											</span>
										<?php else : ?>
											<form method="post" action="" class="tdcc-add-preset-form" data-preset="<?php echo esc_attr( $rec_key ); ?>">
												<?php wp_nonce_field( 'tuedion_add_preset_action', 'tuedion_add_preset_nonce' ); ?>
												<input type="hidden" name="preset_key" value="<?php echo esc_attr( $rec_key ); ?>">
												<button type="submit" name="tuedion_add_preset_service" class="button button-small button-secondary tdcc-add-preset-btn" data-preset="<?php echo esc_attr( $rec_key ); ?>" data-context="catalogue">
													<?php echo esc_html__( '+ Add Service', 'tuedion-cookie' ); ?>
												</button>
											</form>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</div>
		</div>
		<?php
	}
}

