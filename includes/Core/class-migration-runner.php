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
	 * Set for one day after a failed table change, so that not every request tries it again.
	 */
	private const RETRY_TRANSIENT = 'tdcc_migration_failed';

	/**
	 * Initial installation runner.
	 */
	public static function install(): void {
		$current_version = get_option( Schema::SCHEMA_VERSION_OPTION );
		delete_transient( self::RETRY_TRANSIENT );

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
	 *
	 * After an update, the first requests of a busy site arrive at the same time. The settings lock lets
	 * one of them migrate. The others do not wait, so a slow or broken migration does not slow the site
	 * down. Code that needs a new table column must therefore also work without it. When the migrating
	 * request dies, the lock ends after 30 seconds and the next request migrates. Each step stores its
	 * version, so a later attempt does not repeat the steps that are done.
	 */
	public static function check_and_migrate(): void {
		if ( ! self::needs_migration() || get_transient( self::RETRY_TRANSIENT ) || ! Repository::lock_settings( 0 ) ) {
			return;
		}

		// The version that this request read can be older than the one in the database.
		wp_cache_delete( Schema::SCHEMA_VERSION_OPTION, 'options' );
		if ( self::needs_migration() ) {
			self::run_migrations( (string) get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' ) );
		}

		Repository::unlock_settings();
	}

	/**
	 * Check whether the stored schema version is older than the code.
	 */
	private static function needs_migration(): bool {
		$installed_version = (string) get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' );
		return version_compare( $installed_version, TUEDION_COOKIE_SCHEMA_VERSION, '<' );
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
				Repository::write_settings( $settings );
			}
			update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.1' );
		}

		// 1.0.2 (plugin 1.6.0): stop writing WP Rocket settings and remove the entries older versions wrote.
		if ( version_compare( $from_version, '1.0.2', '<' ) ) {
			Cache_Compatibility::remove_legacy_wp_rocket_exclusions();

			// Privacy fix: before 1.6.0, a click on a video or map placeholder stored consent for the whole
			// marketing category. A new consent revision makes CookieConsent ask every visitor once again.
			// write_settings() also clears the compiled configuration and the page caches.
			$settings             = Repository::get_settings();
			$settings['revision'] = max( 1, (int) ( $settings['revision'] ?? 1 ) ) + 1;
			Repository::write_settings( $settings );
			update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.2' );
		}

		// 1.0.3 (plugin 1.6.1): the consent log table gets the "verified" column. dbDelta() keeps the records.
		if ( version_compare( $from_version, '1.0.3', '<' ) ) {
			if ( ! Consent_Log_Table::install() ) {
				set_transient( self::RETRY_TRANSIENT, true, DAY_IN_SECONDS );
				return;
			}
			Consent_Log_Table::adapt_limit_to_stored_rows();
			update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.3' );
		}
	}
}
