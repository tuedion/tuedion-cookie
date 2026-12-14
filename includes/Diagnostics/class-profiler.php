<?php
/**
 * Profiler class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Diagnostics;

use Tuedion\CookieConsent\Integrations\Cache_Compatibility;
use Tuedion\CookieConsent\Settings\Repository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tuedion Cookie — Enterprise Telemetry Profiler & Parametric Isolation Engine.
 *
 * Provides granular URL-based subsystem isolation:
 * - ?tdcc_safe=1             => Complete frontend bypass (zero assets/hooks)
 * - ?tdcc_disable_scripts=1  => Disables Script_Enforcer (script rewriting)
 * - ?tdcc_disable_iframes=1  => Disables Iframe_Enforcer (iframe blocking)
 * - ?tdcc_disable_gcm=1      => Disables Google Consent Mode v2 head injection
 * - ?tdcc_disable_modal=1    => Disables CookieConsent.run() execution in browser
 * - ?tdcc_disable_trigger=1  => Disables Persistent Privacy Trigger button
 * - ?tdcc_debug=1            => Injects live floating HUD and console telemetry
 */
final class Profiler {

	/**
	 * Time when init() ran, from microtime( true ). 0.0 before init().
	 *
	 * @var float
	 */
	private static float $start_time = 0.0;
	/**
	 * Memory usage in bytes when init() ran.
	 *
	 * @var int
	 */
	private static int $start_memory = 0;

	/**
	 * Script events recorded in this request.
	 *
	 * @var list<array{handle: string, src: string, action: string, category: string|null, service: string|null, time_ms: float}>
	 */
	private static array $script_events = array();

	/**
	 * Iframe events recorded in this request.
	 *
	 * @var list<array{src: string, category: string, service: string, time_ms: float}>
	 */
	private static array $iframe_events = array();

	/**
	 * Store the start time and memory, and add the debug overlay hooks when debug mode is on.
	 */
	public static function init(): void {
		if ( 0.0 === self::$start_time ) {
			self::$start_time   = microtime( true );
			self::$start_memory = memory_get_usage();
		}

		if ( self::is_debug_active() && ! is_admin() ) {
			add_action( 'wp_footer', array( self::class, 'render_debug_overlay' ), 9999 );
			add_action( 'send_headers', array( self::class, 'inject_debug_headers' ) );
			if ( ! headers_sent() ) {
				nocache_headers();
			}
		}
	}

