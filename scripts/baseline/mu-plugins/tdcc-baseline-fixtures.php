<?php
/**
 * Plugin Name: Tuedion Cookie baseline fixtures (test only)
 * Description: Loaded only in the local wp-env site that scripts/baseline.js uses. It adds known tracker scripts, raw iframes and immune-handle filter cases, so that the output of Tuedion Cookie can be recorded and compared. It is not part of the plugin and never ships.
 *
 * Scenario switches are read from the option "baseline_fixture_flags" (an array of booleans),
 * which scripts/baseline.js sets before each request group. Every request is reproducible.
 *
 * @package TuedionCookieBaseline
 */

defined( 'ABSPATH' ) || exit;

/**
 * Return true when the named scenario switch is on.
 *
 * @param string $name Switch name.
 * @return bool
 */
function baseline_fixture_flag( $name ) {
	$flags = get_option( 'baseline_fixture_flags', array() );
	return is_array( $flags ) && ! empty( $flags[ $name ] );
}

// 1. Enqueued scripts: a tracker that must be blocked and a tracker-like script that the filter makes immune.
add_action(
	'wp_enqueue_scripts',
	static function () {
		wp_enqueue_script( 'baseline-gtag', 'https://www.googletagmanager.com/gtag/js?id=G-BASELINE1', array(), null, false );
		wp_add_inline_script( 'baseline-gtag', "window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','G-BASELINE1');" );
		wp_enqueue_script( 'baseline-essential', 'https://www.google-analytics.com/analytics.js', array(), null, true );
	}
);

// 2. The documented filter tuedion_cookie_immune_script_handles.
add_filter(
	'tuedion_cookie_immune_script_handles',
	static function ( $handles ) {
		if ( baseline_fixture_flag( 'immune_filter_invalid' ) ) {
			// Not an array: the plugin must fall back to its built-in list.
			return 'baseline-essential';
		}
		if ( baseline_fixture_flag( 'immune_filter' ) ) {
			// Mixed input: upper case (sanitize_key lowers it), a non-string and an empty string.
			$handles[] = 'Baseline-Essential';
			$handles[] = 42;
			$handles[] = '';
		}
		return $handles;
	}
);

// 3. Raw markup that a theme or another plugin prints directly (full-page output buffer path).
add_action(
	'wp_head',
	static function () {
		echo '<script async src="https://www.googletagmanager.com/gtag/js?id=G-RAWHEAD1"></script>' . "\n";
		echo "<script>(function(h,o,t,j,a,r){h.hj=h.hj||function(){(h.hj.q=h.hj.q||[]).push(arguments)};h._hjSettings={hjid:1000001,hjsv:6};})(window,document,'https://static.hotjar.com/c/hotjar-','.js?sv=');</script>\n";
	},
	99
);

add_action(
	'wp_footer',
	static function () {
		echo '<div class="baseline-raw-embeds">' . "\n";
		echo '<iframe width="560" height="315" src="https://www.youtube.com/embed/aqz-KE-bpKQ?rel=0" title="Raw YouTube" allowfullscreen></iframe>' . "\n";
		echo '<iframe src="https://player.vimeo.com/video/76979871" width="640" height="360" title="Raw Vimeo"></iframe>' . "\n";
		echo '<iframe src="https://www.google.com/maps/embed?pb=!1m18!1m12" width="600" height="450" title="Raw Maps"></iframe>' . "\n";
		echo '<script src="https://connect.facebook.net/en_US/fbevents.js"></script>' . "\n";
		echo "<script>fbq('init','1000000000000001');fbq('track','PageView');</script>\n";
		echo '</div>' . "\n";
	},
	5
);
