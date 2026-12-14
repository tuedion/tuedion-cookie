<?php
/**
 * Admin_Bar_Debugger class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress Admin Bar Quick Debugger.
 * Provides immediate consent state inspection, preference trigger, and reset tool
 * directly in the top toolbar for administrators.
 */
final class Admin_Bar_Debugger {

	/**
	 * Register the admin bar node and the consent reset script.
	 */
	public static function register(): void {
		add_action( 'admin_bar_menu', array( self::class, 'add_admin_bar_menu' ), 100 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_reset_script' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_reset_script' ) );
	}

	/**
	 * Add diagnostic nodes to admin bar.
	 *
	 * @param \WP_Admin_Bar $admin_bar Admin bar object.
	 */
	public static function add_admin_bar_menu( \WP_Admin_Bar $admin_bar ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$consent = Consent_State_Inspector::inspect();
		if ( $consent['has_cookie'] ) {
			/* translators: %s: Comma-separated list of accepted categories */
			$status_text = sprintf( __( 'Consent: %s', 'tuedion-cookie' ), implode( ', ', $consent['accepted_categories'] ) );
		} else {
			$status_text = __( 'Consent: Not Set / Pending', 'tuedion-cookie' );
		}

		$root_id = 'tuedion-cookie-debug';

		// 1. Root Node
		$admin_bar->add_node(
			array(
				'id'    => $root_id,
				'title' => '<span class="ab-icon dashicons dashicons-shield-alt" style="margin-top:2px;"></span> ' . esc_html( $status_text ),
				'href'  => admin_url( 'admin.php?page=tuedion-cookie-diagnostics' ),
			)
		);

		// 2. Subnode: UUID
		if ( $consent['has_cookie'] && ! empty( $consent['consent_uuid'] ) ) {
			/* translators: %s: Truncated consent UUID */
			$uuid_title = sprintf( __( 'UUID: %s', 'tuedion-cookie' ), substr( $consent['consent_uuid'], 0, 16 ) . '...' );
			$admin_bar->add_node(
				array(
					'parent' => $root_id,
					'id'     => $root_id . '-uuid',
					'title'  => esc_html( $uuid_title ),
					'href'   => admin_url( 'admin.php?page=tuedion-cookie-logs&s=' . rawurlencode( $consent['consent_uuid'] ) ),
				)
			);
		}

		// 3. Subnode: Revision
		if ( $consent['has_cookie'] ) {
			/* translators: %d: Policy revision number */
			$rev_title = sprintf( __( 'Policy Revision: v%d', 'tuedion-cookie' ), $consent['revision'] );
			$admin_bar->add_node(
				array(
					'parent' => $root_id,
					'id'     => $root_id . '-revision',
					'title'  => $rev_title,
					'href'   => admin_url( 'admin.php?page=tuedion-cookie-diagnostics' ),
				)
			);
		}

		// 4. Subnode: Open Preferences
		$admin_bar->add_node(
			array(
				'parent' => $root_id,
				'id'     => $root_id . '-open-pref',
				'title'  => __( 'Open Preferences Modal', 'tuedion-cookie' ),
				'href'   => '#',
				'meta'   => array(
					'onclick' => 'if(window.CookieConsent){window.CookieConsent.showPreferences();return false;}',
				),
			)
		);

		// 5. Subnode: Reset Cookie
		$admin_bar->add_node(
			array(
				'parent' => $root_id,
				'id'     => $root_id . '-reset',
				'title'  => __( 'Clear Consent Cookie & Reload', 'tuedion-cookie' ),
				'href'   => '#',
				'meta'   => array(
					'onclick' => 'document.cookie="cc_cookie=; Max-Age=-99999999; path=/;"; window.location.reload(); return false;',
				),
			)
		);

		// 6. Subnode: Go to Diagnostics
		$admin_bar->add_node(
			array(
				'parent' => $root_id,
				'id'     => $root_id . '-diagnostics',
				'title'  => __( 'Go to Full Diagnostics & Report &rarr;', 'tuedion-cookie' ),
				'href'   => admin_url( 'admin.php?page=tuedion-cookie-diagnostics' ),
			)
		);
	}

	/**
	 * Enqueue minimal helper script if needed.
	 */
	public static function enqueue_reset_script(): void {
		// Admin bar handles inline clicks safely when admin bar is showing.
	}
}
