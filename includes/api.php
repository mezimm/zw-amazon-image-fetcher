<?php
/**
 * Amazon PA-API 5.0 request logic with batching support
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Fetch Amazon images for multiple ASINs in a single batch request.
 * Amazon PA-API allows up to 10 items per GetItems request.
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

    if ( empty( $asins ) ) {
        return $result;
    }

    $config = zw_get_marketplace_config( $marketplace );
    if ( ! $config ) {
        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'invalid_marketplace';
        }
        return $result;
    }

    $access_key  = zw_get_config( 'access_key', '' );
    $secret_key  = zw_get_config( 'secret_key', '' );
    $partner_tag = zw_get_config( 'partner_tag', '' );

    // Bail if credentials are missing
    if ( empty( $access_key ) || empty( $secret_key ) || empty( $partner_tag ) ) {
        error_log( 'ZW Amazon Plugin: Missing API credentials. Please configure in Settings > ZW Amazon Images.' );
        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'missing_credentials';
        }
        return $result;
    }

    $host   = $config['host'];
    $region = $config['region'];
    $uri    = '/paapi5/getitems';

    $payload = json_encode([
        'ItemIds'     => array_values( $asins ),
        'Resources'   => [ 'Images.Primary.Large' ],
        'PartnerTag'  => $partner_tag,
        'PartnerType' => 'Associates',
        'Marketplace' => 'www.' . $marketplace,
    ]);

    // --- AWS Signature V4 ---
    $service   = 'ProductAdvertisingAPI';
    $timestamp = gmdate( 'Ymd\THis\Z' );
    $date      = gmdate( 'Ymd' );

    $canonical_headers = "content-encoding:amz-1.0\nhost:{$host}\nx-amz-date:{$timestamp}\nx-amz-target:com.amazon.paapi5.v1.ProductAdvertisingAPIv1.GetItems\n";
    $signed_headers    = 'content-encoding;host;x-amz-date;x-amz-target';
    $payload_hash      = hash( 'sha256', $payload );
    $canonical_request = "POST\n{$uri}\n\n{$canonical_headers}\n{$signed_headers}\n{$payload_hash}";

    $algorithm        = 'AWS4-HMAC-SHA256';
    $credential_scope = "{$date}/{$region}/{$service}/aws4_request";
    $string_to_sign   = "{$algorithm}\n{$timestamp}\n{$credential_scope}\n" . hash( 'sha256', $canonical_request );

    $k_secret  = 'AWS4' . $secret_key;
    $k_date    = hash_hmac( 'sha256', $date, $k_secret, true );
    $k_region  = hash_hmac( 'sha256', $region, $k_date, true );
    $k_service = hash_hmac( 'sha256', $service, $k_region, true );
    $k_signing = hash_hmac( 'sha256', 'aws4_request', $k_service, true );
    $signature = hash_hmac( 'sha256', $string_to_sign, $k_signing );

    $authorization_header = "{$algorithm} Credential={$access_key}/{$credential_scope}, SignedHeaders={$signed_headers}, Signature={$signature}";

    // Log the batch request
    zw_log_batch_request( $asins, $marketplace );

    $response = wp_remote_post( "https://{$host}{$uri}", [
        'body'    => $payload,
        'headers' => [
            'content-encoding' => 'amz-1.0',
            'x-amz-date'       => $timestamp,
            'x-amz-target'     => 'com.amazon.paapi5.v1.ProductAdvertisingAPIv1.GetItems',
            'Authorization'    => $authorization_header,
            'Content-Type'     => 'application/json; charset=utf-8',
        ],
        'timeout' => 15,
    ]);

    if ( is_wp_error( $response ) ) {
        error_log( 'ZW Amazon Plugin Error: ' . $response->get_error_message() );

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
    $body      = json_decode( wp_remote_retrieve_body( $response ), true );

    // Check for rate limiting (HTTP 429 or TooManyRequests error)
    if ( $http_code === 429 ) {
        $result['rate_limited'] = true;
        foreach ( $asins as $asin ) {
            $result['errors'][ $asin ] = 'rate_limited';
        }
        error_log( 'ZW Amazon Plugin: Rate limited (HTTP 429)' );
        return $result;
    }

    if ( isset( $body['Errors'] ) ) {
        foreach ( $body['Errors'] as $error ) {
            $error_code = $error['Code'] ?? 'Unknown';

            if ( $error_code === 'TooManyRequests' ) {
                $result['rate_limited'] = true;
                foreach ( $asins as $asin ) {
                    $result['errors'][ $asin ] = 'rate_limited';
                }
                error_log( 'ZW Amazon Plugin: Rate limited (TooManyRequests)' );
                return $result;
            }
        }
    }

    // Track which ASINs we've processed
    $processed_asins = [];

    // Process successful items
    if ( isset( $body['ItemsResult']['Items'] ) && is_array( $body['ItemsResult']['Items'] ) ) {
        foreach ( $body['ItemsResult']['Items'] as $item ) {
            $asin = $item['ASIN'] ?? null;
            if ( ! $asin ) {
                continue;
            }

            $processed_asins[] = $asin;

            if ( isset( $item['Images']['Primary']['Large']['URL'] ) ) {
                $result['images'][ $asin ] = $item['Images']['Primary']['Large']['URL'];
            } else {
                // Item exists but no image
                $result['errors'][ $asin ] = 'no_image';
            }
        }
    }

    // Process errors for specific items
    if ( isset( $body['Errors'] ) && is_array( $body['Errors'] ) ) {
        foreach ( $body['Errors'] as $error ) {
            $error_code = $error['Code'] ?? 'Unknown';

            // Try to extract ASIN from error message or context
            if ( preg_match( '/([A-Z0-9]{10})/', $error['Message'] ?? '', $matches ) ) {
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
    foreach ( $asins as $asin ) {
        if ( ! in_array( $asin, $processed_asins, true ) && ! isset( $result['images'][ $asin ] ) && ! isset( $result['errors'][ $asin ] ) ) {
            $result['errors'][ $asin ] = 'unknown';
        }
    }

    // Retry once for transient errors (not rate limit, not item_not_accessible)
    if ( ! $is_retry ) {
        $retry_asins = [];
        foreach ( $result['errors'] as $asin => $error_type ) {
            if ( ! in_array( $error_type, [ 'rate_limited', 'item_not_accessible', 'missing_credentials', 'invalid_marketplace' ], true ) ) {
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
