<?php
/**
 * Plugin Name: Open Siddur Site Functions
 * Description: Site features for opensiddur.org that used to live in the Atahualpa theme's functions.php: post exports, site JSON data files, user taxonomies, Languages & Scripts, query filters, SEO, and search tweaks. Several Open Siddur custom plugins depend on it.
 * Version: 1.13.0
 * Author: Aharon Varady
 * Author URI: https://github.com/aharonium/
 * Plugin URI: https://github.com/aharonium/opensiddur.org/tree/master/plugins/opensiddur-site
 * License: LGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/lgpl-3.0.html
 * Requires PHP: 7.4
 * Requires at least: 5.2
 * Text Domain: opensiddur-site
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Other plugins can check for this constant before relying on these functions.
define( 'OPENSIDDUR_SITE_VERSION', '1.13.0' );
define( 'OPENSIDDUR_SITE_DIR', plugin_dir_path( __FILE__ ) );

require_once OPENSIDDUR_SITE_DIR . 'includes/helpers.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/exports.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/json-data.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/json-regenerate.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/json-backups.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/title-markers.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/resource-types.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/editions.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/resource-index.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/resource-outline.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/original-source.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/user-taxonomies.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/post-metadata.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/post-dates.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/languages-scripts.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/queries.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/list-sort.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/seo.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/search.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/integrations.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/frontend.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/trop.php';
require_once OPENSIDDUR_SITE_DIR . 'includes/admin.php';
