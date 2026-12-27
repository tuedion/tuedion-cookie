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
// The server of the test site gives the PHP session its own name. PHP allows this only before the first output.
session_name( 'SITESESSION' );
require __DIR__ . '/wordpress.php';

use Tuedion\CookieConsent\Admin\Pages\Categories_Page;
use Tuedion\CookieConsent\Consent\Cookie_Rules;
use Tuedion\CookieConsent\Consent\Cookie_Table_Builder;
use Tuedion\CookieConsent\Consent\Iframe_Enforcer;
use Tuedion\CookieConsent\Core\Migration_Runner;
use Tuedion\CookieConsent\Database\Cookie_Database;
use Tuedion\CookieConsent\I18n\Language_Packs;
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
		'google-maps'   => 'https://www.google.com/maps/embed?pb=1',
		'openstreetmap' => 'https://www.openstreetmap.org/export/embed.html',
		'spotify'       => 'https://open.spotify.com/embed/track/1',
		'soundcloud'    => 'https://w.soundcloud.com/player/?url=1',
	);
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

/**
 * Run a callback while the site uses downloaded cookie definitions.
 *
 * @param array    $records  Records of the Open Cookie Database.
 * @param callable $callback Returns the configuration.
 */
function with_definitions( array $records, callable $callback ): array {
	$file = $GLOBALS['tdcc_uploads'] . '/tuedion-cookie/open-cookie-database.json';
	mkdir( dirname( $file ), 0777, true );
	try {
		file_put_contents( $file, json_encode( $records ) );
		return $callback();
	} finally {
		unlink( $file );
		rmdir( dirname( $file ) );
		rmdir( $GLOBALS['tdcc_uploads'] );
		Cookie_Database::clear_cache();
	}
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

/** Sample addresses of the embeds that belong to marketing without a setting. */
const MAIN_EMBED_SOURCES = array(
	'youtube'     => 'https://www.youtube.com/embed/dQw4w9WgXcQ',
	'vimeo'       => 'https://player.vimeo.com/video/1',
	'google-maps' => 'https://www.google.com/maps/embed?pb=1',
);

$tests['YouTube, Vimeo and Google Maps follow the category of the site owner'] = static function () {
	foreach ( MAIN_EMBED_SOURCES as $id => $source ) {
		foreach ( OPTIONAL_CATEGORIES as $category ) {
			$config = open_site( array( service( $id, $category ) ) );
			assert_same( $category, Iframe_Enforcer::parse_embed_source( $source )['category'], "$id: the placeholder" );
			assert_same( $category, Cookie_Rules::get_service_category( $id ), "$id: the table and the rules" );
			// embedCategory() in bootstrap.js reads this list.
			$listed = array_filter( $config['categories'], static fn( $settings ) => isset( $settings['services'][ $id ] ) );
			assert_same( array( $category ), array_keys( $listed ), "$id: the switch in the window" );
		}
		open_site();
		assert_same( 'marketing', Iframe_Enforcer::parse_embed_source( $source )['category'], "$id without a setting" );
	}
};

$tests['an embed whose category is missing falls back to marketing'] = static function () {
	foreach ( MAIN_EMBED_SOURCES as $id => $source ) {
		open_site();
		// Settings that no screen of the plugin stores: the category is gone, the service is still there.
		$settings               = Repository::get_settings();
		$settings['categories'] = array_values( array_filter( $settings['categories'], static fn( $category ) => 'functionality' !== $category['id'] ) );
		$settings['services']   = array( service( $id, 'functionality' ) );
		Repository::write_settings( $settings );
		assert_same( 'marketing', Cookie_Rules::get_service_category( $id ), $id );
		assert_same( 'marketing', Iframe_Enforcer::parse_embed_source( $source )['category'], $id );
	}
};

$tests['an embed in "necessary" gets no placeholder'] = static function () {
	foreach ( MAIN_EMBED_SOURCES + array( 'openstreetmap' => 'https://www.openstreetmap.org/export/embed.html' ) as $id => $source ) {
		open_site( array( service( $id, 'necessary' ) ) );
		assert_same( null, Iframe_Enforcer::parse_embed_source( $source ), $id );
	}
};

/** Update or activate the plugin on a site and return: stored version, consent revision, number of planned scans. */
function migrate( ?string $from, array $services, callable $step, array $settings = array() ): array {
	open_site( $services, array(), array( 'settings' => $settings + array( 'scanner' => array( 'cron_enabled' => true ) ) ) );
	update_option( Schema::SCHEMA_VERSION_OPTION, $from );
	$GLOBALS['tdcc_cron'] = 0;
	$step();
	return array( get_option( Schema::SCHEMA_VERSION_OPTION ), Repository::get_settings()['revision'], $GLOBALS['tdcc_cron'] );
}

$tests['an update asks the visitors again only when the category of an embed changes'] = static function () {
	$update = static fn() => Migration_Runner::check_and_migrate( true );
	foreach ( array_keys( MAIN_EMBED_SOURCES ) as $id ) {
		assert_same( 2, migrate( '1.0.5', array( service( $id, 'functionality' ) ), $update )[1], "$id in functionality" );
		assert_same( 1, migrate( '1.0.5', array( service( $id, 'marketing' ) ), $update )[1], "$id in marketing" );
	}
	assert_same( 1, migrate( '1.0.5', array( service( 'openstreetmap', 'functionality' ) ), $update )[1], 'Another embed' );
	assert_same( array( TUEDION_COOKIE_SCHEMA_VERSION, 1 ), array_slice( migrate( '1.0.5', array(), $update ), 0, 2 ), 'No embed set up' );
};

$tests['an update keeps an embed closed that was in a category without consent'] = static function () {
	// The first request after the update can come from a visitor, and the database can refuse the log table.
	$steps = array(
		'visitor' => static fn() => Migration_Runner::check_and_migrate(),
		'owner'   => static fn() => Migration_Runner::check_and_migrate( true ),
	);
	$essential = array( 'categories' => array( 2 => array( 'id' => 'essential', 'label' => 'Essential', 'readOnly' => true ) ) );
	foreach ( $steps as $who => $step ) {
		foreach ( MAIN_EMBED_SOURCES as $id => $source ) {
			foreach ( array( 'necessary' => array(), 'essential' => $essential ) as $category => $settings ) {
				$result = migrate( '1.0.5', array( service( $id, $category ), service( 'openstreetmap', $category ) ), $step, $settings );
				assert_same( 1, $result[1], "$id, $category, $who: no new question" );
				assert_same( 'marketing', Iframe_Enforcer::parse_embed_source( $source )['category'] ?? 'no placeholder', "$id, $category, $who: waits for marketing, as in 1.6.3" );
				assert_same( array( 'marketing', $category ), array_column( Repository::get_settings()['services'], 'category' ), "$id, $category, $who: only this service moved" );
			}
			$GLOBALS['tdcc_columns'] = array();
			migrate( '1.0.2', array( service( $id, 'necessary' ) ), $step );
			$GLOBALS['tdcc_columns'] = array( 'id', 'verified' );
			assert_same( 'marketing', Cookie_Rules::get_service_category( $id ), "$id, $who: without the log table" );
		}
	}
	migrate( '1.0.5', array( service( 'youtube', 'necessary' ), service( 'google-maps', 'functionality' ) ), static function () {
		set_transient( 'tdcc_migration_failed', true ); // Version 1.6.3 could not change the table and waits one hour.
		Migration_Runner::check_and_migrate();
	} );
	assert_same( 2, Repository::get_settings()['revision'], 'Another embed has a new category: the visitors are asked' );
	$other = array( service( 'google-analytics', 'analytics' ), service( 'own', 'necessary' ) );
	migrate( '1.0.5', $other, $steps['visitor'], array( 'categories' => array( 3 => array( 'readOnly' => true ) ) ) );
	assert_same( array( 'analytics', 'necessary' ), array_column( Repository::get_settings()['services'], 'category' ), 'Marketing needs no consent on this site: other services stay' );
};

$tests['after the update the site owner can put an embed into "necessary"'] = static function () {
	$last = TUEDION_COOKIE_SCHEMA_VERSION;
	foreach ( array( static fn() => Migration_Runner::check_and_migrate(), static fn() => Migration_Runner::check_and_migrate( true ), static fn() => Migration_Runner::install() ) as $step ) {
		assert_same( array( $last, 1 ), array_slice( migrate( $last, array( service( 'youtube', 'necessary' ) ), $step ), 0, 2 ), 'Nothing to do' );
		assert_same( 'necessary', Cookie_Rules::get_service_category( 'youtube' ), 'The choice of the site owner stays' );
	}
};

$tests['a new activation plans the scan again and does not ask the visitors again'] = static function () {
	$last     = TUEDION_COOKIE_SCHEMA_VERSION;
	$map      = array( service( 'google-maps', 'functionality' ) );
	$activate = static fn() => Migration_Runner::install();
	assert_same( array( $last, 1, 1 ), migrate( $last, $map, $activate ), 'After the update' );
	assert_same( array( $last, 2, 1 ), migrate( '1.0.5', $map, $activate ), 'The activation is the update' );
	// The database refuses the table, and the owner activates the plugin twice.
	$GLOBALS['tdcc_columns'] = array();
	$refused                 = migrate( $last, $map, static function () use ( $activate ) {
		$activate();
		$activate();
	} );
	$GLOBALS['tdcc_columns'] = array( 'id', 'verified' );
	assert_same( 1, $refused[1], 'No new question while the table is missing' );
	assert_same( true, version_compare( $refused[0], $last, '<' ), 'The table is checked again' );
	$activate();
	assert_same( array( $last, 1 ), array( get_option( Schema::SCHEMA_VERSION_OPTION ), Repository::get_settings()['revision'] ), 'The table is there again' );
	unset( $GLOBALS['tdcc_options'][ Schema::SCHEMA_VERSION_OPTION ] );
	$activate();
	assert_same( array( $last, 1 ), array( get_option( Schema::SCHEMA_VERSION_OPTION ), Repository::get_settings()['revision'] ), 'A new installation' );
};

/** Start a new request: it has read nothing yet and does not hold the lock. */
function new_request( string $refused_option = '', bool $is_locked = false ): void {
	Repository::unlock_settings();
	( new ReflectionProperty( Repository::class, 'cached_settings' ) )->setValue( null, array() );
	Cookie_Rules::clear_cache();
	$GLOBALS['tdcc_refused_option'] = $refused_option;
	$GLOBALS['tdcc_is_locked']      = $is_locked;
}

/** What a page gives to a visitor: revision, category in the configuration, category that the placeholder waits for. */
function visit( string $id ): array {
	Migration_Runner::check_and_migrate();
	$config   = Compiler::compile();
	$category = array_keys( array_filter( $config['categories'], static fn( $category ) => isset( $category['services'][ $id ] ) ) );
	return array( $config['revision'], implode( ',', $category ), Iframe_Enforcer::parse_embed_source( MAIN_EMBED_SOURCES[ $id ] )['category'] ?? 'no placeholder' );
}

/** The stored settings: revision and category of each service. */
function stored(): array {
	$settings = get_option( Schema::OPTION_NAME );
	return array( $settings['revision'], array_column( $settings['services'], 'category', 'id' ) );
}

/** Prepare a site of version 1.6.3 with one embed. */
function open_old_site( string $id, string $category ): void {
	new_request();
	migrate( '1.0.5', array( service( $id, $category ) ), static fn() => null );
	$GLOBALS['tdcc_transients'] = array();
	$GLOBALS['tdcc_writes']     = array();
}

const OPEN_STEPS = array(
	array( 'youtube', 'necessary', array( 1, 'marketing', 'marketing' ) ),
	array( 'google-maps', 'functionality', array( 2, 'functionality', 'functionality' ) ),
);

$tests['a visitor who comes while the update is not stored gets the new category'] = static function () {
	foreach ( OPEN_STEPS as [ $id, $category, $expected ] ) {
		foreach ( array( 'another request holds the lock' => array( '', true ), 'the database refuses' => array( Schema::OPTION_NAME, false ) ) as $why => $request ) {
			open_old_site( $id, $category );
			foreach ( array( 'first', 'second', 'third' ) as $visitor ) {
				new_request( ...$request );
				assert_same( $expected, visit( $id ), "$id, $why: $visitor visitor" );
			}
			assert_same( array( 1, array( $id => $category ) ), stored(), "$id, $why: nothing is stored" );
			assert_same( $request[1] ? 0 : 1, $GLOBALS['tdcc_writes'][ Schema::OPTION_NAME ] ?? 0, "$id, $why: one attempt, not one for each visitor" );
			assert_same( array(), preg_grep( '/runtime_cfg/', array_keys( $GLOBALS['tdcc_transients'] ) ), "$id, $why: no configuration in the cache" );
			// The hour is over, and the next visitor finishes the step.
			$GLOBALS['tdcc_transients'] = array();
			new_request();
			assert_same( $expected, visit( $id ), "$id, $why: then" );
			assert_same( array( $expected[0], array( $id => $expected[1] ) ), stored(), "$id, $why: stored once" );
			assert_same( 1, count( preg_grep( '/runtime_cfg/', array_keys( $GLOBALS['tdcc_transients'] ) ) ), "$id, $why: the cache works again" );
			new_request();
			assert_same( $expected, visit( $id ), "$id, $why: from the cache" );
		}
	}
	new_request();
};

$tests['the site owner saves while the update is not stored'] = static function () {
	foreach ( OPEN_STEPS as [ $id, $category, $expected ] ) {
		open_old_site( $id, $category );
		new_request( Schema::OPTION_NAME );
		visit( $id );
		// The database works again, but the plugin still waits. The page reads the settings before it takes the lock.
		new_request();
		assert_same( $expected, visit( $id ), "$id: before the lock" );
		assert_same( true, Repository::lock_settings(), "$id: the lock" );
		assert_same( stored(), array( Repository::get_settings()['revision'], array_column( Repository::get_settings()['services'], 'category', 'id' ) ), "$id: with the lock, the settings as they are stored" );
		assert_same( array( 'success', true, 'analytics' ), add_service( 'own', 'analytics' ), "$id: the form saves" );
		assert_same( array( 1, array( $id => $category, 'own' => 'analytics' ) ), stored(), "$id: only the change of the owner is stored" );
		Repository::unlock_settings();
		assert_same( $expected, visit( $id ), "$id: after the lock, in the same request" );
		$GLOBALS['tdcc_transients'] = array();
		new_request();
		assert_same( $expected, visit( $id ), "$id: after the step" );
		assert_same( array( $expected[0], array( $id => $expected[1], 'own' => 'analytics' ) ), stored(), "$id: the revision rose once" );
	}
	new_request();
};

/** Send the form "Add Tracking Service" and return: type of the notice, whether it has a text, category of the stored service. */
function add_service( string $id, ?string $category ): array {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST                     = array( 'tuedion_save_service' => '1', 'svc_id' => $id, 'svc_label' => $id ) + ( null === $category ? array() : array( 'svc_category' => $category ) );
	$result                    = ( new ReflectionMethod( Categories_Page::class, 'handle_request' ) )->invoke( null );
	$_POST                     = array();
	return array( $result[1], null !== $result[0], array_column( Repository::get_settings()['services'], 'category', 'id' )[ $id ] ?? null );
}

$tests['the form for a service needs a category of the site'] = static function () {
	foreach ( array( 'youtube', 'own' ) as $id ) {
		open_site();
		foreach ( array( null, '', 'missing' ) as $category ) {
			assert_same( array( 'error', true, null ), add_service( $id, $category ), "$id: " . json_encode( $category ) );
		}
		foreach ( array( 'functionality', 'necessary' ) as $category ) {
			assert_same( array( 'success', true, $category ), add_service( $id, $category ), "$id: the choice counts" );
		}
		assert_same( array( 'error', true, 'necessary' ), add_service( $id, '' ), "$id: a refused form changes nothing" );
	}
	// The browser must not preselect a category.
	$page = (string) file_get_contents( TUEDION_COOKIE_PATH . 'includes/Admin/Pages/class-categories-page.php' );
	assert_same( 1, preg_match( '/<select name="svc_category"[^>]* required>\s*<option value="">/', $page ), 'The first option is empty' );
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

/** Session, login, form, cart and server cookies, as a browser shows them. */
const SESSION_COOKIES = array(
	'PHPSESSID', '__Secure-PHPSESSID', 'SITESESSION', 'JSESSIONID', 'JSESSIONID.1a2b', 'ASP.NET_SessionId', 'ASPSESSIONIDQABC',
	'.ASPXAUTH', '.AspNetCore.Session', 'connect.sid', 'sessionid', 'laravel_session', '__Secure-authjs.session-token',
	'XSRF-TOKEN', 'csrftoken', '_csrf', '__RequestVerificationToken_L1', 'form_key',
	'comment_author_abc', 'comment_author_email_abc', 'comment_author_url_abc', 'wp_lang', 'wp-saving-post', 'wfwaf-authcookie-abc',
	'edd_items_in_cart', 'cart', 'checkout_token', 'persistent_shopping_cart',
	'__cf_bm', '__cflb', 'cf_clearance', 'AWSALB', 'AWSALBCORS', 'ARRAffinitySameSite', 'BIGipServerpool', 'SERVERID', 'incap_ses_1_2',
	'wordpress_x1', 'wp-settings-x1', 'wp-postpass_x1', '_wp_session', 'wfls-remembered-x1', 'wf_loginalerted_x1',
	'wp_woocommerce_session_x1', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'woocommerce_recently_viewed',
	'edd_saved_cart', 'edd_cart_token', 'Cart', 'cart_currency', 'cart_sig', 'cart_ts', 'cart_ver',
	'_shopify_essential', '_secure_session_id', '_secure_account_session_id', '_customer_account_shop_sessions',
	'__Host-PHPSESSID', 'CGISESSID', 'ci_session', '_rails_session', 'rack.session', 'PLAY_SESSION',
	'remember_user_token', 'next-auth.x1', '__Secure-next-auth.x1', '__Host-next-auth.x1', 'authjs.x1',
	'__Host-authjs.x1', '__txn_x1', 'AUTH_SESSION_IDx1', 'KEYCLOAK_SESSION', 'CraftSessionId', 'fe_typo_user',
	'be_typo_user', 'xf_session', 'bbsessionhash', 'bbcpsessionhash', 'bbuserid', 'bbpassword', 'wires',
	'wires_challenge', 'NOPCOMMERCE.AUTH', 'SecureSessionID-x1', 'mage-cache-sessid', 'phpMyAdmin', 'pmaAuth-x1',
	'PLESKSESSID', 'csrf_x1', '__AntiXsrfToken', 'CRAFT_CSRF_TOKEN', 'xf_csrf', '_cfuvid', 'cf_chl_x1', 'cf_ob_info',
	'cf_use_ob', 'AWSELBx1', 'aws-waf-token', 'TiPMix', 'x-ms-routing-name', 'GCLB', 'TS01x1', 'INGRESSCOOKIE', 'SSLB',
	'NSC_x1', 'visid_incap_x1', 'nlbi_x1', '_abck', 'ak_bmsc', 'bm_sv', 'datadome', 'Datadome',
	'token', 'auth_token', 'auth-token', 'remember_me', 'user_session', 'login', 'cfid', 'cftoken', 'CFID', 'CFTOKEN',
	// The answers that other consent tools store.
	'OptanonConsent', 'OptanonAlertBoxClosed', 'CookieConsent', 'CookieConsentBulkTicket', 'euconsent-v2', 'usprivacy',
	'didomi_token', 'borlabs-cookie', 'cmplz_marketing', 'complianz_policy_id', 'cookieyes-consent', 'cookieyesID', 'cky-consent',
	'cookielawinfo-checkbox-analytics', 'CookieLawInfoConsent', 'viewed_cookie_policy', 'CookieScriptConsent',
	'cookiefirst-consent', 'CookieControl', 'cookieconsent_status', 'osano_consentmanager_uuid', '_iub_cs-123', '__cmpconsent1',
	'axeptio_cookies', 'hu-consent', 'cookie_notice_accepted', 'moove_gdpr_popup', 'FCCDCF', 'FCNEC',
	'frontend', 'auth0', 'auth0-mf_compat', 'KC_AUTH_STATE', 'KEYCLOAK_IDENTITY', 'KEYCLOAK_IDENTITY_LEGACY', 'SAML_abc', 'xf_user',
	'glt_3_abc', '__utp', 'ct_sfw_pass_key', 'ct_check_js', 'apbct_antibot', 'spbc_firewall_pass_key', 'jpp_math_pass',
	'ApplicationGatewayAffinity', 'ApplicationGatewayAffinityCORS',
);

/**
 * Cookies that look like the ones above, but are not. The last two store the consent for one tracker. A withdrawal
 * must delete them, or the tracker would read an old "yes".
 */
const ORDINARY_COOKIES = array( 'theme_choice', 'frontend_theme', 'KEYCLOAK_LOCALE', 'xf_style_id', 'glt', 'cookies-analytics', 'mtm_consent', 'nn_consent' );

$tests['updated definitions call session cookies "functionality": no withdrawal deletes them'] = static function () {
	$records = array();
	foreach ( array_merge( SESSION_COOKIES, ORDINARY_COOKIES ) as $name ) {
		$records[] = array( 'name' => $name, 'provider' => 'Test', 'category' => 'functionality', 'wildcard' => false, 'description' => "About $name", 'retention' => 'session' );
	}
	$config = with_definitions(
		$records,
		static fn() => open_site(
			// The site owner also wrote the names into a service and into a category.
			array( service( 'own', 'functionality', array_merge( SESSION_COOKIES, array( 'theme_choice', 'PHP*', 'c*' ) ) ) ),
			array_fill_keys( array_merge( SESSION_COOKIES, ORDINARY_COOKIES ), array( 'source' => 'database', 'category' => 'functionality' ) ),
			array( 'settings' => array( 'categories' => array( 1 => array( 'autoClear' => array_map( static fn( $name ) => array( 'name' => $name ), SESSION_COOKIES ) ) ) ) )
		)
	);
	assert_same( true, isset( $config['categories']['functionality'] ), 'The site has the category' );
	foreach ( SESSION_COOKIES as $name ) {
		assert_same( false, matches( $config['categories']['functionality']['services']['own']['cookies'], $name ), "One service off: $name stays" );
		assert_same( array(), deleted_with( $config, $name ), "One category or everything off: $name stays" );
		// The table never lists the cookies of the login and admin screens.
		$is_admin = str_starts_with( $name, 'wordpress_' ) || str_starts_with( $name, 'wp-settings-' );
		assert_same( $is_admin ? array() : array( 'necessary' ), shown_in( $config, $name ), "The table says the same about $name" );
	}
	foreach ( array_merge( ORDINARY_COOKIES, array( 'PHP_theme', 'color' ) ) as $name ) {
		assert_same( array( 'functionality' ), deleted_with( $config, $name ), "$name is deleted" );
	}
};

$tests['a session cookie that the scan does not know is not shown with a guessed duration'] = static function () {
	$config = open_site( array(), array( 'PHPSESSID' => array( 'source' => 'unclassified', 'category' => 'unclassified' ) ) );
	assert_same( array(), shown_in( $config, 'PHPSESSID' ), 'Shown' );
	assert_same( array(), deleted_with( $config, 'PHPSESSID' ), 'Deleted' );

	$config = open_site( array(), array( 'PHPSESSID' => array( 'source' => 'database', 'category' => 'functionality' ) ) );
	$rows   = array_merge( ...array_map( static fn( $section ) => $section['cookieTable']['body'] ?? array(), $config['language']['translations']['en']['preferencesModal']['sections'] ) );
	assert_same( 'Essential system cookie.', array_column( $rows, 'desc', 'name' )['PHPSESSID'], 'The table does not call a session cookie a tracking cookie' );
};

$tests['the table says when WordPress sets the cookies of the comment form'] = static function () {
	$names = array( 'comment_author_abc', 'comment_author_email_abc', 'comment_author_url_abc' );
	$entry = Cookie_Table_Builder::find_entry( $names[0] );
	assert_same( array(), array_diff( array_keys( Language_Packs::SUPPORTED_LANGUAGES ), array_keys( $entry['desc'] ) ), 'Every language has a text' );
	assert_same( true, str_contains( $entry['desc']['en'], 'only when the visitor ticks the checkbox' ), 'The condition' );
	foreach ( array( 'database' => 'functionality', 'unclassified' => 'unclassified' ) as $source => $category ) {
		open_site( array(), array_fill_keys( $names, array( 'source' => $source, 'category' => $category, 'description' => 'Tracks the author' ) ) );
		foreach ( array_keys( Language_Packs::SUPPORTED_LANGUAGES ) as $lang ) {
			$rows = array_column( Cookie_Table_Builder::build( 'necessary', $lang )['body'], null, 'name' );
			foreach ( $names as $name ) {
				assert_same( $entry['desc'][ $lang ], $rows[ $name ]['desc'] ?? 'no row', "$name, $lang, $source: description" );
				assert_same( Cookie_Table_Builder::resolve_duration( '347d', $lang ), $rows[ $name ]['duration'], "$name, $lang, $source: duration" );
			}
		}
	}
	assert_same( '347 gün', Cookie_Table_Builder::resolve_duration( '347d', 'tr' ), 'Duration' );
};

$tests['an embed that the site does not use claims no cookie of the site'] = static function () {
	$config = open_site();
	foreach ( array( 'player', 'PREF', 'NID', 'sp_view' ) as $name ) {
		assert_same( array(), deleted_with( $config, $name ), $name );
	}
	$config = open_site( array(), array(), array( 'detected' => array( 'vimeo' ) ) );
	assert_same( array( 'marketing' ), deleted_with( $config, 'player' ), 'With Vimeo on the site the name belongs to Vimeo' );
};

$tests['a cookie that nobody knows is not shown and not deleted'] = static function () {
	$config = open_site( array(), array( 'mystery' => array( 'source' => 'unclassified', 'category' => 'unclassified' ) ) );
	assert_same( array(), shown_in( $config, 'mystery' ), 'Shown' );
	assert_same( array(), deleted_with( $config, 'mystery' ), 'Deleted' );
};

$tests['updated cookie definitions: known cookies are shown and deleted, other ones stay out of the page'] = static function () {
	$record = static fn( $name, $category, $wildcard = false ) => array( 'name' => $name, 'provider' => 'Test', 'category' => $category, 'wildcard' => $wildcard, 'description' => "About $name", 'retention' => '1 year' );
	$config = with_definitions(
		array( $record( '_ga', 'analytics' ), $record( '_ga_', 'analytics', true ), $record( '_shopify_y', 'analytics' ), $record( 'amplitude_id_', 'marketing', true ), $record( 'cap', 'marketing', true ), $record( 'visitkey', 'analytics', true ), $record( 'not_on_this_site', 'marketing' ) ),
		static fn() => open_site(
			array(),
			array(
				'_shopify_y'       => array( 'source' => 'database', 'category' => 'analytics' ),
				'amplitude_id_abc' => array( 'source' => 'database', 'category' => 'marketing' ),
				// The scan ran before the update.
				'_ga_ABC123'       => array( 'source' => 'unclassified', 'category' => 'unclassified' ),
				'visitkey77'       => array( 'source' => 'unclassified', 'category' => 'unclassified' ),
				'captcha'          => array( 'source' => 'unclassified', 'category' => 'unclassified' ),
			)
		)
	);
	foreach ( array( '_shopify_y' => 'analytics', 'amplitude_id_abc' => 'marketing', '_ga_ABC123' => 'analytics', 'visitkey77' => 'analytics' ) as $name => $category ) {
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
