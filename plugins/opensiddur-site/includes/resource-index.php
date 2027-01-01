<?php
/**
 * Open Siddur Site Functions: where a prayer stands in its book
 *
 * Adds a "Found in:" line to the post footer: the page on this site for the book
 * (the "resource page"), and what comes just before and after in that book.
 * The same facts go in the page's head as schema.org data.
 *
 * Nothing is typed by hand for this. The order is read from the index already
 * in the body of a resource page (a post whose Resource type is
 * "scanned-print-book"): a list with one entry per line, list item or table
 * row, where entries that have a post link to it and the others are plain text.
 * To correct the order, edit that list. Where a book's page has no index, or
 * its index leaves a post out, the post still links to the book if both show
 * the same Internet Archive scan.
 *
 * Rebuilt once a day, a few minutes after a resource page is saved, or by
 * "wp opensiddur update-indexes".
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const OPENSIDDUR_INDEXES_OPTION = 'opensiddur_resource_indexes';
const OPENSIDDUR_INDEXES_CRON   = 'opensiddur_update_indexes';
// Fewer linked entries than this is a few cross-references, not an index
const OPENSIDDUR_INDEX_MIN      = 3;

/** The post ID in a link to a post on this site, or 0. */
function opensiddur_index_linked_post( $href, $slugs ) {
    $href = html_entity_decode( $href, ENT_QUOTES, 'UTF-8' );
    if ( ! preg_match( '~^(?:(?:https?:)?//(?:www\.)?opensiddur\.org)?/~i', $href ) ) {
        return 0;
    }
    if ( preg_match( '~[?&]p=(\d+)~', $href, $m ) ) {
        return (int) $m[1];
    }
    $slug = basename( (string) wp_parse_url( $href, PHP_URL_PATH ) );
    return isset( $slugs[ $slug ] ) ? $slugs[ $slug ] : 0;
}

/** One line of HTML as an entry: array( post, text, heading ), or null if it isn't one. */
function opensiddur_index_entry( $line, $is_child, $slugs ) {
    $post = 0;
    $name = '';
    if ( preg_match_all( '~<a\b[^>]*\bhref=(["\'])(.*?)\1[^>]*>(.*?)</a>~is', $line, $m, PREG_SET_ORDER ) ) {
        foreach ( $m as $a ) {
            $id = opensiddur_index_linked_post( $a[2], $slugs );
            if ( $id && $is_child( $id ) ) {
                $post = $id;
                $name = $a[3];
                break;
            }
        }
    }
    $clean = function ( $html ) {
        $text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
        return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ), " \t\n*" );
    };
    $text = $clean( $line );
    if ( ! preg_match( '/\p{L}/u', $text ) ) {
        return null;
    }
    // A link inside a paragraph is a cross-reference, not an entry
    if ( mb_strlen( $text ) - mb_strlen( $clean( $name ) ) > 160 ) {
        return array( 'post' => 0, 'text' => '', 'heading' => false );
    }
    $heading = ! $post && (
        preg_match( '~^\s*(?:<[^>]+>\s*)*<(?:h[1-6]|strong|b|em|u)\b~i', $line )
        || ( preg_match( '/\p{Lu}/u', $text ) && ! preg_match( '/\p{Ll}/u', $text ) )
        || ':' === substr( $text, -1 )
        || preg_match( '/^(?:\[[^\]]*\]|\([^)]*\))$/u', $text )
    );
    return array( 'post' => $post, 'text' => $text, 'heading' => $heading );
}

/** The entries in a piece of HTML that has one per line or list item. */
function opensiddur_index_lines( $html, $is_child, $slugs ) {
    $html    = preg_replace( '~</?(?:li|ul|ol|p|div|br|h[1-6]|tr|td|th|table|tbody|thead|details|summary|hr)\b[^>]*>~i', "\n$0", $html );
    $entries = array();
    foreach ( explode( "\n", $html ) as $line ) {
        $entry = opensiddur_index_entry( $line, $is_child, $slugs );
        if ( $entry ) {
            $entries[] = $entry;
        }
    }
    return $entries;
}

/**
 * The index in a resource page: a list of array( post, text, heading ), in the
 * book's order, from the first linked entry to the last. Empty if there is none.
 */
