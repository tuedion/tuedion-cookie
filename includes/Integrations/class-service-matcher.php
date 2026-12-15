<?php
/**
 * Service_Matcher class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Host-aware, URL-safe matcher for identifying services by script URL, iframe embed, or handle.
 */
final class Service_Matcher {

	/**
	 * Match an enqueued script by handle and/or src URL.
	 *
	 * @param string $handle Script handle.
	 * @param string $src    Optional. Script URL. Default empty.
	 * @return array{service: Service_Definition, evidence_type: string, matched_value: string, weight: int}|null
	 */
	public static function match_script( string $handle, string $src = '' ): ?array {
		$services = Service_Registry::get_all();

		// 1. Check SRC URL first (Highest confidence signal: +40)
		if ( '' !== $src ) {
			$src_host       = (string) wp_parse_url( $src, PHP_URL_HOST );
			$src_path       = (string) wp_parse_url( $src, PHP_URL_PATH );
			$src_host_lower = strtolower( $src_host );

			if ( '' !== $src_host_lower ) {
				foreach ( $services as $service ) {
					foreach ( $service->domains as $domain ) {
						$domain_lower = strtolower( $domain );
						$host_matches = ( $src_host_lower === $domain_lower || str_ends_with( $src_host_lower, '.' . $domain_lower ) );

						if ( $host_matches ) {
							// If script has specific path patterns, check them.
							if ( ! empty( $service->script_patterns ) ) {
								foreach ( $service->script_patterns as $path_pat ) {
									if ( str_contains( $src_path, $path_pat ) ) {
										return array(
											'service' => $service,
											'evidence_type' => 'script_url',
											'matched_value' => $src_host_lower . $path_pat,
											'weight'  => 40,
										);
									}
								}
							} else {
								return array(
									'service'       => $service,
									'evidence_type' => 'script_domain',
									'matched_value' => $src_host_lower,
									'weight'        => 40,
								);
							}
						}
					}
				}
			}

			// Analytics software that the site hosts itself, on any domain.
			foreach ( $services as $service ) {
				foreach ( $service->own_host_files as $file ) {
					if ( str_ends_with( $src_path, $file ) ) {
						return array(
							'service'       => $service,
							'evidence_type' => 'script_url',
							'matched_value' => $src_host_lower . $src_path,
							'weight'        => 40,
						);
					}
				}
			}
		}

		// 2. Check WP Handle (+15 weight)
		if ( '' !== $handle ) {
			$handle_lower = strtolower( $handle );
			foreach ( $services as $service ) {
				foreach ( $service->wp_handles as $h ) {
					if ( strtolower( $h ) === $handle_lower ) {
						return array(
							'service'       => $service,
							'evidence_type' => 'wp_handle',
							'matched_value' => $handle,
							'weight'        => 15,
						);
					}
				}
			}
		}

		return null;
	}

	/**
	 * Match an iframe embed by SRC URL.
	 *
	 * @param string $src Iframe URL.
	 * @return array{service: Service_Definition, evidence_type: string, matched_value: string, weight: int}|null
	 */
	public static function match_iframe( string $src ): ?array {
		if ( '' === $src ) {
			return null;
		}

		$src_host = strtolower( (string) wp_parse_url( $src, PHP_URL_HOST ) );
		$src_path = (string) wp_parse_url( $src, PHP_URL_PATH );
		if ( '' === $src_host ) {
			return null;
		}

		$services = Service_Registry::get_all();

		foreach ( $services as $service ) {
			if ( 'iframe' !== $service->type && empty( $service->iframe_patterns ) ) {
				continue;
			}

			foreach ( $service->domains as $domain ) {
				$domain_lower = strtolower( $domain );
				$host_matches = ( $src_host === $domain_lower || str_ends_with( $src_host, '.' . $domain_lower ) );

				if ( $host_matches ) {
					if ( ! empty( $service->iframe_patterns ) ) {
						foreach ( $service->iframe_patterns as $pat ) {
							$pat_lower = strtolower( $pat );
							if ( str_contains( $pat_lower, '/' ) ) {
								[$expected_host, $expected_path] = explode( '/', $pat_lower, 2 );
								if ( ( $src_host === $expected_host || str_ends_with( $src_host, '.' . $expected_host ) )
									&& str_contains( $src_path, $expected_path ) ) {
									return array(
										'service'       => $service,
										'evidence_type' => 'iframe_embed',
										'matched_value' => $pat,
										'weight'        => 40,
									);
								}
							} elseif ( $src_host === $pat_lower || str_ends_with( $src_host, '.' . $pat_lower ) ) {
								return array(
									'service'       => $service,
									'evidence_type' => 'iframe_domain',
									'matched_value' => $domain,
									'weight'        => 40,
								);
							}
						}
					} else {
						return array(
							'service'       => $service,
							'evidence_type' => 'iframe_domain',
							'matched_value' => $domain,
							'weight'        => 40,
						);
					}
				}
			}
		}

		return null;
	}

	/**
	 * Match inline code snippets against known tracking signatures.
	 *
	 * @param string $inline_code Inline script code.
	 * @return array{service: Service_Definition, evidence_type: string, matched_value: string, weight: int}|null
	 */
	public static function match_inline( string $inline_code ): ?array {
		if ( '' === $inline_code ) {
			return null;
		}

		$services = Service_Registry::get_all();

		foreach ( $services as $service ) {
			foreach ( $service->inline_patterns as $pattern ) {
				if ( str_contains( $inline_code, $pattern ) ) {
					return array(
						'service'       => $service,
						'evidence_type' => 'inline_signature',
						'matched_value' => $pattern,
						'weight'        => 30,
					);
				}
			}
		}

		return null;
	}
}
