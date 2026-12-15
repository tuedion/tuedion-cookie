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

		if ( class_exists( '\Elementor\Plugin' ) ) {
			$elementor_editing = false;
			try {
				$elementor_editing = \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode();
			} catch ( \Throwable ) {
				// Ignore if Elementor internal classes aren't ready.
				$elementor_editing = false;
			}
			if ( $elementor_editing ) {
				return $content;
			}
		}

		$settings = Repository::get_settings();
		if ( empty( $settings['advanced']['iframe_blocking'] ) ) {
			return $content;
		}

		// Process iframes through Tuedion Iframe_Enforcer.
		return Iframe_Enforcer::enforce( $content );
	}

	/**
	 * Enqueue client-side script bridge for Elementor Popups.
	 * Uses vanilla JS to avoid jQuery dependency issues with WP Rocket Delay JS.
	 */
	public static function enqueue_elementor_bridge(): void {
		if ( ! self::is_active() || ! Frontend::should_load() ) {
			return;
		}

		// Elementor popup/show and video click bridge — waits for jQuery safely
		// and intercepts video overlay clicks in capture phase before Elementor creates/plays YouTube.
		$bridge_script = '
        (function() {
            // Consent is per service: a YouTube video needs the youtube service, a Vimeo video the vimeo service.
            // Other providers need the whole marketing category.
            function isVideoAllowed(widget) {
                var api = window.TuedionCookie;
                if (!api || typeof api.isServiceAccepted !== "function" || typeof api.isCategoryAllowed !== "function") {
                    return false;
                }
                var type = "";
                try {
                    var settings = JSON.parse((widget && widget.getAttribute("data-settings")) || "{}");
                    type = String(settings.video_type || "");
                } catch (err) {
                    type = "";
                }
                if (type === "youtube" || type === "vimeo") {
                    return api.isServiceAccepted(type, "marketing");
                }
                return api.isCategoryAllowed("marketing");
            }

            function interceptElementorVideoClicks() {
                document.addEventListener("click", function(e) {
                    var target = e.target;
                    if (!target) return;

                    // Strictly match play button or overlay inside an Elementor video widget
                    var videoOverlay = target.closest(".elementor-widget-video .elementor-custom-embed-play, .elementor-widget-video .elementor-custom-embed-image-overlay");
                    if (videoOverlay && !isVideoAllowed(videoOverlay.closest(".elementor-widget-video"))) {
                        e.preventDefault();
                        e.stopPropagation();
                        if (window.CookieConsent && typeof window.CookieConsent.showPreferences === "function") {
                            window.CookieConsent.showPreferences();
                        } else if (window.TuedionCookie && typeof window.TuedionCookie.showPreferences === "function") {
                            window.TuedionCookie.showPreferences();
                        }
                    }
                }, true);
            }

            function bindElementorPopup() {
                if (window.jQuery) {
                    jQuery(document).on("elementor/popup/show", function () {
                        if (window.TuedionCookie && typeof window.TuedionCookie.activateIframes === "function") {
                            window.TuedionCookie.activateIframes();
                        }
                    });
                }
            }

            interceptElementorVideoClicks();

            if (window.jQuery) {
                bindElementorPopup();
            } else {
                document.addEventListener("DOMContentLoaded", bindElementorPopup);
                window.addEventListener("load", bindElementorPopup);
            }
        })();';

		wp_add_inline_script( 'tuedion-cookie-bootstrap', $bridge_script );
	}
}
