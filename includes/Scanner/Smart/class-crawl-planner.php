<?php
/**
 * Crawl_Planner class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner\Smart;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plans, filters, normalizes and scopes the crawl queue for Smart and Full scan modes.
 */
final class Crawl_Planner {

	/**
	 * Dangerous URL patterns or keywords that should NEVER be crawled to avoid state modification.
	 */
	private const FORBIDDEN_PATTERNS = array(
		'rest_route=',
		'action=logout',
		'action=delete',
		'action=trash',
		'add-to-cart=',
		'remove_item=',
		'undo_item=',
		'empty_cart=',
		'cancel_order=',
		'order_again=',
		'checkout',
		'my-account/lost-password',
		'_wpnonce=',
		'tdcc_audit=',
		'/feed',
		'/feed/',
		'/trackback',
	);

	/**
	 * Non-HTML media extensions to skip during scanning.
	 */
	private const STATIC_EXTENSIONS = array(
		'jpg',
		'jpeg',
		'png',
		'gif',
		'webp',
		'svg',
		'bmp',
		'ico',
		'mp4',
		'webm',
		'ogg',
		'mp3',
		'wav',
		'pdf',
		'zip',
		'gz',
		'tar',
		'doc',
		'docx',
		'xls',
		'xlsx',
		'ppt',
		'pptx',
		'css',
		'js',
		'json',
	);

	/**
	 * Query arguments that represent analytics or campaign tags and should be stripped during canonicalization.
	 */
	private const STRIPPED_QUERY_ARGS = array(
		'utm_source',
		'utm_medium',
		'utm_campaign',
		'utm_term',
		'utm_content',
		'fbclid',
		'gclid',
		'msclkid',
		'mc_cid',
		'mc_eid',
		'ref',
	);

	/**
	 * Result of get_blocked_paths(), or null before the first call.
	 *
	 * @var list<string>|null
	 */
	private ?array $blocked_paths = null;

	/**
	 * Create a crawl planner.
	 *
	 * @param string $home_url Site base URL for origin scoping.
	 */
	public function __construct(
		private readonly string $home_url = ''
	) {
	}

	/**
	 * Normalizes and filters a list of candidate URLs.
	 *
	 * @param string[]             $raw_urls Candidate URLs.
	 * @param array<string, mixed> $rules    Options: 'max_urls' (int), 'exclude_patterns'|'exclude' (list<string>), 'include_patterns'|'include' (list<string>).
	 * @return list<string> Clean, scoped, deduplicated URLs
	 */
	public function plan_queue( array $raw_urls, array $rules = array() ): array {
		$max_urls = (int) ( $rules['max_urls'] ?? 50 );
		$excludes = (array) ( $rules['exclude_patterns'] ?? $rules['exclude'] ?? array() );
		$includes = (array) ( $rules['include_patterns'] ?? $rules['include'] ?? array() );

		$base      = '' !== $this->home_url ? $this->home_url : home_url();
		$base_host = (string) wp_parse_url( $base, PHP_URL_HOST );

		$valid = array();

		foreach ( $raw_urls as $url ) {
			$normalized = $this->normalize_url( $url );
			if ( null === $normalized ) {
				continue;
			}

			if ( ! $this->is_same_host( $normalized, $base_host ) ) {
				continue;
			}

			if ( $this->is_forbidden( $normalized ) ) {
				continue;
			}

			if ( $this->has_static_extension( $normalized ) ) {
				continue;
			}

			if ( ! empty( $excludes ) && $this->matches_rule_set( $normalized, $excludes ) ) {
				continue;
			}

			if ( ! empty( $includes ) && ! $this->matches_rule_set( $normalized, $includes ) ) {
				continue;
			}

			$valid[ $normalized ] = true;

			if ( count( $valid ) >= $max_urls ) {
				break;
			}
		}

		return array_keys( $valid );
	}

	/**
	 * Extracts internal links from an HTML response body for depth-based discovery.
	 *
	 * @param string $html_content Page HTML.
	 * @param string $parent_url   Page URL, used to resolve relative links.
	 * @return list<string>
	 */
	public function extract_internal_links( string $html_content, string $parent_url ): array {
		if ( empty( $html_content ) ) {
			return array();
		}

		$base      = '' !== $this->home_url ? $this->home_url : home_url();
		$base_host = (string) wp_parse_url( $base, PHP_URL_HOST );

		$found = array();

		// Match href="...".
		if ( preg_match_all( '/<a\s+[^>]*?href=["\']([^"\']+)["\']/i', $html_content, $matches ) ) {
			foreach ( $matches[1] as $href ) {
				$href = trim( $href );
				if ( '' === $href || '#' === $href || str_starts_with( $href, 'javascript:' ) || str_starts_with( $href, 'mailto:' ) || str_starts_with( $href, 'tel:' ) ) {
					continue;
				}

				$resolved = $this->resolve_relative_url( $href, $parent_url );
				if ( null !== $resolved && $this->is_same_host( $resolved, $base_host ) && ! $this->is_forbidden( $resolved ) && ! $this->has_static_extension( $resolved ) ) {
					$found[ $this->normalize_url( $resolved ) ?? $resolved ] = true;
				}
			}
		}

		return array_keys( $found );
	}

