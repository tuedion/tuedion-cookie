<?php
/**
 * Translation_Manager class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\I18n;

use Tuedion\CookieConsent\Consent\Language_Resolver;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manages runtime language detection, multi-language plugin integrations (WPML/Polylang/TranslatePress),
 * and JSON import/export of translation dictionaries.
 */
final class Translation_Manager {

	public const CUSTOM_TRANSLATIONS_OPTION = 'tuedion_cookie_custom_translations';

	/**
	 * Limits for a translation import. An export of the nine built-in languages has less than 100 KB.
	 */
	private const MAX_IMPORT_BYTES    = MB_IN_BYTES;
	private const MAX_IMPORT_SECTIONS = 50;
	private const MAX_LANGUAGES       = 50;

	/**
	 * Detect all active languages from installed multilingual plugins or WordPress core.
	 *
	 * @return array<string, array{name: string, native: string, dir: string, source: string}>
	 */
	public static function get_active_languages(): array {
		$languages = array();

		// 1. WPML Detection
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
			$wpml_langs = apply_filters( 'wpml_active_languages', null, 'skip_missing=0' );
			if ( is_array( $wpml_langs ) ) {
				foreach ( $wpml_langs as $code => $info ) {
					$slug               = strtolower( (string) ( $info['code'] ?? $code ) );
					$languages[ $slug ] = array(
						'name'   => (string) ( $info['translated_name'] ?? $slug ),
						'native' => (string) ( $info['native_name'] ?? $slug ),
						'dir'    => ! empty( $info['is_rtl'] ) ? 'rtl' : 'ltr',
						'source' => 'WPML',
					);
				}
			}
		}

		// 2. Polylang Detection
		if ( function_exists( 'pll_languages_list' ) && empty( $languages ) ) {
			$pll_langs = pll_languages_list( array( 'fields' => null ) );
			if ( is_array( $pll_langs ) ) {
				foreach ( $pll_langs as $pll ) {
					if ( is_object( $pll ) && isset( $pll->slug ) ) {
						$slug               = strtolower( (string) $pll->slug );
						$languages[ $slug ] = array(
							'name'   => (string) ( $pll->name ?? $slug ),
							'native' => (string) ( $pll->name ?? $slug ),
							'dir'    => ! empty( $pll->is_rtl ) ? 'rtl' : 'ltr',
							'source' => 'Polylang',
						);
					}
				}
			}
		}

		// 3. Fallback to built-in supported languages
		foreach ( Language_Packs::SUPPORTED_LANGUAGES as $slug => $info ) {
			if ( ! isset( $languages[ $slug ] ) ) {
				$languages[ $slug ] = array_merge( $info, array( 'source' => 'Built-in' ) );
			}
		}

		// 4. Include custom imported languages
		$custom = get_option( self::CUSTOM_TRANSLATIONS_OPTION, array() );
		if ( is_array( $custom ) ) {
			foreach ( array_keys( $custom ) as $custom_slug ) {
				$slug = strtolower( (string) $custom_slug );
				if ( ! isset( $languages[ $slug ] ) ) {
					$languages[ $slug ] = array(
						'name'   => strtoupper( $slug ) . ' (Custom JSON)',
						'native' => strtoupper( $slug ),
						'dir'    => in_array( $slug, array( 'ar', 'he', 'fa', 'ur' ), true ) ? 'rtl' : 'ltr',
						'source' => 'Custom Imported',
					);
				}
			}
		}

