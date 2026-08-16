<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_github_repository_url()
{
    return 'https://github.com/' . TWDAM_GITHUB_OWNER . '/' . TWDAM_GITHUB_REPOSITORY;
}

function twdam_clear_github_update_cache()
{
    delete_site_transient(TWDAM_GITHUB_RELEASE_TRANSIENT);
    delete_site_transient(TWDAM_GITHUB_ERROR_TRANSIENT);
}

function twdam_is_forced_update_check()
{
    static $consumed = false;
    if ($consumed || !current_user_can('update_plugins')) {
        return false;
    }
    $request = array_merge($_GET, $_POST);
    $action = isset($request['action']) ? sanitize_key(wp_unslash($request['action'])) : '';
    $forced = isset($request['force-check']) || in_array($action, array('update-selected', 'upgrade-plugin', 'do-plugin-upgrade'), true);
    if ($forced) {
        $consumed = true;
    }

    return $forced;
}

function twdam_get_github_release($force = false)
{
    if ($force) {
        twdam_clear_github_update_cache();
    } else {
        $cached = get_site_transient(TWDAM_GITHUB_RELEASE_TRANSIENT);
        if (is_array($cached) && !empty($cached['version']) && !empty($cached['package'])) {
            return $cached;
        }
    }

    $response = wp_remote_get(
        'https://api.github.com/repos/' . TWDAM_GITHUB_OWNER . '/' . TWDAM_GITHUB_REPOSITORY . '/releases/latest',
        array(
            'timeout' => 10,
            'headers' => array(
                'Accept'     => 'application/vnd.github+json',
                'User-Agent' => 'WP-Migrate-Digital-Asset-Management/' . TWDAM_VERSION,
            ),
        )
    );
    if (is_wp_error($response)) {
        twdam_store_github_update_error('wp_error', 0, $response->get_error_message(), '');
        return false;
    }
    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    if (200 !== $code) {
        twdam_store_github_update_error('http_error', $code, wp_remote_retrieve_response_message($response), substr((string) $body, 0, 500));
        return false;
    }
    $data = json_decode($body, true);
    if (!is_array($data) || empty($data['tag_name'])) {
        twdam_store_github_update_error('json_error', $code, __('The latest GitHub release could not be parsed.', 'tn-wp-migrate-digital-asset-management'), '');
        return false;
    }
    $version = ltrim(sanitize_text_field($data['tag_name']), 'vV');
    $package = twdam_find_github_release_asset($data);
    if (!$version || !$package) {
        twdam_store_github_update_error('release_error', $code, __('The latest release is missing a valid version or plugin ZIP.', 'tn-wp-migrate-digital-asset-management'), '');
        return false;
    }

    $release = array(
        'version'     => $version,
        'release_url' => isset($data['html_url']) ? esc_url_raw($data['html_url']) : twdam_github_repository_url() . '/releases/latest',
        'package'     => $package,
        'body'        => isset($data['body']) ? sanitize_textarea_field($data['body']) : '',
    );
    set_site_transient(TWDAM_GITHUB_RELEASE_TRANSIENT, $release, version_compare($version, TWDAM_VERSION, '>') ? 6 * HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS);
    delete_site_transient(TWDAM_GITHUB_ERROR_TRANSIENT);

    return $release;
}

function twdam_find_github_release_asset($release_data)
{
    foreach ((array) (isset($release_data['assets']) ? $release_data['assets'] : array()) as $asset) {
        if (is_array($asset) && isset($asset['name'], $asset['browser_download_url']) && TWDAM_GITHUB_ASSET === $asset['name']) {
            return esc_url_raw($asset['browser_download_url']);
        }
    }

    return false;
}

function twdam_store_github_update_error($type, $code, $message, $body)
{
    delete_site_transient(TWDAM_GITHUB_RELEASE_TRANSIENT);
    set_site_transient(
        TWDAM_GITHUB_ERROR_TRANSIENT,
        array(
            'type' => sanitize_key($type), 'code' => absint($code), 'message' => sanitize_text_field($message),
            'body' => sanitize_textarea_field($body), 'checked_at' => time(),
        ),
        10 * MINUTE_IN_SECONDS
    );
}