function opensiddur_index_parse( $content, $is_child, $slugs ) {
    $content = str_replace( "\r", '', $content );
    $content = preg_replace( '~<!--.*?-->|\[foot\].*?\[/foot\]|\[/?(?:advanced_iframe|iframe|spacer)\b.*?\]|<iframe\b.*?</iframe>|<(?:script|style)\b.*?</(?:script|style)>~is', '', $content );

    $entries = array();
    // Tables: a row is one entry, unless its cells each hold a whole list (the
    // same contents in two languages): then the English list, or else the first
    $parts = preg_split( '~(<tr\b.*?</tr>)~is', $content, -1, PREG_SPLIT_DELIM_CAPTURE );
    foreach ( $parts as $part ) {
        if ( ! preg_match( '~^<tr\b~i', $part ) ) {
            $entries = array_merge( $entries, opensiddur_index_lines( $part, $is_child, $slugs ) );
            continue;
        }
        preg_match_all( '~<t[dh]\b[^>]*>(.*?)(?=<t[dh]\b|</tr>)~is', $part, $cells );
        $lists = array();
        foreach ( $cells[1] as $cell ) {
            $lines = opensiddur_index_lines( $cell, $is_child, $slugs );
            if ( count( $lines ) > 1 ) {
                $lists[] = array( 'lines' => $lines, 'linked' => count( array_filter( array_column( $lines, 'post' ) ) ), 'english' => (bool) preg_match( '~\blang=["\']en~i', $cell ) );
            }
        }
        if ( $lists ) {
            usort( $lists, function ( $a, $b ) {
                return array( $b['linked'] > 0 && $b['english'], $b['linked'] ) <=> array( $a['linked'] > 0 && $a['english'], $a['linked'] );
            } );
            $entries = array_merge( $entries, $lists[0]['lines'] );
        } else {
            $cell = '';
            foreach ( $cells[1] as $c ) {
                if ( '' === $cell || ( ! preg_match( '~<a\b~i', $cell ) && preg_match( '~<a\b~i', $c ) ) ) {
                    $cell = trim( wp_strip_all_tags( $c ) ) !== '' ? $c : $cell;
                }
            }
            $entry = opensiddur_index_entry( str_replace( "\n", ' ', $cell ), $is_child, $slugs );
            if ( $entry ) {
                $entries[] = $entry;
            }
        }
    }

    $linked = array_keys( array_filter( array_column( $entries, 'post' ) ) );
    if ( count( array_unique( array_filter( array_column( $entries, 'post' ) ) ) ) < OPENSIDDUR_INDEX_MIN ) {
        return array();
    }
    return array_slice( $entries, $linked[0], end( $linked ) - $linked[0] + 1 );
}

/** The entry next to $at, going by $step (-1 or 1): array( post, text ), or null. */
function opensiddur_index_neighbour( $entries, $at, $step ) {
    for ( $i = $at + $step; isset( $entries[ $i ] ); $i += $step ) {
        if ( '' === $entries[ $i ]['text'] ) {
            return null; // a paragraph: the list stops here
        }
        if ( ! $entries[ $i ]['heading'] && ( ! $entries[ $i ]['post'] || $entries[ $i ]['post'] !== $entries[ $at ]['post'] ) ) {
            return array( 'post' => $entries[ $i ]['post'], 'text' => $entries[ $i ]['text'] );
        }
    }
    return null;
}

