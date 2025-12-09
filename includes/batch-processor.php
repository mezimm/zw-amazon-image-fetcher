<?php
/**
 * Deferred rendering and placeholder replacement for batched API calls
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Global storage for pending ASINs during content processing.
 */
global $zw_pending_asins;
$zw_pending_asins = [];

/**
 * Register an ASIN for batch fetching and return a placeholder.
 *
 * @param string $asin        ASIN to fetch.
 * @param string $marketplace Marketplace identifier.
 * @param string $alt         Alt text for the image.
 * @param string $class       CSS class for the image.
 * @param string $loading     Loading attribute (lazy or eager).
 * @return string Placeholder string.
 */
function zw_register_pending_asin( $asin, $marketplace, $alt = '', $class = '', $loading = 'lazy' ) {
    global $zw_pending_asins;

    // Generate a unique ID for this placeholder
    static $placeholder_id = 0;
    $placeholder_id++;
    $unique_id = $placeholder_id;

    $key = $asin . '|' . $marketplace . '|' . $unique_id;
    $zw_pending_asins[ $key ] = [
        'asin'        => $asin,
        'marketplace' => $marketplace,
        'alt'         => $alt,
        'class'       => $class,
        'loading'     => $loading,
        'id'          => $unique_id,
    ];

    // Return a unique placeholder that won't conflict with content
    // Format: <!--ZW_IMG:ID:ASIN:marketplace:base64(alt):class:loading-->
    $encoded_alt = base64_encode( $alt );
    return '<!--ZW_IMG:' . $unique_id . ':' . $asin . ':' . $marketplace . ':' . $encoded_alt . ':' . $class . ':' . $loading . '-->';
}

/**
 * Get placeholder pattern for regex matching.
 *
 * @return string
 */
function zw_get_placeholder_pattern() {
    // Format: <!--ZW_IMG:ID:ASIN:marketplace:base64(alt):class:loading-->
    return '/<!--ZW_IMG:(\d+):([A-Z0-9]{10}):([a-z0-9.]+):([A-Za-z0-9+\/=]*):([a-zA-Z0-9_-]*):([a-z]+)-->/i';
}

/**
 * Process content and replace placeholders with actual image URLs.
 * This is the main deferred rendering function.
 *
 * @param string $content Post content with placeholders.
 * @return string Content with placeholders replaced by image tags.
 */
