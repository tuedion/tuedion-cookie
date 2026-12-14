<?php
/**
 * Iframe_Enforcer class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Consent;

use Tuedion\CookieConsent\Diagnostics\Profiler;
use Tuedion\CookieConsent\Integrations\Recipe_Registry;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enforces consent on embedded iframes (YouTube, Vimeo, Google Maps, etc.).
 * Intercepts iframes in content/widgets/embeds and replaces them with accessible placeholders.
 */
final class Iframe_Enforcer {

	/**
	 * Register the content filters and the output buffer filter that block iframes.
	 */
	public static function register(): void {
		add_filter( 'the_content', array( self::class, 'enforce_content_iframes' ), 20 );
		add_filter( 'widget_text', array( self::class, 'enforce_content_iframes' ), 20 );
		add_filter( 'embed_oembed_html', array( self::class, 'enforce_content_iframes' ), 20 );
		add_filter( 'render_block', array( self::class, 'enforce_block_iframes' ), 20, 1 );
		add_filter( 'elementor/frontend/the_content', array( self::class, 'enforce_content_iframes' ), 20 );

		// Full-page pass through the core template enhancement output buffer (WordPress 6.9+).
		// Core opens and closes that buffer; the plugin starts no output buffer of its own.
		add_filter( 'wp_template_enhancement_output_buffer', array( self::class, 'process_buffered_output' ), 99 );
	}

	/**
	 * Common enforcement check: verify frontend should load, bypass flags, and Elementor editor/preview context.
	 */
	public static function should_enforce(): bool {
		if ( is_admin() ) {
			return false;
		}

		if ( ! Frontend::should_load() ) {
			return false;
		}

		if ( Profiler::is_iframe_enforcer_disabled() ) {
			return false;
		}

		// Exclude Elementor visual editor & preview.
		if ( class_exists( '\Elementor\Plugin' ) ) {
			$elementor_editing = false;
			try {
				$elementor_editing = \Elementor\Plugin::$instance->editor->is_edit_mode() || \Elementor\Plugin::$instance->preview->is_preview_mode();
			} catch ( \Throwable ) {
				// Ignore if Elementor internal classes aren't available.
				$elementor_editing = false;
			}
			if ( $elementor_editing ) {
				return false;
			}
		}

		$settings = Repository::get_settings();
		return ! empty( $settings['advanced']['iframe_blocking'] );
	}

	/**
	 * Buffer callback processing all iframes in the final rendered HTML.
	 *
	 * @param string $html Full page HTML from the core output buffer.
	 */
	public static function process_buffered_output( string $html ): string {
		if ( ! self::should_enforce() ) {
			return $html;
		}
		if ( ! str_contains( $html, '<iframe' ) ) {
			return $html;
		}

		return self::process_iframes( $html );
	}

	/**
	 * Filter post/widget content for unapproved third-party iframes.
	 *
	 * @param mixed $content Post, widget or embed content. A value that is not a string is cast to a string.
	 * @return string
	 */
	public static function enforce_content_iframes( mixed $content ): string {
		if ( ! is_string( $content ) || empty( $content ) || ! str_contains( $content, '<iframe' ) ) {
			return (string) $content;
		}

		if ( ! self::should_enforce() ) {
			return $content;
		}

		return self::process_iframes( $content );
	}

	/**
	 * Filter Gutenberg block output if it contains an iframe.
	 *
	 * @param string $block_content Rendered block HTML.
	 * @return string
	 */
	public static function enforce_block_iframes( string $block_content ): string {
		if ( empty( $block_content ) || ! str_contains( $block_content, '<iframe' ) ) {
			return $block_content;
		}

		if ( ! self::should_enforce() ) {
			return $block_content;
		}

		return self::process_iframes( $block_content );
	}

	/**
	 * Public gateway to enforce iframes in arbitrary HTML strings (used by Elementor, shortcodes, and adapters).
	 *
	 * @param string $html HTML that can contain iframes.
	 * @return string
	 */
	public static function enforce( string $html ): string {
		if ( ! self::should_enforce() ) {
			return $html;
		}

		return self::process_iframes( $html );
	}

