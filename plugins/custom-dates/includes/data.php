<?php
/**
 * Custom Dates: data.
 *
 * One compact index of every published post (date, text size, contributing
 * users), built from three database queries and cached as a transient. Every
 * figure on a date page is worked out from this index, so a date page costs
 * no more database work than a cache lookup once the index exists.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const CDATES_INDEX_TRANSIENT = 'cdates_index_v2';

/**
 * The index of published posts.
 *
 * Returns:
 *   'posts' => list of [ 'i' => post ID,
 *                        'd' => 'Y-m-d H:i:s' (post_date, site time),
 *                        'b' => bytes of post_content,
 *                        'u' => contributing user IDs ], oldest first
 *   'first' => [ user ID => date of that user's first published post ]
 *
 * Contributing users are the post's Co-Authors Plus authors when it has any,
 * otherwise its post_author, and only users with the contributor or author
 * role count (as in contributors_by_id.json).
 */
function cdates_get_index() {
    static $index = null;
    if ( null !== $index ) {
        return $index;
    }

    $cached = get_transient( CDATES_INDEX_TRANSIENT );
    if ( is_array( $cached ) && isset( $cached['posts'], $cached['first'] ) ) {
        $index = $cached;
        return $index;
    }

    $index = cdates_build_index();
    set_transient( CDATES_INDEX_TRANSIENT, $index, 12 * HOUR_IN_SECONDS );
    return $index;
}

function cdates_build_index() {
    global $wpdb;

    // 1. Published posts, oldest first.
    $rows = $wpdb->get_results(
        "SELECT ID, post_date, post_author, LENGTH(post_content) AS bytes
           FROM {$wpdb->posts}
          WHERE post_type = 'post' AND post_status = 'publish'
          ORDER BY post_date ASC, ID ASC",
        ARRAY_A
    );

    // 2. Users who count as contributors, keyed by ID, and lookups from the
    //    names Co-Authors Plus uses in its author term slugs.
    $eligible = array();
    $by_slug  = array();
    $users    = get_users( array(
        'role__in' => array( 'contributor', 'author' ),
        'fields'   => array( 'ID', 'user_nicename', 'user_login' ),
    ) );
    foreach ( $users as $user ) {
        $id              = (int) $user->ID;
        $eligible[ $id ] = true;
        $by_slug[ sanitize_title( $user->user_login ) ] = $id;
        $by_slug[ $user->user_nicename ]                = $id; // nicename wins if they clash
    }

    // 3. Co-Authors Plus author terms on posts ("cap-<nicename>"; very old
    //    terms may lack the prefix). Guest authors match no user and drop out.
    $coauthors = array();
    if ( taxonomy_exists( 'author' ) || cdates_has_author_terms() ) {
        $rels = $wpdb->get_results(
            "SELECT tr.object_id, t.slug
               FROM {$wpdb->term_relationships} tr
               JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
               JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
              WHERE tt.taxonomy = 'author'",
            ARRAY_A
        );
        foreach ( $rels as $rel ) {
            $slug = preg_replace( '/^cap-/', '', $rel['slug'] );
            if ( isset( $by_slug[ $slug ] ) ) {
                $coauthors[ (int) $rel['object_id'] ][] = $by_slug[ $slug ];
            }
        }
    }

    $posts = array();
    $first = array();
    foreach ( $rows as $row ) {
        $post_id = (int) $row['ID'];
        $ids     = $coauthors[ $post_id ] ?? array( (int) $row['post_author'] );
        $ids     = array_values( array_unique( array_filter( $ids, function ( $id ) use ( $eligible ) {
            return isset( $eligible[ $id ] );
        } ) ) );

        foreach ( $ids as $id ) {
            if ( ! isset( $first[ $id ] ) ) {
                $first[ $id ] = $row['post_date']; // rows are oldest first
            }
        }

        $posts[] = array(
            'i' => $post_id,
            'd' => $row['post_date'],
            'b' => (int) $row['bytes'],
            'u' => $ids,
        );
    }

    return array(
        'posts' => $posts,
        'first' => $first,
        'built' => current_time( 'mysql' ),
    );
}

