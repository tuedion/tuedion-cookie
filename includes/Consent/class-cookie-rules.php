<?php
/**
 * Cookie_Rules class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Consent;

use Tuedion\CookieConsent\Database\Cookie_Database;
use Tuedion\CookieConsent\Diagnostics\Cookie_Scanner;
use Tuedion\CookieConsent\Integrations\Recipe_Registry;
use Tuedion\CookieConsent\Integrations\Service_Registry;
use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Validator;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides to which consent category a cookie belongs.
 *
 * The cookie table of the visitor and the list of cookies to delete after a withdrawal both come from this
 * class. A cookie is therefore deleted with the same category that shows it, and that is the category which
 * lets its script run.
 *
 * A "claim" says that a service, or the site, uses the cookies with a name. A name can end with or contain "*".
 * When several claims match one cookie, the first claim in the list of get_claims() wins.
 */
final class Cookie_Rules {

	/**
	 * Cookies that the plugin never deletes, whatever the cookie database or the settings say. Without them a
	 * login, a session, a form, a shopping cart or the way to the right server breaks. The cookie database calls
	 * many of them "functionality". Other software on the same domain counts too, because the plugin also deletes
	 * cookies on the parent domain. The names of get_protected_names() come in addition.
	 */
	private const PROTECTED_NAMES = array(
		// This plugin: the consent, and the choices for single embeds.
		'cc_cookie',
		'im_*',
		// Other consent tools. The consent for one tracker, such as "mtm_consent", is not here: a withdrawal deletes it.
		'Optanon*',
		'CookieConsent*',
		'euconsent*',
		'usprivacy*',
		'didomi_token',
		'borlabs-cookie',
		'cmplz_*',
		'complianz_*',
		'cookieyes*',
		'cky-*',
		'cookielawinfo-*',
		'CookieLawInfoConsent',
		'viewed_cookie_policy',
		'CookieScriptConsent',
		'cookiefirst-consent',
		'CookieControl',
		'cookieconsent_*',
		'osano_consentmanager*',
		'_iub_cs-*',
		'__cmp*',
		'axeptio_*',
		'hu-consent',
		'cookie_notice_accepted',
		'moove_gdpr_popup',
		'FCCDCF',
		'FCNEC',
		// WordPress and its plugins: login, admin screens, comment form, password-protected posts.
		'wordpress_*',
		'wp-settings-*',
		'wp-saving-post',
		'wp-postpass_*',
		'wp_lang',
		'comment_author_*',
		'_wp_session',
		'wfwaf-authcookie-*',
		'wfls-remembered-*',
		'wf_loginalerted_*',
		// Shopping carts and checkouts.
		'wp_woocommerce_session_*',
		'woocommerce_items_in_cart',
		'woocommerce_cart_hash',
		'woocommerce_recently_viewed',
		'edd_items_in_cart',
		'edd_saved_cart',
		'edd_cart_token',
		'cart',
		'Cart',
		'cart_currency',
		'cart_sig',
		'cart_ts',
		'cart_ver',
		'checkout_*',
		'persistent_shopping_cart',
		'_shopify_essential',
		'_secure_session_id',
		'_secure_account_session_id',
		'_customer_account_shop_sessions',
		// Sessions and logins of web applications.
		'PHPSESSID',
		'__Secure-PHPSESSID',
		'__Host-PHPSESSID',
		'JSESSIO*',
		'CGISESSID',
		'ASP.NET_Sessio*',
		'ASPSESSIO*',
		'.ASPX*',
		'.AspNetCore.*',
		'connect.sid',
		'sessionid',
		'ci_session',
		'laravel_session',
		'_rails_session',
		'rack.session',
		'PLAY_SESSION',
		'remember_user_token',
		'next-auth.*',
		'__Secure-next-auth.*',
		'__Host-next-auth.*',
		'authjs.*',
		'__Secure-authjs.*',
		'__Host-authjs.*',
		'__txn_*',
		'AUTH_SESSION_ID*',
		'KEYCLOAK_SESSION',
		'KEYCLOAK_IDENTITY*',
		'KC_*',
		'auth0*',
		'SAML_*',
		'glt_*',
		'__utp',
		'frontend',
		'CraftSessionId',
		'fe_typo_user',
		'be_typo_user',
		'xf_session',
		'xf_user',
		'bbsessionhash',
		'bbcpsessionhash',
		'bbuserid',
		'bbpassword',
		'wires',
		'wires_challenge',
		'NOPCOMMERCE.AUTH',
		'SecureSessionID-*',
		'mage-cache-sessid',
		'phpMyAdmin',
		'pmaAuth-*',
		'PLESKSESSID',
		// General names. The cookie database gives some of them to companies such as Adform or X, but those keep
		// their cookies on their own domains. On the domain of the site, the name belongs to a login of the site.
		'token',
		'auth_token',
		'auth-token',
		'remember_me',
		'user_session',
		'login',
		'cfid',
		'cftoken',
		'CFID',
		'CFTOKEN',
		// Protection of forms against forged requests.
		'XSRF-TOKEN',
		'csrftoken',
		'_csrf',
		'csrf_*',
		'__RequestVerificationToken*',
		'__AntiXsrfToken',
		'CRAFT_CSRF_TOKEN',
		'xf_csrf',
		'form_key',
		// Firewalls and load balancers in front of the site.
		'__cf*',
		'_cfuvid',
		'cf_clearance',
		'cf_chl_*',
		'cf_ob_info',
		'cf_use_ob',
		'AWSALB*',
		'AWSELB*',
		'aws-waf-token',
		'ARRAffinity*',
		'TiPMix',
		'x-ms-routing-name',
		'GCLB',
		'BIGipServer*',
		'TS01*',
		'INGRESSCOOKIE',
		'SERVERID',
		'SSLB',
		'NSC_*',
		'incap_ses_*',
		'visid_incap_*',
		'nlbi_*',
		'_abck',
		'ak_bmsc',
		'bm_sv',
		'datadome',
		'Datadome',
		'ct_*',
		'apbct_*',
		'spbc_*',
		'jpp_math_pass',
		'ApplicationGatewayAffinity*',
	);

