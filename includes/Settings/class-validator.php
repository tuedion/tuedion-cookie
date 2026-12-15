<?php
/**
 * Validator class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Settings;

use Tuedion\CookieConsent\Integrations\Google\Gcm_Mapping;
use Tuedion\CookieConsent\Logs\Client_Ip;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validates and sanitizes the plugin settings.
 */
final class Validator {

	/**
	 * Other names for the built-in categories, from old versions and from imported services.
	 */
	public const CATEGORY_ALIASES = array(
		'functional'         => 'functionality',
		'function'           => 'functionality',
		'essential'          => 'necessary',
		'strictly-necessary' => 'necessary',
		'strictly_necessary' => 'necessary',
		'statistics'         => 'analytics',
		'stats'              => 'analytics',
		'performance'        => 'analytics',
		'advertising'        => 'marketing',
		'advertisement'      => 'marketing',
		'advertisements'     => 'marketing',
		'ads'                => 'marketing',
		'ad'                 => 'marketing',
		'targeting'          => 'marketing',
	);

	/**
	 * Validate and sanitize complete settings payload.
	 *
	 * @param array<string, mixed> $settings Settings to validate.
	 * @return array{valid: bool, errors: list<string>, sanitized: array<string, mixed>}
	 */
	public static function validate( array $settings ): array {
		$errors    = array();
		$sanitized = Defaults::get();

		// 1. Status validation
		$status = $settings['status'] ?? Schema::STATUS_DRAFT;
		if ( in_array( $status, Schema::ALLOWED_STATUSES, true ) ) {
			$sanitized['status'] = $status;
		} else {
			$errors[] = sprintf(
				/* translators: %s: invalid status */
				esc_html__( 'Invalid operation status: %s', 'tuedion-cookie' ),
				esc_html( (string) $status )
			);
		}

		// 2. Revision validation
		$revision              = (int) ( $settings['revision'] ?? 1 );
		$sanitized['revision'] = max( 1, $revision );

		// 3. Storage / Cookie validation
		if ( isset( $settings['cookie'] ) && is_array( $settings['cookie'] ) ) {
			$raw_cookie  = $settings['cookie'];
			$cookie_name = sanitize_key( $raw_cookie['name'] ?? 'cc_cookie' );
			if ( empty( $cookie_name ) || ! preg_match( '/^[a-zA-Z0-9_\-]+$/', $cookie_name ) ) {
				$cookie_name = 'cc_cookie';
			}

			$expires_after_days = (int) ( $raw_cookie['expiresAfterDays'] ?? 182 );
			$expires_after_days = max( 1, min( 730, $expires_after_days ) );

			$same_site = (string) ( $raw_cookie['sameSite'] ?? 'Lax' );
			if ( ! in_array( $same_site, array( 'Lax', 'Strict', 'None' ), true ) ) {
				$same_site = 'Lax';
			}

			$sanitized['cookie'] = array(
				'name'             => $cookie_name,
				'expiresAfterDays' => $expires_after_days,
				'domain'           => sanitize_text_field( $raw_cookie['domain'] ?? '' ),
				'path'             => sanitize_text_field( $raw_cookie['path'] ?? '/' ),
				'sameSite'         => $same_site,
				'secure'           => ! empty( $raw_cookie['secure'] ) || is_ssl(),
				'useLocalStorage'  => ! empty( $raw_cookie['useLocalStorage'] ),
			);
		}

		// 4. GUI Options validation
		if ( isset( $settings['banner'] ) && is_array( $settings['banner'] ) ) {
			$allowed_banner_layouts   = array( 'box', 'box wide', 'box inline', 'cloud', 'cloud inline', 'bar', 'bar inline' );
			$allowed_banner_positions = array(
				'bottom-right',
				'bottom-left',
				'bottom-center',
				'top-right',
				'top-left',
				'top-center',
				'middle-right',
				'middle-left',
				'middle-center',
			);

			$banner_layout = (string) ( $settings['banner']['layout'] ?? 'box' );
			$banner_pos    = (string) ( $settings['banner']['position'] ?? 'bottom-right' );

			$sanitized['banner'] = array(
				'layout'               => in_array( $banner_layout, $allowed_banner_layouts, true ) ? $banner_layout : 'box',
				'position'             => in_array( $banner_pos, $allowed_banner_positions, true ) ? $banner_pos : 'bottom-right',
				'equal_weight_buttons' => ! empty( $settings['banner']['equal_weight_buttons'] ),
				'show_reject_button'   => ! empty( $settings['banner']['show_reject_button'] ),
				'show_manage_button'   => ! empty( $settings['banner']['show_manage_button'] ),
			);
		}

		// 4b. Preferences Modal Options validation
		if ( isset( $settings['preferences'] ) && is_array( $settings['preferences'] ) ) {
			$allowed_pref_layouts   = array( 'box', 'bar', 'bar wide' );
			$allowed_pref_positions = array( 'right', 'left' );

			$pref_layout = (string) ( $settings['preferences']['layout'] ?? 'box' );
			$pref_pos    = (string) ( $settings['preferences']['position'] ?? 'right' );

			$sanitized['preferences'] = array(
				'layout'   => in_array( $pref_layout, $allowed_pref_layouts, true ) ? $pref_layout : 'box',
				'position' => in_array( $pref_pos, $allowed_pref_positions, true ) ? $pref_pos : 'right',
			);
		}

		// 4c. Trigger Options validation
		if ( isset( $settings['trigger'] ) && is_array( $settings['trigger'] ) ) {
			$raw_trig             = $settings['trigger'];
			$allowed_modes        = array( 'both', 'icon', 'text' );
			$allowed_positions    = array( 'bottom-left', 'bottom-right', 'top-left', 'top-right' );
			$allowed_visibilities = array( 'after_choice', 'always' );

			$mode       = (string) ( $raw_trig['mode'] ?? 'both' );
			$pos        = (string) ( $raw_trig['position'] ?? 'bottom-left' );
			$mobile_pos = (string) ( $raw_trig['mobile_position'] ?? 'bottom-left' );
			$vis        = (string) ( $raw_trig['visibility_policy'] ?? 'after_choice' );

			$sanitized['trigger'] = array(
				'enabled'           => ! empty( $raw_trig['enabled'] ),
				'mode'              => in_array( $mode, $allowed_modes, true ) ? $mode : 'both',
				'position'          => in_array( $pos, $allowed_positions, true ) ? $pos : 'bottom-left',
				'offset_x'          => max( 0, min( 300, (int) ( $raw_trig['offset_x'] ?? 20 ) ) ),
				'offset_y'          => max( 0, min( 300, (int) ( $raw_trig['offset_y'] ?? 20 ) ) ),
				'mobile_position'   => in_array( $mobile_pos, $allowed_positions, true ) ? $mobile_pos : 'bottom-left',
				'mobile_offset_x'   => max( 0, min( 300, (int) ( $raw_trig['mobile_offset_x'] ?? 16 ) ) ),
				'mobile_offset_y'   => max( 0, min( 300, (int) ( $raw_trig['mobile_offset_y'] ?? 16 ) ) ),
				'visibility_policy' => in_array( $vis, $allowed_visibilities, true ) ? $vis : 'after_choice',
				'path_exclusions'   => sanitize_textarea_field( (string) ( $raw_trig['path_exclusions'] ?? '' ) ),
				'aria_label'        => sanitize_text_field( (string) ( $raw_trig['aria_label'] ?? '' ) ),
			);
		}

		// 4c. Theme & Color Palette validation
		if ( isset( $settings['theme'] ) && is_array( $settings['theme'] ) ) {
			$sanitized['theme'] = Theme_Manager::resolve( $settings['theme'] );
		}

		// 5. Categories validation (Strict: at least one readOnly category must exist)
		if ( isset( $settings['categories'] ) && is_array( $settings['categories'] ) ) {
			$valid_categories = array();
			$has_read_only    = false;
			$seen_ids         = array();

			foreach ( $settings['categories'] as $cat ) {
				if ( ! is_array( $cat ) || empty( $cat['id'] ) ) {
					continue;
				}

				$cat_id = sanitize_key( (string) $cat['id'] );
				if ( empty( $cat_id ) || isset( $seen_ids[ $cat_id ] ) ) {
					continue;
				}
				$seen_ids[ $cat_id ] = true;

				$is_read_only = ! empty( $cat['readOnly'] );
				if ( $is_read_only ) {
					$has_read_only = true;
				}

				$auto_clear = array();
				if ( ! empty( $cat['autoClear'] ) && is_array( $cat['autoClear'] ) ) {
					foreach ( $cat['autoClear'] as $ac ) {
						if ( is_array( $ac ) && ! empty( $ac['name'] ) ) {
							$auto_clear[] = array(
								'name' => sanitize_text_field( (string) $ac['name'] ),
								'path' => sanitize_text_field( (string) ( $ac['path'] ?? '/' ) ),
							);
						}
					}
				}

				$valid_categories[] = array(
					'id'          => $cat_id,
					'label'       => sanitize_text_field( (string) ( $cat['label'] ?? $cat_id ) ),
					'description' => self::sanitize_html( (string) ( $cat['description'] ?? '' ) ),
					'readOnly'    => $is_read_only,
					'enabled'     => $is_read_only ? true : ! empty( $cat['enabled'] ),
					'autoClear'   => $auto_clear,
				);
			}

			if ( ! $has_read_only ) {
				$errors[] = esc_html__( 'At least one strictly necessary category (readOnly) must be configured.', 'tuedion-cookie' );
			} else {
				$sanitized['categories'] = $valid_categories;
			}
		}

		// 6. Services validation
		if ( isset( $settings['services'] ) && is_array( $settings['services'] ) ) {
			$valid_services = array();
			$category_ids   = array_column( $sanitized['categories'], 'id' );

			// Categories for a service whose own category does not exist, the strictest first. Never a
			// read-only category: its services run without consent.
			$optional_ids = array_column( array_filter( $sanitized['categories'], static fn( array $cat ): bool => ! $cat['readOnly'] ), 'id' );
			$fallback_ids = array_values( array_unique( array_merge( array_intersect( array( 'marketing', 'functionality' ), $optional_ids ), $optional_ids ) ) );

			foreach ( $settings['services'] as $svc ) {
				if ( ! is_array( $svc ) || empty( $svc['id'] ) ) {
					continue;
				}

				$svc_id = sanitize_key( (string) $svc['id'] );
				$cat_id = sanitize_key( (string) ( $svc['category'] ?? '' ) );

				// A category of the site wins over an alias with the same name.
				if ( ! in_array( $cat_id, $category_ids, true ) ) {
					$cat_id = self::CATEGORY_ALIASES[ $cat_id ] ?? $cat_id;
				}

				// Without an optional category the service keeps the missing one. Its scripts then stay blocked.
				if ( ! in_array( $cat_id, $category_ids, true ) && array() !== $fallback_ids ) {
					$cat_id = $fallback_ids[0];
				}

				$valid_service = array(
					'id'          => $svc_id,
					'label'       => sanitize_text_field( (string) ( $svc['label'] ?? $svc_id ) ),
					'category'    => $cat_id,
					'description' => self::sanitize_html( (string) ( $svc['description'] ?? '' ) ),
					'cookies'     => is_array( $svc['cookies'] ?? null ) ? array_map( 'sanitize_text_field', $svc['cookies'] ) : array(),
				);
				$domains       = self::sanitize_domains( $svc['domains'] ?? array() );
				if ( $domains ) {
					$valid_service['domains'] = $domains;
				}
				$valid_services[] = $valid_service;
			}

			$sanitized['services'] = $valid_services;
		}

		// 7. Advanced options
		if ( isset( $settings['advanced'] ) && is_array( $settings['advanced'] ) ) {
			$sanitized['advanced'] = array(
				'clean_on_uninstall' => ! empty( $settings['advanced']['clean_on_uninstall'] ),
				'debug_mode'         => ! empty( $settings['advanced']['debug_mode'] ),
				'script_blocking'    => isset( $settings['advanced']['script_blocking'] ) ? (bool) $settings['advanced']['script_blocking'] : true,
				'iframe_blocking'    => isset( $settings['advanced']['iframe_blocking'] ) ? (bool) $settings['advanced']['iframe_blocking'] : true,
				'reload_on_revoke'   => ! empty( $settings['advanced']['reload_on_revoke'] ),
				'video_thumbnails'   => ! empty( $settings['advanced']['video_thumbnails'] ),
			);
		}

		// 8. Google Consent Mode v2 options
		if ( isset( $settings['gcm'] ) && is_array( $settings['gcm'] ) ) {
			$gcm           = $settings['gcm'];
			$default_gcm   = Defaults::get()['gcm'];
			$valid_mapping = $default_gcm['mapping'];

			if ( isset( $gcm['mapping'] ) && is_array( $gcm['mapping'] ) ) {
				$category_ids = array_column( $sanitized['categories'] ?? array(), 'id' );
				foreach ( $gcm['mapping'] as $signal => $cat_id ) {
					$signal_key = sanitize_key( (string) $signal );
					$target_cat = sanitize_key( (string) $cat_id );
					if ( in_array( $target_cat, $category_ids, true ) || 'necessary' === $target_cat ) {
						$valid_mapping[ $signal_key ] = $target_cat;
					}
				}
			}

			$sanitized['gcm'] = array(
				'enabled'            => ! empty( $gcm['enabled'] ),
				'wait_for_update'    => max( 100, min( 5000, (int) ( $gcm['wait_for_update'] ?? 500 ) ) ),
				'ads_data_redaction' => ! empty( $gcm['ads_data_redaction'] ),
				'url_passthrough'    => ! empty( $gcm['url_passthrough'] ),
				'block_gtm'          => ! empty( $gcm['block_gtm'] ),
				'mapping'            => $valid_mapping,
				'ad_services'        => isset( $gcm['ad_services'] ) && is_array( $gcm['ad_services'] )
					? Gcm_Mapping::sanitize_service_ids( $gcm['ad_services'] )
					: $default_gcm['ad_services'],
				'analytics_services' => isset( $gcm['analytics_services'] ) && is_array( $gcm['analytics_services'] )
					? Gcm_Mapping::sanitize_service_ids( $gcm['analytics_services'] )
					: $default_gcm['analytics_services'],
			);
		}

		// 9. Consent logging options
		if ( isset( $settings['logging'] ) && is_array( $settings['logging'] ) ) {
			$logging              = $settings['logging'];
			$client_ip_header     = is_string( $logging['client_ip_header'] ?? null ) ? $logging['client_ip_header'] : '';
			$sanitized['logging'] = array(
				'enabled'          => ! empty( $logging['enabled'] ),
				'retention_days'   => max( 7, min( 730, (int) ( $logging['retention_days'] ?? 90 ) ) ),
				'client_ip_header' => isset( Client_Ip::HEADERS[ $client_ip_header ] ) ? $client_ip_header : '',
				'trusted_proxies'  => is_array( $logging['trusted_proxies'] ?? null ) ? Client_Ip::sanitize_proxies( $logging['trusted_proxies'] ) : array(),
			);
		}

		// 10. Theme & Colors validation
		if ( isset( $settings['theme'] ) && is_array( $settings['theme'] ) ) {
			$sanitized['theme'] = Theme_Manager::resolve( $settings['theme'] );
		}

		// 11. Legal URLs & Titles validation
		if ( isset( $settings['legal'] ) && is_array( $settings['legal'] ) ) {
			$raw_legal   = $settings['legal'];
			$clean_legal = array(
				'privacy_url'    => esc_url_raw( (string) ( $raw_legal['privacy_url'] ?? '' ) ),
				'terms_url'      => esc_url_raw( (string) ( $raw_legal['terms_url'] ?? '' ) ),
				'privacy_title'  => sanitize_text_field( (string) ( $raw_legal['privacy_title'] ?? '' ) ),
				'terms_title'    => sanitize_text_field( (string) ( $raw_legal['terms_title'] ?? '' ) ),
				'privacy_urls'   => array(),
				'terms_urls'     => array(),
				'privacy_titles' => array(),
				'terms_titles'   => array(),
			);

			if ( isset( $raw_legal['privacy_urls'] ) && is_array( $raw_legal['privacy_urls'] ) ) {
				foreach ( $raw_legal['privacy_urls'] as $l => $u ) {
					$clean_legal['privacy_urls'][ sanitize_key( (string) $l ) ] = esc_url_raw( (string) $u );
				}
			}

			if ( isset( $raw_legal['terms_urls'] ) && is_array( $raw_legal['terms_urls'] ) ) {
				foreach ( $raw_legal['terms_urls'] as $l => $u ) {
					$clean_legal['terms_urls'][ sanitize_key( (string) $l ) ] = esc_url_raw( (string) $u );
				}
			}

			if ( isset( $raw_legal['privacy_titles'] ) && is_array( $raw_legal['privacy_titles'] ) ) {
				foreach ( $raw_legal['privacy_titles'] as $l => $t ) {
					$clean_legal['privacy_titles'][ sanitize_key( (string) $l ) ] = sanitize_text_field( (string) $t );
				}
			}

			if ( isset( $raw_legal['terms_titles'] ) && is_array( $raw_legal['terms_titles'] ) ) {
				foreach ( $raw_legal['terms_titles'] as $l => $t ) {
					$clean_legal['terms_titles'][ sanitize_key( (string) $l ) ] = sanitize_text_field( (string) $t );
				}
			}

			$sanitized['legal'] = $clean_legal;
		}

		// 12. Languages validation
		if ( isset( $settings['languages'] ) && is_array( $settings['languages'] ) ) {
			$raw_lang       = $settings['languages'];
			$default_locale = sanitize_key( (string) ( $raw_lang['default_locale'] ?? 'en' ) );
			$auto_detect    = sanitize_key( (string) ( $raw_lang['auto_detect'] ?? 'browser' ) );
			$supported      = array();
			if ( ! empty( $raw_lang['supported_locales'] ) && is_array( $raw_lang['supported_locales'] ) ) {
				foreach ( $raw_lang['supported_locales'] as $loc ) {
					$loc_key = sanitize_key( (string) $loc );
					if ( '' !== $loc_key ) {
						$supported[] = $loc_key;
					}
				}
			}
			if ( empty( $supported ) ) {
				$supported = array( 'en', 'tr' );
			}
			$sanitized['languages'] = array(
				'default_locale'    => '' !== $default_locale ? $default_locale : 'en',
				'auto_detect'       => in_array( $auto_detect, array( 'browser', 'document', 'off' ), true ) ? $auto_detect : 'browser',
				'supported_locales' => array_values( array_unique( $supported ) ),
			);
		}

		// 13. Scheduled Scanner Cron validation
		if ( isset( $settings['scanner'] ) && is_array( $settings['scanner'] ) ) {
			$raw_scanner = $settings['scanner'];
			$schedule    = (string) ( $raw_scanner['schedule'] ?? 'weekly' );
			if ( ! in_array( $schedule, array( 'daily', 'weekly', 'monthly' ), true ) ) {
				$schedule = 'weekly';
			}
			$alert_email = sanitize_email( (string) ( $raw_scanner['alert_email'] ?? '' ) );

			$sanitized_targets = array( 'home' );
			if ( ! empty( $raw_scanner['scan_targets'] ) && is_array( $raw_scanner['scan_targets'] ) ) {
				foreach ( $raw_scanner['scan_targets'] as $target ) {
					$clean_target = sanitize_key( (string) $target );
					if ( '' !== $clean_target && ! in_array( $clean_target, $sanitized_targets, true ) ) {
						$sanitized_targets[] = $clean_target;
					}
				}
			} else {
				$sanitized_targets = array( 'home', 'page', 'post' );
			}

			$sanitized['scanner'] = array(
				'cron_enabled' => ! empty( $raw_scanner['cron_enabled'] ),
				'schedule'     => $schedule,
				'alert_email'  => $alert_email,
				'scan_targets' => $sanitized_targets,
			);
		}

		return array(
			'valid'     => empty( $errors ),
			'errors'    => $errors,
			'sanitized' => $sanitized,
		);
	}