/** True if the database holds Co-Authors Plus terms even when the plugin is off. */
function cdates_has_author_terms() {
    global $wpdb;
    return (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'author' LIMIT 1" );
}

/** Forget the index; the next date page rebuilds it. */
function cdates_flush_index() {
    delete_transient( CDATES_INDEX_TRANSIENT );
}

// A post entering or leaving "published", or a published post changing.
add_action( 'transition_post_status', function ( $new, $old, $post ) {
    if ( 'post' === $post->post_type && ( 'publish' === $new || 'publish' === $old ) ) {
        cdates_flush_index();
    }
}, 10, 3 );
add_action( 'deleted_post', 'cdates_flush_index' );
// Co-authors added or removed.
add_action( 'set_object_terms', function ( $object_id, $terms, $tt_ids, $taxonomy ) {
    if ( 'author' === $taxonomy ) {
        cdates_flush_index();
    }
}, 10, 4 );
// Users gaining or losing the contributor/author role.
add_action( 'set_user_role', 'cdates_flush_index' );
add_action( 'add_user_role', 'cdates_flush_index' );
add_action( 'remove_user_role', 'cdates_flush_index' );
add_action( 'deleted_user', 'cdates_flush_index' );


/* ------------------------------------------------------------------------
 * Periods
 * --------------------------------------------------------------------- */

/**
 * The date archive being viewed, or null.
 *
 * Returns [ 'type' => 'year'|'month'|'day', 'year', 'month', 'day',
 *           'start', 'end' ('Y-m-d H:i:s', end exclusive) ].
 */
function cdates_current_period() {
    global $wp_query;
    if ( ! is_date() || ! $wp_query ) {
        return null;
    }
    return cdates_query_period( $wp_query );
}

/**
 * The period a date-archive query asks for. On year and month pages a valid
 * ?week=N narrows it to that week of the year or month (see
 * cdates_week_period()); an invalid one is ignored and the whole year or
 * month shows.
 */
function cdates_query_period( $query ) {
    $year  = (int) $query->get( 'year' );
    $month = (int) $query->get( 'monthnum' );
    $day   = (int) $query->get( 'day' );

    if ( $query->is_day() ) {
        return cdates_period( 'day', $year, $month, $day );
    }

    $scope = $query->is_month() ? 'month' : ( $query->is_year() ? 'year' : '' );
    if ( ! $scope ) {
        return null;
    }
    $week = cdates_requested_week();
    if ( $week ) {
        $w = cdates_week_period( $scope, $year, $month, $week );
        if ( $w ) {
            return $w;
        }
    }
    return 'month' === $scope ? cdates_period( 'month', $year, $month ) : cdates_period( 'year', $year );
}

/** The week number in ?week=, or 0. */
function cdates_requested_week() {
    return isset( $_GET['week'] ) ? absint( $_GET['week'] ) : 0;
}

/** Builds a period array; out-of-range parts (month 0, month 13) roll over. */
function cdates_period( $type, $year, $month = 1, $day = 1 ) {
    // gmmktime() rolls month 0 / 13 and day 0 / 32 over to the right date.
    // Timestamps here stand for site-local calendar dates; they are only ever
    // formatted in UTC, so the site's Alaska time zone never shifts a day.
    switch ( $type ) {
        case 'year':
            $start_ts = gmmktime( 0, 0, 0, 1, 1, (int) $year );
            break;
        case 'month':
            $start_ts = gmmktime( 0, 0, 0, (int) $month, 1, (int) $year );
            break;
        default:
            $start_ts = gmmktime( 0, 0, 0, (int) $month, (int) $day, (int) $year );
    }

    $y = (int) gmdate( 'Y', $start_ts );
    $m = (int) gmdate( 'n', $start_ts );
    $d = (int) gmdate( 'j', $start_ts );

    switch ( $type ) {
        case 'year':
            $end_ts = gmmktime( 0, 0, 0, 1, 1, $y + 1 );
            break;
        case 'month':
            $end_ts = gmmktime( 0, 0, 0, $m + 1, 1, $y );
            break;
        default:
            $end_ts = gmmktime( 0, 0, 0, $m, $d + 1, $y );
    }

    return array(
        'type'     => $type,
        'year'     => $y,
        'month'    => $m,
        'day'      => $d,
        'start_ts' => $start_ts,
        'end_ts'   => $end_ts,
        'start'    => gmdate( 'Y-m-d H:i:s', $start_ts ),
        'end'      => gmdate( 'Y-m-d H:i:s', $end_ts ),
    );
}


/* ------------------------------------------------------------------------
 * Weeks
 *
 * Weeks run Sunday to Saturday, like the rows of the month calendar, and are
 * numbered within a month (1–6) or within a year (1–53, or 54 in a leap year
 * that starts on a Saturday). Week 1 starts on the 1st of the month or on
 * 1 January, so the first and last weeks may be shorter than seven days:
 * week N of a month is row N of that month's calendar.
 *   /2010/12/?week=3   the third week of December 2010 (12–18 December)
 *   /2010/?week=51     the 51st week of 2010 (12–18 December)
 * --------------------------------------------------------------------- */

/** How many weeks a year or month period has. */
function cdates_week_count( $container ) {
    $first_weekday = (int) gmdate( 'w', $container['start_ts'] ); // Sunday = 0
    $days          = (int) round( ( $container['end_ts'] - $container['start_ts'] ) / DAY_IN_SECONDS );
    return (int) ceil( ( $first_weekday + $days ) / 7 );
}

/**
 * Week $n of a month ($scope 'month') or year ($scope 'year'), or null when
 * there is no such week. Besides the usual period keys it has 'scope',
 * 'week', 'weeks' (how many the month or year has) and 'container' (the
 * month or year period); 'month' and 'day' are those of its first day.
 */
function cdates_week_period( $scope, $year, $month, $n ) {
    $c     = 'month' === $scope ? cdates_period( 'month', $year, $month ) : cdates_period( 'year', $year );
    $count = cdates_week_count( $c );
    $n     = (int) $n;
    if ( $n < 1 || $n > $count ) {
        return null;
    }

    $first_weekday = (int) gmdate( 'w', $c['start_ts'] );
    $start_ts      = max( $c['start_ts'], $c['start_ts'] + ( 7 * ( $n - 1 ) - $first_weekday ) * DAY_IN_SECONDS );
    $end_ts        = min( $c['end_ts'], $c['start_ts'] + ( 7 * $n - $first_weekday ) * DAY_IN_SECONDS );

    return array(
        'type'      => 'week',
        'scope'     => $scope,
        'week'      => $n,
        'weeks'     => $count,
        'container' => $c,
        'year'      => $c['year'],
        'month'     => (int) gmdate( 'n', $start_ts ),
        'day'       => (int) gmdate( 'j', $start_ts ),
        'start_ts'  => $start_ts,
        'end_ts'    => $end_ts,
        'start'     => gmdate( 'Y-m-d H:i:s', $start_ts ),
        'end'       => gmdate( 'Y-m-d H:i:s', $end_ts ),
    );
}

/** The week of a month or year ($scope) that holds a 'Y-m-d H:i:s' date. */
function cdates_week_of( $scope, $date ) {
    $y  = (int) substr( $date, 0, 4 );
    $m  = (int) substr( $date, 5, 2 );
    $d  = (int) substr( $date, 8, 2 );
    $c  = 'month' === $scope ? cdates_period( 'month', $y, $m ) : cdates_period( 'year', $y );
    $ts = gmmktime( 0, 0, 0, $m, $d, $y );
    $n  = intdiv( (int) round( ( $ts - $c['start_ts'] ) / DAY_IN_SECONDS ) + (int) gmdate( 'w', $c['start_ts'] ), 7 ) + 1;
    return cdates_week_period( $scope, $y, $m, $n );
}

/** "first" … "sixth" (month weeks never go past six). */
function cdates_ordinal_word( $n ) {
    $words = array( 1 => 'first', 'second', 'third', 'fourth', 'fifth', 'sixth' );
    return $words[ $n ] ?? $n . 'th';
}

/** "1st", "2nd", "3rd", "11th", "22nd", "51st". */
function cdates_ordinal_number( $n ) {
    $n = (int) $n;
    if ( in_array( $n % 100, array( 11, 12, 13 ), true ) ) {
        return $n . 'th';
    }
    $suffixes = array( 1 => 'st', 2 => 'nd', 3 => 'rd' );
    return $n . ( $suffixes[ $n % 10 ] ?? 'th' );
}

/** The days a week covers: "12–18 December", "28 November – 4 December", "1 December". */
function cdates_week_range_label( $w ) {
    $utc     = new DateTimeZone( 'UTC' );
    $last_ts = $w['end_ts'] - DAY_IN_SECONDS;
    if ( $last_ts <= $w['start_ts'] ) {
        return wp_date( 'j F', $w['start_ts'], $utc );
    }
    if ( gmdate( 'n', $last_ts ) === gmdate( 'n', $w['start_ts'] ) ) {
        return gmdate( 'j', $w['start_ts'] ) . '–' . wp_date( 'j F', $last_ts, $utc );
    }
    return wp_date( 'j F', $w['start_ts'], $utc ) . ' – ' . wp_date( 'j F', $last_ts, $utc );
}

/** The calendar period just before this one (the previous year, month, week or day). */
function cdates_previous_period( $p ) {
    if ( 'week' === $p['type'] ) {
        if ( $p['week'] > 1 ) {
            return cdates_week_period( $p['scope'], $p['year'], $p['container']['month'], $p['week'] - 1 );
        }
        // The last week of the previous month or year.
        $c = 'month' === $p['scope']
            ? cdates_period( 'month', $p['year'], $p['container']['month'] - 1 )
            : cdates_period( 'year', $p['year'] - 1 );
        return cdates_week_period( $p['scope'], $c['year'], $c['month'], cdates_week_count( $c ) );
    }
    switch ( $p['type'] ) {
        case 'year':
            return cdates_period( 'year', $p['year'] - 1 );
        case 'month':
            return cdates_period( 'month', $p['year'], $p['month'] - 1 );
        default:
            return cdates_period( 'day', $p['year'], $p['month'], $p['day'] - 1 );
    }
}

/** "2018", "March 2018", "the third week of March 2018", "the 11th week of 2018", "14 March 2018". */
function cdates_period_label( $p ) {
    $utc = new DateTimeZone( 'UTC' );
    switch ( $p['type'] ) {
        case 'year':
            return (string) $p['year'];
        case 'month':
            return wp_date( 'F Y', $p['start_ts'], $utc );
        case 'week':
            if ( 'month' === $p['scope'] ) {
                return 'the ' . cdates_ordinal_word( $p['week'] ) . ' week of ' . wp_date( 'F Y', $p['container']['start_ts'], $utc );
            }
            return 'the ' . cdates_ordinal_number( $p['week'] ) . ' week of ' . $p['year'];
        default:
            return wp_date( 'j F Y', $p['start_ts'], $utc );
    }
}

/** The label as link text: "Third week of March 2018", "11th week of 2018". */
function cdates_period_link_text( $p ) {
    $label = cdates_period_label( $p );
    if ( 0 === strpos( $label, 'the ' ) ) {
        $label = substr( $label, 4 );
    }
    return ucfirst( $label );
}

function cdates_period_link( $p ) {
    if ( 'week' === $p['type'] ) {
        return add_query_arg( 'week', $p['week'], cdates_period_link( $p['container'] ) );
    }
    switch ( $p['type'] ) {
        case 'year':
            return get_year_link( $p['year'] );
        case 'month':
            return get_month_link( $p['year'], $p['month'] );
        default:
            return get_day_link( $p['year'], $p['month'], $p['day'] );
    }
}


/* ------------------------------------------------------------------------
 * Figures
 * --------------------------------------------------------------------- */

/**
 * Everything the stats panel and the contributor list need for one period.
 *
 * in_period:  posts, bytes, contributors (count), new_contributors (first
 *             post in this period), counts ([user ID => posts], most first)
 * before:     running totals of posts, bytes, contributors before the period
 * after:      the same totals at the end of the period
 * previous:   posts, bytes, contributors in the previous calendar period
 */
function cdates_period_figures( $p ) {
    $index = cdates_get_index();
    $prev  = cdates_previous_period( $p );

    $f = array(
        'in_period' => array( 'posts' => 0, 'bytes' => 0, 'contributors' => 0, 'new_contributors' => 0, 'counts' => array() ),
        'before'    => array( 'posts' => 0, 'bytes' => 0, 'contributors' => 0 ),
        'after'     => array( 'posts' => 0, 'bytes' => 0, 'contributors' => 0 ),
        'previous'  => array( 'posts' => 0, 'bytes' => 0, 'contributors' => 0, 'period' => $prev ),
    );

    $prev_users = array();

    // 'Y-m-d H:i:s' strings sort the same way as the dates they hold.
    foreach ( $index['posts'] as $post ) {
        $d = $post['d'];
        if ( $d >= $p['end'] ) {
            break; // oldest first: nothing later matters
        }
        if ( $d < $p['start'] ) {
            $f['before']['posts']++;
            $f['before']['bytes'] += $post['b'];
            if ( $d >= $prev['start'] && $d < $prev['end'] ) {
                $f['previous']['posts']++;
                $f['previous']['bytes'] += $post['b'];
                foreach ( $post['u'] as $id ) {
                    $prev_users[ $id ] = true;
                }
            }
            continue;
        }
        $f['in_period']['posts']++;
        $f['in_period']['bytes'] += $post['b'];
        foreach ( $post['u'] as $id ) {
            $f['in_period']['counts'][ $id ] = ( $f['in_period']['counts'][ $id ] ?? 0 ) + 1;
        }
    }

    $f['after']['posts'] = $f['before']['posts'] + $f['in_period']['posts'];
    $f['after']['bytes'] = $f['before']['bytes'] + $f['in_period']['bytes'];

    foreach ( $index['first'] as $id => $first ) {
        if ( $first < $p['start'] ) {
            $f['before']['contributors']++;
        } elseif ( $first < $p['end'] ) {
            $f['in_period']['new_contributors']++;
        }
    }
    $f['after']['contributors']       = $f['before']['contributors'] + $f['in_period']['new_contributors'];
    $f['in_period']['contributors']   = count( $f['in_period']['counts'] );
    $f['previous']['contributors']    = count( $prev_users );

    arsort( $f['in_period']['counts'] );

    return $f;
}


/* ------------------------------------------------------------------------
 * Contributor filter: /2026/10/?col=123 lists only that user's resources
 * --------------------------------------------------------------------- */

/** The user ID in ?col=, or 0. */
function cdates_filter_user_id() {
    return isset( $_GET['col'] ) ? absint( $_GET['col'] ) : 0;
}

/** IDs of posts in a period (credited to a user, unless $user_id is 0), in date order. */
function cdates_user_post_ids( $p, $user_id ) {
    $ids = array();
    foreach ( cdates_get_index()['posts'] as $post ) {
        if ( $post['d'] >= $p['end'] ) {
            break;
        }
        if ( $post['d'] >= $p['start'] && ( ! $user_id || in_array( $user_id, $post['u'], true ) ) ) {
            $ids[] = $post['i'];
        }
    }
    return $ids;
}

/** A date page's link filtered to one contributor. */
function cdates_filter_link( $p, $user_id ) {
    return add_query_arg( 'col', (int) $user_id, cdates_period_link( $p ) );
}

add_action( 'pre_get_posts', function ( $query ) {
    if ( is_admin() || ! $query->is_main_query() || ! $query->is_date() ) {
        return;
    }
    $p       = cdates_query_period( $query );
    $user_id = cdates_filter_user_id();
    // A week page (?week=N) lists only that week's resources, and ?col= only
    // one contributor's; both narrow the list to IDs taken from the index.
    if ( ! $p || ( ! $user_id && 'week' !== $p['type'] ) ) {
        return;
    }

    $ids = cdates_user_post_ids( $p, $user_id );
    $query->set( 'post__in', $ids ? $ids : array( 0 ) );
} );

// Week pages have a feed of their own: the date archive's feed with the same
// ?week= (/2010/12/feed/?week=3), which pre_get_posts above narrows to the
// week. WordPress prints no feed link for date archives, so add one.
function cdates_feed_link( $p ) {
    $base = 'week' === $p['type'] ? $p['container'] : $p;
    $url  = trailingslashit( cdates_period_link( $base ) ) . 'feed/';
    if ( 'week' === $p['type'] ) {
        $url = add_query_arg( 'week', $p['week'], $url );
    }
    return $url;
}

add_action( 'wp_head', function () {
    if ( is_feed() ) {
        return;
    }
    $p = cdates_current_period();
    if ( ! $p || 'week' !== $p['type'] ) {
        return;
    }
    $title = sprintf( '%s » %s Feed', get_bloginfo( 'name' ), cdates_period_link_text( $p ) );
    echo '<link rel="alternate" type="application/rss+xml" title="' . esc_attr( $title ) . '" href="' . esc_url( cdates_feed_link( $p ) ) . '" />' . "\n";
} );

// The browser tab of a week page (and, through wp_get_document_title(), the
// title of its feed): "Third week of December 2010".
add_filter( 'document_title_parts', function ( $parts ) {
    $p = cdates_current_period();
    if ( $p && 'week' === $p['type'] ) {
        $parts['title'] = cdates_period_link_text( $p );
    }
    return $parts;
} );
