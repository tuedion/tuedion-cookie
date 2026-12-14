<?php
/**
 * Persistent_Trigger class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Consent;

use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the floating button that opens the consent preferences again.
 */
final class Persistent_Trigger {

	/**
	 * Add the wp_footer hook for the trigger button.
	 */
	public static function register(): void {
		add_action( 'wp_footer', array( self::class, 'render_trigger' ) );
	}

	/**
	 * Check if the current request path matches any user-configured path exclusions.
	 *
	 * @param string $exclusions Excluded paths, one per line. A path matches when the request path starts with it.
	 */
	public static function is_path_excluded( string $exclusions ): bool {
		if ( empty( trim( $exclusions ) ) ) {
			return false;
		}

		$current_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$current_path = wp_parse_url( $current_uri, PHP_URL_PATH );
		if ( ! $current_path ) {
			$current_path = '/';
		}

		$lines = explode( "\n", str_replace( "\r", '', $exclusions ) );
		foreach ( $lines as $line ) {
			$pattern = trim( $line );
			if ( empty( $pattern ) ) {
				continue;
			}

			// Exact match or prefix match.
			if ( str_starts_with( $current_path, $pattern ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Print the trigger button in the footer, if the settings allow it on this page.
	 */
	public static function render_trigger(): void {
		if ( ! Frontend::should_load() ) {
			return;
		}

		if ( \Tuedion\CookieConsent\Diagnostics\Profiler::is_trigger_disabled() ) {
			return;
		}

		$settings = Repository::get_settings();
		$trigger  = $settings['trigger'] ?? array();

		if ( empty( $trigger['enabled'] ) ) {
			return;
		}

		// Check path exclusions.
		$exclusions = (string) ( $trigger['path_exclusions'] ?? '' );
		if ( self::is_path_excluded( $exclusions ) ) {
			return;
		}

		$mode              = (string) ( $trigger['mode'] ?? 'both' );
		$pos               = (string) ( $trigger['position'] ?? 'bottom-left' );
		$mobile_pos        = (string) ( $trigger['mobile_position'] ?? 'bottom-left' );
		$offset_x          = (int) ( $trigger['offset_x'] ?? 20 );
		$offset_y          = (int) ( $trigger['offset_y'] ?? 20 );
		$mob_offset_x      = (int) ( $trigger['mobile_offset_x'] ?? 16 );
		$mob_offset_y      = (int) ( $trigger['mobile_offset_y'] ?? 16 );
		$visibility_policy = (string) ( $trigger['visibility_policy'] ?? 'after_choice' );

		// Resolve label based on current locale across 9 languages.
		$lang           = Language_Resolver::get_current_language();
		$trigger_labels = array(
			'en' => 'Cookie Preferences',
			'tr' => 'Çerez Tercihleri',
			'de' => 'Datenschutzeinstellungen',
			'fr' => 'Préférences cookies',
			'es' => 'Preferencias de cookies',
			'it' => 'Preferenze cookie',
			'nl' => 'Cookievoorkeuren',
			'ar' => 'تفضيلات الخصوصية',
			'ru' => 'Настройки cookie',
		);
		$default_text   = $trigger_labels[ $lang ] ?? $trigger_labels['en'];
		$aria_label     = ! empty( $trigger['aria_label'] ) ? $trigger['aria_label'] : $default_text;
		$is_rtl         = ( 'ar' === $lang || is_rtl() );

		?>
		<div id="tdcc-persistent-trigger-wrapper"
			class="tdcc-trigger-wrapper tdcc-pos-<?php echo esc_attr( $pos ); ?> tdcc-mob-pos-<?php echo esc_attr( $mobile_pos ); ?><?php echo $is_rtl ? ' tdcc-rtl' : ''; ?>"
			data-policy="<?php echo esc_attr( $visibility_policy ); ?>"
			<?php echo $is_rtl ? 'dir="rtl"' : ''; ?>
			style="--tdcc-trig-x: <?php echo esc_attr( (string) $offset_x ); ?>px; --tdcc-trig-y: <?php echo esc_attr( (string) $offset_y ); ?>px; --tdcc-trig-mob-x: <?php echo esc_attr( (string) $mob_offset_x ); ?>px; --tdcc-trig-mob-y: <?php echo esc_attr( (string) $mob_offset_y ); ?>px;">
			<button type="button"
					id="tdcc-persistent-trigger-btn"
					class="tdcc-persistent-trigger tdcc-mode-<?php echo esc_attr( $mode ); ?>"
					aria-label="<?php echo esc_attr( $aria_label ); ?>">
				<?php if ( 'icon' === $mode || 'both' === $mode ) : ?>
					<span class="tdcc-trigger-icon" aria-hidden="true"><svg class="tdcc-trigger-svg" viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"></path><path d="M8.5 8.5v.01"></path><path d="M7 14v.01"></path><path d="M11 17v.01"></path><path d="M15 13v.01"></path></svg></span>
				<?php endif; ?>
				<?php if ( 'text' === $mode || 'both' === $mode ) : ?>
					<span class="tdcc-trigger-text"><?php echo esc_html( $default_text ); ?></span>
				<?php endif; ?>
			</button>
		</div>
		<?php
	}
}
