<?php
/**
 * Open Siddur Site Functions: dates shown with a post
 *
 * - Source and translation dates (the date_src_* and date_trans_* fields) as
 *   readable text, for the row under a post's title: "1766",
 *   "30 November 1687", "between 1552 and 1731", "between 625 and 550 BCE",
 *   "between 200 BCE and 400 CE". Each date is shown to the precision it was
 *   entered with (-00-00 = year only, -MM-00 = month).
 * - Translation dates follow in parentheses: "(translated: 1 December 2026)",
 *   or, where the start and end differ, "(translations: 1917 to 2021)": they
 *   are the dates of the earliest and latest translations included, not a
 *   range of uncertainty.
 * - On single posts, a source date spanning more than one year carries an
 *   invitation to help date the work more precisely, linking to the contact
 *   form (whose hidden referer-page field records which post it came from).
 * - "Last revised": when the post's text (its body) last changed. WordPress's
 *   own modified date changes on every save, title-only and bulk saves
 *   included, so the date is kept in its own field, content_modified_gmt,
 *   set only when a save changes the body. `wp opensiddur
 *   backfill-content-modified` fills it for existing posts from their saved
 *   revisions, where those show it.
 *
 * Shown through the Atahualpa post info placeholders %dates-rows%,
 * %dates-rows-brief% and %content-modified-line% (child theme inc/postinfo.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const OPENSIDDUR_CONTENT_MODIFIED_META = 'content_modified_gmt';

/* ---------------------------------------------------------------------------
 * Source and translation dates
 * ------------------------------------------------------------------------- */

/**
 * A date field's value as parts: year (negative = BCE), month, day (0 =
 * not given). Null for an empty, "NULL" or malformed value.
 */
