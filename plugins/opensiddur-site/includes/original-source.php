<?php
/**
 * Open Siddur Site Functions: where a prayer first appeared
 *
 * "Found in" (resource-index.php) says which books on this site hold a prayer.
 * Which source is the original one is the editor's judgement, kept in three
 * optional custom fields (ACF), stored as ordinary post metadata:
 *
 *   original_source_post       ID of a resource page on this site
 *   original_source_citation   a typed citation, for a source with no page here
 *   original_source_certainty  "confirmed", or "assumed" (also when left empty)
 *
 * When they are filled in, the post footer gets an "Original source:" line.
 *
 * The post's JSON file always has "original_source". Where the fields are empty
 * it is a guess, marked "assumed" and "basis": "found_in": the earliest book
 * here that holds the prayer, if the post's own source dates allow it. A psalm
 * in a 1949 prayerbook didn't first appear in 1949, so it gets null, not a
 * guess. Guesses are never shown on the page.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'acf/include_fields', function () {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }
    acf_add_local_field_group( array(
        'key'          => 'group_opensiddur_original_source',
        'title'        => 'Original source',
        'fields'       => array(
            array(
                'key'           => 'field_opensiddur_original_source_post',
                'label'         => 'Resource page',
                'name'          => 'original_source_post',
                'type'          => 'post_object',
                'instructions'  => 'The book where this first appeared, if it has a page here (type to search). Leave everything in this box empty when you don’t know: the JSON file then gives the earliest book here that holds it, as an assumption, where the dates allow.',
                'post_type'     => array( 'post' ),
                'return_format' => 'id',
                'allow_null'    => 1,
                'multiple'      => 0,
                'ui'            => 1,
            ),
            array(
                'key'          => 'field_opensiddur_original_source_citation',
                'label'        => 'Citation',
                'name'         => 'original_source_citation',
                'type'         => 'text',
                'instructions' => 'For a source with no page here, or to add a page number to the one above.',
            ),
            array(
                'key'           => 'field_opensiddur_original_source_certainty',
                'label'         => 'How sure?',
                'name'          => 'original_source_certainty',
                'type'          => 'select',
                'choices'       => array(
                    'assumed'   => 'Assumed: the earliest we know of',
                    'confirmed' => 'Confirmed: it first appeared here',
                ),
                'allow_null'    => 1,
                'placeholder'   => '— Assumed, unless you say so —',
                'return_format' => 'value',
            ),
        ),
        'location'     => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ),
        'position'     => 'side',
        'menu_order'   => 1,
        'active'       => true,
        'show_in_rest' => 0,
    ) );
} );

// Offer only resource pages (scanned books) in the list
add_filter( 'acf/fields/post_object/query/key=field_opensiddur_original_source_post', function ( $args ) {
    $args['post_status']  = 'publish';
    $args['meta_query'][] = array( 'key' => OPENSIDDUR_RESOURCE_TYPE_META, 'value' => 'scanned-print-book' );
    return $args;
} );

/** What the editor entered: array( post, citation, certainty ), or null. */
function opensiddur_original_source_entered( $post_id ) {
    $page     = (int) get_post_meta( $post_id, 'original_source_post', true );
    $page     = $page && 'publish' === get_post_status( $page ) ? $page : 0;
    $citation = trim( (string) get_post_meta( $post_id, 'original_source_citation', true ) );
    if ( ! $page && '' === $citation ) {
        return null;
    }
    $certainty = 'confirmed' === get_post_meta( $post_id, 'original_source_certainty', true ) ? 'confirmed' : 'assumed';
    return array( 'post' => $page, 'citation' => $citation, 'certainty' => $certainty );
}

/** First and last year of a post's source dates, or null. */
function opensiddur_original_source_years( $post_id ) {
    $years = array();
    foreach ( array( 'date_src_start', 'date_src_end' ) as $key ) {
        $date = opensiddur_parse_date_field( get_post_meta( $post_id, $key, true ) );
        if ( $date ) {
            $years[] = $date['year'];
        }
    }
    return $years ? array( min( $years ), max( $years ) ) : null;
}

