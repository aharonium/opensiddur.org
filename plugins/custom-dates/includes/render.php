<?php
/**
 * Custom Dates: the [custom_dates] shortcode and the parts of its output.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_shortcode( 'custom_dates', 'cdates_shortcode' );

/**
 * [custom_dates] — the header of a date archive page (year, month or day):
 * links to the previous and next dates with resources, the page title, links
 * to the months (year pages) or a calendar of days (month and day pages), and
 * beside them a panel of progress figures and contributor thumbnails.
 *
 * Attributes:
 *   stats="true"            show the progress figures
 *   contributors="true"     show the contributor thumbnails
 *   thumb_size="100"        thumbnail width and height in pixels
 *   limit="49"              most thumbnails to show (0 = all); when there are
 *                           more, those with the most resources are shown
 *   show_names="true"       print names and counts under the thumbnails
 *
 * A thumbnail or name links to the same page filtered to that contributor
 * (?col=<user ID>); the filter itself is applied in includes/data.php.
 *
 * Outside a date archive it outputs nothing.
 */
function cdates_shortcode( $atts ) {
    $atts = shortcode_atts( array(
        'stats'        => 'true',
        'contributors' => 'true',
        'thumb_size'   => 100,
        'limit'        => 49,
        'show_names'   => 'true',
    ), $atts, 'custom_dates' );

    $p = cdates_current_period();
    if ( ! $p ) {
        return '';
    }

    wp_enqueue_style( 'custom-dates' );

    $show_stats        = filter_var( $atts['stats'], FILTER_VALIDATE_BOOLEAN );
    $show_contributors = filter_var( $atts['contributors'], FILTER_VALIDATE_BOOLEAN );
    $figures           = ( $show_stats || $show_contributors ) ? cdates_period_figures( $p ) : null;

    $out  = '<div class="cdates-header">';
    $out .= cdates_adjacent_links_html( $p );
    // The title on its own line, then a grid: the month links or calendar
    // with the progress figures under them (left), beside the contributor
    // thumbnails (right); one column on narrow screens.
    $contributors_html = '';
    if ( $show_contributors ) {
        $contributors_html = cdates_contributors_html( $p, $figures, array(
            'size'       => max( 24, (int) $atts['thumb_size'] ),
            'limit'      => max( 0, (int) $atts['limit'] ),
            'show_names' => filter_var( $atts['show_names'], FILTER_VALIDATE_BOOLEAN ),
        ) );
    }

    $out .= cdates_title_html( $p );
    $out .= '<div class="cdates-body' . ( $contributors_html ? '' : ' no-panel' ) . '">';

    $out .= '<div class="cdates-nav">';
    if ( 'year' === $p['type'] ) {
        $out .= cdates_year_months_html( $p );
        $out .= cdates_year_weeks_html( $p );
    } else {
        $out .= cdates_month_calendar_html( $p );
        if ( 'week' === $p['type'] && 'year' === $p['scope'] ) {
            $out .= cdates_year_weeks_html( $p );
        }
    }
    if ( $show_stats ) {
        $out .= '<section class="cdates-progress">' . cdates_stats_html( $p, $figures ) . '</section>';
    }
    $out .= '</div>';

    if ( $contributors_html ) {
        $out .= '<aside class="cdates-panel" aria-label="' . esc_attr( sprintf( 'Contributors in %s', cdates_period_label( $p ) ) ) . '">';
        $out .= $contributors_html;
        $out .= '</aside>';
    }

    $out .= '</div>';
    $out .= cdates_filter_message_html( $p );
    $out .= '</div>';
    return $out;
}

/** "Resources filtered by CONTRIBUTOR: “Name” (clear filter)", when ?col= is set. */
function cdates_filter_message_html( $p ) {
    $user_id = cdates_filter_user_id();
    if ( ! $user_id ) {
        return '';
    }
    $user = get_userdata( $user_id );
    $name = $user ? $user->display_name : '#' . $user_id;
    return '<div class="filter-message cdates-filter-message">Resources filtered by CONTRIBUTOR: “'
        . esc_html( $name ) . '” <a href="' . esc_url( cdates_period_link( $p ) ) . '">(clear filter)</a></div>';
}


/* ------------------------------------------------------------------------
 * Navigation (moved here from the child theme's inc/template-helpers.php)
 * --------------------------------------------------------------------- */

