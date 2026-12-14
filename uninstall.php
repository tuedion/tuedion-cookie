<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Data is deleted only on sites where "Delete all data on uninstall"
 * (advanced.clean_on_uninstall) is on. The default is off, because the
 * consent log table can be the site owner's record of given consent.
 *
 * WordPress does not load the main plugin file before this file runs, so
 * every name below is a literal and must match the constants in includes/.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Remove every option, transient, cron event, table and upload folder of one site.
 */
function tdcc_uninstall_single_site(): void
{
    $settings = get_option('tuedion_cookie_settings', []);
    if (!is_array($settings) || empty($settings['advanced']['clean_on_uninstall'])) {
        return;
    }

    // Options (Settings\Schema, Core\MigrationRunner, I18n\TranslationManager, Diagnostics\CookieScanner, Scanner\*).
    $options = [
        'tuedion_cookie_settings',
        'tuedion_cookie_schema_version',
        'tuedion_cookie_activated_at',
        'tuedion_cookie_custom_translations',
        'tdcc_scanner_results',
        'tdcc_known_cookies',
        'tdcc_scan_history',
        'tdcc_scanner_manual_overrides',
        'tdcc_scanner_unknown_resources',
        'tdcc_site_changes_detected',
    ];
    foreach ($options as $option) {
        delete_option($option);
    }

    // Transients without the tdcc_ prefix. delete_transient() also clears a persistent object cache.
    delete_transient('tuedion_cookie_runtime_config');
    delete_transient('tuedion_cookie_system_report');
    delete_transient('tuedion_cookie_activation_redirect');
    delete_transient('tdcc_scanner_results');

    // Scheduled events (Logs\LogCleaner::CRON_HOOK, Diagnostics\CookieScanner::CRON_HOOK).
    wp_clear_scheduled_hook('tuedion_cookie_daily_log_cleanup');
    wp_clear_scheduled_hook('tdcc_scheduled_cookie_scan');

    global $wpdb;
    if (isset($wpdb) && $wpdb instanceof \wpdb) {
        // All tdcc_* transients: versioned runtime config, cookie database index, consent log rate limits.
        // Their keys include versions and hashes, so they cannot be listed one by one.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time cleanup on uninstall; no cache to read from.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->esc_like('_transient_tdcc_') . '%',
                $wpdb->esc_like('_transient_timeout_tdcc_') . '%'
            )
        );

        // Consent logs table (Logs\ConsentLogTable).
        $tableName = esc_sql($wpdb->prefix . 'tuedion_consent_logs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name escaped and cannot be parameterized in SQL.
        $wpdb->query("DROP TABLE IF EXISTS {$tableName}");
    }

    tdcc_uninstall_delete_storage_dir();
}

/**
 * Delete the downloaded cookie definitions folder (uploads/tuedion-cookie) of the current site.
 * Each multisite site has its own uploads base directory, so this runs once per site.
 */
function tdcc_uninstall_delete_storage_dir(): void
{
    $uploadDir  = wp_upload_dir(null, false);
    $storageDir = trailingslashit($uploadDir['basedir']) . 'tuedion-cookie';
    if (!is_dir($storageDir)) {
        return;
    }

    global $wp_filesystem;
    if (!function_exists('WP_Filesystem')) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    if (WP_Filesystem() && $wp_filesystem instanceof \WP_Filesystem_Base) {
        $wp_filesystem->delete($storageDir, true);
    }
}

/**
 * Main uninstall routine. On multisite each site follows its own setting.
 */
function tdcc_uninstall_plugin(): void
{
    if (!is_multisite()) {
        tdcc_uninstall_single_site();
        return;
    }

    // 'number' => 0 removes the default limit of 100 sites.
    $blogIds = get_sites(['fields' => 'ids', 'number' => 0]);
    foreach ($blogIds as $blogId) {
        switch_to_blog((int) $blogId);
        tdcc_uninstall_single_site();
        restore_current_blog();
    }
}

tdcc_uninstall_plugin();
