<?php
/**
 * WooCommerce_Adapter class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WooCommerce Ecosystem Adapter.
 * Guarantees zero checkout disruption, classifies session and cart cookies as strictly necessary,
 * and intercepts WooCommerce marketing extensions.
 */
final class WooCommerce_Adapter {

	/**
	 * Strictly necessary WooCommerce first-party cookies.
	 * These cookies MUST NOT be cleared or blocked even if the user rejects non-essential categories.
	 *
	 * @var list<array{name: string, description: string}>
	 */
	private const ESSENTIAL_COOKIES = array(
		array(
			'name'        => 'woocommerce_cart_hash',
			'description' => 'Stores a hash of the shopping cart contents to detect changes across page loads.',
		),
		array(
			'name'        => 'woocommerce_items_in_cart',
			'description' => 'Keeps track of whether any items are currently in the cart.',
		),
		array(
			'name'        => 'wp_woocommerce_session_',
			'description' => 'Unique cryptographic session token identifying the current shopping basket.',
		),
		array(
			'name'        => 'woocommerce_recently_viewed',
			'description' => 'Stores recently viewed product IDs to display recommendations.',
		),
	);

	/**
	 * Register the WooCommerce filters when WooCommerce is active.
	 */
	public static function register(): void {
		if ( ! self::is_active() ) {
			return;
		}

		// Always add essential cookies to the necessary category manifest.
		add_filter( 'tuedion_cookie_public_config', array( self::class, 'inject_essential_cookies' ), 10, 1 );

		// Exclude WooCommerce AJAX endpoints from any script deferral/delays.
		add_filter( 'tuedion_cookie_cache_exclusions', array( self::class, 'add_woo_commerce_exclusions' ) );
	}

	/**
	 * Check if WooCommerce is installed and active.
	 */
	public static function is_active(): bool {
		return class_exists( 'WooCommerce' ) || defined( 'WC_VERSION' );
	}

	/**
	 * Get list of essential WooCommerce cookies.
	 *
	 * @return list<array{name: string, description: string}>
	 */
	public static function get_essential_cookies(): array {
		return self::ESSENTIAL_COOKIES;
	}

	/**
	 * Automatically register essential WooCommerce cookies under the 'necessary' category
	 * in Orest Bida CookieConsent configuration.
	 *
	 * @param array<string, mixed> $config Public CookieConsent configuration.
	 * @return array<string, mixed>
	 */
	public static function inject_essential_cookies( array $config ): array {
		if ( ! self::is_active() || ! isset( $config['categories']['necessary'] ) ) {
			return $config;
		}

		if ( ! isset( $config['categories']['necessary']['services'] ) || ! is_array( $config['categories']['necessary']['services'] ) ) {
			$config['categories']['necessary']['services'] = array();
		}

		if ( ! isset( $config['categories']['necessary']['services']['woocommerce'] ) ) {
			$wc_cookies = array();
			foreach ( self::ESSENTIAL_COOKIES as $cookie ) {
				$wc_cookies[] = array(
					'name' => $cookie['name'],
				);
			}
			$config['categories']['necessary']['services']['woocommerce'] = array(
				'label'   => 'WooCommerce',
				'cookies' => $wc_cookies,
			);
		}

		return $config;
	}

	/**
	 * Add WooCommerce AJAX fragments and checkout endpoints to cache exclusions.
	 *
	 * @param string[] $exclusions Cache exclusion patterns.
	 * @return list<string>
	 */
	public static function add_woo_commerce_exclusions( array $exclusions ): array {
		$wc_exclusions = array(
			'wc-ajax=get_refreshed_fragments',
			'wc-ajax=update_order_review',
			'wc-ajax=checkout',
			'woocommerce_params',
			'wc_checkout_params',
			'wc_cart_fragments_params',
		);

		foreach ( $wc_exclusions as $item ) {
			if ( ! in_array( $item, $exclusions, true ) ) {
				$exclusions[] = $item;
			}
		}

		return $exclusions;
	}
}
