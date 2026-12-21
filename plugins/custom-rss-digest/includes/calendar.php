<?php
/**
 * The civil, Jewish and Islamic dates of the coming days, and what the month
 * lists link for them.
 *
 * Jewish dates come from PHP's intl extension (ICU's Hebrew calendar) or, if
 * that is missing, from the calendar extension; Islamic dates from intl's
 * Umm al-Qura calendar (local moon sightings can differ by a day). Each day is
 * taken by its civil date: a date that begins at that evening's sunset is not
 * counted until the next day.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function crd_is_jewish_leap_year( $year ) {
    return ( ( 7 * $year + 1 ) % 19 ) < 7;
}

/** An ICU calendar set to noon UTC of a civil date, or null without intl. */
function crd_icu_calendar( $type, $y, $m, $d ) {
    if ( ! class_exists( 'IntlCalendar' ) ) {
        return null;
    }
    $cal = IntlCalendar::createInstance( 'UTC', 'en_US@calendar=' . $type );
    if ( ! $cal ) {
        return null;
    }
    $cal->clear();
    $cal->setTime( gmmktime( 12, 0, 0, $m, $d, $y ) * 1000 );
    return $cal;
}

/**
 * The Jewish date of a civil date ('Y-m-d'), as
 * array( 'name' => 'Adar II', 'year' => 5787, 'day' => 14 ), or null if
 * neither extension is available.
 */
function crd_jewish_date_of( $ymd ) {
    list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );

    // Month numbers counted from Tishrei = 0. In an ordinary year Adar is 6,
    // as Adar II is in a leap year; 5 (Adar I) occurs only in leap years.
    $month = null;
    $cal   = crd_icu_calendar( 'hebrew', $y, $m, $d );
    if ( $cal ) {
        $month = $cal->get( IntlCalendar::FIELD_MONTH );
        $year  = $cal->get( IntlCalendar::FIELD_YEAR );
        $day   = $cal->get( IntlCalendar::FIELD_DAY_OF_MONTH );
    } elseif ( function_exists( 'jdtojewish' ) ) {
        list( $jm, $day, $year ) = array_map( 'intval', explode( '/', jdtojewish( gregoriantojd( $m, $d, $y ) ) ) );
        $month = $jm - 1;
    }
    if ( null === $month ) {
        return null;
    }

    $names = array( 'Tishrei', 'Heshvan', 'Kislev', 'Tevet', 'Shevat', 'Adar I', 'Adar',
        'Nissan', 'Iyyar', 'Sivan', 'Tammuz', 'Av', 'Elul' );
    $name  = $names[ $month ] ?? null;
    if ( 'Adar' === $name && crd_is_jewish_leap_year( $year ) ) {
        $name = 'Adar II';
    }
    return $name ? array( 'name' => $name, 'year' => $year, 'day' => $day ) : null;
}

/** The Islamic (Umm al-Qura) date of a civil date, or null without intl. */
function crd_islamic_date_of( $ymd ) {
    list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );
    $cal = crd_icu_calendar( 'islamic-umalqura', $y, $m, $d );
    if ( ! $cal ) {
        return null;
    }
    $names = crd_islamic_month_names();
    return array(
        'name' => $names[ $cal->get( IntlCalendar::FIELD_MONTH ) ],
        'year' => $cal->get( IntlCalendar::FIELD_YEAR ),
        'day'  => $cal->get( IntlCalendar::FIELD_DAY_OF_MONTH ),
    );
}

/**
 * The dates of each of the $days days from $start ('Y-m-d'):
 * array( array( 'jewish' => …, 'islamic' => …, 'civil' => … ), … ),
 * each array( 'name', 'year', 'day' ) or null.
 */
function crd_days_ahead( $start, $days ) {
    $out  = array();
    $date = new DateTime( $start . ' 12:00:00', new DateTimeZone( 'UTC' ) );
    for ( $i = 0; $i < max( 1, (int) $days ); $i++ ) {
        $ymd   = $date->format( 'Y-m-d' );
        $out[] = array(
            'jewish'  => crd_jewish_date_of( $ymd ),
            'islamic' => crd_islamic_date_of( $ymd ),
            'civil'   => array(
                'name' => crd_civil_month_names()[ (int) $date->format( 'n' ) - 1 ],
                'year' => (int) $date->format( 'Y' ),
                'day'  => (int) $date->format( 'j' ),
            ),
        );
        $date->modify( '+1 day' );
    }
    return $out;
}