function twdam_add_github_update_data($transient)
{
    if (!is_object($transient)) {
        return $transient;
    }
    $plugin_file = plugin_basename(TWDAM_PLUGIN_FILE);
    $transient->response = isset($transient->response) && is_array($transient->response) ? $transient->response : array();
    $transient->no_update = isset($transient->no_update) && is_array($transient->no_update) ? $transient->no_update : array();
    unset($transient->response[$plugin_file], $transient->no_update[$plugin_file]);
    $release = twdam_get_github_release(twdam_is_forced_update_check());
    if (!$release || !version_compare($release['version'], TWDAM_VERSION, '>')) {
        return $transient;
    }
    $transient->response[$plugin_file] = (object) array(
        'id' => twdam_github_repository_url(), 'slug' => TWDAM_PLUGIN_SLUG, 'plugin' => $plugin_file,
        'new_version' => $release['version'], 'url' => $release['release_url'], 'package' => $release['package'],
        'requires' => '5.2', 'requires_php' => '5.6',
    );

    return $transient;
}

function twdam_github_plugin_information($result, $action, $args)
{
    if ('plugin_information' !== $action || !is_object($args) || empty($args->slug) || TWDAM_PLUGIN_SLUG !== $args->slug) {
        return $result;
    }
    $release = twdam_get_github_release(false);
    if (!$release) {
        return $result;
    }

    return (object) array(
        'name' => 'WP Migrate - Digital Asset Management', 'slug' => TWDAM_PLUGIN_SLUG,
        'version' => $release['version'], 'author' => '<a href="https://techn.com.au">Techn</a>',
        'homepage' => twdam_github_repository_url(), 'download_link' => $release['package'],
        'requires' => '5.2', 'requires_php' => '5.6',
        'sections' => array(
            'description' => __('Manually reconciles non-production media references with a canonical production Media Library through WP Migrate.', 'tn-wp-migrate-digital-asset-management'),
            'changelog' => nl2br(esc_html($release['body'])),
        ),
    );
}

function twdam_add_github_plugin_row_meta($links, $plugin_file)
{
    if (plugin_basename(TWDAM_PLUGIN_FILE) !== $plugin_file || !current_user_can('update_plugins')) {
        return $links;
    }
    $plugins_url = is_multisite() ? network_admin_url('plugins.php') : admin_url('plugins.php');
    $check_url = wp_nonce_url(add_query_arg('twdam_check_updates', '1', $plugins_url), 'twdam_check_updates');
    $links[] = '<a href="' . esc_url(twdam_github_repository_url()) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('GitHub', 'tn-wp-migrate-digital-asset-management') . '</a>';
    $links[] = '<a href="' . esc_url($check_url) . '">' . esc_html__('Check for updates', 'tn-wp-migrate-digital-asset-management') . '</a>';

    return $links;
}

function twdam_handle_manual_update_check()
{
    if (!isset($_GET['twdam_check_updates'])) {
        return;
    }
    check_admin_referer('twdam_check_updates');
    if (!current_user_can('update_plugins')) {
        wp_die(esc_html__('You do not have permission to check for plugin updates.', 'tn-wp-migrate-digital-asset-management'));
    }
    twdam_clear_github_update_cache();
    delete_site_transient('update_plugins');
    wp_update_plugins();
    $plugins_url = is_multisite() ? network_admin_url('plugins.php') : admin_url('plugins.php');
    wp_safe_redirect(add_query_arg('twdam_update_check', 'complete', $plugins_url));
    exit;
}

function twdam_clear_github_cache_after_upgrade($upgrader, $options)
{
    if (!is_array($options) || empty($options['type']) || empty($options['action']) || 'plugin' !== $options['type'] || 'update' !== $options['action']) {
        return;
    }
    $plugins = isset($options['plugins']) && is_array($options['plugins']) ? $options['plugins'] : array();
    if (in_array(plugin_basename(TWDAM_PLUGIN_FILE), $plugins, true)) {
        twdam_clear_github_update_cache();
    }
}

