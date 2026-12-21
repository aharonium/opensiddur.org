<?php
/**
 * Plugin Name: Custom RSS Digest
 * Description: Builds the weekly digest feed (weekly-digest.xml) of resources published on opensiddur.org in the past seven days, with featured-image thumbnails beside each title and excerpt, and links for the coming days in the civil, Jewish and Islamic calendars. A Friday cron job publishes it to GitHub for the RSS-to-email service.
 * Version: 1.2
 * Author: Aharon Varady
 * Author URI: https://github.com/aharonium/
 * Plugin URI: https://github.com/aharonium/opensiddur.org/tree/master/plugins/custom-rss-digest
 * License: LGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/lgpl-3.0.html
 * Requires PHP: 7.4
 * Requires at least: 5.3
 * Tested up to: 7.1
 * Tags: rss, email digest, newsletter, feed, WordPress plugin
 * Text Domain: custom-rss-digest
 *
 * Acknowledgment: Written with the help of Claude by Anthropic.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'CRD_VERSION', '1.2' );
define( 'CRD_DIR', plugin_dir_path( __FILE__ ) );

require_once CRD_DIR . 'includes/settings.php';
require_once CRD_DIR . 'includes/calendar.php';
require_once CRD_DIR . 'includes/build.php';
require_once CRD_DIR . 'includes/admin.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    require_once CRD_DIR . 'includes/cli.php';
}
