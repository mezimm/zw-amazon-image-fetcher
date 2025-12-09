<?php
/**
 * Cache management and no-cache headers
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Global flag to track if we had failures during this request.
 */
global $zw_had_fetch_failures;
$zw_had_fetch_failures = false;

/**
 * Mark that this request had fetch failures (rate limit or other).
 * Called by the batch processor when images fail to load.
 */
function zw_mark_fetch_failure() {
    global $zw_had_fetch_failures;
    $zw_had_fetch_failures = true;
}

/**
 * Check if this request had fetch failures.
 *
 * @return bool
 */
function zw_had_fetch_failures() {
    global $zw_had_fetch_failures;
    return $zw_had_fetch_failures;
}

/**
 * Send headers to prevent page caching.
 * Called after content is rendered if there were failures.
 * Compatible with all major caching solutions.
 */
function zw_send_no_cache_headers() {
    if ( headers_sent() ) {
        return;
    }

    // Standard HTTP headers - respected by all caching systems
    header( 'Cache-Control: no-cache, no-store, must-revalidate' );
    header( 'Pragma: no-cache' );
    header( 'Expires: 0' );

    // LiteSpeed specific
    header( 'X-LiteSpeed-Cache-Control: no-cache' );

    // Cloudflare
    header( 'CDN-Cache-Control: no-cache' );

    // Varnish / Fastly
    header( 'Surrogate-Control: no-store' );
}

/**
 * Prevent page caching via WordPress constant.
 * This is checked by WP Super Cache, W3TC, WP Rocket, LiteSpeed plugin, etc.
 */
function zw_set_donotcachepage() {
    if ( ! defined( 'DONOTCACHEPAGE' ) ) {
        define( 'DONOTCACHEPAGE', true );
    }
}

/**
 * Handle cache prevention after content is processed.
 * Hooked to template_redirect at low priority to run after content filters.
 */
function zw_maybe_prevent_cache() {
    if ( ! zw_had_fetch_failures() ) {
        return;
    }

    zw_send_no_cache_headers();
    zw_set_donotcachepage();
}
add_action( 'template_redirect', 'zw_maybe_prevent_cache', 999 );

/**
 * Also hook into shutdown to catch any late failures.
 * Headers may already be sent, but DONOTCACHEPAGE can still help some plugins.
 */
function zw_maybe_prevent_cache_late() {
    if ( ! zw_had_fetch_failures() ) {
        return;
    }

    zw_set_donotcachepage();
}
add_action( 'wp_footer', 'zw_maybe_prevent_cache_late', 999 );

/**
 * Get image URL from cache.
 *
 * @param string $asin        ASIN to look up.
 * @param string $marketplace Marketplace identifier.
 * @return string|false URL if cached and valid, false otherwise.
 */
function zw_get_cached_image( $asin, $marketplace ) {
    $cache_key = zw_get_cache_key( $asin, $marketplace );
    $cached    = get_transient( $cache_key );

    if ( false === $cached ) {
        return false;
    }

    // Check for failure markers
    if ( $cached === 'ZW_FAILED' || $cached === 'ZW_INACCESSIBLE' ) {
        return $cached; // Return the marker so caller knows the state
    }

    return $cached;
}

/**
 * Get image URL from 30-day backup cache.
 *
 * @param string $asin        ASIN to look up.
 * @param string $marketplace Marketplace identifier.
 * @return string|false URL if cached and valid, false otherwise.
 */
function zw_get_backup_cached_image( $asin, $marketplace ) {
    if ( ! zw_is_30d_cache_enabled() ) {
        return false;
    }

    $cache_key = zw_get_backup_cache_key( $asin, $marketplace );
    $cached    = get_transient( $cache_key );

    if ( false === $cached || $cached === 'ZW_FAILED' || $cached === 'ZW_INACCESSIBLE' ) {
        return false;
    }

    return $cached;
}

/**
 * Set image URL in cache.
 *
 * @param string $asin        ASIN.
 * @param string $marketplace Marketplace identifier.
 * @param string $url         Image URL.
 */
function zw_set_cached_image( $asin, $marketplace, $url ) {
    $cache_key = zw_get_cache_key( $asin, $marketplace );
    set_transient( $cache_key, $url, 24 * HOUR_IN_SECONDS );

    // Also update backup cache if enabled
    if ( zw_is_30d_cache_enabled() ) {
        $backup_key = zw_get_backup_cache_key( $asin, $marketplace );
        set_transient( $backup_key, $url, 30 * DAY_IN_SECONDS );
    }
}

/**
 * Set a failure marker in cache.
 *
 * @param string $asin        ASIN.
 * @param string $marketplace Marketplace identifier.
 * @param string $error_type  Type of error (item_not_accessible, rate_limited, etc).
 */
function zw_set_cached_failure( $asin, $marketplace, $error_type ) {
    $cache_key = zw_get_cache_key( $asin, $marketplace );

    if ( $error_type === 'item_not_accessible' ) {
        // Item won't become accessible - cache for 30 days
        set_transient( $cache_key, 'ZW_INACCESSIBLE', 30 * DAY_IN_SECONDS );
    } else {
        // Temporary failure - cache for 1 hour (but queue will process sooner)
        set_transient( $cache_key, 'ZW_FAILED', 1 * HOUR_IN_SECONDS );
    }
}

/**
 * Delete cached image.
 *
 * @param string $asin        ASIN.
 * @param string $marketplace Marketplace identifier.
 */
function zw_delete_cached_image( $asin, $marketplace ) {
    delete_transient( zw_get_cache_key( $asin, $marketplace ) );
    delete_transient( zw_get_backup_cache_key( $asin, $marketplace ) );
}

/**
 * Generate cache key for 24-hour cache.
 *
 * @param string $asin        ASIN.
 * @param string $marketplace Marketplace identifier.
 * @return string
 */
function zw_get_cache_key( $asin, $marketplace ) {
    return 'zw_amz_' . $asin . '_' . md5( $marketplace );
}

/**
 * Generate cache key for 30-day backup cache.
 *
 * @param string $asin        ASIN.
 * @param string $marketplace Marketplace identifier.
 * @return string
 */
function zw_get_backup_cache_key( $asin, $marketplace ) {
    return 'zw_amz_30d_' . $asin . '_' . md5( $marketplace );
}

/**
 * Clear all plugin caches.
 *
 * @return int Number of items cleared.
 */
function zw_clear_all_cache() {
    global $wpdb;

    $deleted = $wpdb->query(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_zw_amz_%' OR option_name LIKE '_transient_timeout_zw_amz_%'"
    );

    return intval( $deleted / 2 ); // Each transient has 2 rows
}
