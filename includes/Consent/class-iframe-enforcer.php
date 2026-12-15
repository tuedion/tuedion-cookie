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
	 * Google's country domains without the "google." part, from https://www.google.com/supported_domains
	 * (2026-12-15). placeholder-guard.js has the same list; tests/js/placeholder-guard.test.js compares them.
	 */
	private const GOOGLE_DOMAINS = 'com ad ae com.af com.ag al am co.ao com.ar as at com.au az ba com.bd be bf bg com.bh bi bj com.bn com.bo com.br bs bt co.bw by com.bz ca cd cf cg ch'
		. ' ci co.ck cl cm cn com.co co.cr com.cu cv com.cy cz de dj dk dm com.do dz com.ec ee com.eg es com.et fi com.fj fm fr ga ge gg com.gh com.gi gl gm gr'
		. ' com.gt gy com.hk hn hr ht hu co.id ie co.il im co.in iq is it je com.jm jo co.jp co.ke com.kh ki kg co.kr com.kw kz la com.lb li lk co.ls lt lu lv'
		. ' com.ly co.ma md me mg mk ml com.mm mn com.mt mu mv mw com.mx com.my co.mz com.na com.ng com.ni ne nl no com.np nr nu co.nz com.om com.pa com.pe com.pg'
		. ' com.ph com.pk pl pn com.pr ps pt com.py com.qa ro ru rw com.sa com.sb sc se com.sg sh si sk com.sl sn so sm sr st com.sv td tg co.th com.tj tl tm tn'
		. ' to com.tr tt com.tw co.tz com.ua co.ug co.uk com.uy co.uz com.vc co.ve co.vi com.vn vu ws rs co.za co.zm co.zw cat';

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
		// Before Script_Enforcer (99): an iframe without a closing tag hides the scripts after it.
		add_filter( 'wp_template_enhancement_output_buffer', array( self::class, 'process_buffered_output' ), 98 );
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
		return self::process_iframes( $html );
	}

	/**
	 * Filter post/widget content for unapproved third-party iframes.
	 *
	 * @param mixed $content Post, widget or embed content. A value that is not a string is cast to a string.
	 * @return string
	 */
	public static function enforce_content_iframes( mixed $content ): string {
		if ( ! is_string( $content ) || false === stripos( $content, '<iframe' ) ) {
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
		if ( false === stripos( $block_content, '<iframe' ) ) {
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
	 * Whether the URL is an http(s) Google Maps URL: a Google domain, with or without www. or maps., and the
	 * path /maps or a path below it. The same rule as normalizeMapUrl() in assets/public/js/placeholder-guard.js.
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
		$host = (string) preg_replace( '/^(?:www|maps)\./', '', strtolower( (string) $parts['host'] ) );
		if ( ! in_array( $host, self::get_maps_domains(), true ) ) {
			return false;
		}
		return 1 === preg_match( '#^/maps(?:/|$)#', (string) ( $parts['path'] ?? '' ) );
	}

	/**
	 * The built-in Google domains, for example 'google.de'.
	 *
	 * @return list<string>
	 */
	public static function get_default_maps_domains(): array {
		return array_map(
			static fn( string $domain ): string => 'google.' . $domain,
			explode( ' ', self::GOOGLE_DOMAINS )
		);
	}

	/**
	 * The domains that a Google Maps placeholder may load.
	 *
	 * @return list<string>
	 */
	public static function get_maps_domains(): array {
		$default = self::get_default_maps_domains();
		/**
		 * Filter the domains that a Google Maps placeholder may load. The prefixes www. and maps. are
		 * allowed for each domain. The browser gets the same list.
		 *
		 * @param list<string> $domains Domains in lower case, for example 'google.de'.
		 */
		$domains = apply_filters( 'tuedion_cookie_google_maps_domains', $default );
		if ( ! is_array( $domains ) ) {
			return $default;
		}
		return array_values( array_filter( $domains, static fn( mixed $domain ): bool => is_string( $domain ) && 1 === preg_match( '/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/', $domain ) ) );
	}

	/**
	 * Scan and replace matching iframes with placeholder wrappers.
	 *
	 * @param string $html HTML to scan.
	 */
	private static function process_iframes( string $html ): string {
		if ( false === stripos( $html, '<iframe' ) ) {
			return $html;
		}

		$length = strlen( $html );
		$output = '';
		$done   = 0;
		// With an iframe that has no closing tag the HTML API stops. The added tag closes it; it is never sent.
		$tags = new Html_Tags( $html . '</iframe>' );
		while ( $tags->next_element( 'IFRAME' ) ) {
			$placeholder = self::build_placeholder( $tags );
			if ( null === $placeholder ) {
				continue;
			}
			[ $start, $size ] = $tags->get_span();
			$output          .= substr( $html, $done, $start - $done ) . $placeholder;
			$done             = $start + $size;
			if ( $done > $length ) {
				// No closing tag, for example <iframe src="..." />: replace the opening tag and keep the rest.
				$opening = '~\G<iframe(?:[^>=]|=\s*+(?:"[^"]*+"|\'[^\']*+\'|(?!["\'])))*+>~i';
				$end     = preg_match( $opening, $html, $match, 0, $start ) ? $start + strlen( $match[0] ) : (int) strpos( $html, '>', $start ) + 1;
				return $output . self::process_iframes( substr( $html, $end ) );
			}
		}
		return $output . substr( $html, $done );
	}

	/**
	 * The placeholder for the current iframe, or null when the iframe may stay.
	 *
	 * @param Html_Tags $tags Parser on an iframe element.
	 */
	private static function build_placeholder( Html_Tags $tags ): ?string {
		// Lazy-load plugins keep the address in another attribute. One known embed address is enough.
		foreach ( array( 'data-lazy-src', 'data-src', 'src' ) as $name ) {
			$src    = $tags->get_text( $name );
			$parsed = self::parse_embed_source( $src );
			if ( null === $parsed ) {
				continue;
			}

			Profiler::record_iframe( $src, $parsed['category'], $parsed['service'] );

			$attributes = array();
			foreach ( array( 'class', 'style', 'height', 'title' ) as $attribute ) {
				$attributes[ $attribute ] = $tags->get_text( $attribute );
			}
			return self::render_placeholder_wrapper( $attributes, $parsed['service'], $parsed['id'], $parsed['params'], $src );
		}
		return null;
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
	 * @param array<string, string> $attributes   Attributes class, style, height and title of the original iframe.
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
		foreach ( (array) preg_split( '/\s+/', $attributes['class'], -1, PREG_SPLIT_NO_EMPTY ) as $cls ) {
			// Strip WP Rocket and other lazyloader flags from the container.
			if ( ! in_array( $cls, array( 'rocket-lazyload', 'lazyloaded', 'lazyloading', 'no-lazyload' ), true ) ) {
				$classes[] = $cls;
			}
		}
		$class_attr = esc_attr( implode( ' ', array_unique( $classes ) ) );

		// Extract style if present, or preserve explicit height from iframe attributes.
		$style_attr = '';
		if ( '' !== $attributes['style'] ) {
			$style_attr = sprintf( ' style="%s"', esc_attr( $attributes['style'] ) );
		} elseif ( '' !== $attributes['height'] ) {
			$h_val = $attributes['height'];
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
		$title_text = trim( wp_strip_all_tags( $attributes['title'] ) );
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
