<?php
/**
 * Compiler class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Settings;

use Tuedion\CookieConsent\Consent\Cookie_Rules;
use Tuedion\CookieConsent\Consent\Cookie_Table_Builder;
use Tuedion\CookieConsent\Consent\Language_Resolver;
use Tuedion\CookieConsent\Core\Migration_Runner;
use Tuedion\CookieConsent\I18n\Translation_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the runtime CookieConsent configuration from the settings and caches it in a transient.
 */
final class Compiler {

	public const TRANSIENT_KEY        = 'tdcc_runtime_cfg_v164';
	public const LEGACY_TRANSIENT_KEY = 'tuedion_cookie_runtime_config';

	/**
	 * Invalidate all runtime configuration transients across all languages.
	 */
	public static function clear_cache(): void {
		global $wpdb;

		Cookie_Rules::clear_cache();
		delete_transient( self::TRANSIENT_KEY );
		delete_transient( self::LEGACY_TRANSIENT_KEY );
		delete_transient( 'tdcc_runtime_cfg_v161' );
		delete_transient( 'tdcc_runtime_cfg_v151' );
		delete_transient( 'tdcc_runtime_cfg_v150' );
		delete_transient( 'tdcc_runtime_cfg_v142' );
		delete_transient( 'tdcc_runtime_cfg_v141' );
		delete_transient( 'tdcc_runtime_cfg_v140' );
		delete_transient( 'tdcc_runtime_cfg_v133' );
		delete_transient( 'tdcc_runtime_cfg_v132' );
		delete_transient( 'tdcc_runtime_cfg_v130' );
		delete_transient( 'tdcc_runtime_cfg_v124' );
		delete_transient( 'tdcc_runtime_cfg_v122' );
		delete_transient( 'tdcc_runtime_cfg_v121' );
		delete_transient( 'tdcc_runtime_cfg_v120' );

		$supported_languages = array_keys( \Tuedion\CookieConsent\I18n\Language_Packs::SUPPORTED_LANGUAGES );
		foreach ( $supported_languages as $lang ) {
			delete_transient( self::TRANSIENT_KEY . '_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v161_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v151_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v150_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v142_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v141_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v140_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v133_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v132_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v130_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v124_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v122_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v121_' . $lang );
			delete_transient( 'tdcc_runtime_cfg_v120_' . $lang );
		}

		if ( isset( $wpdb ) && $wpdb instanceof \wpdb ) {
			// Per-language keys of every past version; delete_transient() above cannot list them all.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache invalidation itself; there is nothing to cache.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					$wpdb->esc_like( '_transient_tdcc_runtime_cfg_' ) . '%',
					$wpdb->esc_like( '_transient_timeout_tdcc_runtime_cfg_' ) . '%'
				)
			);
		}
	}

	/**
	 * Compile settings into a deterministic Orest Bida CookieConsent v3 config object.
	 *
	 * @param array<string, mixed>|null $settings Custom settings array or null to fetch from Repository.
	 * @param bool                      $force_recompile If true, bypasses transient cache.
	 * @return array<string, mixed>
	 */
	public static function compile( ?array $settings = null, bool $force_recompile = false ): array {
		$current_lang = Language_Resolver::get_current_language();
		$cache_key    = self::TRANSIENT_KEY . '_' . $current_lang;

		if ( null === $settings && ! $force_recompile ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		if ( null === $settings ) {
			$settings = Repository::get_settings();
		}

		$validation = Validator::validate( $settings );
		$s          = $validation['sanitized'];

		// 1. Categories compilation
		$categories_config = array();
		$categories        = $s['categories'] ?? array();
		if ( is_array( $categories ) ) {
			foreach ( $categories as $cat ) {
				if ( ! is_array( $cat ) || empty( $cat['id'] ) ) {
					continue;
				}

				$cat_id     = (string) $cat['id'];
				$cat_config = array(
					'enabled'  => ! empty( $cat['enabled'] ),
					'readOnly' => ! empty( $cat['readOnly'] ),
				);

				// The cookies to delete after a withdrawal: the names from the category settings, and the cookies
				// that the table shows in this category. The visitor cannot withdraw a read-only category.
				$auto_clear_cookies = array();
				if ( ! $cat_config['readOnly'] ) {
					foreach ( (array) ( $cat['autoClear'] ?? array() ) as $cookie ) {
						$rule = is_array( $cookie ) ? Cookie_Rules::get_own_rule( (string) ( $cookie['name'] ?? '' ) ) : '';
						if ( '' !== $rule ) {
							$auto_clear_cookies[] = array( 'name' => $rule ) + $cookie;
						}
					}
					$auto_clear_cookies = array_merge( $auto_clear_cookies, Cookie_Rules::get_category_rules( $cat_id ) );
				}

				if ( ! empty( $auto_clear_cookies ) ) {
					$cat_config['autoClear'] = array(
						'cookies' => $auto_clear_cookies,
					);
				}

				// Attach assigned services.
				$services_map = array();
				$services     = $s['services'] ?? array();
				if ( is_array( $services ) ) {
					foreach ( $services as $svc ) {
						if ( is_array( $svc ) && ( $svc['category'] ?? '' ) === $cat_id && ! empty( $svc['id'] ) ) {
							$services_map[ $svc['id'] ] = array(
								'label'   => $svc['label'] ?? $svc['id'],
								'cookies' => $cat_config['readOnly'] ? array() : Cookie_Rules::get_service_rules( (string) $svc['id'], $cat_id ),
							);
						}
					}
				}

				if ( ! empty( $services_map ) ) {
					$cat_config['services'] = $services_map;
				}

				$categories_config[ $cat_id ] = $cat_config;
			}
		}

		// 2. Cookie storage config
		$cookie_settings = $s['cookie'] ?? Defaults::get()['cookie'] ?? array(
			'name'             => 'cc_cookie',
			'expiresAfterDays' => 182,
			'domain'           => '',
			'path'             => '/',
			'sameSite'         => 'Lax',
			'secure'           => is_ssl(),
			'useLocalStorage'  => false,
		);

		// 3. GUI options
		$banner = $s['banner'] ?? array();
		$prefs  = $s['preferences'] ?? array();

		$banner_layout = (string) ( $banner['layout'] ?? 'box' );
		$banner_pos    = str_replace( '-', ' ', (string) ( $banner['position'] ?? 'bottom right' ) );

		$pref_layout = (string) ( $prefs['layout'] ?? 'box' );
		$pref_pos    = (string) ( $prefs['position'] ?? 'right' );

		$gui_options = array(
			'consentModal'     => array(
				'layout'             => $banner_layout,
				'position'           => $banner_pos,
				'equalWeightButtons' => ! empty( $banner['equal_weight_buttons'] ),
				'flipButtons'        => false,
			),
			'preferencesModal' => array(
				'layout'             => $pref_layout,
				'position'           => $pref_pos,
				'equalWeightButtons' => true,
				'flipButtons'        => false,
			),
		);

		// 4. Build language translations across world languages + custom imports
		$translations = \Tuedion\CookieConsent\I18n\Language_Packs::get_all( $s['categories'] );

		// Merge custom imported translations if available (cleanse any static cookieTable first).
		$custom_translations = get_option( Translation_Manager::CUSTOM_TRANSLATIONS_OPTION, array() );
		if ( is_array( $custom_translations ) && ! empty( $custom_translations ) ) {
			$cleaned_custom = false;
			foreach ( $custom_translations as $code => &$dict ) {
				if ( is_array( $dict ) ) {
					if ( isset( $dict['preferencesModal']['sections'] ) && is_array( $dict['preferencesModal']['sections'] ) ) {
						foreach ( $dict['preferencesModal']['sections'] as &$sec ) {
							if ( is_array( $sec ) && isset( $sec['cookieTable'] ) ) {
								unset( $sec['cookieTable'] );
								$cleaned_custom = true;
							}
						}
						unset( $sec );
					}
					$translations[ $code ] = array_replace_recursive( $translations[ $code ] ?? array(), $dict );
				}
			}
			unset( $dict );

			// Auto-heal the database option if legacy static cookieTable entries were present.
			if ( $cleaned_custom ) {
				update_option( Translation_Manager::CUSTOM_TRANSLATIONS_OPTION, $custom_translations, false );
			}
		}

		/**
		 * Filter compiled translations dictionary.
		 *
		 * @param array<string, array<string, mixed>> $translations
		 * @param array<string, mixed> $settings
		 */
		$translations = (array) apply_filters( 'tuedion_cookie_translations', $translations, $settings );

		// Filter by supported locales if specified, ensuring current language is always preserved.
		$lang_settings     = $s['languages'] ?? Defaults::get()['languages'];
		$default_locale    = ! empty( $lang_settings['default_locale'] ) ? (string) $lang_settings['default_locale'] : 'en';
		$supported_locales = ! empty( $lang_settings['supported_locales'] ) && is_array( $lang_settings['supported_locales'] )
			? $lang_settings['supported_locales']
			: array_keys( $translations );

		$allowed_locales = array_unique( array_merge( $supported_locales, array( $current_lang, $default_locale ) ) );
		$translations    = array_intersect_key( $translations, array_flip( $allowed_locales ) );

		// Honor consent modal button visibility options.
		$show_reject = ! empty( $banner['show_reject_button'] );
		$show_manage = ! empty( $banner['show_manage_button'] );

		$current_domain = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $current_domain ) || empty( $current_domain ) ) {
			$current_domain = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : 'localhost';
		}

		foreach ( $translations as $code => &$trans ) {
			if ( isset( $trans['consentModal'] ) && is_array( $trans['consentModal'] ) ) {
				if ( ! $show_reject ) {
					unset( $trans['consentModal']['acceptNecessaryBtn'] );
				}
				if ( ! $show_manage ) {
					unset( $trans['consentModal']['showPreferencesBtn'] );
				}
			}

			// Strict Global GDPR & Zero-Ghost Sanitization on preferencesModal sections.
			if ( isset( $trans['preferencesModal']['sections'] ) && is_array( $trans['preferencesModal']['sections'] ) ) {
				foreach ( $trans['preferencesModal']['sections'] as $sec_idx => &$sec ) {
					if ( ! is_array( $sec ) || ! isset( $sec['cookieTable'] ) || ! is_array( $sec['cookieTable'] ) ) {
						continue;
					}

					$raw_body   = (array) ( $sec['cookieTable']['body'] ?? array() );
					$clean_body = array();

					foreach ( $raw_body as $row ) {
						if ( ! is_array( $row ) ) {
							continue;
						}

						$row_name = strtolower( trim( (string) ( $row['name'] ?? '' ) ) );

						// Strict Architecture Rule #19: WordPress authentication & admin cookies must NEVER appear in public visitor tables.
						if ( '' === $row_name || str_starts_with( $row_name, 'wordpress_' ) || str_starts_with( $row_name, 'wp-settings-' ) ) {
							continue;
						}

						// Ensure duration is NEVER undefined, null, or empty.
						$raw_dur = trim( (string) ( $row['duration'] ?? '' ) );
						if ( '' === $raw_dur || 'undefined' === $raw_dur ) {
							$dict_entry      = Cookie_Table_Builder::COOKIE_DICTIONARY[ $row_name ]
								?? Cookie_Table_Builder::COOKIE_DICTIONARY[ $row['name'] ?? '' ]
								?? null;
							$dur_key         = $dict_entry['duration'] ?? 'session';
							$row['duration'] = Cookie_Table_Builder::resolve_duration( $dur_key, $code );
						}

						// Ensure domain is NEVER empty or undefined.
						$raw_dom = trim( (string) ( $row['domain'] ?? '' ) );
						if ( '' === $raw_dom || 'undefined' === $raw_dom ) {
							$row['domain'] = $current_domain;
						}

						// Ensure description is NEVER empty or undefined.
						$raw_desc = trim( (string) ( $row['desc'] ?? '' ) );
						if ( '' === $raw_desc || 'undefined' === $raw_desc ) {
							$dict_entry  = Cookie_Table_Builder::COOKIE_DICTIONARY[ $row_name ]
								?? Cookie_Table_Builder::COOKIE_DICTIONARY[ $row['name'] ?? '' ]
								?? null;
							$row['desc'] = $dict_entry['desc'][ $code ] ?? $dict_entry['desc']['en'] ?? __( 'Essential system cookie.', 'tuedion-cookie' );
						}

						$clean_body[] = $row;
					}

					// Zero-Ghost policy: If category has no valid cookies, remove cookieTable completely.
					if ( empty( $clean_body ) ) {
						unset( $sec['cookieTable'] );
					} else {
						$sec['cookieTable']['body'] = array_values( $clean_body );
					}
				}
				unset( $sec );
			}
		}
		unset( $trans );

		// Language configuration for CookieConsent v3.
		$auto_detect_setting = $lang_settings['auto_detect'] ?? 'browser';
		$default_lang        = array_key_exists( $current_lang, $translations )
			? $current_lang
			: ( array_key_exists( $default_locale, $translations ) ? $default_locale : 'en' );

		$language_config = array(
			'default'      => $default_lang,
			'translations' => $translations,
		);
		if ( in_array( $auto_detect_setting, array( 'browser', 'document' ), true ) ) {
			$language_config['autoDetect'] = $auto_detect_setting;
		}

		// 5. Assemble final CookieConsent v3 runtime object
		$config = array(
			'mode'                   => 'opt-in',
			'autoShow'               => true,
			'revision'               => (int) ( $s['revision'] ?? 1 ),
			'manageScriptTags'       => ! empty( $s['advanced']['script_blocking'] ),
			'autoClearCookies'       => true,
			'reloadOnRevoke'         => ! empty( $s['advanced']['reload_on_revoke'] ),
			'disablePageInteraction' => false,
			'hideFromBots'           => true,
			'cookie'                 => $cookie_settings,
			'guiOptions'             => $gui_options,
			'categories'             => $categories_config,
			'language'               => $language_config,
		);

		/**
		 * Filter final compiled CookieConsent config before caching and delivery.
		 *
		 * @param array<string, mixed> $config
		 * @param array<string, mixed> $settings
		 */
		$final_config = (array) apply_filters( 'tuedion_cookie_public_config', $config, $settings );

		// Cache for 12 hours under locale-specific key, but not while an update of the settings is open.
		if ( ! Migration_Runner::is_embed_step_open() ) {
			set_transient( $cache_key, $final_config, 12 * HOUR_IN_SECONDS );
		}

		return $final_config;
	}
}
