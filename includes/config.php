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
        'access_key'          => 'ZW_AWS_ACCESS_KEY',
        'secret_key'          => 'ZW_AWS_SECRET_KEY',
        'partner_tag'         => 'ZW_AWS_PARTNER_TAG',
        'default_marketplace' => 'ZW_AWS_DEFAULT_MARKETPLACE',
    ];

    // Check wp-config.php constant first
    if ( isset( $constant_map[ $key ] ) && defined( $constant_map[ $key ] ) ) {
        $value = constant( $constant_map[ $key ] );
        if ( $value !== 'YOUR_ACCESS_KEY' && $value !== 'YOUR_SECRET_KEY' && $value !== 'YOUR_TAG' ) {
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
        'access_key'          => 'ZW_AWS_ACCESS_KEY',
        'secret_key'          => 'ZW_AWS_SECRET_KEY',
        'partner_tag'         => 'ZW_AWS_PARTNER_TAG',
        'default_marketplace' => 'ZW_AWS_DEFAULT_MARKETPLACE',
    ];

    if ( isset( $constant_map[ $key ] ) && defined( $constant_map[ $key ] ) ) {
        $value = constant( $constant_map[ $key ] );
        return $value !== 'YOUR_ACCESS_KEY' && $value !== 'YOUR_SECRET_KEY' && $value !== 'YOUR_TAG';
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
    return [
        'amazon.com'    => [ 'host' => 'webservices.amazon.com',    'region' => 'us-east-1',  'label' => 'Amazon.com (US)' ],
        'amazon.ca'     => [ 'host' => 'webservices.amazon.ca',     'region' => 'us-east-1',  'label' => 'Amazon.ca (Canada)' ],
        'amazon.com.br' => [ 'host' => 'webservices.amazon.com.br', 'region' => 'us-east-1',  'label' => 'Amazon.com.br (Brazil)' ],
        'amazon.com.mx' => [ 'host' => 'webservices.amazon.com.mx', 'region' => 'us-east-1',  'label' => 'Amazon.com.mx (Mexico)' ],
        'amazon.co.uk'  => [ 'host' => 'webservices.amazon.co.uk',  'region' => 'eu-west-1',  'label' => 'Amazon.co.uk (UK)' ],
        'amazon.de'     => [ 'host' => 'webservices.amazon.de',     'region' => 'eu-west-1',  'label' => 'Amazon.de (Germany)' ],
        'amazon.es'     => [ 'host' => 'webservices.amazon.es',     'region' => 'eu-west-1',  'label' => 'Amazon.es (Spain)' ],
        'amazon.fr'     => [ 'host' => 'webservices.amazon.fr',     'region' => 'eu-west-1',  'label' => 'Amazon.fr (France)' ],
        'amazon.in'     => [ 'host' => 'webservices.amazon.in',     'region' => 'eu-west-1',  'label' => 'Amazon.in (India)' ],
        'amazon.it'     => [ 'host' => 'webservices.amazon.it',     'region' => 'eu-west-1',  'label' => 'Amazon.it (Italy)' ],
        'amazon.nl'     => [ 'host' => 'webservices.amazon.nl',     'region' => 'eu-west-1',  'label' => 'Amazon.nl (Netherlands)' ],
        'amazon.pl'     => [ 'host' => 'webservices.amazon.pl',     'region' => 'eu-west-1',  'label' => 'Amazon.pl (Poland)' ],
        'amazon.sa'     => [ 'host' => 'webservices.amazon.sa',     'region' => 'eu-west-1',  'label' => 'Amazon.sa (Saudi Arabia)' ],
        'amazon.se'     => [ 'host' => 'webservices.amazon.se',     'region' => 'eu-west-1',  'label' => 'Amazon.se (Sweden)' ],
        'amazon.com.au' => [ 'host' => 'webservices.amazon.com.au', 'region' => 'us-west-2',  'label' => 'Amazon.com.au (Australia)' ],
        'amazon.co.jp'  => [ 'host' => 'webservices.amazon.co.jp',  'region' => 'us-west-2',  'label' => 'Amazon.co.jp (Japan)' ],
        'amazon.sg'     => [ 'host' => 'webservices.amazon.sg',     'region' => 'us-west-2',  'label' => 'Amazon.sg (Singapore)' ],
    ];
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
