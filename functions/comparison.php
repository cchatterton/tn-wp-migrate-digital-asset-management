<?php

if (!defined('ABSPATH')) {
    exit;
}

function twdam_local_upload_bases()
{
    $uploads = wp_get_upload_dir();
    $base = isset($uploads['baseurl']) ? untrailingslashit($uploads['baseurl']) : '';
    if (!$base) {
        return array();
    }
    $bases = array($base);
    if (0 === strpos($base, 'https://')) {
        $bases[] = 'http://' . substr($base, 8);
    } elseif (0 === strpos($base, 'http://')) {
        $bases[] = 'https://' . substr($base, 7);
    }

    return array_values(array_unique($bases));
}

function twdam_find_value_references($value, $catalogue, $upload_bases = null)
{
    $references = array('mapped' => array(), 'unresolved' => array());
    if (!is_string($value) || '' === $value) {
        return $references;
    }
    $upload_bases = null === $upload_bases ? twdam_local_upload_bases() : (array) $upload_bases;
    foreach ($upload_bases as $base) {
        if (!$base || false === stripos($value, $base . '/')) {
            continue;
        }
        $pattern = '~' . preg_quote($base, '~') . '/([^\s"\'<>\)\]]+)~i';
        if (!preg_match_all($pattern, $value, $matches, PREG_SET_ORDER)) {
            continue;
        }
        foreach ($matches as $match) {
            $raw_parts = preg_split('/[?#]/', $match[1], 2);
            $path = twdam_normalize_asset_path(rawurldecode(html_entity_decode($raw_parts[0], ENT_QUOTES, 'UTF-8')));
            if (!$path) {
                continue;
            }
            $record = array('current_url' => $match[0], 'path' => $path);
            if (!empty($catalogue['paths'][$path])) {
                $mapping = $catalogue['paths'][$path];
                $suffix = substr($match[1], strlen($raw_parts[0]));
                $record['production_url'] = $mapping['url'] . $suffix;
                $record['asset_id'] = $mapping['asset_id'];
                $references['mapped'][$match[0]] = $record;
            } else {
                $references['unresolved'][$match[0]] = $record;
            }
        }
    }

    return $references;
}

function twdam_rewrite_value($value, $catalogue, &$replacement_count, $upload_bases = null)
{
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = twdam_rewrite_value($item, $catalogue, $replacement_count, $upload_bases);
        }
        return $value;
    }
    if (!is_string($value)) {
        return $value;
    }

    $references = twdam_find_value_references($value, $catalogue, $upload_bases);
    foreach ($references['mapped'] as $reference) {
        $occurrences = 0;
        $value = str_replace($reference['current_url'], $reference['production_url'], $value, $occurrences);
        $replacement_count += $occurrences;
    }

    return $value;
}

function twdam_content_rows()
{
    global $wpdb;

    return $wpdb->get_results(
        "SELECT ID, post_title, post_type, post_content, post_excerpt
        FROM {$wpdb->posts}
        WHERE post_status NOT IN ('auto-draft','trash','inherit')
        AND post_type NOT IN ('attachment','revision')
        ORDER BY ID ASC
        LIMIT 5001",
        ARRAY_A
    );
}

function twdam_candidate_meta_rows()
{
    global $wpdb;

    $uploads = wp_get_upload_dir();
    $uploads_path = isset($uploads['baseurl']) ? wp_parse_url($uploads['baseurl'], PHP_URL_PATH) : '';
    if (!$uploads_path) {
        return array();
    }
    $like = '%' . $wpdb->esc_like(untrailingslashit($uploads_path) . '/') . '%';

    return $wpdb->get_results(
        $wpdb->prepare(
            "SELECT pm.meta_id, pm.post_id, pm.meta_key, pm.meta_value, p.post_title, p.post_type
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_value LIKE %s
            AND pm.meta_key NOT IN ('_wp_attached_file','_wp_attachment_metadata','_thumbnail_id')
            ORDER BY pm.meta_id ASC
            LIMIT 10001",
            $like
        ),
        ARRAY_A
    );
}