/**
 * Links to the nearest earlier and later year, month or day that has
 * published resources (skipping empty ones).
 */
function cdates_adjacent_links_html( $p ) {
    $prev_date = null;
    $next_date = null;
    foreach ( cdates_get_index()['posts'] as $post ) {
        if ( $post['d'] < $p['start'] ) {
            $prev_date = $post['d'];
        } elseif ( $post['d'] >= $p['end'] ) {
            $next_date = $post['d'];
            break;
        }
    }

    $word = $p['type']; // year, month, week or day
    $from = function ( $date ) use ( $p ) {
        return 'week' === $p['type'] ? cdates_week_of( $p['scope'], $date ) : cdates_period_from_date( $p['type'], $date );
    };

    $prev_html = '';
    if ( $prev_date ) {
        $q         = $from( $prev_date );
        $prev_html = '&#x1F844; (Previous ' . $word . ') :: <a href="' . esc_url( cdates_period_link( $q ) ) . '" class="prev-' . $word . '">&#x1F4C5; ' . esc_html( cdates_period_link_text( $q ) ) . '</a>';
    }
    $next_html = '';
    if ( $next_date ) {
        $q         = $from( $next_date );
        $next_html = '<a href="' . esc_url( cdates_period_link( $q ) ) . '" class="next-' . $word . '">&#x1F4C5; ' . esc_html( cdates_period_link_text( $q ) ) . '</a> :: (Next ' . $word . ') &#x1F846;';
    }

    return '<div class="datelink-row">'
        . '<div class="previous-datelink">' . $prev_html . '</div>'
        . '<div class="next-datelink">' . $next_html . '</div>'
        . '</div>';
}

/** The year, month or day period that contains a 'Y-m-d H:i:s' date. */
function cdates_period_from_date( $type, $date ) {
    $y = (int) substr( $date, 0, 4 );
    $m = (int) substr( $date, 5, 2 );
    $d = (int) substr( $date, 8, 2 );
    return cdates_period( $type, $y, $m, $d );
}

/**
 * "📅 Resources published in March 2018", with the year (on month pages) or
 * the month (on day pages) linked to its own page.
 */
function cdates_title_html( $p ) {
    $utc = new DateTimeZone( 'UTC' );
    switch ( $p['type'] ) {
        case 'year':
            $label = esc_html( $p['year'] );
            $lead  = 'Resources published in ';
            break;
        case 'month':
            $label = esc_html( wp_date( 'F', $p['start_ts'], $utc ) ) . ' '
                . '<a href="' . esc_url( get_year_link( $p['year'] ) ) . '">' . esc_html( $p['year'] ) . '</a>';
            $lead  = 'Resources published in ';
            break;
        case 'week':
            $lead  = 'Resources published in ';
            $range = esc_html( cdates_week_range_label( $p ) );
            if ( 'month' === $p['scope'] ) {
                // "the third week of December 2010 (12–18 December, in week 51 of 2010)"
                $c         = $p['container'];
                $year_week = cdates_week_of( 'year', $p['start'] );
                $label     = 'the ' . cdates_ordinal_word( $p['week'] ) . ' week of '
                    . '<a href="' . esc_url( cdates_period_link( $c ) ) . '">' . esc_html( wp_date( 'F Y', $c['start_ts'], $utc ) ) . '</a>'
                    . ' <span class="cdates-week-range">(' . $range . ', in <a href="' . esc_url( cdates_period_link( $year_week ) ) . '">'
                    . esc_html( cdates_period_label( $year_week ) ) . '</a>)</span>';
            } else {
                // "the 51st week of 2010 (12–18 December)"
                $label = 'the ' . esc_html( cdates_ordinal_number( $p['week'] ) ) . ' week of '
                    . '<a href="' . esc_url( get_year_link( $p['year'] ) ) . '">' . esc_html( $p['year'] ) . '</a>'
                    . ' <span class="cdates-week-range">(' . $range . ')</span>';
            }
            break;
        default:
            $label = esc_html( $p['day'] ) . ' '
                . '<a href="' . esc_url( get_month_link( $p['year'], $p['month'] ) ) . '">' . esc_html( wp_date( 'F Y', $p['start_ts'], $utc ) ) . '</a>';
            $lead  = 'Resources published on ';
    }

    return '<h2 class="category-title cdates-title"><strong>&#x1F4C5; ' . $lead . $label . '</strong></h2>';
}