/**
 * First and last year a book was printed, or null: the years in parentheses in
 * its title, as in "(1829/1833, 1835/1842)" or "(1848/53)", or else its source
 * dates (which can be those of an old text in a modern edition).
 */
function opensiddur_original_source_book_years( $book ) {
    if ( preg_match_all( '/\(([^()]*\b(?:1[4-9]|20)\d\d\b[^()]*)\)/u', get_the_title( $book ), $m ) ) {
        preg_match_all( '~\b((?:1[4-9]|20)\d\d)(?:[/–-](\d\d)\b)?(?!\d)~u', implode( ' ', $m[1] ), $y, PREG_SET_ORDER );
        $years = array();
        foreach ( $y as $year ) {
            $years[] = (int) $year[1];
            if ( isset( $year[2] ) ) {
                $years[] = (int) ( substr( $year[1], 0, 2 ) . $year[2] );
            }
        }
        return array( min( $years ), max( $years ) );
    }
    return opensiddur_original_source_years( $book );
}

/** The earliest book here that could be the original source, by its dates, or 0. */
function opensiddur_original_source_guess( $post_id ) {
    $own  = opensiddur_original_source_years( $post_id );
    $best = null;
    foreach ( array_unique( array_column( opensiddur_index_places( $post_id ), 'book' ) ) as $book ) {
        $years = opensiddur_original_source_book_years( $book );
        if ( ! $years || ( $own && ( $years[0] > $own[1] || $years[1] < $own[0] ) ) ) {
            continue;
        }
        if ( ! $best || $years < $best[0] ) {
            $best = array( $years, (int) $book );
        }
    }
    return $best ? $best[1] : 0;
}

/** "original_source" for the post's JSON file, or null. */
function opensiddur_original_source_export( $post_id ) {
    $source = opensiddur_original_source_entered( $post_id );
    $basis  = 'editor';
    if ( ! $source ) {
        $guess = opensiddur_original_source_guess( $post_id );
        if ( ! $guess ) {
            return null;
        }
        $source = array( 'post' => $guess, 'citation' => '', 'certainty' => 'assumed' );
        $basis  = 'found_in';
    }
    return array(
        'certainty' => $source['certainty'],
        'basis'     => $basis,
        'post_id'   => $source['post'] ? $source['post'] : null,
        'title'     => $source['post'] ? html_entity_decode( wp_strip_all_tags( get_the_title( $source['post'] ) ), ENT_QUOTES, 'UTF-8' ) : null,
        'permalink' => $source['post'] ? get_permalink( $source['post'] ) : null,
        'citation'  => '' !== $source['citation'] ? $source['citation'] : null,
    );
}

/** The "Original source:" line of the post footer, or ''. Only what the editor entered. */
function opensiddur_original_source_footer_html( $post = null ) {
    $post   = get_post( $post );
    $source = $post && 'post' === $post->post_type ? opensiddur_original_source_entered( $post->ID ) : null;
    if ( ! $source ) {
        return '';
    }
    $parts = array();
    if ( $source['post'] ) {
        $parts[] = '<bdi dir="ltr"><a class="original-source-link" href="' . esc_url( get_permalink( $source['post'] ) ) . '">' . wp_kses_post( get_the_title( $source['post'] ) ) . '</a></bdi>';
    }
    if ( '' !== $source['citation'] ) {
        $parts[] = '<bdi>' . make_clickable( esc_html( $source['citation'] ) ) . '</bdi>';
    }
    $html = '<span>' . implode( ', ', $parts ) . ( 'assumed' === $source['certainty'] ? ' <small>(assumed)</small>' : '' ) . '</span>';
    return opensiddur_editions_row( 'Original source:', $html );
}
