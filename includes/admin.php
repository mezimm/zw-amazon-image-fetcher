<?php
/**
 * Admin settings page
 *
 * @package ZW_Amazon_Image_Fetcher
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register admin menu.
 */
add_action( 'admin_menu', 'zw_add_admin_menu' );

function zw_add_admin_menu() {
    add_options_page(
        'ZW Amazon Image Fetcher',
        'ZW Amazon Images',
        'manage_options',
        'zw-amazon-image-fetcher',
        'zw_settings_page'
    );
}

/**
 * Register settings.
 */
add_action( 'admin_init', 'zw_register_settings' );

function zw_register_settings() {
    register_setting( 'zw_amazon_settings_group', 'zw_amazon_settings', 'zw_sanitize_settings' );
}

/**
 * Sanitize settings input.
 *
 * @param array $input Input values.
 * @return array Sanitized values.
 */
function zw_sanitize_settings( $input ) {
    $existing  = get_option( 'zw_amazon_settings', [] );
    $sanitized = is_array( $existing ) ? $existing : [];

    if ( isset( $input['access_key'] ) ) {
        $sanitized['access_key'] = sanitize_text_field( $input['access_key'] );
    }

    if ( isset( $input['secret_key'] ) ) {
        $sanitized['secret_key'] = sanitize_text_field( $input['secret_key'] );
    }

    if ( isset( $input['partner_tag'] ) ) {
        $sanitized['partner_tag'] = sanitize_text_field( $input['partner_tag'] );
    }

    if ( isset( $input['default_marketplace'] ) ) {
        $marketplaces = zw_get_all_marketplaces();
        if ( isset( $marketplaces[ $input['default_marketplace'] ] ) ) {
            $sanitized['default_marketplace'] = $input['default_marketplace'];
        }
    }

    $sanitized['enable_30d_cache'] = isset( $input['enable_30d_cache'] ) ? '1' : '0';

    return $sanitized;
}

/**
 * Render settings page.
 */
