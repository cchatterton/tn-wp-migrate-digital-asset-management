<?php
/**
 * Plugin Name: WP Migrate - Digital Asset Management
 * Description: Reconciles non-production WordPress media references with a canonical production Media Library through WP Migrate.
 * Version: 0.1.1
 * Requires at least: 7.0
 * Requires PHP: 7.4
 * Update URI: https://github.com/cchatterton/tn-wp-migrate-digital-asset-management
 * Author: Techn
 * Author URI: https://techn.com.au
 * Techn Controller API: 1
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: tn-wp-migrate-digital-asset-management
 */

if (!defined('ABSPATH')) {
    exit;
}

define('TWDAM_VERSION', '0.1.1');
define('TWDAM_PROTOCOL_VERSION', '1');
define('TWDAM_PLUGIN_FILE', __FILE__);
define('TWDAM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('TWDAM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('TWDAM_PLUGIN_SLUG', 'tn-wp-migrate-digital-asset-management');
define('TWDAM_PAGE_SLUG', 'tn-wp-migrate-digital-asset-management');
define('TWDAM_SETTINGS_OPTION', 'twdam_settings');
define('TWDAM_CATALOGUE_OPTION', 'twdam_production_catalogue');
define('TWDAM_GITHUB_OWNER', 'cchatterton');
define('TWDAM_GITHUB_REPOSITORY', 'tn-wp-migrate-digital-asset-management');
define('TWDAM_GITHUB_ASSET', 'tn-wp-migrate-digital-asset-management.zip');
define('TWDAM_GITHUB_RELEASE_TRANSIENT', 'twdam_github_latest_release');
define('TWDAM_GITHUB_ERROR_TRANSIENT', 'twdam_github_latest_release_error');

require_once TWDAM_PLUGIN_DIR . 'functions/helpers.php';
require_once TWDAM_PLUGIN_DIR . 'functions/catalogue.php';
require_once TWDAM_PLUGIN_DIR . 'functions/comparison.php';
require_once TWDAM_PLUGIN_DIR . 'functions/ajax.php';
require_once TWDAM_PLUGIN_DIR . 'functions/admin.php';
require_once TWDAM_PLUGIN_DIR . 'functions/assets.php';
require_once TWDAM_PLUGIN_DIR . 'functions/setup.php';


require_once __DIR__ . '/functions/controller-client.php';
tnuc_client_register(__FILE__, 'tn-wp-migrate-digital-asset-management');
