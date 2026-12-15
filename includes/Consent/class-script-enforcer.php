<?php
/**
 * Script_Enforcer class.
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
 * Enforces deny-before-consent on registered and enqueued third-party scripts.
 * Transforms matching <script> tags to type="text/plain" and data-category="...".
 */
final class Script_Enforcer {

	/**
	 * Scripts that the enforcer changed in this request, by handle.
	 *
	 * @var array<string, array{handle: string, src: string, category: string, service: string|null}>
	 */
	private static array $enforced_scripts = array();

	/**
	 * Internal handles and critical WP infrastructure that must NEVER be blocked or delayed.
	 */
	private const IMMUNE_HANDLES = array(
		'tuedion-cookie-cookieconsent',
		'tuedion-cookie-iframemanager',
		'tuedion-cookie-public',
		'tuedion-cookie-consent-scope',
		'tuedion-cookie-placeholder-guard',
		'tuedion-cookie-event-bridge',
		'tuedion-cookie-bootstrap',
		'tuedion-cookie-persistent-trigger',
		'tuedion-cookie-gcm',
		'admin-bar',
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'wp-embed',
		'wp-emoji-release',
		'elementor-frontend',
		'elementor-pro-frontend',
		'elementor-webpack-runtime',
		'polylang',
		// WooCommerce checkout and cart core scripts.
		'woocommerce',
		'wc-checkout',
		'wc-cart',
		'wc-cart-fragments',
		'wc-add-to-cart',
	);

	/**
	 * Strict whitelist of permitted HTML attributes for dynamically generated script tags.
	 */
	private const ALLOWED_ATTRIBUTES = array(
		'async',
		'defer',
		'crossorigin',
		'referrerpolicy',
		'id',
		'class',
		'integrity',
		'data-type',
		'fetchpriority',
		'nonce',
	);

	/**
	 * Register the script tag filter and the output buffer filter.
	 */
	public static function register(): void {
		add_filter( 'script_loader_tag', array( self::class, 'enforce_script_tag' ), 99, 3 );

		// Full-page pass through the core template enhancement output buffer (WordPress 6.9+).
		// Core opens and closes that buffer; the plugin starts no output buffer of its own.
		add_filter( 'wp_template_enhancement_output_buffer', array( self::class, 'filter_buffered_html' ), 99 );
	}

	/**
	 * Get records of scripts transformed on the current request (for diagnostics).
	 *
	 * @return array<string, array{handle: string, src: string, category: string, service: string|null}>
	 */
	public static function get_enforced_scripts(): array {
		return self::$enforced_scripts;
	}

	/**
	 * Script handles that are never blocked or delayed.
	 *
	 * The tuedion_cookie_immune_script_handles filter can add handles. A non-array result falls back
	 * to the built-in list. Every handle passes through sanitize_key(); the built-in handles always stay.
	 *
	 * @return list<string>
	 */
	public static function get_immune_handles(): array {
		/**
		 * Filter the script handles that Tuedion Cookie never blocks or delays.
		 *
		 * @param list<string> $handles Built-in immune handles.
		 */
		$filtered = apply_filters( 'tuedion_cookie_immune_script_handles', self::IMMUNE_HANDLES );
		if ( ! is_array( $filtered ) ) {
			$filtered = self::IMMUNE_HANDLES;
		}

		$handles = self::IMMUNE_HANDLES;
		foreach ( $filtered as $handle ) {
			if ( ! is_string( $handle ) ) {
				continue;
			}
			$key = sanitize_key( $handle );
			if ( '' !== $key ) {
				$handles[] = $key;
			}
		}

		return array_values( array_unique( $handles ) );
	}