function zw_settings_page() {
    $options      = get_option( 'zw_amazon_settings', [] );
    $marketplaces = zw_get_all_marketplaces();

    // Current values
    $access_key          = zw_get_config( 'access_key', '' );
    $secret_key          = zw_get_config( 'secret_key', '' );
    $partner_tag         = zw_get_config( 'partner_tag', '' );
    $default_marketplace = zw_get_config( 'default_marketplace', 'amazon.com' );
    $enable_30d_cache    = isset( $options['enable_30d_cache'] ) && $options['enable_30d_cache'] === '1';

    // Check if values come from wp-config.php
    $access_key_locked          = zw_is_config_from_constant( 'access_key' );
    $secret_key_locked          = zw_is_config_from_constant( 'secret_key' );
    $partner_tag_locked         = zw_is_config_from_constant( 'partner_tag' );
    $default_marketplace_locked = zw_is_config_from_constant( 'default_marketplace' );

    // Queue status
    $queue_status = zw_queue_status();

    ?>
    <div class="wrap">
        <h1>ZW Amazon Image Fetcher</h1>

        <div style="background: #fff3cd; border: 1px solid #ffc107; border-left: 4px solid #ffc107; padding: 12px 16px; margin: 20px 0;">
            <strong>Disclaimer:</strong> This plugin is provided "as is" without warranty of any kind, express or implied.
            Use at your own risk. The author is not responsible for any damages, loss of data, loss of revenue, or any other
            issues that may arise from using this plugin. By using this plugin, you agree to these terms and accept full
            responsibility for ensuring compliance with Amazon's Product Advertising API Terms of Service.
        </div>

        <div style="background: #fff; border: 1px solid #ccd0d4; border-left: 4px solid #0073aa; padding: 12px 16px; margin: 20px 0;">
            <strong>Security Recommendation:</strong> For better security, especially if you manage multiple sites,
            define your API credentials in your <code>wp-config.php</code> file instead of saving them here.
            Database-stored credentials can be exposed if your site is compromised.
            <br><br>
            <strong>Example for wp-config.php:</strong>
            <pre style="background: #f6f7f7; padding: 10px; margin-top: 10px; overflow-x: auto;">define( 'ZW_AWS_ACCESS_KEY', 'AKIAIOSFODNN7EXAMPLE' );
define( 'ZW_AWS_SECRET_KEY', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY' );
define( 'ZW_AWS_PARTNER_TAG', 'yoursite-20' );
define( 'ZW_AWS_DEFAULT_MARKETPLACE', 'amazon.com' );</pre>
        </div>

        <form method="post" action="options.php">
            <?php settings_fields( 'zw_amazon_settings_group' ); ?>

            <table class="form-table">
                <tr>
                    <th scope="row"><label for="zw_access_key">Access Key</label></th>
                    <td>
                        <?php if ( $access_key_locked ) : ?>
                            <input type="text" value="<?php echo esc_attr( substr( $access_key, 0, 8 ) . str_repeat( '*', 12 ) ); ?>" class="regular-text" disabled>
                            <p class="description">Set in wp-config.php</p>
                        <?php else : ?>
                            <input type="text" id="zw_access_key" name="zw_amazon_settings[access_key]"
                                   value="<?php echo esc_attr( $options['access_key'] ?? '' ); ?>" class="regular-text">
                            <p class="description">Your Amazon PA-API Access Key</p>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><label for="zw_secret_key">Secret Key</label></th>
                    <td>
                        <?php if ( $secret_key_locked ) : ?>
                            <input type="text" value="<?php echo esc_attr( str_repeat( '*', 20 ) ); ?>" class="regular-text" disabled>
                            <p class="description">Set in wp-config.php</p>
                        <?php else : ?>
                            <input type="password" id="zw_secret_key" name="zw_amazon_settings[secret_key]"
                                   value="<?php echo esc_attr( $options['secret_key'] ?? '' ); ?>" class="regular-text">
                            <p class="description">Your Amazon PA-API Secret Key</p>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><label for="zw_partner_tag">Affiliate Tag</label></th>
                    <td>
                        <?php if ( $partner_tag_locked ) : ?>
                            <input type="text" value="<?php echo esc_attr( $partner_tag ); ?>" class="regular-text" disabled>
                            <p class="description">Set in wp-config.php</p>
                        <?php else : ?>
                            <input type="text" id="zw_partner_tag" name="zw_amazon_settings[partner_tag]"
                                   value="<?php echo esc_attr( $options['partner_tag'] ?? '' ); ?>" class="regular-text"
                                   placeholder="yoursite-20">
                            <p class="description">Your Amazon Associates tracking ID (e.g., <code>yoursite-20</code>)</p>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row"><label for="zw_default_marketplace">Default Marketplace</label></th>
                    <td>
                        <?php if ( $default_marketplace_locked ) : ?>
                            <input type="text" value="<?php echo esc_attr( $marketplaces[ $default_marketplace ]['label'] ?? $default_marketplace ); ?>" class="regular-text" disabled>
                            <p class="description">Set in wp-config.php</p>
                        <?php else : ?>
                            <select id="zw_default_marketplace" name="zw_amazon_settings[default_marketplace]">
                                <?php foreach ( $marketplaces as $key => $data ) : ?>
                                    <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $options['default_marketplace'] ?? 'amazon.com', $key ); ?>>
                                        <?php echo esc_html( $data['label'] ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">Used when no marketplace is specified in the shortcode</p>
                        <?php endif; ?>
                    </td>
                </tr>

                <tr>
                    <th scope="row">30-Day Backup Cache</th>
                    <td>
                        <label>
                            <input type="checkbox" id="zw_enable_30d_cache" name="zw_amazon_settings[enable_30d_cache]" value="1" <?php checked( $enable_30d_cache ); ?>>
                            Enable 30-day backup cache
                        </label>
                        <p class="description" style="margin-top: 8px;">
                            <strong>TOS Warning:</strong> Amazon's Product Advertising API Terms of Service only permit caching
                            product data for <strong>24 hours</strong>. Enabling this option creates a 30-day backup cache that is
                            used <em>only</em> when the API fails (e.g., temporary outages, throttling). This helps prevent broken
                            images on your site but <strong>may not be compliant with Amazon's TOS</strong>. Enable at your own risk.
                        </p>
                    </td>
                </tr>
            </table>

            <?php submit_button(); ?>
        </form>

        <hr>

        <h2>Usage</h2>
        <p>Use the <code>[zw]</code> shortcode to display Amazon product images:</p>
        <table class="widefat" style="max-width: 700px;">
            <thead>
                <tr>
                    <th>Example</th>
                    <th>Description</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><code>[zw asin="B08N5WRWNW"]</code></td>
                    <td>Basic usage</td>
                </tr>
                <tr>
                    <td><code>[zw asin="B08N5WRWNW" alt="Product Name"]</code></td>
                    <td>With alt text for accessibility</td>
                </tr>
                <tr>
                    <td><code>[zw asin="B08N5WRWNW" alt="Product" class="my-image"]</code></td>
                    <td>With alt text and CSS class</td>
                </tr>
            </tbody>
        </table>

        <p style="margin-top: 20px;">
            <strong>Attributes:</strong>
        </p>
        <ul style="list-style: disc; margin-left: 20px;">
            <li><code>asin</code> - Required. The Amazon product ASIN.</li>
            <li><code>alt</code> - Optional. Alt text for the image (recommended for accessibility).</li>
            <li><code>class</code> - Optional. CSS class to add to the image.</li>
            <li><code>loading</code> - Optional. Set to "eager" to disable lazy loading (default is "lazy").</li>
        </ul>

        <hr>

        <h2>Cache Management</h2>
        <p>This plugin uses transient caching to minimize API calls:</p>
        <ul style="list-style: disc; margin-left: 20px;">
            <li><strong>24-hour cache</strong> - Primary cache per Amazon TOS requirements</li>
            <li><strong>1-hour failure cache</strong> - Prevents hammering the API when errors occur</li>
            <?php if ( $enable_30d_cache ) : ?>
                <li><strong>30-day backup cache</strong> - <span style="color: #b32d2e;">(Enabled)</span> Used as fallback if the API fails</li>
            <?php else : ?>
                <li><strong>30-day backup cache</strong> - <span style="color: #999;">(Disabled)</span></li>
            <?php endif; ?>
        </ul>
        <p>Use the button below to clear all cached image URLs. They will be re-fetched on the next page view.</p>

        <p>
            <button type="button" id="zw_clear_cache_button" class="button button-secondary">Clear All Cache</button>
            <span id="zw_clear_cache_spinner" class="spinner" style="float: none; margin-top: 0;"></span>
            <span id="zw_clear_cache_result" style="margin-left: 10px; color: #46b450;"></span>
        </p>

        <hr>

        <h2>Retry Queue</h2>
        <p>When rate limits are hit, failed requests are queued for automatic retry.</p>

        <?php if ( $queue_status['count'] > 0 ) : ?>
            <div style="background: #fff; border: 1px solid #ccd0d4; padding: 12px 16px; margin: 10px 0; max-width: 600px;">
                <p><strong>Queue Status:</strong> <?php echo esc_html( $queue_status['count'] ); ?> item(s) pending</p>
                <?php if ( ! empty( $queue_status['by_marketplace'] ) ) : ?>
                    <ul style="margin: 10px 0 0 20px; list-style: disc;">
                        <?php foreach ( $queue_status['by_marketplace'] as $mp => $count ) : ?>
                            <li><?php echo esc_html( $mp ); ?>: <?php echo esc_html( $count ); ?> item(s)</li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ( $queue_status['next_run'] ) : ?>
                    <p style="margin-top: 10px; color: #666;">
                        Next processing: <?php echo esc_html( human_time_diff( time(), $queue_status['next_run'] ) ); ?>
                    </p>
                <?php endif; ?>
            </div>

            <p>
                <button type="button" id="zw_clear_queue_button" class="button button-secondary">Clear Queue</button>
                <span id="zw_clear_queue_spinner" class="spinner" style="float: none; margin-top: 0;"></span>
                <span id="zw_clear_queue_result" style="margin-left: 10px;"></span>
            </p>
        <?php else : ?>
            <p style="color: #46b450;">Queue is empty - no pending retries.</p>
        <?php endif; ?>

        <hr>

        <h2>Test Connection</h2>
        <p>Enter an ASIN to test your API connection and see detailed debug output:</p>

        <table class="form-table">
            <tr>
                <th scope="row"><label for="zw_test_asin">Test ASIN</label></th>
                <td>
                    <input type="text" id="zw_test_asin" value="B0C8RR4WN3" class="regular-text" placeholder="e.g., B0C8RR4WN3">
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="zw_test_marketplace">Marketplace</label></th>
                <td>
                    <select id="zw_test_marketplace">
                        <?php foreach ( $marketplaces as $key => $data ) : ?>
                            <option value="<?php echo esc_attr( $key ); ?>" <?php selected( $default_marketplace, $key ); ?>>
                                <?php echo esc_html( $data['label'] ); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
            </tr>
        </table>

        <p>
            <button type="button" id="zw_test_button" class="button button-secondary">Test Connection</button>
            <span id="zw_test_spinner" class="spinner" style="float: none; margin-top: 0;"></span>
        </p>

        <div id="zw_test_result" style="display: none; margin-top: 15px;">
            <pre id="zw_test_output" style="background: #f6f7f7; padding: 15px; border: 1px solid #ccd0d4; max-height: 400px; overflow: auto; white-space: pre-wrap; word-wrap: break-word;"></pre>
        </div>

        <hr>

        <h2>Debug Log</h2>
        <p>View detailed logs of API requests and cache operations. Log auto-clears when it exceeds 1MB.</p>
        <p>
            <strong>Log size:</strong> <?php echo esc_html( zw_get_log_size() ); ?>
        </p>
        <p>
            <button type="button" id="zw_view_log_button" class="button button-secondary">View Log</button>
            <button type="button" id="zw_clear_log_button" class="button button-secondary">Clear Log</button>
            <span id="zw_log_spinner" class="spinner" style="float: none; margin-top: 0;"></span>
            <span id="zw_log_result" style="margin-left: 10px;"></span>
        </p>

        <!-- Log Modal -->
        <div id="zw_log_modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.7); z-index: 100000;">
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 80%; max-width: 900px; height: 70%; background: #fff; border-radius: 4px; display: flex; flex-direction: column;">
                <div style="padding: 15px 20px; border-bottom: 1px solid #ccd0d4; display: flex; justify-content: space-between; align-items: center;">
                    <h3 style="margin: 0;">Debug Log</h3>
                    <button type="button" id="zw_close_log_modal" class="button button-secondary">Close</button>
                </div>
                <div style="flex: 1; overflow: auto; padding: 0; background: #1e1e1e;">
                    <pre id="zw_log_content" style="margin: 0; padding: 15px; font-size: 12px; line-height: 1.5; white-space: pre; background: #1e1e1e; color: #d4d4d4; min-height: 100%; width: fit-content; min-width: 100%;"></pre>
                </div>
            </div>
        </div>

        <hr>

        <h2>Queue Table</h2>
        <p>View the retry queue database table (first 1,000 rows).</p>
        <p>
            <button type="button" id="zw_view_table_button" class="button button-secondary">View Queue Table</button>
            <span id="zw_table_spinner" class="spinner" style="float: none; margin-top: 0;"></span>
        </p>

        <!-- Table Modal -->
        <div id="zw_table_modal" style="display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.7); z-index: 100000;">
            <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); width: 90%; max-width: 1100px; height: 80%; background: #fff; border-radius: 4px; display: flex; flex-direction: column;">
                <div style="padding: 15px 20px; border-bottom: 1px solid #ccd0d4; display: flex; justify-content: space-between; align-items: center;">
                    <h3 style="margin: 0;">Queue Table <span id="zw_table_count" style="font-weight: normal; color: #666;"></span></h3>
                    <button type="button" id="zw_close_table_modal" class="button button-secondary">Close</button>
                </div>
                <div style="flex: 1; overflow: auto; padding: 0;">
                    <table id="zw_queue_table" class="widefat striped" style="margin: 0;">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>ASIN</th>
                                <th>Marketplace</th>
                                <th>Attempts</th>
                                <th>Created</th>
                                <th>Retry After</th>
                            </tr>
                        </thead>
                        <tbody id="zw_queue_table_body">
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php zw_admin_page_scripts(); ?>
    </div>
    <?php
}