	/**
	 * Parse embed source into service, id, and extra query params.
	 *
	 * @param string $src Iframe src URL.
	 * @return array{service: string, id: string, params: string, category: string}|null
	 */
	public static function parse_embed_source( string $src ): ?array {
		$src = trim( $src );
		if ( '' === $src || str_starts_with( $src, 'about:' ) || str_starts_with( $src, 'data:' ) ) {
			return null;
		}

		// 1. YouTube
		if ( preg_match( '/(?:youtube(?:-nocookie)?\.com\/(?:embed\/|watch\?v=|v\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/i', $src, $m ) ) {
			$id     = $m[1];
			$params = '';
			$query  = wp_parse_url( $src, PHP_URL_QUERY );
			if ( ! empty( $query ) ) {
				$params = (string) $query;
			}
			return array(
				'service'  => 'youtube',
				'id'       => $id,
				'params'   => $params,
				'category' => 'marketing',
			);
		}

		// 2. Vimeo
		if ( preg_match( '/(?:player\.)?vimeo\.com\/(?:video\/)?([0-9]+)/i', $src, $m ) ) {
			$id    = $m[1];
			$query = wp_parse_url( $src, PHP_URL_QUERY ) ?? '';
			return array(
				'service'  => 'vimeo',
				'id'       => $id,
				'params'   => (string) $query,
				'category' => 'marketing',
			);
		}

		// 3. Google Maps. The URL becomes the iframe src, so only an http(s) URL on a Google host counts.
		// Another URL goes on to the fallback below; placeholder-guard.js stops a placeholder with a bad URL.
		$src_lower = strtolower( $src );
		$maps_like = str_contains( $src_lower, 'google.com/maps' ) || str_contains( $src_lower, 'maps.google.' ) || preg_match( '/google\.[a-z.]+\/maps/i', $src_lower );
		if ( $maps_like && self::is_google_maps_url( $src ) ) {
			return array(
				'service'  => 'google-maps',
				'id'       => $src,
				'params'   => '',
				'category' => Recipe_Registry::resolve_service_category( 'google-maps', 'marketing' ),
			);
		}

		// 4. Fallback check with Recipe_Registry
		$recipe = Recipe_Registry::find_recipe_for_iframe( $src );
		if ( null !== $recipe ) {
			return array(
				'service'  => $recipe['id'] ?? 'external-media',
				'id'       => $src,
				'params'   => '',
				'category' => $recipe['category'] ?? 'marketing',
			);
		}

		return null;
	}

