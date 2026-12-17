<?php
/**
 * Migration_Runner class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

use Tuedion\CookieConsent\Diagnostics\Cookie_Scanner;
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
	 * Newest schema version that a request of a visitor installs. Later versions change the log table. On an
	 * old database server that takes long for a large table, and the page of the visitor would wait for it.
	 */
	private const VISITOR_SCHEMA_VERSION = '1.0.2';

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
	 * version, so a later attempt does not repeat the steps that are done. Table changes run only in
	 * admin screens, scheduled tasks and WP-CLI.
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
	 * Check whether the stored schema version is older than the version that this request may install.
	 */
	private static function needs_migration(): bool {
		$installed_version = (string) get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' );
		return version_compare( $installed_version, self::may_change_tables() ? TUEDION_COOKIE_SCHEMA_VERSION : self::VISITOR_SCHEMA_VERSION, '<' );
	}

	/**
	 * Check whether this request may change a database table. No visitor waits for such a request.
	 */
	private static function may_change_tables(): bool {
		return wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI ) || ( is_admin() && ! wp_doing_ajax() );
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

		// 1.0.2 (plugin 1.6.0): ask every visitor for consent once again.
		if ( version_compare( $from_version, '1.0.2', '<' ) ) {
			// Privacy fix: before 1.6.0, a click on a video or map placeholder stored consent for the whole
			// marketing category. A new consent revision makes CookieConsent ask every visitor once again.
			// write_settings() also clears the compiled configuration and the page caches.
			$settings             = Repository::get_settings();
			$settings['revision'] = max( 1, (int) ( $settings['revision'] ?? 1 ) ) + 1;
			Repository::write_settings( $settings );
			update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.2' );
		}

		// 1.0.3 (plugin 1.6.1): the consent log table gets the "verified" column. dbDelta() keeps the records.
		if ( version_compare( $from_version, '1.0.3', '<' ) && self::may_change_tables() && Consent_Log_Table::lock_changes() ) {
			if ( Consent_Log_Table::install() ) {
				update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.3' );
			} else {
				set_transient( self::RETRY_TRANSIENT, true, DAY_IN_SECONDS );
			}
			Consent_Log_Table::unlock_changes();
		}

		// 1.0.4 (plugin 1.6.2): the interval of the monthly scan has the name "tdcc_monthly", before it was "monthly".
		// Without this step WordPress would not plan the next scan. It needs a successful 1.0.3 step.
		if ( '1.0.3' === get_option( Schema::SCHEMA_VERSION_OPTION ) ) {
			// On "init" the interval is registered and translations are allowed. wp-cron.php reads its tasks later.
			add_action( 'init', array( Cookie_Scanner::class, 'sync_cron_from_settings' ), 10, 0 );
			update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.4' );
		}
	}
}