	/**
	 * Inspect and transform script tag if it belongs to a consent-managed category.
	 *
	 * @param string $tag The HTML script tag.
	 * @param string $handle The script handle.
	 * @param string $src The script source URL.
	 * @return string
	 */
	public static function enforce_script_tag( string $tag, string $handle, string $src ): string {
		if ( is_admin() ) {
			return $tag;
		}

		if ( Profiler::is_script_enforcer_disabled() ) {
			Profiler::record_script( $handle, $src, 'BYPASS_FLAG', null, null );
			return $tag;
		}

		if ( ! Frontend::should_load() ) {
			return $tag;
		}

		$settings         = Repository::get_settings();
		$blocking_enabled = $settings['advanced']['script_blocking'] ?? true;
		if ( ! $blocking_enabled ) {
			Profiler::record_script( $handle, $src, 'DISABLED_IN_SETTINGS', null, null );
			return $tag;
		}

		// Protect core plugin scripts from third-party minifiers/delayers (WP Rocket, Cloudflare, PageSpeed, NitroPack).
		if ( in_array( $handle, self::get_immune_handles(), true ) ) {
			// Apply immunity attributes to ALL script tags in this snippet (e.g. before-inline + main script).
			$tag = (string) preg_replace_callback(
				'/<script(?=[\s>])([^>]*)>/i',
				static function ( array $m ): string {
					$attrs = $m[1];
					if ( ! str_contains( $attrs, 'data-cfasync=' ) ) {
						$attrs .= ' data-cfasync="false"';
					}
					if ( ! str_contains( $attrs, 'data-pagespeed-no-defer' ) ) {
						$attrs .= ' data-pagespeed-no-defer';
					}
					if ( ! str_contains( $attrs, 'data-no-defer=' ) ) {
						$attrs .= ' data-no-defer="1"';
					}
					// WP Rocket: prevent Delay JS and Defer JS from touching immune scripts.
					if ( ! str_contains( $attrs, 'data-rocketignore' ) ) {
						$attrs .= ' data-rocketignore="true"';
					}
					return '<script' . $attrs . '>';
				},
				$tag
			);

			Profiler::record_script( $handle, $src, 'IMMUNE', 'necessary', null );
			return $tag;
		}

		// Check if author already provided data-category manually.
		if ( str_contains( $tag, 'data-category=' ) ) {
			if ( str_contains( $tag, 'data-category="necessary"' ) || str_contains( $tag, "data-category='necessary'" ) ) {
				Profiler::record_script( $handle, $src, 'EXPLICIT_NECESSARY', 'necessary', null );
				return $tag;
			}
			if ( ! str_contains( $tag, 'type="text/plain"' ) && ! str_contains( $tag, "type='text/plain'" ) ) {
				$tag = self::transform_tag( $tag, '', null, true );
			}
			Profiler::record_script( $handle, $src, 'MANUAL_TAG', 'custom', null );
			return $tag;
		}

		// Allow filters to supply category override.
		$category   = apply_filters( 'tuedion_cookie_script_category', null, $handle, $src, $tag );
		$service_id = null;

		if ( null === $category ) {
			$recipe = Recipe_Registry::find_recipe_for_script( $handle, $src );
			if ( null !== $recipe ) {
				$category   = $recipe['category'] ?? 'analytics';
				$service_id = $recipe['id'] ?? null;
			}
		}
		$data_service = self::data_service_for( $service_id );

		// Strictly necessary scripts (captchas, security challenges, session tokens) must never be blocked.
		if ( null === $category || ! is_string( $category ) || 'necessary' === $category ) {
			Profiler::record_script( $handle, $src, 'ALLOWED', $category ? $category : 'none', $service_id );
			return $tag;
		}

		// Transform script tag safely.
		$transformed_tag = self::transform_tag( $tag, $category, $data_service );

		// Record for diagnostics & telemetry.
		self::$enforced_scripts[ $handle ] = array(
			'handle'   => $handle,
			'src'      => $src,
			'category' => $category,
			'service'  => $service_id,
		);

		Profiler::record_script( $handle, $src, 'BLOCKED', $category, $service_id );

		return $transformed_tag;
	}

