<?php
/**
 * Url_Discovery class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner\Smart;

use Tuedion\CookieConsent\Scanner\Site_Request;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Discovers URLs across Sitemaps, Navigation Menus, and WordPress Critical System Pages.
 */
final class Url_Discovery {

	/**
	 * Maximum number of nested sitemap child indexes to follow.
	 */
	private const MAX_SUB_SITEMAPS = 5;

	/**
	 * Maximum number of URLs to extract from sitemaps to prevent memory spikes.
	 */
	private const MAX_SITEMAP_URLS = 250;

	/**
	 * Longest time for all sitemap requests together, in seconds.
	 */
	private const MAX_SITEMAP_SECONDS = 30;

	/**
	 * Time when the sitemap requests must end.
	 *
	 * @var float
	 */
	private float $deadline = 0.0;

	/**
	 * Discover all candidate URLs grouped by origin source.
	 *
	 * @param array<string, mixed> $options Optional. Flags include_sitemap, include_menus and include_critical. Default empty array (all on).
	 * @return array{
	 *     sitemap: list<string>,
	 *     menus: list<string>,
	 *     critical: list<string>,
	 *     all: list<string>
	 * }
	 */
	public function discover( array $options = array() ): array {
		$include_sitemap  = (bool) ( $options['include_sitemap'] ?? true );
		$include_menus    = (bool) ( $options['include_menus'] ?? true );
		$include_critical = (bool) ( $options['include_critical'] ?? true );

		$sitemap_urls  = $include_sitemap ? $this->discover_sitemap_urls() : array();
		$menu_urls     = $include_menus ? $this->discover_menu_urls() : array();
		$critical_urls = $include_critical ? $this->discover_critical_urls() : array();

		$all_urls = array_values( array_unique( array_merge( $critical_urls, $menu_urls, $sitemap_urls ) ) );

		return array(
			'sitemap'  => $sitemap_urls,
			'menus'    => $menu_urls,
			'critical' => $critical_urls,
			'all'      => $all_urls,
		);
	}

	/**
	 * Discovers URLs from the sitemaps of WordPress and SEO plugins.
	 *
	 * @return list<string>
	 */
	public function discover_sitemap_urls(): array {
		// The PHP extension SimpleXML is optional. Without it the scan uses the menus and the important pages.
		if ( ! function_exists( 'simplexml_load_string' ) ) {
			return array();
		}

		$urls           = array();
		$this->deadline = microtime( true ) + self::MAX_SITEMAP_SECONDS;

		foreach ( $this->get_sitemap_addresses() as $sitemap_url ) {
			if ( microtime( true ) >= $this->deadline ) {
				break;
			}

			$response = Site_Request::get(
				$sitemap_url,
				array(
					'timeout'    => 8,
					'sslverify'  => (bool) apply_filters( 'tuedion_cookie_crawler_ssl_verify', true ),
					'user-agent' => 'TuedionCookieScanner/3.0; ' . home_url(),
				)
			);

			if ( is_wp_error( $response ) ) {
				continue;
			}

			$status_code = (int) wp_remote_retrieve_response_code( $response );
			if ( $status_code < 200 || $status_code >= 300 ) {
				continue;
			}

			$body = wp_remote_retrieve_body( $response );
			if ( empty( $body ) ) {
				continue;
			}

			$extracted = $this->parse_xml_sitemap( $body );
			if ( ! empty( $extracted ) ) {
				$urls = array_merge( $urls, $extracted );
				// Once we have discovered a working sitemap source with URLs, don't spam other variants.
				if ( count( $urls ) >= self::MAX_SITEMAP_URLS ) {
					break;
				}
			}
		}

		return array_values( array_unique( array_slice( $urls, 0, self::MAX_SITEMAP_URLS ) ) );
	}

