<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_add_remote_connection_rules($rules)
{
    $rules['twdam_mode'] = 'key';
    $rules['twdam_blog_id'] = 'string';

    return $rules;
}

function twdam_extend_remote_connection_data($data)
{
    $mode = isset($_POST['twdam_mode']) ? sanitize_key(wp_unslash($_POST['twdam_mode'])) : '';
    if (!in_array($mode, array('preflight', 'catalogue'), true)) {
        return $data;
    }

    $blog_id = isset($_POST['twdam_blog_id']) ? absint(wp_unslash($_POST['twdam_blog_id'])) : 0;
    $provider = twdam_provider_details($blog_id, 'catalogue' === $mode);
    if (is_wp_error($provider)) {
        $data['twdam'] = array(
            'plugin_version'   => TWDAM_VERSION,
            'protocol_version' => TWDAM_PROTOCOL_VERSION,
            'is_production'    => twdam_is_production_site(),
            'error'            => $provider->get_error_message(),
        );
    } else {
        $data['twdam'] = $provider;
    }

    return $data;
}

function twdam_provider_details($blog_id = 0, $include_catalogue = false)
{
    if ($blog_id && (!is_multisite() || !get_site($blog_id))) {
        return new WP_Error('twdam_production_site_missing', __('The requested production subsite does not exist.', 'tn-wp-migrate-digital-asset-management'));
    }

    $switched = $blog_id && is_multisite() && $blog_id !== get_current_blog_id();
    if ($switched) {
        switch_to_blog($blog_id);
    }
    $provider = array(
        'plugin_version'   => TWDAM_VERSION,
        'protocol_version' => TWDAM_PROTOCOL_VERSION,
        'is_production'    => twdam_is_production_site(),
        'environment_type' => twdam_environment_type(),
        'site_url'         => home_url(),
        'blog_id'          => get_current_blog_id(),
    );
    if ($include_catalogue) {
        $provider['catalogue'] = twdam_build_local_catalogue();
    }
    if ($switched) {
        restore_current_blog();
    }

    return $provider;
}

function twdam_normalize_asset_path($path)
{
    $path = ltrim(str_replace('\\', '/', (string) $path), '/');
    if ('' === $path || false !== strpos($path, '../') || preg_match('/[\x00-\x1F\x7F]/', $path)) {
        return '';
    }

    return $path;
}

function twdam_build_local_catalogue()
{
    $uploads = wp_get_upload_dir();
    $attachment_ids = get_posts(
        array(
            'post_type'      => 'attachment',
            'post_status'    => 'inherit',
            'post_mime_type' => 'image',
            'posts_per_page' => 5001,
            'orderby'        => 'ID',
            'order'          => 'ASC',
            'fields'         => 'ids',
            'no_found_rows'  => true,
        )
    );
    $truncated = count($attachment_ids) > 5000;
    $attachment_ids = array_slice($attachment_ids, 0, 5000);
    $assets = array();
    $paths = array();

    foreach ($attachment_ids as $attachment_id) {
        $relative_path = twdam_normalize_asset_path(get_post_meta($attachment_id, '_wp_attached_file', true));
        $url = wp_get_attachment_url($attachment_id);
        if ('' === $relative_path || !$url) {
            continue;
        }
        $metadata = wp_get_attachment_metadata($attachment_id);
        $metadata = is_array($metadata) ? $metadata : array();
        $asset_id = get_post_meta($attachment_id, '_twdam_asset_id', true);
        if (!$asset_id) {
            $asset_id = hash('sha256', untrailingslashit(home_url()) . '|' . $relative_path);
        }
        $post = get_post($attachment_id);
        $asset = array(
            'asset_id'      => sanitize_text_field($asset_id),
            'attachment_id' => (int) $attachment_id,
            'path'          => $relative_path,
            'url'           => esc_url_raw($url),
            'mime_type'     => sanitize_mime_type(get_post_mime_type($attachment_id)),
            'title'         => $post ? sanitize_text_field($post->post_title) : '',
            'alt'           => sanitize_text_field(get_post_meta($attachment_id, '_wp_attachment_image_alt', true)),
            'width'         => isset($metadata['width']) ? absint($metadata['width']) : 0,
            'height'        => isset($metadata['height']) ? absint($metadata['height']) : 0,
        );
        $assets[$asset['asset_id']] = $asset;
        $paths[$relative_path] = array('asset_id' => $asset['asset_id'], 'url' => $asset['url'], 'original_path' => $relative_path);

        $directory = dirname($relative_path);
        $url_directory = dirname($asset['url']);
        foreach ((array) (isset($metadata['sizes']) ? $metadata['sizes'] : array()) as $size) {
            if (empty($size['file'])) {
                continue;
            }
            $size_path = twdam_normalize_asset_path(('.' === $directory ? '' : $directory . '/') . $size['file']);
            if ($size_path) {
                $paths[$size_path] = array(
                    'asset_id'      => $asset['asset_id'],
                    'url'           => esc_url_raw($url_directory . '/' . rawurlencode($size['file'])),
                    'original_path' => $relative_path,
                );
            }
        }
    }

    return array(
        'generated_at' => current_time('mysql', true),
        'site_url'     => home_url(),
        'uploads_url'  => isset($uploads['baseurl']) ? esc_url_raw($uploads['baseurl']) : '',
        'assets'       => $assets,
        'paths'        => $paths,
        'total'        => count($assets),
        'truncated'    => $truncated,
    );
}

