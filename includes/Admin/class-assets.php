<?php
/**
 * Assets class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Admin;

use Tuedion\CookieConsent\I18n\Language_Packs;
use Tuedion\CookieConsent\I18n\Translation_Manager;
use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Theme_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads the admin CSS and JavaScript on the plugin screens.
 */
final class Assets {

	/**
	 * Add the admin_enqueue_scripts hook.
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_admin_assets' ) );
	}

	/**
	 * Enqueue the admin CSS and JavaScript on the plugin screens only.
	 *
	 * @param string $hook_suffix Hook suffix of the current admin screen.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		// Strictly scoped enqueue: only load on Tuedion Cookie admin screens.
		if ( ! str_contains( $hook_suffix, 'tuedion-cookie' ) ) {
			return;
		}

		$css_ver = file_exists( TUEDION_COOKIE_PATH . 'assets/admin/css/admin.css' )
			? (string) filemtime( TUEDION_COOKIE_PATH . 'assets/admin/css/admin.css' )
			: TUEDION_COOKIE_VERSION;

		$js_ver = file_exists( TUEDION_COOKIE_PATH . 'assets/admin/js/admin.js' )
			? (string) filemtime( TUEDION_COOKIE_PATH . 'assets/admin/js/admin.js' )
			: TUEDION_COOKIE_VERSION;

		wp_enqueue_style(
			'tuedion-cookie-admin',
			TUEDION_COOKIE_URL . 'assets/admin/css/admin.css',
			array(),
			$css_ver
		);

		wp_enqueue_script(
			'tuedion-cookie-admin',
			TUEDION_COOKIE_URL . 'assets/admin/js/admin.js',
			array( 'jquery' ),
			$js_ver,
			true
		);

		wp_localize_script(
			'tuedion-cookie-admin',
			'tuedionCookieAdminData',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'tuedion_cookie_admin_nonce' ),
				'themePresets' => Theme_Manager::get_presets(),
				'previewTexts' => str_contains( $hook_suffix, 'tuedion-cookie-experience' ) ? self::get_preview_texts() : array(),
				'strings'      => array(
					'saving'            => esc_html__( 'Saving...', 'tuedion-cookie' ),
					'saved'             => esc_html__( 'Settings saved successfully.', 'tuedion-cookie' ),
					'error'             => esc_html__( 'An error occurred. Please try again.', 'tuedion-cookie' ),
					'adding'            => esc_html__( 'Adding...', 'tuedion-cookie' ),
					'inPreferences'     => esc_html__( 'In Preferences', 'tuedion-cookie' ),
					'configuredInPrefs' => esc_html__( 'Configured in Preferences', 'tuedion-cookie' ),
					'deleting'          => esc_html__( 'Deleting...', 'tuedion-cookie' ),
					'deleted'           => esc_html__( 'Service removed from cookie preferences.', 'tuedion-cookie' ),
					'deleteConfirm'     => esc_html__( 'Delete this service?', 'tuedion-cookie' ),
					'delete'            => esc_html__( 'Delete', 'tuedion-cookie' ),
					'syncing'           => esc_html__( 'Syncing services...', 'tuedion-cookie' ),
					'syncSuccess'       => esc_html__( 'Detected services synchronized to preferences.', 'tuedion-cookie' ),
					'noServices'        => esc_html__( 'No granular services defined yet. Trackers will be governed at category level.', 'tuedion-cookie' ),
					'addService'        => esc_html__( '+ Add Service', 'tuedion-cookie' ),
					'addToPreferences'  => esc_html__( '+ Add to Preferences', 'tuedion-cookie' ),
				),
			)
		);

		if ( str_contains( $hook_suffix, 'tuedion-cookie-categories' ) ) {
			$scanner_js_path = TUEDION_COOKIE_PATH . 'assets/admin/js/cookie-scanner.js';
			$scanner_ver     = file_exists( $scanner_js_path )
				? (string) filemtime( $scanner_js_path )
				: TUEDION_COOKIE_VERSION;

			wp_enqueue_script(
				'tuedion-cookie-scanner',
				TUEDION_COOKIE_URL . 'assets/admin/js/cookie-scanner.js',
				array( 'tuedion-cookie-admin' ),
				$scanner_ver,
				true
			);

			$settings           = Repository::get_settings();
			$configured_targets = (array) ( $settings['scanner']['scan_targets'] ?? array( 'home', 'page', 'post' ) );
			$available_types    = \Tuedion\CookieConsent\Diagnostics\Cookie_Scanner::get_available_post_types();

			wp_localize_script(
				'tuedion-cookie-scanner',
				'tdccScannerConfig',
				array(
					'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
					'nonce'          => wp_create_nonce( 'tuedion_scanner_action' ),
					'configuredKeys' => $configured_targets,
					'availableTypes' => $available_types,
					'strings'        => array(
						'scanningPages'     => esc_html__( 'Scanning pages...', 'tuedion-cookie' ),
						'analyzingResults'  => esc_html__( 'Analyzing results...', 'tuedion-cookie' ),
						'scanComplete'      => esc_html__( 'Scan complete! Updating preferences...', 'tuedion-cookie' ),
						'timeoutError'      => esc_html__( 'Scan timed out. Please try again.', 'tuedion-cookie' ),
						/* translators: %d: Number of pages */
						'pagesSkipped'      => esc_html__( '%d page(s) did not answer and were skipped.', 'tuedion-cookie' ),
						'networkError'      => esc_html__( 'Network error during scan processing.', 'tuedion-cookie' ),
						'genericError'      => esc_html__( 'Error occurred during scan.', 'tuedion-cookie' ),
						'noAjaxUrl'         => esc_html__( 'The address of the WordPress AJAX endpoint is missing. Reload the page.', 'tuedion-cookie' ),
						'noTargetsSelected' => esc_html__( 'Please select at least one page or post type to scan.', 'tuedion-cookie' ),
						'confirmReset'      => esc_html__( 'Are you sure you want to clear all discovered cookies, scanned services, and scan history?', 'tuedion-cookie' ),
						'resetSuccess'      => esc_html__( 'All scan findings, cookies, and history cleared successfully.', 'tuedion-cookie' ),
						'clearingScan'      => esc_html__( 'Clearing scan results...', 'tuedion-cookie' ),
						'resetError'        => esc_html__( 'Failed to clear scan results.', 'tuedion-cookie' ),
					),
				)
			);
		}
	}
	/**
	 * Get the banner texts of this site as plain text, for the live preview.
	 *
	 * The sources are those of Compiler::compile(). The compiled configuration itself does not fit: it has no
	 * text for a button that the settings hide, and compiling writes the cache of the public pages.
	 *
	 * @return array<string, array<string, string>> Texts by language, with the keys that admin.js uses.
	 */
	public static function get_preview_texts(): array {
		$settings = Repository::get_settings();
		$packs    = Language_Packs::get_all( (array) ( $settings['categories'] ?? array() ) );
		foreach ( (array) get_option( Translation_Manager::CUSTOM_TRANSLATIONS_OPTION, array() ) as $code => $pack ) {
			if ( is_array( $pack ) ) {
				$packs[ $code ] = array_replace_recursive( $packs[ $code ] ?? array(), $pack );
			}
		}
		/** This filter is documented in includes/Settings/class-compiler.php */
		$packs = (array) apply_filters( 'tuedion_cookie_translations', $packs, $settings );

		$texts = array();
		foreach ( array( 'en', 'tr' ) as $code ) {
			$banner = $packs[ $code ]['consentModal'] ?? array();
			$window = $packs[ $code ]['preferencesModal'] ?? array();
			$found  = array(
				'bannerTitle' => $banner['title'] ?? '',
				'bannerDesc'  => $banner['description'] ?? '',
				'acceptAll'   => $banner['acceptAllBtn'] ?? '',
				'reject'      => $banner['acceptNecessaryBtn'] ?? '',
				'manage'      => $banner['showPreferencesBtn'] ?? '',
				'prefTitle'   => $window['title'] ?? '',
				'prefDesc'    => $window['sections'][0]['description'] ?? '',
				'prefSave'    => $window['savePreferencesBtn'] ?? '',
			);
			foreach ( $window['sections'] ?? array() as $section ) {
				$found[ 'cat' . ucfirst( (string) ( $section['linkedCategory'] ?? '' ) ) ] = $section['title'] ?? '';
			}
			foreach ( $found as $key => $text ) {
				$found[ $key ] = html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
			$texts[ $code ] = array_filter( $found );
		}
		return $texts;
	}
}
