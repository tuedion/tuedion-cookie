<?php

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

use Tuedion\CookieConsent\Integrations\Cache_Compatibility;
use Tuedion\CookieConsent\Settings\Schema;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Migration_Runner {

	/**
	 * Initial installation runner.
	 */
	public static function install(): void {
		$current_version = get_option( Schema::SCHEMA_VERSION_OPTION );

		\Tuedion\CookieConsent\Logs\Consent_Log_Table::install();

		if ( $current_version === false ) {
			Repository::initializeDefaults();
			add_option( Schema::SCHEMA_VERSION_OPTION, TUEDION_COOKIE_SCHEMA_VERSION, '', 'no' );
			add_option( 'tuedion_cookie_activated_at', current_time( 'mysql' ), '', 'no' );
			// A site may still hold entries from an old version that was deleted without its data.
			Cache_Compatibility::removeLegacyWpRocketExclusions();
		} else {
			self::checkAndMigrate();
		}
	}

	/**
	 * Check current installed version against code schema version and migrate if needed.
	 */
	public static function checkAndMigrate(): void {
		$installed_version = get_option( Schema::SCHEMA_VERSION_OPTION, '0.0.0' );

		if ( version_compare( (string) $installed_version, TUEDION_COOKIE_SCHEMA_VERSION, '<' ) ) {
			self::runMigrations( (string) $installed_version );
			update_option( Schema::SCHEMA_VERSION_OPTION, TUEDION_COOKIE_SCHEMA_VERSION );
		}
	}

	/**
	 * Sequential migration executor.
	 */
	private static function runMigrations( string $from_version ): void {
		if ( version_compare( $from_version, '1.0.1', '<' ) ) {
			$settings = Repository::getSettings();
			if ( ( $settings['languages']['auto_detect'] ?? '' ) === 'browser' ) {
				$settings['languages']['auto_detect'] = 'document';
				Repository::updateSettings( $settings );
			}
		}

		// 1.0.2 (plugin 1.6.0): stop writing WP Rocket settings and remove the entries older versions wrote.
		if ( version_compare( $from_version, '1.0.2', '<' ) ) {
			Cache_Compatibility::removeLegacyWpRocketExclusions();
		}
	}
}