function twdam_local_image_count()
{
    global $wpdb;

    return (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$wpdb->posts}
        WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type LIKE 'image/%'"
    );
}

function twdam_sanitize_remote_catalogue($catalogue)
{
    if (!is_array($catalogue) || empty($catalogue['site_url']) || empty($catalogue['uploads_url'])) {
        return new WP_Error('twdam_invalid_catalogue', __('The production DAM catalogue is invalid.', 'tn-wp-migrate-digital-asset-management'));
    }

    $site_url = esc_url_raw($catalogue['site_url']);
    $uploads_url = esc_url_raw($catalogue['uploads_url']);
    $uploads_host = strtolower((string) wp_parse_url($uploads_url, PHP_URL_HOST));
    if (!$site_url || !$uploads_url || !$uploads_host) {
        return new WP_Error('twdam_invalid_catalogue_url', __('The production DAM catalogue has an invalid URL.', 'tn-wp-migrate-digital-asset-management'));
    }

    $assets = array();
    foreach ((array) (isset($catalogue['assets']) ? $catalogue['assets'] : array()) as $asset_id => $asset) {
        if (!is_array($asset)) {
            continue;
        }
        $asset_id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $asset_id);
        $path = twdam_normalize_asset_path(isset($asset['path']) ? $asset['path'] : '');
        $url = isset($asset['url']) ? esc_url_raw($asset['url']) : '';
        if (!$asset_id || !$path || !$url || $uploads_host !== strtolower((string) wp_parse_url($url, PHP_URL_HOST))) {
            continue;
        }
        $assets[$asset_id] = array(
            'asset_id'      => $asset_id,
            'attachment_id' => absint(isset($asset['attachment_id']) ? $asset['attachment_id'] : 0),
            'path'          => $path,
            'url'           => $url,
            'mime_type'     => sanitize_mime_type(isset($asset['mime_type']) ? $asset['mime_type'] : ''),
            'title'         => sanitize_text_field(isset($asset['title']) ? $asset['title'] : ''),
            'alt'           => sanitize_text_field(isset($asset['alt']) ? $asset['alt'] : ''),
            'width'         => absint(isset($asset['width']) ? $asset['width'] : 0),
            'height'        => absint(isset($asset['height']) ? $asset['height'] : 0),
        );
    }
    $paths = array();
    foreach ((array) (isset($catalogue['paths']) ? $catalogue['paths'] : array()) as $path => $mapping) {
        $path = twdam_normalize_asset_path($path);
        $mapping_asset_id = is_array($mapping) && isset($mapping['asset_id']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $mapping['asset_id']) : '';
        $mapping_url = is_array($mapping) && isset($mapping['url']) ? esc_url_raw($mapping['url']) : '';
        if (!$path || !$mapping_asset_id || !$mapping_url || empty($assets[$mapping_asset_id]) || $uploads_host !== strtolower((string) wp_parse_url($mapping_url, PHP_URL_HOST))) {
            continue;
        }
        $paths[$path] = array(
            'asset_id'      => $mapping_asset_id,
            'url'           => $mapping_url,
            'original_path' => twdam_normalize_asset_path(isset($mapping['original_path']) ? $mapping['original_path'] : $path),
        );
    }

    return array(
        'generated_at' => sanitize_text_field(isset($catalogue['generated_at']) ? $catalogue['generated_at'] : ''),
        'site_url'     => $site_url,
        'uploads_url'  => $uploads_url,
        'assets'       => $assets,
        'paths'        => $paths,
        'total'        => count($assets),
        'truncated'    => !empty($catalogue['truncated']),
    );
}
