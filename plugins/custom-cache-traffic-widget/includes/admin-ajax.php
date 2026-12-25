<?php
/**
 * What the widget asks for.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function opensiddur_cache_widget_request(): void {
	check_ajax_referer( 'opensiddur_cache_widget', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
	}
}

add_action( 'wp_ajax_opensiddur_cache_status', function () {
	opensiddur_cache_widget_request();
	$now = time();
	wp_send_json_success( array( 'now' => $now, 'cache' => OpenSiddur_Cache_Info::status( $now ), 'aios' => OpenSiddur_AIOS_Info::status( $now ), 'tests' => array_keys( OpenSiddur_Cache_Info::test_pages() ) ) );
} );

add_action( 'wp_ajax_opensiddur_cache_done', function () {
	opensiddur_cache_widget_request();
	OpenSiddur_Purge_Log::mark_done();
	wp_send_json_success();
} );

// The browser names a kind of page, never an address
add_action( 'wp_ajax_opensiddur_cache_test', function () {
	opensiddur_cache_widget_request();
	$result = OpenSiddur_Cache_Info::test( sanitize_key( wp_unslash( $_POST['page'] ?? '' ) ) );
	$result ? wp_send_json_success( $result ) : wp_send_json_error( array( 'message' => 'There is no such page to test.' ) );
} );
