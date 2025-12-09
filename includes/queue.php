<?php
/**
 * Retry queue and cron processing for rate-limited requests
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Option name for storing the queue
define( 'ZW_QUEUE_OPTION', 'zw_amazon_retry_queue' );

// Cron hook name
define( 'ZW_QUEUE_CRON_HOOK', 'zw_process_retry_queue' );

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
 * Add items to the retry queue.
 *
 * @param array  $asins       Array of ASINs to queue.
 * @param string $marketplace Marketplace identifier.
 */
function zw_queue_add( $asins, $marketplace ) {
    if ( empty( $asins ) ) {
        return;
    }

    $queue = get_option( ZW_QUEUE_OPTION, [] );

    foreach ( $asins as $asin ) {
        $key = $asin . '|' . $marketplace;

        // Don't add duplicates, but update timestamp if already exists
        $queue[ $key ] = [
            'asin'        => $asin,
            'marketplace' => $marketplace,
            'added'       => time(),
            'attempts'    => isset( $queue[ $key ] ) ? $queue[ $key ]['attempts'] : 0,
        ];
    }

    update_option( ZW_QUEUE_OPTION, $queue, false ); // Don't autoload

    // Ensure cron is scheduled
    if ( ! wp_next_scheduled( ZW_QUEUE_CRON_HOOK ) ) {
        wp_schedule_event( time(), 'zw_every_five_minutes', ZW_QUEUE_CRON_HOOK );
    }
}

/**
 * Remove items from the retry queue.
 *
 * @param array  $asins       Array of ASINs to remove.
 * @param string $marketplace Marketplace identifier.
 */
function zw_queue_remove( $asins, $marketplace ) {
    if ( empty( $asins ) ) {
        return;
    }

    $queue = get_option( ZW_QUEUE_OPTION, [] );

    foreach ( $asins as $asin ) {
        $key = $asin . '|' . $marketplace;
        unset( $queue[ $key ] );
    }

    update_option( ZW_QUEUE_OPTION, $queue, false );
}

/**
 * Get the current queue.
 *
 * @return array
 */
function zw_queue_get() {
    return get_option( ZW_QUEUE_OPTION, [] );
}

/**
 * Get queue count.
 *
 * @return int
 */
function zw_queue_count() {
    return count( zw_queue_get() );
}

/**
 * Clear the entire queue.
 */
function zw_queue_clear() {
    delete_option( ZW_QUEUE_OPTION );
}

/**
 * Process the retry queue.
 * Called by cron every 5 minutes.
 * Processes items in batches with pacing to avoid rate limits.
 */
function zw_process_retry_queue() {
    $queue = zw_queue_get();

    if ( empty( $queue ) ) {
        return;
    }

    // Group by marketplace for efficient batching
    $by_marketplace = [];
    foreach ( $queue as $key => $item ) {
        $marketplace = $item['marketplace'];
        if ( ! isset( $by_marketplace[ $marketplace ] ) ) {
            $by_marketplace[ $marketplace ] = [];
        }
        $by_marketplace[ $marketplace ][ $key ] = $item;
    }

    $processed_count = 0;
    $max_per_run     = 20; // Max ASINs to process per cron run (2 batch calls)

    foreach ( $by_marketplace as $marketplace => $items ) {
        if ( $processed_count >= $max_per_run ) {
            break;
        }

        // Sort by oldest first
        uasort( $items, function( $a, $b ) {
            return $a['added'] - $b['added'];
        });

        // Take up to 10 for this marketplace (one batch)
        $batch_items = array_slice( $items, 0, min( 10, $max_per_run - $processed_count ), true );
        $asins       = array_column( $batch_items, 'asin' );

        if ( empty( $asins ) ) {
            continue;
        }

        // Make the API call
        $result = zw_fetch_amazon_images_batch( $asins, $marketplace );

        // Process successful fetches
        foreach ( $result['images'] as $asin => $url ) {
            zw_set_cached_image( $asin, $marketplace, $url );
            zw_queue_remove( [ $asin ], $marketplace );
            $processed_count++;
        }

        // Handle errors
        foreach ( $result['errors'] as $asin => $error_type ) {
            $key = $asin . '|' . $marketplace;

            if ( $error_type === 'item_not_accessible' ) {
                // Permanent failure - remove from queue and cache as inaccessible
                zw_set_cached_failure( $asin, $marketplace, $error_type );
                zw_queue_remove( [ $asin ], $marketplace );
                $processed_count++;
            } elseif ( $error_type === 'rate_limited' ) {
                // Rate limited - stop processing this run
                error_log( 'ZW Amazon Plugin: Queue processing hit rate limit, stopping.' );
                return;
            } else {
                // Other errors - increment attempt count
                if ( isset( $queue[ $key ] ) ) {
                    $queue[ $key ]['attempts']++;

                    // After 5 attempts, give up
                    if ( $queue[ $key ]['attempts'] >= 5 ) {
                        zw_set_cached_failure( $asin, $marketplace, $error_type );
                        unset( $queue[ $key ] );
                    }
                }
                $processed_count++;
            }
        }

        // Small delay between marketplace batches
        if ( $processed_count < $max_per_run ) {
            sleep( 1 );
        }
    }

    // Update queue with any remaining items
    update_option( ZW_QUEUE_OPTION, $queue, false );

    // Log progress
    $remaining = zw_queue_count();
    if ( $remaining > 0 ) {
        error_log( "ZW Amazon Plugin: Processed {$processed_count} queue items, {$remaining} remaining." );
    }
}
add_action( ZW_QUEUE_CRON_HOOK, 'zw_process_retry_queue' );

/**
 * Get queue status for admin display.
 *
 * @return array
 */
function zw_queue_status() {
    $queue = zw_queue_get();

    if ( empty( $queue ) ) {
        return [
            'count'       => 0,
            'oldest'      => null,
            'next_run'    => wp_next_scheduled( ZW_QUEUE_CRON_HOOK ),
            'by_marketplace' => [],
        ];
    }

    $oldest = PHP_INT_MAX;
    $by_marketplace = [];

    foreach ( $queue as $item ) {
        if ( $item['added'] < $oldest ) {
            $oldest = $item['added'];
        }

        $mp = $item['marketplace'];
        if ( ! isset( $by_marketplace[ $mp ] ) ) {
            $by_marketplace[ $mp ] = 0;
        }
        $by_marketplace[ $mp ]++;
    }

    return [
        'count'          => count( $queue ),
        'oldest'         => $oldest,
        'next_run'       => wp_next_scheduled( ZW_QUEUE_CRON_HOOK ),
        'by_marketplace' => $by_marketplace,
    ];
}
