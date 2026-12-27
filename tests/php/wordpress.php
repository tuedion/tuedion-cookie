<?php
/**
 * A small stand-in for WordPress: the functions that the settings, the scanner and the cookie table call.
 * Options and transients live in memory. No database, no HTTP requests.
 *
 * @package TuedionCookie
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'TUEDION_COOKIE_VERSION', '0.0.0' );
define( 'TUEDION_COOKIE_PATH', dirname( __DIR__, 2 ) . '/' );

preg_match( "/'TUEDION_COOKIE_SCHEMA_VERSION', '([^']+)'/", (string) file_get_contents( TUEDION_COOKIE_PATH . 'tuedion-cookie.php' ), $match );
define( 'TUEDION_COOKIE_SCHEMA_VERSION', $match[1] );

// The columns that the log table has after dbDelta(), and the number of tasks that were planned.
$GLOBALS['tdcc_columns']    = array( 'id', 'verified' );
$GLOBALS['tdcc_cron']       = 0;
$GLOBALS['tdcc_options']    = array();
$GLOBALS['tdcc_transients'] = array();
$GLOBALS['tdcc_uploads']    = sys_get_temp_dir() . '/tdcc-tests-' . getmypid();

function get_option( $name, $default_value = false ) { return $GLOBALS['tdcc_options'][ $name ] ?? $default_value; }
function update_option( $name, $value ) {
	$GLOBALS['tdcc_writes'][ $name ] = ( $GLOBALS['tdcc_writes'][ $name ] ?? 0 ) + 1;
	if ( ( $GLOBALS['tdcc_refused_option'] ?? '' ) === $name ) {
		return false;
	}
	$GLOBALS['tdcc_options'][ $name ] = $value;
	return true;
}
function add_option( $name, $value ) { return isset( $GLOBALS['tdcc_options'][ $name ] ) ? false : update_option( $name, $value ); }
function delete_option( $name ) { unset( $GLOBALS['tdcc_options'][ $name ] ); return true; }
function get_transient( $name ) { return $GLOBALS['tdcc_transients'][ $name ] ?? false; }
function set_transient( $name, $value ) { $GLOBALS['tdcc_transients'][ $name ] = $value; return true; }
function delete_transient( $name ) { unset( $GLOBALS['tdcc_transients'][ $name ] ); return true; }

function add_action() {}
function add_filter( $hook, $callback ) { $GLOBALS['tdcc_filters'][ $hook ][] = $callback; }
function apply_filters( $hook, $value ) {
	foreach ( $GLOBALS['tdcc_filters'][ $hook ] ?? array() as $callback ) {
		$value = $callback( $value );
	}
	return $value;
}
function do_action() {}
function did_action() { return 1; }
function check_admin_referer() { return 1; }
function wp_doing_cron() { return false; }
function wp_doing_ajax() { return false; }
function wp_clear_scheduled_hook() {}
function wp_next_scheduled() { return false; }
function wp_get_schedule() { return false; }
function wp_schedule_event() { ++$GLOBALS['tdcc_cron']; }
function has_filter() { return false; }
function __( $text ) { return $text; }
function _n( $single, $plural, $count ) { return 1 === $count ? $single : $plural; }
function esc_html__( $text ) { return $text; }
function esc_html( $text ) { return htmlspecialchars( (string) $text, ENT_QUOTES ); }
function esc_attr( $text ) { return esc_html( $text ); }
function esc_url( $url ) { return $url; }
function esc_url_raw( $url ) { return $url; }
function sanitize_text_field( $text ) { return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $text ) ) ); }
function sanitize_textarea_field( $text ) { return trim( (string) $text ); }
function sanitize_key( $key ) { return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) ); }
function sanitize_hex_color( $color ) { return $color; }
function sanitize_email( $email ) { return $email; }
function wp_kses( $html ) { return $html; }
function wp_kses_post( $html ) { return $html; }
function wp_strip_all_tags( $text ) { return trim( strip_tags( (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text ) ) ); }
function wp_unslash( $value ) { return $value; }
function wp_parse_url( $url, $component = -1 ) { return parse_url( $url, $component ); }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function wp_json_file_decode( $file, $options = array() ) { return json_decode( (string) file_get_contents( $file ), ! empty( $options['associative'] ) ); }
function wp_upload_dir() { return array( 'basedir' => $GLOBALS['tdcc_uploads'] ); }
function trailingslashit( $path ) { return rtrim( $path, '/' ) . '/'; }
function maybe_serialize( $value ) { return is_array( $value ) ? serialize( $value ) : $value; }
function home_url( $path = '' ) { return 'https://site.test' . $path; }
function get_locale() { return 'en_US'; }
function determine_locale() { return 'en_US'; }
function get_privacy_policy_url() { return ''; }
function get_page_by_path() { return null; }
function get_permalink() { return ''; }
function is_ssl() { return true; }
function is_admin() { return false; }
function is_multisite() { return false; }
function get_current_blog_id() { return 1; }
function wp_cache_delete() { return true; }
function wp_load_alloptions() { return array(); }
function current_time() { return '2026-01-01 00:00:00'; }

/**
 * The lock of the WordPress updater: always free.
 */
class WP_Upgrader {
	public static function create_lock() { return empty( $GLOBALS['tdcc_is_locked'] ); }
	public static function release_lock() { return true; }
}

/**
 * A database that answers nothing.
 */
class TDCC_Test_Database {
	public $options = 'wp_options';
	public $prefix  = 'wp_';
	public function get_col() { return $GLOBALS['tdcc_columns']; }
	public function __call( $name, $arguments ) { return null; }
}
$GLOBALS['wpdb'] = new TDCC_Test_Database();

require TUEDION_COOKIE_PATH . 'includes/Core/class-autoloader.php';
Tuedion\CookieConsent\Core\Autoloader::register();
