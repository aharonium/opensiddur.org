<?php
/**
 * "Load more" for lists of posts (category, tag, date, author and search pages).
 *
 * How it works: the templates mark the list of posts with
 * atahualpa_opensiddur_loadmore_open() / _close(), and wrap the pagination
 * below the list with atahualpa_opensiddur_loadmore_pager(). js/load-more.js
 * then hides that pagination; as the reader nears the end of the list it
 * fetches the ordinary next page (/page/2/, /page/3/ …, with the same
 * ?order=, ?taag=, ?col= … filters) and appends its posts to the list,
 * under a note giving their numbers ("Resources 21–40 of 213") and, on lists
 * sorted by source date, any new Gregorian century they reach.
 *
 * Because it loads the real next page, every filter and sort that already
 * works through pre_get_posts keeps working, and visitors without
 * JavaScript, and search engines, still get the normal page links.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * How further pages load: 'auto' (by themselves as the reader nears the end
 * of the list) or 'button' (a "Load more" button each time).
 */
function atahualpa_opensiddur_loadmore_mode() {
    return apply_filters( 'atahualpa_opensiddur_loadmore_mode', 'auto' );
}

/**
 * Whether this list is in source-date order, so century notes make sense.
 * Category and tag pages are sorted by menu order, which is kept in order of
 * source date. Date and author pages are when the visitor has chosen (or
 * the page defaults to) "Source date" (see atahualpa_opensiddur_sort_control()).
 * Search results are not.
 */
function atahualpa_opensiddur_loadmore_by_source_date() {
    if ( is_category() || is_tag() ) {
        return true;
    }
    $state = atahualpa_opensiddur_list_sort();
    return $state && 'source' === $state['sort'];
}

/**
 * The data-src-year attribute for the current post in the loop: the year its
 * source text dates from (negative = BCE), or nothing if it has none.
 *
 * On date and author pages sorted by source date, the year is that of the
 * midpoint the list is sorted by, so the century notes follow the order, and
 * posts without a source date get data-src-year="none" (a "Date unknown"
 * note goes before them).
 */
function atahualpa_opensiddur_loadmore_item_attrs() {
    if ( is_singular() ) {
        return '';
    }
    $state = atahualpa_opensiddur_list_sort();
    if ( $state && 'source' === $state['sort'] && defined( 'OPENSIDDUR_SOURCE_SORT_META' ) ) {
        $mid = get_post_meta( get_the_ID(), OPENSIDDUR_SOURCE_SORT_META, true );
        if ( '' === $mid || ! is_numeric( $mid ) ) {
            return ' data-src-year="none"';
        }
        return ' data-src-year="' . (int) floor( (float) $mid ) . '"';
    }
    $year = get_post_meta( get_the_ID(), 'date_src_start_year', true );
    if ( '' === $year || null === $year || ! is_numeric( $year ) ) {
        return '';
    }
    return ' data-src-year="' . (int) $year . '"';
}

/** Opens the wrapper around a list of posts. Does nothing on single posts and pages. */
function atahualpa_opensiddur_loadmore_open() {
    if ( is_singular() ) {
        return;
    }
    global $wp_query;
    printf(
        '<div class="os-loadmore-list" data-total="%d" data-offset="%d" data-mode="%s" data-centuries="%d">',
        (int) $wp_query->found_posts,
        atahualpa_opensiddur_loadmore_offset(),
        esc_attr( atahualpa_opensiddur_loadmore_mode() ),
        atahualpa_opensiddur_loadmore_by_source_date() ? 1 : 0
    );
    $GLOBALS['atahualpa_opensiddur_loadmore_is_open'] = true;
}

/** How many posts come before this page of the list (40 on page 3 of 20 a page). */
function atahualpa_opensiddur_loadmore_offset() {
    global $wp_query;
    $paged    = max( 1, (int) get_query_var( 'paged' ) );
    $per_page = (int) $wp_query->get( 'posts_per_page' );
    return $per_page > 0 ? ( $paged - 1 ) * $per_page : 0;
}

/**
 * Above the list. On the first page: nothing (further posts load below as
 * the reader scrolls). On a later page, which a visitor reaches only from an
 * old link or a search engine: a note with a link back to the beginning,
 * keeping the same sort and filters, so the earlier posts aren't stranded.
 */
function atahualpa_opensiddur_loadmore_top_note() {
    if ( is_singular() || ! is_paged() ) {
        return;
    }
    global $wp_query;
    $offset = atahualpa_opensiddur_loadmore_offset();
    printf(
        '<div class="os-loadmore-top" style="text-align:right;">Showing resources from no. %1$d of %2$d. <a href="%3$s">Start from no. 1</a></div>',
        $offset + 1,
        (int) $wp_query->found_posts,
        esc_url( get_pagenum_link( 1 ) )
    );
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
