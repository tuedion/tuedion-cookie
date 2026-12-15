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
	 * Name of the settings lock. WP_Upgrader stores it as the option "tuedion_cookie_settings.lock".
	 */
	public const LOCK_NAME = 'tuedion_cookie_settings';

	/**
	 * A lock older than this many seconds is stale (its request ended without a release).
	 */
	private const LOCK_TIMEOUT = 30;

	/**
	 * True while this request holds the settings lock.
	 *
	 * @var bool
	 */
	private static bool $holds_lock = false;

	/**
	 * Take the settings lock before an admin AJAX request reads, changes and saves the settings.
	 * Two such requests at the same time would otherwise both read the old settings, and the
	 * second save would remove the change of the first. The request waits up to $wait_seconds
	 * for a lock that another request holds. The lock is released at shutdown at the latest.
	 * After the lock is taken, the next get_settings() reads the option from the database again.
	 *
	 * @param int $wait_seconds Longest wait for the lock, in seconds. 0 tries once and does not wait.
	 * @return bool False when another request still holds the lock.
	 */
	public static function lock_settings( int $wait_seconds = 5 ): bool {
		if ( self::$holds_lock ) {
			return true;
		}
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		$deadline = microtime( true ) + max( 0, $wait_seconds );
		while ( true ) {
			if ( \WP_Upgrader::create_lock( self::LOCK_NAME, self::LOCK_TIMEOUT ) ) {
				self::$holds_lock = true;
				add_action( 'shutdown', array( self::class, 'unlock_settings' ) );

				// Another request may have saved the settings while this one waited.
				self::$cached_settings = null;
				wp_cache_delete( Schema::OPTION_NAME, 'options' );
				$alloptions = wp_load_alloptions();
				if ( isset( $alloptions[ Schema::OPTION_NAME ] ) ) {
					wp_cache_delete( 'alloptions', 'options' );
				}
				return true;
			}
			if ( microtime( true ) >= $deadline ) {
				return false;
			}
			usleep( 200000 );
		}
	}

	/**
	 * Release the settings lock if this request holds it.
	 */
	public static function unlock_settings(): void {
		if ( self::$holds_lock ) {
			\WP_Upgrader::release_lock( self::LOCK_NAME );
			self::$holds_lock = false;
		}
	}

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