/**
 * Output admin page JavaScript.
 */
function zw_admin_page_scripts() {
    ?>
    <script>
    jQuery(document).ready(function($) {
        // Clear Cache button
        $('#zw_clear_cache_button').on('click', function() {
            if ( ! confirm('Are you sure you want to clear all cached Amazon image URLs?') ) {
                return;
            }

            var $button = $(this);
            var $spinner = $('#zw_clear_cache_spinner');
            var $result = $('#zw_clear_cache_result');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');
            $result.text('');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'zw_clear_cache',
                    nonce: '<?php echo wp_create_nonce( 'zw_clear_cache' ); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        $result.css('color', '#46b450').text(response.data);
                    } else {
                        $result.css('color', '#dc3232').text(response.data);
                    }
                },
                error: function() {
                    $result.css('color', '#dc3232').text('Request failed');
                },
                complete: function() {
                    $button.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            });
        });

        // Clear Queue button
        $('#zw_clear_queue_button').on('click', function() {
            if ( ! confirm('Are you sure you want to clear the retry queue?') ) {
                return;
            }

            var $button = $(this);
            var $spinner = $('#zw_clear_queue_spinner');
            var $result = $('#zw_clear_queue_result');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');
            $result.text('');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'zw_clear_queue',
                    nonce: '<?php echo wp_create_nonce( 'zw_clear_queue' ); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        $result.css('color', '#46b450').text(response.data);
                        location.reload();
                    } else {
                        $result.css('color', '#dc3232').text(response.data);
                    }
                },
                error: function() {
                    $result.css('color', '#dc3232').text('Request failed');
                },
                complete: function() {
                    $button.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            });
        });

        // Test Connection button
        $('#zw_test_button').on('click', function() {
            var $button = $(this);
            var $spinner = $('#zw_test_spinner');
            var $result = $('#zw_test_result');
            var $output = $('#zw_test_output');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');
            $result.hide();

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'zw_test_connection',
                    nonce: '<?php echo wp_create_nonce( 'zw_test_connection' ); ?>',
                    asin: $('#zw_test_asin').val(),
                    marketplace: $('#zw_test_marketplace').val()
                },
                success: function(response) {
                    $result.show();
                    if (response.success) {
                        $output.css('border-left', '4px solid #46b450').text(response.data);
                    } else {
                        $output.css('border-left', '4px solid #dc3232').text(response.data);
                    }
                },
                error: function() {
                    $result.show();
                    $output.css('border-left', '4px solid #dc3232').text('AJAX request failed. Check your WordPress installation.');
                },
                complete: function() {
                    $button.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            });
        });

        // View Log button
        $('#zw_view_log_button').on('click', function() {
            var $button = $(this);
            var $spinner = $('#zw_log_spinner');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'zw_get_log',
                    nonce: '<?php echo wp_create_nonce( 'zw_get_log' ); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        $('#zw_log_content').text(response.data);
                        $('#zw_log_modal').show();
                        // Scroll to bottom
                        var logContainer = $('#zw_log_content').parent();
                        logContainer.scrollTop(logContainer[0].scrollHeight);
                    } else {
                        $('#zw_log_result').css('color', '#dc3232').text(response.data);
                    }
                },
                error: function() {
                    $('#zw_log_result').css('color', '#dc3232').text('Failed to load log');
                },
                complete: function() {
                    $button.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            });
        });

        // Close Log modal
        $('#zw_close_log_modal, #zw_log_modal').on('click', function(e) {
            if (e.target === this) {
                $('#zw_log_modal').hide();
            }
        });

        // Clear Log button
        $('#zw_clear_log_button').on('click', function() {
            if ( ! confirm('Are you sure you want to clear the debug log?') ) {
                return;
            }

            var $button = $(this);
            var $spinner = $('#zw_log_spinner');
            var $result = $('#zw_log_result');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');
            $result.text('');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'zw_clear_log',
                    nonce: '<?php echo wp_create_nonce( 'zw_clear_log' ); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        $result.css('color', '#46b450').text(response.data);
                        location.reload();
                    } else {
                        $result.css('color', '#dc3232').text(response.data);
                    }
                },
                error: function() {
                    $result.css('color', '#dc3232').text('Request failed');
                },
                complete: function() {
                    $button.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            });
        });

        // Close modal with Escape key
        $(document).on('keydown', function(e) {
            if (e.key === 'Escape') {
                if ($('#zw_log_modal').is(':visible')) {
                    $('#zw_log_modal').hide();
                }
                if ($('#zw_table_modal').is(':visible')) {
                    $('#zw_table_modal').hide();
                }
            }
        });

        // View Queue Table button
        $('#zw_view_table_button').on('click', function() {
            var $button = $(this);
            var $spinner = $('#zw_table_spinner');

            $button.prop('disabled', true);
            $spinner.addClass('is-active');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'zw_get_queue_table',
                    nonce: '<?php echo wp_create_nonce( 'zw_get_queue_table' ); ?>'
                },
                success: function(response) {
                    if (response.success) {
                        var data = response.data;
                        $('#zw_table_count').text('(' + data.count + ' rows' + (data.count >= 1000 ? ', showing first 1,000' : '') + ')');

                        var tbody = $('#zw_queue_table_body');
                        tbody.empty();

                        if (data.rows.length === 0) {
                            tbody.append('<tr><td colspan="6" style="text-align: center; padding: 20px;">Queue is empty</td></tr>');
                        } else {
                            $.each(data.rows, function(i, row) {
                                tbody.append(
                                    '<tr>' +
                                    '<td>' + row.id + '</td>' +
                                    '<td><code>' + row.asin + '</code></td>' +
                                    '<td>' + row.marketplace + '</td>' +
                                    '<td>' + row.attempts + '</td>' +
                                    '<td>' + row.created_at + '</td>' +
                                    '<td>' + row.retry_after + '</td>' +
                                    '</tr>'
                                );
                            });
                        }

                        $('#zw_table_modal').show();
                    } else {
                        alert('Error: ' + response.data);
                    }
                },
                error: function() {
                    alert('Failed to load queue table');
                },
                complete: function() {
                    $button.prop('disabled', false);
                    $spinner.removeClass('is-active');
                }
            });
        });

        // Close Table modal
        $('#zw_close_table_modal, #zw_table_modal').on('click', function(e) {
            if (e.target === this) {
                $('#zw_table_modal').hide();
            }
        });
    });
    </script>
    <?php
}