	/**
	 * Whether the URL is an http(s) Google Maps URL: google.com or a Google country domain, and the path
	 * /maps or a path below it. The same rule as normalizeMapUrl() in assets/public/js/placeholder-guard.js.
	 *
	 * @param string $url Embed URL.
	 */
	public static function is_google_maps_url( string $url ): bool {
		$url = trim( $url );
		if ( str_starts_with( $url, '//' ) ) {
			$url = 'https:' . $url;
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		if ( 'https' !== $scheme && 'http' !== $scheme ) {
			return false;
		}
		if ( ! preg_match( '/^(?:www\.|maps\.)?google\.(?:com|[a-z]{2}|co\.[a-z]{2}|com\.[a-z]{2})$/', strtolower( (string) $parts['host'] ) ) ) {
			return false;
		}
		return 1 === preg_match( '#^/maps(?:/|$)#', (string) ( $parts['path'] ?? '' ) );
	}

	/**
	 * Scan and replace matching iframes with placeholder wrappers.
	 *
	 * @param string $html HTML to scan.
	 */
	private static function process_iframes( string $html ): string {
		if ( ! str_contains( $html, '<iframe' ) ) {
			return $html;
		}

		// The attribute part skips quoted values, so a ">" inside a value does not end the tag.
		$pattern = '/<iframe\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)(?:>(.*?)<\/iframe>|\/>)/is';

		$result = preg_replace_callback(
			$pattern,
			static function ( array $matches ): string {
				$full_tag = $matches[0];
				// Read the real attributes: a text such as "data-service=" inside another value does not count.
				$attributes = self::read_iframe_attributes( $matches[1] );

				// 1. Check WP Rocket lazy-load attribute, data-src, then standard src
				$src = '';
				foreach ( array( 'data-lazy-src', 'data-src', 'src' ) as $src_attribute ) {
					if ( '' === $src || str_starts_with( $src, 'data:' ) || str_starts_with( $src, 'about:' ) ) {
						$src = trim( $attributes[ $src_attribute ] ?? '' );
					}
				}

				if ( '' === $src || str_starts_with( $src, 'about:' ) || str_starts_with( $src, 'data:' ) ) {
					return $full_tag;
				}

				// Check if iframe is already managed.
				if ( isset( $attributes['data-service'] ) || in_array( 'tdcc-managed', preg_split( '/\s+/', $attributes['class'] ?? '' ), true ) ) {
					return $full_tag;
				}

				$parsed = self::parse_embed_source( $src );
				if ( null === $parsed ) {
					return $full_tag;
				}

				$service_id = $parsed['service'];
				$id         = $parsed['id'];
				$params     = $parsed['params'];
				$category   = $parsed['category'];

				Profiler::record_iframe( $src, $category, $service_id );

				return self::render_placeholder_wrapper( $attributes, $service_id, $id, $params, $src );
			},
			$html
		);

		// On a PCRE error the result is null: keep the page instead of sending an empty one.
		return $result ?? $html;
	}

	/**
	 * The attributes of an iframe tag that the blocker reads, decoded by the WordPress HTML API.
	 * A boolean attribute has the value ''. A missing attribute has no key.
	 *
	 * @param string $attributes_str Attribute part of the iframe opening tag.
	 * @return array<string, string> Lowercase attribute name => decoded value.
	 */
	private static function read_iframe_attributes( string $attributes_str ): array {
		// IFRAME holds raw text: without the closing tag the HTML API sees incomplete input and finds no tag.
		$processor = new \WP_HTML_Tag_Processor( '<iframe' . $attributes_str . '></iframe>' );
		if ( ! $processor->next_tag( 'iframe' ) ) {
			return array();
		}
		$result = array();
		foreach ( array( 'data-lazy-src', 'data-src', 'src', 'data-service', 'class', 'style', 'height', 'title' ) as $name ) {
			$value = $processor->get_attribute( $name );
			if ( null !== $value ) {
				$result[ $name ] = is_string( $value ) ? $value : '';
			}
		}
		return $result;
	}

	/**
	 * Whether the site owner allows video thumbnails in consent placeholders (off by default).
	 */
	private static function video_thumbnails_enabled(): bool {
		$settings = Repository::get_settings();
		return ! empty( $settings['advanced']['video_thumbnails'] );
	}

	/**
	 * Build the placeholder element that replaces a blocked iframe.
	 *
	 * @param array<string, string> $attributes   Attributes of the original iframe (read_iframe_attributes()).
	 * @param string                $service_id   Service ID, for example 'youtube'.
	 * @param string                $id           Video or map ID of the embed.
	 * @param string                $params       Query string of the embed URL.
	 * @param string                $original_src Original iframe src URL.
	 * @return string Placeholder <div> for the iframe manager.
	 */
	private static function render_placeholder_wrapper(
		array $attributes,
		string $service_id,
		string $id,
		string $params,
		string $original_src
	): string {
		// Extract existing class attribute and sanitize lazyload classes.
		$classes = array( 'tdcc-managed' );
		if ( isset( $attributes['class'] ) ) {
			$existing = explode( ' ', trim( $attributes['class'] ) );
			foreach ( $existing as $cls ) {
				$cls = trim( $cls );
				// Strip WP Rocket and other lazyloader flags from the container.
				if ( '' !== $cls && ! in_array( $cls, array( 'rocket-lazyload', 'lazyloaded', 'lazyloading', 'no-lazyload' ), true ) ) {
					$classes[] = $cls;
				}
			}
		}
		$class_attr = esc_attr( implode( ' ', array_unique( $classes ) ) );

		// Extract style if present, or preserve explicit height from iframe attributes.
		$style_attr = '';
		if ( isset( $attributes['style'] ) && '' !== trim( $attributes['style'] ) ) {
			$style_attr = sprintf( ' style="%s"', esc_attr( trim( $attributes['style'] ) ) );
		} elseif ( isset( $attributes['height'] ) && '' !== trim( $attributes['height'] ) ) {
			$h_val = trim( $attributes['height'] );
			if ( is_numeric( $h_val ) ) {
				$h_val .= 'px';
			}
			$style_attr = sprintf( ' style="min-height: %s;"', esc_attr( $h_val ) );
		}

		// Thumbnail: only for YouTube and only when the site owner turned it on (advanced.video_thumbnails).
		// The image comes from i.ytimg.com before consent, so the visitor's IP address reaches Google.
		$thumbnail_attr = '';
		if ( 'youtube' === $service_id && ! empty( $id ) && self::video_thumbnails_enabled() ) {
			$thumbnail_attr = sprintf( ' data-thumbnail="https://i.ytimg.com/vi/%s/hqdefault.jpg"', esc_attr( $id ) );
		}

		// Extract or default title if present.
		$title_attr = '';
		// The iframe manager inserts data-title as HTML. The HTML API has decoded the entities once.
		// Encode every "&" again (esc_attr() keeps an existing entity), so the browser gives back
		// exactly this text and a text such as "&lt;img" stays text.
		$title_text = trim( wp_strip_all_tags( $attributes['title'] ?? '' ) );
		if ( '' !== $title_text ) {
			$title_attr = sprintf( ' data-title="%s"', htmlspecialchars( $title_text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', true ) );
		} elseif ( 'youtube' === $service_id ) {
			$title_attr = ' data-title="YouTube"';
		} elseif ( 'vimeo' === $service_id ) {
			$title_attr = ' data-title="Vimeo"';
		} elseif ( 'google-maps' === $service_id ) {
			$title_attr = ' data-title="Google Maps"';
		}

		$params_attr = '';
		if ( '' !== $params ) {
			$params_attr = sprintf( ' data-params="%s"', esc_attr( $params ) );
		}

		// Output standard Orest Bida iframemanager div element.
		return sprintf(
			'<div class="%s" data-service="%s" data-id="%s"%s%s%s%s data-autoscale data-no-lazy="1" data-original-src="%s"></div>',
			$class_attr,
			esc_attr( $service_id ),
			esc_attr( $id ),
			$thumbnail_attr,
			$params_attr,
			$title_attr,
			$style_attr,
			esc_url( $original_src )
		);
	}
}
