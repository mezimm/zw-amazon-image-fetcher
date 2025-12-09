<?php
/**
 * Shortcode handler
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the [zw] shortcode.
 */
add_shortcode( 'zw', 'zw_amazon_shortcode' );

/**
 * Handle the [zw] shortcode.
 * Returns a placeholder that will be replaced by the batch processor.
 *
 * @param array $atts Shortcode attributes.
 * @return string Placeholder or empty string.
 */
function zw_amazon_shortcode( $atts ) {
    $default_marketplace = zw_get_config( 'default_marketplace', 'amazon.com' );

    $a = shortcode_atts( [
        'asin'        => '',
        'marketplace' => $default_marketplace,
        'alt'         => '',
        'class'       => '',
        'loading'     => 'lazy',
    ], $atts );

    // Sanitize ASIN: alphanumeric, exactly 10 characters
    $asin = strtoupper( preg_replace( '/[^A-Z0-9]/i', '', $a['asin'] ) );
    if ( strlen( $asin ) !== 10 ) {
        return '';
    }

    // Validate marketplace
    $marketplace = sanitize_text_field( $a['marketplace'] );
    $config      = zw_get_marketplace_config( $marketplace );
    if ( ! $config ) {
        error_log( 'ZW Amazon Plugin: Invalid marketplace "' . $marketplace . '"' );
        return '';
    }

    // Sanitize optional attributes
    $alt     = sanitize_text_field( $a['alt'] );
    $class   = sanitize_html_class( $a['class'] );
    $loading = in_array( $a['loading'], [ 'lazy', 'eager' ], true ) ? $a['loading'] : 'lazy';

    // Register this ASIN for batch processing and return placeholder
    return zw_register_pending_asin( $asin, $marketplace, $alt, $class, $loading );
}

/**
 * Output CSS to hide elements with failed/empty images.
 */
add_action( 'wp_head', 'zw_output_hide_failed_images_css' );

function zw_output_hide_failed_images_css() {
    ?>
    <style id="zw-amazon-hide-failed">
    /* Hide table rows where image failed to load (only in btie-style-short tables) */
    table.btie-style-short tr:has(td.toc-img img[src=""]),
    table.btie-style-short tr:has(td.toc-img img:not([src])) {
        display: none !important;
    }

    /* Hide list items where image failed to load (only in btie-style-reviews lists) */
    ol.btie-style-reviews li:has(.btie-style-box img[src=""]),
    ol.btie-style-reviews li:has(.btie-style-box img:not([src])) {
        display: none !important;
    }
    </style>
    <?php
}
