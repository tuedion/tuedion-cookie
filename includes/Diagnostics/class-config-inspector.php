<?php
/**
 * Config_Inspector class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

use Tuedion\CookieConsent\Integrations\Google\Consent_Mode_V2;
use Tuedion\CookieConsent\Integrations\Google\Gcm_Mapping;
use Tuedion\CookieConsent\Integrations\Service_Registry;
use Tuedion\CookieConsent\Logs\Client_Ip;
use Tuedion\CookieConsent\Logs\Consent_Logger;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runtime Configuration Inspector.
 * Validates compiled CookieConsent JSON configuration and analyzes integrity.
 */
final class Config_Inspector {

	/**
	 * Inspect and validate compiled runtime configuration.
	 *
	 * @return array{
	 *     config: array<string, mixed>,
	 *     formatted_json: string,
	 *     is_valid: bool,
	 *     summary: array<string, mixed>,
	 *     issues: list<string>
	 * }
	 */
	public static function inspect(): array {
		$config = Compiler::compile();
		$issues = array();

		// 1. Validate categories
		$categories = $config['categories'] ?? array();
		if ( ! isset( $categories['necessary'] ) ) {
			$issues[] = __( 'The "necessary" category is missing from the compiled categories.', 'tuedion-cookie' );
		}

		// 2. Validate languages
		$translations = $config['language']['translations'] ?? array();
		if ( empty( $translations ) ) {
			$issues[] = __( 'No language translations were loaded in runtime configuration.', 'tuedion-cookie' );
		}

		// Check if current language exists.
		$default_lang = $config['language']['default'] ?? 'en';
		if ( ! isset( $translations[ $default_lang ] ) ) {
			/* translators: %s: Language code */
			$issues[] = sprintf( __( 'The default language "%s" is not defined in translations.', 'tuedion-cookie' ), $default_lang );
		}

		// 3. AutoClear validation
		$auto_clear_count = 0;
		foreach ( $categories as $cat_id => $cat_config ) {
			if ( ! empty( $cat_config['autoClear']['cookies'] ) ) {
				$auto_clear_count += count( $cat_config['autoClear']['cookies'] );
			}
		}

		// 4. Google signals that need consent but are granted to every visitor.
		if ( Consent_Mode_V2::is_enabled() ) {
			$ungated_signals = Gcm_Mapping::get_signals_without_consent();
			if ( array() !== $ungated_signals ) {
				$issues[] = sprintf(
					/* translators: %s: Comma-separated list of Google Consent Mode signals */
					__( 'These Google Consent Mode signals are mapped to the "necessary" category and are granted before consent: %s. Map them to a category that the visitor can refuse.', 'tuedion-cookie' ),
					implode( ', ', $ungated_signals )
				);
			}
		}

		// 5. Consent log behind a proxy: every visitor would count as the same address.
		if ( Consent_Logger::is_logging_enabled() && Client_Ip::is_behind_unknown_proxy() ) {
			$issues[] = __( 'This site is behind a proxy or CDN, and the consent log sees the address of the proxy for every visitor. All visitors then share one request limit, and records can be missing. Select the header with the visitor IP address in the settings.', 'tuedion-cookie' );
		}

		// 6. Tracking services in a category that needs no consent. Old versions could move them there.
		$settings       = Repository::get_settings();
		$no_consent_ids = array_column( array_filter( $settings['categories'], static fn( array $category ): bool => ! empty( $category['readOnly'] ) ), 'id' );
		$ungated        = array();
		foreach ( $settings['services'] as $service ) {
			$known = Service_Registry::get_catalogue()[ $service['id'] ?? '' ] ?? null;
			if ( null !== $known && 'necessary' !== $known->category && in_array( $service['category'] ?? '', $no_consent_ids, true ) ) {
				$ungated[] = $known->name;
			}
		}
		if ( $ungated ) {
			$issues[] = sprintf(
				/* translators: %s: Comma-separated list of service names */
				__( 'These services are in a category that needs no consent, so they load for every visitor: %s. Move them to another category on the Categories screen.', 'tuedion-cookie' ),
				implode( ', ', $ungated )
			);
		}

		$formatted_json = (string) wp_json_encode( $config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		$summary = array(
			'revision'                 => (int) ( $config['revision'] ?? 1 ),
			'default_language'         => (string) $default_lang,
			'languages_count'          => count( $translations ),
			'categories_count'         => count( $categories ),
			'autoclear_rules'          => $auto_clear_count,
			'root_element'             => (string) ( $config['root'] ?? 'body' ),
			'auto_show'                => ! empty( $config['autoShow'] ),
			'disable_page_interaction' => ! empty( $config['disablePageInteraction'] ),
		);

		return array(
			'config'         => $config,
			'formatted_json' => $formatted_json,
			'is_valid'       => empty( $issues ),
			'summary'        => $summary,
			'issues'         => $issues,
		);
	}
}