function opensiddur_parse_date_field( $value ) {
    $value = trim( (string) $value );
    if ( ! preg_match( '/^(-?)(\d{1,4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
        return null;
    }
    $year = (int) $m[2];
    if ( '-' === $m[1] ) {
        $year = -$year;
    }
    return array( 'year' => $year, 'month' => (int) $m[3], 'day' => (int) $m[4] );
}

/** One date as text, without an era unless $era is given: "1766", "November 1687", "30 November 1687". */
function opensiddur_date_text( $d, $era = '' ) {
    global $wp_locale;
    $parts = array();
    if ( $d['day'] && $d['month'] ) {
        $parts[] = $d['day'];
    }
    if ( $d['month'] >= 1 && $d['month'] <= 12 ) {
        $parts[] = $wp_locale ? $wp_locale->get_month( $d['month'] ) : date( 'F', mktime( 0, 0, 0, $d['month'], 1 ) );
    }
    $parts[] = abs( $d['year'] );
    if ( '' !== $era ) {
        $parts[] = $era;
    }
    return implode( ' ', $parts );
}

/**
 * A start and end date as text, or '' when there is neither. Returns an array:
 * 'text', and 'range' (true when the dates span more than one year).
 */
function opensiddur_date_range_text( $start_value, $end_value ) {
    $start = opensiddur_parse_date_field( $start_value );
    $end   = opensiddur_parse_date_field( $end_value );
    if ( ! $start && ! $end ) {
        return array( 'text' => '', 'range' => false );
    }
    if ( ! $start || ! $end || $start === $end ) {
        $d = $start ? $start : $end;
        return array( 'text' => opensiddur_date_text( $d, $d['year'] < 0 ? 'BCE' : '' ), 'range' => false );
    }

    $bce_start = $start['year'] < 0;
    $bce_end   = $end['year'] < 0;
    if ( $bce_start && $bce_end ) {
        $text = sprintf( 'between %s and %s', opensiddur_date_text( $start ), opensiddur_date_text( $end, 'BCE' ) );
    } elseif ( $bce_start ) {
        $text = sprintf( 'between %s and %s', opensiddur_date_text( $start, 'BCE' ), opensiddur_date_text( $end, 'CE' ) );
    } else {
        $text = sprintf( 'between %s and %s', opensiddur_date_text( $start ), opensiddur_date_text( $end ) );
    }
    return array( 'text' => $text, 'range' => $start['year'] !== $end['year'] );
}

/**
 * Translation dates as text: "translated: 1 December 2026", or, where the
 * start and end differ, "translations: 1917 to 2021" (the earliest and the
 * latest translation included). '' when there are none.
 */
function opensiddur_translation_text( $start_value, $end_value ) {
    $start = opensiddur_parse_date_field( $start_value );
    $end   = opensiddur_parse_date_field( $end_value );
    if ( ! $start && ! $end ) {
        return '';
    }
    $era = function ( $d ) {
        return $d['year'] < 0 ? 'BCE' : '';
    };
    if ( ! $start || ! $end || $start === $end ) {
        $d = $start ? $start : $end;
        return 'translated: ' . opensiddur_date_text( $d, $era( $d ) );
    }
    return 'translations: ' . opensiddur_date_text( $start, $era( $start ) ) . ' to ' . opensiddur_date_text( $end, $era( $end ) );
}

/**
 * The date row for a post's byline, in the byline's label/content layout:
 * "Source date: 1766 (translated: 2021)". Without a source date, the
 * translation dates get the row ("Translated: 2021"); with neither, nothing.
 * With $invite, a source date spanning more than one year carries a link to
 * the contact form.
 */
function opensiddur_dates_rows_html( $post = null, $invite = true ) {
    $post = get_post( $post );
    if ( ! $post ) {
        return '';
    }
    $source      = opensiddur_date_range_text( get_post_meta( $post->ID, 'date_src_start', true ), get_post_meta( $post->ID, 'date_src_end', true ) );
    $translation = opensiddur_translation_text( get_post_meta( $post->ID, 'date_trans_start', true ), get_post_meta( $post->ID, 'date_trans_end', true ) );

    if ( '' === $source['text'] ) {
        if ( '' === $translation ) {
            return '';
        }
        // No source date: the translation dates get the row
        list( $label, $text ) = explode( ': ', $translation, 2 );
        return '<div class="byline-label">' . esc_html( ucfirst( $label ) ) . ':</div><div class="byline-content">' . esc_html( $text ) . '</div>';
    }

    $content = esc_html( $source['text'] );
    if ( '' !== $translation ) {
        $content .= ' (' . esc_html( $translation ) . ')';
    }
    if ( $invite && $source['range'] ) {
        $content .= ' <span class="date-precision-invite">· <a href="' . esc_url( home_url( '/contact/' ) ) . '" title="Tell us what you know about when this was written, and we will update its date">Know a more precise date? Let us know</a></span>';
    }
    return '<div class="byline-label">Source date:</div><div class="byline-content">' . $content . '</div>';
}

/* ---------------------------------------------------------------------------
 * When the body last changed
 * ------------------------------------------------------------------------- */

/** Record the time whenever a save changes a post's or page's body. */
add_action( 'post_updated', function ( $post_id, $after, $before ) {
    if ( ! in_array( $after->post_type, array( 'post', 'page' ), true ) ) {
        return;
    }
    if ( (string) $after->post_content !== (string) $before->post_content ) {
        update_post_meta( $post_id, OPENSIDDUR_CONTENT_MODIFIED_META, gmdate( 'Y-m-d H:i:s' ) );
    }
}, 10, 3 );

/**
 * When the post's body last changed (GMT, 'Y-m-d H:i:s'), from its saved
 * revisions: the newest revision whose body differs from the next one. Null
 * when the revisions don't show it (none kept, or all the same body).
 */
function opensiddur_content_modified_from_revisions( $post_id ) {
    $revisions = wp_get_post_revisions( $post_id, array( 'orderby' => 'date', 'order' => 'DESC', 'posts_per_page' => 50 ) );
    $revisions = array_values( array_filter( $revisions, function ( $r ) {
        return false === strpos( $r->post_name, 'autosave' );
    } ) );
    $current = (string) get_post_field( 'post_content', $post_id );
    // Walk back while the body is the current one; the oldest of those is when it became current
    $since = null;
    foreach ( $revisions as $i => $r ) {
        if ( (string) $r->post_content !== $current ) {
            return $since; // the body changed after this older revision
        }
        $since = $r->post_date_gmt;
    }
    return null; // the oldest kept revision already has this body: when it changed is unknown
}

/** The footer's "Last revised:" line, or '' when not known or no later than the post's date. */
function opensiddur_content_modified_line_html( $post = null, $format = 'j F Y' ) {
    $post = get_post( $post );
    if ( ! $post ) {
        return '';
    }
    $gmt = get_post_meta( $post->ID, OPENSIDDUR_CONTENT_MODIFIED_META, true );
    if ( ! $gmt ) {
        return '';
    }
    $local = get_date_from_gmt( $gmt, $format );
    if ( get_date_from_gmt( $gmt, 'Y-m-d' ) <= get_the_date( 'Y-m-d', $post ) ) {
        return ''; // not revised since it was shared
    }
    return '<div style="padding: 0px 10px 10px 10px;">'
        . '<span><strong>Last revised:</strong>&nbsp;&nbsp;&nbsp;</span>'
        . '<span>' . esc_html( $local ) . '</span>'
        . '</div>';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
    /**
     * Fill content_modified_gmt for published posts and pages that don't have
     * it, from their saved revisions where those show when the body last
     * changed. Posts whose revisions don't show it are left without one.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Report only.
     *
     * @when after_wp_load
     */
    WP_CLI::add_command( 'opensiddur backfill-content-modified', function ( $args, $assoc ) {
        $dry = ! empty( $assoc['dry-run'] );
        $ids = get_posts( array(
            'post_type'        => array( 'post', 'page' ),
            'post_status'      => 'publish',
            'posts_per_page'   => -1,
            'fields'           => 'ids',
            'suppress_filters' => true,
        ) );
        $set = $had = $unknown = 0;
        foreach ( $ids as $id ) {
            if ( get_post_meta( $id, OPENSIDDUR_CONTENT_MODIFIED_META, true ) ) {
                $had++;
                continue;
            }
            $gmt = opensiddur_content_modified_from_revisions( $id );
            if ( ! $gmt ) {
                $unknown++;
                continue;
            }
            $set++;
            if ( ! $dry ) {
                update_post_meta( $id, OPENSIDDUR_CONTENT_MODIFIED_META, $gmt );
            }
        }
        WP_CLI::log( "Already set: $had" );
        WP_CLI::log( ( $dry ? 'Would set: ' : 'Set: ' ) . $set );
        WP_CLI::log( "Not shown by the revisions (left without a date): $unknown" );
        WP_CLI::success( $dry ? 'Dry run: nothing changed.' : 'Done.' );
    } );
}
