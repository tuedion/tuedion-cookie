<?php
/**
 * Gcm_Mapping class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations\Google;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Google Consent Mode v2 Signal Mapping Registry.
 * Defines the 7 core GCM v2 signals and their corresponding consent categories.
 */
final class Gcm_Mapping {

	/**
	 * Standard GCM v2 signals.
	 */
	public const SIGNAL_AD_STORAGE              = 'ad_storage';
	public const SIGNAL_AD_USER_DATA            = 'ad_user_data';
	public const SIGNAL_AD_PERSONALIZATION      = 'ad_personalization';
	public const SIGNAL_ANALYTICS_STORAGE       = 'analytics_storage';
	public const SIGNAL_FUNCTIONALITY_STORAGE   = 'functionality_storage';
	public const SIGNAL_PERSONALIZATION_STORAGE = 'personalization_storage';
	public const SIGNAL_SECURITY_STORAGE        = 'security_storage';

	public const ALL_SIGNALS = array(
		self::SIGNAL_AD_STORAGE,
		self::SIGNAL_AD_USER_DATA,
		self::SIGNAL_AD_PERSONALIZATION,
		self::SIGNAL_ANALYTICS_STORAGE,
		self::SIGNAL_FUNCTIONALITY_STORAGE,
		self::SIGNAL_PERSONALIZATION_STORAGE,
		self::SIGNAL_SECURITY_STORAGE,
	);

	/**
	 * The three advertising signals. They are granted only by a Google advertising service
	 * (get_ad_services()) or by consent for the whole mapped category.
	 */
	public const AD_SIGNALS = array(
		self::SIGNAL_AD_STORAGE,
		self::SIGNAL_AD_USER_DATA,
		self::SIGNAL_AD_PERSONALIZATION,
	);

	/**
	 * The analytics signal. It is granted only by a Google analytics service
	 * (get_analytics_services()) or by consent for the whole mapped category.
	 */
	public const ANALYTICS_SIGNALS = array(
		self::SIGNAL_ANALYTICS_STORAGE,
	);

	/**
	 * Default Google advertising services: the service IDs of the plugin catalogue that are
	 * Google advertising products. google-ads covers Google Ads, DoubleClick and AdSense tags.
	 *
	 * @return list<string> Service IDs.
	 */
	public static function get_default_ad_services(): array {
		return array( 'google-ads' );
	}

	/**
	 * Default Google analytics services: the service IDs of the plugin catalogue that are
	 * Google analytics products. google-analytics covers GA4 and gtag.js. Google Tag Manager
	 * is not in the list: it is a container, and its tags read the consent signals themselves.
	 *
	 * @return list<string> Service IDs.
	 */
	public static function get_default_analytics_services(): array {
		return array( 'google-analytics' );
	}

	/**
	 * Google advertising services from settings or defaults.
	 * Consent for one of them grants ad_storage, ad_user_data and ad_personalization.
	 *
	 * @param array<string, mixed>|null $gcm_settings Custom GCM settings or null to fetch from repository.
	 * @return list<string> Service IDs.
	 */
	public static function get_ad_services( ?array $gcm_settings = null ): array {
		$services = self::get_configured_services( $gcm_settings, 'ad_services', self::get_default_ad_services() );

		/**
		 * Filter the Google advertising services. Consent for one of them grants the three
		 * Google Consent Mode ad signals. Return service IDs.
		 *
		 * @param list<string> $services Service IDs.
		 */
		$services = apply_filters( 'tuedion_cookie_gcm_ad_services', $services );

		return self::sanitize_service_ids( is_array( $services ) ? $services : self::get_default_ad_services() );
	}

	/**
	 * Google analytics services from settings or defaults.
	 * Consent for one of them grants analytics_storage.
	 *
	 * @param array<string, mixed>|null $gcm_settings Custom GCM settings or null to fetch from repository.
	 * @return list<string> Service IDs.
	 */
	public static function get_analytics_services( ?array $gcm_settings = null ): array {
		$services = self::get_configured_services( $gcm_settings, 'analytics_services', self::get_default_analytics_services() );

		/**
		 * Filter the Google analytics services. Consent for one of them grants the
		 * Google Consent Mode analytics_storage signal. Return service IDs.
		 *
		 * @param list<string> $services Service IDs.
		 */
		$services = apply_filters( 'tuedion_cookie_gcm_analytics_services', $services );

		return self::sanitize_service_ids( is_array( $services ) ? $services : self::get_default_analytics_services() );
	}