	/**
	 * Find the sitemaps of this site: the "Sitemap:" lines of robots.txt, where SEO plugins name their
	 * sitemaps, and the sitemap of WordPress.
	 *
	 * @return list<string>
	 */
	private function get_sitemap_addresses(): array {
		$addresses = array();

		// robots.txt is always at the root of the host, also when WordPress is in a folder.
		$response = Site_Request::get(
			\WP_Http::make_absolute_url( '/robots.txt', home_url( '/' ) ),
			array(
				'timeout'    => 5,
				'sslverify'  => (bool) apply_filters( 'tuedion_cookie_crawler_ssl_verify', true ),
				'user-agent' => 'TuedionCookieScanner/3.0; ' . home_url(),
			)
		);
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response )
			&& preg_match_all( '/^\s*sitemap\s*:\s*(\S+)/im', wp_remote_retrieve_body( $response ), $matches )
		) {
			// On a site in a folder, the file can also name the sitemaps of the other sites on the host.
			$home_path = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
			foreach ( $matches[1] as $address ) {
				if ( Site_Request::is_own_url( $address ) && str_starts_with( (string) wp_parse_url( $address, PHP_URL_PATH ), $home_path ) ) {
					$addresses[] = $address;
				}
			}
		}

		$addresses[] = (string) get_sitemap_url( 'index' );
		return array_values( array_unique( array_filter( $addresses ) ) );
	}

	/**
	 * Parses an XML sitemap or sitemap index string and extracts loc tags.
	 *
	 * @param string $xml_content Sitemap or sitemap index XML.
	 * @return list<string>
	 */
	private function parse_xml_sitemap( string $xml_content ): array {
		$urls = array();

		// Guard against XXE attacks via LIBXML_NONET and internal error tracking.
		$prev_errors = libxml_use_internal_errors( true );

		try {
			$xml = simplexml_load_string( $xml_content, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
			if ( false === $xml ) {
				return array();
			}

			// Case 1: Sitemap Index (<sitemapindex><sitemap><loc>...</loc></sitemap></sitemapindex>).
			if ( isset( $xml->sitemap ) ) {
				$sub_sitemaps = array();
				foreach ( $xml->sitemap as $sitemap_node ) {
					if ( isset( $sitemap_node->loc ) ) {
						$sub_sitemaps[] = (string) $sitemap_node->loc;
					}
				}

				$followed = 0;
				foreach ( $sub_sitemaps as $sub_url ) {
					if ( $followed >= self::MAX_SUB_SITEMAPS || microtime( true ) >= $this->deadline ) {
						break;
					}

					// Follow only child sitemaps on this site: the scanner never contacts other servers.
					if ( ! Site_Request::is_own_url( $sub_url ) ) {
						continue;
					}

					$sub_response = Site_Request::get(
						$sub_url,
						array(
							'timeout'   => 5,
							'sslverify' => (bool) apply_filters( 'tuedion_cookie_crawler_ssl_verify', true ),
						)
					);

					if ( ! is_wp_error( $sub_response ) && wp_remote_retrieve_response_code( $sub_response ) === 200 ) {
						$sub_body = wp_remote_retrieve_body( $sub_response );
						$sub_xml  = simplexml_load_string( $sub_body, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING );
						if ( false !== $sub_xml && isset( $sub_xml->url ) ) {
							foreach ( $sub_xml->url as $url_node ) {
								if ( isset( $url_node->loc ) ) {
									$urls[] = (string) $url_node->loc;
								}
							}
						}
					}
					++$followed;
				}
			}

			// Case 2: Direct Urlset (<urlset><url><loc>...</loc></url></urlset>).
			if ( isset( $xml->url ) ) {
				foreach ( $xml->url as $url_node ) {
					if ( isset( $url_node->loc ) ) {
						$urls[] = (string) $url_node->loc;
					}
				}
			}
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $prev_errors );
		}

		return $urls;
	}

	/**
	 * Discovers URLs defined in registered WordPress navigation menus.
	 *
	 * @return list<string>
	 */
	public function discover_menu_urls(): array {
		$urls  = array();
		$menus = wp_get_nav_menus();

		if ( empty( $menus ) || ! is_array( $menus ) ) {
			return array();
		}

		$home_host = (string) wp_parse_url( home_url(), PHP_URL_HOST );

		foreach ( $menus as $menu ) {
			$items = wp_get_nav_menu_items( $menu->term_id );
			if ( empty( $items ) || ! is_array( $items ) ) {
				continue;
			}

			foreach ( $items as $item ) {
				if ( empty( $item->url ) || ! is_string( $item->url ) ) {
					continue;
				}

				$url = trim( $item->url );
				if ( '' === $url || '#' === $url || str_starts_with( $url, 'javascript:' ) ) {
					continue;
				}

				$url_host = (string) wp_parse_url( $url, PHP_URL_HOST );
				// Only retain menu URLs that belong to this WordPress site.
				if ( '' === $url_host || strcasecmp( $url_host, $home_host ) === 0 ) {
					$urls[] = $url;
				}
			}
		}

		return array_values( array_unique( $urls ) );
	}

	/**
	 * Discovers critical system pages (Front page, blog, privacy policy, WooCommerce core pages).
	 *
	 * @return list<string>
	 */
	public function discover_critical_urls(): array {
		$urls = array(
			home_url( '/' ),
		);

		// Blog / Posts page.
		$page_for_posts = (int) get_option( 'page_for_posts' );
		if ( $page_for_posts > 0 ) {
			$permalink = get_permalink( $page_for_posts );
			if ( $permalink ) {
				$urls[] = $permalink;
			}
		}

		// Privacy Policy page.
		$privacy_page = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $privacy_page > 0 ) {
			$permalink = get_permalink( $privacy_page );
			if ( $permalink ) {
				$urls[] = $permalink;
			}
		}

		// WooCommerce core pages if active.
		if ( function_exists( 'wc_get_page_id' ) ) {
			$wc_pages = array( 'shop', 'cart', 'checkout', 'myaccount' );
			foreach ( $wc_pages as $wc_key ) {
				$page_id = (int) wc_get_page_id( $wc_key );
				if ( $page_id > 0 ) {
					$permalink = get_permalink( $page_id );
					if ( $permalink ) {
						$urls[] = $permalink;
					}
				}
			}
		}

		// Contact page heuristics (often holds Google Maps, reCAPTCHA, form trackers).
		$contact_pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 3,
				'name__in'       => array( 'contact', 'kontakt', 'iletisim', 'contact-us', 'contactus' ),
			)
		);

		foreach ( $contact_pages as $c_page ) {
			$permalink = get_permalink( $c_page->ID );
			if ( $permalink ) {
				$urls[] = $permalink;
			}
		}

		return array_values( array_unique( $urls ) );
	}
}
