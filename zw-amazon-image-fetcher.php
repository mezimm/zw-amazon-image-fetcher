<?php
/**
 * Plugin Name: ZW Amazon Image Fetcher
 * Plugin URI: https://example.com/zw-amazon-image-fetcher
 * Description: Shortcode to fetch Amazon product images via PA-API 5.0 with batched requests, intelligent caching, and automatic retry queue.
 * Version: 3.1.0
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
define( 'ZW_PLUGIN_VERSION', '3.1.0' );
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
 * Plugin activation hook.
 */
function zw_plugin_activate() {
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