function twdam_featured_materialization_candidates($catalogue)
{
    global $wpdb;

    $rows = $wpdb->get_results(
        "SELECT pm.post_id, pm.meta_value AS attachment_id, p.post_title
        FROM {$wpdb->postmeta} pm
        INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
        WHERE pm.meta_key = '_thumbnail_id'
        ORDER BY pm.post_id ASC
        LIMIT 5001",
        ARRAY_A
    );
    $candidates = array();
    foreach ((array) $rows as $row) {
        $attachment_id = absint($row['attachment_id']);
        $path = twdam_normalize_asset_path(get_post_meta($attachment_id, '_wp_attached_file', true));
        if (!$path || empty($catalogue['paths'][$path])) {
            continue;
        }
        $file = get_attached_file($attachment_id, true);
        if ($file && file_exists($file)) {
            continue;
        }
        $mapping = $catalogue['paths'][$path];
        $asset = isset($catalogue['assets'][$mapping['asset_id']]) ? $catalogue['assets'][$mapping['asset_id']] : array();
        $candidates[$attachment_id] = array(
            'post_id'       => absint($row['post_id']),
            'post_title'    => sanitize_text_field($row['post_title']),
            'attachment_id' => $attachment_id,
            'path'          => $path,
            'asset_id'      => $mapping['asset_id'],
            'production_url' => isset($asset['url']) ? $asset['url'] : $mapping['url'],
            'title'         => isset($asset['title']) ? $asset['title'] : '',
            'alt'           => isset($asset['alt']) ? $asset['alt'] : '',
        );
    }

    return array_values($candidates);
}

function twdam_compare_with_production($catalogue)
{
    $remappable = array();
    $unresolved = array();
    $content_rows = twdam_content_rows();
    $content_truncated = count($content_rows) > 5000;
    $content_rows = array_slice($content_rows, 0, 5000);

    foreach ($content_rows as $row) {
        foreach (array('post_content', 'post_excerpt') as $field) {
            $references = twdam_find_value_references($row[$field], $catalogue);
            foreach ($references['mapped'] as $reference) {
                $remappable[] = array_merge($reference, array(
                    'record_id' => absint($row['ID']), 'record_title' => $row['post_title'], 'location' => $field,
                ));
            }
            foreach ($references['unresolved'] as $reference) {
                $unresolved[] = array_merge($reference, array(
                    'record_id' => absint($row['ID']), 'record_title' => $row['post_title'], 'location' => $field,
                ));
            }
        }
    }

    $meta_rows = twdam_candidate_meta_rows();
    $meta_truncated = count($meta_rows) > 10000;
    $meta_rows = array_slice($meta_rows, 0, 10000);
    foreach ($meta_rows as $row) {
        $decoded = maybe_unserialize($row['meta_value']);
        $references = twdam_find_references_recursively($decoded, $catalogue);
        foreach ($references['mapped'] as $reference) {
            $remappable[] = array_merge($reference, array(
                'record_id' => absint($row['post_id']), 'record_title' => $row['post_title'], 'location' => 'meta:' . $row['meta_key'],
            ));
        }
        foreach ($references['unresolved'] as $reference) {
            $unresolved[] = array_merge($reference, array(
                'record_id' => absint($row['post_id']), 'record_title' => $row['post_title'], 'location' => 'meta:' . $row['meta_key'],
            ));
        }
    }

    $local_catalogue = twdam_build_local_catalogue();
    $local_only = array();
    foreach ($local_catalogue['assets'] as $asset) {
        if (empty($catalogue['paths'][$asset['path']])) {
            $local_only[] = $asset;
        }
    }
    $featured = twdam_featured_materialization_candidates($catalogue);

    return array(
        'summary' => array(
            'remappable'       => count($remappable),
            'featured_missing' => count($featured),
            'unresolved'       => count($unresolved),
            'local_only'       => count($local_only),
            'in_sync'          => 0 === count($remappable) && 0 === count($featured),
            'truncated'        => $content_truncated || $meta_truncated || !empty($catalogue['truncated']),
        ),
        'remappable' => array_slice($remappable, 0, 250),
        'featured'   => array_slice($featured, 0, 250),
        'unresolved' => array_slice($unresolved, 0, 250),
        'local_only' => array_slice($local_only, 0, 250),
    );
}

function twdam_find_references_recursively($value, $catalogue)
{
    $found = array('mapped' => array(), 'unresolved' => array());
    if (is_array($value)) {
        foreach ($value as $item) {
            $child = twdam_find_references_recursively($item, $catalogue);
            $found['mapped'] = array_merge($found['mapped'], array_values($child['mapped']));
            $found['unresolved'] = array_merge($found['unresolved'], array_values($child['unresolved']));
        }
    } elseif (is_string($value)) {
        $child = twdam_find_value_references($value, $catalogue);
        $found['mapped'] = array_values($child['mapped']);
        $found['unresolved'] = array_values($child['unresolved']);
    }

    return $found;
}

