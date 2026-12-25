<?php
/**
 * Plugin Name: Custom Wordpress Debug Log Widget
 * Plugin URI: https://opensiddur.org
 * Description: A Dashboard widget that shows at a glance whether the site's scheduled jobs (WP-Cron, the nightly JSON backup, the weekly digest) have been running as expected, with the log lines for each a click away.
 * Version: 2.1.1
 * Requires PHP: 8.0
 * Author: Aharon Varady (for the Open Siddur Project)
 * License: LGPL-3.0+
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-log-reader.php';
require_once __DIR__ . '/includes/class-job-status.php';
require_once __DIR__ . '/includes/admin-ajax.php';

const OPENSIDDUR_LOG_WIDGET_PERIODS = array(
	'2h'  => array( 'Last 2 hours', 2 * HOUR_IN_SECONDS ),
	'6h'  => array( 'Last 6 hours', 6 * HOUR_IN_SECONDS ),
	'12h' => array( 'Last 12 hours', 12 * HOUR_IN_SECONDS ),
	'1d'  => array( 'Last day', DAY_IN_SECONDS ),
	'1w'  => array( 'Last week', WEEK_IN_SECONDS ),
);

/** Path of the active WordPress debug log, or '' if there is none. */
function opensiddur_log_widget_debug_log(): string {
	if ( ! defined( 'WP_DEBUG_LOG' ) || ! WP_DEBUG_LOG ) {
		return '';
	}
	// Either true (the default place) or a path
	return is_string( WP_DEBUG_LOG ) ? WP_DEBUG_LOG : WP_CONTENT_DIR . '/debug.log';
}

/**
 * The jobs to watch. All times are the server clock's (UTC), as in cPanel's
 * Cron Jobs. The other logs are looked for in the debug log's folder.
 *
 *   log      the log file
 *   every    seconds between starts, for a job that runs all day; or
 *   at       'HH:MM', for a job that runs once a day, and
 *   weekday  1 (Monday) to 7 (Sunday), if it runs once a week
 *   grace    seconds after a start is due before it counts as missed
 *   longest  seconds a run may go without a result before it counts as stopped
 *   silent   seconds a run may go without writing to its log, if nothing else
 *            writes to that log
 *
 *   script   the script that cron runs. Its own LOG, LOCK and STATE settings are
 *            read from it, so the widget shows the files really in use
 *
 * To add or change a job, use the 'opensiddur_log_widget_jobs' filter.
 */
function opensiddur_log_widget_jobs(): array {
	$debug  = opensiddur_log_widget_debug_log();
	$folder = $debug ? dirname( $debug ) : '';
	$bin    = dirname( $folder ) . '/bin'; // logs/ and bin/ stand side by side in the account's home folder

	return (array) apply_filters( 'opensiddur_log_widget_jobs', array(
		'wp-cron' => array(
			'name'    => 'WP-Cron',
			'when'    => 'every 5 minutes',
			'log'     => $debug,
			'script'  => $bin . '/opensiddur.org-run-wp-cron.sh',
			'every'   => 5 * MINUTE_IN_SECONDS,
			'grace'   => 15 * MINUTE_IN_SECONDS,
			'longest' => 3 * HOUR_IN_SECONDS,
		),
		'json-sync' => array(
			'name'    => 'JSON backup to GitHub',
			'when'    => 'daily',
			'log'     => $folder . '/json-sync.log',
			'script'  => $bin . '/sync-json-to-github.sh',
			'at'      => '08:17',
			'grace'   => 30 * MINUTE_IN_SECONDS,
			'longest' => 5 * HOUR_IN_SECONDS,
			'silent'  => 45 * MINUTE_IN_SECONDS,
		),
		'weekly-digest' => array(
			'name'    => 'Weekly digest feed',
			'when'    => 'weekly',
			'log'     => $folder . '/weekly-digest.log',
			'script'  => $bin . '/sync-weekly-digest-to-github.sh',
			'at'      => '07:47',
			'weekday' => 5,
			'grace'   => 30 * MINUTE_IN_SECONDS,
			'longest' => 90 * MINUTE_IN_SECONDS,
		),
	) );
}

add_action( 'wp_dashboard_setup', function () {
	if ( current_user_can( 'manage_options' ) ) {
		// The same ID as in version 1, so the widget keeps its place
		wp_add_dashboard_widget( 'opensiddur_debug_log', 'Scheduled Jobs', 'opensiddur_log_widget_render' );
	}
} );

/**
 * The widget starts empty, and the browser asks for its contents afterwards,
 * so reading the logs never holds up the Dashboard.
 */
function opensiddur_log_widget_render(): void {
	?>
	<div id="os-jobs" aria-live="polite">
		<p class="os-jobs-bar">
			<label for="os-jobs-period" class="screen-reader-text">Period</label>
			<select id="os-jobs-period">
				<?php foreach ( OPENSIDDUR_LOG_WIDGET_PERIODS as $key => $p ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $p[0] ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button" id="os-jobs-refresh">Refresh</button>
		</p>
		<div id="os-jobs-body"><p>Reading the logs…</p></div>
		<noscript><p>This widget needs JavaScript.</p></noscript>
	</div>
	<?php
}

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	if ( 'index.php' !== $hook || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$handle = 'opensiddur-debug-log-dashboard';
	$url    = plugin_dir_url( __FILE__ ) . 'assets/';
	wp_enqueue_script( $handle, $url . 'dashboard.js', array(), filemtime( __DIR__ . '/assets/dashboard.js' ), true );
	wp_enqueue_style( $handle, $url . 'dashboard.css', array(), filemtime( __DIR__ . '/assets/dashboard.css' ) );
	wp_add_inline_script( $handle, 'window.OpenSiddurJobs = ' . wp_json_encode( array(
		'nonce'   => wp_create_nonce( 'opensiddur_debug_log' ),
		'ajaxurl' => admin_url( 'admin-ajax.php' ),
		'zone'    => wp_timezone_string(), // Settings > General > Timezone
	) ) . ';', 'before' );
} );
