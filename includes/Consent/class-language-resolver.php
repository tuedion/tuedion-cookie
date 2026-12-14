<?php
/**
 * Language_Resolver class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Consent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the visitor language and the localized policy links.
 */
final class Language_Resolver {

	/**
	 * Resolve the active language code for the current request.
	 * Prioritizes WPML, Polylang, TranslatePress, then native WordPress locale.
	 */
	public static function get_current_language(): string {
		$lang = null;

		// 1. Check WPML
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
		if ( has_filter( 'wpml_current_language' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
			$lang = apply_filters( 'wpml_current_language', null );
		} elseif ( defined( 'ICL_LANGUAGE_CODE' ) ) {
			$lang = (string) ICL_LANGUAGE_CODE;
		}

		// 2. Check Polylang
		if ( empty( $lang ) && function_exists( 'pll_current_language' ) ) {
			$pll_lang = pll_current_language( 'slug' );
			if ( ! empty( $pll_lang ) ) {
				$lang = (string) $pll_lang;
			}
		}

		// 3. Check TranslatePress
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- TranslatePress integration hook.
		if ( empty( $lang ) && has_filter( 'trp_get_current_language' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- TranslatePress integration hook.
			$trp_lang = apply_filters( 'trp_get_current_language', null );
			if ( ! empty( $trp_lang ) ) {
				$lang = substr( (string) $trp_lang, 0, 2 );
			}
		}

		// 4. Native WordPress locale fallback
		if ( empty( $lang ) ) {
			$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
			$lang   = strtolower( substr( (string) $locale, 0, 2 ) );
		}

		$lang = strtolower( trim( (string) $lang ) );
		if ( empty( $lang ) ) {
			$lang = 'en';
		}

		/**
		 * Filter the resolved current language code.
		 *
		 * @param string $lang Resolved 2-letter or custom language slug.
		 */
		return (string) apply_filters( 'tuedion_cookie_current_language', $lang );
	}

	/**
	 * Convenient alias for get_current_language().
	 */
	public static function resolve(): string {
		return self::get_current_language();
	}

	/**
	 * Get all active languages installed in the site (via WPML, Polylang, or core).
	 *
	 * @return list<string>
	 */
	public static function get_active_site_languages(): array {
		$languages = array();

		// WPML active languages.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
		if ( has_filter( 'wpml_active_languages' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
			$wpml_langs = apply_filters( 'wpml_active_languages', null, 'skip_missing=0' );
			if ( is_array( $wpml_langs ) ) {
				foreach ( $wpml_langs as $item ) {
					if ( ! empty( $item['code'] ) ) {
						$languages[] = strtolower( (string) $item['code'] );
					}
				}
			}
		}

		// Polylang active languages.
		if ( empty( $languages ) && function_exists( 'pll_languages_list' ) ) {
			$pll_langs = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $pll_langs ) ) {
				foreach ( $pll_langs as $slug ) {
					$languages[] = strtolower( (string) $slug );
				}
			}
		}

		// Core fallback: include all 9 built-in supported languages.
		if ( empty( $languages ) ) {
			$languages = array_keys( \Tuedion\CookieConsent\I18n\Language_Packs::SUPPORTED_LANGUAGES );
		}

		// Include any custom imported language packs.
		$custom_translations = get_option( \Tuedion\CookieConsent\I18n\Translation_Manager::CUSTOM_TRANSLATIONS_OPTION, array() );
		if ( is_array( $custom_translations ) && ! empty( $custom_translations ) ) {
			foreach ( array_keys( $custom_translations ) as $custom_code ) {
				$languages[] = strtolower( (string) $custom_code );
			}
		}

		$languages = array_values( array_unique( array_filter( $languages ) ) );

		/**
		 * Filter the list of active site languages.
		 *
		 * @param list<string> $languages
		 */
		return (array) apply_filters( 'tuedion_cookie_active_languages', $languages );
	}

	/**
	 * Resolve localized Privacy Policy URL for a specific language.
	 *
	 * @param string $lang_code Language code.
	 */
	public static function get_privacy_policy_url( string $lang_code ): string {
		$settings = \Tuedion\CookieConsent\Settings\Repository::get_settings();
		$lang     = strtolower( $lang_code );

		// 1. Language-specific override in settings
		if ( ! empty( $settings['legal']['privacy_urls'][ $lang ] ) ) {
			return esc_url( (string) $settings['legal']['privacy_urls'][ $lang ] );
		}

		// 2. Global custom URL in settings
		if ( ! empty( $settings['legal']['privacy_url'] ) ) {
			return esc_url( (string) $settings['legal']['privacy_url'] );
		}

		// 3. Polylang detection for WP Privacy Policy page
		$wp_privacy_page_id = (int) get_option( 'wp_page_for_privacy_policy' );
		if ( $wp_privacy_page_id > 0 && function_exists( 'pll_get_post' ) ) {
			$translated_id = pll_get_post( $wp_privacy_page_id, $lang );
			if ( $translated_id && get_post_status( $translated_id ) === 'publish' ) {
				$url = get_permalink( $translated_id );
				if ( ! empty( $url ) ) {
					return esc_url( $url );
				}
			}
		}

		// 4. WPML detection for WP Privacy Policy page
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
		if ( $wp_privacy_page_id > 0 && has_filter( 'wpml_object_id' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
			$translated_id = apply_filters( 'wpml_object_id', $wp_privacy_page_id, 'page', true, $lang );
			if ( $translated_id && get_post_status( $translated_id ) === 'publish' ) {
				$url = get_permalink( $translated_id );
				if ( ! empty( $url ) ) {
					return esc_url( $url );
				}
			}
		}

		// 5. Fallback to WordPress native privacy policy URL
		$native_url = get_privacy_policy_url();
		return ! empty( $native_url ) ? esc_url( $native_url ) : '#';
	}

	/**
	 * Resolve localized Terms & Conditions URL for a specific language.
	 *
	 * @param string $lang_code Language code.
	 */
	public static function get_terms_url( string $lang_code ): string {
		$settings = \Tuedion\CookieConsent\Settings\Repository::get_settings();
		$lang     = strtolower( $lang_code );

		// 1. Language-specific override in settings
		if ( ! empty( $settings['legal']['terms_urls'][ $lang ] ) ) {
			return esc_url( (string) $settings['legal']['terms_urls'][ $lang ] );
		}

		// 2. Global custom URL in settings
		if ( ! empty( $settings['legal']['terms_url'] ) ) {
			$terms_val = (string) $settings['legal']['terms_url'];
			if ( is_numeric( $terms_val ) ) {
				$page_id = (int) $terms_val;
				// Polylang.
				if ( function_exists( 'pll_get_post' ) ) {
					$tr_id = pll_get_post( $page_id, $lang );
					if ( $tr_id ) {
						$page_id = $tr_id;
					}
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
				} elseif ( has_filter( 'wpml_object_id' ) ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML core integration hook.
					$tr_id = apply_filters( 'wpml_object_id', $page_id, 'page', true, $lang );
					if ( $tr_id ) {
						$page_id = $tr_id;
					}
				}
				$url = get_permalink( $page_id );
				if ( ! empty( $url ) ) {
					return esc_url( $url );
				}
			} else {
				return esc_url( $terms_val );
			}
		}

		return '';
	}

	/**
	 * Resolve localized Privacy Policy link title/label for a specific language.
	 *
	 * @param string $lang_code Language code.
	 */
	public static function get_privacy_policy_title( string $lang_code ): string {
		$settings = \Tuedion\CookieConsent\Settings\Repository::get_settings();
		$lang     = strtolower( $lang_code );

		// 1. Language-specific title override in settings
		if ( ! empty( $settings['legal']['privacy_titles'][ $lang ] ) ) {
			return (string) $settings['legal']['privacy_titles'][ $lang ];
		}

		// 2. Global custom title in settings
		if ( ! empty( $settings['legal']['privacy_title'] ) ) {
			return (string) $settings['legal']['privacy_title'];
		}

		// 3. Fallback to built-in translations
		$defaults = array(
			'en' => 'Privacy Policy',
			'tr' => 'Gizlilik Politikası',
			'de' => 'Datenschutzerklärung',
			'fr' => 'Politique de confidentialité',
			'es' => 'Política de privacidad',
			'it' => 'Informativa sulla privacy',
			'nl' => 'Privacybeleid',
			'ar' => 'سياسة الخصوصية',
			'ru' => 'Политика конфиденциальности',
		);

		return $defaults[ $lang ] ?? $defaults['en'];
	}

	/**
	 * Resolve localized Terms & Conditions link title/label for a specific language.
	 *
	 * @param string $lang_code Language code.
	 */
	public static function get_terms_title( string $lang_code ): string {
		$settings = \Tuedion\CookieConsent\Settings\Repository::get_settings();
		$lang     = strtolower( $lang_code );

		// 1. Language-specific title override in settings
		if ( ! empty( $settings['legal']['terms_titles'][ $lang ] ) ) {
			return (string) $settings['legal']['terms_titles'][ $lang ];
		}

		// 2. Global custom title in settings
		if ( ! empty( $settings['legal']['terms_title'] ) ) {
			return (string) $settings['legal']['terms_title'];
		}

		// 3. Fallback to built-in translations
		$defaults = array(
			'en' => 'Terms of Service',
			'tr' => 'Kullanım Koşulları',
			'de' => 'Nutzungsbedingungen',
			'fr' => 'Conditions d\'utilisation',
			'es' => 'Términos y condiciones',
			'it' => 'Termini e condizioni',
			'nl' => 'Algemene voorwaarden',
			'ar' => 'الشروط والأحكام',
			'ru' => 'Условия использования',
		);

		return $defaults[ $lang ] ?? $defaults['en'];
	}
}
