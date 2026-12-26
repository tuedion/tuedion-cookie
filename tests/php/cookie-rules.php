<?php
/**
 * Tests for the rule "a cookie is shown, allowed and deleted with one category".
 *
 * Run: composer test (plain PHP, no extra packages).
 *
 * @package TuedionCookie
 */

error_reporting( E_ALL );
set_error_handler(
	static function ( $level, $message, $file, $line ) {
		if ( ! ( error_reporting() & $level ) ) {
			return false;
		}
		throw new ErrorException( $message, 0, $level, $file, $line );
	}
);
require __DIR__ . '/wordpress.php';

use Tuedion\CookieConsent\Consent\Cookie_Rules;
use Tuedion\CookieConsent\Consent\Iframe_Enforcer;
use Tuedion\CookieConsent\Database\Cookie_Database;
use Tuedion\CookieConsent\Integrations\Recipe_Registry;
use Tuedion\CookieConsent\Integrations\Service_Registry;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Defaults;
use Tuedion\CookieConsent\Settings\Repository;
use Tuedion\CookieConsent\Settings\Schema;

const OPTIONAL_CATEGORIES = array( 'functionality', 'analytics', 'marketing' );

/**
 * Set up a site and return the configuration that the page gets.
 *
 * @param array $services Services that the site owner set up.
 * @param array $cookies  Cookies of the last scan: name => source and category.
 * @param array $options  "detected": IDs of the services that the scan found. "settings": other settings.
 */
function open_site( array $services = array(), array $cookies = array(), array $options = array() ): array {
	$settings             = array_replace_recursive( Defaults::get(), $options['settings'] ?? array() );
	$settings['services'] = $services;
	$detected             = array();
	foreach ( $cookies as $name => $cookie ) {
		$detected[] = $cookie + array( 'name' => (string) $name, 'domain' => '', 'duration' => '', 'description' => '' );
	}
	$GLOBALS['tdcc_transients']                         = $options['transients'] ?? array();
	$GLOBALS['tdcc_options']['tdcc_scanner_results']    = array(
		'timestamp'         => 1,
		'detected_cookies'  => $detected,
		'detected_services' => array_fill_keys( $options['detected'] ?? array(), array() ),
	);
	$errors = Repository::save_settings( $settings );
	assert_same( array(), $errors, 'The settings are valid' );
	// save_settings() clears the cache of the compiler. Put the old entries of the test back.
	$GLOBALS['tdcc_transients'] = $options['transients'] ?? array();
	Cookie_Database::clear_cache();
	return Compiler::compile();
}

function service( string $id, string $category, array $cookies = array() ): array {
	return array( 'id' => $id, 'label' => $id, 'category' => $category, 'cookies' => $cookies );
}

function assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $message . "\n    expected: " . json_encode( $expected ) . "\n    actual:   " . json_encode( $actual ) );
	}
}

/** Whether a rule of the page matches the cookie. bootstrap.js reads the rules in the same way. */
function matches( array $rules, string $name ): bool {
	foreach ( $rules as $rule ) {
		$is_expression = str_starts_with( $rule['name'], '/' ) && str_ends_with( $rule['name'], '/' );
		if ( $is_expression ? 1 === preg_match( '~' . substr( $rule['name'], 1, -1 ) . '~', $name ) : $rule['name'] === $name ) {
			return true;
		}
	}
	return false;
}

/** The categories whose withdrawal deletes the cookie. */
function deleted_with( array $config, string $name ): array {
	return array_values( array_filter( array_keys( $config['categories'] ), static fn( $id ) => matches( $config['categories'][ $id ]['autoClear']['cookies'] ?? array(), $name ) ) );
}

/** The categories whose table shows the cookie. */
function shown_in( array $config, string $name ): array {
	$found = array();
	foreach ( $config['language']['translations']['en']['preferencesModal']['sections'] as $section ) {
		if ( in_array( $name, array_column( $section['cookieTable']['body'] ?? array(), 'name' ), true ) ) {
			$found[] = $section['linkedCategory'];
		}
	}
	return $found;
}

