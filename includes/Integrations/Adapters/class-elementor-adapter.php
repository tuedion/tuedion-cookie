<?php
/**
 * Elementor_Adapter class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations\Adapters;

use Tuedion\CookieConsent\Consent\Frontend;
use Tuedion\CookieConsent\Consent\Iframe_Enforcer;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Elementor Page Builder Adapter.
 * Intercepts Elementor Video, Google Maps, and Embed widgets to enforce consent placeholders
 * and binds dynamic popup events.
 */
final class Elementor_Adapter {

	/**
	 * Target Elementor widget types that typically embed third-party iframes.
	 */
	private const TARGET_WIDGETS = array(
		'video',
		'google_maps',
		'html',
		'shortcode',
		'custom-html',
	);

	/**
	 * Register the Elementor widget filter and the popup bridge script.
	 */
	public static function register(): void {
		// Hook into Elementor widget content rendering.
		add_filter( 'elementor/widget/render_content', array( self::class, 'filter_widget_content' ), 20, 1 );

		// Inject Elementor dynamic popup/modal bridge script.
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_elementor_bridge' ), 50 );
	}

	/**
	 * Check if Elementor is active.
	 */
	public static function is_active(): bool {
		return did_action( 'elementor/loaded' ) || defined( 'ELEMENTOR_VERSION' );
	}

	/**
	 * Check whether this page is the Elementor editor or its preview.
	 */
	public static function is_editor(): bool {
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		try {
			return \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode();
		} catch ( \Throwable ) {
			// The Elementor classes are not ready.
			return false;
		}
	}

	/**
	 * Intercept and rewrite iframe embeds inside Elementor widgets.
	 *
	 * @param string $content Widget HTML.
	 * @return string
	 */
	public static function filter_widget_content( string $content ): string {
		// If content has no iframe tag, return fast.
		if ( false === stripos( $content, '<iframe' ) ) {
			return $content;
		}

		// If frontend should not load or in editor/preview mode, never block.
		if ( ! Frontend::should_load() ) {
			return $content;
		}

		if ( self::is_editor() ) {
			return $content;
		}

		$settings = Repository::get_settings();
		if ( empty( $settings['advanced']['iframe_blocking'] ) ) {
			return $content;
		}

		// Process iframes through Tuedion Iframe_Enforcer.
		return Iframe_Enforcer::enforce( $content );
	}

	/**
	 * Enqueue the browser script for Elementor videos and popups. It runs after the bootstrap script.
	 */
	public static function enqueue_elementor_bridge(): void {
		if ( ! self::is_active() || ! Frontend::should_load() || self::is_editor() ) {
			return;
		}

		wp_enqueue_script(
			'tuedion-cookie-elementor-bridge',
			TUEDION_COOKIE_URL . 'assets/public/js/elementor-bridge.js',
			array( 'tuedion-cookie-bootstrap' ),
			TUEDION_COOKIE_VERSION,
			array(
				'strategy'  => 'defer',
				'in_footer' => false,
			)
		);
	}
}
