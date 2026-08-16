<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_register_admin_page()
{
    add_options_page(
        __('Digital Asset Management', 'tn-wp-migrate-digital-asset-management'),
        __('Digital Asset Management', 'tn-wp-migrate-digital-asset-management'),
        twdam_admin_capability(),
        TWDAM_PAGE_SLUG,
        'twdam_render_admin_page'
    );
}

function twdam_admin_page_url()
{
    return admin_url('options-general.php?page=' . TWDAM_PAGE_SLUG);
}

function twdam_render_admin_page()
{
    if (!current_user_can(twdam_admin_capability())) {
        wp_die(esc_html__('You do not have permission to manage Digital Asset Management.', 'tn-wp-migrate-digital-asset-management'));
    }

    $settings = twdam_settings();
    $catalogue = twdam_catalogue();
    $is_production = twdam_is_production_site();
    $provider_image_count = $is_production ? twdam_local_image_count() : 0;
    require TWDAM_PLUGIN_DIR . 'templates/settings-page.php';
}

function twdam_add_plugin_action_link($links)
{
    if (current_user_can(twdam_admin_capability())) {
        array_unshift($links, '<a href="' . esc_url(twdam_admin_page_url()) . '">' . esc_html__('Settings', 'tn-wp-migrate-digital-asset-management') . '</a>');
    }

    return $links;
}
