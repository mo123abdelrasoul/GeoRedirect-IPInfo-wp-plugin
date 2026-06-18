<?php
/*
Plugin Name: Geo Redirect IPInfo
Description: Redirects users based on their geographical location using MaxMind GeoLite2, with fallback to IPInfo.
Version: 1.0
Author: Mohamed AbdElrasoul
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*
 * Copyright (C) 2024 Mohamed AbdElrasoul
 *
 * This file is part of Geo Redirect IPInfo.
 *
 * Geo Redirect IPInfo is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * (at your option) any later version.
 *
 * Geo Redirect IPInfo is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Geo Redirect IPInfo. If not, see <https://www.gnu.org/licenses/>.
 */

// Function to bypass cache
if (function_exists('do_action')) {
    do_action('litespeed_control_set_nocache');
}

function gr_enqueue_scripts($hook) {
    if ($hook !== 'settings_page_transform-redirect-settings') { // تأكد من أن الـ slug هو الصحيح
        return;
    }

    wp_enqueue_style('geo-redirection-style', plugin_dir_url(__FILE__) . 'css/Geo-Redirection.css');

    wp_enqueue_script('geo-redirection-script', plugin_dir_url(__FILE__) . 'js/Geo-Redirection.js', array(), '1.0', true);
}
add_action('admin_enqueue_scripts', 'gr_enqueue_scripts');



function gr_disable_caching_and_redirect() {
    if (isset($_SERVER['REQUEST_URI'])) {
        // Sanitize and unslash the current URL
        $current_url = sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI']));

        if (strpos($current_url, 'wp-admin') === false) {
            // Prevent LiteSpeed from caching this request
            if (defined('LITESPEED_SERVER') && LITESPEED_SERVER) {
                header("X-LiteSpeed-Cache-Control: no-cache, no-store, must-revalidate, max-age=0");
                header("X-LiteSpeed-Tag: no-cache");
            }

            // Set headers to prevent browser caching
            header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
            header("Cache-Control: post-check=0, pre-check=0", false);
            header("Pragma: no-cache");
            header("Expires: Thu, 01 Jan 1970 00:00:00 GMT");

            // Get the client's IP address
            if (isset($_SERVER['REMOTE_ADDR'])) {
                $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));

                // Get the country code using your function
                $country_code = gr_get_country_code_from_ipinfo($ip);

                // Get the redirect rules from the database
                $redirect_rules = get_option('gr_redirect_rules', array());

                // Flag to check if redirection was performed
                $redirect_performed = false;

                // Redirect based on country code
                foreach ($redirect_rules as $codes => $url) {
                    $codes_array = explode(',', str_replace(' ', '', $codes)); // Split and trim country codes
                    if (in_array($country_code, $codes_array)) {
                        if (!$redirect_performed) {
                            wp_redirect(esc_url($url));
                            exit();
                        } else {
                            error_log('Multiple redirects found for country code: ' . $country_code);
                        }
                        $redirect_performed = true; // Mark that redirection has been performed
                    }
                }

                // Get the default redirect URL
                $default_redirect_url = get_option('gr_default_redirect_url', home_url());

                // Redirect to the default URL if no rules match
                if (!$redirect_performed && $default_redirect_url !== home_url()) {
                    wp_redirect(esc_url($default_redirect_url));
                    exit();
                }
            }
        }
    }
}

add_action('send_headers', 'gr_disable_caching_and_redirect');
add_action('init', 'gr_disable_caching_and_redirect');

function gr_get_country_code_from_ipinfo($ip) {
    // Get the IPInfo access token from the database
    $access_token = get_option('gr_ipinfo_access_token', '');

    if (empty($access_token)) {
        error_log('IPInfo access token is not set.');
        return 'empty';
    }

    $url = 'https://ipinfo.io/' . $ip . '/json?token=' . sanitize_text_field($access_token);

    $response = wp_remote_get(esc_url($url));

    if (is_wp_error($response)) {
        error_log('Error retrieving geolocation information from IPInfo: ' . $response->get_error_message());
        return 'empty';
    }

    $body = wp_remote_retrieve_body($response);
    $data = json_decode($body, true);

    return isset($data['country']) ? sanitize_text_field($data['country']) : 'empty';
}

function gr_plugin_menu() {
    add_options_page(
        'Transform Redirect Settings', // Page title
        'Transform Redirects',         // Menu title
        'manage_options',              // Capability
        'transform-redirect-settings', // Menu slug
        'gr_settings_page' // Callback function
    );
}
add_action('admin_menu', 'gr_plugin_menu');