	/**
	 * Rewrite <script> tag opening attributes for CookieConsent 3.x compliance.
	 * Operates strictly on opening <script ...> tags, never corrupting inner script code.
	 *
	 * @param string      $tag        Script HTML.
	 * @param string      $category   Consent category.
	 * @param string|null $service_id Service ID, or null.
	 * @param bool        $only_type  Optional. Change only the type attribute. Default false.
	 */
	private static function transform_tag( string $tag, string $category, ?string $service_id, bool $only_type = false ): string {
		return preg_replace_callback(
			'/<script(?=[\s>])([^>]*)>/i',
			static function ( array $m ) use ( $category, $service_id, $only_type ): string {
				$attrs = $m[1];

				// Extract original type to preserve in data-type for CookieConsent 3.x.
				$orig_type = '';
				if ( preg_match( '/\btype\s*=\s*(["\'])(.*?)\1/i', $attrs, $type_match ) ) {
					$orig_type = trim( $type_match[2] );
				}

				// 1. Set type="text/plain"
				if ( '' !== $orig_type ) {
					$attrs = (string) preg_replace( '/\btype\s*=\s*(["\']).*?\1/i', 'type="text/plain"', $attrs, 1 );
				} else {
					$attrs .= ' type="text/plain"';
				}

				// Preserve original type (e.g. module) in data-type="..." for proper CookieConsent unlocking.
				if ( '' !== $orig_type && 'text/javascript' !== $orig_type && 'application/javascript' !== $orig_type ) {
					if ( ! preg_match( '/\bdata-type\s*=/i', $attrs ) ) {
						$attrs .= ' data-type="' . esc_attr( $orig_type ) . '"';
					}
				}

				if ( $only_type ) {
					return '<script' . $attrs . '>';
				}

				// 2. Set data-category="..."
				$cat_val = esc_attr( $category );
				if ( preg_match( '/\bdata-category\s*=\s*(["\']).*?\1/i', $attrs ) ) {
					$attrs = (string) preg_replace( '/\bdata-category\s*=\s*(["\']).*?\1/i', 'data-category="' . $cat_val . '"', $attrs, 1 );
				} else {
					$attrs .= ' data-category="' . $cat_val . '"';
				}

				// 3. Set data-service="..." if provided
				if ( null !== $service_id && '' !== $service_id ) {
					$svc_val = esc_attr( $service_id );
					if ( preg_match( '/\bdata-service\s*=\s*(["\']).*?\1/i', $attrs ) ) {
						$attrs = (string) preg_replace( '/\bdata-service\s*=\s*(["\']).*?\1/i', 'data-service="' . $svc_val . '"', $attrs, 1 );
					} else {
						$attrs .= ' data-service="' . $svc_val . '"';
					}
				}

				return '<script' . $attrs . '>';
			},
			$tag
		) ?? $tag;
	}

	/**
	 * Developer Helper: Generate a compliant external script tag.
	 *
	 * @param string                     $category e.g. 'analytics', 'marketing'.
	 * @param string                     $src URL of script.
	 * @param string|null                $service e.g. 'google-analytics'.
	 * @param array<string, string|bool> $attributes Extra HTML attributes (async, defer, id, etc.).
	 * @return string
	 */
	public static function script_tag( string $category, string $src, ?string $service = null, array $attributes = array() ): string {
		$attr_string = '';
		foreach ( $attributes as $key => $val ) {
			$key_lower = strtolower( trim( (string) $key ) );
			if ( ! in_array( $key_lower, self::ALLOWED_ATTRIBUTES, true ) ) {
				continue;
			}

			if ( true === $val ) {
				$attr_string .= ' ' . esc_attr( $key_lower );
			} elseif ( false !== $val && null !== $val ) {
				$attr_string .= sprintf( ' %s="%s"', esc_attr( $key_lower ), esc_attr( (string) $val ) );
			}
		}

		$service_attr = null !== $service ? sprintf( ' data-service="%s"', esc_attr( $service ) ) : '';

		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Helpers generating consent-blocked plain text script tags.
		return sprintf(
			'<script type="text/plain" data-category="%s"%s src="%s"%s></script>',
			esc_attr( $category ),
			$service_attr,
			esc_url( $src ),
			$attr_string
		);
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript
	}

	/**
	 * Developer Helper: Generate a compliant inline script tag.
	 *
	 * @param string                     $category   Consent category, for example 'analytics'.
	 * @param string                     $code       JavaScript code.
	 * @param string|null                $service    Optional. Service ID. Default null.
	 * @param array<string, string|bool> $attributes Optional. Extra HTML attributes. Default empty array.
	 * @return string
	 */
	public static function wrap_inline_script( string $category, string $code, ?string $service = null, array $attributes = array() ): string {
		$attr_string = '';
		foreach ( $attributes as $key => $val ) {
			$key_lower = strtolower( trim( (string) $key ) );
			if ( ! in_array( $key_lower, self::ALLOWED_ATTRIBUTES, true ) ) {
				continue;
			}

			if ( true === $val ) {
				$attr_string .= ' ' . esc_attr( $key_lower );
			} elseif ( false !== $val && null !== $val ) {
				$attr_string .= sprintf( ' %s="%s"', esc_attr( $key_lower ), esc_attr( (string) $val ) );
			}
		}

		$service_attr = null !== $service ? sprintf( ' data-service="%s"', esc_attr( $service ) ) : '';

		// Prevent premature tag breakout.
		$safe_code = str_replace( '</script>', '<\/script>', $code );

		// phpcs:disable WordPress.WP.EnqueuedResources.NonEnqueuedScript -- Helpers generating consent-blocked plain text script tags.
		return sprintf(
			'<script type="text/plain" data-category="%s"%s%s>%s</script>',
			esc_attr( $category ),
			$service_attr,
			$attr_string,
			$safe_code
		);
		// phpcs:enable WordPress.WP.EnqueuedResources.NonEnqueuedScript
	}

