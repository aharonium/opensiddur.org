<?php
/**
 * Open Siddur Site Functions: the full contents of a book on its resource page
 *
 * Shows a nested, collapsible table of contents between the body of a resource
 * page and its footer, closed at first. Each item can open to show what is
 * nested in it and the posts on this site of the same text that credit the
 * book's author or translator ('by' in the outline file, as user IDs). Credits are
 * read from the posts themselves, so a changed credit changes the list.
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

/** Whether a post credits any of these users. */
function opensiddur_outline_credits( $post_id, $user_ids ) {
    $credited = function_exists( 'get_coauthors' )
        ? wp_list_pluck( get_coauthors( $post_id ), 'ID' )
        : array( get_post_field( 'post_author', $post_id ) );
    return (bool) array_intersect( array_map( 'intval', $credited ), array_map( 'intval', $user_ids ) );
}

/** Outline items with only the posts in $keep (post ID => true). */
function opensiddur_outline_filter( $items, $keep ) {
    foreach ( $items as &$item ) {
        $item['posts'] = array_values( array_filter( isset( $item['posts'] ) ? $item['posts'] : array(), function ( $id ) use ( $keep ) {
            return isset( $keep[ $id ] );
        } ) );
        $item['items'] = opensiddur_outline_filter( isset( $item['items'] ) ? $item['items'] : array(), $keep );
    }
    return $items;
}

/** A list of outline items as HTML. $elsewhere: post ID => true for posts that show the scan of another book only. */
function opensiddur_outline_list( $items, $elsewhere ) {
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

        $posts = $item['posts'];
        $inside = '';
        if ( $posts ) {
            $inside .= '<ul class="os-outline-posts">';
            foreach ( $posts as $id ) {
                $inside .= '<li><a href="' . esc_url( get_permalink( $id ) ) . '">' . wp_kses_post( get_the_title( $id ) ) . '</a>' . ( isset( $elsewhere[ $id ] ) ? ' <small>(from another book)</small>' : '' ) . '</li>';
            }
            $inside .= '</ul>';
        }
        if ( ! empty( $item['items'] ) ) {
            $inside .= opensiddur_outline_list( $item['items'], $elsewhere );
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
    $by  = isset( $data['by'] ) ? $data['by'] : array( 'name' => '', 'user_ids' => array() );
    $ids = opensiddur_outline_posts( $data['items'] );
    _prime_post_caches( $ids, true, false );
    $keep = $elsewhere = array();
    foreach ( $ids as $id ) {
        if ( 'publish' !== get_post_status( $id ) || ! opensiddur_outline_credits( $id, $by['user_ids'] ) ) {
            continue;
        }
        $keep[ $id ] = true;
        $books = array_column( opensiddur_index_places( $id ), 'book' );
        if ( $books && ! in_array( (int) $post_id, $books, true ) ) {
            $elsewhere[ $id ] = true;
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
        . '<p><small>Open a section to see what it holds. ' . ( $keep ? 'Links go to posts on this site that credit ' . esc_html( $by['name'] ) . '. ' : '' ) . 'Made from the <a href="' . esc_url( $release ) . '">Open Siddur digital edition</a>.</small></p>'
        . opensiddur_outline_list( opensiddur_outline_filter( $data['items'], $keep ), $elsewhere ) . '</section>';
}

add_filter( 'the_content', function ( $content ) {
    if ( is_singular( 'post' ) && in_the_loop() && is_main_query() && ! is_feed() && ! doing_filter( 'get_the_excerpt' ) ) {
        $content .= opensiddur_outline_html( get_the_ID() );
    }
    return $content;
}, 999 );