	/**
	 * Sanitize rich HTML text using strict allowlist (no script/style/event handlers).
	 *
	 * @param string $html HTML to sanitize.
	 */
	public static function sanitize_html( string $html ): string {
		$allowed_tags = array(
			'a'      => array(
				'href'   => true,
				'title'  => true,
				'target' => true,
				'rel'    => true,
			),
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'p'      => array(),
			'br'     => array(),
			'span'   => array(
				'class' => true,
			),
		);

		return wp_kses( $html, $allowed_tags );
	}

	/**
	 * The valid host names of a list. The scripts and iframes from these hosts are blocked, so the host of
	 * this site and the domains above it do not pass.
	 *
	 * @param mixed $domains Host names or addresses.
	 * @return list<string> Host names in lower case, without "www.".
	 */
	public static function sanitize_domains( mixed $domains ): array {
		$own_host = '.' . strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$valid    = array();
		foreach ( is_array( $domains ) ? $domains : array() as $domain ) {
			$domain = strtolower( trim( is_string( $domain ) ? $domain : '' ) );
			$domain = (string) preg_replace( array( '~^(?:https?:)?//~', '~[/?#:].*$~', '~^www\.~' ), '', $domain );
			if ( strlen( $domain ) <= 253
				&& 1 === preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]$/', $domain )
				&& ! str_ends_with( $own_host, '.' . $domain )
			) {
				$valid[] = $domain;
			}
		}
		return array_slice( array_values( array_unique( $valid ) ), 0, 20 );
	}
}
