<?php
/**
 * Amazon Creators API request logic with batching support
 * Native implementation using WordPress HTTP API
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Get or refresh OAuth2 access token.
 * Tokens are cached in transients for their lifetime.
 *
 * @param string $credential_id     OAuth2 credential ID.
 * @param string $credential_secret OAuth2 credential secret.
 * @param string $version           API version (2.1=NA, 2.2=EU, 2.3=FE).
 * @return string|WP_Error Access token or WP_Error on failure.
 */
function zw_get_access_token( $credential_id, $credential_secret, $version ) {
    // Create a unique cache key based on credentials (includes secret so cache invalidates if secret changes)
    $cache_key = 'zw_oauth_' . md5( $credential_id . $credential_secret . $version );

    // Check for cached token
    $cached = get_transient( $cache_key );
    if ( $cached !== false ) {
        return $cached;
    }

    $token_endpoint = zw_get_token_endpoint( $version );
    $max_retries    = 3;
    $last_error     = null;

    $is_lwa = zw_is_lwa_version( $version );

    for ( $attempt = 1; $attempt <= $max_retries; $attempt++ ) {
        // Request new token - auth flow differs between v2.x (Cognito) and v3.x (LWA)
        if ( $is_lwa ) {
            // v3.x: JSON body with credentials inline, no Basic auth header
            $response = wp_remote_post( $token_endpoint, [
                'headers' => [
                    'Content-Type' => 'application/json',
                ],
                'body'    => wp_json_encode( [
                    'grant_type'    => 'client_credentials',
                    'client_id'     => $credential_id,
                    'client_secret' => $credential_secret,
                    'scope'         => 'creatorsapi::default',
                ] ),
                'timeout' => 15,
            ] );
        } else {
            // v2.x: Form-encoded body with Basic auth header
            $response = wp_remote_post( $token_endpoint, [
                'headers' => [
                    'Content-Type'  => 'application/x-www-form-urlencoded',
                    'Authorization' => 'Basic ' . base64_encode( $credential_id . ':' . $credential_secret ),
                ],
                'body'    => [
                    'grant_type' => 'client_credentials',
                    'scope'      => 'creatorsapi/default',
                ],
                'timeout' => 15,
            ] );
        }

        if ( is_wp_error( $response ) ) {
            $last_error = $response;
            zw_log( "OAuth token request failed (attempt {$attempt}/{$max_retries}): " . $response->get_error_message(), 'ERROR' );

            // Retry on network errors
            if ( $attempt < $max_retries ) {
                sleep( $attempt ); // Exponential-ish backoff: 1s, 2s
                continue;
            }

            return $last_error;
        }

        $http_code = wp_remote_retrieve_response_code( $response );
        $body      = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( $http_code !== 200 || empty( $body['access_token'] ) ) {
            $error_msg = $body['error_description'] ?? $body['error'] ?? 'Unknown authentication error';

            // Don't retry on auth errors (bad credentials) - they won't succeed
            if ( $http_code === 401 || $http_code === 403 ) {
                zw_log( 'OAuth token error (HTTP ' . $http_code . '): ' . $error_msg, 'ERROR' );
                return new WP_Error( 'oauth_error', $error_msg );
            }

            // Retry on server errors (5xx) or rate limiting
            if ( $attempt < $max_retries && ( $http_code >= 500 || $http_code === 429 ) ) {
                zw_log( "OAuth token error (attempt {$attempt}/{$max_retries}, HTTP {$http_code}): {$error_msg}", 'ERROR' );
                sleep( $attempt );
                continue;
            }

            zw_log( 'OAuth token error (HTTP ' . $http_code . '): ' . $error_msg, 'ERROR' );
            return new WP_Error( 'oauth_error', $error_msg );
        }

        // Success!
        $access_token = $body['access_token'];
        $expires_in   = isset( $body['expires_in'] ) ? (int) $body['expires_in'] : 3600;

        // Cache token (with 60 second buffer before expiry)
        $cache_duration = max( $expires_in - 60, 60 );
        set_transient( $cache_key, $access_token, $cache_duration );

        return $access_token;
    }

    // Should not reach here, but just in case
    return $last_error ?? new WP_Error( 'oauth_error', 'Token request failed after retries' );
}