	/**
	 * Filter complete HTML buffer output and rewrite unmanaged third-party inline/direct scripts.
	 * Hooked to WordPress 6.9+ wp_template_enhancement_output_buffer standardized buffer.
	 *
	 * @param string $html Full page HTML from the core output buffer.
	 */
	public static function filter_buffered_html( string $html ): string {
		if ( is_admin() ) {
			return $html;
		}

		if ( wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_feed() ) {
			return $html;
		}

		if ( Profiler::is_script_enforcer_disabled() ) {
			return $html;
		}

		if ( ! Frontend::should_load() ) {
			return $html;
		}

		$settings         = Repository::get_settings();
		$blocking_enabled = $settings['advanced']['script_blocking'] ?? true;
		if ( ! $blocking_enabled ) {
			return $html;
		}

		if ( stripos( $html, '<html' ) === false || stripos( $html, '<body' ) === false ) {
			return $html;
		}

		// The inline Google Tag Manager container is blocked only when the site owner selected that.
		$block_gtm = ! empty( $settings['gcm']['block_gtm'] );

		// A string scan, not one regular expression over the whole page: a PCRE limit on a large inline
		// script would return null and send an empty page.
		return self::map_script_blocks(
			$html,
			static function ( array $matches ) use ( $block_gtm ): string {
				$full_tag = $matches[0];
				$attrs    = $matches[1];
				$content  = $matches[2];

				// 1. Skip if already classified with data-category or type="text/plain"
				if ( stripos( $attrs, 'data-category=' ) !== false || stripos( $attrs, 'type="text/plain"' ) !== false || stripos( $attrs, "type='text/plain'" ) !== false ) {
					return $full_tag;
				}

				// 2. Skip non-JS types (JSON-LD, templates, etc.)
				if ( preg_match( '/\btype\s*=\s*["\'](application\/ld\+json|application\/json|text\/template|text\/html)["\']/i', $attrs ) ) {
					return $full_tag;
				}

				// 3. Skip immune core scripts
				if ( stripos( $attrs, 'cookieconsent' ) !== false || stripos( $attrs, 'tuedion-cookie' ) !== false || stripos( $attrs, 'jquery' ) !== false || stripos( $attrs, 'data-rocketignore' ) !== false ) {
					return $full_tag;
				}

				// Extract src attribute if present.
				$src = '';
				if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']+)["\']/i', $attrs, $src_match ) ) {
					$src = $src_match[1];
				}

				// Determine if script matches a known tracker recipe.
				$recipe = null;
				if ( '' !== $src ) {
					$recipe = Recipe_Registry::find_recipe_for_script( '', $src );
				} else {
					$recipe = Recipe_Registry::find_recipe_for_script( '', $content );
					if ( null === $recipe ) {
						$recipe = self::detect_inline_tracker_recipe( $content );
					}
					if ( null === $recipe && $block_gtm && stripos( $content, 'googletagmanager.com/gtm.js' ) !== false ) {
						$recipe = Recipe_Registry::get( 'google-tag-manager' );
					}
				}

				if ( null === $recipe ) {
					return $full_tag;
				}

				$category   = (string) ( $recipe['category'] ?? 'analytics' );
				$service_id = (string) ( $recipe['id'] ?? '' );

				if ( 'necessary' === $category ) {
					return $full_tag;
				}

				// Transform the script opening tag to text/plain + data-category.
				$transformed_opening = self::transform_tag( '<script' . $attrs . '>', $category, self::data_service_for( $service_id ) );
				return $transformed_opening . $content . '</script>';
			}
		);
	}

	/**
	 * Call the callback for every <script ...>...</script> block of the page and join the results.
	 * The same matches as the pattern /<script\b([^>]*)>(.*?)<\/script>/is, without PCRE limits.
	 *
	 * @param string   $html     Full page HTML.
	 * @param callable $callback Receives array( full block, opening tag attributes, content ); returns the new block.
	 */
	private static function map_script_blocks( string $html, callable $callback ): string {
		$out = '';
		$pos = 0;
		while ( true ) {
			$start = stripos( $html, '<script', $pos );
			if ( false === $start ) {
				break;
			}
			$after = $html[ $start + 7 ] ?? '';
			if ( '' !== $after && ( ctype_alnum( $after ) || '_' === $after ) ) {
				// For example <scripts>: not a script tag.
				$out .= substr( $html, $pos, $start + 7 - $pos );
				$pos  = $start + 7;
				continue;
			}
			$open_end = strpos( $html, '>', $start );
			if ( false === $open_end ) {
				break;
			}
			$close = stripos( $html, '</script>', $open_end + 1 );
			if ( false === $close ) {
				break;
			}
			$full    = substr( $html, $start, $close + 9 - $start );
			$attrs   = substr( $html, $start + 7, $open_end - $start - 7 );
			$content = substr( $html, $open_end + 1, $close - $open_end - 1 );
			$out    .= substr( $html, $pos, $start - $pos ) . (string) $callback( array( $full, $attrs, $content ) );
			$pos     = $close + 9;
		}
		return $out . substr( $html, $pos );
	}

	/**
	 * The data-service value for a detected service: its ID when the site owner set it up, otherwise null.
	 * CookieConsent adds every data-service of a script to its preferences window, but the consent rules
	 * (consent-scope.js) know only the configured services. A script of another catalogue service is
	 * therefore blocked at category level and runs only after consent for the whole category.
	 *
	 * @param string|null $service_id Detected service ID, or null.
	 */
	private static function data_service_for( ?string $service_id ): ?string {
		if ( null === $service_id || '' === $service_id ) {
			return null;
		}
		return Recipe_Registry::is_configured_service( $service_id ) ? $service_id : null;
	}

	/**
	 * Match common inline third-party tracking signatures.
	 *
	 * @param string $content Inline script code.
	 * @return array<string, mixed>|null
	 */
	private static function detect_inline_tracker_recipe( string $content ): ?array {
		if ( str_contains( $content, 'gtag(' ) || str_contains( $content, "ga('create" ) || str_contains( $content, 'ga("create' ) ) {
			// A block that configures a Google Ads or Floodlight ID is an advertising tag, also when it configures Analytics too.
			return Recipe_Registry::get( Recipe_Registry::has_google_ads_id( $content ) ? 'google-ads' : 'google-analytics' );
		}
		if ( str_contains( $content, 'fbq(' ) ) {
			return Recipe_Registry::get( 'meta-pixel' );
		}
		if ( str_contains( $content, 'ttq.load' ) || str_contains( $content, 'ttq.page' ) ) {
			return Recipe_Registry::get( 'tiktok-pixel' );
		}
		if ( str_contains( $content, '_hjSettings' ) ) {
			return Recipe_Registry::get( 'hotjar' );
		}
		if ( str_contains( $content, 'clarity(' ) ) {
			return Recipe_Registry::get( 'microsoft-clarity' );
		}
		if ( str_contains( $content, 'pintrk(' ) ) {
			return Recipe_Registry::get( 'pinterest-tag' );
		}
		return null;
	}

	/**
	 * Deprecated alias of script_tag().
	 *
	 * @deprecated 1.6.0 Use Script_Enforcer::script_tag(). This alias is removed in 2.0.0.
	 *
	 * @param string                     $category   Consent category, for example 'analytics'.
	 * @param string                     $src        Script URL.
	 * @param string|null                $service    Service ID, for example 'google-analytics'.
	 * @param array<string, string|bool> $attributes Extra HTML attributes.
	 * @return string
	 */
	public static function scriptTag( string $category, string $src, ?string $service = null, array $attributes = array() ): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Public name from before 1.6.0, kept as a deprecated alias until 2.0.0.
		_deprecated_function( esc_html( __METHOD__ ), '1.6.0', esc_html( self::class . '::script_tag' ) );
		return self::script_tag( $category, $src, $service, $attributes );
	}

	/**
	 * Deprecated alias of wrap_inline_script().
	 *
	 * @deprecated 1.6.0 Use Script_Enforcer::wrap_inline_script(). This alias is removed in 2.0.0.
	 *
	 * @param string                     $category   Consent category.
	 * @param string                     $code       JavaScript code.
	 * @param string|null                $service    Service ID.
	 * @param array<string, string|bool> $attributes Extra HTML attributes.
	 * @return string
	 */
	public static function wrapInlineScript( string $category, string $code, ?string $service = null, array $attributes = array() ): string { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Public name from before 1.6.0, kept as a deprecated alias until 2.0.0.
		_deprecated_function( esc_html( __METHOD__ ), '1.6.0', esc_html( self::class . '::wrap_inline_script' ) );
		return self::wrap_inline_script( $category, $code, $service, $attributes );
	}
}
