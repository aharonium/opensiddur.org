<?php
/**
 * Open Siddur Site Functions: sorting date and author pages
 *
 * Date pages (year, month, day) and author pages can list their posts in
 * either of two orders, chosen with links above the list (child theme
 * inc/template-parts.php, atahualpa_opensiddur_sort_control()):
 *
 *   ?sort=shared   by the date the post was shared on the site
 *                  (newest first unless reversed)
 *   ?sort=source   by the date of its source text, at the midpoint of the
 *                  date_src_start–date_src_end range
 *                  (latest first unless reversed)
 *   ?order=asc|desc reverses either one (asc = oldest/earliest first)
 *
 * Both sorts start latest first. Date and author pages open sorted by date
 * shared, so contributors see their most recently shared posts first.
 * A parameter equal to the default is left out of the links, so the plain
 * URL stays the canonical one.
 *
 * Posts without a source date always come last in source-date order, in
 * either direction.
 *
 * The source-date midpoint is kept in its own field, date_src_sort (a
 * decimal year, negative = BCE), so the database can sort on it. It is
 * recalculated whenever date_src_start or date_src_end is added, changed
 * or deleted, by any means (the editor, a script, WP-CLI).
 * `wp opensiddur backfill-source-sort` fills it for existing posts.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const OPENSIDDUR_SOURCE_SORT_META = 'date_src_sort';

/* ---------------------------------------------------------------------------
 * The source-date midpoint
 * ------------------------------------------------------------------------- */

/** A parsed date (opensiddur_parse_date_field()) as a decimal year: 1766-03-00 → 1766.1667. */
function opensiddur_date_as_decimal_year( $d ) {
    $value = (float) $d['year'];
    if ( $d['month'] ) {
        $value += ( $d['month'] - 1 ) / 12;
        if ( $d['day'] ) {
            $value += ( $d['day'] - 1 ) / 372; // 12 × 31: keeps every day inside its month
        }
    }
    return $value;
}

/**
 * The midpoint of a source date range as a decimal year, or null when the
 * post has no usable source date. With only one end given, that end.
 */
function opensiddur_source_sort_value( $start_value, $end_value ) {
    $start = opensiddur_parse_date_field( $start_value );
    $end   = opensiddur_parse_date_field( $end_value );
    if ( ! $start && ! $end ) {
        return null;
    }
    if ( ! $start ) {
        return opensiddur_date_as_decimal_year( $end );
    }
    if ( ! $end ) {
        return opensiddur_date_as_decimal_year( $start );
    }
    return ( opensiddur_date_as_decimal_year( $start ) + opensiddur_date_as_decimal_year( $end ) ) / 2;
}

/**
 * Recalculates a post's date_src_sort. Returns 'set', 'unchanged' or
 * 'undated'. With $dry_run, reports without writing.
 */
function opensiddur_update_source_sort( $post_id, $dry_run = false ) {
    $value = opensiddur_source_sort_value(
        get_post_meta( $post_id, 'date_src_start', true ),
        get_post_meta( $post_id, 'date_src_end', true )
    );
    $now = get_post_meta( $post_id, OPENSIDDUR_SOURCE_SORT_META, true );

    if ( null === $value ) {
        if ( '' !== $now && ! $dry_run ) {
            delete_post_meta( $post_id, OPENSIDDUR_SOURCE_SORT_META );
        }
        return 'undated';
    }
    $text = sprintf( '%.4F', $value ); // %F: always a dot, whatever the locale
    if ( $text === $now ) {
        return 'unchanged';
    }
    if ( ! $dry_run ) {
        update_post_meta( $post_id, OPENSIDDUR_SOURCE_SORT_META, $text );
    }
    return 'set';
}

/** Keep date_src_sort in step with the source date fields. */
function opensiddur_source_sort_on_meta_change( $meta_id, $post_id, $meta_key ) {
    if ( 'date_src_start' === $meta_key || 'date_src_end' === $meta_key ) {
        opensiddur_update_source_sort( $post_id );
    }
}
add_action( 'added_post_meta', 'opensiddur_source_sort_on_meta_change', 10, 3 );
add_action( 'updated_post_meta', 'opensiddur_source_sort_on_meta_change', 10, 3 );
add_action( 'deleted_post_meta', function ( $meta_ids, $post_id, $meta_key ) {
    opensiddur_source_sort_on_meta_change( 0, $post_id, $meta_key );
}, 10, 3 );

/* ---------------------------------------------------------------------------
 * The visitor's choice
 * ------------------------------------------------------------------------- */

/** 'date' or 'author' for a list that offers the two sorts, else null. */
function opensiddur_list_sort_page( $query = null ) {
    if ( null === $query ) {
        global $wp_query;
        $query = $wp_query;
    }
    if ( ! $query ) {
        return null;
    }
    if ( $query->is_date() ) {
        return 'date';
    }
    if ( $query->is_author() ) {
        return 'author';
    }
    return null;
}