/** Year pages: the months of that year that have resources, with counts. */
function cdates_year_months_html( $p ) {
    $counts = array();
    foreach ( cdates_get_index()['posts'] as $post ) {
        if ( $post['d'] >= $p['end'] ) {
            break;
        }
        if ( $post['d'] >= $p['start'] ) {
            $m            = (int) substr( $post['d'], 5, 2 );
            $counts[ $m ] = ( $counts[ $m ] ?? 0 ) + 1;
        }
    }
    if ( ! $counts ) {
        return '';
    }

    $utc = new DateTimeZone( 'UTC' );
    $out = '<ul class="year-month-links">';
    foreach ( $counts as $m => $n ) {
        $q    = cdates_period( 'month', $p['year'], $m );
        $out .= '<li><a href="' . esc_url( get_month_link( $p['year'], $m ) ) . '" class="year-month-link">'
            . esc_html( wp_date( 'F', $q['start_ts'], $utc ) ) . '</a>'
            . ' <span class="cdates-count">(' . esc_html( number_format_i18n( $n ) ) . ')</span></li>';
    }
    $out .= '</ul>';
    return $out;
}

/**
 * Month, week and day pages: a calendar of the month, with days that have
 * resources linked, and to the left of each row a link to that week of the
 * month ("first week", "second week" …; /2010/12/?week=3). On a day page
 * that day is marked as the current one; on a week page, that week's row
 * (a week of the month) or days (a week of the year, which may start in the
 * previous month: the calendar shows the month it starts in).
 */
