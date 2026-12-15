<?php
/**
 * Content_Sampler class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Scanner\Quick;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Intelligent Content Sampler for Quick Scan.
 * Supports Representative, Recently Modified, Recently Published, and Random strategies.
 */
final class Content_Sampler {

	public const STRATEGY_REPRESENTATIVE    = 'representative';
	public const STRATEGY_RECENTLY_MODIFIED = 'recently_modified';
	public const STRATEGY_RECENTLY_PUB      = 'recently_published';
	public const STRATEGY_RANDOM            = 'random';

	/**
	 * Resolve representative target URLs based on requested content types, strategy, and sample limit.
	 *
	 * @param string[] $target_types Slugs of post types to include (e.g. ['home', 'page', 'post', 'product']).
	 * @param string   $strategy     One of Content_Sampler::STRATEGY_*.
	 * @param int      $sample_limit Maximum target URLs to return (default: 20).
	 * @param string   $param        Query parameter to append, for example from Audit_Request::get_query_param().
	 * @return list<array{key: string, label: string, url: string, post_id: int|null}>
	 */
	public static function sample(
		array $target_types = array( 'home', 'page', 'post' ),
		string $strategy = self::STRATEGY_REPRESENTATIVE,
		int $sample_limit = 20,
		string $param = 'tdcc_safe=1'
	): array {
		// Normalize if the first argument is an options array with targets, strategy or sample size keys.
		if ( isset( $target_types['targets'] ) || isset( $target_types['strategy'] ) || isset( $target_types['sample_size'] ) || isset( $target_types['sample_limit'] ) ) {
			$strategy     = (string) ( $target_types['strategy'] ?? $strategy );
			$sample_limit = (int) ( $target_types['sample_size'] ?? $target_types['sample_limit'] ?? $sample_limit );
			$param        = (string) ( $target_types['param'] ?? $param );
			$target_types = (array) ( $target_types['targets'] ?? array( 'home', 'page', 'post' ) );
		}

		// Ensure all target types are flat strings.
		$target_types = array_values( array_filter( array_map( 'strval', $target_types ), static fn( $t ) => '' !== $t ) );

		$results   = array();
		$seen_urls = array();

		// 1. Home Page is ALWAYS priority #1
		$home_url                     = home_url( '/?' . $param );
		$front_page_id                = (int) get_option( 'page_on_front' );
		$results[]                    = array(
			'key'     => 'home',
			'label'   => __( 'Front Page / Home', 'tuedion-cookie' ),
			'url'     => $home_url,
			'post_id' => $front_page_id ? $front_page_id : null,
		);
		$seen_urls[ home_url( '/' ) ] = true;

		if ( $sample_limit <= 1 ) {
			return $results;
		}

		$remaining_slots = $sample_limit - 1;
		$front_page_id   = (int) get_option( 'page_on_front' );

		// Orderby / Order configuration.
		$orderby = match ( $strategy ) {
			self::STRATEGY_RECENTLY_MODIFIED => 'modified',
			self::STRATEGY_RANDOM            => 'rand',
			default                          => 'date',
		};
		$order = ( self::STRATEGY_RANDOM === $strategy ) ? '' : 'DESC';

		// 2. Iterate requested types
		$non_home_types = array_values( array_filter( $target_types, static fn( $t ) => is_string( $t ) && 'home' !== $t && '' !== $t ) );
		if ( empty( $non_home_types ) ) {
			return $results;
		}

		// Calculate per-type allocation.
		$per_type_slots = max( 1, (int) ceil( $remaining_slots / count( $non_home_types ) ) );

		foreach ( $non_home_types as $type_slug ) {
			if ( ! is_string( $type_slug ) || empty( $type_slug ) ) {
				continue;
			}

			if ( count( $results ) >= $sample_limit ) {
				break;
			}

			// A. Special WooCommerce Product & Shop.
			if ( 'product' === $type_slug && class_exists( 'WooCommerce' ) ) {
				$shop_id = (int) get_option( 'woocommerce_shop_page_id' );
				if ( $shop_id > 0 ) {
					$shop_url = (string) get_permalink( $shop_id );
					if ( '' !== $shop_url && ! isset( $seen_urls[ $shop_url ] ) ) {
						$seen_urls[ $shop_url ] = true;
						$sep                    = str_contains( $shop_url, '?' ) ? '&' : '?';
						$results[]              = array(
							'key'     => 'product_shop',
							'label'   => __( 'WooCommerce Shop', 'tuedion-cookie' ),
							'url'     => $shop_url . $sep . $param,
							'post_id' => $shop_id,
						);
					}
				}
			}

			// Query posts for this type.
			$fetch_slots = $per_type_slots;
			if ( 'page' === $type_slug && $front_page_id > 0 ) {
				++$fetch_slots;
			}

			$query_args = array(
				'post_type'      => $type_slug,
				'post_status'    => 'publish',
				'posts_per_page' => $fetch_slots,
				'orderby'        => $orderby,
				'order'          => $order,
				'no_found_rows'  => true,
			);

			$posts      = get_posts( $query_args );
			$cpt_obj    = get_post_type_object( $type_slug );
			$type_label = $cpt_obj ? ( $cpt_obj->labels->singular_name ?? $cpt_obj->label ) : ucfirst( $type_slug );

			foreach ( $posts as $p ) {
				if ( 'page' === $type_slug && $front_page_id > 0 && (int) $p->ID === $front_page_id ) {
					continue;
				}
				if ( count( $results ) >= $sample_limit ) {
					break;
				}

				$permalink = (string) get_permalink( $p->ID );
				if ( '' === $permalink || isset( $seen_urls[ $permalink ] ) ) {
					continue;
				}

				$seen_urls[ $permalink ] = true;
				$sep                     = str_contains( $permalink, '?' ) ? '&' : '?';

				$results[] = array(
					'key'     => $type_slug,
					'label'   => sprintf( '%s: %s', $type_label, get_the_title( $p ) ),
					'url'     => $permalink . $sep . $param,
					'post_id' => $p->ID,
				);
			}
		}

		return (array) apply_filters( 'tuedion_cookie_scanner_quick_sample', $results, $target_types, $strategy );
	}
}
