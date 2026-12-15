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
		'tuedion-cookie-elementor-bridge',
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
	 * Text that identifies the inline code of a service. Only text that no other code uses: a general
	 * name such as dataLayer.push would also stop the scripts of a shop or a theme.
	 */
	private const INLINE_SIGNATURES = array(
		'google-analytics'  => array( 'gtag(', "ga('create", 'ga("create' ),
		'facebook-pixel'    => array( 'fbq(' ),
		'tiktok-pixel'      => array( 'ttq.load', 'ttq.page' ),
		'hotjar'            => array( '_hjSettings' ),
		'microsoft-clarity' => array( 'clarity(' ),
		'pinterest-tag'     => array( 'pintrk(' ),
		'matomo'            => array( '_paq.push' ),
		'linkedin-insight'  => array( '_linkedin_partner_id' ),
		'twitter-pixel'     => array( 'twq(' ),
		'microsoft-ads'     => array( 'bat.bing.com/bat.js', 'uetq.push' ),
		'criteo'            => array( 'criteo_q' ),
		'yandex-metrica'    => array( 'mc.yandex.ru/metrika' ),
		'hubspot'           => array( '_hsq.push' ),
		'tawkto'            => array( 'Tawk_API' ),
		'crisp'             => array( '$crisp' ),
		'intercom'          => array( 'widget.intercom.io', 'intercomSettings' ),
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

		// Check if author already provided data-category manually. The inline scripts of the handle follow it.
		$tags = new Html_Tags( $tag );
		while ( $tags->next_element( 'SCRIPT' ) ) {
			$declared = $tags->get_text( 'data-category' );
			if ( '' === $declared ) {
				continue;
			}
			if ( 'necessary' === $declared ) {
				Profiler::record_script( $handle, $src, 'EXPLICIT_NECESSARY', 'necessary', null );
				return $tag;
			}
			$declared_service = $tags->get_text( 'data-service' );
			Profiler::record_script( $handle, $src, 'MANUAL_TAG', 'custom', null );
			return self::transform_tag( $tag, $declared, '' === $declared_service ? null : $declared_service );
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
	 * Block every script element of the HTML that is not blocked yet.
	 *
	 * @param string      $tag        Script HTML.
	 * @param string      $category   Consent category.
	 * @param string|null $service_id Service ID, or null.
	 */
	private static function transform_tag( string $tag, string $category, ?string $service_id ): string {
		$tags = new Html_Tags( $tag );
		while ( $tags->next_element( 'SCRIPT' ) ) {
			if ( null === $tags->get_attribute( 'data-category' ) ) {
				self::block_script( $tags, $category, $service_id );
			} else {
				self::set_plain_type( $tags );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Change the current script element to the form that CookieConsent 3.x runs after consent.
	 *
	 * @param Html_Tags   $tags       Parser on a script element.
	 * @param string      $category   Consent category.
	 * @param string|null $service_id Service ID, or null.
	 */
	private static function block_script( Html_Tags $tags, string $category, ?string $service_id ): void {
		self::set_plain_type( $tags );
		$tags->set_attribute( 'data-category', $category );
		if ( null !== $service_id && '' !== $service_id ) {
			$tags->set_attribute( 'data-service', $service_id );
		}
	}

	/**
	 * Set type="text/plain", so the browser does not run the script, and keep another original type
	 * (for example module) in data-type for CookieConsent.
	 *
	 * @param Html_Tags $tags Parser on a script element.
	 */
	private static function set_plain_type( Html_Tags $tags ): void {
		$type = $tags->get_text( 'type' );
		if ( 'text/plain' === strtolower( $type ) ) {
			return;
		}
		$tags->set_attribute( 'type', 'text/plain' );
		if ( ! in_array( strtolower( $type ), array( '', 'text/javascript', 'application/javascript' ), true ) && null === $tags->get_attribute( 'data-type' ) ) {
			$tags->set_attribute( 'data-type', $type );
		}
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

		// "<script" and "</script" in the code can change where the browser ends this element. The Unicode
		// escape keeps the same text in strings, regular expressions and JSON (as the WordPress HTML API does).
		$safe_code = (string) preg_replace_callback(
			'~(</?)(s)(?=cript[\t\r\n\f />])~i',
			static fn( array $m ): string => $m[1] . ( 's' === $m[2] ? '\u0073' : '\u0053' ),
			$code
		);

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

		$optional_categories = array_column( array_filter( $settings['categories'] ?? array(), static fn( array $category ): bool => empty( $category['readOnly'] ) ), 'id' );

		$handles = self::get_immune_handles();
		$tags    = new Html_Tags( $html );
		while ( $tags->next_element( 'SCRIPT' ) ) {
			// 1. Not JavaScript (JSON-LD, templates, etc.), or blocked before.
			if ( in_array( strtolower( $tags->get_text( 'type' ) ), array( 'text/plain', 'application/ld+json', 'application/json', 'text/template', 'text/html' ), true ) ) {
				continue;
			}
			if ( null !== $tags->get_attribute( 'data-category' ) ) {
				// The author gave a consent category, but without type="text/plain" the browser runs the script at once.
				if ( in_array( $tags->get_text( 'data-category' ), $optional_categories, true ) ) {
					self::set_plain_type( $tags );
				}
				continue;
			}

			// 2. Scripts of this plugin and of the immune handles.
			$src = $tags->get_script_address();
			if ( self::is_immune_id( $tags->get_text( 'id' ), '' === $src, $handles ) ) {
				continue;
			}

			// 3. Does the script match a known tracker recipe?
			if ( '' !== $src ) {
				$recipe = Recipe_Registry::find_recipe_for_script( '', $src );
			} else {
				$content = $tags->get_script_code();
				$recipe  = Recipe_Registry::find_recipe_for_script( '', $content ) ?? self::detect_inline_tracker_recipe( $content );
				if ( null === $recipe && $block_gtm && stripos( $content, 'googletagmanager.com/gtm.js' ) !== false ) {
					$recipe = Recipe_Registry::get( 'google-tag-manager' );
				}
			}
			if ( null === $recipe ) {
				continue;
			}

			$category = (string) ( $recipe['category'] ?? 'analytics' );
			if ( 'necessary' !== $category ) {
				self::block_script( $tags, $category, self::data_service_for( (string) ( $recipe['id'] ?? '' ) ) );
			}
		}
		return $tags->get_updated_html();
	}

	/**
	 * Whether the id of a script element belongs to this plugin or to an immune handle. WordPress gives
	 * every script of a handle the id "{handle}-js" or "{handle}-js-before", -after, -extra, -translations.
	 *
	 * Inline code on a built-in handle still goes through the tracker check: snippet plugins attach
	 * tracking code to "jquery". Inline code on a handle that the site owner added is immune.
	 *
	 * @param string   $id        Value of the id attribute.
	 * @param bool     $is_inline Whether the script has no src.
	 * @param string[] $handles   Immune handles.
	 */
	private static function is_immune_id( string $id, bool $is_inline, array $handles ): bool {
		if ( str_starts_with( $id, 'tuedion-cookie-' ) ) {
			return true;
		}
		if ( ! preg_match( '/^(.+)-js(?:-(?:before|after|extra|translations))?$/', $id, $match ) ) {
			return false;
		}
		return in_array( sanitize_key( $match[1] ), $is_inline ? array_diff( $handles, self::IMMUNE_HANDLES ) : $handles, true );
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
		foreach ( self::INLINE_SIGNATURES as $service_id => $signatures ) {
			foreach ( $signatures as $signature ) {
				if ( str_contains( $content, $signature ) ) {
					// A block that configures a Google Ads or Floodlight ID is an advertising tag, also when it configures Analytics too.
					return Recipe_Registry::get( 'google-analytics' === $service_id && Recipe_Registry::has_google_ads_id( $content ) ? 'google-ads' : $service_id );
				}
			}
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