/**
 * Fetch Amazon images for multiple ASINs in a single batch request.
 * Amazon Creators API allows up to 10 items per GetItems request.
 *
 * @param array  $asins       Array of ASINs to fetch (max 10).
 * @param string $marketplace Marketplace identifier.
 * @param bool   $is_retry    Whether this is a retry attempt.
 * @return array Associative array with results:
 *               - 'images' => [ asin => url, ... ]
 *               - 'errors' => [ asin => error_type, ... ]
 *               - 'rate_limited' => bool
 */
function zw_fetch_amazon_images_batch( $asins, $marketplace, $is_retry = false ) {
    $result = [
        'images'       => [],
        'errors'       => [],
        'rate_limited' => false,
    ];

    // Limit to 10 ASINs per Amazon's API limit
    $asins = array_slice( array_unique( $asins ), 0, 10 );

    // Validate ASIN format (10 alphanumeric characters)
    $valid_asins = [];
    foreach ( $asins as $asin ) {
        $asin = strtoupper( trim( $asin ) );
        if ( preg_match( '/^[A-Z0-9]{10}$/', $asin ) ) {
            $valid_asins[] = $asin;
        } else {
            $result['errors'][ $asin ] = 'invalid_asin';
        }
    }
    $asins = $valid_asins;

    if ( empty( $asins ) ) {
        return $result;
    }

    $marketplace_config = zw_get_marketplace_config( $marketplace );
    if ( ! $marketplace_config ) {
        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'invalid_marketplace';
        }
        return $result;
    }

    $credential_id     = zw_get_config( 'credential_id', '' );
    $credential_secret = zw_get_config( 'credential_secret', '' );
    $partner_tag       = zw_get_config( 'partner_tag', '' );

    // Version determines the OAuth2 endpoint region
    // Explicit config overrides marketplace-derived version (enables v3.x credentials)
    $version = zw_get_config( 'version', '' );
    if ( empty( $version ) ) {
        $version = $marketplace_config['version'];
    }

    // Bail if credentials are missing
    if ( empty( $credential_id ) || empty( $credential_secret ) || empty( $partner_tag ) ) {
        zw_log( 'Missing API credentials. Please configure in Settings > ZW Amazon Images.', 'ERROR' );
        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'missing_credentials';
        }
        return $result;
    }

    // Get OAuth2 access token
    $access_token = zw_get_access_token( $credential_id, $credential_secret, $version );
    if ( is_wp_error( $access_token ) ) {
        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'auth_error';
        }
        return $result;
    }

    // Log the batch request
    zw_log_batch_request( $asins, $marketplace );

    // Format marketplace for API (e.g., "amazon.com" -> "www.amazon.com")
    $marketplace_header = 'www.' . $marketplace;

    // Build the request payload
    $payload = wp_json_encode( [
        'itemIds'     => array_values( $asins ),
        'itemIdType'  => 'ASIN',
        'marketplace' => $marketplace_header,
        'partnerTag'  => $partner_tag,
        'resources'   => [ 'images.primary.large' ],
    ] );

    // Make the API request
    // v2.x: "Bearer <token>, Version <version>" | v3.x: "Bearer <token>"
    $auth_header = zw_is_lwa_version( $version )
        ? 'Bearer ' . $access_token
        : 'Bearer ' . $access_token . ', Version ' . $version;

    $response = wp_remote_post( 'https://creatorsapi.amazon/catalog/v1/getItems', [
        'headers' => [
            'Content-Type'  => 'application/json',
            'Authorization' => $auth_header,
            'x-marketplace' => $marketplace_header,
        ],
        'body'    => $payload,
        'timeout' => 15,
    ] );

    if ( is_wp_error( $response ) ) {
        zw_log( 'HTTP Error: ' . $response->get_error_message(), 'ERROR' );

        // Retry once after 1 second
        if ( ! $is_retry ) {
            sleep( 1 );
            return zw_fetch_amazon_images_batch( $asins, $marketplace, true );
        }

        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'http_error';
        }
        return $result;
    }

    $http_code = wp_remote_retrieve_response_code( $response );
    $raw_body  = wp_remote_retrieve_body( $response );
    $body      = json_decode( $raw_body, true );

    // Check for rate limiting (HTTP 429)
    if ( $http_code === 429 ) {
        $result['rate_limited'] = true;
        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'rate_limited';
        }
        zw_log( 'Rate limited (HTTP 429)', 'ERROR' );
        zw_log_batch_response( $result['images'], $result['errors'], $result['rate_limited'] );
        return $result;
    }

    // Log details for non-200 responses
    if ( $http_code !== 200 ) {
        zw_log( 'API Error (HTTP ' . $http_code . '): ' . substr( $raw_body, 0, 500 ), 'ERROR' );
    }

    // Track which ASINs we've processed
    $processed_asins = [];

    // Process successful items (note: camelCase response format)
    if ( isset( $body['itemsResult']['items'] ) && is_array( $body['itemsResult']['items'] ) ) {
        foreach ( $body['itemsResult']['items'] as $item ) {
            $asin = $item['asin'] ?? null;
            if ( ! $asin ) {
                continue;
            }

            $processed_asins[] = $asin;

            if ( isset( $item['images']['primary']['large']['url'] ) ) {
                $result['images'][ $asin ] = $item['images']['primary']['large']['url'];
            } else {
                // Item exists but no large image
                $result['errors'][ $asin ] = 'no_image';
            }
        }
    }

    // Process errors for specific items
    if ( isset( $body['errors'] ) && is_array( $body['errors'] ) ) {
        foreach ( $body['errors'] as $error ) {
            $error_code    = $error['code'] ?? 'Unknown';
            $error_message = $error['message'] ?? '';

            // Check for rate limiting
            if ( $error_code === 'TooManyRequests' || $error_code === 'ThrottlingException' ) {
                $result['rate_limited'] = true;
                foreach ( $asins as $asin ) {
                    if ( ! isset( $result['images'][ $asin ] ) ) {
                        $result['errors'][ $asin ] = 'rate_limited';
                    }
                }
                zw_log( 'Rate limited (TooManyRequests)', 'ERROR' );
                break;
            }

            // Try to extract ASIN from error message
            if ( preg_match( '/([A-Z0-9]{10})/', $error_message, $matches ) ) {
                $error_asin = $matches[1];
                if ( in_array( $error_asin, $asins, true ) ) {
                    $processed_asins[] = $error_asin;

                    if ( $error_code === 'ItemNotAccessible' || $error_code === 'InvalidParameterValue' ) {
                        $result['errors'][ $error_asin ] = 'item_not_accessible';
                    } else {
                        $result['errors'][ $error_asin ] = 'api_error';
                    }
                }
            }
        }
    }

    // Any ASINs not accounted for get a generic error
    $has_unknown = false;
    foreach ( $asins as $asin ) {
        if ( ! in_array( $asin, $processed_asins, true ) && ! isset( $result['images'][ $asin ] ) && ! isset( $result['errors'][ $asin ] ) ) {
            $result['errors'][ $asin ] = 'unknown';
            $has_unknown = true;
        }
    }

    // Log details for unknown errors
    if ( $has_unknown ) {
        zw_log( 'Unknown error: Some ASINs were not in the response. Raw: ' . substr( $raw_body, 0, 500 ), 'ERROR' );
    }

    // Retry for transient errors (not rate limit, not item_not_accessible)
    if ( ! $is_retry && ! $result['rate_limited'] ) {
        $retry_asins = [];
        foreach ( $result['errors'] as $asin => $error_type ) {
            if ( ! in_array( $error_type, [ 'rate_limited', 'item_not_accessible', 'missing_credentials', 'invalid_marketplace', 'auth_error', 'invalid_asin' ], true ) ) {
                $retry_asins[] = $asin;
            }
        }

        if ( ! empty( $retry_asins ) ) {
            sleep( 1 );
            $retry_result = zw_fetch_amazon_images_batch( $retry_asins, $marketplace, true );

            // Merge retry results
            foreach ( $retry_result['images'] as $asin => $url ) {
                $result['images'][ $asin ] = $url;
                unset( $result['errors'][ $asin ] );
            }
            foreach ( $retry_result['errors'] as $asin => $error_type ) {
                $result['errors'][ $asin ] = $error_type;
            }
            if ( $retry_result['rate_limited'] ) {
                $result['rate_limited'] = true;
            }
        }
    }

    // Log the response
    zw_log_batch_response( $result['images'], $result['errors'], $result['rate_limited'] );

    return $result;
}
