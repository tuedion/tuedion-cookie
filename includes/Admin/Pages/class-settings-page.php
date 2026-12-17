<?php
/**
 * Settings_Page class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Admin\Pages;

use Tuedion\CookieConsent\I18n\Language_Packs;
use Tuedion\CookieConsent\I18n\Translation_Manager;
use Tuedion\CookieConsent\Integrations\Google\Gcm_Mapping;
use Tuedion\CookieConsent\Integrations\Google\Site_Kit_Detector;
use Tuedion\CookieConsent\Logs\Client_Ip;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Defaults;
use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the Settings admin page and the translation export.
 */
final class Settings_Page {

	/**
	 * Handle admin-post translation export request before HTML output begins.
	 */
	public static function handle_export_post(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'tuedion-cookie' ) );
		}

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_key( wp_unslash( $_GET['_wpnonce'] ) ) : ( isset( $_POST['_wpnonce'] ) ? sanitize_key( wp_unslash( $_POST['_wpnonce'] ) ) : '' );
		if ( ! wp_verify_nonce( (string) $nonce, 'tdcc_export_translations_nonce' ) ) {
			wp_die( esc_html__( 'Security check failed or link expired. Please refresh the page and try again.', 'tuedion-cookie' ), 403 );
		}

		self::export_translations();
	}

	/**
	 * Export custom translations as downloadable JSON.
	 */
	public static function export_translations(): void {
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		$filename = 'tuedion-cookie-translations-' . gmdate( 'Y-m-d' ) . '.json';

		header( 'Content-Description: File Transfer' );
		header( 'Content-Type: application/octet-stream' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Transfer-Encoding: binary' );
		header( 'Expires: 0' );
		header( 'Cache-Control: must-revalidate, post-check=0, pre-check=0, no-cache' );
		header( 'Pragma: public' );

		echo wp_json_encode( Translation_Manager::get_export_data(), JSON_PRETTY_PRINT );
		exit;
	}

	/**
	 * Save the submitted settings form.
	 *
	 * @return array{string, string} Notice for the administrator and its type.
	 */
	private static function handle_save(): array {
		check_admin_referer( 'tuedion_cookie_save_settings', 'tuedion_cookie_nonce' );
		if ( ! Repository::lock_settings() ) {
			return array( Repository::get_lock_message(), 'error' );
		}
		$settings = Repository::get_settings();

		$new_status = sanitize_text_field( wp_unslash( (string) ( $_POST['status'] ?? '' ) ) );
		if ( in_array( $new_status, Schema::ALLOWED_STATUSES, true ) ) {
			$settings['status'] = $new_status;
		}

		// Advanced options save.
		$settings['advanced']['script_blocking']    = ! empty( $_POST['script_blocking'] );
		$settings['advanced']['iframe_blocking']    = ! empty( $_POST['iframe_blocking'] );
		$settings['advanced']['reload_on_revoke']   = ! empty( $_POST['reload_on_revoke'] );
		$settings['advanced']['video_thumbnails']   = ! empty( $_POST['video_thumbnails'] );
		$settings['advanced']['clean_on_uninstall'] = ! empty( $_POST['clean_on_uninstall'] );
		$settings['advanced']['debug_mode']         = ! empty( $_POST['debug_mode'] );

		// Legal URLs & Titles save.
		$settings['legal']['privacy_title'] = sanitize_text_field( wp_unslash( $_POST['legal_privacy_title'] ?? '' ) );
		$settings['legal']['terms_title']   = sanitize_text_field( wp_unslash( $_POST['legal_terms_title'] ?? '' ) );
		$settings['legal']['privacy_url']   = esc_url_raw( wp_unslash( $_POST['legal_privacy_url'] ?? '' ) );
		$settings['legal']['terms_url']     = esc_url_raw( wp_unslash( $_POST['legal_terms_url'] ?? '' ) );

		$submitted_privacy_titles = array();
		if ( isset( $_POST['legal_privacy_titles'] ) && is_array( $_POST['legal_privacy_titles'] ) ) {
			$clean_privacy_titles = (array) map_deep( wp_unslash( $_POST['legal_privacy_titles'] ), 'sanitize_text_field' );
			foreach ( $clean_privacy_titles as $l => $t ) {
				$clean = trim( (string) $t );
				if ( '' !== $clean ) {
					$submitted_privacy_titles[ sanitize_key( (string) $l ) ] = $clean;
				}
			}
		}
		$settings['legal']['privacy_titles'] = $submitted_privacy_titles;

		$submitted_privacy_urls = array();
		if ( isset( $_POST['legal_privacy_urls'] ) && is_array( $_POST['legal_privacy_urls'] ) ) {
			$clean_privacy_urls = (array) map_deep( wp_unslash( $_POST['legal_privacy_urls'] ), 'esc_url_raw' );
			foreach ( $clean_privacy_urls as $l => $u ) {
				$clean = trim( (string) $u );
				if ( '' !== $clean ) {
					$submitted_privacy_urls[ sanitize_key( (string) $l ) ] = $clean;
				}
			}
		}
		$settings['legal']['privacy_urls'] = $submitted_privacy_urls;

		$submitted_terms_titles = array();
		if ( isset( $_POST['legal_terms_titles'] ) && is_array( $_POST['legal_terms_titles'] ) ) {
			$clean_terms_titles = (array) map_deep( wp_unslash( $_POST['legal_terms_titles'] ), 'sanitize_text_field' );
			foreach ( $clean_terms_titles as $l => $t ) {
				$clean = trim( (string) $t );
				if ( '' !== $clean ) {
					$submitted_terms_titles[ sanitize_key( (string) $l ) ] = $clean;
				}
			}
		}
		$settings['legal']['terms_titles'] = $submitted_terms_titles;

		$submitted_terms_urls = array();
		if ( isset( $_POST['legal_terms_urls'] ) && is_array( $_POST['legal_terms_urls'] ) ) {
			$clean_terms_urls = (array) map_deep( wp_unslash( $_POST['legal_terms_urls'] ), 'esc_url_raw' );
			foreach ( $clean_terms_urls as $l => $u ) {
				$clean = trim( (string) $u );
				if ( '' !== $clean ) {
					$submitted_terms_urls[ sanitize_key( (string) $l ) ] = $clean;
				}
			}
		}
		$settings['legal']['terms_urls'] = $submitted_terms_urls;

		// Google Consent Mode v2 save.
		$settings['gcm']['enabled']            = ! empty( $_POST['gcm_enabled'] );
		$settings['gcm']['wait_for_update']    = isset( $_POST['gcm_wait_for_update'] ) ? max( 100, min( 5000, absint( wp_unslash( $_POST['gcm_wait_for_update'] ) ) ) ) : 500;
		$settings['gcm']['ads_data_redaction'] = ! empty( $_POST['gcm_ads_data_redaction'] );
		$settings['gcm']['url_passthrough']    = ! empty( $_POST['gcm_url_passthrough'] );
		$settings['gcm']['block_gtm']          = ! empty( $_POST['gcm_block_gtm'] );

		if ( isset( $_POST['gcm_mapping'] ) && is_array( $_POST['gcm_mapping'] ) ) {
			$submitted_mapping = array();
			$clean_mapping     = (array) map_deep( wp_unslash( $_POST['gcm_mapping'] ), 'sanitize_key' );
			foreach ( $clean_mapping as $sig => $cat ) {
				$submitted_mapping[ sanitize_key( (string) $sig ) ] = sanitize_key( (string) $cat );
			}
			$settings['gcm']['mapping'] = $submitted_mapping;
		}

		if ( isset( $_POST['gcm_ad_services'] ) ) {
			$raw_ad_services                = explode( ',', sanitize_text_field( wp_unslash( (string) $_POST['gcm_ad_services'] ) ) );
			$settings['gcm']['ad_services'] = Gcm_Mapping::sanitize_service_ids( array_map( 'trim', $raw_ad_services ) );
		}

		if ( isset( $_POST['gcm_analytics_services'] ) ) {
			$raw_analytics_services                = explode( ',', sanitize_text_field( wp_unslash( (string) $_POST['gcm_analytics_services'] ) ) );
			$settings['gcm']['analytics_services'] = Gcm_Mapping::sanitize_service_ids( array_map( 'trim', $raw_analytics_services ) );
		}

		// Consent Logging save.
		$settings['logging']['enabled']        = ! empty( $_POST['logging_enabled'] );
		$settings['logging']['retention_days'] = isset( $_POST['logging_retention_days'] ) ? max( 7, min( 730, absint( wp_unslash( $_POST['logging_retention_days'] ) ) ) ) : 90;

		$client_ip_header                        = sanitize_key( wp_unslash( (string) ( $_POST['logging_client_ip_header'] ?? '' ) ) );
		$settings['logging']['client_ip_header'] = isset( Client_Ip::HEADERS[ $client_ip_header ] ) ? $client_ip_header : '';
		$raw_proxies                             = sanitize_textarea_field( wp_unslash( (string) ( $_POST['logging_trusted_proxies'] ?? '' ) ) );
		$settings['logging']['trusted_proxies']  = Client_Ip::sanitize_proxies( (array) preg_split( '/[\s,;]+/', $raw_proxies, -1, PREG_SPLIT_NO_EMPTY ) );

		// Scheduled Scanner save.
		$settings['scanner']['cron_enabled'] = ! empty( $_POST['scanner_cron_enabled'] );
		$scanner_schedule                    = sanitize_key( wp_unslash( (string) ( $_POST['scanner_schedule'] ?? 'weekly' ) ) );
		if ( in_array( $scanner_schedule, array( 'daily', 'weekly', 'monthly' ), true ) ) {
			$settings['scanner']['schedule'] = $scanner_schedule;
		}
		$settings['scanner']['alert_email'] = sanitize_email( wp_unslash( (string) ( $_POST['scanner_alert_email'] ?? '' ) ) );

		$submitted_scan_targets = isset( $_POST['scanner_scan_targets'] ) && is_array( $_POST['scanner_scan_targets'] )
			? array_map( 'sanitize_key', (array) wp_unslash( $_POST['scanner_scan_targets'] ) )
			: array( 'home', 'page', 'post' );
		if ( ! in_array( 'home', $submitted_scan_targets, true ) ) {
			array_unshift( $submitted_scan_targets, 'home' );
		}
		$settings['scanner']['scan_targets'] = array_values( array_unique( $submitted_scan_targets ) );

		$errors = Repository::save_settings( $settings );
		return $errors
			? array( implode( ' ', $errors ), 'error' )
			: array( esc_html__( 'Settings updated successfully.', 'tuedion-cookie' ), 'success' );
	}

	/**
	 * Render the Settings admin page and handle its form submissions.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'tuedion-cookie' ) );
		}

		$notice      = null;
		$notice_type = 'success';

		// Handle JSON Import.
		if ( isset( $_POST['tuedion_cookie_import_translations'] ) && check_admin_referer( 'tuedion_cookie_import_nonce', 'tuedion_cookie_nonce' ) ) {
			// The text is JSON: sanitize_import() decodes it and sanitizes every translation.
			$translations = filter_var(
				isset( $_POST['translation_json'] ) && is_string( $_POST['translation_json'] ) ? wp_unslash( $_POST['translation_json'] ) : '',
				FILTER_CALLBACK,
				array( 'options' => array( Translation_Manager::class, 'sanitize_import' ) )
			);
			if ( is_wp_error( $translations ) ) {
				$notice      = $translations->get_error_message();
				$notice_type = 'error';
			} else {
				$import_result = Translation_Manager::save_import( $translations );
				$notice        = $import_result['message'];
				$notice_type   = $import_result['success'] ? 'success' : 'error';
			}
		}

		// Handle Reset Custom Translations to Defaults.
		if ( isset( $_POST['tuedion_cookie_reset_translations'] ) && check_admin_referer( 'tuedion_cookie_import_nonce', 'tuedion_cookie_nonce' ) ) {
			delete_option( Translation_Manager::CUSTOM_TRANSLATIONS_OPTION );
			Compiler::clear_cache();
			\Tuedion\CookieConsent\Integrations\Cache_Compatibility::purge_all_caches();
			$notice      = esc_html__( 'Custom translation overrides removed. Built-in language packs restored.', 'tuedion-cookie' );
			$notice_type = 'success';
		}

		// Handle Settings Save.
		if ( isset( $_POST['tuedion_cookie_save'] ) ) {
			[ $notice, $notice_type ] = self::handle_save();
		}

		$settings = Repository::get_settings();
		$status   = $settings['status'] ?? Schema::STATUS_DRAFT;

		$advanced           = $settings['advanced'] ?? Defaults::get()['advanced'];
		$script_blocking    = ! empty( $advanced['script_blocking'] );
		$iframe_blocking    = ! empty( $advanced['iframe_blocking'] );
		$reload_on_revoke   = ! empty( $advanced['reload_on_revoke'] );
		$video_thumbnails   = ! empty( $advanced['video_thumbnails'] );
		$clean_on_uninstall = ! empty( $advanced['clean_on_uninstall'] );
		$debug_mode         = ! empty( $advanced['debug_mode'] );

		$legal               = $settings['legal'] ?? Defaults::get()['legal'];
		$privacy_title       = $legal['privacy_title'] ?? '';
		$terms_title         = $legal['terms_title'] ?? '';
		$privacy_url         = $legal['privacy_url'] ?? '';
		$privacy_placeholder = get_privacy_policy_url();
		if ( ! $privacy_placeholder ) {
			$privacy_placeholder = home_url( '/privacy-policy/' );
		}
		$terms_url      = $legal['terms_url'] ?? '';
		$privacy_titles = $legal['privacy_titles'] ?? array();
		$terms_titles   = $legal['terms_titles'] ?? array();
		$privacy_urls   = $legal['privacy_urls'] ?? array();
		$terms_urls     = $legal['terms_urls'] ?? array();
		$site_languages = \Tuedion\CookieConsent\Consent\Language_Resolver::get_active_site_languages();

		$gcm                = $settings['gcm'] ?? Defaults::get()['gcm'];
		$gcm_enabled        = ! empty( $gcm['enabled'] );
		$wait_for_update    = (int) ( $gcm['wait_for_update'] ?? 500 );
		$ads_data_redaction = ! empty( $gcm['ads_data_redaction'] );
		$url_passthrough    = ! empty( $gcm['url_passthrough'] );
		$block_gtm          = ! empty( $gcm['block_gtm'] );
		$active_mapping     = Gcm_Mapping::get_active_mapping( $gcm );
		$gcm_ad_services    = isset( $gcm['ad_services'] ) && is_array( $gcm['ad_services'] ) ? $gcm['ad_services'] : Gcm_Mapping::get_default_ad_services();
		$gcm_analytics      = isset( $gcm['analytics_services'] ) && is_array( $gcm['analytics_services'] ) ? $gcm['analytics_services'] : Gcm_Mapping::get_default_analytics_services();

		$logging         = $settings['logging'] ?? Defaults::get()['logging'];
		$logging_enabled = ! empty( $logging['enabled'] );
		$retention_days  = (int) ( $logging['retention_days'] ?? 90 );

		$client_ip_header  = (string) ( $logging['client_ip_header'] ?? '' );
		$trusted_proxies   = is_array( $logging['trusted_proxies'] ?? null ) ? $logging['trusted_proxies'] : array();
		$client_ip_options = array(
			''                 => __( 'Off: use the address of the direct connection', 'tuedion-cookie' ),
			'cf-connecting-ip' => 'CF-Connecting-IP (Cloudflare)',
			'x-real-ip'        => 'X-Real-IP',
			'x-forwarded-for'  => 'X-Forwarded-For',
		);

		$scanner_config       = $settings['scanner'] ?? Defaults::get()['scanner'];
		$scanner_cron_enabled = ! empty( $scanner_config['cron_enabled'] );
		$scanner_schedule     = (string) ( $scanner_config['schedule'] ?? 'weekly' );
		$scanner_alert_email  = (string) ( $scanner_config['alert_email'] ?? '' );
		$scanner_scan_targets = (array) ( $scanner_config['scan_targets'] ?? array( 'home', 'page', 'post' ) );
		$available_post_types = \Tuedion\CookieConsent\Diagnostics\Cookie_Scanner::get_available_post_types();

		$categories           = $settings['categories'] ?? array();
		$site_kit_diagnostics = Site_Kit_Detector::get_diagnostics();

		$active_langs                 = Translation_Manager::get_active_languages();
		$detected_multilingual_engine = Translation_Manager::get_detected_plugin_name();
		$export_nonce                 = wp_create_nonce( 'tdcc_export_translations_nonce' );
		?>
		<div class="wrap tdcc-admin-wrap">
			<header class="tdcc-header">
				<h1><?php echo esc_html__( 'Tuedion Cookie — Settings', 'tuedion-cookie' ); ?></h1>
			</header>

			<?php if ( null !== $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice_type ); ?> is-dismissible tdcc-notice">
					<p><?php echo esc_html( $notice ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $site_kit_diagnostics['has_duplicate_risk'] ) ) : ?>
				<div class="notice notice-warning tdcc-notice">
					<p><strong><?php echo esc_html__( 'Google Site Kit Warning:', 'tuedion-cookie' ); ?></strong> <?php echo esc_html( $site_kit_diagnostics['warning_message'] ); ?></p>
				</div>
			<?php endif; ?>

			<!-- Quick Navigation Jump Bar -->
			<nav class="tdcc-settings-nav">
				<a href="#tdcc-general-card" class="button button-small"><?php echo esc_html__( 'General', 'tuedion-cookie' ); ?></a>
				<a href="#tdcc-i18n-card" class="button button-small"><?php echo esc_html__( 'Languages & i18n', 'tuedion-cookie' ); ?></a>
				<a href="#tdcc-legal-card" class="button button-small"><?php echo esc_html__( 'Legal Documents', 'tuedion-cookie' ); ?></a>
				<a href="#tdcc-shortcodes-card" class="button button-small tdcc-nav-btn-highlight-warn">
					<span class="dashicons dashicons-shortcode tdcc-nav-btn-icon"></span>
					<?php echo esc_html__( 'Shortcodes', 'tuedion-cookie' ); ?>
				</a>
				<a href="#tdcc-gcm-card" class="button button-small"><?php echo esc_html__( 'Google Consent Mode v2', 'tuedion-cookie' ); ?></a>
				<a href="#tdcc-logging-card" class="button button-small"><?php echo esc_html__( 'Consent Records (Audit)', 'tuedion-cookie' ); ?></a>
				<a href="#tdcc-scanner-card" class="button button-small tdcc-nav-btn-highlight-info">
					<span class="dashicons dashicons-search tdcc-nav-btn-icon"></span>
					<?php echo esc_html__( 'Scheduled Scanner', 'tuedion-cookie' ); ?>
				</a>
				<a href="#tdcc-advanced-card" class="button button-small"><?php echo esc_html__( 'Advanced & Scripts', 'tuedion-cookie' ); ?></a>
			</nav>

			<form method="post" action="" class="tdcc-form">
				<?php wp_nonce_field( 'tuedion_cookie_save_settings', 'tuedion_cookie_nonce' ); ?>

				<!-- General Configuration -->
				<div class="tdcc-card" id="tdcc-general-card">
					<h2><?php echo esc_html__( 'General Configuration', 'tuedion-cookie' ); ?></h2>
					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row">
									<label for="tdcc-status"><?php echo esc_html__( 'Operation Mode', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<select name="status" id="tdcc-status" class="regular-text">
										<option value="<?php echo esc_attr( Schema::STATUS_DRAFT ); ?>" <?php selected( $status, Schema::STATUS_DRAFT ); ?>>
											<?php echo esc_html__( 'Draft (Preview only in admin)', 'tuedion-cookie' ); ?>
										</option>
										<option value="<?php echo esc_attr( Schema::STATUS_ENABLED ); ?>" <?php selected( $status, Schema::STATUS_ENABLED ); ?>>
											<?php echo esc_html__( 'Enabled (Active on frontend)', 'tuedion-cookie' ); ?>
										</option>
										<option value="<?php echo esc_attr( Schema::STATUS_DISABLED ); ?>" <?php selected( $status, Schema::STATUS_DISABLED ); ?>>
											<?php echo esc_html__( 'Disabled (Completely halted)', 'tuedion-cookie' ); ?>
										</option>
									</select>
									<p class="description">
										<?php echo esc_html__( 'In Draft mode, consent banners and scripts can be safely previewed in admin before publishing.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Languages & Localization Status -->
				<div class="tdcc-card" id="tdcc-i18n-card">
					<h2><?php echo esc_html__( 'Languages & Internationalization (i18n)', 'tuedion-cookie' ); ?></h2>
					<p class="description">
						<?php echo esc_html__( 'Tuedion Cookie includes native support for 9 world languages, automated RTL layout mirroring for Arabic, and seamless WPML/Polylang/TranslatePress synchronization.', 'tuedion-cookie' ); ?>
					</p>

					<table class="form-table" role="presentation" style="margin-top: 1rem;">
						<tbody>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Detected Translation Engine', 'tuedion-cookie' ); ?></th>
								<td>
									<span class="tdcc-badge" style="background:#e0e7ff;color:#3730a3;font-size:12px;">
										<?php echo esc_html( $detected_multilingual_engine ); ?>
									</span>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Active Language Packs', 'tuedion-cookie' ); ?></th>
								<td>
									<div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:4px;">
										<?php foreach ( $active_langs as $code => $info ) : ?>
											<span class="tdcc-badge" style="display:inline-flex; align-items:center; gap:6px; padding:4px 10px; background:#f1f5f9; border:1px solid #cbd5e1; color:#0f172a;">
												<strong><?php echo esc_html( strtoupper( $code ) ); ?></strong>
												<span><?php echo esc_html( $info['native'] ?? $info['name'] ); ?></span>
												<?php if ( ( $info['dir'] ?? 'ltr' ) === 'rtl' ) : ?>
													<em style="color:#2563eb; font-style:normal; font-weight:700;">(RTL)</em>
												<?php endif; ?>
											</span>
										<?php endforeach; ?>
									</div>
									<p class="description" style="margin-top:8px;">
										<?php echo esc_html__( 'Language is automatically resolved at runtime based on current page language, WPML/Polylang language switcher, or browser locale.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
						</tbody>
					</table>

					<h3 style="margin-top: 1.5rem; margin-bottom: 0.5rem;"><?php echo esc_html__( 'Translation Dictionary Import & Export', 'tuedion-cookie' ); ?></h3>
					<p class="description">
						<?php echo esc_html__( 'Export language strings to JSON for external localization bureaus, or import custom translation overrides.', 'tuedion-cookie' ); ?>
					</p>

					<div style="margin-top: 1rem; display: flex; gap: 12px; align-items: center;">
						<a href="<?php echo esc_url( admin_url( 'admin-post.php?action=tdcc_export_translations&_wpnonce=' . $export_nonce ) ); ?>" download="tuedion-cookie-translations-<?php echo esc_attr( gmdate( 'Y-m-d' ) ); ?>.json" class="button button-secondary">
							<span class="dashicons dashicons-download" style="vertical-align: text-bottom; margin-right: 4px;"></span>
							<?php echo esc_html__( 'Export Translations (JSON)', 'tuedion-cookie' ); ?>
						</a>
					</div>
				</div>

				<!-- Legal Compliance URLs & Titles -->
				<div class="tdcc-card" id="tdcc-legal-card">
					<h2><?php echo esc_html__( 'Legal Compliance URLs & Titles (Privacy Policy & Terms)', 'tuedion-cookie' ); ?></h2>
					<p class="description">
						<?php echo esc_html__( 'Configure links and display titles for your Privacy Policy and Terms & Conditions. These links and titles are automatically injected into the consent banner and preferences modal footer.', 'tuedion-cookie' ); ?>
					</p>

					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row">
									<label for="tdcc-legal-privacy-title"><?php echo esc_html__( 'Default Privacy Policy Title', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<input type="text" name="legal_privacy_title" id="tdcc-legal-privacy-title" value="<?php echo esc_attr( $privacy_title ); ?>" class="regular-text" placeholder="<?php echo esc_attr__( 'Privacy Policy', 'tuedion-cookie' ); ?>">
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-legal-privacy-url"><?php echo esc_html__( 'Default Privacy Policy URL', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<input type="url" name="legal_privacy_url" id="tdcc-legal-privacy-url" value="<?php echo esc_url( $privacy_url ); ?>" class="regular-text code" placeholder="<?php echo esc_url( $privacy_placeholder ); ?>">
									<p class="description">
										<?php echo esc_html__( 'Primary fallback URL. If left empty, WordPress\'s native privacy policy page is used automatically.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-legal-terms-title"><?php echo esc_html__( 'Default Terms & Conditions Title', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<input type="text" name="legal_terms_title" id="tdcc-legal-terms-title" value="<?php echo esc_attr( $terms_title ); ?>" class="regular-text" placeholder="<?php echo esc_attr__( 'Terms of Service', 'tuedion-cookie' ); ?>">
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-legal-terms-url"><?php echo esc_html__( 'Default Terms & Conditions URL', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<input type="url" name="legal_terms_url" id="tdcc-legal-terms-url" value="<?php echo esc_url( $terms_url ); ?>" class="regular-text code" placeholder="<?php echo esc_url( home_url( '/terms/' ) ); ?>">
								</td>
							</tr>
						</tbody>
					</table>

					<?php if ( ! empty( $site_languages ) ) : ?>
						<h3 style="margin-top: 1.5rem; margin-bottom: 0.5rem;"><?php echo esc_html__( 'Language-Specific Titles & URL Overrides', 'tuedion-cookie' ); ?></h3>
						<p class="description">
							<?php echo esc_html__( 'Translate the link titles and specify dedicated policy URLs for each language. Note: If Polylang or WPML is active, translated policy pages are automatically detected when URLs are left blank.', 'tuedion-cookie' ); ?>
						</p>
						<table class="widefat striped" style="margin-top: 0.75rem;">
							<thead>
								<tr>
									<th scope="col" style="width: 80px;"><?php echo esc_html__( 'Language', 'tuedion-cookie' ); ?></th>
									<th scope="col" style="width: 22%;"><?php echo esc_html__( 'Privacy Policy Title', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Privacy Policy URL', 'tuedion-cookie' ); ?></th>
									<th scope="col" style="width: 22%;"><?php echo esc_html__( 'Terms Title', 'tuedion-cookie' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Terms of Service URL', 'tuedion-cookie' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $site_languages as $lang_code ) : ?>
									<?php
									$p_title = $privacy_titles[ $lang_code ] ?? '';
									$p_url   = $privacy_urls[ $lang_code ] ?? '';
									$t_title = $terms_titles[ $lang_code ] ?? '';
									$t_url   = $terms_urls[ $lang_code ] ?? '';
									?>
									<tr>
										<td>
											<strong><?php echo esc_html( strtoupper( $lang_code ) ); ?></strong>
										</td>
										<td>
											<input type="text" name="legal_privacy_titles[<?php echo esc_attr( $lang_code ); ?>]" value="<?php echo esc_attr( $p_title ); ?>" class="regular-text" placeholder="<?php echo esc_attr( \Tuedion\CookieConsent\Consent\Language_Resolver::get_privacy_policy_title( $lang_code ) ); ?>" style="width: 100%;">
										</td>
										<td>
											<input type="url" name="legal_privacy_urls[<?php echo esc_attr( $lang_code ); ?>]" value="<?php echo esc_url( $p_url ); ?>" class="regular-text code" placeholder="<?php echo esc_url( \Tuedion\CookieConsent\Consent\Language_Resolver::get_privacy_policy_url( $lang_code ) ); ?>" style="width: 100%;">
										</td>
										<td>
											<input type="text" name="legal_terms_titles[<?php echo esc_attr( $lang_code ); ?>]" value="<?php echo esc_attr( $t_title ); ?>" class="regular-text" placeholder="<?php echo esc_attr( \Tuedion\CookieConsent\Consent\Language_Resolver::get_terms_title( $lang_code ) ); ?>" style="width: 100%;">
										</td>
										<td>
											<input type="url" name="legal_terms_urls[<?php echo esc_attr( $lang_code ); ?>]" value="<?php echo esc_url( $t_url ); ?>" class="regular-text code" placeholder="<?php echo esc_url( \Tuedion\CookieConsent\Consent\Language_Resolver::get_terms_url( $lang_code ) ); ?>" style="width: 100%;">
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<!-- Compliance Shortcodes & Policy Page Integration -->
				<div class="tdcc-card" id="tdcc-shortcodes-card">
					<div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:12px;">
						<div>
							<h2><?php echo esc_html__( 'Compliance Shortcodes & Policy Page Integration', 'tuedion-cookie' ); ?></h2>
							<p class="description">
								<?php echo esc_html__( 'Integrate dynamic, real-time cookie declaration tables, category lists, or a preferences modal trigger button directly into your Privacy Policy, Cookie Policy, or custom compliance pages.', 'tuedion-cookie' ); ?>
							</p>
						</div>
					</div>

					<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap:16px; margin-top:20px;">
						<!-- Shortcode 1: Full Declaration -->
						<div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:18px; display:flex; flex-direction:column; justify-content:space-between;">
							<div>
								<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
									<strong style="font-size:14px; color:#0f172a;"><?php echo esc_html__( 'Full Cookie Declaration Table', 'tuedion-cookie' ); ?></strong>
									<span class="tdcc-badge" style="background:#dbeafe; color:#1e40af; font-size:11px; font-weight:700;"><?php echo esc_html__( 'Recommended', 'tuedion-cookie' ); ?></span>
								</div>
								<p style="font-size:13px; color:#475569; margin:0 0 12px 0; line-height:1.4;">
									<?php echo esc_html__( 'Outputs an all-in-one compliance section: categorized tables (Name, Domain, Lifespan/Duration, Purpose) for all active cookies and a "Change your consent" modal opener button.', 'tuedion-cookie' ); ?>
								</p>
								<div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; padding:8px 12px; margin-bottom:12px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
									<code style="font-size:13px; color:#0f172a; background:none; padding:0; word-break:break-all;">[tuedion_cookie_declaration]</code>
									<button type="button" class="button button-small tdcc-copy-shortcode-btn" data-code="[tuedion_cookie_declaration]" data-copied-text="<?php echo esc_attr__( 'Copied!', 'tuedion-cookie' ); ?>">
										<span class="dashicons dashicons-admin-page" style="font-size:14px; width:14px; height:14px; line-height:14px; vertical-align:text-top;"></span>
										<?php echo esc_html__( 'Copy', 'tuedion-cookie' ); ?>
									</button>
								</div>
								<details style="font-size:12px; color:#64748b; margin-top:8px;">
									<summary style="cursor:pointer; font-weight:600; color:#2563eb;"><?php echo esc_html__( 'Available Parameters & Examples', 'tuedion-cookie' ); ?></summary>
									<ul style="margin:8px 0 0 16px; list-style-type:disc;">
										<li><code>show_button="true|false"</code> — <?php echo esc_html__( 'Toggle "Change your consent" button (default: true).', 'tuedion-cookie' ); ?></li>
										<li><code>show_intro="true|false"</code> — <?php echo esc_html__( 'Toggle introductory explanation text (default: true).', 'tuedion-cookie' ); ?></li>
										<li><code>lang="tr|en|de|..."</code> — <?php echo esc_html__( 'Force a specific language (default: auto-detected).', 'tuedion-cookie' ); ?></li>
									</ul>
									<p style="margin-top:6px;"><em><?php echo esc_html__( 'Example:', 'tuedion-cookie' ); ?></em> <code>[tuedion_cookie_declaration show_intro="false"]</code></p>
								</details>
							</div>
						</div>

						<!-- Shortcode 2: Category Table -->
						<div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:18px; display:flex; flex-direction:column; justify-content:space-between;">
							<div>
								<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
									<strong style="font-size:14px; color:#0f172a;"><?php echo esc_html__( 'Single Category Table', 'tuedion-cookie' ); ?></strong>
									<span class="tdcc-badge" style="background:#f1f5f9; color:#475569; font-size:11px;"><?php echo esc_html__( 'Granular', 'tuedion-cookie' ); ?></span>
								</div>
								<p style="font-size:13px; color:#475569; margin:0 0 12px 0; line-height:1.4;">
									<?php echo esc_html__( 'Outputs an isolated table showing cookies for a single specific category (e.g. Analytics, Marketing, or Necessary). Ideal for custom accordion layouts.', 'tuedion-cookie' ); ?>
								</p>
								<div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; padding:8px 12px; margin-bottom:12px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
									<code style="font-size:13px; color:#0f172a; background:none; padding:0; word-break:break-all;">[tuedion_cookie_table category="analytics"]</code>
									<button type="button" class="button button-small tdcc-copy-shortcode-btn" data-code='[tuedion_cookie_table category="analytics"]' data-copied-text="<?php echo esc_attr__( 'Copied!', 'tuedion-cookie' ); ?>">
										<span class="dashicons dashicons-admin-page" style="font-size:14px; width:14px; height:14px; line-height:14px; vertical-align:text-top;"></span>
										<?php echo esc_html__( 'Copy', 'tuedion-cookie' ); ?>
									</button>
								</div>
								<details style="font-size:12px; color:#64748b; margin-top:8px;">
									<summary style="cursor:pointer; font-weight:600; color:#2563eb;"><?php echo esc_html__( 'Available Parameters & Categories', 'tuedion-cookie' ); ?></summary>
									<ul style="margin:8px 0 0 16px; list-style-type:disc;">
										<li><code>category="necessary"</code> (Zorunlu)</li>
										<li><code>category="analytics"</code> (Analitik)</li>
										<li><code>category="marketing"</code> (Pazarlama)</li>
										<li><code>category="functionality"</code> (İşlevsel)</li>
										<li><code>lang="tr|en|..."</code> — <?php echo esc_html__( 'Optional language code override.', 'tuedion-cookie' ); ?></li>
									</ul>
								</details>
							</div>
						</div>

						<!-- Shortcode 3: Preferences Modal Button -->
						<div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:18px; display:flex; flex-direction:column; justify-content:space-between;">
							<div>
								<div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
									<strong style="font-size:14px; color:#0f172a;"><?php echo esc_html__( 'Preferences Modal Trigger', 'tuedion-cookie' ); ?></strong>
									<span class="tdcc-badge" style="background:#ecfdf5; color:#047857; font-size:11px;"><?php echo esc_html__( 'Reversible Consent', 'tuedion-cookie' ); ?></span>
								</div>
								<p style="font-size:13px; color:#475569; margin:0 0 12px 0; line-height:1.4;">
									<?php echo esc_html__( 'Generates an accessible button that opens the Cookie Preferences modal when clicked by a visitor. Meets GDPR Art. 7(3) right to withdraw consent.', 'tuedion-cookie' ); ?>
								</p>
								<div style="background:#ffffff; border:1px solid #cbd5e1; border-radius:6px; padding:8px 12px; margin-bottom:12px; display:flex; align-items:center; justify-content:space-between; gap:8px;">
									<code style="font-size:13px; color:#0f172a; background:none; padding:0; word-break:break-all;">[tuedion_cookie_policy_link]</code>
									<button type="button" class="button button-small tdcc-copy-shortcode-btn" data-code="[tuedion_cookie_policy_link]" data-copied-text="<?php echo esc_attr__( 'Copied!', 'tuedion-cookie' ); ?>">
										<span class="dashicons dashicons-admin-page" style="font-size:14px; width:14px; height:14px; line-height:14px; vertical-align:text-top;"></span>
										<?php echo esc_html__( 'Copy', 'tuedion-cookie' ); ?>
									</button>
								</div>
								<div style="font-size:12px; color:#64748b; background:#ffffff; border:1px dashed #cbd5e1; border-radius:6px; padding:8px 10px; margin-top:8px;">
									<strong><?php echo esc_html__( 'HTML Attribute Alternative:', 'tuedion-cookie' ); ?></strong><br>
									<?php echo esc_html__( 'Add this attribute to any link or button in your theme, footer or Elementor:', 'tuedion-cookie' ); ?><br>
									<code style="color:#2563eb; font-weight:700;">data-cc="show-preferencesModal"</code>
								</div>
							</div>
						</div>
					</div>
				</div>

				<!-- Google Consent Mode v2 Configuration -->
				<div class="tdcc-card" id="tdcc-gcm-card">
					<h2><?php echo esc_html__( 'Google Consent Mode v2 (GCM v2)', 'tuedion-cookie' ); ?></h2>
					<p class="description">
						<?php echo esc_html__( 'Standardized Google consent signaling for Google Analytics 4, Google Ads, and Google Tag Manager.', 'tuedion-cookie' ); ?>
					</p>

					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Enable GCM v2', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-gcm-enabled">
										<input type="checkbox" name="gcm_enabled" id="tdcc-gcm-enabled" value="1" <?php checked( $gcm_enabled ); ?>>
										<?php echo esc_html__( 'Inject early default consent state in <head> and dispatch dynamic updates on consent.', 'tuedion-cookie' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-wait-for-update"><?php echo esc_html__( 'Wait for Update (ms)', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<input type="number" name="gcm_wait_for_update" id="tdcc-wait-for-update" value="<?php echo esc_attr( (string) $wait_for_update ); ?>" min="100" max="5000" step="50" class="small-text">
									<span class="description"><?php echo esc_html__( 'Time Google tags wait for consent state update before firing default ping (recommended: 500ms).', 'tuedion-cookie' ); ?></span>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Ads Data Redaction', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-ads-redaction">
										<input type="checkbox" name="gcm_ads_data_redaction" id="tdcc-ads-redaction" value="1" <?php checked( $ads_data_redaction ); ?>>
										<?php echo esc_html__( 'Redact ad click identifiers (e.g. GCLID) when ad_storage is denied.', 'tuedion-cookie' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'URL Passthrough', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-url-passthrough">
										<input type="checkbox" name="gcm_url_passthrough" id="tdcc-url-passthrough" value="1" <?php checked( $url_passthrough ); ?>>
										<?php echo esc_html__( 'Pass ad click identifiers through URL query parameters when cookies are denied.', 'tuedion-cookie' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Google Tag Manager Container', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-block-gtm">
										<input type="checkbox" name="gcm_block_gtm" id="tdcc-block-gtm" value="1" <?php checked( $block_gtm ); ?>>
										<?php echo esc_html__( 'Block the inline Google Tag Manager snippet until the visitor gives consent.', 'tuedion-cookie' ); ?>
									</label>
									<p class="description">
										<?php echo esc_html__( 'Off: the browser loads the container from Google before consent, and the tags in it read the consent signals. On: nothing in the container runs before the visitor accepts Google Tag Manager or its category. Check the rules that apply to your site. This needs script blocking to be on.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
						</tbody>
					</table>

					<h3 style="margin-top: 1.5rem; margin-bottom: 0.5rem;"><?php echo esc_html__( 'GCM v2 Signal to Category Mapping', 'tuedion-cookie' ); ?></h3>
					<p class="description">
						<?php echo esc_html__( 'Map the 7 standardized Google signals to your plugin consent categories.', 'tuedion-cookie' ); ?>
					</p>

					<table class="widefat striped" style="margin-top: 0.75rem; max-width: 650px;">
						<thead>
							<tr>
								<th scope="col"><?php echo esc_html__( 'Google Signal', 'tuedion-cookie' ); ?></th>
								<th scope="col"><?php echo esc_html__( 'Assigned Category', 'tuedion-cookie' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( Gcm_Mapping::ALL_SIGNALS as $signal ) : ?>
								<?php
								$assigned_cat = $active_mapping[ $signal ] ?? 'marketing';
								$is_security  = ( Gcm_Mapping::SIGNAL_SECURITY_STORAGE === $signal );
								?>
								<tr>
									<td>
										<code><?php echo esc_html( $signal ); ?></code>
										<?php if ( Gcm_Mapping::SIGNAL_AD_USER_DATA === $signal || Gcm_Mapping::SIGNAL_AD_PERSONALIZATION === $signal ) : ?>
											<span class="tdcc-badge" style="font-size: 10px; margin-left: 6px;">V2 REQUIRED</span>
										<?php endif; ?>
									</td>
									<td>
										<?php if ( $is_security ) : ?>
											<code>necessary</code> <span class="description">(<?php echo esc_html__( 'Always Granted', 'tuedion-cookie' ); ?>)</span>
											<input type="hidden" name="gcm_mapping[<?php echo esc_attr( $signal ); ?>]" value="necessary">
										<?php else : ?>
											<select name="gcm_mapping[<?php echo esc_attr( $signal ); ?>]">
												<?php foreach ( $categories as $cat ) : ?>
													<?php $cat_id = $cat['id']; ?>
													<option value="<?php echo esc_attr( $cat_id ); ?>" <?php selected( $assigned_cat, $cat_id ); ?>>
														<?php echo esc_html( $cat['label'] ?? $cat_id ); ?> (<?php echo esc_html( $cat_id ); ?>)
													</option>
												<?php endforeach; ?>
											</select>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>

					<?php $ungated_signals = Gcm_Mapping::get_signals_without_consent( $gcm ); ?>
					<?php if ( array() !== $ungated_signals ) : ?>
						<p class="description" style="color:#b91c1c;">
							<?php
							/* translators: %s: Comma-separated list of Google Consent Mode signals */
							echo esc_html( sprintf( __( 'Granted before consent, because they are mapped to "necessary": %s. Map them to a category that the visitor can refuse.', 'tuedion-cookie' ), implode( ', ', $ungated_signals ) ) );
							?>
						</p>
					<?php endif; ?>

					<h3 style="margin-top: 1.5rem; margin-bottom: 0.5rem;"><?php echo esc_html__( 'Google Advertising Services', 'tuedion-cookie' ); ?></h3>
					<p class="description">
						<?php echo esc_html__( 'ad_storage, ad_user_data and ad_personalization are granted only when the visitor accepts one of these services, or accepts the whole category that these signals are mapped to. Consent for another advertiser, for example the Meta Pixel, keeps them denied.', 'tuedion-cookie' ); ?>
					</p>
					<p>
						<label for="tdcc-gcm-ad-services"><?php echo esc_html__( 'Service IDs, separated by commas:', 'tuedion-cookie' ); ?></label><br>
						<input type="text" class="regular-text" name="gcm_ad_services" id="tdcc-gcm-ad-services" value="<?php echo esc_attr( implode( ', ', $gcm_ad_services ) ); ?>">
					</p>
					<p class="description">
						<?php
						/* translators: %s: Default service ID list, for example "google-ads". */
						echo esc_html( sprintf( __( 'Default: %s. Diagnostics > Google Consent Mode shows which consent grants each signal.', 'tuedion-cookie' ), implode( ', ', Gcm_Mapping::get_default_ad_services() ) ) );
						?>
					</p>

					<h3 style="margin-top: 1.5rem; margin-bottom: 0.5rem;"><?php echo esc_html__( 'Google Analytics Services', 'tuedion-cookie' ); ?></h3>
					<p class="description">
						<?php echo esc_html__( 'analytics_storage is granted only when the visitor accepts one of these services, or accepts the whole category that this signal is mapped to. Consent for another analytics tool, for example Hotjar, keeps it denied.', 'tuedion-cookie' ); ?>
					</p>
					<p>
						<label for="tdcc-gcm-analytics-services"><?php echo esc_html__( 'Service IDs, separated by commas:', 'tuedion-cookie' ); ?></label><br>
						<input type="text" class="regular-text" name="gcm_analytics_services" id="tdcc-gcm-analytics-services" value="<?php echo esc_attr( implode( ', ', $gcm_analytics ) ); ?>">
					</p>
					<p class="description">
						<?php
						/* translators: %s: Default service ID list, for example "google-analytics". */
						echo esc_html( sprintf( __( 'Default: %s. Diagnostics > Google Consent Mode shows which consent grants each signal.', 'tuedion-cookie' ), implode( ', ', Gcm_Mapping::get_default_analytics_services() ) ) );
						?>
					</p>
				</div>

				<!-- Consent Records & Privacy Audit -->
				<div class="tdcc-card" id="tdcc-logging-card">
					<h2><?php echo esc_html__( 'Consent Records & Audit Logging (GDPR Art. 7(1))', 'tuedion-cookie' ); ?></h2>
					<p class="description">
						<?php echo esc_html__( 'Under GDPR Art. 7(1), site operators may be required to demonstrate valid consent. By default, logging is OFF (zero database writes).', 'tuedion-cookie' ); ?>
					</p>
					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Enable Consent Logging', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-logging-enabled">
										<input type="checkbox" name="logging_enabled" id="tdcc-logging-enabled" value="1" <?php checked( $logging_enabled ); ?>>
										<?php echo esc_html__( 'Log minimal, anonymized proof of consent (masked IP, revision, choices, timestamp).', 'tuedion-cookie' ); ?>
									</label>
									<p class="description">
										<?php echo esc_html__( 'IP addresses are strictly anonymized using wp_privacy_anonymize_ip (raw IPs are never stored).', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-retention-days"><?php echo esc_html__( 'Data Retention (Days)', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<input type="number" name="logging_retention_days" id="tdcc-retention-days" value="<?php echo esc_attr( (string) $retention_days ); ?>" min="7" max="730" step="1" class="small-text">
									<span class="description"><?php echo esc_html__( 'Days before logs are automatically pruned by daily cleanup cron (recommended: 90 days).', 'tuedion-cookie' ); ?></span>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-client-ip-header"><?php echo esc_html__( 'Visitor IP Header', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<select name="logging_client_ip_header" id="tdcc-client-ip-header">
										<?php foreach ( $client_ip_options as $option_value => $option_label ) : ?>
											<option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $client_ip_header, $option_value ); ?>><?php echo esc_html( $option_label ); ?></option>
										<?php endforeach; ?>
									</select>
									<p class="description">
										<?php echo esc_html__( 'Select a header only when a proxy or CDN (for example Cloudflare) is in front of this site. Without it, all visitors share the address of the proxy and the request limit of the log. Keep this off when the web server already corrects the visitor address, for example with Apache mod_remoteip or the nginx real_ip module.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-trusted-proxies"><?php echo esc_html__( 'Trusted Proxy Addresses', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<textarea name="logging_trusted_proxies" id="tdcc-trusted-proxies" rows="4" class="large-text code" spellcheck="false" placeholder="192.0.2.10&#10;198.51.100.0/24"><?php echo esc_textarea( implode( "\n", array_map( 'strval', $trusted_proxies ) ) ); ?></textarea>
									<p class="description">
										<?php echo esc_html__( 'One IP address or range (CIDR) per line. The header is used only for requests from these addresses, because any visitor can send a false header. Your CDN publishes its address list. Invalid lines are removed when you save.', 'tuedion-cookie' ); ?>
									</p>
									<?php if ( '' !== $client_ip_header && array() === $trusted_proxies ) : ?>
										<p class="description" style="color:#b91c1c;">
											<?php echo esc_html__( 'A header is selected but the address list is empty, so the header is not used.', 'tuedion-cookie' ); ?>
										</p>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Audit Viewer', 'tuedion-cookie' ); ?></th>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=tuedion-cookie-logs' ) ); ?>" class="button button-secondary">
										<?php echo esc_html__( 'Open Consent Logs & CSV Export', 'tuedion-cookie' ); ?> &rarr;
									</a>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Scheduled Automated Cookie Scanner (Enterprise Compliance) -->
				<div class="tdcc-card" id="tdcc-scanner-card">
					<div id="tdcc-scanner-settings" class="tdcc-anchor-target"></div>
					<h2><?php echo esc_html__( 'Scheduled Cookie Scanner & Drift Detection', 'tuedion-cookie' ); ?></h2>
					<p class="description">
						<?php echo esc_html__( 'Enterprise CMPs require continuous auditing to catch unauthorized cookie drift or new trackers installed by plugins or marketing tags.', 'tuedion-cookie' ); ?>
					</p>
					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Automated Scanning', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-scanner-cron-enabled">
										<input type="checkbox" name="scanner_cron_enabled" id="tdcc-scanner-cron-enabled" value="1" <?php checked( $scanner_cron_enabled ); ?>>
										<?php echo esc_html__( 'Enable automated background site crawl via WP-Cron.', 'tuedion-cookie' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-scanner-schedule"><?php echo esc_html__( 'Scan Frequency', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<select name="scanner_schedule" id="tdcc-scanner-schedule">
										<option value="daily" <?php selected( $scanner_schedule, 'daily' ); ?>><?php echo esc_html__( 'Daily', 'tuedion-cookie' ); ?></option>
										<option value="weekly" <?php selected( $scanner_schedule, 'weekly' ); ?>><?php echo esc_html__( 'Weekly (Recommended)', 'tuedion-cookie' ); ?></option>
										<option value="monthly" <?php selected( $scanner_schedule, 'monthly' ); ?>><?php echo esc_html__( 'Monthly', 'tuedion-cookie' ); ?></option>
									</select>
									<p class="description"><?php echo esc_html__( 'How often the background worker analyzes live HTML and active scripts for unclassified cookies.', 'tuedion-cookie' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label for="tdcc-scanner-alert-email"><?php echo esc_html__( 'Security Alert Email', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<input type="email" name="scanner_alert_email" id="tdcc-scanner-alert-email" value="<?php echo esc_attr( $scanner_alert_email ); ?>" class="regular-text" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>">
									<p class="description"><?php echo esc_html__( 'Receive instant email notification if newly introduced or unclassified cookies are discovered. Leave blank to use site admin email.', 'tuedion-cookie' ); ?></p>
								</td>
							</tr>
							<tr>
								<th scope="row">
									<label><?php echo esc_html__( 'Scan Scope & Content Types', 'tuedion-cookie' ); ?></label>
								</th>
								<td>
									<div class="tdcc-scope-checkbox-list">
										<?php
										foreach ( $available_post_types as $pt_key => $pt_info ) :
											$is_home    = ( 'home' === $pt_key );
											$is_checked = $is_home || in_array( $pt_key, $scanner_scan_targets, true );
											?>
											<label class="tdcc-scope-item <?php echo $is_home ? 'is-required' : ''; ?>">
												<?php if ( $is_home ) : ?>
													<input type="checkbox" checked="checked" disabled="disabled">
													<input type="hidden" name="scanner_scan_targets[]" value="home">
												<?php else : ?>
													<input type="checkbox" name="scanner_scan_targets[]" value="<?php echo esc_attr( $pt_key ); ?>" <?php checked( $is_checked ); ?>>
												<?php endif; ?>
												<span class="dashicons <?php echo esc_attr( $pt_info['icon'] ?? 'dashicons-admin-post' ); ?>"></span>
												<strong><?php echo esc_html( $pt_info['label'] ); ?></strong>
												<?php if ( ! $is_home && isset( $pt_info['count'] ) ) : ?>
													<?php
													/* translators: %d: Number of published posts or items */
													$item_count_text = sprintf( __( '%d items', 'tuedion-cookie' ), $pt_info['count'] );
													?>
													<span class="tdcc-count-badge"><?php echo esc_html( $item_count_text ); ?></span>
												<?php endif; ?>
											</label>
										<?php endforeach; ?>
									</div>
									<p class="description">
										<?php echo esc_html__( 'Select which content types (built-in and custom post types) the background crawler audits. The homepage is always scanned.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Manual Scanner', 'tuedion-cookie' ); ?></th>
								<td>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=tuedion-cookie-categories' ) ); ?>" class="button button-secondary">
										<?php echo esc_html__( 'Open Live Scanner Console', 'tuedion-cookie' ); ?> &rarr;
									</a>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<!-- Advanced & Data Governance -->
				<div class="tdcc-card" id="tdcc-advanced-card">
					<h2><?php echo esc_html__( 'Advanced & Data Governance', 'tuedion-cookie' ); ?></h2>
					<table class="form-table" role="presentation">
						<tbody>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Script Enforcement', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-script-blocking">
										<input type="checkbox" name="script_blocking" id="tdcc-script-blocking" value="1" <?php checked( $script_blocking ); ?>>
										<?php echo esc_html__( 'Enable Deny-Before-Consent script blocking (rewrites and pauses third-party scripts).', 'tuedion-cookie' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Iframe / Video Blocking', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-iframe-blocking">
										<input type="checkbox" name="iframe_blocking" id="tdcc-iframe-blocking" value="1" <?php checked( $iframe_blocking ); ?>>
										<?php echo esc_html__( 'Replace embeds (YouTube, Vimeo, Google Maps and others) with consent placeholders before the page is sent.', 'tuedion-cookie' ); ?>
									</label>
									<p class="description">
										<?php echo esc_html__( 'Recommended. When off, only the script in the visitor\'s browser replaces the embeds. It runs after the page has loaded, so the provider of an embed receives the visitor\'s IP address before the visitor gives consent.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'YouTube Thumbnails Before Consent', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-video-thumbnails">
										<input type="checkbox" name="video_thumbnails" id="tdcc-video-thumbnails" value="1" <?php checked( $video_thumbnails ); ?>>
										<?php echo esc_html__( 'Show the YouTube video thumbnail in the consent placeholder.', 'tuedion-cookie' ); ?>
									</label>
									<p class="description">
										<?php echo esc_html__( 'Off by default. When on, the visitor\'s browser loads the thumbnail image from i.ytimg.com (Google) before the visitor gives consent, so Google receives the visitor\'s IP address. Other embeds never show a thumbnail before consent.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Reload on Revoke', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-reload-on-revoke">
										<input type="checkbox" name="reload_on_revoke" id="tdcc-reload-on-revoke" value="1" <?php checked( $reload_on_revoke ); ?>>
										<?php echo esc_html__( 'Reload page when visitor revokes consent (purges third-party tracking scripts from browser memory).', 'tuedion-cookie' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Uninstall Cleanup', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-clean-uninstall">
										<input type="checkbox" name="clean_on_uninstall" id="tdcc-clean-uninstall" value="1" <?php checked( $clean_on_uninstall ); ?>>
										<?php echo esc_html__( 'Completely remove all settings and database tables when plugin is uninstalled.', 'tuedion-cookie' ); ?>
									</label>
									<p class="description">
										<?php echo esc_html__( 'If unchecked, your settings and the consent log table stay in the database after the plugin is deleted. The automatic deletion of old log records stops at that moment, so delete the log yourself when you no longer need it.', 'tuedion-cookie' ); ?>
									</p>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php echo esc_html__( 'Diagnostics / Debug', 'tuedion-cookie' ); ?></th>
								<td>
									<label for="tdcc-debug-mode">
										<input type="checkbox" name="debug_mode" id="tdcc-debug-mode" value="1" <?php checked( $debug_mode ); ?>>
										<?php echo esc_html__( 'Enable console debugging for consent lifecycle and GCM v2 events.', 'tuedion-cookie' ); ?>
									</label>
								</td>
							</tr>
						</tbody>
					</table>
				</div>

				<p class="submit">
					<input type="submit" name="tuedion_cookie_save" class="button button-primary" value="<?php echo esc_attr__( 'Save Settings', 'tuedion-cookie' ); ?>">
				</p>
			</form>

			<!-- Translation Import Form -->
			<div class="tdcc-card">
				<h2><?php echo esc_html__( 'Import Custom Translations', 'tuedion-cookie' ); ?></h2>
				<p class="description">
					<?php echo esc_html__( 'Paste JSON translation dictionary to override or add custom translations.', 'tuedion-cookie' ); ?>
				</p>
				<form method="post" action="">
					<?php wp_nonce_field( 'tuedion_cookie_import_nonce', 'tuedion_cookie_nonce' ); ?>
					<p>
						<textarea name="translation_json" rows="6" class="large-text code" placeholder='{"de": {"consentModal": {"title": "..."}}}'></textarea>
					</p>
					<p class="tdcc-translations-actions">
						<input type="submit" name="tuedion_cookie_import_translations" class="button button-secondary" value="<?php echo esc_attr__( 'Import JSON Translations', 'tuedion-cookie' ); ?>">
						<input type="submit" name="tuedion_cookie_reset_translations" class="button button-secondary tdcc-btn-reset-translations" value="<?php echo esc_attr__( 'Reset Custom Translations to Defaults', 'tuedion-cookie' ); ?>">
					</p>
				</form>
			</div>
		</div>
		<?php
	}
}
