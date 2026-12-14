<?php
/**
 * Class autoloader.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Loads plugin classes from WordPress-style file names.
 *
 * Tuedion\CookieConsent\Consent\Iframe_Enforcer is read from
 * includes/Consent/class-iframe-enforcer.php.
 */
final class Autoloader {

	private const PREFIX = 'Tuedion\\CookieConsent\\';

	/**
	 * Class names from before version 1.6.0 that other code may use, mapped to the current names.
	 * They keep working with a deprecation notice and are removed in 2.0.0.
	 *
	 * @var array<string, string>
	 */
	private const DEPRECATED_CLASSES = array(
		'Tuedion\\CookieConsent\\Consent\\IframeEnforcer' => 'Tuedion\\CookieConsent\\Consent\\Iframe_Enforcer',
		'Tuedion\\CookieConsent\\Consent\\ScriptEnforcer' => 'Tuedion\\CookieConsent\\Consent\\Script_Enforcer',
		'Tuedion\\CookieConsent\\Integrations\\CustomRecipeManager' => 'Tuedion\\CookieConsent\\Integrations\\Custom_Recipe_Manager',
	);

	/**
	 * Register the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( self::class, 'autoload' ) );
	}

	/**
	 * Load the file of a plugin class, or alias a deprecated class name.
	 *
	 * @param string $className Fully qualified class name.
	 */
	public static function autoload( string $className ): void {
		if ( ! str_starts_with( $className, self::PREFIX ) ) {
			return;
		}

		if ( isset( self::DEPRECATED_CLASSES[ $className ] ) ) {
			$replacement = self::DEPRECATED_CLASSES[ $className ];
			_deprecated_class( esc_html( $className ), '1.6.0', esc_html( $replacement ) );
			class_alias( $replacement, $className );
			return;
		}

		$relativeClass = substr( $className, strlen( self::PREFIX ) );
		$parts         = explode( '\\', $relativeClass );
		$shortName     = array_pop( $parts );
		$directory     = $parts ? implode( '/', $parts ) . '/' : '';
		$file          = TUEDION_COOKIE_PATH . 'includes/' . $directory . 'class-' . strtolower( str_replace( '_', '-', $shortName ) ) . '.php';

		if ( is_file( $file ) ) {
			require_once $file;
		}
	}
}
