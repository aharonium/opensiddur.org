<?php
/**
 * "Load more" for lists of posts (category, tag, date, author and search pages).
 *
 * How it works: the templates mark the list of posts with
 * atahualpa_opensiddur_loadmore_open() / _close(), and wrap the pagination
 * below the list with atahualpa_opensiddur_loadmore_pager(). js/load-more.js
 * then hides that pagination and shows a "Load more" button. Each click
 * fetches the ordinary next page (/page/2/, /page/3/ …, with the same
 * ?order=, ?taag=, ?col= … filters) and appends its posts to the list.
 *
 * Because it loads the real next page, every filter and sort that already
 * works through pre_get_posts keeps working, and visitors without
 * JavaScript, and search engines, still get the normal page links.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * How further pages load: 'button' (a "Load more" button each time) or
 * 'auto' (after the first click, the next page loads by itself as the reader
 * nears the end of the list). 'button' keeps the page footer reachable.
 */
function atahualpa_opensiddur_loadmore_mode() {
    return apply_filters( 'atahualpa_opensiddur_loadmore_mode', 'button' );
}

/** Opens the wrapper around a list of posts. Does nothing on single posts and pages. */
function atahualpa_opensiddur_loadmore_open() {
    if ( is_singular() ) {
        return;
    }
    global $wp_query;
    printf(
        '<div class="os-loadmore-list" data-total="%d" data-mode="%s">',
        (int) $wp_query->found_posts,
        esc_attr( atahualpa_opensiddur_loadmore_mode() )
    );
    $GLOBALS['atahualpa_opensiddur_loadmore_is_open'] = true;
}

/** Closes the wrapper opened by atahualpa_opensiddur_loadmore_open(). */
function atahualpa_opensiddur_loadmore_close() {
    if ( empty( $GLOBALS['atahualpa_opensiddur_loadmore_is_open'] ) ) {
        return;
    }
    echo '</div><!-- / .os-loadmore-list -->';
    $GLOBALS['atahualpa_opensiddur_loadmore_is_open'] = false;
}

/**
 * Prints the pagination below a list, marked so the script can swap it for
 * the "Load more" button. $align keeps each template's old alignment for
 * visitors without JavaScript.
 */
function atahualpa_opensiddur_loadmore_pager( $align = 'center' ) {
    if ( is_singular() ) {
        return; // single posts and pages have no list pagination
    }
    echo '<div class="os-loadmore-pager" style="text-align:' . esc_attr( $align ) . ';">';
    the_posts_pagination();
    echo '</div>';
}

add_action( 'wp_enqueue_scripts', function () {
    if ( is_singular() ) {
        return;
    }
    $dir = ATAHUALPA_OPENSIDDUR_DIR;
    $uri = get_stylesheet_directory_uri();

    wp_enqueue_style(
        'atahualpa-opensiddur-load-more',
        $uri . '/css/load-more.css',
        array(),
        (string) filemtime( $dir . 'css/load-more.css' )
    );
    wp_enqueue_script(
        'atahualpa-opensiddur-load-more',
        $uri . '/js/load-more.js',
        array(),
        (string) filemtime( $dir . 'js/load-more.js' ),
        array( 'in_footer' => true, 'strategy' => 'defer' )
    );
} );