function zw_process_deferred_images( $content ) {
    global $zw_pending_asins;

    // Quick check - if no placeholders, return early
    if ( strpos( $content, '<!--ZW_IMG:' ) === false ) {
        return $content;
    }

    // Extract all placeholders from content
    $pattern = zw_get_placeholder_pattern();
    if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
        return $content;
    }

    // Log page processing start
    zw_log_page_start( count( $matches ) );

    // Group ASINs by marketplace for efficient batching
    $by_marketplace = [];
    $placeholder_map = []; // Maps placeholder => [id, asin, marketplace, alt, class, loading]

    foreach ( $matches as $match ) {
        $placeholder = $match[0];
        $id          = $match[1];
        $asin        = strtoupper( $match[2] );
        $marketplace = $match[3];
        $alt         = base64_decode( $match[4] );
        $class       = $match[5];
        $loading     = $match[6];

        $placeholder_map[ $placeholder ] = [
            'id'          => $id,
            'asin'        => $asin,
            'marketplace' => $marketplace,
            'alt'         => $alt,
            'class'       => $class,
            'loading'     => $loading,
        ];

        if ( ! isset( $by_marketplace[ $marketplace ] ) ) {
            $by_marketplace[ $marketplace ] = [];
        }
        $by_marketplace[ $marketplace ][ $asin ] = true;
    }

    // Resolve each ASIN - check cache first, then batch fetch what's missing
    $resolved = []; // asin|marketplace => url or empty string
    $cache_hits = 0;
    $api_fetches = 0;

    foreach ( $by_marketplace as $marketplace => $asins_map ) {
        $asins_to_fetch = [];

        // Check cache for each ASIN
        foreach ( array_keys( $asins_map ) as $asin ) {
            $key    = $asin . '|' . $marketplace;
            $cached = zw_get_cached_image( $asin, $marketplace );

            if ( $cached === 'ZW_INACCESSIBLE' ) {
                // Item not accessible - return empty (CSS will hide it)
                $resolved[ $key ] = '';
                zw_log_cache_hit( $asin, $marketplace, $cached );
                $cache_hits++;
            } elseif ( $cached === 'ZW_FAILED' ) {
                // Temporary failure in cache - try backup cache
                $backup = zw_get_backup_cached_image( $asin, $marketplace );
                if ( $backup ) {
                    $resolved[ $key ] = $backup;
                    zw_log_cache_hit( $asin, $marketplace, 'ZW_FAILED (using backup)' );
                    $cache_hits++;
                } else {
                    // No backup, need to fetch (but might be rate limited)
                    $asins_to_fetch[] = $asin;
                }
            } elseif ( $cached ) {
                // Valid cached URL
                $resolved[ $key ] = $cached;
                zw_log_cache_hit( $asin, $marketplace, $cached );
                $cache_hits++;
            } else {
                // Not in cache - need to fetch
                $asins_to_fetch[] = $asin;
            }
        }

        // Batch fetch missing ASINs (up to 10 per request)
        if ( ! empty( $asins_to_fetch ) ) {
            $asins_to_fetch = array_unique( $asins_to_fetch );

            // Process in batches of 10
            $batches = array_chunk( $asins_to_fetch, 10 );

            foreach ( $batches as $batch ) {
                $result = zw_fetch_amazon_images_batch( $batch, $marketplace );
                $api_fetches += count( $batch );

                // Handle successful fetches
                foreach ( $result['images'] as $asin => $url ) {
                    $key = $asin . '|' . $marketplace;
                    $resolved[ $key ] = $url;
                    zw_set_cached_image( $asin, $marketplace, $url );
                }

                // Handle errors
                foreach ( $result['errors'] as $asin => $error_type ) {
                    $key = $asin . '|' . $marketplace;

                    if ( $error_type === 'item_not_accessible' ) {
                        // Permanent failure
                        $resolved[ $key ] = '';
                        zw_set_cached_failure( $asin, $marketplace, $error_type );
                    } elseif ( $error_type === 'rate_limited' ) {
                        // Rate limited - try backup cache, queue for later
                        $backup = zw_get_backup_cached_image( $asin, $marketplace );
                        $resolved[ $key ] = $backup ? $backup : '';

                        // Add to retry queue
                        zw_queue_add( [ $asin ], $marketplace );

                        // Mark that we had failures
                        zw_mark_fetch_failure();
                    } else {
                        // Other error - try backup, cache failure, queue
                        $backup = zw_get_backup_cached_image( $asin, $marketplace );
                        $resolved[ $key ] = $backup ? $backup : '';

                        zw_set_cached_failure( $asin, $marketplace, $error_type );
                        zw_queue_add( [ $asin ], $marketplace );
                        zw_mark_fetch_failure();
                    }
                }

                // If rate limited, mark failure and stop making more API calls
                if ( $result['rate_limited'] ) {
                    zw_mark_fetch_failure();

                    // Queue remaining unfetched ASINs
                    foreach ( $asins_to_fetch as $remaining_asin ) {
                        $remaining_key = $remaining_asin . '|' . $marketplace;
                        if ( ! isset( $resolved[ $remaining_key ] ) ) {
                            $backup = zw_get_backup_cached_image( $remaining_asin, $marketplace );
                            $resolved[ $remaining_key ] = $backup ? $backup : '';
                            zw_queue_add( [ $remaining_asin ], $marketplace );
                        }
                    }
                    break; // Stop processing batches for this marketplace
                }
            }
        }
    }

    // Replace all placeholders with full <img> tags
    foreach ( $placeholder_map as $placeholder => $info ) {
        $key = $info['asin'] . '|' . $info['marketplace'];
        $url = isset( $resolved[ $key ] ) ? $resolved[ $key ] : '';

        if ( empty( $url ) ) {
            // No image available - output empty img tag so CSS can hide parent elements
            $content = str_replace( $placeholder, '<img src="" alt="">', $content );
            continue;
        }

        // Build the <img> tag
        $img_attrs = [
            'src'     => esc_url( $url ),
            'alt'     => esc_attr( $info['alt'] ),
            'loading' => esc_attr( $info['loading'] ),
        ];

        // Add class if specified
        if ( ! empty( $info['class'] ) ) {
            $img_attrs['class'] = esc_attr( $info['class'] );
        }

        // Build attribute string
        $attr_string = '';
        foreach ( $img_attrs as $attr_name => $attr_value ) {
            $attr_string .= ' ' . $attr_name . '="' . $attr_value . '"';
        }

        $img_tag = '<img' . $attr_string . '>';

        $content = str_replace( $placeholder, $img_tag, $content );
    }

    // Log page completion
    zw_log_page_complete( $cache_hits, $api_fetches );

    // Clear pending ASINs
    $zw_pending_asins = [];

    return $content;
}

/**
 * Hook into the_content to process deferred images.
 * Use high priority (99) to run after shortcodes have been processed.
 */
add_filter( 'the_content', 'zw_process_deferred_images', 99 );

/**
 * Also process in widget text and other common content filters.
 */
add_filter( 'widget_text', 'zw_process_deferred_images', 99 );
add_filter( 'widget_text_content', 'zw_process_deferred_images', 99 );
