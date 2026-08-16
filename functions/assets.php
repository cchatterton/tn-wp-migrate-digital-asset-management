<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_enqueue_admin_assets($hook_suffix)
{
    $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
    if (TWDAM_PAGE_SLUG !== $page) {
        return;
    }

    wp_enqueue_style('twdam_admin', TWDAM_PLUGIN_URL . 'styles/tn-wp-migrate-digital-asset-management.css', array(), TWDAM_VERSION);
    if (twdam_is_production_site()) {
        return;
    }
    wp_enqueue_script('twdam_admin', TWDAM_PLUGIN_URL . 'scripts/tn-wp-migrate-digital-asset-management.js', array(), TWDAM_VERSION, true);
    wp_localize_script(
        'twdam_admin',
        'TWDAM_ADMIN',
        array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('twdam_admin'),
            'labels'  => array(
                'connecting'      => __('Validating Push and Pull, then reading the production catalogue&hellip;', 'tn-wp-migrate-digital-asset-management'),
                'checking'        => __('Checking the production DAM&hellip;', 'tn-wp-migrate-digital-asset-management'),
                'resyncing'       => __('Resyncing deterministic changes&hellip;', 'tn-wp-migrate-digital-asset-management'),
                'requestFailed'   => __('The DAM request could not be completed.', 'tn-wp-migrate-digital-asset-management'),
                'remappable'      => __('URLs ready to remap', 'tn-wp-migrate-digital-asset-management'),
                'featured'        => __('Featured images to materialize', 'tn-wp-migrate-digital-asset-management'),
                'unresolved'      => __('Unresolved local references', 'tn-wp-migrate-digital-asset-management'),
                'localOnly'       => __('Local-only assets', 'tn-wp-migrate-digital-asset-management'),
                'inSync'          => __('In sync with PROD', 'tn-wp-migrate-digital-asset-management'),
                'differences'     => __('Differences found', 'tn-wp-migrate-digital-asset-management'),
                'noItems'         => __('No items in this section.', 'tn-wp-migrate-digital-asset-management'),
                'confirmResync'   => __('Resync will update matching content URLs and download missing featured images. Continue?', 'tn-wp-migrate-digital-asset-management'),
                'production'      => __('Production', 'tn-wp-migrate-digital-asset-management'),
                'lastChecked'     => __('Last checked', 'tn-wp-migrate-digital-asset-management'),
                'lastResynced'    => __('Last resynced', 'tn-wp-migrate-digital-asset-management'),
                'cachedImages'    => __('Cached PROD images', 'tn-wp-migrate-digital-asset-management'),
                'notConnected'    => __('Not connected', 'tn-wp-migrate-digital-asset-management'),
                'recordAsset'     => __('Record or asset', 'tn-wp-migrate-digital-asset-management'),
                'location'        => __('Location', 'tn-wp-migrate-digital-asset-management'),
                'current'         => __('Current', 'tn-wp-migrate-digital-asset-management'),
                'prod'            => __('PROD', 'tn-wp-migrate-digital-asset-management'),
                'featuredImage'   => __('Featured image', 'tn-wp-migrate-digital-asset-management'),
                'mediaLibrary'    => __('Media Library', 'tn-wp-migrate-digital-asset-management'),
            ),
        )
    );
}
