<?php
/**
 * Repository class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the plugin settings option.
 */
final class Repository {

	/**
	 * Settings read in this request, or null before the first read.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cached_settings = null;

	/**
	 * Get full stored settings array merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		if ( null !== self::$cached_settings ) {
			return self::$cached_settings;
		}

		$stored = get_option( Schema::OPTION_NAME, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		// Auto-heal legacy or misaligned category slugs in stored services.
		if ( ! empty( $stored['services'] ) && is_array( $stored['services'] ) ) {
			$healed = false;
			foreach ( $stored['services'] as &$svc ) {
				if ( is_array( $svc ) && isset( $svc['category'] ) ) {
					$cat = (string) $svc['category'];
					if ( 'functional' === $cat ) {
						$svc['category'] = 'functionality';
						$healed          = true;
					} elseif ( 'essential' === $cat || 'strictly-necessary' === $cat ) {
						$svc['category'] = 'necessary';
						$healed          = true;
					} elseif ( 'statistics' === $cat || 'stats' === $cat ) {
						$svc['category'] = 'analytics';
						$healed          = true;
					} elseif ( 'advertising' === $cat || 'ads' === $cat ) {
						$svc['category'] = 'marketing';
						$healed          = true;
					}
				}
			}
			unset( $svc );

			if ( $healed ) {
				update_option( Schema::OPTION_NAME, $stored );
			}
		}

		$defaults          = Defaults::get();
		$stored_categories = isset( $stored['categories'] ) && is_array( $stored['categories'] ) ? array_values( $stored['categories'] ) : null;
		$stored_services   = isset( $stored['services'] ) && is_array( $stored['services'] ) ? array_values( $stored['services'] ) : null;

		$merged = array_replace_recursive( $defaults, $stored );

		// Numerically indexed lists must be replaced as a whole,
		// otherwise deleting a category leaves the trailing default element in place.
		if ( null !== $stored_categories ) {
			$merged['categories'] = $stored_categories;
		}

		// Self-heal: If categories array is somehow empty, force restore defaults.
		if ( empty( $merged['categories'] ) || ! is_array( $merged['categories'] ) ) {
			$merged['categories'] = $defaults['categories'];
		}
		if ( null !== $stored_services ) {
			$merged['services'] = $stored_services;
		}

		self::$cached_settings = $merged;
		return self::$cached_settings;
	}

	/**
	 * Update settings and invalidate runtime caches.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 */
	public static function update_settings( array $settings ): bool {
		// Auto-heal service category aliases before saving.
		if ( ! empty( $settings['services'] ) && is_array( $settings['services'] ) ) {
			foreach ( $settings['services'] as &$svc ) {
				if ( is_array( $svc ) && isset( $svc['category'] ) ) {
					$cat = (string) $svc['category'];
					if ( 'functional' === $cat ) {
						$svc['category'] = 'functionality';
					} elseif ( 'essential' === $cat || 'strictly-necessary' === $cat ) {
						$svc['category'] = 'necessary';
					} elseif ( 'statistics' === $cat || 'stats' === $cat ) {
						$svc['category'] = 'analytics';
					} elseif ( 'advertising' === $cat || 'ads' === $cat ) {
						$svc['category'] = 'marketing';
					}
				}
			}
			unset( $svc );
		}

		$updated               = update_option( Schema::OPTION_NAME, $settings );
		self::$cached_settings = null;
		Compiler::clear_cache();

		// Trigger central action on successful settings save to flush page caches.
		do_action( 'tuedion_cookie_settings_saved', $settings );

		return false !== $updated;
	}

	/**
	 * Initialize defaults if settings option doesn't exist.
	 */
	public static function initialize_defaults(): bool {
		if ( get_option( Schema::OPTION_NAME ) === false ) {
			return add_option( Schema::OPTION_NAME, Defaults::get(), '', 'no' );
		}

		return false;
	}

	/**
	 * Get current plugin status ('enabled', 'draft', 'disabled').
	 */
	public static function get_status(): string {
		$settings = self::get_settings();
		$status   = $settings['status'] ?? Schema::STATUS_DRAFT;

		return in_array( $status, Schema::ALLOWED_STATUSES, true ) ? $status : Schema::STATUS_DRAFT;
	}

	/**
	 * Get current consent revision number.
	 */
	public static function get_revision(): int {
		$settings = self::get_settings();
		return (int) ( $settings['revision'] ?? 1 );
	}
}
