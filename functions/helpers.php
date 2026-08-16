<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_admin_capability()
{
    return 'manage_options';
}

function twdam_prepare_long_running_operation()
{
    ignore_user_abort(true);
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }
    if (function_exists('wp_raise_memory_limit')) {
        wp_raise_memory_limit('admin');
    }
}

function twdam_is_production_site()
{
    $environment_type = function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';

    return (bool) apply_filters('twdam_is_production_site', 'production' === $environment_type);
}

function twdam_environment_type()
{
    return function_exists('wp_get_environment_type') ? wp_get_environment_type() : 'production';
}

function twdam_settings()
{
    $defaults = array(
        'connection_info'   => '',
        'production_url'    => '',
        'production_blog_id' => 0,
        'remote_version'    => '',
        'protocol_version'  => '',
        'last_checked'      => '',
        'last_resynced'     => '',
    );
    $settings = get_option(TWDAM_SETTINGS_OPTION, array());

    return array_merge($defaults, is_array($settings) ? $settings : array());
}

function twdam_update_settings($settings)
{
    $settings = array_merge(twdam_settings(), is_array($settings) ? $settings : array());
    $settings['connection_info'] = isset($settings['connection_info']) ? sanitize_textarea_field($settings['connection_info']) : '';
    $settings['production_url'] = isset($settings['production_url']) ? esc_url_raw($settings['production_url']) : '';
    $settings['production_blog_id'] = isset($settings['production_blog_id']) ? absint($settings['production_blog_id']) : 0;
    $settings['remote_version'] = isset($settings['remote_version']) ? sanitize_text_field($settings['remote_version']) : '';
    $settings['protocol_version'] = isset($settings['protocol_version']) ? sanitize_text_field($settings['protocol_version']) : '';
    $settings['last_checked'] = isset($settings['last_checked']) ? sanitize_text_field($settings['last_checked']) : '';
    $settings['last_resynced'] = isset($settings['last_resynced']) ? sanitize_text_field($settings['last_resynced']) : '';
    update_option(TWDAM_SETTINGS_OPTION, $settings, false);

    return $settings;
}

function twdam_store_catalogue($catalogue)
{
    if (false === get_option(TWDAM_CATALOGUE_OPTION, false)) {
        add_option(TWDAM_CATALOGUE_OPTION, $catalogue, '', false);
    } else {
        update_option(TWDAM_CATALOGUE_OPTION, $catalogue, false);
    }
}

function twdam_catalogue()
{
    $catalogue = get_option(TWDAM_CATALOGUE_OPTION, array());

    return is_array($catalogue) ? $catalogue : array();
}

function twdam_wp_migrate_version()
{
    if (!empty($GLOBALS['wpmdb_meta']['wp-migrate-db-pro']['version'])) {
        return (string) $GLOBALS['wpmdb_meta']['wp-migrate-db-pro']['version'];
    }

    if (!function_exists('get_plugins')) {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
    }
    $plugins = get_plugins();
    $plugin_file = 'wp-migrate-db-pro/wp-migrate-db-pro.php';
    $active = is_plugin_active($plugin_file) || (is_multisite() && is_plugin_active_for_network($plugin_file));

    return $active && !empty($plugins[$plugin_file]['Version']) ? (string) $plugins[$plugin_file]['Version'] : false;
}

function twdam_parse_connection_info($connection_info)
{
    $lines = preg_split('/\R/', trim((string) $connection_info));
    $lines = array_values(array_filter(array_map('trim', $lines), 'strlen'));
    if (count($lines) < 2 || !wp_http_validate_url($lines[0])) {
        return new WP_Error(
            'twdam_invalid_connection',
            __('Enter the production URL on the first line and its WP Migrate secret key on the second line.', 'tn-wp-migrate-digital-asset-management')
        );
    }
    if (strlen($lines[1]) < 20) {
        return new WP_Error('twdam_invalid_key', __('The WP Migrate secret key does not appear to be valid.', 'tn-wp-migrate-digital-asset-management'));
    }

    return array(
        'url' => untrailingslashit(esc_url_raw($lines[0])),
        'key' => sanitize_text_field($lines[1]),
    );
}

function twdam_create_connection_signature($data, $key)
{
    unset($data['sig']);
    $data = array_map('twdam_sanitize_signature_value', $data);
    ksort($data);

    return base64_encode(hash_hmac('sha1', implode('', $data), $key, true));
}

function twdam_sanitize_signature_value($value)
{
    if (is_bool($value)) {
        return $value ? 'true' : 'false';
    }

    return (string) $value;
}

function twdam_unscramble_response($response_body)
{
    $response_body = trim((string) $response_body, "\xEF\xBB\xBF\t\n\r\0\x0B");
    $json_value = json_decode($response_body, true);
    if (is_string($json_value)) {
        $response_body = $json_value;
    }
    if (0 !== strpos($response_body, 'WPMDB-SCRAMBLED')) {
        return $response_body;
    }

    return str_rot13(str_replace(array('WPMDB-SCRAMBLED', '%#047%', '%#092%'), array('', '/', '\\'), $response_body));
}

