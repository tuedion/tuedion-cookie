<?php
/**
 * Migration_Runner class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

use Tuedion\CookieConsent\Integrations\Cache_Compatibility;
use Tuedion\CookieConsent\Logs\Consent_Log_Table;
use Tuedion\CookieConsent\Settings\Schema;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Installs the default data and runs the schema migrations.
 */
final class Migration_Runner {

	/**
	 * Initial installation runner.
	 */
	public static function install(): void {
		$current_version = get_option( Schema::SCHEMA_VERSION_OPTION );

		Consent_Log_Table::install();

		if ( false === $current_version ) {
			Repository::initialize_defaults();
			add_option( Schema::SCHEMA_VERSION_OPTION, TUEDION_COOKIE_SCHEMA_VERSION, '', 'no' );
			add_option( 'tuedion_cookie_activated_at', current_time( 'mysql' ), '', 'no' );
			// A site may still hold entries from an old version that was deleted without its data.
			Cache_Compatibility::remove_legacy_wp_rocket_exclusions();
		} else {
			self::check_and_migrate();
		}
	}

	/**
	 * Check current installed version against code schema version and migrate if needed.
	 */
	public static function check_and_migrate(): void {
		$installed_version = get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' );

		if ( version_compare( (string) $installed_version, TUEDION_COOKIE_SCHEMA_VERSION, '<' ) ) {
			self::run_migrations( (string) $installed_version );
			update_option( Schema::SCHEMA_VERSION_OPTION, TUEDION_COOKIE_SCHEMA_VERSION );
		}
	}

	/**
	 * Sequential migration executor.
	 *
	 * @param string $from_version Schema version stored before the update.
	 */
	private static function run_migrations( string $from_version ): void {
		if ( version_compare( $from_version, '1.0.1', '<' ) ) {
			$settings = Repository::get_settings();
			if ( ( $settings['languages']['auto_detect'] ?? '' ) === 'browser' ) {
				$settings['languages']['auto_detect'] = 'document';
				Repository::update_settings( $settings );
			}
		}

		// 1.0.2 (plugin 1.6.0): stop writing WP Rocket settings and remove the entries older versions wrote.
		if ( version_compare( $from_version, '1.0.2', '<' ) ) {
			Cache_Compatibility::remove_legacy_wp_rocket_exclusions();

			// Privacy fix: before 1.6.0, a click on a video or map placeholder stored consent for the whole
			// marketing category. A new consent revision makes CookieConsent ask every visitor once again.
			// update_settings() also clears the compiled configuration and the page caches.
			$settings             = Repository::get_settings();
			$settings['revision'] = max( 1, (int) ( $settings['revision'] ?? 1 ) ) + 1;
			Repository::update_settings( $settings );
		}

		// 1.0.3 (plugin 1.6.1): the consent log table gets the "verified" column. dbDelta() keeps the records.
		if ( version_compare( $from_version, '1.0.3', '<' ) ) {
			Consent_Log_Table::install();
		}
	}
}
