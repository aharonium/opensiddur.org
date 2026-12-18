<?php
/**
 * Plugin Name: Custom Dates
 * Description: The header of opensiddur.org's date archive pages (year, month, week, day) as a [custom_dates] shortcode: links to neighbouring dates, month and day links, progress figures for the period, and thumbnails of its contributors.
 * Version: 1.11
 * Author: Aharon Varady
 * Author URI: https://github.com/aharonium/
 * Plugin URI: https://github.com/aharonium/opensiddur.org/plugins/custom-dates
 * License: LGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/lgpl-3.0.html
 * Requires PHP: 7.4
 * Requires at least: 5.3
 * Requires Plugins: opensiddur-site
 * Tested up to: 7.1
 * Tags: date archives, contributors, statistics, shortcode, WordPress plugin
 * Text Domain: custom-dates
 *
 * Note: Contributor thumbnails use the Featured Contributors plugin (featured-contributors 1.11 or later)
 * when it is active, and fall back to a list of names when it is not.
 * Acknowledgment: Written with the help of Claude by Anthropic.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'CDATES_VERSION', '1.11' );
define( 'CDATES_DIR', plugin_dir_path( __FILE__ ) );

require_once CDATES_DIR . 'includes/data.php';
require_once CDATES_DIR . 'includes/render.php';

add_action( 'wp_enqueue_scripts', function () {
    wp_register_style( 'custom-dates', plugin_dir_url( __FILE__ ) . 'css/custom-dates.css', array(), CDATES_VERSION );
    wp_register_script( 'custom-dates', plugin_dir_url( __FILE__ ) . 'js/custom-dates.js', array(), CDATES_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
    if ( is_date() ) {
        wp_enqueue_style( 'custom-dates' );
    }
} );

register_deactivation_hook( __FILE__, 'cdates_flush_index' );