/** Cookie names that a built-in pattern such as "/^_ga/" or "/^fr$/" matches. */
function sample( string $pattern ): string {
	$name = str_replace( array( '/^', '/' ), '', $pattern );
	return str_ends_with( $name, '$' ) ? substr( $name, 0, -1 ) : $name . 'x1';
}

/** The category that lets the service run, read from the code that blocks scripts and embeds. */
function opened_by( string $id ): string {
	$embeds = array(
		'youtube'       => 'https://www.youtube.com/embed/dQw4w9WgXcQ',
		'vimeo'         => 'https://player.vimeo.com/video/1',
		'openstreetmap' => 'https://www.openstreetmap.org/export/embed.html',
		'spotify'       => 'https://open.spotify.com/embed/track/1',
		'soundcloud'    => 'https://w.soundcloud.com/player/?url=1',
	);
	if ( 'google-maps' === $id ) {
		return 'marketing'; // embedCategory() in bootstrap.js.
	}
	if ( 'google-tag-manager' === $id ) {
		return 'marketing'; // Its "_gcl_" cookies wait for "ad_storage".
	}
	if ( isset( $embeds[ $id ] ) ) {
		$embed = Iframe_Enforcer::parse_embed_source( $embeds[ $id ] );
		assert_same( $id, $embed['service'], 'The sample address belongs to the service' );
		return Iframe_Enforcer::get_other_embeds()[ $id ]['category'] ?? $embed['category'];
	}
	return Recipe_Registry::get( $id )['category'];
}

$tests = array();

$tests['every built-in service: shown, opened and deleted with one category'] = static function () {
	$checked = 0;
	foreach ( Service_Registry::get_catalogue() as $id => $definition ) {
		$sites = array( 'not set up' => array() );
		foreach ( array_unique( array_merge( array( $definition->category ), OPTIONAL_CATEGORIES ) ) as $category ) {
			$sites[ $category ] = array( service( $id, $category, array_map( array( Cookie_Rules::class, 'to_name' ), $definition->auto_clear ) ) );
		}
		foreach ( $sites as $label => $services ) {
			$samples = array_map( 'sample', $definition->auto_clear );
			$config  = open_site( $services, array_fill_keys( $samples, array( 'source' => 'database', 'category' => 'analytics' ) ), array( 'detected' => array( $id ) ) );
			foreach ( $samples as $name ) {
				$expected = 'google-recaptcha' === $id && array() === $services ? 'necessary' : opened_by( $id );
				assert_same( array( $expected ), shown_in( $config, $name ), "$id ($label): the table shows $name" );
				assert_same( 'necessary' === $expected ? array() : array( $expected ), deleted_with( $config, $name ), "$id ($label): the withdrawal deletes $name" );
				++$checked;
			}
		}
	}
	assert_same( true, $checked > 150, 'The test covers the whole catalogue' );
};

$tests['every embed belongs to the category that opens it'] = static function () {
	open_site();
	$checked = 0;
	foreach ( Iframe_Enforcer::get_other_embeds() as $id => $embed ) {
		assert_same( $embed['category'], Cookie_Rules::get_service_category( $id ), $id );
		++$checked;
	}
	foreach ( array( 'youtube', 'vimeo', 'google-maps' ) as $id ) {
		assert_same( 'marketing', Cookie_Rules::get_service_category( $id ), $id );
	}
	assert_same( true, $checked >= 3, 'The site has other embeds' );
};

$tests['every cookie of the bundled database: shown and deleted with one category'] = static function () {
	$data    = Cookie_Database::get_data();
	$cookies = array();
	foreach ( array_merge( array_values( $data['exact'] ), $data['wildcard'] ) as $record ) {
		$cookies[ str_replace( '*', 'x1', $record['name'] ) ] = array( 'source' => 'database', 'category' => $record['category'] );
	}
	$config = open_site( array(), $cookies );
	foreach ( array_keys( $cookies ) as $name ) {
		$shown = shown_in( $config, $name );
		assert_same( 1, count( $shown ), "One table shows $name" );
		assert_same( 'necessary' === $shown[0] ? array() : $shown, deleted_with( $config, $name ), "The withdrawal deletes $name" );
	}
};

