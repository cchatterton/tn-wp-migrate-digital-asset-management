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
    add_filter('pre_set_site_transient_update_plugins', 'twdam_add_github_update_data');
    add_filter('site_transient_update_plugins', 'twdam_add_github_update_data');
    add_filter('plugins_api', 'twdam_github_plugin_information', 20, 3);
    add_filter('plugin_row_meta', 'twdam_add_github_plugin_row_meta', 10, 2);
    add_filter('plugin_action_links_' . plugin_basename(TWDAM_PLUGIN_FILE), 'twdam_add_plugin_action_link');
    add_action('admin_init', 'twdam_handle_manual_update_check');
    add_action('upgrader_process_complete', 'twdam_clear_github_cache_after_upgrade', 10, 2);
}

twdam_register_hooks();
