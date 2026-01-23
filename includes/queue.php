<?php
/**
 * Retry queue using database table for scalability
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Cron hook name
define( 'ZW_QUEUE_CRON_HOOK', 'zw_process_retry_queue' );

/**
 * Get the queue table name.
 *
 * @return string
 */
function zw_get_queue_table_name() {
    global $wpdb;
    return $wpdb->prefix . 'zw_retry_queue';
}

/**
 * Create the queue database table.
 * Called on plugin activation.
 */
function zw_create_queue_table() {
    global $wpdb;

    $table_name      = zw_get_queue_table_name();
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE {$table_name} (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        asin VARCHAR(10) NOT NULL,
        marketplace VARCHAR(20) NOT NULL,
        attempts TINYINT UNSIGNED DEFAULT 0,
        created_at INT UNSIGNED NOT NULL,
        retry_after INT UNSIGNED NOT NULL,
        UNIQUE KEY asin_marketplace (asin, marketplace),
        KEY retry_ready (retry_after)
    ) {$charset_collate};";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta( $sql );
}

/**
 * Register the cron event on plugin activation.
 */
function zw_queue_activate() {
    if ( ! wp_next_scheduled( ZW_QUEUE_CRON_HOOK ) ) {
        wp_schedule_event( time(), 'zw_every_five_minutes', ZW_QUEUE_CRON_HOOK );
    }
}

/**
 * Unregister the cron event on plugin deactivation.
 */
function zw_queue_deactivate() {
    wp_clear_scheduled_hook( ZW_QUEUE_CRON_HOOK );
}

/**
 * Add custom cron interval (every 5 minutes).
 *
 * @param array $schedules Existing schedules.
 * @return array
 */
function zw_add_cron_interval( $schedules ) {
    $schedules['zw_every_five_minutes'] = [
        'interval' => 5 * MINUTE_IN_SECONDS,
        'display'  => __( 'Every 5 Minutes', 'zw-amazon-image-fetcher' ),
    ];
    return $schedules;
}
add_filter( 'cron_schedules', 'zw_add_cron_interval' );

/**
 * Calculate backoff delay based on attempt count.
 *
 * @param int $attempts Number of previous attempts.
 * @return int Delay in seconds.
 */
function zw_get_backoff_delay( $attempts ) {
    // Exponential backoff: 5min, 15min, 45min, 2hr, 6hr
    $delays = [
        0 => 5 * MINUTE_IN_SECONDS,
        1 => 15 * MINUTE_IN_SECONDS,
        2 => 45 * MINUTE_IN_SECONDS,
        3 => 2 * HOUR_IN_SECONDS,
        4 => 6 * HOUR_IN_SECONDS,
    ];

    return isset( $delays[ $attempts ] ) ? $delays[ $attempts ] : 6 * HOUR_IN_SECONDS;
}

/**
 * Add items to the retry queue.
 *
 * @param array  $asins       Array of ASINs to queue.
 * @param string $marketplace Marketplace identifier.
 */
function zw_queue_add( $asins, $marketplace ) {
    if ( empty( $asins ) || ! zw_get_marketplace_config( $marketplace ) ) {
        return;
    }

    global $wpdb;
    $table = zw_get_queue_table_name();
    $now   = time();
    $retry_after = $now + zw_get_backoff_delay( 0 );

    foreach ( $asins as $asin ) {
        // Use INSERT IGNORE to skip duplicates (unique key on asin+marketplace)
        $wpdb->query( $wpdb->prepare(
            "INSERT IGNORE INTO {$table} (asin, marketplace, attempts, created_at, retry_after)
             VALUES (%s, %s, 0, %d, %d)",
            $asin,
            $marketplace,
            $now,
            $retry_after
        ) );
    }

    // Ensure cron is scheduled
    if ( ! wp_next_scheduled( ZW_QUEUE_CRON_HOOK ) ) {
        wp_schedule_event( time(), 'zw_every_five_minutes', ZW_QUEUE_CRON_HOOK );
    }
}

/**
 * Remove an item from the retry queue.
 *
 * @param string $asin        ASIN to remove.
 * @param string $marketplace Marketplace identifier.
 */
function zw_queue_remove( $asin, $marketplace ) {
    global $wpdb;
    $table = zw_get_queue_table_name();

    $wpdb->delete( $table, [
        'asin'        => $asin,
        'marketplace' => $marketplace,
    ] );
}

/**
 * Get queue count.
 *
 * @return int
 */
function zw_queue_count() {
    global $wpdb;
    $table = zw_get_queue_table_name();

    return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
}

/**
 * Clear the entire queue.
 */
function zw_queue_clear() {
    global $wpdb;
    $table = zw_get_queue_table_name();

    // Use DELETE instead of TRUNCATE for better error handling
    $wpdb->query( "DELETE FROM {$table}" );
}

/**
 * Process the retry queue.
 * Called by cron every 5 minutes.
 */