$tests['HubSpot cookies belong to the category of the HubSpot script'] = static function () {
	$config = open_site( array(), array_fill_keys( array( '__hstc', '__hssc', '__hssrc' ), array( 'source' => 'database', 'category' => 'analytics' ) ) );
	foreach ( array( '__hstc', '__hssc', '__hssrc' ) as $name ) {
		assert_same( array( 'marketing' ), shown_in( $config, $name ), $name );
		assert_same( array( 'marketing' ), deleted_with( $config, $name ), $name );
	}
};

$tests['a cookie of an own service is deleted with the service and with the category'] = static function () {
	$config = open_site( array( service( 'own', 'analytics', array( 'own_id', 'own_visit_*', 'own.key', 'own.a[b]+c_*' ) ) ) );
	$rules  = $config['categories']['analytics']['services']['own']['cookies'];
	foreach ( array( 'own_id', 'own_visit_42', 'own.key', 'own.a[b]+c_1' ) as $name ) {
		assert_same( true, matches( $rules, $name ), "The service deletes $name" );
		assert_same( array( 'analytics' ), deleted_with( $config, $name ), "The category deletes $name" );
	}
	foreach ( array( 'own_id2', 'my_own_id', 'ownXkey', 'ownXa[b]+c_1', 'own.abc_1' ) as $name ) {
		assert_same( false, matches( $rules, $name ), "The service leaves $name" );
	}
	foreach ( array( 'own_id', 'own_visit_*', 'own.key' ) as $name ) {
		assert_same( array( 'analytics' ), shown_in( $config, $name ), "The table shows $name" );
	}
};

$tests['a built-in service that is set up deletes all its cookies when it is turned off'] = static function () {
	$config = open_site( array( service( 'google-analytics', 'analytics', array( '_ga', '_gid', '_gat', '_gac_' ) ), service( 'facebook-pixel', 'marketing', array( '_fbp', '_fbc', 'fr$' ) ) ) );
	foreach ( array( '_ga', '_ga_ABC123', '_gid', '_gat_UA-1' ) as $name ) {
		assert_same( true, matches( $config['categories']['analytics']['services']['google-analytics']['cookies'], $name ), $name );
	}
	assert_same( true, matches( $config['categories']['marketing']['services']['facebook-pixel']['cookies'], 'fr' ), 'fr' );
	assert_same( array( 'marketing' ), shown_in( $config, 'fr' ), 'Old settings hold "fr$". The table shows "fr".' );
	assert_same( array(), shown_in( $config, 'fr$' ), 'The table does not show "fr$"' );
};

$tests['an own cookie wins over a built-in pattern of another category'] = static function () {
	$config = open_site( array( service( 'shop', 'marketing', array( '_ga_shop', '_ga_shop_*' ) ) ) );
	foreach ( array( '_ga_shop', '_ga_shop_7' ) as $name ) {
		assert_same( array( 'marketing' ), deleted_with( $config, $name ), $name );
	}
	assert_same( array( 'analytics' ), deleted_with( $config, '_ga_other' ), '_ga_other' );
};

$tests['a service in a category without consent keeps its cookies'] = static function () {
	$config = open_site( array( service( 'google-analytics', 'necessary', array( '_ga' ) ) ) );
	assert_same( array(), deleted_with( $config, '_ga' ), '_ga' );
	assert_same( array( 'necessary' ), shown_in( $config, '_ga' ), '_ga' );
	assert_same( array(), $config['categories']['necessary']['services']['google-analytics']['cookies'], 'No rules' );
};

