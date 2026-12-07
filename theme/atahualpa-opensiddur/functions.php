<?php
/**
 * Atahualpa – Open Siddur child theme
 *
 * WordPress loads this file before the parent theme's functions.php. The
 * parent defines its helper functions only if they don't exist yet, so the
 * versions in inc/ replace Atahualpa's own.
 *
 * Site features that don't depend on the theme (exports, JSON data files,
 * taxonomies, SEO, search) live in the "Open Siddur Site Functions" plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'ATAHUALPA_OPENSIDDUR_DIR', get_stylesheet_directory() . '/' );

require_once ATAHUALPA_OPENSIDDUR_DIR . 'inc/post-parts.php';
require_once ATAHUALPA_OPENSIDDUR_DIR . 'inc/postinfo.php';
require_once ATAHUALPA_OPENSIDDUR_DIR . 'inc/menu.php';
require_once ATAHUALPA_OPENSIDDUR_DIR . 'inc/footer.php';
require_once ATAHUALPA_OPENSIDDUR_DIR . 'inc/load-more.php';
require_once ATAHUALPA_OPENSIDDUR_DIR . 'inc/template-parts.php'; // shared by archive.php, singular.php, index.php

// The template helpers add stylesheet hooks. Load them once the parent theme
// has registered its own hooks, so stylesheets keep the order they had when
// all of this lived in the parent's functions.php.
add_action( 'after_setup_theme', function () {
    require_once ATAHUALPA_OPENSIDDUR_DIR . 'inc/template-helpers.php';
}, 0 );

/*
 * Carry over the settings WordPress keeps separately for each theme
 * (Customizer settings and Additional CSS) from the theme this one replaces,
 * the original "atahualpa" folder. Menus and widgets WordPress maps itself.
 *
 * - Until this theme has settings of its own, it reads the old theme's, so the
 *   Live Preview shows the site as it really is.
 * - On activation, the old Additional CSS is copied, so it can be edited here.
 */
define( 'ATAHUALPA_OPENSIDDUR_PREVIOUS_THEME', 'atahualpa' );

add_filter( 'default_option_theme_mods_atahualpa-opensiddur', function ( $default ) {
    $previous = get_option( 'theme_mods_' . ATAHUALPA_OPENSIDDUR_PREVIOUS_THEME );
    if ( ! is_array( $previous ) ) {
        return $default;
    }
    unset( $previous['custom_css_post_id'] ); // that post belongs to the old theme
    return $previous;
} );

function atahualpa_opensiddur_previous_custom_css() {
    $post = wp_get_custom_css_post( ATAHUALPA_OPENSIDDUR_PREVIOUS_THEME );
    return $post ? (string) $post->post_content : '';
}

add_filter( 'wp_get_custom_css', function ( $css, $stylesheet ) {
    if ( 'atahualpa-opensiddur' === $stylesheet && '' === trim( (string) $css ) && ! wp_get_custom_css_post( $stylesheet ) ) {
        $css = atahualpa_opensiddur_previous_custom_css();
    }
    return $css;
}, 10, 2 );

add_action( 'after_switch_theme', function () {
    if ( 'atahualpa-opensiddur' !== get_stylesheet() || wp_get_custom_css_post( 'atahualpa-opensiddur' ) ) {
        return;
    }
    $css = atahualpa_opensiddur_previous_custom_css();
    if ( '' !== trim( $css ) ) {
        wp_update_custom_css_post( $css, array( 'stylesheet' => 'atahualpa-opensiddur' ) );
    }
} );
