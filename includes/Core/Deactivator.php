<?php

declare(strict_types=1);

namespace Tuedion\CookieConsent\Core;

if (!defined('ABSPATH')) {
    exit;
}

final class Deactivator
{
    /**
     * Plugin deactivation handler.
     * Supports single-site and multisite network-wide deactivation.
     *
     * @param bool $network_wide
     */
    public static function deactivate(bool $network_wide = false): void
    {
        if (is_multisite() && $network_wide) {
            // 'number' => 0 removes the default limit of 100 sites.
            $blogIds = get_sites(['fields' => 'ids', 'number' => 0]);
            foreach ($blogIds as $bId) {
                switch_to_blog((int) $bId);
                self::deactivateSingleSite();
                restore_current_blog();
            }
        } else {
            self::deactivateSingleSite();
        }
    }

    private static function deactivateSingleSite(): void
    {
        // Unschedule daily retention cleanup cron and automated scanner cron
        wp_clear_scheduled_hook(\Tuedion\CookieConsent\Logs\LogCleaner::CRON_HOOK);
        wp_clear_scheduled_hook(\Tuedion\CookieConsent\Diagnostics\CookieScanner::CRON_HOOK);

        // Flush volatile caches and temporary transients
        \Tuedion\CookieConsent\Settings\Compiler::clearCache();
        delete_transient('tuedion_cookie_system_report');
        delete_transient('tdcc_scanner_results');

        // User data and options are intentionally preserved
    }
}