function zw_process_retry_queue() {
    global $wpdb;
    $table = zw_get_queue_table_name();
    $now   = time();

    // Get items ready for retry
    $items = $wpdb->get_results( $wpdb->prepare(
        "SELECT * FROM {$table}
         WHERE retry_after <= %d
         ORDER BY created_at ASC
         LIMIT 20",
        $now
    ) );

    if ( empty( $items ) ) {
        return;
    }

    zw_log( '======================================== QUEUE PROCESSING ========================================' );
    zw_log( 'QUEUE: Starting processing, ' . count( $items ) . ' item(s) ready for retry' );

    // Group by marketplace for efficient batching
    $by_marketplace = [];
    foreach ( $items as $item ) {
        if ( ! isset( $by_marketplace[ $item->marketplace ] ) ) {
            $by_marketplace[ $item->marketplace ] = [];
        }
        $by_marketplace[ $item->marketplace ][] = $item;
    }

    $success_count = 0;
    $error_count   = 0;

    foreach ( $by_marketplace as $marketplace => $marketplace_items ) {
        // Process in batches of 10
        $batches = array_chunk( $marketplace_items, 10 );

        foreach ( $batches as $batch ) {
            $asins = array_map( function( $item ) {
                return $item->asin;
            }, $batch );

            // Create lookup by ASIN for easy access to item data
            $item_lookup = [];
            foreach ( $batch as $item ) {
                $item_lookup[ $item->asin ] = $item;
            }

            zw_log( 'QUEUE: Processing batch of ' . count( $asins ) . ' ASIN(s) for ' . $marketplace );

            // Make the API call
            $result = zw_fetch_amazon_images_batch( $asins, $marketplace );

            // Process successful fetches
            foreach ( $result['images'] as $asin => $url ) {
                zw_set_cached_image( $asin, $marketplace, $url );
                zw_queue_remove( $asin, $marketplace );
                $success_count++;
                zw_log( "QUEUE: SUCCESS - {$asin} cached and removed from queue" );
            }

            // Handle errors
            foreach ( $result['errors'] as $asin => $error_type ) {
                $item = isset( $item_lookup[ $asin ] ) ? $item_lookup[ $asin ] : null;

                if ( $error_type === 'item_not_accessible' ) {
                    // Permanent failure
                    zw_set_cached_failure( $asin, $marketplace, $error_type );
                    zw_queue_remove( $asin, $marketplace );
                    $error_count++;
                    zw_log( "QUEUE: PERMANENT FAILURE - {$asin} marked inaccessible, removed from queue" );

                } elseif ( $error_type === 'rate_limited' ) {
                    // Rate limited - stop processing
                    zw_log( 'QUEUE: Rate limited, stopping processing', 'ERROR' );
                    return;

                } else {
                    // Other errors - increment attempts
                    if ( $item ) {
                        $new_attempts = $item->attempts + 1;

                        if ( $new_attempts >= 5 ) {
                            // Give up after 5 attempts
                            zw_set_cached_failure( $asin, $marketplace, $error_type );
                            zw_queue_remove( $asin, $marketplace );
                            zw_log( "QUEUE: GAVE UP - {$asin} failed after 5 attempts, removed from queue", 'ERROR' );
                        } else {
                            // Schedule next retry with backoff
                            $next_retry = $now + zw_get_backoff_delay( $new_attempts );
                            $wpdb->update(
                                $table,
                                [
                                    'attempts'    => $new_attempts,
                                    'retry_after' => $next_retry,
                                ],
                                [ 'id' => $item->id ]
                            );
                            $delay_min = zw_get_backoff_delay( $new_attempts ) / 60;
                            zw_log( "QUEUE: RETRY SCHEDULED - {$asin} attempt #{$new_attempts}, next retry in {$delay_min} minutes" );
                        }
                    }
                    $error_count++;
                }
            }

            // Small delay between batches
            sleep( 1 );
        }
    }

    // Log summary
    $remaining = zw_queue_count();
    zw_log( "QUEUE: Completed - {$success_count} succeeded, {$error_count} errors, {$remaining} remaining in queue" );
}
add_action( ZW_QUEUE_CRON_HOOK, 'zw_process_retry_queue' );

/**
 * Get queue status for admin display.
 *
 * @return array
 */
function zw_queue_status() {
    global $wpdb;
    $table = zw_get_queue_table_name();

    $count = zw_queue_count();

    if ( $count === 0 ) {
        return [
            'count'          => 0,
            'oldest'         => null,
            'next_run'       => wp_next_scheduled( ZW_QUEUE_CRON_HOOK ),
            'by_marketplace' => [],
        ];
    }

    $oldest = $wpdb->get_var( "SELECT MIN(created_at) FROM {$table}" );

    $marketplace_counts = $wpdb->get_results(
        "SELECT marketplace, COUNT(*) as count FROM {$table} GROUP BY marketplace",
        OBJECT_K
    );

    $by_marketplace = [];
    foreach ( $marketplace_counts as $mp => $row ) {
        $by_marketplace[ $mp ] = (int) $row->count;
    }

    return [
        'count'          => $count,
        'oldest'         => $oldest ? (int) $oldest : null,
        'next_run'       => wp_next_scheduled( ZW_QUEUE_CRON_HOOK ),
        'by_marketplace' => $by_marketplace,
    ];
}
