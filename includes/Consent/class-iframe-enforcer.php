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
use Tuedion\CookieConsent\Integrations\Service_Registry;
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
	 * Parse embed source into service, id, and extra query params. The same rules as parseEmbedSource() in
	 * assets/public/js/bootstrap.js. The id is a video ID or the address of the embed without its query.
	 *
	 * @param string $src Iframe src URL.
	 * @return array{service: string, id: string, params: string, category: string}|null
	 */
	public static function parse_embed_source( string $src ): ?array {
		$src = self::normalize_address( $src );
		if ( '' === $src ) {
			return null;
		}

		$parts = wp_parse_url( $src );
		$parts = is_array( $parts ) ? $parts : array();
		$host  = (string) preg_replace( '/^(?:www|m)\./', '', strtolower( (string) ( $parts['host'] ?? '' ) ) );
		$path  = (string) ( $parts['path'] ?? '' );
		$query = (string) ( $parts['query'] ?? '' );

		// 1. YouTube and Vimeo.
		$video = self::parse_youtube( $host, $path, $query ) ?? self::parse_vimeo( $host, $path, $query );
		if ( null !== $video ) {
			return $video + array( 'category' => 'marketing' );
		}

		// 2. Google Maps. The URL becomes the iframe src, so only an http(s) URL on a Google host counts.
		// placeholder-guard.js stops a placeholder with a bad URL.
		if ( self::is_google_maps_url( $src ) ) {
			return array(
				'service'  => 'google-maps',
				'id'       => $src,
				'params'   => '',
				'category' => Recipe_Registry::resolve_service_category( 'google-maps', 'marketing' ),
			);
		}

		// 3. The other services of the catalogue and of this site.
		$recipe = Recipe_Registry::find_recipe_for_iframe( $src );
		if ( null !== $recipe && 'necessary' !== $recipe['category'] ) {
			return array(
				'service'  => (string) $recipe['id'],
				'id'       => $src,
				'params'   => '',
				'category' => (string) $recipe['category'],
			);
		}

		return null;
	}

	/**
	 * The address as a browser reads it: without control characters, with "/" for "\", and with a scheme.
	 *
	 * @param string $src Address from the page.
	 * @return string Empty for an address that loads nothing from another site, such as about:blank.
	 */
	private static function normalize_address( string $src ): string {
		$src = trim( (string) preg_replace( '/[\x00-\x1F]+/', '', $src ) );
		if ( 1 === preg_match( '~^(https?):[/\\\\]*(.*)$~is', $src, $match ) || 1 === preg_match( '~^()[/\\\\]{2,}(.*)$~s', $src, $match ) ) {
			return ( '' === $match[1] ? 'https' : strtolower( $match[1] ) ) . '://' . strtr( $match[2], '\\', '/' );
		}
		return '';
	}

	/**
	 * Recognize a YouTube embed.
	 *
	 * @param string $host  Host in lower case, without www. and m.
	 * @param string $path  Path of the address.
	 * @param string $query Query string of the address.
	 * @return array{service: string, id: string, params: string}|null
	 */
	private static function parse_youtube( string $host, string $path, string $query ): ?array {
		$is_youtube = 'youtube.com' === $host || 'youtube-nocookie.com' === $host;
		parse_str( $query, $arguments );
		if ( $is_youtube && 1 === preg_match( '~^/(?:embed|v|shorts|live)/([A-Za-z0-9_-]{11})~', $path, $match ) ) {
			$id = $match[1];
		} elseif ( $is_youtube && '/watch' === $path && is_string( $arguments['v'] ?? null ) && 1 === preg_match( '~^[A-Za-z0-9_-]{11}~', $arguments['v'], $match ) ) {
			$id = $match[0];
		} elseif ( $is_youtube && '/embed' === rtrim( $path, '/' ) && '' !== $query ) {
			// A playlist without a first video.
			$id = 'videoseries';
		} elseif ( 'youtu.be' === $host && 1 === preg_match( '~^/([A-Za-z0-9_-]{11})~', $path, $match ) ) {
			$id = $match[1];
		} else {
			return null;
		}
		return array(
			'service' => 'youtube',
			'id'      => 'youtube-nocookie.com' === $host ? 'https://www.youtube-nocookie.com/embed/' . $id : $id,
			'params'  => $query,
		);
	}

	/**
	 * Recognize a Vimeo embed.
	 *
	 * @param string $host  Host in lower case, without www. and m.
	 * @param string $path  Path of the address.
	 * @param string $query Query string of the address.
	 * @return array{service: string, id: string, params: string}|null
	 */
	private static function parse_vimeo( string $host, string $path, string $query ): ?array {
		if ( 'vimeo.com' !== $host && 'player.vimeo.com' !== $host ) {
			return null;
		}
		if ( 1 === preg_match( '~^/(?:video/)?([0-9]+)(?:/([0-9a-f]+))?~', $path, $match ) ) {
			// The address of a private video can hold its key in the path. The player needs it as "h".
			$key = isset( $match[2] ) && ! str_contains( '&' . $query, '&h=' ) ? 'h=' . $match[2] : '';
			return array(
				'service' => 'vimeo',
				'id'      => $match[1],
				'params'  => trim( $key . '&' . $query, '&' ),
			);
		}
		if ( 'vimeo.com' === $host && 1 === preg_match( '~^/(?:(?:showcase|album)/[0-9]+/embed2?|event/[0-9]+/embed(?:/[0-9a-f]+)?(?:/interaction)?)/?$~', $path ) ) {
			return array(
				'service' => 'vimeo',
				'id'      => 'https://vimeo.com' . rtrim( $path, '/' ),
				'params'  => $query,
			);
		}
		return null;
	}

	/**
	 * The services with iframes, other than YouTube, Vimeo and Google Maps, for bootstrap.js.
	 *
	 * @return array<string, array{label: string, hosts: list<string>, category: string}> By service ID.
	 */
	public static function get_other_embeds(): array {
		$embeds = array();
		foreach ( Service_Registry::get_all() as $id => $service ) {
			if ( in_array( $id, array( 'youtube', 'vimeo', 'google-maps' ), true ) || ( 'iframe' !== $service->type && array() === $service->iframe_patterns ) ) {
				continue;
			}
			// Like YouTube, an embed belongs to "marketing" until the site owner gives it another category.
			$category = Recipe_Registry::resolve_service_category( $id, isset( Service_Registry::get_catalogue()[ $id ] ) ? 'marketing' : $service->category );
			if ( 'necessary' !== $category ) {
				$embeds[ $id ] = array(
					'label'    => $service->name,
					'hosts'    => array_values( $service->domains ),
					'category' => $category,
				);
			}
		}
		return $embeds;
	}

	/**
	 * Whether the URL is an http(s) Google Maps URL: a Google domain, with or without www. or maps., and the
	 * path /maps or a path below it. On maps.google.com the address can also have no path. The same rule as normalizeMapUrl() in assets/public/js/placeholder-guard.js.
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
		$host   = strtolower( (string) $parts['host'] );
		$domain = (string) preg_replace( '/^(?:www|maps)\./', '', $host );
		if ( ! in_array( $domain, self::get_maps_domains(), true ) ) {
			return false;
		}
		$path = (string) ( $parts['path'] ?? '' );
		return 1 === preg_match( '#^/maps(?:/|$)#', $path ) || ( str_starts_with( $host, 'maps.' ) && '' === trim( $path, '/' ) );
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
			[ $start, $size ] = $tags->take_element( $length );
			$output          .= substr( $html, $done, $start - $done ) . $placeholder;
			$done             = $start + $size;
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
		if ( 'youtube' === $service_id && self::video_thumbnails_enabled() ) {
			$video_id = basename( $id );
			// A playlist and a live stream have no cover image.
			if ( ! in_array( $video_id, array( 'videoseries', 'live_stream' ), true ) ) {
				$thumbnail_attr = sprintf( ' data-thumbnail="https://i.ytimg.com/vi/%s/hqdefault.jpg"', esc_attr( $video_id ) );
			}
		}

		// The iframe manager inserts data-title as HTML. The HTML API has decoded the entities once.
		// Encode every "&" again (esc_attr() keeps an existing entity), so the browser gives back
		// exactly this text and a text such as "&lt;img" stays text.
		$titles     = array(
			'youtube'     => 'YouTube',
			'vimeo'       => 'Vimeo',
			'google-maps' => 'Google Maps',
		);
		$title_text = trim( wp_strip_all_tags( $attributes['title'] ) );
		if ( '' === $title_text ) {
			$title_text = $titles[ $service_id ] ?? (string) Service_Registry::get( $service_id )?->name;
		}
		$title_attr = '' === $title_text ? '' : sprintf( ' data-title="%s"', htmlspecialchars( $title_text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8', true ) );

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
