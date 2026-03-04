<?php
/**
 * Plugin Name: ZW Amazon Image Fetcher
 * Plugin URI: https://www.rankingtactics.com/zimmwriter/
 * Description: Shortcode to fetch Amazon product images via the Creators API with batched requests, intelligent caching, and automatic retry queue.
 * Version: 4.1.0
 * Author: Matt Zimmerman
 * Author URI: https://www.rankingtactics.com/zimmwriter/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: zw-amazon-image-fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'ZW_PLUGIN_VERSION', '4.1.0' );
define( 'ZW_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ZW_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ZW_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// Load includes (order matters - dependencies first)
require_once ZW_PLUGIN_DIR . 'includes/config.php';
require_once ZW_PLUGIN_DIR . 'includes/logging.php';
require_once ZW_PLUGIN_DIR . 'includes/cache.php';
require_once ZW_PLUGIN_DIR . 'includes/api.php';
require_once ZW_PLUGIN_DIR . 'includes/queue.php';
require_once ZW_PLUGIN_DIR . 'includes/batch-processor.php';
require_once ZW_PLUGIN_DIR . 'includes/shortcode.php';
require_once ZW_PLUGIN_DIR . 'includes/admin.php';
require_once ZW_PLUGIN_DIR . 'includes/admin-bar.php';

/**
 * Check if database needs updating on plugin load.
 * This handles upgrades where activation hook doesn't run.
 */
add_action( 'plugins_loaded', 'zw_maybe_upgrade_database' );

function zw_maybe_upgrade_database() {
    $installed_version = get_option( 'zw_plugin_version', '0' );

    if ( version_compare( $installed_version, ZW_PLUGIN_VERSION, '<' ) ) {
        // Run version-specific migrations
        zw_run_migrations( $installed_version );

        // Create/update database table
        zw_create_queue_table();

        // Update stored version
        update_option( 'zw_plugin_version', ZW_PLUGIN_VERSION );
    }
}

/**
 * Run migrations for specific version upgrades.
 *
 * @param string $from_version Previous version.
 */
function zw_run_migrations( $from_version ) {
    // Migration to v4.0.0: Creators API replaces PA-API 5.0
    if ( version_compare( $from_version, '4.0.0', '<' ) ) {
        zw_log( 'MIGRATION: Upgrading to Creators API v4.0.0' );

        // Clear all caches since response format changed (PascalCase -> camelCase)
        zw_clear_all_cache();

        // Clear the retry queue (old API format items)
        zw_queue_clear();

        // Clear any OAuth tokens (fresh start)
        zw_clear_oauth_tokens();
    }
}

/**
 * Plugin activation hook.
 */
function zw_plugin_activate() {
    // Create database table for retry queue
    zw_create_queue_table();

    // Schedule the queue processing cron
    zw_queue_activate();
}
register_activation_hook( __FILE__, 'zw_plugin_activate' );

/**
 * Plugin deactivation hook.
 */
function zw_plugin_deactivate() {
    // Unschedule the queue processing cron
    zw_queue_deactivate();
}
register_deactivation_hook( __FILE__, 'zw_plugin_deactivate' );