function twdam_materialize_featured_attachment($candidate, $catalogue)
{
    $attachment_id = absint($candidate['attachment_id']);
    $path = twdam_normalize_asset_path($candidate['path']);
    $production_url = esc_url_raw($candidate['production_url']);
    $production_host = wp_parse_url($catalogue['uploads_url'], PHP_URL_HOST);
    if (!$attachment_id || !$path || !$production_url || $production_host !== wp_parse_url($production_url, PHP_URL_HOST)) {
        return new WP_Error('twdam_invalid_featured_asset', __('A featured image has an invalid production source.', 'tn-wp-migrate-digital-asset-management'));
    }

    $uploads = wp_get_upload_dir();
    $destination = trailingslashit($uploads['basedir']) . $path;
    $base_real = realpath($uploads['basedir']);
    $destination_directory = dirname($destination);
    if (!$base_real || (!is_dir($destination_directory) && !wp_mkdir_p($destination_directory))) {
        return new WP_Error('twdam_upload_directory', __('The local uploads directory could not be created.', 'tn-wp-migrate-digital-asset-management'));
    }
    $directory_real = realpath($destination_directory);
    if (!$directory_real || ($directory_real !== $base_real && 0 !== strpos($directory_real, trailingslashit($base_real)))) {
        return new WP_Error('twdam_upload_path', __('The featured image destination is outside the uploads directory.', 'tn-wp-migrate-digital-asset-management'));
    }

    require_once ABSPATH . 'wp-admin/includes/file.php';
    require_once ABSPATH . 'wp-admin/includes/image.php';
    $temporary_file = download_url($production_url, 60);
    if (is_wp_error($temporary_file)) {
        return $temporary_file;
    }
    $file_size = filesize($temporary_file);
    $checked = wp_check_filetype_and_ext($temporary_file, basename($path));
    if (!$file_size || $file_size > 50 * MB_IN_BYTES || empty($checked['type']) || 0 !== strpos($checked['type'], 'image/')) {
        wp_delete_file($temporary_file);
        return new WP_Error('twdam_invalid_image', __('The production featured image failed file validation.', 'tn-wp-migrate-digital-asset-management'));
    }
    if (!copy($temporary_file, $destination)) {
        wp_delete_file($temporary_file);
        return new WP_Error('twdam_copy_failed', __('The production featured image could not be copied locally.', 'tn-wp-migrate-digital-asset-management'));
    }
    wp_delete_file($temporary_file);
    wp_update_post(array('ID' => $attachment_id, 'post_mime_type' => $checked['type']));
    update_post_meta($attachment_id, '_twdam_asset_id', sanitize_text_field($candidate['asset_id']));
    update_post_meta($attachment_id, '_twdam_origin_url', $production_url);
    if ('' !== $candidate['alt']) {
        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($candidate['alt']));
    }
    $metadata = wp_generate_attachment_metadata($attachment_id, $destination);
    if (is_array($metadata)) {
        wp_update_attachment_metadata($attachment_id, $metadata);
    }

    return true;
}

function twdam_run_resync($catalogue)
{
    global $wpdb;

    twdam_prepare_long_running_operation();
    $result = array('references_remapped' => 0, 'featured_materialized' => 0, 'errors' => array());
    $content_rows = array_slice(twdam_content_rows(), 0, 5000);
    foreach ($content_rows as $row) {
        $updates = array();
        foreach (array('post_content', 'post_excerpt') as $field) {
            $count = 0;
            $rewritten = twdam_rewrite_value($row[$field], $catalogue, $count);
            if ($count > 0 && $rewritten !== $row[$field]) {
                $updates[$field] = $rewritten;
                $result['references_remapped'] += $count;
            }
        }
        if ($updates) {
            $updates['ID'] = absint($row['ID']);
            $updated = wp_update_post(wp_slash($updates), true);
            if (is_wp_error($updated)) {
                $result['errors'][] = $updated->get_error_message();
            }
        }
    }

    foreach (array_slice(twdam_candidate_meta_rows(), 0, 10000) as $row) {
        $value = maybe_unserialize($row['meta_value']);
        $count = 0;
        $rewritten = twdam_rewrite_value($value, $catalogue, $count);
        if ($count > 0 && $rewritten !== $value) {
            $updated = update_metadata_by_mid('post', absint($row['meta_id']), $rewritten, $row['meta_key']);
            if ($updated) {
                $result['references_remapped'] += $count;
            } else {
                $result['errors'][] = sprintf(__('Post meta %d could not be updated.', 'tn-wp-migrate-digital-asset-management'), absint($row['meta_id']));
            }
        }
    }

    foreach (twdam_featured_materialization_candidates($catalogue) as $candidate) {
        $materialized = twdam_materialize_featured_attachment($candidate, $catalogue);
        if (is_wp_error($materialized)) {
            $result['errors'][] = $materialized->get_error_message();
        } else {
            $result['featured_materialized']++;
        }
    }

    $result['errors'] = array_values(array_unique($result['errors']));

    return $result;
}