	/**
	 * Determine if current user is authorized to invoke diagnostics or bypass flags.
	 * Security: WP_DEBUG alone must never grant bypass capability to anonymous visitors.
	 */
	private static function can_debug(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Check if complete safe mode (bypass) is requested.
	 */
	public static function is_bypassed(): bool {
		if ( ! self::can_debug() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug query parameter.
		return ! empty( $_GET['tdcc_safe'] ) || ! empty( $_GET['tdcc_bypass'] );
	}

	/**
	 * Check if Script_Enforcer is disabled via query param.
	 */
	public static function is_script_enforcer_disabled(): bool {
		if ( ! self::can_debug() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug query parameter.
		return self::is_bypassed() || ! empty( $_GET['tdcc_disable_scripts'] );
	}

	/**
	 * Check if Iframe_Enforcer is disabled via query param.
	 */
	public static function is_iframe_enforcer_disabled(): bool {
		if ( ! self::can_debug() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug query parameter.
		return self::is_bypassed() || ! empty( $_GET['tdcc_disable_iframes'] );
	}

	/**
	 * Check if GCM v2 head tag is disabled via query param.
	 */
	public static function is_gcm_disabled(): bool {
		if ( ! self::can_debug() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug query parameter.
		return self::is_bypassed() || ! empty( $_GET['tdcc_disable_gcm'] );
	}

	/**
	 * Check if client-side CookieConsent.run() is disabled via query param.
	 */
	public static function is_modal_disabled(): bool {
		if ( ! self::can_debug() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug query parameter.
		return self::is_bypassed() || ! empty( $_GET['tdcc_disable_modal'] );
	}

	/**
	 * Check if Persistent Privacy Trigger is disabled via query param.
	 */
	public static function is_trigger_disabled(): bool {
		if ( ! self::can_debug() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug query parameter.
		return self::is_bypassed() || ! empty( $_GET['tdcc_disable_trigger'] );
	}

	/**
	 * Check if telemetry / debug HUD is active.
	 */
	public static function is_debug_active(): bool {
		if ( ! self::can_debug() ) {
			return false;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only debug query parameter.
		if ( ! empty( $_GET['tdcc_debug'] ) ) {
			return true;
		}

		$settings = Repository::get_settings();
		return ! empty( $settings['advanced']['debug_mode'] );
	}

	/**
	 * Record script inspection or transformation event.
	 *
	 * @param string      $handle   Script handle.
	 * @param string      $src      Script URL.
	 * @param string      $action   What the enforcer did, for example 'ALLOWED'.
	 * @param string|null $category Optional. Consent category. Default null.
	 * @param string|null $service  Optional. Service ID. Default null.
	 */
	public static function record_script( string $handle, string $src, string $action, ?string $category = null, ?string $service = null ): void {
		self::$script_events[] = array(
			'handle'   => $handle,
			'src'      => $src,
			'action'   => $action,
			'category' => $category,
			'service'  => $service,
			'time_ms'  => round( ( microtime( true ) - ( self::$start_time ? self::$start_time : microtime( true ) ) ) * 1000, 2 ),
		);
	}

	/**
	 * Record iframe interception event.
	 *
	 * @param string $src      Iframe URL.
	 * @param string $category Consent category.
	 * @param string $service  Service ID.
	 */
	public static function record_iframe( string $src, string $category, string $service ): void {
		self::$iframe_events[] = array(
			'src'      => $src,
			'category' => $category,
			'service'  => $service,
			'time_ms'  => round( ( microtime( true ) - ( self::$start_time ? self::$start_time : microtime( true ) ) ) * 1000, 2 ),
		);
	}

	/**
	 * Get compiled summary for diagnostics and headers.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_summary(): array {
		$now         = microtime( true );
		$elapsed_ms  = round( ( $now - ( self::$start_time ? self::$start_time : $now ) ) * 1000, 2 );
		$peak_mem_mb = round( memory_get_peak_usage( true ) / 1048576, 2 );

		$blocked_count = 0;
		foreach ( self::$script_events as $ev ) {
			if ( 'BLOCKED' === $ev['action'] ) {
				++$blocked_count;
			}
		}

		return array(
			'elapsed_ms'      => $elapsed_ms,
			'peak_memory_mb'  => $peak_mem_mb,
			'scripts_total'   => count( self::$script_events ),
			'scripts_blocked' => $blocked_count,
			'iframes_blocked' => count( self::$iframe_events ),
			'cache_plugins'   => Cache_Compatibility::get_active_cache_plugins(),
			'isolation_flags' => array(
				'safe_mode'       => self::is_bypassed(),
				'disable_scripts' => self::is_script_enforcer_disabled(),
				'disable_iframes' => self::is_iframe_enforcer_disabled(),
				'disable_gcm'     => self::is_gcm_disabled(),
				'disable_modal'   => self::is_modal_disabled(),
				'disable_trigger' => self::is_trigger_disabled(),
			),
			'script_events'   => self::$script_events,
			'iframe_events'   => self::$iframe_events,
		);
	}

	/**
	 * Inject diagnostic HTTP headers.
	 */
	public static function inject_debug_headers(): void {
		if ( headers_sent() ) {
			return;
		}

		$summary = self::get_summary();
		header( 'X-Tuedion-Cookie-Debug: 1' );
		header(
			sprintf(
				'X-Tuedion-Cookie-Profile: time=%sms; mem=%sMB; scripts=%d; blocked=%d; iframes=%d',
				$summary['elapsed_ms'],
				$summary['peak_memory_mb'],
				$summary['scripts_total'],
				$summary['scripts_blocked'],
				$summary['iframes_blocked']
			)
		);
	}

	/**
	 * Render the floating Live Diagnostic HUD at the bottom-right of the frontend.
	 */
	public static function render_debug_overlay(): void {
		$summary       = self::get_summary();
		$cache_plugins = ! empty( $summary['cache_plugins'] ) ? implode( ', ', $summary['cache_plugins'] ) : 'None Detected';
		$json_data     = wp_json_encode( $summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );

		$server_host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$server_uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$current_url = ( is_ssl() ? 'https://' : 'http://' ) . $server_host . $server_uri;
		// strtok() keeps internal state, so call it once.
		$url_without_params = strtok( $current_url, '?' );
		if ( ! $url_without_params ) {
			$url_without_params = $current_url;
		}

		?>
		<!-- TUEDION COOKIE PRO DIAGNOSTIC HUD -->
		<div id="tdcc-debug-hud" style="position:fixed;bottom:16px;right:16px;z-index:9999999;font-family:ui-monospace,SFMono-Regular,Menlo,Monaco,Consolas,monospace;font-size:12px;line-height:1.4;background:#0f172a;color:#f8fafc;border:1px solid #38bdf8;border-radius:10px;box-shadow:0 20px 25px -5px rgba(0,0,0,0.5),0 8px 10px -6px rgba(0,0,0,0.5);max-width:440px;width:calc(100vw - 32px);">
			<div style="background:#1e293b;padding:10px 14px;border-top-left-radius:9px;border-top-right-radius:9px;border-bottom:1px solid #334155;display:flex;align-items:center;justify-content:space-between;cursor:pointer;" onclick="var b=document.getElementById('tdcc-debug-body');b.style.display=b.style.display==='none'?'block':'none';">
				<span style="font-weight:700;color:#38bdf8;display:flex;align-items:center;gap:6px;">
					<span style="font-size:14px;">🛡️</span> Tuedion Pro Telemetry
				</span>
				<div style="display:flex;align-items:center;gap:8px;">
					<span style="background:#0284c7;color:#fff;padding:2px 8px;border-radius:9999px;font-size:11px;font-weight:600;"><?php echo esc_html( (string) $summary['elapsed_ms'] ); ?> ms</span>
					<span style="color:#94a3b8;font-size:11px;">▼ click to toggle</span>
				</div>
			</div>
			<div id="tdcc-debug-body" style="padding:14px;max-height:480px;overflow-y:auto;display:block;">
				<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:12px;">
					<div style="background:#090d16;padding:8px;border-radius:6px;border:1px solid #1e293b;">
						<div style="color:#94a3b8;font-size:10px;text-transform:uppercase;">Scripts Blocked</div>
						<div style="font-size:18px;font-weight:700;color:<?php echo $summary['scripts_blocked'] > 0 ? '#fbbf24' : '#34d399'; ?>;">
							<?php echo esc_html( (string) $summary['scripts_blocked'] ); ?> <span style="font-size:12px;color:#64748b;">/ <?php echo esc_html( (string) $summary['scripts_total'] ); ?></span>
						</div>
					</div>
					<div style="background:#090d16;padding:8px;border-radius:6px;border:1px solid #1e293b;">
						<div style="color:#94a3b8;font-size:10px;text-transform:uppercase;">Iframes Blocked</div>
						<div style="font-size:18px;font-weight:700;color:<?php echo $summary['iframes_blocked'] > 0 ? '#38bdf8' : '#34d399'; ?>;">
							<?php echo esc_html( (string) $summary['iframes_blocked'] ); ?>
						</div>
					</div>
				</div>

				<div style="margin-bottom:12px;background:#090d16;padding:8px 10px;border-radius:6px;border:1px solid #1e293b;font-size:11px;">
					<div style="color:#94a3b8;margin-bottom:2px;"><strong>Cache / Delayer:</strong> <?php echo esc_html( $cache_plugins ); ?></div>
					<div style="color:#94a3b8;"><strong>Peak PHP Memory:</strong> <?php echo esc_html( (string) $summary['peak_memory_mb'] ); ?> MB</div>
				</div>

				<!-- Isolation Switches -->
				<div style="margin-bottom:14px;">
					<div style="color:#cbd5e1;font-weight:600;font-size:11px;margin-bottom:6px;text-transform:uppercase;">Surgical Isolation Toggles:</div>
					<div style="display:flex;flex-wrap:wrap;gap:4px;">
						<a href="<?php echo esc_url( add_query_arg( 'tdcc_disable_scripts', '1', $current_url ) ); ?>" style="display:inline-block;padding:4px 8px;border-radius:4px;background:<?php echo $summary['isolation_flags']['disable_scripts'] ? '#dc2626' : '#1e293b'; ?>;color:#fff;text-decoration:none;font-size:11px;border:1px solid #334155;">
							<?php echo $summary['isolation_flags']['disable_scripts'] ? '✓ Scripts Disabled' : 'Disable Scripts'; ?>
						</a>
						<a href="<?php echo esc_url( add_query_arg( 'tdcc_disable_iframes', '1', $current_url ) ); ?>" style="display:inline-block;padding:4px 8px;border-radius:4px;background:<?php echo $summary['isolation_flags']['disable_iframes'] ? '#dc2626' : '#1e293b'; ?>;color:#fff;text-decoration:none;font-size:11px;border:1px solid #334155;">
							<?php echo $summary['isolation_flags']['disable_iframes'] ? '✓ Iframes Disabled' : 'Disable Iframes'; ?>
						</a>
						<a href="<?php echo esc_url( add_query_arg( 'tdcc_disable_modal', '1', $current_url ) ); ?>" style="display:inline-block;padding:4px 8px;border-radius:4px;background:<?php echo $summary['isolation_flags']['disable_modal'] ? '#dc2626' : '#1e293b'; ?>;color:#fff;text-decoration:none;font-size:11px;border:1px solid #334155;">
							<?php echo $summary['isolation_flags']['disable_modal'] ? '✓ Modal Disabled' : 'Disable Modal'; ?>
						</a>
						<a href="<?php echo esc_url( add_query_arg( 'tdcc_disable_gcm', '1', $current_url ) ); ?>" style="display:inline-block;padding:4px 8px;border-radius:4px;background:<?php echo $summary['isolation_flags']['disable_gcm'] ? '#dc2626' : '#1e293b'; ?>;color:#fff;text-decoration:none;font-size:11px;border:1px solid #334155;">
							<?php echo $summary['isolation_flags']['disable_gcm'] ? '✓ GCM Disabled' : 'Disable GCM'; ?>
						</a>
						<a href="<?php echo esc_url( add_query_arg( 'tdcc_safe', '1', $current_url ) ); ?>" style="display:inline-block;padding:4px 8px;border-radius:4px;background:#7f1d1d;color:#fff;text-decoration:none;font-size:11px;border:1px solid #ef4444;">
							Bypass Plugin
						</a>
						<a href="<?php echo esc_url( $url_without_params . '?tdcc_debug=1' ); ?>" style="display:inline-block;padding:4px 8px;border-radius:4px;background:#0369a1;color:#fff;text-decoration:none;font-size:11px;border:1px solid #0ea5e9;">
							Reset URL
						</a>
					</div>
				</div>

				<!-- Intercepted scripts detail -->
				<div style="color:#cbd5e1;font-weight:600;font-size:11px;margin-bottom:6px;text-transform:uppercase;">Evaluated Scripts:</div>
				<div style="background:#090d16;padding:8px;border-radius:6px;border:1px solid #1e293b;max-height:160px;overflow-y:auto;font-size:11px;">
					<?php if ( empty( $summary['script_events'] ) ) : ?>
						<div style="color:#64748b;">No scripts intercepted or evaluated on this page.</div>
					<?php else : ?>
						<?php foreach ( $summary['script_events'] as $ev ) : ?>
							<div style="padding:4px 0;border-bottom:1px solid #1e293b;display:flex;justify-content:space-between;align-items:center;">
								<span style="color:#f8fafc;font-weight:500;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:240px;" title="<?php echo esc_attr( $ev['handle'] ); ?>">
									<?php echo esc_html( $ev['handle'] ); ?>
								</span>
								<span style="font-size:10px;padding:2px 6px;border-radius:4px;background:<?php echo 'BLOCKED' === $ev['action'] ? '#854d0e' : '#1e3a8a'; ?>;color:#fff;">
									<?php echo esc_html( $ev['action'] ); ?> (<?php echo esc_html( $ev['category'] ?? 'immune' ); ?>)
								</span>
							</div>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>

				<div style="margin-top:10px;font-size:10px;color:#64748b;display:flex;justify-content:space-between;">
					<span>Open browser console (F12) for full trace</span>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=tuedion-cookie-diagnostics' ) ); ?>" style="color:#38bdf8;text-decoration:none;">Admin Diagnostics &rarr;</a>
				</div>
			</div>
		</div>
		<?php
		$telemetry_js = sprintf(
			'(function() {
                var summary = %s;
                console.group("🛡️ [Tuedion Cookie Pro Telemetry]");
                console.log("⚡ Execution Time:", summary.elapsed_ms + " ms");
                console.log("💾 Peak PHP Memory:", summary.peak_memory_mb + " MB");
                console.log("🚀 Cache Plugins:", summary.cache_plugins);
                console.log("🚫 Scripts Blocked:", summary.scripts_blocked, "of", summary.scripts_total);
                console.table(summary.script_events);
                if (summary.iframe_events && summary.iframe_events.length > 0) {
                    console.log("🖼️ Iframes Blocked:", summary.iframes_blocked);
                    console.table(summary.iframe_events);
                }
                console.groupEnd();

                window.addEventListener("load", function() {
                    var nav = performance.getEntriesByType("navigation")[0];
                    if (nav) {
                        console.log("⏱️ [Browser Navigation Timings]", {
                            "TTFB (Response Start)": Math.round(nav.responseStart) + "ms",
                            "DOM Interactive": Math.round(nav.domInteractive) + "ms",
                            "DOM Complete": Math.round(nav.domComplete) + "ms",
                            "Load Event End": Math.round(nav.loadEventEnd) + "ms"
                        });
                    }
                });

                window.addEventListener("error", function(err) {
                    var hudBody = document.getElementById("tdcc-debug-body");
                    if (hudBody) {
                        var errDiv = document.createElement("div");
                        errDiv.style.cssText = "background:#7f1d1d;color:#fecaca;padding:8px;border-radius:6px;margin-top:8px;font-size:11px;word-break:break-word;";
                        errDiv.textContent = "❌ Uncaught JS Error: " + (err.message || "Unknown Error") + " (" + (err.filename || "") + ":" + (err.lineno || "") + ")";
                        hudBody.prepend(errDiv);
                    }
                });
            })();',
			(string) wp_json_encode( $summary )
		);

		wp_print_inline_script_tag(
			$telemetry_js,
			array(
				'id'                      => 'tuedion-cookie-profiler-telemetry',
				'data-cfasync'            => 'false',
				'data-pagespeed-no-defer' => '',
				'data-rocketignore'       => 'true',
			)
		);
	}
}
