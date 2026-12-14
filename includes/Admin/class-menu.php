<?php
/**
 * Menu class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Admin;

use Tuedion\CookieConsent\Admin\Pages\Dashboard_Page;
use Tuedion\CookieConsent\Admin\Pages\Experience_Page;
use Tuedion\CookieConsent\Admin\Pages\Categories_Page;
use Tuedion\CookieConsent\Admin\Pages\Settings_Page;
use Tuedion\CookieConsent\Admin\Pages\Diagnostics_Page;
use Tuedion\CookieConsent\Admin\Pages\About_Page;
use Tuedion\CookieConsent\Admin\Pages\Consent_Logs_Page;
use Tuedion\CookieConsent\Admin\Pages\Wizard_Page;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the plugin admin menu and the admin-post export handlers.
 */
final class Menu {

	public const MENU_SLUG  = 'tuedion-cookie';
	public const CAPABILITY = 'manage_options';

	/**
	 * Register the admin menu hook and the admin-post export handlers.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_admin_menu' ) );

		// Register clean admin-post export handlers.
		add_action( 'admin_post_tdcc_export_logs_csv', array( Consent_Logs_Page::class, 'handle_export_post' ) );
		add_action( 'admin_post_tdcc_export_translations', array( Settings_Page::class, 'handle_export_post' ) );
		add_action( 'admin_post_tdcc_export_support_report', array( Diagnostics_Page::class, 'handle_export_post' ) );
	}

	/**
	 * Add the top-level menu, its submenu pages and the hidden wizard page.
	 */
	public static function add_admin_menu(): void {
		// Top-level menu.
		add_menu_page(
			__( 'Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Tuedion Cookie', 'tuedion-cookie' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( Dashboard_Page::class, 'render' ),
			'dashicons-shield-alt',
			80
		);

		// Submenu: Dashboard.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Dashboard', 'tuedion-cookie' ),
			self::CAPABILITY,
			self::MENU_SLUG,
			array( Dashboard_Page::class, 'render' )
		);

		// Submenu: Experience & Live Editor.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Experience & Preview — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Experience & Preview', 'tuedion-cookie' ),
			self::CAPABILITY,
			'tuedion-cookie-experience',
			array( Experience_Page::class, 'render' )
		);

		// Submenu: Categories & Services.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Categories & Services — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Categories & Services', 'tuedion-cookie' ),
			self::CAPABILITY,
			'tuedion-cookie-categories',
			array( Categories_Page::class, 'render' )
		);

		// Submenu: Settings.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Settings — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Settings', 'tuedion-cookie' ),
			self::CAPABILITY,
			'tuedion-cookie-settings',
			array( Settings_Page::class, 'render' )
		);

		// Submenu: Consent Logs.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Consent Logs — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Consent Logs', 'tuedion-cookie' ),
			self::CAPABILITY,
			'tuedion-cookie-logs',
			array( Consent_Logs_Page::class, 'render' )
		);

		// Submenu: Diagnostics.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Diagnostics — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Diagnostics', 'tuedion-cookie' ),
			self::CAPABILITY,
			'tuedion-cookie-diagnostics',
			array( Diagnostics_Page::class, 'render' )
		);

		// Submenu: About & Licenses.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'About & Licenses — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'About & Licenses', 'tuedion-cookie' ),
			self::CAPABILITY,
			'tuedion-cookie-about',
			array( About_Page::class, 'render' )
		);

		// Hidden Submenu: Quick Setup Wizard. An empty parent slug keeps it out of the menu.
		$wizard_hook = add_submenu_page(
			'',
			__( 'Setup Wizard — Tuedion Cookie', 'tuedion-cookie' ),
			__( 'Setup Wizard', 'tuedion-cookie' ),
			self::CAPABILITY,
			'tuedion-cookie-wizard',
			array( Wizard_Page::class, 'render' )
		);

		// WordPress cannot find the title of a page that is not in the menu. Set it before the admin header prints it.
		if ( is_string( $wizard_hook ) && '' !== $wizard_hook ) {
			add_action(
				'load-' . $wizard_hook,
				static function (): void {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads $title in admin-header.php before any filter; for a page with no menu entry it is null, which gives a strip_tags() deprecation notice.
					$GLOBALS['title'] = __( 'Setup Wizard — Tuedion Cookie', 'tuedion-cookie' );
				}
			);
		}
	}
}