	/**
	 * Embeds that belong to marketing until the site owner gives them another category.
	 */
	public const MAIN_EMBEDS = array( 'youtube', 'vimeo', 'google-maps' );

	/**
	 * The claims by site ID (a network request can switch between sites).
	 *
	 * @var array<int, list<array{pattern: string, service: string, category: string}>>
	 */
	private static array $claims = array();

	/**
	 * Forget the claims. Compiler::clear_cache() calls this after a change of the settings or of the scan results.
	 */
	public static function clear_cache(): void {
		self::$claims = array();
	}

	/**
	 * The consent category that lets a service run.
	 *
	 * @param string $service_id Service ID.
	 */
	public static function get_service_category( string $service_id ): string {
		if ( in_array( $service_id, self::MAIN_EMBEDS, true ) ) {
			$category = self::to_site_category( Recipe_Registry::resolve_service_category( $service_id, 'marketing' ) );
			return self::has_category( $category ) ? $category : self::to_site_category( 'marketing' );
		}
		$service = Service_Registry::get_all()[ $service_id ] ?? null;
		$embed   = null !== $service && 'iframe' === $service->type ? Iframe_Enforcer::get_other_embeds()[ $service_id ] ?? null : null;
		return self::to_site_category( $embed['category'] ?? Recipe_Registry::resolve_service_category( $service_id, $service->category ?? 'marketing' ) );
	}

	/**
	 * The consent category of a cookie.
	 *
	 * @param string $name     Cookie name, or a name with "*" for several cookies.
	 * @param string $fallback Category for a cookie that no service claims.
	 */
	public static function get_category( string $name, string $fallback = '' ): string {
		if ( self::is_protected( $name ) ) {
			return 'necessary';
		}
		foreach ( self::get_claims() as $claim ) {
			if ( self::covers( $claim['pattern'], $name ) ) {
				return $claim['category'];
			}
		}
		return self::to_site_category( $fallback );
	}

