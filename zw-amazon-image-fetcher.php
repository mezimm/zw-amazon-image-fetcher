<?php
/**
 * Plugin Name: ZW Amazon Image Fetcher
 * Plugin URI: https://example.com/zw-amazon-image-fetcher
 * Description: Shortcode to fetch Amazon product images via PA-API 5.0 with batched requests, intelligent caching, and automatic retry queue.
 * Version: 3.2.0
 * Author: Your Name
 * Author URI: https://example.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: zw-amazon-image-fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Plugin constants
define( 'ZW_PLUGIN_VERSION', '3.2.0' );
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
        // Create/update database table
        zw_create_queue_table();

        // Update stored version
        update_option( 'zw_plugin_version', ZW_PLUGIN_VERSION );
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
