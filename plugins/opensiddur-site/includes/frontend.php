<?php
/**
 * Open Siddur Site Functions: Front-end asset trimming
 *
 * Removes unneeded block library CSS and dashicons for visitors;
 * allows HTML in category descriptions.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Gutenberg Block function
 */
 
//Remove Gutenberg Block Library CSS from loading on the frontend
function smartwp_remove_wp_block_library_css(){
    wp_dequeue_style( 'wp-block-library' );
    wp_dequeue_style( 'wp-block-library-theme' );
    wp_dequeue_style( 'wc-block-style' ); // Remove WooCommerce block CSS
} 
add_action( 'wp_enqueue_scripts', 'smartwp_remove_wp_block_library_css', 100 );


// Remove dashicons in frontend for unauthenticated users
add_action( 'wp_enqueue_scripts', 'bs_dequeue_dashicons' );
function bs_dequeue_dashicons() {
    if ( ! is_user_logged_in() ) {
        wp_deregister_style( 'dashicons' );
    }
}

// Allow HTML in category descriptions
add_filter('term_description', 'allow_category_html', 10, 1);
function allow_category_html($description) {
    return wp_kses_post($description); // Allow standard HTML tags
}
