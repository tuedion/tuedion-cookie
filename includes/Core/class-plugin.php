<?php

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

use Tuedion\CookieConsent\Admin\Menu;
use Tuedion\CookieConsent\Admin\Assets;
use Tuedion\CookieConsent\Consent\Frontend;
use Tuedion\CookieConsent\Consent\Script_Enforcer;
use Tuedion\CookieConsent\Consent\Iframe_Enforcer;
use Tuedion\CookieConsent\Integrations\Cache_Compatibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?self $instance = null;
	private bool $booted           = false;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		Migration_Runner::check_and_migrate();

		// Register integrations and cache compatibility.
		Cache_Compatibility::register();

		// Register consent enforcers (script & iframe blocking).
		Script_Enforcer::register();
		Iframe_Enforcer::register();

		// Register Google Consent Mode v2 early default injector.
		\Tuedion\CookieConsent\Integrations\Google\Consent_Mode_V2::register();

		// Register consent audit logger and retention cleaner.
		\Tuedion\CookieConsent\Logs\Consent_Logger::register();
		\Tuedion\CookieConsent\Logs\Log_Cleaner::register();
		\Tuedion\CookieConsent\Privacy\Privacy_Tools::register();

		// Register ecosystem adapters (WooCommerce, Elementor, Form plugins).
		\Tuedion\CookieConsent\Integrations\Adapters\WooCommerce_Adapter::register();
		\Tuedion\CookieConsent\Integrations\Adapters\Elementor_Adapter::register();
		\Tuedion\CookieConsent\Integrations\Adapters\Forms_Adapter::register();
		\Tuedion\CookieConsent\Integrations\Custom_Recipe_Manager::register();

		// Register diagnostics admin bar debugger and cookie scanner.
		\Tuedion\CookieConsent\Diagnostics\Admin_Bar_Debugger::register();
		\Tuedion\CookieConsent\Diagnostics\Cookie_Scanner::register();

		if ( is_admin() ) {
			Menu::register();
			Assets::register();
			\Tuedion\CookieConsent\Admin\Pages\Categories_Page::register();

			// Early admin actions before output begins.
			add_action( 'admin_init', array( Activator::class, 'handle_activation_redirect' ) );
			add_action( 'admin_init', array( \Tuedion\CookieConsent\Admin\Pages\Wizard_Page::class, 'handle_submission' ) );
		}

		if ( is_multisite() ) {
			add_action( 'wp_initialize_site', array( Activator::class, 'on_new_site_created' ), 10, 1 );
		}

		// Register frontend consent loader.
		Frontend::register();
	}
}