function cdates_month_calendar_html( $p ) {
    $month = cdates_period( 'month', $p['year'], $p['month'] );

    $days = array();
    foreach ( cdates_get_index()['posts'] as $post ) {
        if ( $post['d'] >= $month['end'] ) {
            break;
        }
        if ( $post['d'] >= $month['start'] ) {
            $d          = (int) substr( $post['d'], 8, 2 );
            $days[ $d ] = ( $days[ $d ] ?? 0 ) + 1;
        }
    }

    $first_weekday = (int) gmdate( 'w', $month['start_ts'] ); // Sunday = 0
    $days_in_month = (int) gmdate( 't', $month['start_ts'] );
    $current_day   = ( 'day' === $p['type'] ) ? $p['day'] : 0;
    $current_week  = ( 'week' === $p['type'] && 'month' === $p['scope'] ) ? $p['week'] : 0;
    $year_week     = ( 'week' === $p['type'] && 'year' === $p['scope'] ) ? $p : null;

    $out  = '<div class="month-calendar" role="group" aria-label="' . esc_attr( cdates_period_label( $month ) ) . '">';
    $out .= '<div class="month-calendar-weekday month-calendar-week-heading"><span class="screen-reader-text">Week</span></div>';
    foreach ( array( 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat' ) as $weekday ) {
        $out .= '<div class="month-calendar-weekday">' . esc_html( $weekday ) . '</div>';
    }

    // Day numbers (0 = an empty cell), one row of seven per week.
    $cells = array_merge(
        array_fill( 0, $first_weekday, 0 ),
        range( 1, $days_in_month )
    );
    $cells = array_merge( $cells, array_fill( 0, ( 7 - count( $cells ) % 7 ) % 7, 0 ) );

    foreach ( array_chunk( $cells, 7 ) as $i => $row ) {
        $week = $i + 1;

        // The week link: "first week", with a count of its resources.
        $n = 0;
        foreach ( $row as $day ) {
            $n += $days[ $day ] ?? 0;
        }
        $classes = 'month-calendar-week' . ( $week === $current_week ? ' is-current' : '' );
        $text    = esc_html( cdates_ordinal_word( $week ) . ' week' );
        if ( $n ) {
            $w     = cdates_week_period( 'month', $p['year'], $p['month'], $week );
            $title = sprintf( _n( '%1$s: %2$s resource', '%1$s: %2$s resources', $n ), cdates_week_range_label( $w ), number_format_i18n( $n ) );
            $out  .= '<div class="' . $classes . ' has-posts"><a href="' . esc_url( cdates_period_link( $w ) ) . '" class="month-week-link" title="' . esc_attr( $title ) . '"'
                . ( $week === $current_week ? ' aria-current="page"' : '' ) . '>' . $text . '</a></div>';
        } else {
            $out .= '<div class="' . $classes . '">' . $text . '</div>';
        }

        foreach ( $row as $day ) {
            if ( ! $day ) {
                $out .= '<div></div>';
                continue;
            }
            $classes = 'month-calendar-day';
            if ( $day === $current_day ) {
                $classes .= ' is-current';
            }
            if ( $week === $current_week ) {
                $classes .= ' in-week';
            } elseif ( $year_week ) {
                $day_ts = gmmktime( 0, 0, 0, $p['month'], $day, $p['year'] );
                if ( $day_ts >= $year_week['start_ts'] && $day_ts < $year_week['end_ts'] ) {
                    $classes .= ' in-week';
                }
            }
            if ( isset( $days[ $day ] ) ) {
                $count = $days[ $day ];
                $title = sprintf( _n( '%s resource', '%s resources', $count ), number_format_i18n( $count ) );
                $out  .= '<div class="' . $classes . ' has-posts"><a href="' . esc_url( get_day_link( $p['year'], $p['month'], $day ) ) . '" class="month-day-link" title="' . esc_attr( $title ) . '"'
                    . ( $day === $current_day ? ' aria-current="page"' : '' ) . '>' . $day . '</a></div>';
            } else {
                $out .= '<div class="' . $classes . '">' . $day . '</div>';
            }
        }
    }
    $out .= '</div>';

    return $out;
}

/**
 * Year pages, and pages of a week of the year: the year's week numbers
 * (1–53), those with resources linked (/2010/?week=51), the current one
 * marked.
 */
function cdates_year_weeks_html( $p ) {
    $year  = cdates_period( 'year', $p['year'] );
    $count = cdates_week_count( $year );
    $fw    = (int) gmdate( 'w', $year['start_ts'] );

    $weeks = array();
    foreach ( cdates_get_index()['posts'] as $post ) {
        if ( $post['d'] >= $year['end'] ) {
            break;
        }
        if ( $post['d'] >= $year['start'] ) {
            $ts             = gmmktime( 0, 0, 0, (int) substr( $post['d'], 5, 2 ), (int) substr( $post['d'], 8, 2 ), $year['year'] );
            $n              = intdiv( (int) round( ( $ts - $year['start_ts'] ) / DAY_IN_SECONDS ) + $fw, 7 ) + 1;
            $weeks[ $n ]    = ( $weeks[ $n ] ?? 0 ) + 1;
        }
    }
    if ( ! $weeks ) {
        return '';
    }

    $current = ( 'week' === $p['type'] && 'year' === $p['scope'] ) ? $p['week'] : 0;

    $out  = '<div class="year-week-links">';
    $out .= '<span class="year-week-links-label">Weeks of ' . esc_html( $year['year'] ) . ':</span> ';
    $out .= '<ol>';
    for ( $week = 1; $week <= $count; $week++ ) {
        $classes = 'year-week' . ( $week === $current ? ' is-current' : '' );
        if ( isset( $weeks[ $week ] ) ) {
            $w     = cdates_week_period( 'year', $year['year'], 1, $week );
            $title = sprintf( _n( 'Week %1$s (%2$s): %3$s resource', 'Week %1$s (%2$s): %3$s resources', $weeks[ $week ] ), $week, cdates_week_range_label( $w ), number_format_i18n( $weeks[ $week ] ) );
            $out  .= '<li class="' . $classes . ' has-posts"><a href="' . esc_url( cdates_period_link( $w ) ) . '" title="' . esc_attr( $title ) . '"'
                . ( $week === $current ? ' aria-current="page"' : '' ) . '>' . $week . '</a></li>';
        } else {
            $out .= '<li class="' . $classes . '">' . $week . '</li>';
        }
    }
    $out .= '</ol></div>';
    return $out;
}


/* ------------------------------------------------------------------------
 * Progress figures
 * --------------------------------------------------------------------- */

function cdates_stats_html( $p, $f ) {
    $label      = cdates_period_label( $p );
    $prev       = $f['previous']['period'];
    $prev_label = cdates_period_label( $prev );
    $prev_link  = $f['previous']['posts'] > 0
        ? '<a href="' . esc_url( cdates_period_link( $prev ) ) . '">' . esc_html( $prev_label ) . '</a>'
        : esc_html( $prev_label );
    $in         = 'day' === $p['type'] ? 'on' : 'in';

    $num  = 'number_format_i18n';
    $size = function ( $bytes ) {
        return $bytes > 0 ? size_format( $bytes, $bytes >= MB_IN_BYTES ? 1 : 0 ) : '0 KB';
    };

    $rows = array();

    // Resources.
    $rows[] = array(
        'term'   => 'Resources published',
        'figure' => $num( $f['in_period']['posts'] ),
        'detail' => '',
        'prev'   => $f['previous']['posts'] ? $num( $f['previous']['posts'] ) : 'none',
        'total'  => cdates_total_html( 'Total resources', $num( $f['after']['posts'] ), $num( $f['before']['posts'] ), $f['before']['posts'], $f['after']['posts'] ),
    );

    // Text size.
    $rows[] = array(
        'term'   => 'Text published',
        'figure' => $size( $f['in_period']['bytes'] ),
        'detail' => '',
        'prev'   => $f['previous']['bytes'] ? $size( $f['previous']['bytes'] ) : 'none',
        'total'  => cdates_total_html( 'Total text', $size( $f['after']['bytes'] ), $size( $f['before']['bytes'] ), $f['before']['bytes'], $f['after']['bytes'] ),
    );

    // Contributors.
    $new = $f['in_period']['new_contributors'];
    $rows[] = array(
        'term'   => 'Contributors',
        'figure' => $num( $f['in_period']['contributors'] ),
        'detail' => $new ? sprintf( _n( ', %s for the first time', ', %s of them for the first time', $new ), $num( $new ) ) : '',
        'prev'   => $f['previous']['contributors'] ? $num( $f['previous']['contributors'] ) : 'none',
        'total'  => cdates_total_html( 'Total contributors', $num( $f['after']['contributors'] ), $num( $f['before']['contributors'] ), $f['before']['contributors'], $f['after']['contributors'] ),
    );

    $out  = '<h3 class="cdates-panel-heading">Project progress</h3>';
    $out .= '<dl class="cdates-stats">';
    foreach ( $rows as $row ) {
        $out .= '<div class="cdates-stat">';
        $out .= '<dt>' . esc_html( $row['term'] ) . '</dt>';
        $out .= '<dd class="cdates-stat-period"><span class="cdates-figure">' . esc_html( $row['figure'] ) . '</span> '
            . $in . ' ' . esc_html( $label ) . esc_html( $row['detail'] )
            . ' <span class="cdates-prev">(' . esc_html( $row['prev'] ) . ' ' . $in . ' ' . $prev_link . ')</span></dd>';
        $out .= '<dd class="cdates-stat-total">' . $row['total'] . '</dd>';
        $out .= '</div>';
    }
    $out .= '</dl>';

    return $out;
}

/** "Total resources: 1,234, up from 1,197 (+3.1%)". */
function cdates_total_html( $term, $after_label, $before_label, $before, $after ) {
    $html = esc_html( $term ) . ': <strong>' . esc_html( $after_label ) . '</strong>';
    if ( $after === $before ) {
        return $html . ' (unchanged)';
    }
    if ( $before <= 0 ) {
        return $html . ' (the first)';
    }
    $pct = ( $after - $before ) / $before * 100;
    $pct = $pct >= 10 ? number_format_i18n( $pct ) : number_format_i18n( $pct, 1 );
    return $html . ', up from ' . esc_html( $before_label ) . ' <span class="cdates-change">(+' . esc_html( $pct ) . '%)</span>';
}


/* ------------------------------------------------------------------------
 * Contributors
 * --------------------------------------------------------------------- */

function cdates_contributors_html( $p, $f, $args ) {
    $counts = $f['in_period']['counts'];
    if ( ! $counts ) {
        return '';
    }

    $ids     = array_keys( $counts );
    $records = function_exists( 'fc_get_contributor_records' )
        ? fc_get_contributor_records( $ids )
        : cdates_contributor_records_fallback( $ids );

    // When there are more than the limit, the ones with the most resources
    // show; the rest are drawn hidden, revealed by "and N more contributors"
    // (or all shown when ?contributors=all, the link's no-JavaScript fallback).
    $total     = count( $records );
    $extra_ids = array();
    $show_all  = isset( $_GET['contributors'] ) && 'all' === $_GET['contributors'];
    $hidden    = 0;
    if ( $args['limit'] && ! $show_all ) {
        // Count thumbnails, not accounts: a person's accounts share one.
        $items = function_exists( 'fc_group_siblings' ) ? fc_group_siblings( $records ) : array_map( function ( $r ) {
            return array( $r );
        }, $records );
        if ( count( $items ) > $args['limit'] ) {
            $item_total = function ( $members ) use ( $counts ) {
                $n = 0;
                foreach ( $members as $m ) {
                    $n += $counts[ $m['author_id'] ] ?? 0;
                }
                return $n;
            };
            usort( $items, function ( $a, $b ) use ( $item_total ) {
                return $item_total( $b ) <=> $item_total( $a );
            } );
            foreach ( array_slice( $items, $args['limit'] ) as $members ) {
                $hidden++;
                foreach ( $members as $m ) {
                    $extra_ids[] = (int) $m['author_id'];
                }
            }
        }
    }


    // Then alphabetically by last name (display name for accounts without one).
    usort( $records, function ( $a, $b ) {
        return strcasecmp( cdates_sort_name( $a ), cdates_sort_name( $b ) );
    } );

    $in  = 'day' === $p['type'] ? 'on' : 'in';
    $out = '<h3 class="cdates-panel-heading">Contributors ' . $in . ' ' . esc_html( cdates_period_label( $p ) ) . '</h3>';

    // "and N more contributors": the last item in the row of thumbnails, so it
    // sits beside the last one shown (or starts a row of its own if need be).
    $more = '';
    if ( $hidden && function_exists( 'fc_render_contributors' ) ) {
        wp_enqueue_script( 'custom-dates' );
        $all_url = add_query_arg( 'contributors', 'all', remove_query_arg( 'contributors' ) ) . '#cdates-contributors';
        $more    = '<div class="cdates-more"><a href="' . esc_url( $all_url ) . '" class="cdates-show-all" data-target="cdates-contributors">'
            . esc_html( sprintf( _n( 'and %s more contributor', 'and %s more contributors', $hidden ), number_format_i18n( $hidden ) ) ) . '</a></div>';
    }

    if ( function_exists( 'fc_render_contributors' ) ) {
        $out .= fc_render_contributors( $records, array(
            'size'        => $args['size'],
            'show_names'  => $args['show_names'],
            'counts'      => $counts,
            'show_counts' => true,
            'link'        => function ( $r ) use ( $p ) {
                return cdates_filter_link( $p, $r['author_id'] );
            },
            'selected'    => cdates_filter_user_id(),
            // One ringed thumbnail per person with several accounts, opening
            // into the accounts (each with its role, count and filter link).
            'group_siblings' => true,
            'extra_ids'   => $extra_ids,
            'id'          => 'cdates-contributors',
            'class'       => 'cdates-contributors',
            'after'       => $more,
        ) );
    } else {
        $links = array();
        foreach ( $records as $r ) {
            $links[] = '<a href="' . esc_url( cdates_filter_link( $p, $r['author_id'] ) ) . '">' . esc_html( $r['display_name'] ) . '</a> ('
                . esc_html( number_format_i18n( $counts[ $r['author_id'] ] ?? 0 ) ) . ')';
        }
        $out .= '<p class="cdates-contributors">' . implode( ', ', $links ) . '</p>';
    }

    return $out;
}

/** Sort key: last name, then first name; display name when there is no last name. */
function cdates_sort_name( $r ) {
    $last = trim( (string) ( $r['last_name'] ?? '' ) );
    if ( '' === $last ) {
        return (string) ( $r['display_name'] ?? '' );
    }
    return $last . ' ' . trim( (string) ( $r['first_name'] ?? '' ) );
}

/** Minimal records when the Featured Contributors plugin is not active. */
function cdates_contributor_records_fallback( $ids ) {
    $records = array();
    foreach ( $ids as $id ) {
        $user = get_userdata( $id );
        if ( ! $user ) {
            continue;
        }
        $records[] = array(
            'author_id'         => (int) $id,
            'display_name'      => $user->display_name,
            'first_name'        => $user->first_name,
            'last_name'         => $user->last_name,
            'avatar_url'        => get_avatar_url( $id ),
            'profile_page_link' => home_url( '/profile/' . $user->user_nicename ),
        );
    }
    return $records;
}