/**
 * AJAX handler: Clear cache.
 */
add_action( 'wp_ajax_zw_clear_cache', 'zw_clear_cache_ajax' );

function zw_clear_cache_ajax() {
    check_ajax_referer( 'zw_clear_cache', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }

    $count = zw_clear_all_cache();
    wp_send_json_success( "Cleared approximately {$count} cached items." );
}

/**
 * AJAX handler: Clear queue.
 */
add_action( 'wp_ajax_zw_clear_queue', 'zw_clear_queue_ajax' );

function zw_clear_queue_ajax() {
    check_ajax_referer( 'zw_clear_queue', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }

    zw_queue_clear();
    wp_send_json_success( 'Queue cleared.' );
}

/**
 * AJAX handler: Test connection.
 */
add_action( 'wp_ajax_zw_test_connection', 'zw_test_connection_ajax' );

function zw_test_connection_ajax() {
    check_ajax_referer( 'zw_test_connection', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }

    $asin        = isset( $_POST['asin'] ) ? strtoupper( preg_replace( '/[^A-Z0-9]/i', '', $_POST['asin'] ) ) : '';
    $marketplace = isset( $_POST['marketplace'] ) ? sanitize_text_field( $_POST['marketplace'] ) : 'amazon.com';

    if ( strlen( $asin ) !== 10 ) {
        wp_send_json_error( 'Invalid ASIN. Must be exactly 10 alphanumeric characters. You entered: "' . esc_html( $asin ) . '"' );
    }

    $config = zw_get_marketplace_config( $marketplace );
    if ( ! $config ) {
        wp_send_json_error( 'Invalid marketplace: ' . esc_html( $marketplace ) );
    }

    // Get credentials
    $access_key  = zw_get_config( 'access_key', '' );
    $secret_key  = zw_get_config( 'secret_key', '' );
    $partner_tag = zw_get_config( 'partner_tag', '' );

    $debug   = [];
    $debug[] = '=== Configuration ===';
    $debug[] = 'Access Key: ' . ( empty( $access_key ) ? 'MISSING' : substr( $access_key, 0, 8 ) . '********' );
    $debug[] = 'Secret Key: ' . ( empty( $secret_key ) ? 'MISSING' : '************' . substr( $secret_key, -4 ) );
    $debug[] = 'Partner Tag: ' . ( empty( $partner_tag ) ? 'MISSING' : $partner_tag );
    $debug[] = 'Marketplace: ' . $marketplace;
    $debug[] = 'Host: ' . $config['host'];
    $debug[] = 'Region: ' . $config['region'];
    $debug[] = '';

    if ( empty( $access_key ) || empty( $secret_key ) || empty( $partner_tag ) ) {
        $debug[] = 'ERROR: Missing credentials. Please fill in all fields above.';
        wp_send_json_error( implode( "\n", $debug ) );
    }

    $debug[] = '=== Making API Request ===';
    $debug[] = 'ASIN: ' . $asin;
    $debug[] = '';

    // Make the batch request
    $result = zw_fetch_amazon_images_batch( [ $asin ], $marketplace );

    $debug[] = '=== Response ===';

    if ( isset( $result['images'][ $asin ] ) ) {
        $debug[] = 'SUCCESS!';
        $debug[] = '';
        $debug[] = 'Image URL: ' . $result['images'][ $asin ];
        wp_send_json_success( implode( "\n", $debug ) );
    }

    if ( isset( $result['errors'][ $asin ] ) ) {
        $debug[] = 'ERROR: ' . $result['errors'][ $asin ];

        if ( $result['rate_limited'] ) {
            $debug[] = '';
            $debug[] = 'You are being rate limited by Amazon. Wait a few minutes and try again.';
        }
    } else {
        $debug[] = 'ERROR: Unknown error occurred';
    }

    wp_send_json_error( implode( "\n", $debug ) );
}

