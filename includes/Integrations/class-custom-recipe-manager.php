<?php
/**
 * Custom_Recipe_Manager class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Custom Recipe API and Manager.
 * Enables developers and third-party extensions to programmatically register
 * custom declarative service recipes without modifying core files.
 */
final class Custom_Recipe_Manager {

	/**
	 * In-memory registry of dynamically registered custom recipes.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $custom_recipes = array();

	/**
	 * Add the custom recipes through the tuedion_cookie_recipes filter.
	 */
	public static function register(): void {
		add_filter( 'tuedion_cookie_recipes', array( self::class, 'inject_custom_recipes' ), 15 );
	}

	/**
	 * Programmatic API to register a new service recipe.
	 *
	 * @param string               $id Unique recipe slug (e.g., 'custom-analytics').
	 * @param array<string, mixed> $recipe Recipe configuration array.
	 * @return bool True if recipe was successfully registered, false on validation error.
	 */
	public static function register_recipe( string $id, array $recipe ): bool {
		$id = sanitize_key( $id );
		if ( '' === $id ) {
			return false;
		}

		// Validate required fields.
		if ( empty( $recipe['name'] ) || empty( $recipe['category'] ) ) {
			return false;
		}

		$type = sanitize_key( (string) ( $recipe['type'] ?? 'script' ) );
		if ( ! in_array( $type, array( 'script', 'iframe' ), true ) ) {
			$type = 'script';
		}

		$sanitized = array(
			'name'        => sanitize_text_field( (string) $recipe['name'] ),
			'category'    => sanitize_key( (string) $recipe['category'] ),
			'type'        => $type,
			'handles'     => array_values( array_map( 'sanitize_key', (array) ( $recipe['handles'] ?? array() ) ) ),
			'domains'     => array_values( array_map( 'sanitize_text_field', (array) ( $recipe['domains'] ?? array() ) ) ),
			'patterns'    => array_values( array_map( 'sanitize_text_field', (array) ( $recipe['patterns'] ?? array() ) ) ),
			'auto_clear'  => array_values( array_map( 'sanitize_text_field', (array) ( $recipe['auto_clear'] ?? array() ) ) ),
			'description' => sanitize_text_field( (string) ( $recipe['description'] ?? '' ) ),
			'source'      => 'custom_api',
		);

		self::$custom_recipes[ $id ] = $sanitized;
		return true;
	}

	/**
	 * Retrieve all dynamically registered custom recipes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_custom_recipes(): array {
		return self::$custom_recipes;
	}

	/**
	 * Inject custom recipes into the core Recipe_Registry.
	 *
	 * @param array<string, array<string, mixed>> $recipes Recipes by service ID.
	 * @return array<string, array<string, mixed>>
	 */
	public static function inject_custom_recipes( array $recipes ): array {
		foreach ( self::$custom_recipes as $id => $data ) {
			$recipes[ $id ] = $data;
		}

		return $recipes;
	}

	/**
	 * Deprecated alias of register_recipe().
	 *
	 * @deprecated 1.6.0 Use Custom_Recipe_Manager::register_recipe(). This alias is removed in 2.0.0.
	 *
	 * @param string               $id     Unique recipe slug, for example 'custom-analytics'.
	 * @param array<string, mixed> $recipe Recipe configuration.
	 * @return bool True when the recipe was registered.
	 */
	public static function registerRecipe( string $id, array $recipe ): bool { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Public name from before 1.6.0, kept as a deprecated alias until 2.0.0.
		_deprecated_function( esc_html( __METHOD__ ), '1.6.0', esc_html( self::class . '::register_recipe' ) );
		return self::register_recipe( $id, $recipe );
	}
}