/** The months met in the coming days, in order (Jewish, then Islamic, then civil within a day). */
function crd_months_ahead( $start, $days ) {
    $seen = array();
    $out  = array();
    foreach ( crd_days_ahead( $start, $days ) as $day ) {
        foreach ( $day as $kind => $date ) {
            if ( $date && ! isset( $seen[ $kind . $date['name'] . $date['year'] ] ) ) {
                $seen[ $kind . $date['name'] . $date['year'] ] = true;
                $out[] = array( 'kind' => $kind, 'name' => $date['name'], 'year' => $date['year'] );
            }
        }
    }
    return $out;
}

/**
 * The rules that apply to a date of a kind. Adar II uses Adar's lines when it
 * has none of its own.
 */
function crd_rules_for( $kind, $date, $rules ) {
    $month = $date['name'];
    if ( 'jewish' === $kind && 'Adar II' === $month ) {
        $own = array_filter( $rules['jewish'], function ( $r ) { return 'Adar II' === $r['month']; } );
        if ( ! $own ) {
            $month = 'Adar';
        }
    }
    return array_filter( $rules[ $kind ], function ( $r ) use ( $month, $date ) {
        return $r['month'] === $month && $date['day'] >= $r['from'] && $date['day'] <= $r['to'];
    } );
}

/** A post's short title: the part after " | " (the English), up to " — ". */
function crd_post_short_title( $post ) {
    $title = crd_plain( $post->post_title );
    if ( false !== strpos( $title, ' | ' ) ) {
        $title = trim( substr( $title, strpos( $title, ' | ' ) + 3 ) );
    }
    $cut = mb_strpos( $title, ' — ' );
    return false !== $cut ? trim( mb_substr( $title, 0, $cut ) ) : $title;
}

/**
 * What the month lists link for the coming days, grouped by month in the
 * order the months come, each thing only once and only under the first month
 * that names it; months with nothing to show are left out.
 * array( array( 'label' => 'Tevet 5787', 'links' => array( array( 'url' => …, 'text' => … ), … ) ), … )
 *
 * Categories with no published posts, and posts that aren't published, are skipped.
 */
function crd_upcoming_groups( $start, $s = null ) {
    $s      = $s ?: crd_settings();
    $rules  = crd_all_month_rules( $s );
    $groups = array();
    $used   = array();
    foreach ( crd_days_ahead( $start, $s['upcoming_days'] ) as $day ) {
        foreach ( $day as $kind => $date ) {
            if ( ! $date ) {
                continue;
            }
            $key = $kind . $date['name'] . $date['year'];
            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = array( 'label' => $date['name'] . ' ' . $date['year'], 'links' => array() );
            }
            foreach ( crd_rules_for( $kind, $date, $rules ) as $rule ) {
                foreach ( $rule['items'] as $item ) {
                    $id = $item[0] . $item[1];
                    if ( isset( $used[ $id ] ) ) {
                        continue;
                    }
                    $used[ $id ] = true;
                    if ( 'c' === $item[0] ) {
                        $term = get_term( $item[1], 'category' );
                        if ( $term && ! is_wp_error( $term ) && $term->count > 0 ) {
                            $groups[ $key ]['links'][] = array( 'url' => get_category_link( $term ), 'text' => crd_plain( $term->name ) );
                        }
                    } else {
                        $post = get_post( $item[1] );
                        if ( $post && 'publish' === $post->post_status ) {
                            $groups[ $key ]['links'][] = array( 'url' => get_permalink( $post ), 'text' => crd_post_short_title( $post ) );
                        }
                    }
                }
            }
        }
    }
    return array_values( array_filter( $groups, function ( $g ) { return (bool) $g['links']; } ) );
}