$tests['Google advertising cookies follow the consent that their tag waits for'] = static function () {
	$found   = array( '_gcl_au' => array( 'source' => 'database', 'category' => 'analytics' ) );
	$manager = service( 'google-tag-manager', 'analytics', array( '_gcl_' ) );
	$no_mode = array( 'settings' => array( 'gcm' => array( 'enabled' => false ) ) );
	foreach (
		array(
			array( 'marketing', open_site( array( $manager ), $found ) ),
			array( 'analytics', open_site( array( $manager ), $found, $no_mode ) ),
			array( 'marketing', open_site( array( $manager, service( 'google-ads', 'marketing' ) ), $found, $no_mode ) ),
			array( 'marketing', open_site( array(), $found, $no_mode ) ),
		) as [ $expected, $config ]
	) {
		assert_same( array( $expected ), shown_in( $config, '_gcl_au' ), 'Shown' );
		assert_same( array( $expected ), deleted_with( $config, '_gcl_au' ), 'Deleted' );
	}
};

$tests['login, cart and consent cookies are never deleted'] = static function () {
	$names = array( 'wordpress_logged_in_abc', 'wordpress_test_cookie', 'wp-settings-1', 'wp-settings-time-1', 'wp-postpass_abc', 'wp_woocommerce_session_abc', 'woocommerce_cart_hash', 'woocommerce_items_in_cart', 'cc_cookie', 'my_consent', 'im_youtube' );
	add_filter( 'tuedion_cookie_recipes', static fn( $recipes ) => $recipes + ( empty( $GLOBALS['tdcc_wide_recipe'] ) ? array() : array( 'wide' => array( 'name' => 'Wide', 'category' => 'analytics', 'auto_clear' => array( '/o|_/', '/^w/' ) ) ) ) );
	$GLOBALS['tdcc_wide_recipe'] = true;
	$wide                        = array( 'w*', 'c*', 'my*', 'i*', '*_*', '*', '/^w/', '/_/' );
	$config                      = open_site(
		array( service( 'own', 'analytics', array_merge( $names, $wide ) ) ),
		array_fill_keys( $names, array( 'source' => 'database', 'category' => 'marketing' ) ),
		array( 'settings' => array( 'cookie' => array( 'name' => 'my_consent' ), 'categories' => array( 3 => array( 'autoClear' => array( array( 'name' => '/^w/' ), array( 'name' => 'cc_cookie' ), array( 'name' => 'promo', 'path' => '/shop/' ) ) ) ) ) )
	);
	unset( $GLOBALS['tdcc_wide_recipe'] );
	foreach ( $names as $name ) {
		assert_same( array(), deleted_with( $config, $name ), $name );
		assert_same( false, matches( $config['categories']['analytics']['services']['own']['cookies'], $name ), "$name with the service" );
	}
	assert_same( array( 'analytics' ), deleted_with( $config, 'other_x' ), 'The wide pattern still deletes other cookies' );
	assert_same( array( 'name' => 'promo', 'path' => '/shop/' ), array_values( array_filter( $config['categories']['marketing']['autoClear']['cookies'], static fn( $rule ) => 'promo' === $rule['name'] ) )[0], 'A path from the settings stays' );
};

$tests['a cookie that nobody knows is not shown and not deleted'] = static function () {
	$config = open_site( array(), array( 'mystery' => array( 'source' => 'unclassified', 'category' => 'unclassified' ) ) );
	assert_same( array(), shown_in( $config, 'mystery' ), 'Shown' );
	assert_same( array(), deleted_with( $config, 'mystery' ), 'Deleted' );
};

