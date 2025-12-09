<?php
/**
 * Admin bar refresh button
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Add refresh button to admin bar.
 *
 * @param WP_Admin_Bar $admin_bar Admin bar object.
 */
add_action( 'admin_bar_menu', 'zw_add_admin_bar_button', 100 );

function zw_add_admin_bar_button( $admin_bar ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $post_id = zw_get_current_post_id();
    if ( ! $post_id ) {
        return;
    }

    $admin_bar->add_node([
        'id'    => 'zw-refresh-images',
        'title' => '<span class="ab-icon dashicons dashicons-update" style="font-family: dashicons; font-size: 16px; line-height: 1.6; margin-right: 5px;"></span>Refresh Amazon Images',
        'href'  => '#',
        'meta'  => [
            'title' => 'Clear cached Amazon images for this page and re-fetch them',
            'class' => 'zw-refresh-images-btn',
        ],
    ]);
}

/**
 * Get current post ID from front-end or admin edit screen.
 *
 * @return int|null Post ID or null.
 */
function zw_get_current_post_id() {
    if ( is_admin() ) {
        global $pagenow;
        if ( $pagenow === 'post.php' && isset( $_GET['post'] ) ) {
            return intval( $_GET['post'] );
        }
    } else {
        if ( is_singular() ) {
            return get_the_ID();
        }
    }
    return null;
}

/**
 * Output admin bar styles and scripts.
 */
add_action( 'wp_head', 'zw_admin_bar_assets' );
add_action( 'admin_head', 'zw_admin_bar_assets' );

function zw_admin_bar_assets() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $post_id = zw_get_current_post_id();
    if ( ! $post_id ) {
        return;
    }

    ?>
    <style>
        #wp-admin-bar-zw-refresh-images .ab-icon:before {
            content: "\f463";
            top: 2px;
        }
        #wp-admin-bar-zw-refresh-images.zw-loading .ab-icon:before {
            animation: zw-spin 1s linear infinite;
        }
        @keyframes zw-spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }
    </style>
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var btn = document.querySelector('#wp-admin-bar-zw-refresh-images > a');
        if (!btn) return;

        btn.addEventListener('click', function(e) {
            e.preventDefault();

            var node = document.getElementById('wp-admin-bar-zw-refresh-images');
            if (node.classList.contains('zw-loading')) return;

            node.classList.add('zw-loading');

            var xhr = new XMLHttpRequest();
            xhr.open('POST', '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', true);
            xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
            xhr.onreadystatechange = function() {
                if (xhr.readyState === 4) {
                    node.classList.remove('zw-loading');
                    if (xhr.status === 200) {
                        try {
                            var response = JSON.parse(xhr.responseText);
                            alert(response.success ? response.data : 'Error: ' + response.data);
                            if (response.success) {
                                location.reload();
                            }
                        } catch(e) {
                            alert('Error parsing response');
                        }
                    } else {
                        alert('Request failed');
                    }
                }
            };
            xhr.send('action=zw_refresh_page_images&nonce=<?php echo wp_create_nonce( 'zw_refresh_page_images' ); ?>&post_id=<?php echo intval( $post_id ); ?>');
        });
    });
    </script>
    <?php
}

/**
 * AJAX handler: Refresh page images.
 */
add_action( 'wp_ajax_zw_refresh_page_images', 'zw_refresh_page_images_ajax' );

function zw_refresh_page_images_ajax() {
    check_ajax_referer( 'zw_refresh_page_images', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }

    $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
    if ( ! $post_id ) {
        wp_send_json_error( 'Invalid post ID' );
    }

    $post = get_post( $post_id );
    if ( ! $post ) {
        wp_send_json_error( 'Post not found' );
    }

    // Find all [zw] shortcodes in the post content
    $content = $post->post_content;
    $pattern = '/\[zw\s+([^\]]*)\]/i';

    if ( ! preg_match_all( $pattern, $content, $matches ) ) {
        wp_send_json_error( 'No [zw] shortcodes found in this post' );
    }

    $cleared            = 0;
    $default_marketplace = zw_get_config( 'default_marketplace', 'amazon.com' );

    foreach ( $matches[1] as $attrs_string ) {
        $asin        = '';
        $marketplace = $default_marketplace;

        // Match asin attribute
        if ( preg_match( '/asin\s*=\s*["\']?([A-Z0-9]+)["\']?/i', $attrs_string, $asin_match ) ) {
            $asin = strtoupper( $asin_match[1] );
        }

        // Match marketplace attribute
        if ( preg_match( '/marketplace\s*=\s*["\']?([^"\'\s]+)["\']?/i', $attrs_string, $mp_match ) ) {
            $marketplace = $mp_match[1];
        }

        if ( strlen( $asin ) === 10 ) {
            zw_delete_cached_image( $asin, $marketplace );
            $cleared++;
        }
    }

    if ( $cleared > 0 ) {
        wp_send_json_success( "Cleared cache for {$cleared} image(s). The page will now reload to re-fetch them." );
    } else {
        wp_send_json_error( 'No valid ASINs found to clear' );
    }
}
