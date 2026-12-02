<?php
/**
 * Open Siddur Site Functions: Admin tweaks
 *
 * Default admin color scheme for new users; more memory for WordPress exports.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function set_default_admin_color($user_id) {
	$args = array(
		'ID' => $user_id,
		'admin_color' => 'Coffee'
	);
	wp_update_user( $args );
}
add_action('user_register', 'set_default_admin_color');


/*
function style_tool_bar() {
    echo '
    <style type="text/css">
	#wpadminbar {
		background: #DDDDDD;
	}
    </style>';
}
add_action( 'admin_head', 'style_tool_bar' );
add_action( 'wp_head', 'style_tool_bar' );

function remove_toolbar_items($wp_adminbar) {
  $wp_adminbar->remove_node('wpseo-menu');
}

add_action('admin_bar_menu', 'remove_toolbar_items', 999);
*/


/** 
* Dynamically increase allowed memory limit for export. 
* 
*/ 
function my_export_wp() { 
  ini_set('memory_limit', '4096M'); 
} 
add_action('export_wp', 'my_export_wp');
