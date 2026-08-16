<?php

if (!defined('ABSPATH')) {
    exit;
}
?>
<div class="wrap twdam-admin-wrap">
    <h1><?php esc_html_e('WP Migrate - Digital Asset Management', 'tn-wp-migrate-digital-asset-management'); ?></h1>

    <?php if ($is_production) : ?>
        <div class="twdam-card">
            <h2><?php esc_html_e('Production DAM provider', 'tn-wp-migrate-digital-asset-management'); ?></h2>
            <p><?php esc_html_e('This site is the canonical production Digital Asset Management provider. Authenticated non-production sites can read its catalogue through WP Migrate.', 'tn-wp-migrate-digital-asset-management'); ?></p>
            <dl class="twdam-status-list">
                <div><dt><?php esc_html_e('Environment', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo esc_html(twdam_environment_type()); ?></dd></div>
                <div><dt><?php esc_html_e('Plugin version', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo esc_html(TWDAM_VERSION); ?></dd></div>
                <div><dt><?php esc_html_e('Protocol', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo esc_html(TWDAM_PROTOCOL_VERSION); ?></dd></div>
                <div><dt><?php esc_html_e('Indexed images', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo esc_html(number_format_i18n($provider_image_count)); ?></dd></div>
            </dl>
            <?php if ($provider_image_count > 5000) : ?>
                <div class="notice notice-warning inline"><p><?php esc_html_e('The catalogue exceeds the current 5,000-image MVP limit.', 'tn-wp-migrate-digital-asset-management'); ?></p></div>
            <?php endif; ?>
        </div>
    <?php else : ?>
        <div class="twdam-card">
            <h2><?php esc_html_e('Production connection', 'tn-wp-migrate-digital-asset-management'); ?></h2>
            <p><?php esc_html_e('Enter the Connection Info from the production destination. Save and Connect validates both Push and Pull before starting the comparison wizard.', 'tn-wp-migrate-digital-asset-management'); ?></p>
            <form id="twdam-connection-form">
                <label for="twdam-connection-info"><strong><?php esc_html_e('PROD WP Migrate Connection Info', 'tn-wp-migrate-digital-asset-management'); ?></strong></label>
                <textarea id="twdam-connection-info" name="connection_info" rows="4" class="large-text code" required><?php echo esc_textarea($settings['connection_info']); ?></textarea>
                <label for="twdam-production-blog-id"><strong><?php esc_html_e('PROD subsite ID', 'tn-wp-migrate-digital-asset-management'); ?></strong> <span class="description"><?php esc_html_e('(optional)', 'tn-wp-migrate-digital-asset-management'); ?></span></label>
                <input id="twdam-production-blog-id" name="production_blog_id" type="number" min="0" step="1" value="<?php echo esc_attr($settings['production_blog_id']); ?>">
                <p><button type="submit" class="button button-primary" id="twdam-save-connect"><?php esc_html_e('Save and Connect', 'tn-wp-migrate-digital-asset-management'); ?></button></p>
            </form>
        </div>

        <div class="twdam-card" id="twdam-status-card">
            <div class="twdam-card-heading">
                <h2><?php esc_html_e('DAM status', 'tn-wp-migrate-digital-asset-management'); ?></h2>
                <div class="twdam-actions">
                    <button type="button" class="button" id="twdam-check" <?php disabled(empty($settings['connection_info'])); ?>><?php esc_html_e('Check for Differences', 'tn-wp-migrate-digital-asset-management'); ?></button>
                    <button type="button" class="button button-primary" id="twdam-resync" <?php disabled(empty($settings['connection_info'])); ?>><?php esc_html_e('Resync with PROD', 'tn-wp-migrate-digital-asset-management'); ?></button>
                </div>
            </div>
            <dl class="twdam-status-list" id="twdam-connection-status">
                <div><dt><?php esc_html_e('Production', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo $settings['production_url'] ? esc_html($settings['production_url']) : esc_html__('Not connected', 'tn-wp-migrate-digital-asset-management'); ?></dd></div>
                <div><dt><?php esc_html_e('Last checked', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo $settings['last_checked'] ? esc_html($settings['last_checked']) : '—'; ?></dd></div>
                <div><dt><?php esc_html_e('Last resynced', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo $settings['last_resynced'] ? esc_html($settings['last_resynced']) : '—'; ?></dd></div>
                <div><dt><?php esc_html_e('Cached PROD images', 'tn-wp-migrate-digital-asset-management'); ?></dt><dd><?php echo esc_html(number_format_i18n(isset($catalogue['total']) ? $catalogue['total'] : 0)); ?></dd></div>
            </dl>
            <div id="twdam-message" class="twdam-message" role="status" aria-live="polite"></div>
        </div>

        <div id="twdam-results" hidden>
            <div id="twdam-summary" class="twdam-summary"></div>
            <div id="twdam-result-groups"></div>
        </div>
    <?php endif; ?>
</div>