	/**
	 * A service list from the GCM settings, or the default list when the setting is missing.
	 *
	 * @param array<string, mixed>|null $gcm_settings Custom GCM settings or null to fetch from repository.
	 * @param string                    $key          Settings key, for example 'ad_services'.
	 * @param string[]                  $defaults     Default service IDs.
	 * @return array<mixed> Raw list.
	 */
	private static function get_configured_services( ?array $gcm_settings, string $key, array $defaults ): array {
		if ( null === $gcm_settings ) {
			$settings     = \Tuedion\CookieConsent\Settings\Repository::get_settings();
			$gcm_settings = is_array( $settings['gcm'] ?? null ) ? $settings['gcm'] : array();
		}
		return isset( $gcm_settings[ $key ] ) && is_array( $gcm_settings[ $key ] ) ? $gcm_settings[ $key ] : $defaults;
	}

	/**
	 * Clean a list of service IDs: strings only, sanitize_key(), no empty or repeated items.
	 *
	 * @param array<mixed> $ids Raw list.
	 * @return list<string> Service IDs.
	 */
	public static function sanitize_service_ids( array $ids ): array {
		$clean = array();
		foreach ( $ids as $id ) {
			if ( ! is_string( $id ) ) {
				continue;
			}
			$key = sanitize_key( $id );
			if ( '' !== $key && ! in_array( $key, $clean, true ) ) {
				$clean[] = $key;
			}
		}
		return $clean;
	}

	/**
	 * Default Category-to-GCM signals mapping.
	 *
	 * @return array<string, string> Signal name => category ID
	 */
	public static function get_default_mapping(): array {
		return array(
			self::SIGNAL_AD_STORAGE              => 'marketing',
			self::SIGNAL_AD_USER_DATA            => 'marketing',
			self::SIGNAL_AD_PERSONALIZATION      => 'marketing',
			self::SIGNAL_ANALYTICS_STORAGE       => 'analytics',
			self::SIGNAL_FUNCTIONALITY_STORAGE   => 'functionality',
			self::SIGNAL_PERSONALIZATION_STORAGE => 'functionality',
			self::SIGNAL_SECURITY_STORAGE        => 'necessary',
		);
	}

	/**
	 * Get active signal-to-category mapping from settings or defaults.
	 *
	 * @param array<string, mixed>|null $gcm_settings Custom GCM settings or null to fetch from repository.
	 * @return array<string, string>
	 */
	public static function get_active_mapping( ?array $gcm_settings = null ): array {
		$defaults = self::get_default_mapping();

		if ( null !== $gcm_settings && isset( $gcm_settings['mapping'] ) && is_array( $gcm_settings['mapping'] ) ) {
			$mapping = array_merge( $defaults, $gcm_settings['mapping'] );
		} else {
			$settings = \Tuedion\CookieConsent\Settings\Repository::get_settings();
			$custom   = $settings['gcm']['mapping'] ?? array();
			$mapping  = is_array( $custom ) ? array_merge( $defaults, $custom ) : $defaults;
		}

		/**
		 * Filter active GCM v2 signal mapping.
		 *
		 * @param array<string, string> $mapping
		 */
		return (array) apply_filters( 'tuedion_cookie_gcm_mapping', $mapping );
	}

	/**
	 * Get the signals that are granted before consent because they are mapped to the "necessary" category.
	 *
	 * The signal security_storage belongs there. functionality_storage can belong there too, for example
	 * for a language choice. The other signals need consent.
	 *
	 * @param array<string, mixed>|null $gcm_settings Custom GCM settings or null to fetch from repository.
	 * @return list<string> Signal names.
	 */
	public static function get_signals_without_consent( ?array $gcm_settings = null ): array {
		$exempt  = array( self::SIGNAL_SECURITY_STORAGE, self::SIGNAL_FUNCTIONALITY_STORAGE );
		$signals = array();
		foreach ( self::get_active_mapping( $gcm_settings ) as $signal => $category ) {
			if ( 'necessary' === $category && ! in_array( $signal, $exempt, true ) ) {
				$signals[] = (string) $signal;
			}
		}
		return $signals;
	}
}
