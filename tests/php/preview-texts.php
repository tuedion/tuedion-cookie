<?php
/**
 * Tests for the texts of the live preview: they are the texts that the visitor gets, as plain text.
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

use Tuedion\CookieConsent\Admin\Assets;
use Tuedion\CookieConsent\I18n\Translation_Manager;
use Tuedion\CookieConsent\Settings\Compiler;
use Tuedion\CookieConsent\Settings\Defaults;
use Tuedion\CookieConsent\Settings\Repository;

/** Set up a site with imported texts and give the texts of the public configuration. */
function open_site( array $imported = array(), array $banner = array() ): array {
	$GLOBALS['tdcc_transients'] = array();
	$GLOBALS['tdcc_filters']    = array();
	$GLOBALS['tdcc_options']['tdcc_scanner_results'] = array( 'timestamp' => 1, 'detected_cookies' => array(), 'detected_services' => array() );
	$GLOBALS['tdcc_options'][ Translation_Manager::CUSTOM_TRANSLATIONS_OPTION ] = $imported;
	assert_same( array(), Repository::save_settings( array_replace_recursive( Defaults::get(), array( 'banner' => $banner ) ) ), 'The settings are valid' );
	return Compiler::compile()['language']['translations'];
}

function assert_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		throw new RuntimeException( $message . "\n    expected: " . json_encode( $expected ) . "\n    actual:   " . json_encode( $actual ) );
	}
}

/** Compare every text of the preview with the public configuration of one language. */
function assert_same_texts( array $public, array $preview ): void {
	$sections = array_column( $public['preferencesModal']['sections'], 'title', 'linkedCategory' );
	$expected = array(
		'bannerTitle'  => $public['consentModal']['title'],
		'bannerDesc'   => $public['consentModal']['description'],
		'acceptAll'    => $public['consentModal']['acceptAllBtn'],
		'reject'       => $public['consentModal']['acceptNecessaryBtn'],
		'manage'       => $public['consentModal']['showPreferencesBtn'],
		'prefTitle'    => $public['preferencesModal']['title'],
		'prefDesc'     => $public['preferencesModal']['sections'][0]['description'],
		'prefSave'     => $public['preferencesModal']['savePreferencesBtn'],
		'catNecessary' => $sections['necessary'],
		'catAnalytics' => $sections['analytics'],
		'catMarketing' => $sections['marketing'],
	);
	foreach ( $expected as $key => $text ) {
		assert_same( $text, $preview[ $key ] ?? null, $key );
	}
}

$tests = array();

$tests['the preview has the texts of the language packs'] = static function () {
	$public  = open_site();
	$preview = Assets::get_preview_texts();
	assert_same_texts( $public['en'], $preview['en'] );
	assert_same_texts( $public['tr'], $preview['tr'] );
	assert_same( false, $preview['en']['bannerDesc'] === $preview['tr']['bannerDesc'], 'Each language has its own text' );
};

$tests['the preview has the texts that the site owner imported'] = static function () {
	$own     = array(
		'tr' => array(
			'consentModal'     => array( 'title' => 'Bahçemizde çerez var', 'acceptAllBtn' => 'Olur' ),
			'preferencesModal' => array( 'savePreferencesBtn' => 'Seçimi sakla' ),
		),
	);
	$public  = open_site( $own );
	$preview = Assets::get_preview_texts();
	assert_same( 'Bahçemizde çerez var', $preview['tr']['bannerTitle'], 'The title' );
	assert_same_texts( $public['tr'], $preview['tr'] );
	assert_same_texts( $public['en'], $preview['en'] );
};

$tests['the preview has the texts of the filter tuedion_cookie_translations'] = static function () {
	open_site();
	add_filter(
		'tuedion_cookie_translations',
		static function ( $packs ) {
			$packs['en']['consentModal']['title'] = 'From the filter';
			return $packs;
		}
	);
	assert_same( 'From the filter', Assets::get_preview_texts()['en']['bannerTitle'], 'The title' );
};

$tests['the text of a hidden button is there, because the editor can show the button'] = static function () {
	$public = open_site( array( 'en' => array( 'consentModal' => array( 'acceptNecessaryBtn' => 'No, thanks' ) ) ), array( 'show_reject_button' => false ) );
	assert_same( false, isset( $public['en']['consentModal']['acceptNecessaryBtn'] ), 'The public page has no reject button' );
	assert_same( 'No, thanks', Assets::get_preview_texts()['en']['reject'], 'The preview' );
};

$tests['HTML becomes plain text'] = static function () {
	open_site( array( 'en' => array( 'consentModal' => array( 'title' => 'Salt &amp; pepper', 'description' => 'Read our <a href="/policy">policy</a>.<script>alert(1)</script>' ) ) ) );
	$preview = Assets::get_preview_texts()['en'];
	assert_same( 'Salt & pepper', $preview['bannerTitle'], 'An entity' );
	assert_same( 'Read our policy.', $preview['bannerDesc'], 'A link and a script' );
};

$tests['an empty text is left out, so the preview keeps its own'] = static function () {
	open_site( array( 'en' => array( 'consentModal' => array( 'title' => '' ) ) ) );
	assert_same( false, isset( Assets::get_preview_texts()['en']['bannerTitle'] ), 'The title' );
};

$tests['the preview does not write the cache of the public pages'] = static function () {
	open_site();
	$GLOBALS['tdcc_transients'] = array();
	Assets::get_preview_texts();
	assert_same( array(), array_filter( array_keys( $GLOBALS['tdcc_transients'] ), static fn( $name ) => str_starts_with( $name, 'tdcc_runtime_cfg' ) ), 'Cache entries' );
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