function gr_settings_page() {
    // Initialize error message variable
    $gr_error_message = '';

    // Verify nonce
    if (isset($_POST['_wpnonce']) && !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['_wpnonce'])), 'transform_redirect_settings')) {
        $gr_error_message = 'Nonce verification failed';
    }

    // Proceed with settings update if no nonce verification error
    if (empty($gr_error_message) && isset($_POST['submit'])) {
        // Sanitize and unslash the POST data before processing
        $redirect_rules = array();
        
        // Check if 'gr_redirect_rules' is set and contains 'country_code' and 'url'
        if (isset($_POST['gr_redirect_rules']['country_code']) && isset($_POST['gr_redirect_rules']['url'])) {
            $country_codes = array_map('sanitize_text_field', wp_unslash($_POST['gr_redirect_rules']['country_code']));
            $urls = array_map('sanitize_text_field', wp_unslash($_POST['gr_redirect_rules']['url']));
            
            foreach ($country_codes as $index => $country_code) {
                $url = isset($urls[$index]) ? $urls[$index] : '';
                if (!empty($country_code) && !empty($url)) {
                    $redirect_rules[$country_code] = $url;
                }
            }
        }
        update_option('gr_redirect_rules', $redirect_rules);

        // Save the default redirect URL
        if (isset($_POST['gr_default_redirect_url'])) {
            $default_redirect_url = sanitize_text_field(wp_unslash($_POST['gr_default_redirect_url']));
            update_option('gr_default_redirect_url', $default_redirect_url);
        }

        // Save the IPInfo access token
        if (isset($_POST['gr_ipinfo_access_token'])) {
            $ipinfo_access_token = sanitize_text_field(wp_unslash($_POST['gr_ipinfo_access_token']));
            update_option('gr_ipinfo_access_token', $ipinfo_access_token);
        }
        
        // Success message
        $gr_error_message = 'Settings saved successfully.';
    }

    // Get the saved redirect rules, default URL, and IPInfo access token
    $redirect_rules = get_option('gr_redirect_rules', array());
    $default_redirect_url = get_option('gr_default_redirect_url', home_url());
    $ipinfo_access_token = get_option('gr_ipinfo_access_token', ''); // Default to empty if not set
    ?>
    <div class="wrap">
        <h1>Transform Redirect Settings</h1>

        <?php if (!empty($gr_error_message)): ?>
            <div class="notice notice-error is-dismissible">
                <p><?php echo esc_html($gr_error_message); ?></p>
            </div>
        <?php endif; ?>

        <form method="post" action="">
            <?php wp_nonce_field('transform_redirect_settings'); ?>

            <h2>IPInfo Access Token</h2>
            <table class="form-table">
                <tr>
                    <th scope="row">Access Token:</th>
                    <td>
                        <input type="text" name="gr_ipinfo_access_token" value="<?php echo esc_attr($ipinfo_access_token); ?>" placeholder="IPInfo Access Token">
                    </td>
                </tr>
            </table>

            <h2>Redirect Rules</h2>
            <table class="form-table">
                <tbody id="transform-redirect-rules-container">
                    <?php
                    $rule_number = 1;
                    foreach ($redirect_rules as $country_code => $url): ?>
                    <tr>
                        <th scope="row">Rule <?php echo esc_html($rule_number); ?></th>
                        <td>
                            <input type="text" name="gr_redirect_rules[country_code][]" value="<?php echo esc_attr($country_code); ?>" placeholder="Country Codes (e.g., SA, AE)">
                            <input type="text" name="gr_redirect_rules[url][]" value="<?php echo esc_url($url); ?>" placeholder="URL">
                            <button class="remove-rule-button button button-link-delete" type="button">Remove</button>
                        </td>
                    </tr>
                    <?php
                    $rule_number++;
                    endforeach; ?>
                </tbody>
            </table>

            <button id="add-rule-button" class="button button-secondary">+ Add Rule</button>

            <h2>Default Redirect URL</h2>
            <table class="form-table">
                <tr>
                    <th scope="row">If no rules match:</th>
                    <td>
                        <input type="text" name="gr_default_redirect_url" value="<?php echo esc_url($default_redirect_url); ?>" placeholder="Default Redirect URL">
                    </td>
                </tr>
            </table>

            <p class="submit">
                <input type="submit" name="submit" id="submit" class="button button-primary" value="Save Changes">
            </p>
        </form>
    </div>
    <?php
}
