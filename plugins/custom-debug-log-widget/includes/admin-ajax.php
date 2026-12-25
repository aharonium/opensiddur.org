<?php
/**
 * What the widget asks for: the state of the jobs, and the lines of one log.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Checks the request, and returns the period in seconds. */
function opensiddur_log_widget_request(): int {
	check_ajax_referer( 'opensiddur_debug_log', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
	$key = sanitize_key( wp_unslash( $_POST['period'] ?? '' ) );
	return ( OPENSIDDUR_LOG_WIDGET_PERIODS[ $key ] ?? OPENSIDDUR_LOG_WIDGET_PERIODS['2h'] )[1];
}

add_action( 'wp_ajax_opensiddur_jobs_status', function () {
	$period = opensiddur_log_widget_request();
	$now    = time();
	$jobs   = array();
	foreach ( opensiddur_log_widget_jobs() as $key => $job ) {
		$jobs[ $key ] = OpenSiddur_Job_Status::check( $job, $period, $now ) + array( 'files' => OpenSiddur_Job_Status::files( $job ) );
	}
	wp_send_json_success( array( 'now' => $now, 'jobs' => $jobs, 'extras' => OpenSiddur_Job_Status::extras( $now ), 'system' => OpenSiddur_Job_Status::system() ) );
} );

add_action( 'wp_ajax_opensiddur_jobs_log', function () {
	$period = opensiddur_log_widget_request();
	$jobs   = opensiddur_log_widget_jobs();
	// The browser names a job, never a file
	$job    = $jobs[ sanitize_key( wp_unslash( $_POST['job'] ?? '' ) ) ] ?? null;
	$log    = $job ? OpenSiddur_Log_Reader::text( (string) $job['log'], OpenSiddur_Job_Status::since( $job, $period, time() ) ) : null;
	if ( ! $log ) {
		wp_send_json_error( array( 'message' => 'That log can’t be read.' ) );
	}
	wp_send_json_success( $log );
} );
