<?php
/**
 * Migration_Runner class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

use Tuedion\CookieConsent\Consent\Cookie_Rules;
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
	 * Set for one hour after a failed step, so that not every request tries it again.
	 */
	private const RETRY_TRANSIENT = 'tdcc_migration_failed_' . self::VISITOR_SCHEMA_VERSION;

	/**
	 * Newest schema version that a request of a visitor installs. Later versions change the log table. On an
	 * old database server that takes long for a large table, and the page of the visitor would wait for it.
	 */
	private const VISITOR_SCHEMA_VERSION = '1.0.6';

	/**
	 * Install the plugin data at activation.
	 *
	 * The stored version must never be newer than the steps that are really done. A new installation has no
	 * old settings to convert, so it starts at the last step before the log table. An older installation
	 * goes back to that step, because its table can be missing, for example after a restored backup. Only
	 * check_and_migrate() stores a newer version, and only after it has found the table in the database.
	 */
	public static function install(): void {
		$stored_version = get_option( Schema::SCHEMA_VERSION_OPTION );
		delete_transient( self::RETRY_TRANSIENT );

		if ( false === $stored_version ) {
			Repository::initialize_defaults();
			add_option( Schema::SCHEMA_VERSION_OPTION, self::VISITOR_SCHEMA_VERSION, '', 'no' );
			add_option( 'tuedion_cookie_activated_at', current_time( 'mysql' ), '', 'no' );
		} elseif ( version_compare( (string) $stored_version, self::VISITOR_SCHEMA_VERSION, '>' ) ) {
			update_option( Schema::SCHEMA_VERSION_OPTION, self::VISITOR_SCHEMA_VERSION );
		}

		self::check_and_migrate( true );
	}

	/**
	 * Check current installed version against code schema version and migrate if needed.
	 *
	 * After an update, the first requests of a busy site arrive at the same time. The settings lock lets
	 * one of them migrate. The others do not wait, so a slow or broken migration does not slow the site
	 * down. Code that needs the log table or a new column must therefore also work without it. When the
	 * migrating request dies, the lock ends after 30 seconds and the next request migrates. Each step
	 * stores its version only after it succeeded, so a later attempt continues at the step that failed.
	 * Table changes run only at activation, in admin screens, scheduled tasks and WP-CLI.
	 *
	 * @param bool $is_activation Optional. Whether the plugin is being activated. Default false.
	 */
	public static function check_and_migrate( bool $is_activation = false ): void {
		$may_change_tables = $is_activation || self::may_change_tables();
		if ( ! self::needs_migration( $may_change_tables ) || get_transient( self::RETRY_TRANSIENT ) || ! Repository::lock_settings( 0 ) ) {
			return;
		}

		// The version that this request read can be older than the one in the database.
		wp_cache_delete( Schema::SCHEMA_VERSION_OPTION, 'options' );
		if ( self::needs_migration( $may_change_tables ) && ! self::run_migrations( (string) get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' ), $may_change_tables ) ) {
			set_transient( self::RETRY_TRANSIENT, true, HOUR_IN_SECONDS );
		}

		Repository::unlock_settings();
	}

	/**
	 * Check whether the stored schema version is older than the version that this request may install.
	 *
	 * @param bool $may_change_tables Whether this request may change a database table.
	 */
	private static function needs_migration( bool $may_change_tables ): bool {
		$installed_version = (string) get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' );
		return version_compare( $installed_version, $may_change_tables ? TUEDION_COOKIE_SCHEMA_VERSION : self::VISITOR_SCHEMA_VERSION, '<' );
	}

	/**
	 * Whether step 1.0.6 is still open. check_and_migrate() has read the version before, so this needs no query.
	 */
	public static function is_embed_step_open(): bool {
		return version_compare( (string) get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' ), '1.0.6', '<' );
	}

	/**
	 * The settings after step 1.0.6. Until the step is stored, Repository::get_settings() uses this too.
	 *
	 * @param array<string, mixed> $settings Settings as they are stored.
	 * @return array<string, mixed>
	 */
	public static function move_embeds( array $settings ): array {
		$categories = (array) ( $settings['categories'] ?? array() );
		$read_only  = array_column( array_filter( $categories, static fn( $category ): bool => ! empty( $category['readOnly'] ) ), 'id' );
		$others     = array_diff( array_column( $categories, 'id' ), $read_only, array( 'marketing' ) );
		$revision   = max( 1, (int) ( $settings['revision'] ?? 1 ) );
		foreach ( (array) ( $settings['services'] ?? array() ) as $key => $service ) {
			$category = in_array( $service['id'] ?? '', Cookie_Rules::MAIN_EMBEDS, true ) ? $service['category'] ?? '' : '';
			if ( in_array( $category, $read_only, true ) ) {
				$settings['services'][ $key ]['category'] = 'marketing';
			} elseif ( in_array( $category, $others, true ) ) {
				$settings['revision'] = $revision + 1;
			}
		}
		return $settings;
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
	 * @param string $from_version      Schema version stored before the update.
	 * @param bool   $may_change_tables Whether this request may change a database table.
	 * @return bool False when a step failed. The stored version is then the one of the last successful step.
	 */
	private static function run_migrations( string $from_version, bool $may_change_tables ): bool {
		if ( version_compare( $from_version, '1.0.1', '<' ) ) {
			$settings = Repository::get_settings();
			if ( ( $settings['languages']['auto_detect'] ?? '' ) === 'browser' ) {
				$settings['languages']['auto_detect'] = 'document';
				if ( ! Repository::write_settings( $settings ) ) {
					return false;
				}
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
			if ( ! Repository::write_settings( $settings ) ) {
				return false;
			}
			update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.2' );
		}

		// 1.0.6 (plugin 1.6.4): YouTube, Vimeo and Google Maps follow the category that the site owner gave them. Before,
		// marketing opened them. In a category without consent (the first choice of the old form) they would now load at
		// once, so they go to marketing. For any other category, ask every visitor for consent once again.
		if ( version_compare( $from_version, '1.0.6', '<' ) ) {
			$settings = self::move_embeds( Repository::get_settings() );
			if ( Repository::get_settings() !== $settings && ! Repository::write_settings( $settings ) ) {
				return false;
			}
			update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.6' );
		}

		// Another request can be changing the table now. Then a later request does the steps that follow.
		if ( ! $may_change_tables || ! Consent_Log_Table::lock_changes() ) {
			return true;
		}

		// 1.0.3 (plugin 1.6.1): the consent log table gets the "verified" column. dbDelta() keeps the records.
		// 1.0.5 (plugin 1.6.3): check the table once again. Until then a new installation stored the newest version also
		// when the database had refused to create the table.
		$is_table_ready = Consent_Log_Table::install();
		Consent_Log_Table::unlock_changes();
		if ( ! $is_table_ready ) {
			return false;
		}

		// 1.0.4 (plugin 1.6.2): the interval of the monthly scan has the name "tdcc_monthly", before it was "monthly".
		// Without this step WordPress would not plan the next scan. A new activation needs it too.
		if ( version_compare( $from_version, '1.0.7', '<' ) ) {
			if ( did_action( 'init' ) ) {
				// At activation "init" is over, and the plugin has not registered its interval in this request.
				// phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- The interval is 30 days, see Cookie_Scanner::register_cron_intervals().
				add_filter( 'cron_schedules', array( Cookie_Scanner::class, 'register_cron_intervals' ) );
				Cookie_Scanner::sync_cron_from_settings();
			} else {
				// On "init" the interval is registered and translations are allowed. wp-cron.php reads its tasks later.
				add_action( 'init', array( Cookie_Scanner::class, 'sync_cron_from_settings' ), 10, 0 );
			}
		}
		update_option( Schema::SCHEMA_VERSION_OPTION, '1.0.7' );
		return true;
	}
}