/**
 * AJAX handler: Get queue table data.
 */
add_action( 'wp_ajax_zw_get_queue_table', 'zw_get_queue_table_ajax' );

function zw_get_queue_table_ajax() {
    check_ajax_referer( 'zw_get_queue_table', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }

    global $wpdb;
    $table = zw_get_queue_table_name();

    $count = zw_queue_count();
    $rows  = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY created_at ASC LIMIT 1000" );

    $formatted_rows = [];
    foreach ( $rows as $row ) {
        $formatted_rows[] = [
            'id'          => $row->id,
            'asin'        => $row->asin,
            'marketplace' => $row->marketplace,
            'attempts'    => $row->attempts,
            'created_at'  => date( 'Y-m-d H:i:s', $row->created_at ),
            'retry_after' => date( 'Y-m-d H:i:s', $row->retry_after ),
        ];
    }

    wp_send_json_success( [
        'count' => $count,
        'rows'  => $formatted_rows,
    ] );
}

/**
 * AJAX handler: Get log contents.
 */
add_action( 'wp_ajax_zw_get_log', 'zw_get_log_ajax' );

function zw_get_log_ajax() {
    check_ajax_referer( 'zw_get_log', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }

    $contents = zw_get_log_contents();
    wp_send_json_success( $contents );
}

/**
 * AJAX handler: Clear log.
 */
add_action( 'wp_ajax_zw_clear_log', 'zw_clear_log_ajax' );

function zw_clear_log_ajax() {
    check_ajax_referer( 'zw_clear_log', 'nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( 'Unauthorized' );
    }

    zw_clear_log();
    wp_send_json_success( 'Log cleared.' );
}

/**
 * Add settings link to plugins page.
 */
add_filter( 'plugin_action_links_' . ZW_PLUGIN_BASENAME, 'zw_add_settings_link' );

function zw_add_settings_link( $links ) {
    $settings_link = '<a href="options-general.php?page=zw-amazon-image-fetcher">Settings</a>';
    array_unshift( $links, $settings_link );
    return $links;
}
