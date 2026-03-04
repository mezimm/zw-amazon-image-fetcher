<?php
/**
 * Configuration helpers and marketplace map
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get a configuration value.
 * Priority: wp-config.php constant > database option > default
 *
 * @param string $key     Configuration key.
 * @param mixed  $default Default value.
 * @return mixed
 */
function zw_get_config( $key, $default = '' ) {
    $constant_map = [
        'credential_id'       => 'ZW_CREATORS_CREDENTIAL_ID',
        'credential_secret'   => 'ZW_CREATORS_CREDENTIAL_SECRET',
        'partner_tag'         => 'ZW_AWS_PARTNER_TAG',
        'default_marketplace' => 'ZW_AWS_DEFAULT_MARKETPLACE',
        'version'             => 'ZW_CREATORS_VERSION',
    ];

    // Check wp-config.php constant first
    if ( isset( $constant_map[ $key ] ) && defined( $constant_map[ $key ] ) ) {
        $value = constant( $constant_map[ $key ] );
        if ( $value !== 'YOUR_CREDENTIAL_ID' && $value !== 'YOUR_CREDENTIAL_SECRET' && $value !== 'YOUR_TAG' && $value !== 'YOUR_VERSION' ) {
            return $value;
        }
    }

    // Fall back to database option
    $options = get_option( 'zw_amazon_settings', [] );
    return isset( $options[ $key ] ) && ! empty( $options[ $key ] ) ? $options[ $key ] : $default;
}

/**
 * Check if a config value is set via wp-config.php
 *
 * @param string $key Configuration key.
 * @return bool
 */
function zw_is_config_from_constant( $key ) {
    $constant_map = [
        'credential_id'       => 'ZW_CREATORS_CREDENTIAL_ID',
        'credential_secret'   => 'ZW_CREATORS_CREDENTIAL_SECRET',
        'partner_tag'         => 'ZW_AWS_PARTNER_TAG',
        'default_marketplace' => 'ZW_AWS_DEFAULT_MARKETPLACE',
        'version'             => 'ZW_CREATORS_VERSION',
    ];

    if ( isset( $constant_map[ $key ] ) && defined( $constant_map[ $key ] ) ) {
        $value = constant( $constant_map[ $key ] );
        return $value !== 'YOUR_CREDENTIAL_ID' && $value !== 'YOUR_CREDENTIAL_SECRET' && $value !== 'YOUR_TAG' && $value !== 'YOUR_VERSION';
    }

    return false;
}

/**
 * Get marketplace configuration for a specific marketplace.
 *
 * @param string $marketplace Marketplace identifier (e.g., 'amazon.com').
 * @return array|false Marketplace config or false if not found.
 */
function zw_get_marketplace_config( $marketplace ) {
    $marketplaces = zw_get_all_marketplaces();
    return isset( $marketplaces[ $marketplace ] ) ? $marketplaces[ $marketplace ] : false;
}

/**
 * Get all supported marketplaces.
 *
 * @return array
 */
function zw_get_all_marketplaces() {
    // Version mapping: 2.1 = North America, 2.2 = Europe, 2.3 = Far East
    return [
        // North America (2.1)
        'amazon.com'    => [ 'version' => '2.1', 'label' => 'Amazon.com (US)' ],
        'amazon.ca'     => [ 'version' => '2.1', 'label' => 'Amazon.ca (Canada)' ],
        'amazon.com.br' => [ 'version' => '2.1', 'label' => 'Amazon.com.br (Brazil)' ],
        'amazon.com.mx' => [ 'version' => '2.1', 'label' => 'Amazon.com.mx (Mexico)' ],
        // Europe (2.2)
        'amazon.co.uk'  => [ 'version' => '2.2', 'label' => 'Amazon.co.uk (UK)' ],
        'amazon.de'     => [ 'version' => '2.2', 'label' => 'Amazon.de (Germany)' ],
        'amazon.es'     => [ 'version' => '2.2', 'label' => 'Amazon.es (Spain)' ],
        'amazon.fr'     => [ 'version' => '2.2', 'label' => 'Amazon.fr (France)' ],
        'amazon.in'     => [ 'version' => '2.2', 'label' => 'Amazon.in (India)' ],
        'amazon.it'     => [ 'version' => '2.2', 'label' => 'Amazon.it (Italy)' ],
        'amazon.nl'     => [ 'version' => '2.2', 'label' => 'Amazon.nl (Netherlands)' ],
        'amazon.pl'     => [ 'version' => '2.2', 'label' => 'Amazon.pl (Poland)' ],
        'amazon.sa'     => [ 'version' => '2.2', 'label' => 'Amazon.sa (Saudi Arabia)' ],
        'amazon.se'     => [ 'version' => '2.2', 'label' => 'Amazon.se (Sweden)' ],
        // Far East (2.3)
        'amazon.com.au' => [ 'version' => '2.3', 'label' => 'Amazon.com.au (Australia)' ],
        'amazon.co.jp'  => [ 'version' => '2.3', 'label' => 'Amazon.co.jp (Japan)' ],
        'amazon.sg'     => [ 'version' => '2.3', 'label' => 'Amazon.sg (Singapore)' ],
    ];
}

/**
 * Get OAuth2 token endpoint for a given API version.
 *
 * @param string $version API version (2.1, 2.2, 2.3, 3.1, 3.2, or 3.3).
 * @return string Token endpoint URL.
 */
function zw_get_token_endpoint( $version ) {
    $endpoints = [
        '2.1' => 'https://creatorsapi.auth.us-east-1.amazoncognito.com/oauth2/token',
        '2.2' => 'https://creatorsapi.auth.eu-south-2.amazoncognito.com/oauth2/token',
        '2.3' => 'https://creatorsapi.auth.us-west-2.amazoncognito.com/oauth2/token',
        '3.1' => 'https://api.amazon.com/auth/o2/token',
        '3.2' => 'https://api.amazon.co.uk/auth/o2/token',
        '3.3' => 'https://api.amazon.co.jp/auth/o2/token',
    ];
    return $endpoints[ $version ] ?? $endpoints['2.1'];
}

/**
 * Check if a version uses LWA (Login with Amazon) auth flow.
 *
 * @param string $version API version.
 * @return bool True if version is 3.x (LWA), false for 2.x (Cognito).
 */
function zw_is_lwa_version( $version ) {
    return strpos( $version, '3.' ) === 0;
}

/**
 * Get all valid API version identifiers.
 *
 * @return array Valid version strings.
 */
function zw_get_valid_versions() {
    return [ '2.1', '2.2', '2.3', '3.1', '3.2', '3.3' ];
}

/**
 * Check if 30-day backup cache is enabled.
 *
 * @return bool
 */
function zw_is_30d_cache_enabled() {
    $options = get_option( 'zw_amazon_settings', [] );
    return isset( $options['enable_30d_cache'] ) && $options['enable_30d_cache'] === '1';
}

/**
 * Clear all cached OAuth tokens.
 * Called when credentials change.
 */
function zw_clear_oauth_tokens() {
    global $wpdb;
    $wpdb->query(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_zw_oauth_%'"
    );
    $wpdb->query(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_zw_oauth_%'"
    );
}