/** The default direction of each sort: latest first for both. */
function opensiddur_list_sort_default_order( $sort ) {
    return 'desc';
}

/**
 * The sort in effect on this list: array( 'sort' => 'shared'|'source',
 * 'order' => 'asc'|'desc', 'default_sort' => …, 'page' => 'date'|'author' ),
 * or null on lists without the choice.
 */
function opensiddur_list_sort_state( $query = null ) {
    $page = opensiddur_list_sort_page( $query );
    if ( ! $page ) {
        return null;
    }
    $default_sort = 'shared'; // date and author pages alike

    $sort = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : '';
    if ( 'shared' !== $sort && 'source' !== $sort ) {
        $sort = $default_sort;
    }
    $order = isset( $_GET['order'] ) ? strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) : '';
    if ( 'asc' !== $order && 'desc' !== $order ) {
        $order = opensiddur_list_sort_default_order( $sort );
    }
    return array(
        'sort'         => $sort,
        'order'        => $order,
        'default_sort' => $default_sort,
        'page'         => $page,
    );
}

/**
 * The link to this list (from its first post) sorted by $sort in $order,
 * keeping any filters. Parameters equal to the default are left out.
 */
function opensiddur_list_sort_link( $sort, $order ) {
    $state = opensiddur_list_sort_state();
    $url   = remove_query_arg( array( 'sort', 'order', 'paged' ), get_pagenum_link( 1, false ) );
    $args  = array();
    if ( $state && $sort !== $state['default_sort'] ) {
        $args['sort'] = $sort;
    }
    if ( $order !== opensiddur_list_sort_default_order( $sort ) ) {
        $args['order'] = $order;
    }
    return $args ? add_query_arg( $args, $url ) : $url;
}

/* ---------------------------------------------------------------------------
 * The query
 * ------------------------------------------------------------------------- */

/**
 * Applies the sort to the main query of a date or author page. Runs after
 * the author and date filters (priority 10), replacing their order only.
 */
add_action( 'pre_get_posts', function ( $query ) {
    if ( is_admin() || ! $query->is_main_query() || $query->is_feed() ) {
        return;
    }
    $state = opensiddur_list_sort_state( $query );
    if ( ! $state ) {
        return;
    }
    $direction = strtoupper( $state['order'] );
    if ( 'shared' === $state['sort'] ) {
        $query->set( 'orderby', 'date' );
        $query->set( 'order', $direction );
        $query->set( 'os_source_sort', '' );
    } else {
        $query->set( 'orderby', 'date' ); // replaced in posts_clauses below
        $query->set( 'order', 'DESC' );
        $query->set( 'os_source_sort', $direction );
    }
}, 20 );

/**
 * Source-date order: undated posts last, then by the midpoint, then newest
 * shared first among posts with the same date.
 */
add_filter( 'posts_clauses', function ( $clauses, $query ) {
    $direction = $query->get( 'os_source_sort' );
    if ( 'ASC' !== $direction && 'DESC' !== $direction ) {
        return $clauses;
    }
    global $wpdb;
    $clauses['join'] .= $wpdb->prepare(
        " LEFT JOIN {$wpdb->postmeta} AS os_src_sort ON ( os_src_sort.post_id = {$wpdb->posts}.ID AND os_src_sort.meta_key = %s )",
        OPENSIDDUR_SOURCE_SORT_META
    );
    $clauses['orderby'] = "( os_src_sort.meta_value IS NULL ) ASC, CAST( os_src_sort.meta_value AS DECIMAL(12,4) ) {$direction}, {$wpdb->posts}.post_date DESC";
    return $clauses;
}, 10, 2 );

/* ---------------------------------------------------------------------------
 * WP-CLI
 * ------------------------------------------------------------------------- */

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    /**
     * Fill or refresh date_src_sort (the source-date midpoint used to sort
     * date and author pages) for every post.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Report only.
     *
     * @when after_wp_load
     */
    WP_CLI::add_command( 'opensiddur backfill-source-sort', function ( $args, $assoc ) {
        $dry = ! empty( $assoc['dry-run'] );
        $ids = get_posts( array(
            'post_type'        => 'post',
            'post_status'      => 'any',
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'suppress_filters' => true,
        ) );
        $counts = array( 'set' => 0, 'unchanged' => 0, 'undated' => 0 );
        foreach ( $ids as $id ) {
            $counts[ opensiddur_update_source_sort( $id, $dry ) ]++;
        }
        $verb = $dry ? 'would be set' : 'set';
        WP_CLI::success( sprintf(
            '%d posts: %d %s, %d already right, %d without a source date.',
            count( $ids ),
            $counts['set'],
            $verb,
            $counts['unchanged'],
            $counts['undated']
        ) );
    } );
}
