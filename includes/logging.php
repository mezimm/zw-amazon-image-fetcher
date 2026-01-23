<?php
/**
 * Logging system for debugging and monitoring
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get the log file path.
 * Uses a hash of AUTH_KEY to make the filename unguessable.
 *
 * @return string Log file path.
 */
function zw_get_log_file_path() {
    static $path = null;
    if ( $path === null ) {
        $secret = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'zw-default-key';
        $hash   = substr( md5( 'zw-amazon-log-' . $secret ), 0, 12 );
        $path   = WP_CONTENT_DIR . '/zw-amazon-' . $hash . '.log';
    }
    return $path;
}

// Max log size in bytes (1MB)
define( 'ZW_LOG_MAX_SIZE', 1048576 );

/**
 * Write a message to the log file.
 *
 * @param string $message The message to log.
 * @param string $level   Log level (INFO, ERROR, DEBUG).
 */
function zw_log( $message, $level = 'INFO' ) {
    $log_file = zw_get_log_file_path();

    // Check file size and truncate if over 1MB
    if ( file_exists( $log_file ) && filesize( $log_file ) > ZW_LOG_MAX_SIZE ) {
        // Delete the file to start fresh
        @unlink( $log_file );
    }

    $timestamp = gmdate( 'Y-m-d H:i:s' );
    $log_line  = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;

    @file_put_contents( $log_file, $log_line, FILE_APPEND | LOCK_EX );
}

/**
 * Log an API batch request.
 *
 * @param array  $asins       ASINs being requested.
 * @param string $marketplace Marketplace.
 */
function zw_log_batch_request( $asins, $marketplace ) {
    $count = count( $asins );
    $asin_list = implode( ', ', $asins );
    zw_log( "API REQUEST: Fetching {$count} ASIN(s) from {$marketplace}: [{$asin_list}]" );
}

/**
 * Log API batch response.
 *
 * @param array $images Successful image URLs.
 * @param array $errors Errors encountered.
 * @param bool  $rate_limited Whether rate limited.
 */
function zw_log_batch_response( $images, $errors, $rate_limited ) {
    if ( ! empty( $images ) ) {
        foreach ( $images as $asin => $url ) {
            // Truncate URL for readability
            $short_url = strlen( $url ) > 60 ? substr( $url, 0, 60 ) . '...' : $url;
            zw_log( "  SUCCESS: {$asin} => {$short_url}" );
        }
    }

    if ( ! empty( $errors ) ) {
        foreach ( $errors as $asin => $error_type ) {
            zw_log( "  ERROR: {$asin} => {$error_type}", 'ERROR' );
        }
    }

    if ( $rate_limited ) {
        zw_log( "  RATE LIMITED: Request was throttled by Amazon", 'ERROR' );
    }

    $success_count = count( $images );
    $error_count   = count( $errors );
    zw_log( "API RESPONSE: {$success_count} succeeded, {$error_count} failed" );
}

/**
 * Log cache hit.
 *
 * @param string $asin        ASIN.
 * @param string $marketplace Marketplace.
 * @param string $result      Cache result (URL or marker).
 */
function zw_log_cache_hit( $asin, $marketplace, $result ) {
    if ( strpos( $result, 'ZW_FAILED' ) === 0 || $result === 'ZW_INACCESSIBLE' ) {
        zw_log( "CACHE HIT: {$asin} ({$marketplace}) => {$result}" );
    } else {
        zw_log( "CACHE HIT: {$asin} ({$marketplace}) => [cached URL]" );
    }
}

/**
 * Log page processing start.
 *
 * @param int $asin_count Number of ASINs found on page.
 */
function zw_log_page_start( $asin_count ) {
    zw_log( "========================================" );
    zw_log( "PAGE PROCESSING: Found {$asin_count} shortcode(s) to process" );
}

/**
 * Log page processing complete.
 *
 * @param int $cached  Number from cache.
 * @param int $fetched Number fetched from API.
 */
function zw_log_page_complete( $cached, $fetched ) {
    zw_log( "PAGE COMPLETE: {$cached} from cache, {$fetched} from API" );
    zw_log( "========================================" );
}

/**
 * Get log file contents.
 *
 * @return string Log contents or empty string.
 */
function zw_get_log_contents() {
    $log_file = zw_get_log_file_path();

    if ( ! file_exists( $log_file ) ) {
        return 'Log file is empty.';
    }

    return file_get_contents( $log_file );
}

/**
 * Get log file size in human readable format.
 *
 * @return string File size.
 */
function zw_get_log_size() {
    $log_file = zw_get_log_file_path();

    if ( ! file_exists( $log_file ) ) {
        return '0 KB';
    }

    $size = filesize( $log_file );

    if ( $size < 1024 ) {
        return $size . ' B';
    } elseif ( $size < 1048576 ) {
        return round( $size / 1024, 1 ) . ' KB';
    } else {
        return round( $size / 1048576, 2 ) . ' MB';
    }
}

/**
 * Clear the log file.
 */
function zw_clear_log() {
    $log_file = zw_get_log_file_path();

    if ( file_exists( $log_file ) ) {
        @unlink( $log_file );
    }
}
