<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_register_hooks()
{
    add_action('admin_menu', 'twdam_register_admin_page');
    add_action('admin_enqueue_scripts', 'twdam_enqueue_admin_assets');
    add_action('wp_ajax_twdam_save_connection', 'twdam_ajax_save_connection');
    add_action('wp_ajax_twdam_check_differences', 'twdam_ajax_check_differences');
    add_action('wp_ajax_twdam_resync', 'twdam_ajax_resync');
    add_filter('wpmdb_respond_to_verify_connection_key_rules', 'twdam_add_remote_connection_rules');
    add_filter('wpmdb_establish_remote_connection_data', 'twdam_extend_remote_connection_data', 40);
    add_filter('plugin_action_links_' . plugin_basename(TWDAM_PLUGIN_FILE), 'twdam_add_plugin_action_link');
}

twdam_register_hooks();
