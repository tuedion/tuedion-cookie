<?php
/**
 * Activator class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs on plugin activation and when a new site is added to a network.
 */
final class Activator {

	public const REDIRECT_TRANSIENT = 'tuedion_cookie_activation_redirect';

	/**
	 * Install or migrate the plugin data on this site, or on every site of the network.
	 *
	 * @param bool $network_wide Optional. Whether the plugin is network activated. Default false.
	 */
	public static function activate( bool $network_wide = false ): void {
		if ( ! Requirements::check() ) {
			return;
		}

		if ( is_multisite() && $network_wide ) {
			// 'number' => 0 removes the default limit of 100 sites.
			$blog_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $blog_ids as $b_id ) {
				switch_to_blog( (int) $b_id );
				Migration_Runner::install();
				restore_current_blog();
			}
		} else {
			Migration_Runner::install();

			// Queue a transient for smooth onboarding redirect to setup wizard.
			set_transient( self::REDIRECT_TRANSIENT, true, 60 );
		}
	}

	/**
	 * Install the plugin data on a new site of the network, when the plugin is active for the whole network.
	 * A plugin that is active on single sites installs its data when the new site activates it.
	 *
	 * @param mixed $new_site The new site (WP_Site). Other values are ignored.
	 */
	public static function on_new_site_created( mixed $new_site ): void {
		if ( ! is_object( $new_site ) || ! isset( $new_site->blog_id ) ) {
			return;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( TUEDION_COOKIE_FILE ) ) ) {
			return;
		}

		switch_to_blog( (int) $new_site->blog_id );
		Migration_Runner::install();
		restore_current_blog();
	}

	/**
	 * Redirect to setup wizard immediately after standard single-plugin activation.
	 * Guarded against redirect loops, multisite network activation, bulk activation, AJAX, and CLI.
	 */
	public static function handle_activation_redirect(): void {
		if ( ! get_transient( self::REDIRECT_TRANSIENT ) ) {
			return;
		}

		// Avoid loop if already on wizard page.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check for activation redirect.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : '';
		if ( 'tuedion-cookie-wizard' === $page ) {
			delete_transient( self::REDIRECT_TRANSIENT );
			return;
		}

		// Do not redirect on multisite network activation or bulk activation.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check for activation redirect.
		if ( is_network_admin() || isset( $_GET['activate-multi'] ) ) {
			delete_transient( self::REDIRECT_TRANSIENT );
			return;
		}

		// Do not redirect during AJAX, REST, or WP-CLI/Cron requests.
		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		// Only redirect administrators.
		if ( ! current_user_can( 'manage_options' ) ) {
			delete_transient( self::REDIRECT_TRANSIENT );
			return;
		}

		delete_transient( self::REDIRECT_TRANSIENT );

		$wizard_url = admin_url( 'admin.php?page=tuedion-cookie-wizard' );

		if ( ! headers_sent() ) {
			wp_safe_redirect( $wizard_url );
			exit;
		}
	}
}
