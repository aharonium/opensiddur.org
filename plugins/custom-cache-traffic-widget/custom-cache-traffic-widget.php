<?php
/**
 * Plugin Name: Custom Cache & Traffic Widget
 * Plugin URI: https://opensiddur.org
 * Description: A Dashboard widget that shows when W3 Total Cache and Cloudflare were last emptied, what to paste into Cloudflare to clear the minified files, whether pages are really served from the page cache, how much traffic Cloudflare is stopping, and what All In One Security has recorded.
 * Version: 1.3.0
 * Requires PHP: 8.0
 * Author: Aharon Varady (for the Open Siddur Project)
 * License: LGPL-3.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const OPENSIDDUR_CACHE_WIDGET_VERSION = '1.3.0';

// How long after everything is emptied the widget says to expect extra load.
// This is a guess: change the 2 if the site settles sooner or later.
const OPENSIDDUR_CACHE_WIDGET_BUSY = 2 * HOUR_IN_SECONDS;

// How many times every page may be emptied in 24 hours before the widget says
// so. Also a guess: raise it if the warning appears on ordinary busy days.
const OPENSIDDUR_CACHE_WIDGET_OFTEN = 3;

// How many entries the History shows. The log itself keeps more, for counting.
const OPENSIDDUR_CACHE_WIDGET_SHOW = 10;

require_once __DIR__ . '/includes/class-purge-log.php';

// Purges can happen on any request (an edit, WP-Cron, WP-CLI), so this part always listens
OpenSiddur_Purge_Log::listen();

if ( is_admin() ) {
	require_once __DIR__ . '/includes/class-cache-info.php';
	require_once __DIR__ . '/includes/class-aios-info.php';
	require_once __DIR__ . '/includes/class-traffic.php';
	require_once __DIR__ . '/includes/admin-ajax.php';
}

add_action( 'wp_dashboard_setup', function () {
	if ( current_user_can( 'manage_options' ) ) {
		wp_add_dashboard_widget( 'opensiddur_cache_traffic', 'Cache &amp; Traffic', 'opensiddur_cache_widget_render' );
	}
} );

/** The widget starts empty, and the browser asks for its contents afterwards. */
function opensiddur_cache_widget_render(): void {
	?>
	<div id="os-cache" aria-live="polite">
		<div id="os-cache-body"><p>Looking…</p></div>
		<noscript><p>This widget needs JavaScript.</p></noscript>
	</div>
	<?php
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'index.php' !== $hook || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$handle = 'opensiddur-cache-widget';
	$url    = plugin_dir_url( __FILE__ ) . 'assets/';
	wp_enqueue_script( $handle, $url . 'dashboard.js', array(), filemtime( __DIR__ . '/assets/dashboard.js' ), true );
	wp_enqueue_style( $handle, $url . 'dashboard.css', array(), filemtime( __DIR__ . '/assets/dashboard.css' ) );
	wp_add_inline_script( $handle, 'window.OpenSiddurCache = ' . wp_json_encode( array(
		'nonce'   => wp_create_nonce( 'opensiddur_cache_widget' ),
		'ajaxurl' => admin_url( 'admin-ajax.php' ),
		'zone'    => wp_timezone_string(), // Settings > General > Timezone
	) ) . ';', 'before' );
} );