	/**
	 * Whether the plugin must never delete the cookie.
	 *
	 * @param string $name Cookie name, or a name with "*".
	 */
	public static function is_protected( string $name ): bool {
		foreach ( self::get_protected_names() as $pattern ) {
			if ( self::covers( $pattern, $name ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The cookies of the last scan that visitors may see: those with a known purpose.
	 *
	 * @return list<array{name: string, category: string, domain: string, duration: string, description: string}>
	 */
	public static function get_scanned_cookies(): array {
		$cookies = array();
		foreach ( (array) ( Cookie_Scanner::get_results()['detected_cookies'] ?? array() ) as $cookie ) {
			$name = is_array( $cookie ) ? (string) ( $cookie['name'] ?? '' ) : '';
			if ( '' === $name ) {
				continue;
			}
			$fallback = (string) ( $cookie['category'] ?? '' );
			// Results from before 1.6.1 call an unknown cookie "necessary".
			if ( Cookie_Scanner::UNCLASSIFIED === ( $cookie['source'] ?? '' ) ) {
				// The cookie database can know the cookie now, after an update of its definitions.
				$record = Cookie_Database::find( $name );
				// A protected cookie is not deleted, but without a record nobody can tell the visitor its duration.
				if ( null === $record && self::is_protected( $name ) && null === Cookie_Table_Builder::find_entry( $name ) ) {
					continue;
				}
				$fallback              = (string) ( $record['category'] ?? '' );
				$cookie['duration']    = $record['retention'] ?? '';
				$cookie['description'] = $record['description'] ?? '';
			}
			$category = self::get_category( $name, $fallback );
			if ( '' === $category ) {
				continue;
			}
			$cookies[] = array(
				'name'        => $name,
				'category'    => $category,
				'domain'      => (string) ( $cookie['domain'] ?? '' ),
				'duration'    => (string) ( $cookie['duration'] ?? '' ),
				'description' => (string) ( $cookie['description'] ?? '' ),
			);
		}
		return $cookies;
	}

	/**
	 * Cookies to delete when the visitor withdraws a whole category, for the "autoClear" option of CookieConsent.
	 *
	 * @param string $category_id Category ID.
	 * @return list<array{name: string}>
	 */
	public static function get_category_rules( string $category_id ): array {
		return self::build_rules( static fn( array $claim ): bool => $claim['category'] === $category_id );
	}

	/**
	 * Cookies to delete when the visitor turns off one service, for its "cookies" option of CookieConsent.
	 *
	 * @param string $service_id  Service ID.
	 * @param string $category_id Category that lists the service in the preferences window.
	 * @return list<array{name: string}>
	 */
	public static function get_service_rules( string $service_id, string $category_id ): array {
		return self::build_rules( static fn( array $claim ): bool => $claim['service'] === $service_id && $claim['category'] === $category_id );
	}

	/**
	 * Rule for a cookie name from the category settings.
	 *
	 * @param string $name Cookie name or pattern.
	 * @return string The rule, or an empty string when the plugin must not delete the cookie.
	 */
	public static function get_own_rule( string $name ): string {
		$pattern = self::to_pattern( $name );
		if ( '' === $pattern || self::is_protected( $pattern ) ) {
			return '';
		}
		return self::to_rule( $pattern, array_filter( self::get_protected_names(), static fn( string $other ): bool => self::may_overlap( $pattern, $other ) ) );
	}

	/**
	 * The name to show and to store for a cookie pattern of a service: "/^fr$/" and "fr$" become "fr".
	 *
	 * @param string $pattern Cookie name or pattern.
	 */
	public static function to_name( string $pattern ): string {
		return trim( rtrim( str_replace( array( '/^', '/', '\\' ), '', $pattern ), '$' ) );
	}

	/**
	 * All claims, the most important first:
	 * 1. names that the site owner gave to a service;
	 * 2. built-in patterns of the services that the site owner set up;
	 * 3. built-in patterns of the services that the last scan found;
	 * 4. built-in patterns of all other services with a script, because a script can also run without a scan;
	 * 5. cookies that only the cookie database knows, and the language cookies of translation plugins.
	 * In one group an exact name comes before a pattern, and a longer pattern before a shorter one.
	 *
	 * @return list<array{pattern: string, service: string, category: string}>
	 */
	private static function get_claims(): array {
		$site_id = get_current_blog_id();
		if ( isset( self::$claims[ $site_id ] ) ) {
			return self::$claims[ $site_id ];
		}

		$settings   = Repository::get_settings();
		$scan       = Cookie_Scanner::get_results();
		$services   = Service_Registry::get_all();
		$groups     = array( array(), array(), array(), array(), array() );
		$configured = array();
		foreach ( (array) ( $settings['services'] ?? array() ) as $service ) {
			if ( ! is_array( $service ) || empty( $service['id'] ) ) {
				continue;
			}
			$id                = (string) $service['id'];
			$configured[ $id ] = true;
			$category          = isset( $services[ $id ] ) ? self::get_service_category( $id ) : self::to_site_category( (string) ( $service['category'] ?? '' ) );
			$built_in          = array_map( array( self::class, 'to_name' ), $services[ $id ]->auto_clear ?? array() );
			foreach ( array_filter( (array) ( $service['cookies'] ?? array() ), 'is_string' ) as $cookie ) {
				$pattern = self::to_pattern( str_starts_with( $cookie, '/' ) ? $cookie : self::to_name( $cookie ) );
				// The settings store a built-in pattern without its anchors. The pattern itself is in the next group.
				if ( '' !== $pattern && ! in_array( self::to_name( $cookie ), $built_in, true ) ) {
					$groups[0][] = self::claim( $pattern, $id, $category );
				}
			}
		}

		$detected = (array) ( $scan['detected_services'] ?? array() );
		foreach ( $services as $id => $service ) {
			$id    = (string) $id;
			$group = isset( $configured[ $id ] ) ? 1 : ( isset( $detected[ $id ] ) ? 2 : 3 );
			// An embed stores its cookies on its own domain. On this site, "player" or "PREF" is another cookie.
			if ( 3 === $group && 'iframe' === $service->type ) {
				continue;
			}
			// With Google Consent Mode the container sets its advertising cookies only after consent for "ad_storage".
			$category = 'google-tag-manager' === $id && ! empty( $settings['gcm']['enabled'] )
				? self::to_site_category( (string) ( $settings['gcm']['mapping']['ad_storage'] ?? 'marketing' ) )
				: self::get_service_category( $id );
			foreach ( $service->auto_clear as $cookie ) {
				$groups[ $group ][] = self::claim( self::to_pattern( $cookie ), $id, $category );
			}
		}

		foreach ( array_keys( self::get_language_cookies() ) as $cookie ) {
			$groups[4][] = self::claim( $cookie, '', self::to_site_category( 'functionality' ) );
		}
		foreach ( (array) ( $scan['detected_cookies'] ?? array() ) as $cookie ) {
			$name = is_array( $cookie ) ? (string) ( $cookie['name'] ?? '' ) : '';
			if ( '' === $name || 'system' === ( $cookie['source'] ?? '' ) ) {
				continue;
			}
			$record = Cookie_Database::find( $name );
			if ( null !== $record ) {
				// The end of such a name can be different for each visitor.
				$pattern     = (string) ( $record['pattern'] ?? $record['name'] );
				$groups[4][] = self::claim( self::covers( $pattern, $name ) ? $pattern : $name, '', self::to_site_category( (string) $record['category'] ) );
			} elseif ( Cookie_Scanner::UNCLASSIFIED !== ( $cookie['source'] ?? '' ) ) {
				$groups[4][] = self::claim( $name, '', self::to_site_category( (string) ( $cookie['category'] ?? '' ) ) );
			}
		}

		foreach ( $groups as &$group ) {
			// The sort keeps the order of equal entries.
			usort( $group, static fn( array $a, array $b ): int => self::get_rank( $a ) <=> self::get_rank( $b ) );
		}
		unset( $group );

		self::$claims[ $site_id ] = array_merge( ...$groups );
		return self::$claims[ $site_id ];
	}

	/**
	 * The language cookies of the active translation plugins, with the key of their duration.
	 *
	 * @return array<string, string>
	 */
	public static function get_language_cookies(): array {
		$cookies = array();
		if ( defined( 'POLYLANG_VERSION' ) || function_exists( 'pll_current_language' ) ) {
			$cookies['pll_language'] = '1y';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$cookies['_icl_visitor_lang_js'] = '24h';
		}
		return $cookies;
	}

	/**
	 * Sort key of a claim in its group. Two services can claim the same cookie in different categories, for
	 * example Google Ads and Google Tag Manager. The marketing category then wins, because it is the strictest.
	 *
	 * @param array{pattern: string, service: string, category: string} $claim Claim.
	 * @return array{int, int, int}
	 */
	private static function get_rank( array $claim ): array {
		return array( strpbrk( $claim['pattern'], '*/' ) ? 1 : 0, -strlen( $claim['pattern'] ), 'marketing' === $claim['category'] ? 0 : 1 );
	}

	/**
	 * Make a claim.
	 *
	 * @param string $pattern  Cookie name, name with "*", or a regular expression between slashes.
	 * @param string $service  Service ID, or an empty string.
	 * @param string $category Category ID.
	 * @return array{pattern: string, service: string, category: string}
	 */
	private static function claim( string $pattern, string $service, string $category ): array {
		return array(
			'pattern'  => $pattern,
			'service'  => $service,
			'category' => $category,
		);
	}

	/**
	 * Turn the selected claims into rules. A rule leaves out the protected cookies and the cookies that an
	 * earlier claim gives to another category.
	 *
	 * @param callable $is_selected Gets a claim and returns whether to use it.
	 * @return list<array{name: string}>
	 */
	private static function build_rules( callable $is_selected ): array {
		$rules     = array();
		$done      = array();
		$earlier   = array();
		$protected = self::get_protected_names();
		foreach ( self::get_claims() as $claim ) {
			$pattern   = $claim['pattern'];
			$previous  = $earlier;
			$earlier[] = $claim;
			if ( ! $is_selected( $claim ) ) {
				continue;
			}
			$others = $protected;
			foreach ( $previous as $other ) {
				if ( $other['category'] !== $claim['category'] ) {
					$others[] = $other['pattern'];
				}
			}
			if ( self::is_covered( $pattern, array_merge( $others, $done ) ) ) {
				continue;
			}
			$done[]  = $pattern;
			$rules[] = array( 'name' => self::to_rule( $pattern, array_filter( $others, static fn( string $other ): bool => self::may_overlap( $pattern, $other ) ) ) );
		}
		return $rules;
	}

	/**
	 * Write a pattern for bootstrap.js: an exact name, or a regular expression between slashes.
	 *
	 * @param string   $pattern  Pattern.
	 * @param string[] $excluded Patterns of the cookies that the rule must not match.
	 */
	private static function to_rule( string $pattern, array $excluded ): string {
		if ( ! strpbrk( $pattern, '*/' ) ) {
			return $pattern;
		}
		$lookahead = array_map( array( self::class, 'to_expression' ), array_values( array_unique( $excluded ) ) );
		$lookahead = $lookahead ? '(?!' . implode( '|', $lookahead ) . ')' : '';
		if ( self::is_expression( $pattern ) ) {
			return $lookahead ? '/^' . $lookahead . '(?=.*?(?:' . substr( $pattern, 1, -1 ) . '))/' : $pattern;
		}
		return '/^' . $lookahead . self::to_expression( $pattern ) . '/';
	}

	/**
	 * The regular expression of a name or of a name with "*", without the start anchor.
	 *
	 * @param string $pattern Pattern.
	 */
	private static function to_expression( string $pattern ): string {
		if ( self::is_expression( $pattern ) ) {
			return '.*?(?:' . substr( $pattern, 1, -1 ) . ')';
		}
		$parts = array_map( static fn( string $part ): string => (string) preg_replace( '/[.+?^${}()|[\]\\\\\/]/', '\\\\$0', $part ), explode( '*', $pattern ) );
		return str_ends_with( $pattern, '*' ) ? implode( '.*', array_slice( $parts, 0, -1 ) ) : implode( '.*', $parts ) . '$';
	}

	/**
	 * Bring a pattern to its short form: "/^_ga/" becomes "_ga*" and "/^fr$/" becomes "fr". Another regular
	 * expression, from the recipe of another plugin, stays as it is.
	 *
	 * @param string $pattern Cookie name or pattern.
	 */
	private static function to_pattern( string $pattern ): string {
		$pattern = trim( $pattern );
		if ( preg_match( '#^/\^([A-Za-z0-9_-]+)(\$?)/$#', $pattern, $match ) ) {
			return $match[1] . ( '$' === $match[2] ? '' : '*' );
		}
		// Only "*" would match every cookie.
		return '' === trim( $pattern, '*' ) ? '' : $pattern;
	}

	/**
	 * Whether the pattern is a regular expression between slashes.
	 *
	 * @param string $pattern Pattern.
	 */
	private static function is_expression( string $pattern ): bool {
		return strlen( $pattern ) > 2 && str_starts_with( $pattern, '/' ) && str_ends_with( $pattern, '/' );
	}

	/**
	 * Whether a pattern matches a name, or every name that another pattern matches.
	 *
	 * @param string $pattern Pattern.
	 * @param string $name    Cookie name or pattern.
	 */
	private static function covers( string $pattern, string $name ): bool {
		if ( $pattern === $name ) {
			return true;
		}
		if ( ! strpbrk( $pattern, '*/' ) || self::is_expression( $name ) ) {
			return false;
		}
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The expression can come from the recipe of another plugin and can be invalid.
		return 1 === @preg_match( '~^' . str_replace( '~', '\~', self::to_expression( $pattern ) ) . '~', $name );
	}

	/**
	 * Whether one of the patterns covers the pattern.
	 *
	 * @param string   $pattern  Pattern.
	 * @param string[] $patterns Patterns.
	 */
	private static function is_covered( string $pattern, array $patterns ): bool {
		foreach ( $patterns as $other ) {
			if ( self::covers( $other, $pattern ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a cookie can exist that both patterns match. The text before the first "*" decides, so the answer
	 * can be true for two patterns that have no cookie in common. That only makes the rule longer.
	 *
	 * @param string $pattern Pattern.
	 * @param string $other   Pattern.
	 */
	private static function may_overlap( string $pattern, string $other ): bool {
		if ( self::is_expression( $pattern ) || self::is_expression( $other ) ) {
			return true;
		}
		$start       = explode( '*', $pattern )[0];
		$other_start = explode( '*', $other )[0];
		return str_starts_with( $start, $other_start ) || str_starts_with( $other_start, $start );
	}

	/**
	 * The names that the plugin never deletes, with the consent cookie and the PHP session cookie of this site.
	 *
	 * @return list<string>
	 */
	private static function get_protected_names(): array {
		$names = self::PROTECTED_NAMES;
		// A server can give the PHP session another name than "PHPSESSID".
		if ( function_exists( 'session_name' ) ) {
			$names[] = (string) session_name();
		}
		$consent = (string) ( Repository::get_settings()['cookie']['name'] ?? '' );
		if ( '' !== $consent ) {
			$names[] = $consent;
		}
		return $names;
	}

	/**
	 * The category as this site names it. Older settings and other plugins use other names, such as "functional".
	 *
	 * @param string $category Category name.
	 */
	private static function to_site_category( string $category ): string {
		$category = sanitize_key( $category );
		return self::has_category( $category ) ? $category : ( Validator::CATEGORY_ALIASES[ $category ] ?? $category );
	}

	/**
	 * Whether the site has the category.
	 *
	 * @param string $category Category ID.
	 */
	private static function has_category( string $category ): bool {
		return in_array( $category, array_column( (array) ( Repository::get_settings()['categories'] ?? array() ), 'id' ), true );
	}
}
