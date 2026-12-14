<?php
/**
 * Requirements class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks the minimum PHP and WordPress versions.
 */
final class Requirements {

	/**
	 * Check the PHP and WordPress versions. When one is too old, show an admin notice.
	 *
	 * @return bool True when both versions are supported.
	 */
	public static function check(): bool {
		$php_satisfied = version_compare( PHP_VERSION, TUEDION_COOKIE_MIN_PHP, '>=' );
		$wp_satisfied  = version_compare( get_bloginfo( 'version' ), TUEDION_COOKIE_MIN_WP, '>=' );

		if ( $php_satisfied && $wp_satisfied ) {
			return true;
		}

		add_action(
			'admin_notices',
			static function () use ( $php_satisfied, $wp_satisfied ): void {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}

				$messages = array();
				if ( ! $php_satisfied ) {
					$messages[] = sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
						esc_html__( 'Tuedion Cookie requires PHP version %1$s or higher. Your server is running PHP %2$s.', 'tuedion-cookie' ),
						TUEDION_COOKIE_MIN_PHP,
						PHP_VERSION
					);
				}

				if ( ! $wp_satisfied ) {
					$messages[] = sprintf(
					/* translators: 1: required WordPress version, 2: current WordPress version */
						esc_html__( 'Tuedion Cookie requires WordPress version %1$s or higher. Your site is running WordPress %2$s.', 'tuedion-cookie' ),
						TUEDION_COOKIE_MIN_WP,
						get_bloginfo( 'version' )
					);
				}

				printf(
					'<div class="notice notice-error"><p><strong>%s:</strong> %s</p></div>',
					esc_html__( 'Tuedion Cookie Error', 'tuedion-cookie' ),
					implode( ' ', array_map( 'esc_html', $messages ) )
				);
			}
		);

		return false;
	}
}
