<?php
/**
 * Repository class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Settings;

use Tuedion\CookieConsent\Core\Migration_Runner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes the plugin settings option.
 */
final class Repository {

	/**
	 * Settings read in this request, by site ID (a network request can switch between sites).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static array $cached_settings = array();

	/**
	 * Name of the settings lock. WP_Upgrader stores it as the option "tuedion_cookie_settings.lock".
	 */
	public const LOCK_NAME = 'tuedion_cookie_settings';

	/**
	 * Settings with a list as value: group and key. The stored list replaces the default list as a whole.
	 * Otherwise a removed entry would come back from the defaults.
	 */
	private const LISTS = array(
		array( 'gcm', 'ad_services' ),
		array( 'gcm', 'analytics_services' ),
		array( 'scanner', 'scan_targets' ),
		array( 'languages', 'supported_locales' ),
	);

	/**
	 * A lock older than this many seconds is stale (its request ended without a release).
	 */
	private const LOCK_TIMEOUT = 30;

	/**
	 * The ID of the site whose settings lock this request holds, or null.
	 *
	 * @var int|null
	 */
	private static ?int $locked_site = null;

	/**
	 * Take the settings lock before a request reads, changes and saves the settings.
	 * Two such requests at the same time would otherwise both read the old settings, and the
	 * second save would remove the change of the first. The request waits up to $wait_seconds
	 * for a lock that another request holds. The lock is released at shutdown at the latest.
	 * After the lock is taken, the next get_settings() reads the option from the database again.
	 *
	 * @param int $wait_seconds Longest wait for the lock, in seconds. 0 tries once and does not wait.
	 * @return bool False when another request still holds the lock.
	 */
	public static function lock_settings( int $wait_seconds = 5 ): bool {
		if ( get_current_blog_id() === self::$locked_site ) {
			return true;
		}
		self::unlock_settings();
		if ( ! class_exists( 'WP_Upgrader' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
		}

		$deadline = microtime( true ) + max( 0, $wait_seconds );
		while ( true ) {
			if ( \WP_Upgrader::create_lock( self::LOCK_NAME, self::LOCK_TIMEOUT ) ) {
				self::$locked_site = get_current_blog_id();
				add_action( 'shutdown', array( self::class, 'unlock_settings' ) );

				// Another request may have saved the settings while this one waited.
				self::$cached_settings = array();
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
		if ( null === self::$locked_site ) {
			return;
		}
		// Another site of the network can be the current one now.
		$switched = is_multisite() && get_current_blog_id() !== self::$locked_site && switch_to_blog( self::$locked_site );
		\WP_Upgrader::release_lock( self::LOCK_NAME );
		if ( $switched ) {
			restore_current_blog();
		}
		self::$locked_site     = null;
		self::$cached_settings = array();
	}

	/**
	 * The message for the administrator when another request holds the settings lock.
	 */
	public static function get_lock_message(): string {
		return __( 'The settings were changed by another request. Reload the page and try again.', 'tuedion-cookie' );
	}

	/**
	 * The question for the administrator before a live site goes back to draft.
	 */
	public static function get_draft_warning(): string {
		return __( 'Consent is live on your site. As a draft, the banner disappears and scripts and embeds are no longer blocked for visitors. Save as draft?', 'tuedion-cookie' );
	}

	/**
	 * Get full stored settings array merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		$site_id = get_current_blog_id();
		if ( isset( self::$cached_settings[ $site_id ] ) ) {
			return self::$cached_settings[ $site_id ];
		}

		$stored = get_option( Schema::OPTION_NAME, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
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
		foreach ( self::LISTS as [ $group, $key ] ) {
			if ( is_array( $stored[ $group ][ $key ] ?? null ) ) {
				$merged[ $group ][ $key ] = $stored[ $group ][ $key ];
			}
		}

		// Old versions stored other category names. The next save stores the current ones.
		$category_ids = array_column( $merged['categories'], 'id' );
		foreach ( $merged['services'] as $index => $service ) {
			if ( is_array( $service ) && is_string( $service['category'] ?? null ) && ! in_array( $service['category'], $category_ids, true ) ) {
				$merged['services'][ $index ]['category'] = Validator::CATEGORY_ALIASES[ $service['category'] ] ?? $service['category'];
			}
		}

		// While step 1.0.6 waits for another request or for the database, no page may use the old categories. The
		// request with the lock gets the settings as they are stored, because it changes and saves them.
		if ( $site_id !== self::$locked_site && Migration_Runner::is_embed_step_open() ) {
			$merged = Migration_Runner::move_embeds( $merged );
		}

		self::$cached_settings[ $site_id ] = $merged;
		return $merged;
	}

	/**
	 * Validate and save the settings. All code that changes settings saves them here.
	 *
	 * A caller that changes stored values takes the lock before it reads them: lock_settings(),
	 * get_settings(), save_settings(). Without that, this method takes the lock for the save only.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 * @return list<string> Error messages. An empty list means that the settings are saved.
	 */
	public static function save_settings( array $settings ): array {
		if ( ! self::lock_settings() ) {
			return array( self::get_lock_message() );
		}
		$validation = Validator::validate( $settings );
		if ( $validation['valid'] && ! self::write_settings( $validation['sanitized'] ) ) {
			return array( __( 'The database did not save the settings. Try again.', 'tuedion-cookie' ) );
		}
		return $validation['errors'];
	}

	/**
	 * The same as save_settings(), for code that does not show the errors.
	 *
	 * @param array<string, mixed> $settings Settings to save.
	 * @return bool True when the settings are saved.
	 */
	public static function update_settings( array $settings ): bool {
		return array() === self::save_settings( $settings );
	}

	/**
	 * Write the settings without validation and clear the caches. Only the migration calls this method
	 * directly: it changes one value and must also work when an older value is not valid.
	 *
	 * @param array<string, mixed> $settings Settings to write.
	 * @return bool False when the database did not store the settings.
	 */
	public static function write_settings( array $settings ): bool {
		// update_option() also returns false when nothing changed.
		$saved                 = update_option( Schema::OPTION_NAME, $settings ) || maybe_serialize( get_option( Schema::OPTION_NAME ) ) === maybe_serialize( $settings );
		self::$cached_settings = array();
		if ( ! $saved ) {
			return false;
		}
		Compiler::clear_cache();

		// Trigger central action on successful settings save to flush page caches.
		do_action( 'tuedion_cookie_settings_saved', $settings );
		return true;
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