/** Read every index again and store where each post stands. */
function opensiddur_update_indexes( $log = null ) {
    global $wpdb;
    $log  = is_callable( $log ) ? $log : function () {};
    $rows = $wpdb->get_results( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = 'post' AND post_status = 'publish'" );
    $slugs = array();
    $live  = array();
    foreach ( $rows as $row ) {
        $slugs[ $row->post_name ] = (int) $row->ID;
        $live[ (int) $row->ID ]   = true;
    }
    $books    = opensiddur_editions_scan_posts();
    $is_book  = array_flip( $books );
    $is_child = function ( $id ) use ( $live, $is_book ) {
        return isset( $live[ $id ] ) && ! isset( $is_book[ $id ] );
    };

    $places   = array(); // post => list of array( book, previous, next, position, of )
    $of_scan  = array(); // Internet Archive item => resource pages
    $indexes  = 0;
    foreach ( $books as $book ) {
        $content = get_post_field( 'post_content', $book, 'raw' );
        foreach ( array_keys( opensiddur_editions_embedded_scans( $content ) ) as $scan ) {
            $of_scan[ $scan ][] = $book;
        }
        $entries = opensiddur_index_parse( $content, $is_child, $slugs );
        if ( ! $entries ) {
            continue;
        }
        $indexes++;
        $found = array();
        foreach ( $entries as $at => $entry ) {
            if ( $entry['post'] && ! isset( $found[ $entry['post'] ] ) ) {
                $found[ $entry['post'] ]    = true;
                $places[ $entry['post'] ][] = array(
                    'book'     => $book,
                    'by'       => 'index',
                    'previous' => opensiddur_index_neighbour( $entries, $at, -1 ),
                    'next'     => opensiddur_index_neighbour( $entries, $at, 1 ),
                );
            }
        }
        $log( sprintf( '  %d: %d entries, %d with a post', $book, count( $entries ), count( $found ) ) );
    }

    // Posts that show a book's scan but aren't in an index of it
    $by_scan = 0;
    foreach ( array_chunk( array_keys( array_diff_key( $live, $is_book ) ), 200 ) as $ids ) {
        $posts = $wpdb->get_results( "SELECT ID, post_content FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_map( 'intval', $ids ) ) . ") AND post_content LIKE '%archive.org/%'" );
        foreach ( $posts as $post ) {
            $known = isset( $places[ $post->ID ] ) ? array_column( $places[ $post->ID ], 'book' ) : array();
            foreach ( array_keys( opensiddur_editions_embedded_scans( $post->post_content ) ) as $scan ) {
                // Not when two resource pages share one scan: there is no telling which
                if ( isset( $of_scan[ $scan ] ) && 1 === count( $of_scan[ $scan ] ) && ! in_array( $of_scan[ $scan ][0], $known, true ) ) {
                    $known[]               = $of_scan[ $scan ][0];
                    $places[ $post->ID ][] = array( 'book' => $of_scan[ $scan ][0], 'by' => 'scan', 'previous' => null, 'next' => null );
                    $by_scan++;
                }
            }
        }
    }

    // Take the pages whose line changed out of the page cache
    $old     = (array) get_option( OPENSIDDUR_INDEXES_OPTION, array() );
    $changed = array();
    foreach ( array_keys( $places + $old ) as $id ) {
        if ( ( isset( $places[ $id ] ) ? $places[ $id ] : null ) != ( isset( $old[ $id ] ) ? $old[ $id ] : null ) ) {
            $changed[] = $id;
        }
    }
    update_option( OPENSIDDUR_INDEXES_OPTION, $places, false );
    $log( sprintf( '%d indexes read. %d posts now name their book; %d links to a book come from a shared scan only.', $indexes, count( $places ), $by_scan ) );
    if ( count( $changed ) > 60 ) {
        $log( count( $changed ) . ' posts changed: purge the page cache once (Performance > Purge All Caches).' );
        $log( 'Their JSON files on GitHub need a full export pass (sync-json-to-github.sh --all).' );
    } elseif ( $changed ) {
        if ( function_exists( 'w3tc_flush_post' ) ) {
            array_map( 'w3tc_flush_post', $changed );
        }
        // Have the nightly JSON export check them, though the posts weren't edited
        $pending = (array) get_option( 'opensiddur_export_json_pending', array() );
        update_option( 'opensiddur_export_json_pending', array_values( array_unique( array_map( 'intval', array_merge( $pending, $changed ) ) ) ), false );
    }
}

add_action( 'init', function () {
    if ( ! wp_next_scheduled( OPENSIDDUR_INDEXES_CRON ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', OPENSIDDUR_INDEXES_CRON );
    }
} );
add_action( OPENSIDDUR_INDEXES_CRON, function () {
    opensiddur_update_indexes();
} );
add_action( 'save_post_post', function ( $id ) {
    if ( ! wp_is_post_revision( $id ) && 'scanned-print-book' === opensiddur_get_resource_type( $id ) && ! wp_next_scheduled( OPENSIDDUR_INDEXES_CRON, array( 'saved' ) ) ) {
        wp_schedule_single_event( time() + 2 * MINUTE_IN_SECONDS, OPENSIDDUR_INDEXES_CRON, array( 'saved' ) );
    }
}, 99 );

/** Where a post stands: its places in books that are still published. */
function opensiddur_index_places( $post_id ) {
    $all = (array) get_option( OPENSIDDUR_INDEXES_OPTION, array() );
    return array_filter( isset( $all[ $post_id ] ) ? $all[ $post_id ] : array(), function ( $place ) {
        return 'publish' === get_post_status( $place['book'] );
    } );
}

/**
 * The same for the post's JSON file ("found_in"): a list of the books on this
 * site that hold it. matched_by is "index" (the book's index lists it, so what
 * precedes and follows is known) or "scan" (it only shows the same scan). It
 * says where the text is found, not that the book is where it first appeared.
 */
function opensiddur_index_export( $post_id ) {
    $name = function ( $id ) {
        return array(
            'post_id'   => (int) $id,
            'title'     => html_entity_decode( wp_strip_all_tags( get_the_title( $id ) ), ENT_QUOTES, 'UTF-8' ),
            'permalink' => get_permalink( $id ),
        );
    };
    $out = array();
    foreach ( opensiddur_index_places( $post_id ) as $place ) {
        $row = $name( $place['book'] ) + array( 'matched_by' => $place['by'] );
        foreach ( array( 'previous' => 'preceding', 'next' => 'following' ) as $which => $key ) {
            $n = $place[ $which ];
            if ( ! $n ) {
                $row[ $key ] = null;
            } elseif ( $n['post'] && 'publish' === get_post_status( $n['post'] ) ) {
                $row[ $key ] = array( 'name_in_index' => $n['text'] ) + $name( $n['post'] );
            } else {
                $row[ $key ] = array( 'name_in_index' => $n['text'] );
            }
        }
        $out[] = $row;
    }
    return $out;
}

/** The "Found in:" line of the post footer, or ''. */
function opensiddur_index_footer_html( $post = null ) {
    $post = get_post( $post );
    if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status ) {
        return '';
    }
    $items = array();
    foreach ( opensiddur_index_places( $post->ID ) as $place ) {
        $html = '<bdi dir="ltr"><a class="resource-parent-link" href="' . esc_url( get_permalink( $place['book'] ) ) . '">' . wp_kses_post( get_the_title( $place['book'] ) ) . '</a></bdi>';
        foreach ( array( 'previous' => 'Before this', 'next' => 'After this' ) as $which => $label ) {
            $n = $place[ $which ];
            if ( $n ) {
                $name  = '<bdi>' . esc_html( $n['text'] ) . '</bdi>';
                $html .= '<br><small>' . $label . ': ' . ( $n['post'] && 'publish' === get_post_status( $n['post'] )
                    ? '<a class="resource-' . $which . '-link" href="' . esc_url( get_permalink( $n['post'] ) ) . '">' . $name . '</a>'
                    : $name ) . '</small>';
            }
        }
        $items[] = array( 'title' => '', 'html' => $html );
    }
    return $items ? opensiddur_editions_row( 'Found in:', opensiddur_editions_entries( $items ) ) : '';
}

/** The same in the head, as schema.org data. */
add_action( 'wp_head', function () {
    if ( ! is_singular( 'post' ) ) {
        return;
    }
    $books = array();
    foreach ( opensiddur_index_places( get_queried_object_id() ) as $place ) {
        $books[] = array( '@type' => 'Book', 'name' => html_entity_decode( wp_strip_all_tags( get_the_title( $place['book'] ) ), ENT_QUOTES, 'UTF-8' ), 'url' => get_permalink( $place['book'] ) );
    }
    if ( $books ) {
        $data = array( '@context' => 'https://schema.org', '@type' => 'CreativeWork', '@id' => get_permalink(), 'isPartOf' => $books );
        echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG ) . "</script>\n";
    }
} );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    /**
     * Read the indexes in resource pages again, for the post footer's "Found in" line.
     *
     * Runs by itself once a day, and soon after a resource page is saved.
     *
     * ## EXAMPLES
     *
     *     wp opensiddur update-indexes
     */
    WP_CLI::add_command( 'opensiddur update-indexes', function () {
        opensiddur_update_indexes( function ( $line ) {
            WP_CLI::log( $line );
        } );
        WP_CLI::success( 'Done.' );
    } );
}