function twdam_request_remote_data($connection, $intent, $mode, $production_blog_id = 0)
{
    $wp_migrate_version = twdam_wp_migrate_version();
    if (false === $wp_migrate_version) {
        return new WP_Error('twdam_wp_migrate_missing', __('WP Migrate Pro must be installed and active.', 'tn-wp-migrate-digital-asset-management'));
    }

    $request_data = array(
        'action'        => 'wpmdb_verify_connection_to_remote_site',
        'intent'        => 'push' === $intent ? 'push' : 'pull',
        'referer'       => preg_replace('#^https?://#i', '', untrailingslashit(home_url())),
        'version'       => $wp_migrate_version,
        'twdam_mode'    => sanitize_key($mode),
        'twdam_blog_id' => absint($production_blog_id),
    );
    $request_data['sig'] = twdam_create_connection_signature($request_data, $connection['key']);
    $response = wp_safe_remote_post(
        $connection['url'] . '/wp-admin/admin-ajax.php',
        array('timeout' => 60, 'redirection' => 3, 'body' => $request_data)
    );
    if (is_wp_error($response)) {
        return new WP_Error('twdam_remote_request', $response->get_error_message());
    }
    $response_code = wp_remote_retrieve_response_code($response);
    if ($response_code < 200 || $response_code > 399) {
        return new WP_Error('twdam_remote_http', sprintf(__('The production site returned HTTP %d.', 'tn-wp-migrate-digital-asset-management'), (int) $response_code));
    }

    $decoded = json_decode(twdam_unscramble_response(wp_remote_retrieve_body($response)), true);
    if (is_string($decoded)) {
        $decoded = json_decode(twdam_unscramble_response($decoded), true);
    }
    if (!is_array($decoded)) {
        return new WP_Error('twdam_remote_response', __('The production response could not be read.', 'tn-wp-migrate-digital-asset-management'));
    }
    if (isset($decoded['success']) && false === $decoded['success']) {
        $message = isset($decoded['data']) && is_scalar($decoded['data']) ? wp_strip_all_tags((string) $decoded['data']) : __('The WP Migrate connection was rejected.', 'tn-wp-migrate-digital-asset-management');
        return new WP_Error('twdam_remote_rejected', $message);
    }
    if (empty($decoded['twdam']) || !is_array($decoded['twdam'])) {
        return new WP_Error('twdam_remote_plugin_missing', __('WP Migrate - Digital Asset Management is not installed and active on the production site.', 'tn-wp-migrate-digital-asset-management'));
    }

    return $decoded['twdam'];
}

function twdam_validate_remote_provider($provider)
{
    if (!empty($provider['error'])) {
        return new WP_Error('twdam_remote_provider', sanitize_text_field($provider['error']));
    }
    if (empty($provider['is_production'])) {
        return new WP_Error('twdam_not_production', __('The connected site is not configured as a WordPress production environment.', 'tn-wp-migrate-digital-asset-management'));
    }
    if (empty($provider['protocol_version']) || TWDAM_PROTOCOL_VERSION !== (string) $provider['protocol_version']) {
        return new WP_Error('twdam_protocol_mismatch', __('The local and production DAM protocol versions are incompatible.', 'tn-wp-migrate-digital-asset-management'));
    }

    return true;
}

function twdam_fetch_verified_catalogue($connection, $production_blog_id = 0)
{
    $pull_provider = twdam_request_remote_data($connection, 'pull', 'preflight', $production_blog_id);
    if (is_wp_error($pull_provider)) {
        return $pull_provider;
    }
    $valid = twdam_validate_remote_provider($pull_provider);
    if (is_wp_error($valid)) {
        return $valid;
    }

    $push_provider = twdam_request_remote_data($connection, 'push', 'preflight', $production_blog_id);
    if (is_wp_error($push_provider)) {
        return $push_provider;
    }
    $valid = twdam_validate_remote_provider($push_provider);
    if (is_wp_error($valid)) {
        return $valid;
    }

    $catalogue_provider = twdam_request_remote_data($connection, 'pull', 'catalogue', $production_blog_id);
    if (is_wp_error($catalogue_provider)) {
        return $catalogue_provider;
    }
    $valid = twdam_validate_remote_provider($catalogue_provider);
    if (is_wp_error($valid)) {
        return $valid;
    }
    if (empty($catalogue_provider['catalogue'])) {
        return new WP_Error('twdam_catalogue_missing', __('The production site did not return its DAM catalogue.', 'tn-wp-migrate-digital-asset-management'));
    }
    $catalogue = twdam_sanitize_remote_catalogue($catalogue_provider['catalogue']);
    if (is_wp_error($catalogue)) {
        return $catalogue;
    }

    return array('provider' => $catalogue_provider, 'catalogue' => $catalogue);
}

function twdam_verify_ajax_request()
{
    check_ajax_referer('twdam_admin', 'nonce');
    if (!current_user_can(twdam_admin_capability())) {
        wp_send_json_error(array('message' => __('You do not have permission to manage Digital Asset Management.', 'tn-wp-migrate-digital-asset-management')), 403);
    }
    if (twdam_is_production_site()) {
        wp_send_json_error(array('message' => __('Production provides the canonical DAM catalogue and cannot resync from itself.', 'tn-wp-migrate-digital-asset-management')), 400);
    }
}
