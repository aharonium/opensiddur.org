<?php
/**
 * Plugin Name:       Open Siddur Project Tasks
 * Description:       A public request form, an admin-managed task queue, and a [opensiddur_tasks] list shortcode. Data is kept in JSON files (requests.json private, tasks.json public-safe) instead of the database.
 * Version:           0.5.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Open Siddur Project
 * License:           LGPL-3.0-or-later
 * Text Domain:       opensiddur-tasks
 */

defined( 'ABSPATH' ) || exit;

define( 'OST_VERSION', '0.5.0' );
define( 'OST_FILE', __FILE__ );
define( 'OST_DIR', plugin_dir_path( __FILE__ ) );
define( 'OST_URL', plugin_dir_url( __FILE__ ) );

require_once OST_DIR . 'includes/class-ost-store.php';
require_once OST_DIR . 'includes/class-ost-frontend.php';
require_once OST_DIR . 'includes/class-ost-github.php';

OST_Frontend::init();
OST_GitHub::init();

if ( is_admin() ) {
	require_once OST_DIR . 'includes/class-ost-tasks-table.php';
	require_once OST_DIR . 'includes/class-ost-requests-table.php';
	require_once OST_DIR . 'includes/class-ost-admin.php';
	OST_Admin::init();
}

register_activation_hook( __FILE__, array( 'OST_Store', 'ensure_dir' ) );
register_deactivation_hook( __FILE__, array( 'OST_GitHub', 'unschedule' ) );
