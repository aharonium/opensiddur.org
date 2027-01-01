<?php
/**
 * Open Siddur Site Functions: the full contents of a book on its resource page
 *
 * Shows a nested, collapsible table of contents between the body of a resource
 * page and its footer, closed at first. Each item can open to show what is
 * nested in it and the posts on this site of the same text, in any version;
 * posts that show this very book's scan come first and say so.
 *
 * It appears on a post when data/outlines/<post ID>.json exists. Those files are
 * made by scripts/build_book_outline.py (in the opensiddur.org repository) from
 * the books released at github.com/opensiddur/opensiddur-projects.
 *
 * It isn't part of the post's content: nothing is stored in the post, and it
 * stays out of feeds, excerpts and the JSON files.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** The outline for a resource page, or null. */
function opensiddur_outline_data( $post_id ) {
    $file = OPENSIDDUR_SITE_DIR . 'data/outlines/' . (int) $post_id . '.json';
    $data = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;
    return is_array( $data ) && ! empty( $data['items'] ) ? $data : null;
}

/** Every post ID in a list of outline items. */
function opensiddur_outline_posts( $items ) {
    $ids = array();
    foreach ( $items as $item ) {
        $ids = array_merge( $ids, isset( $item['posts'] ) ? $item['posts'] : array(), isset( $item['items'] ) ? opensiddur_outline_posts( $item['items'] ) : array() );
    }
    return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/** A list of outline items as HTML. $from_book: post ID => true for posts that show this book's scan. */
function opensiddur_outline_list( $items, $from_book ) {
    $html = '<ul>';
    foreach ( $items as $item ) {
        $names = array();
        if ( ! empty( $item['he'] ) ) {
            $names[] = '<bdi class="hebrew" lang="he">' . esc_html( $item['he'] ) . '</bdi>';
        }
        if ( ! empty( $item['en'] ) ) {
            $names[] = '<bdi>' . esc_html( $item['en'] ) . '</bdi>';
        }
        $name = implode( ' &middot; ', $names );

        $posts = array_filter( isset( $item['posts'] ) ? array_map( 'intval', $item['posts'] ) : array(), function ( $id ) {
            return 'publish' === get_post_status( $id );
        } );
        usort( $posts, function ( $a, $b ) use ( $from_book ) {
            return array( ! isset( $from_book[ $a ] ), $a ) <=> array( ! isset( $from_book[ $b ] ), $b );
        } );
        $inside = '';
        if ( $posts ) {
            $inside .= '<ul class="os-outline-posts">';
            foreach ( $posts as $id ) {
                $inside .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . wp_kses_post( get_the_title( $id ) ) . '</a>' . ( isset( $from_book[ $id ] ) ? ' <strong>(shows the scan of this book)</strong>' : '' ) . '</li>';
            }
            $inside .= '</ul>';
        }
        if ( ! empty( $item['items'] ) ) {
            $inside .= opensiddur_outline_list( $item['items'], $from_book );
        }
        if ( '' === $inside ) {
            $html .= '<li class="os-outline-plain">' . $name . '</li>';
            continue;
        }
        $count = count( $posts );
        $within = empty( $item['items'] ) ? 0 : count( array_diff( opensiddur_outline_posts( $item['items'] ), $posts ) );
        $notes  = array();
        if ( $count ) {
            $notes[] = 1 === $count ? '1 post' : "$count posts";
        }
        if ( $within ) {
            $notes[] = ( $count ? "$within more" : ( 1 === $within ? '1 post' : "$within posts" ) ) . ' inside';
        }
        $html .= '<li><details><summary>' . $name
            . ( $notes ? ' <small>(' . implode( ', ', $notes ) . ')</small>' : '' )
            . '</summary>' . $inside . '</details></li>';
    }
    return $html . '</ul>';
}

/** The whole block, or '' when the post has no outline. */
function opensiddur_outline_html( $post_id ) {
    $data = opensiddur_outline_data( $post_id );
    if ( ! $data ) {
        return '';
    }
    $ids = opensiddur_outline_posts( $data['items'] );
    _prime_post_caches( $ids, false, false );
    $from_book = array();
    foreach ( $ids as $id ) {
        if ( in_array( (int) $post_id, array_column( opensiddur_index_places( $id ), 'book' ), true ) ) {
            $from_book[ $id ] = true;
        }
    }
    $style = '<style>'
        . '.os-outline{margin:2em 0;padding:1em;border:1px solid currentColor;text-align:left}'
        . '.os-outline ul{list-style:none;margin:0;padding:0 0 0 1.2em}'
        . '.os-outline>ul{padding-left:0}'
        . '.os-outline li{margin:.35em 0}'
        . '.os-outline summary{cursor:pointer}'
        . '.os-outline summary:focus-visible{outline:2px solid #F8991D}'
        . '.os-outline .os-outline-plain{padding-left:1.05em}'
        . '.os-outline ul.os-outline-posts{list-style:disc;padding-left:2.4em;font-size:.92em}'
        . '</style>';
    $release = 'https://github.com/' . OPENSIDDUR_EDITIONS_REPO . '/releases/tag/' . $data['release'];
    return $style . '<section class="os-outline" aria-labelledby="os-outline-title"><h3 id="os-outline-title">Contents of this book</h3>'
        . '<p><small>Open a section to see what it holds. Posts listed under an item share the same text on this site, often in another translation. Made from the <a href="' . esc_url( $release ) . '">Open Siddur digital edition</a>.</small></p>'
        . opensiddur_outline_list( $data['items'], $from_book ) . '</section>';
}

add_filter( 'the_content', function ( $content ) {
    if ( is_singular( 'post' ) && in_the_loop() && is_main_query() && ! is_feed() && ! doing_filter( 'get_the_excerpt' ) ) {
        $content .= opensiddur_outline_html( get_the_ID() );
    }
    return $content;
}, 999 );
