<?php
/**
 * Privacy_Tools class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Privacy;

use Tuedion\CookieConsent\Consent\Cookie_Table_Builder;
use Tuedion\CookieConsent\Consent\Language_Resolver;
use Tuedion\CookieConsent\Logs\Consent_Log_Table;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WordPress Core Privacy Tools Integration (GDPR Exporter, Eraser, Policy Content, and Live Declarations).
 */
final class Privacy_Tools {

	/**
	 * Register the privacy policy text, the personal data exporter and eraser, and the shortcodes.
	 */
	public static function register(): void {
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( self::class, 'register_data_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( self::class, 'register_data_eraser' ) );
		add_shortcode( 'tuedion_cookie_policy_link', array( self::class, 'render_policy_link_shortcode' ) );
		add_shortcode( 'tuedion_cookie_declaration', array( self::class, 'render_cookie_declaration_shortcode' ) );
		add_shortcode( 'tuedion_cookie_table', array( self::class, 'render_cookie_table_shortcode' ) );
	}

	/**
	 * Add suggested privacy policy content to the WordPress Privacy Policy guide.
	 */
	public static function add_privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$settings    = Repository::get_settings();
		$cookie_name = (string) ( $settings['cookie']['name'] ?? 'cc_cookie' );
		$cookie_days = (int) ( $settings['cookie']['expiresAfterDays'] ?? 182 );

		$content = sprintf(
			'<h2>%s</h2>
            <p>%s</p>
            <h3>%s</h3>
            <p>%s</p>
            <h3>%s</h3>
            <p>%s</p>',
			esc_html__( 'Cookie Consent and Privacy Choices', 'tuedion-cookie' ),
			esc_html__( 'We use Tuedion Cookie to provide an enterprise-grade consent management banner and preference center. When you visit our website, you have full granular control over which cookie categories (Strictly Necessary, Functionality, Analytics, Marketing) you wish to permit.', 'tuedion-cookie' ),
			esc_html__( 'How We Store Your Consent', 'tuedion-cookie' ),
			esc_html(
				sprintf(
					/* translators: 1: Consent cookie name, 2: Number of days the cookie is kept. */
					__( 'Your choices are saved in a first-party cookie named "%1$s" on your device for up to %2$d days. When the site administrator turns on consent logging, a pseudonymized record is kept: a random consent ID, the IP address with its last part removed, a one-way hash of the browser user agent, your choices and the time. The site keeps it so that it can show that consent was given (GDPR Article 7(1)).', 'tuedion-cookie' ),
					$cookie_name,
					$cookie_days
				)
			),
			esc_html__( 'Reversing or Updating Consent', 'tuedion-cookie' ),
			esc_html__( 'Consent is always reversible. You can reopen your preferences at any time by clicking the persistent Cookie Preferences button located at the corner of your screen.', 'tuedion-cookie' )
		);

		wp_add_privacy_policy_content( 'Tuedion Cookie', wp_kses_post( $content ) );
	}

	/**
	 * Register personal data exporter.
	 *
	 * @param array<string, array<string, mixed>> $exporters Registered personal data exporters.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_data_exporter( array $exporters ): array {
		$exporters['tuedion-cookie-consent'] = array(
			'exporter_friendly_name' => __( 'Tuedion Cookie Consent Records', 'tuedion-cookie' ),
			'callback'               => array( self::class, 'export_consent_data' ),
		);

		return $exporters;
	}

	/**
	 * Personal data exporter callback.
	 *
	 * WordPress calls it with the email address and page number. Consent records are keyed by a random
	 * consent ID and a masked IP address, never by email, so neither argument is used.
	 *
	 * @return array{data: list<array<string, mixed>>, done: bool}
	 */
	public static function export_consent_data(): array {
		$export_items = array(
			array(
				'group_id'    => 'tuedion-cookie-consent',
				'group_label' => __( 'Cookie Consent Records', 'tuedion-cookie' ),
				'item_id'     => 'consent-privacy-notice',
				'data'        => array(
					array(
						'name'  => __( 'Data Architecture', 'tuedion-cookie' ),
						'value' => __( 'The cookie choices of a visitor are stored in the browser of the visitor. When consent logging is on, the site also keeps records with a random consent ID and a masked IP address. These records hold no e-mail address, so they are not part of this export. With the consent ID, the site administrator can export the records on the Consent Logs screen of Tuedion Cookie.', 'tuedion-cookie' ),
					),
				),
			),
		);

		return array(
			'data' => $export_items,
			'done' => true,
		);
	}