$tests['updated cookie definitions: known cookies are shown and deleted, other ones stay out of the page'] = static function () {
	$file = $GLOBALS['tdcc_uploads'] . '/tuedion-cookie/open-cookie-database.json';
	mkdir( dirname( $file ), 0777, true );
	$record = static fn( $name, $category, $wildcard = false ) => array( 'name' => $name, 'provider' => 'Test', 'category' => $category, 'wildcard' => $wildcard, 'description' => "About $name", 'retention' => '1 year' );
	try {
		file_put_contents( $file, json_encode( array( $record( '_ga', 'analytics' ), $record( '_ga_', 'analytics', true ), $record( '_shopify_y', 'analytics' ), $record( 'amplitude_id_', 'marketing', true ), $record( 'cap', 'marketing', true ), $record( '_pk_id', 'analytics', true ), $record( 'not_on_this_site', 'marketing' ) ) ) );
		$config = open_site(
			array(),
			array(
				'_shopify_y'       => array( 'source' => 'database', 'category' => 'analytics' ),
				'amplitude_id_abc' => array( 'source' => 'database', 'category' => 'marketing' ),
				// The scan ran before the update.
				'_ga_ABC123'       => array( 'source' => 'unclassified', 'category' => 'unclassified' ),
				'_pk_id.1.1fff'    => array( 'source' => 'unclassified', 'category' => 'unclassified' ),
				'captcha'          => array( 'source' => 'unclassified', 'category' => 'unclassified' ),
			)
		);
	} finally {
		unlink( $file );
		rmdir( dirname( $file ) );
		rmdir( $GLOBALS['tdcc_uploads'] );
		Cookie_Database::clear_cache();
	}
	foreach ( array( '_shopify_y' => 'analytics', 'amplitude_id_abc' => 'marketing', '_ga_ABC123' => 'analytics', '_pk_id.1.1fff' => 'analytics' ) as $name => $category ) {
		assert_same( array( $category ), shown_in( $config, $name ), "$name: shown" );
		assert_same( array( $category ), deleted_with( $config, $name ), "$name: deleted" );
	}
	$rows = array_merge( ...array_map( static fn( $section ) => $section['cookieTable']['body'] ?? array(), $config['language']['translations']['en']['preferencesModal']['sections'] ) );
	assert_same( 'About _ga_', array_column( $rows, 'desc', 'name' )['_ga_ABC123'], 'The table explains a cookie that an older scan did not know' );
	assert_same( array( 'marketing' ), deleted_with( $config, 'amplitude_id_other' ), 'The end of the name differs for each visitor' );
	assert_same( array(), shown_in( $config, 'captcha' ), 'A short name without a separator is not the start of other names' );
	assert_same( false, str_contains( (string) json_encode( $config ), 'not_on_this_site' ), 'The page does not get the whole database' );
};

$tests['the page stays small'] = static function () {
	$config = open_site();
	$rules  = array_merge( ...array_map( static fn( $category ) => $category['autoClear']['cookies'] ?? array(), array_values( $config['categories'] ) ) );
	assert_same( true, strlen( gzencode( (string) json_encode( $rules ), 9 ) ) < 700, 'The rules need less than 700 bytes with gzip' );
};

$tests['an update compiles the configuration again'] = static function () {
	$old    = array( 'categories' => array( 'analytics' => array( 'services' => array( 'own' => array( 'cookies' => array( 'own_id' ) ) ) ) ) );
	$config = open_site( array( service( 'own', 'analytics', array( 'own_id' ) ) ), array(), array( 'transients' => array( 'tdcc_runtime_cfg_v161_en' => $old ) ) );
	assert_same( array( array( 'name' => 'own_id' ) ), $config['categories']['analytics']['services']['own']['cookies'], 'The stored configuration of 1.6.3 is not used' );
};

$tests['a change of the settings changes the rules in the same request'] = static function () {
	open_site( array( service( 'own', 'analytics', array( 'own_id' ) ) ) );
	$config = open_site( array( service( 'own', 'marketing', array( 'own_id' ) ) ) );
	assert_same( array( 'marketing' ), deleted_with( $config, 'own_id' ), 'own_id' );
};

$failed = 0;
foreach ( $tests as $name => $test ) {
	try {
		$test();
		echo "ok    $name\n";
	} catch ( Throwable $error ) {
		++$failed;
		echo "FAIL  $name\n    ", $error->getMessage(), "\n    ", basename( $error->getFile() ), ':', $error->getLine(), "\n";
	}
}
printf( "%d tests, %d failed\n", count( $tests ), $failed );
exit( $failed ? 1 : 0 );