		return $languages;
	}

	/**
	 * Get active multilingual engine name.
	 */
	public static function get_detected_plugin_name(): string {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'WPML (' . ICL_SITEPRESS_VERSION . ')';
		}
		if ( defined( 'POLYLANG_VERSION' ) ) {
			return 'Polylang (v' . POLYLANG_VERSION . ')';
		}
		if ( defined( 'TRP_PLUGIN_VERSION' ) ) {
			return 'TranslatePress (v' . TRP_PLUGIN_VERSION . ')';
		}

		return 'WordPress Native (' . get_locale() . ')';
	}

	/**
	 * Collect the translations for the JSON export.
	 *
	 * @param string|null $specific_lang Optional specific language code to export.
	 * @return array{generator: string, exported_at: string, translations: array<string, mixed>}
	 */
	public static function get_export_data( ?string $specific_lang = null ): array {
		$settings   = Repository::get_settings();
		$categories = $settings['categories'] ?? array();
		$all_packs  = Language_Packs::get_all( $categories );

		// Merge custom translations if present (cleanse static cookieTable first).
		$custom = get_option( self::CUSTOM_TRANSLATIONS_OPTION, array() );
		if ( is_array( $custom ) ) {
			foreach ( $custom as $code => $dict ) {
				if ( is_array( $dict ) ) {
					if ( isset( $dict['preferencesModal']['sections'] ) && is_array( $dict['preferencesModal']['sections'] ) ) {
						foreach ( $dict['preferencesModal']['sections'] as &$sec ) {
							if ( is_array( $sec ) && isset( $sec['cookieTable'] ) ) {
								unset( $sec['cookieTable'] );
							}
						}
						unset( $sec );
					}
					$all_packs[ $code ] = array_replace_recursive( $all_packs[ $code ] ?? array(), $dict );
				}
			}
		}

		// Strip static cookieTable from export payload to ensure pure UI translation strings.
		foreach ( $all_packs as $p_code => &$pack ) {
			if ( isset( $pack['preferencesModal']['sections'] ) && is_array( $pack['preferencesModal']['sections'] ) ) {
				foreach ( $pack['preferencesModal']['sections'] as &$sec ) {
					if ( is_array( $sec ) && isset( $sec['cookieTable'] ) ) {
						unset( $sec['cookieTable'] );
					}
				}
				unset( $sec );
			}
		}
		unset( $pack );

		return array(
			'generator'    => 'Tuedion Cookie v' . TUEDION_COOKIE_VERSION,
			'exported_at'  => gmdate( 'c' ),
			'translations' => ( null !== $specific_lang && isset( $all_packs[ $specific_lang ] ) )
				? array( $specific_lang => $all_packs[ $specific_lang ] )
				: $all_packs,
		);
	}

	/**
	 * Purge all static cookieTable snapshots stored in custom translations.
	 * Prevents static ghost cookies from clobbering dynamic CMP tables.
	 *
	 * @return bool True if custom translations were modified and updated.
	 */
	public static function purge_custom_cookie_tables(): bool {
		$custom_translations = get_option( self::CUSTOM_TRANSLATIONS_OPTION, array() );
		if ( ! is_array( $custom_translations ) || empty( $custom_translations ) ) {
			return false;
		}

		$modified = false;
		foreach ( $custom_translations as $code => &$pack ) {
			if ( ! is_array( $pack ) ) {
				continue;
			}
			if ( isset( $pack['preferencesModal']['sections'] ) && is_array( $pack['preferencesModal']['sections'] ) ) {
				foreach ( $pack['preferencesModal']['sections'] as &$sec ) {
					if ( is_array( $sec ) && isset( $sec['cookieTable'] ) ) {
						unset( $sec['cookieTable'] );
						$modified = true;
					}
				}
				unset( $sec );
			}
		}
		unset( $pack );

		if ( $modified ) {
			update_option( self::CUSTOM_TRANSLATIONS_OPTION, $custom_translations, false );
			Compiler::clear_cache();
		}

		return $modified;
	}

	/**
	 * Decode a translation import and sanitize every text with the function for its type.
	 * Unknown languages and fields are dropped.
	 *
	 * @param string $json JSON text from the administrator, without slashes.
	 * @return array<string, array<string, mixed>>|\WP_Error Clean texts by language code.
	 */
	public static function sanitize_import( string $json ): array|\WP_Error {
		if ( '' === trim( $json ) ) {
			return new \WP_Error( 'tdcc_import_empty', __( 'Uploaded JSON content is empty.', 'tuedion-cookie' ) );
		}

		if ( strlen( $json ) > self::MAX_IMPORT_BYTES ) {
			/* translators: %s: Maximum size, for example "1 MB" */
			return new \WP_Error( 'tdcc_import_too_large', sprintf( __( 'The file is too large. The limit is %s.', 'tuedion-cookie' ), (string) size_format( self::MAX_IMPORT_BYTES ) ) );
		}

		$decoded = json_decode( $json, true, 32 );
		if ( ! is_array( $decoded ) ) {
			return new \WP_Error( 'tdcc_import_invalid', __( 'Invalid JSON format.', 'tuedion-cookie' ) );
		}

		$translations = $decoded['translations'] ?? $decoded;
		if ( ! is_array( $translations ) ) {
			return new \WP_Error( 'tdcc_import_invalid', __( 'No valid translations dictionary found in payload.', 'tuedion-cookie' ) );
		}

		$sanitized = array();

		foreach ( $translations as $lang_code => $pack ) {
			if ( ! is_string( $lang_code ) || ! is_array( $pack ) ) {
				continue;
			}

			$code = strtolower( $lang_code );
			if ( ! preg_match( '/^[a-z]{2,3}(?:[-_][a-z0-9]{2,8}){0,3}$/', $code ) ) {
				continue;
			}

			// Sanitize modal fields preserving camelCase keys required by CookieConsent v3.
			$allowed_consent_modal_keys = array(
				'title',
				'description',
				'acceptAllBtn',
				'acceptNecessaryBtn',
				'showPreferencesBtn',
				'closeIconLabel',
				'footer',
				'revisionMessage',
				'label',
			);

			$allowed_preferences_modal_keys = array(
				'title',
				'acceptAllBtn',
				'acceptNecessaryBtn',
				'savePreferencesBtn',
				'closeIconLabel',
				'serviceCounterLabel',
				'sections',
			);

			$clean_pack = array();
			if ( isset( $pack['consentModal'] ) && is_array( $pack['consentModal'] ) ) {
				foreach ( $pack['consentModal'] as $k => $v ) {
					$key_str = (string) $k;
					if ( is_string( $v ) && in_array( $key_str, $allowed_consent_modal_keys, true ) ) {
						$clean_pack['consentModal'][ $key_str ] = wp_kses_post( $v );
					}
				}
			}

			if ( isset( $pack['preferencesModal'] ) && is_array( $pack['preferencesModal'] ) ) {
				foreach ( $pack['preferencesModal'] as $k => $v ) {
					$key_str = (string) $k;
					if ( ! in_array( $key_str, $allowed_preferences_modal_keys, true ) ) {
						continue;
					}

					if ( 'sections' === $key_str && is_array( $v ) ) {
						$clean_sections = array();
						foreach ( array_slice( $v, 0, self::MAX_IMPORT_SECTIONS ) as $sec ) {
							if ( is_array( $sec ) ) {
								// Only import UI translation strings; never static cookieTable dumps.
								$texts            = array_filter( $sec, 'is_string' );
								$clean_sec        = array(
									'title'          => sanitize_text_field( $texts['title'] ?? '' ),
									'description'    => wp_kses_post( $texts['description'] ?? '' ),
									'linkedCategory' => sanitize_key( $texts['linkedCategory'] ?? '' ),
								);
								$clean_sections[] = $clean_sec;
							}
						}
						$clean_pack['preferencesModal']['sections'] = $clean_sections;
					} elseif ( 'sections' !== $key_str && is_string( $v ) ) {
						$clean_pack['preferencesModal'][ $key_str ] = wp_kses_post( $v );
					}
				}
			}

			if ( ! empty( $clean_pack ) ) {
				$sanitized[ $code ] = $clean_pack;
			}
		}

		if ( array() === $sanitized ) {
			return new \WP_Error( 'tdcc_import_empty', __( 'No valid language objects could be extracted.', 'tuedion-cookie' ) );
		}
		return $sanitized;
	}

	/**
	 * Add imported translations to the saved custom translations.
	 *
	 * @param array<string, array<string, mixed>> $translations Result of sanitize_import().
	 * @return array{success: bool, message: string, imported_count: int}
	 */
	public static function save_import( array $translations ): array {
		$existing = get_option( self::CUSTOM_TRANSLATIONS_OPTION, array() );
		$merged   = is_array( $existing ) ? array_replace_recursive( $existing, $translations ) : $translations;
		if ( count( $merged ) > self::MAX_LANGUAGES ) {
			return array(
				'success'        => false,
				/* translators: %d: Maximum number of languages */
				'message'        => sprintf( __( 'Too many languages. The limit is %d.', 'tuedion-cookie' ), self::MAX_LANGUAGES ),
				'imported_count' => 0,
			);
		}
		update_option( self::CUSTOM_TRANSLATIONS_OPTION, $merged, false );

		// Invalidate compiler transient cache.
		Compiler::clear_cache();

		return array(
			'success'        => true,
			/* translators: %d: Number of imported language translations */
			'message'        => sprintf( __( 'Successfully imported %d language translation(s).', 'tuedion-cookie' ), count( $translations ) ),
			'imported_count' => count( $translations ),
		);
	}
}