	/**
	 * Normalizes a URL: parses components, removes query trackers, removes anchors, canonicalizes paths.
	 *
	 * @param string $url URL to normalize.
	 */
	public function normalize_url( string $url ): ?string {
		$parsed = wp_parse_url( trim( $url ) );
		if ( false === $parsed || empty( $parsed['host'] ) || empty( $parsed['scheme'] ) ) {
			return null;
		}

		$scheme = strtolower( $parsed['scheme'] );
		if ( 'http' !== $scheme && 'https' !== $scheme ) {
			return null;
		}

		$host = strtolower( $parsed['host'] );
		$port = isset( $parsed['port'] ) ? ':' . $parsed['port'] : '';
		$path = $parsed['path'] ?? '/';

		// Filter and strip tracking query parameters.
		$query_str = '';
		if ( ! empty( $parsed['query'] ) ) {
			parse_str( $parsed['query'], $query_args );
			foreach ( self::STRIPPED_QUERY_ARGS as $strip_key ) {
				unset( $query_args[ $strip_key ] );
			}
			if ( ! empty( $query_args ) ) {
				ksort( $query_args );
				$query_str = '?' . http_build_query( $query_args );
			}
		}

		return $scheme . '://' . $host . $port . $path . $query_str;
	}

	/**
	 * Check whether a URL has the expected host.
	 *
	 * @param string $url           URL to check.
	 * @param string $expected_host Expected host name.
	 * @return bool True when the hosts match, case-insensitively.
	 */
	private function is_same_host( string $url, string $expected_host ): bool {
		$url_host = (string) wp_parse_url( $url, PHP_URL_HOST );
		return strcasecmp( $url_host, $expected_host ) === 0;
	}

	/**
	 * Check whether a URL contains one of the FORBIDDEN_PATTERNS or has one of the paths of get_blocked_paths().
	 *
	 * @param string $url URL to check.
	 * @return bool True when the URL must not be crawled.
	 */
	private function is_forbidden( string $url ): bool {
		$lower = strtolower( $url );
		foreach ( self::FORBIDDEN_PATTERNS as $pattern ) {
			if ( str_contains( $lower, $pattern ) ) {
				return true;
			}
		}

		$path = (string) wp_parse_url( $lower, PHP_URL_PATH );
		foreach ( $this->get_blocked_paths() as $blocked ) {
			if ( $path === $blocked || str_starts_with( $path, $blocked . '/' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Paths of the admin screens, the login page, the REST API, XML-RPC and WP-Cron on this site.
	 *
	 * @return list<string> Paths in lower case, without a slash at the end.
	 */
	private function get_blocked_paths(): array {
		if ( null === $this->blocked_paths ) {
			$this->blocked_paths = array();
			foreach ( array( admin_url(), wp_login_url(), rest_url(), site_url( 'xmlrpc.php' ), site_url( 'wp-cron.php' ) ) as $address ) {
				$parts = wp_parse_url( $address );
				$path  = strtolower( untrailingslashit( (string) ( $parts['path'] ?? '' ) ) );
				// An address with a query, such as "/?rest_route=/", has the path of another page.
				if ( '' !== $path && empty( $parts['query'] ) ) {
					$this->blocked_paths[] = $path;
				}
			}
		}
		return $this->blocked_paths;
	}

	/**
	 * Check whether a URL points to a static file, for example an image.
	 *
	 * @param string $url URL to check.
	 * @return bool True when the path ends with one of the STATIC_EXTENSIONS.
	 */
	private function has_static_extension( string $url ): bool {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

		return in_array( $ext, self::STATIC_EXTENSIONS, true );
	}

	/**
	 * Tests a URL against a set of wildcard/prefix rules.
	 *
	 * @param string   $url   URL to test.
	 * @param string[] $rules Wildcard or prefix rules.
	 * @return bool
	 */
	private function matches_rule_set( string $url, array $rules ): bool {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );

		foreach ( $rules as $raw_rule ) {
			$rule = trim( $raw_rule );
			if ( '' === $rule ) {
				continue;
			}

			// Wildcard matching: e.g. /shop/* or *contact*.
			if ( str_contains( $rule, '*' ) ) {
				$regex = '#^' . str_replace( '\*', '.*', preg_quote( $rule, '#' ) ) . '$#i';
				if ( preg_match( $regex, $url ) || preg_match( $regex, $path ) ) {
					return true;
				}
			} elseif ( str_starts_with( $rule, '/' ) ) {
				// Path prefix match.
				if ( str_starts_with( $path, $rule ) ) {
					return true;
				}
			} elseif ( str_contains( $url, $rule ) ) {
				// Keyword / Substring match.
				return true;
			}
		}

		return false;
	}

	/**
	 * Resolves a relative URL against a parent base URL.
	 *
	 * @param string $relative Relative URL.
	 * @param string $base_url URL of the page that holds the link.
	 */
	private function resolve_relative_url( string $relative, string $base_url ): ?string {
		if ( str_starts_with( $relative, 'http://' ) || str_starts_with( $relative, 'https://' ) ) {
			return $relative;
		}

		$parsed_parent = wp_parse_url( $base_url );
		if ( false === $parsed_parent || empty( $parsed_parent['host'] ) ) {
			return null;
		}

		$scheme = $parsed_parent['scheme'] ?? 'https';
		$host   = $parsed_parent['host'];
		$port   = isset( $parsed_parent['port'] ) ? ':' . $parsed_parent['port'] : '';
		$base   = $scheme . '://' . $host . $port;

		// Protocol-relative (//example.com/foo).
		if ( str_starts_with( $relative, '//' ) ) {
			return $scheme . ':' . $relative;
		}

		// Root-relative (/foo/bar).
		if ( str_starts_with( $relative, '/' ) ) {
			return $base . $relative;
		}

		// Path-relative (sub/page.html).
		$parent_path = $parsed_parent['path'] ?? '/';
		$dir         = dirname( $parent_path );
		if ( '\\' === $dir || '.' === $dir ) {
			$dir = '/';
		}
		$dir = rtrim( $dir, '/' ) . '/';

		return $base . $dir . $relative;
	}
}