	/**
	 * Register personal data eraser.
	 *
	 * @param array<string, array<string, mixed>> $erasers Registered personal data erasers.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_data_eraser( array $erasers ): array {
		$erasers['tuedion-cookie-consent'] = array(
			'eraser_friendly_name' => __( 'Tuedion Cookie Consent Records', 'tuedion-cookie' ),
			'callback'             => array( self::class, 'erase_consent_data' ),
		);

		return $erasers;
	}

	/**
	 * Personal data eraser callback.
	 *
	 * WordPress calls it with the email address and page number. Consent records are keyed by a random
	 * consent ID and a masked IP address, never by email, so neither argument is used.
	 *
	 * @return array{items_removed: bool, items_retained: bool, messages: list<string>, done: bool}
	 */
	public static function erase_consent_data(): array {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array( __( 'Tuedion Cookie holds no records for an e-mail address. To delete the consent records of a visitor, ask for the consent ID and use "Records of One Visitor" on the Consent Logs screen.', 'tuedion-cookie' ) ),
			'done'           => true,
		);
	}

	/**
	 * Shortcode helper: [tuedion_cookie_policy_link]
	 */
	public static function render_policy_link_shortcode(): string {
		return sprintf(
			'<button type="button" class="tdcc-open-preferences-link" data-cc="show-preferencesModal">%s</button>',
			esc_html__( 'Manage Cookie Preferences', 'tuedion-cookie' )
		);
	}

	/**
	 * Render complete cookie declaration for privacy/cookie policy pages.
	 * Shortcode: [tuedion_cookie_declaration]
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes. An empty string when the shortcode has none.
	 * @return string
	 */
	public static function render_cookie_declaration_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'lang'        => '',
				'show_button' => 'true',
				'show_intro'  => 'true',
			),
			is_array( $atts ) ? $atts : array(),
			'tuedion_cookie_declaration'
		);

		$lang       = ! empty( $atts['lang'] ) ? sanitize_key( (string) $atts['lang'] ) : Language_Resolver::get_current_language();
		$settings   = Repository::get_settings();
		$categories = (array) ( $settings['categories'] ?? array() );

		$rendered_categories = array();
		foreach ( $categories as $cat ) {
			if ( ! is_array( $cat ) ) {
				continue;
			}
			$cat_id = (string) ( $cat['id'] ?? '' );
			if ( '' === $cat_id ) {
				continue;
			}
			$table = Cookie_Table_Builder::build( $cat_id, $lang );
			if ( null === $table || empty( $table['body'] ) ) {
				continue;
			}

			$rendered_categories[] = array(
				'id'          => $cat_id,
				'label'       => (string) ( $cat['label'] ?? $cat_id ),
				'description' => (string) ( $cat['description'] ?? '' ),
				'table'       => $table,
			);
		}

		ob_start();
		?>
		<div class="tdcc-declaration-wrap" data-tdcc-lang="<?php echo esc_attr( $lang ); ?>">
			<?php if ( 'true' === $atts['show_intro'] ) : ?>
				<div class="tdcc-declaration-intro">
					<p>
						<?php echo esc_html__( 'This website uses cookies to personalize content, analyze traffic, and ensure you receive the best user experience. In accordance with data privacy regulations (GDPR / ePrivacy), below is a comprehensive list of all active cookies and tracking services categorized by their purpose.', 'tuedion-cookie' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( empty( $rendered_categories ) ) : ?>
				<div class="tdcc-declaration-empty">
					<p><?php echo esc_html__( 'No third-party tracking cookies are currently active on this site.', 'tuedion-cookie' ); ?></p>
				</div>
			<?php else : ?>
				<?php foreach ( $rendered_categories as $item ) : ?>
					<div class="tdcc-declaration-category" id="tdcc-cat-<?php echo esc_attr( $item['id'] ); ?>">
						<div class="tdcc-declaration-cat-header">
							<h3 class="tdcc-declaration-cat-title"><?php echo esc_html( $item['label'] ); ?></h3>
							<?php if ( ! empty( $item['description'] ) ) : ?>
								<p class="tdcc-declaration-cat-desc"><?php echo esc_html( $item['description'] ); ?></p>
							<?php endif; ?>
						</div>

						<div class="tdcc-table-responsive">
							<table class="tdcc-declaration-table">
								<thead>
									<tr>
										<th scope="col"><?php echo esc_html( $item['table']['headers']['name'] ?? 'Cookie' ); ?></th>
										<th scope="col"><?php echo esc_html( $item['table']['headers']['domain'] ?? 'Domain' ); ?></th>
										<th scope="col"><?php echo esc_html( $item['table']['headers']['duration'] ?? 'Duration' ); ?></th>
										<th scope="col"><?php echo esc_html( $item['table']['headers']['desc'] ?? 'Description' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $item['table']['body'] as $row ) : ?>
										<tr>
											<td class="tdcc-cell-name"><code><?php echo esc_html( $row['name'] ?? '' ); ?></code></td>
											<td class="tdcc-cell-domain"><?php echo esc_html( $row['domain'] ?? '' ); ?></td>
											<td class="tdcc-cell-duration"><span class="tdcc-badge-duration"><?php echo esc_html( $row['duration'] ?? '' ); ?></span></td>
											<td class="tdcc-cell-desc"><?php echo esc_html( $row['desc'] ?? '' ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>

			<?php if ( ! empty( $settings['logging']['enabled'] ) ) : ?>
				<?php // bootstrap.js fills in the ID and shows the line after the visitor made a choice. The HTML stays the same for all visitors, so page caches are safe. ?>
				<p class="tdcc-declaration-consent-id" data-tdcc-consent-id hidden>
					<?php echo esc_html__( 'Your consent ID:', 'tuedion-cookie' ); ?>
					<code></code>
				</p>
			<?php endif; ?>

			<?php if ( 'true' === $atts['show_button'] ) : ?>
				<div class="tdcc-declaration-actions">
					<button type="button" class="tdcc-declaration-manage-btn" data-cc="show-preferencesModal">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5c0-.6.1-1.2.2-1.7"></path><circle cx="8.5" cy="8.5" r="1.5"></circle><circle cx="7" cy="15" r="1.5"></circle><circle cx="15.5" cy="15.5" r="1.5"></circle></svg>
						<span><?php echo esc_html__( 'Change your consent', 'tuedion-cookie' ); ?></span>
					</button>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a single category cookie table.
	 * Shortcode: [tuedion_cookie_table category="analytics"]
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes. An empty string when the shortcode has none.
	 * @return string
	 */
	public static function render_cookie_table_shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'category' => 'necessary',
				'lang'     => '',
			),
			is_array( $atts ) ? $atts : array(),
			'tuedion_cookie_table'
		);

		$lang   = ! empty( $atts['lang'] ) ? sanitize_key( (string) $atts['lang'] ) : Language_Resolver::get_current_language();
		$cat_id = sanitize_key( (string) $atts['category'] );

		$table = Cookie_Table_Builder::build( $cat_id, $lang );
		if ( null === $table || empty( $table['body'] ) ) {
			return '';
		}

		ob_start();
		?>
		<div class="tdcc-table-responsive">
			<table class="tdcc-declaration-table">
				<thead>
					<tr>
						<th scope="col"><?php echo esc_html( $table['headers']['name'] ?? 'Cookie' ); ?></th>
						<th scope="col"><?php echo esc_html( $table['headers']['domain'] ?? 'Domain' ); ?></th>
						<th scope="col"><?php echo esc_html( $table['headers']['duration'] ?? 'Duration' ); ?></th>
						<th scope="col"><?php echo esc_html( $table['headers']['desc'] ?? 'Description' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $table['body'] as $row ) : ?>
						<tr>
							<td class="tdcc-cell-name"><code><?php echo esc_html( $row['name'] ?? '' ); ?></code></td>
							<td class="tdcc-cell-domain"><?php echo esc_html( $row['domain'] ?? '' ); ?></td>
							<td class="tdcc-cell-duration"><span class="tdcc-badge-duration"><?php echo esc_html( $row['duration'] ?? '' ); ?></span></td>
							<td class="tdcc-cell-desc"><?php echo esc_html( $row['desc'] ?? '' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
