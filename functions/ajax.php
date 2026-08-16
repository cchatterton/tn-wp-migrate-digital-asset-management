<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_ajax_save_connection()
{
    twdam_verify_ajax_request();
    twdam_prepare_long_running_operation();

    $connection_info = isset($_POST['connection_info']) ? sanitize_textarea_field(wp_unslash($_POST['connection_info'])) : '';
    $production_blog_id = isset($_POST['production_blog_id']) ? absint(wp_unslash($_POST['production_blog_id'])) : 0;
    $connection = twdam_parse_connection_info($connection_info);
    if (is_wp_error($connection)) {
        wp_send_json_error(array('message' => $connection->get_error_message()), 400);
    }
    $verified = twdam_fetch_verified_catalogue($connection, $production_blog_id);
    if (is_wp_error($verified)) {
        wp_send_json_error(array('message' => $verified->get_error_message()), 400);
    }

    $checked_at = current_time('mysql');
    $settings = twdam_update_settings(
        array(
            'connection_info'    => $connection_info,
            'production_url'     => $verified['provider']['site_url'],
            'production_blog_id' => $production_blog_id,
            'remote_version'     => $verified['provider']['plugin_version'],
            'protocol_version'   => $verified['provider']['protocol_version'],
            'last_checked'       => $checked_at,
        )
    );
    twdam_store_catalogue($verified['catalogue']);
    wp_send_json_success(
        array(
            'message'    => __('Connected to the production DAM. Review the comparison before resyncing.', 'tn-wp-migrate-digital-asset-management'),
            'connection' => twdam_public_connection_status($settings, $verified['catalogue']),
            'comparison' => twdam_compare_with_production($verified['catalogue']),
        )
    );
}

function twdam_ajax_check_differences()
{
    twdam_verify_ajax_request();
    twdam_prepare_long_running_operation();

    $verified = twdam_refresh_verified_catalogue();
    if (is_wp_error($verified)) {
        wp_send_json_error(array('message' => $verified->get_error_message()), 400);
    }
    wp_send_json_success(
        array(
            'message'    => __('The production DAM comparison is current.', 'tn-wp-migrate-digital-asset-management'),
            'connection' => twdam_public_connection_status(twdam_settings(), $verified['catalogue']),
            'comparison' => twdam_compare_with_production($verified['catalogue']),
        )
    );
}

function twdam_ajax_resync()
{
    twdam_verify_ajax_request();
    twdam_prepare_long_running_operation();

    $verified = twdam_refresh_verified_catalogue();
    if (is_wp_error($verified)) {
        wp_send_json_error(array('message' => $verified->get_error_message()), 400);
    }
    $result = twdam_run_resync($verified['catalogue']);
    $settings = twdam_update_settings(array('last_resynced' => current_time('mysql')));
    $comparison = twdam_compare_with_production($verified['catalogue']);
    $message = $result['errors']
        ? __('Resync completed with items requiring attention.', 'tn-wp-migrate-digital-asset-management')
        : __('Resync with the production DAM completed successfully.', 'tn-wp-migrate-digital-asset-management');

    wp_send_json_success(
        array(
            'message'    => $message,
            'result'     => $result,
            'connection' => twdam_public_connection_status($settings, $verified['catalogue']),
            'comparison' => $comparison,
        )
    );
}

function twdam_refresh_verified_catalogue()
{
    $settings = twdam_settings();
    $connection = twdam_parse_connection_info($settings['connection_info']);
    if (is_wp_error($connection)) {
        return new WP_Error('twdam_connection_required', __('Save valid production WP Migrate Connection Info before continuing.', 'tn-wp-migrate-digital-asset-management'));
    }
    $verified = twdam_fetch_verified_catalogue($connection, $settings['production_blog_id']);
    if (is_wp_error($verified)) {
        return $verified;
    }
    twdam_store_catalogue($verified['catalogue']);
    twdam_update_settings(
        array(
            'production_url'    => $verified['provider']['site_url'],
            'remote_version'    => $verified['provider']['plugin_version'],
            'protocol_version'  => $verified['provider']['protocol_version'],
            'last_checked'      => current_time('mysql'),
        )
    );

    return $verified;
}

function twdam_public_connection_status($settings, $catalogue)
{
    return array(
        'production_url'    => isset($settings['production_url']) ? $settings['production_url'] : '',
        'production_blog_id' => isset($settings['production_blog_id']) ? absint($settings['production_blog_id']) : 0,
        'remote_version'    => isset($settings['remote_version']) ? $settings['remote_version'] : '',
        'protocol_version'  => isset($settings['protocol_version']) ? $settings['protocol_version'] : '',
        'last_checked'      => isset($settings['last_checked']) ? $settings['last_checked'] : '',
        'last_resynced'     => isset($settings['last_resynced']) ? $settings['last_resynced'] : '',
        'asset_count'       => isset($catalogue['total']) ? absint($catalogue['total']) : 0,
        'catalogue_truncated' => !empty($catalogue['truncated']),
    );
}

