<?php
/**
 * The civil and Jewish months of the coming days, and the categories the
 * settings list for them.
 *
 * Jewish dates come from PHP's intl extension (ICU's Hebrew calendar) or, if
 * that is missing, from the calendar extension. Each day is taken by its civil
 * date: the Jewish date that begins at that evening's sunset is not counted
 * until the next day.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function crd_is_jewish_leap_year( $year ) {
    return ( ( 7 * $year + 1 ) % 19 ) < 7;
}

/**
 * The Jewish month and year of a civil date ('Y-m-d'), as
 * array( 'name' => 'Adar II', 'year' => 5787 ), or null if neither
 * extension is available.
 */
function crd_jewish_month_of( $ymd ) {
    list( $y, $m, $d ) = array_map( 'intval', explode( '-', $ymd ) );

    // Month numbers counted from Tishrei = 0. In an ordinary year Adar is 6,
    // as Adar II is in a leap year; 5 (Adar I) occurs only in leap years.
    $month = null;
    $year  = null;
    if ( class_exists( 'IntlCalendar' ) ) {
        $cal = IntlCalendar::createInstance( 'UTC', 'en_US@calendar=hebrew' );
        if ( $cal ) {
            $cal->clear();
            $cal->setTime( gmmktime( 12, 0, 0, $m, $d, $y ) * 1000 );
            $month = $cal->get( IntlCalendar::FIELD_MONTH );
            $year  = $cal->get( IntlCalendar::FIELD_YEAR );
        }
    }
    if ( null === $month && function_exists( 'jdtojewish' ) ) {
        list( $jm, , $jy ) = array_map( 'intval', explode( '/', jdtojewish( gregoriantojd( $m, $d, $y ) ) ) );
        $month = $jm - 1;
        $year  = $jy;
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
    return $name ? array( 'name' => $name, 'year' => $year ) : null;
}

/**
 * The months met in the days from $start ('Y-m-d') for $days days, in order:
 * array( array( 'kind' => 'jewish'|'civil', 'name' => 'Tevet', 'year' => 5787 ), … ).
 * In each day, the Jewish month comes before the civil one.
 */
function crd_months_ahead( $start, $days ) {
    $seen  = array();
    $out   = array();
    $date  = new DateTime( $start . ' 12:00:00', new DateTimeZone( 'UTC' ) );
    for ( $i = 0; $i < max( 1, (int) $days ); $i++ ) {
        $jewish = crd_jewish_month_of( $date->format( 'Y-m-d' ) );
        $civil  = array( 'name' => crd_civil_month_names()[ (int) $date->format( 'n' ) - 1 ], 'year' => (int) $date->format( 'Y' ) );
        foreach ( array( 'jewish' => $jewish, 'civil' => $civil ) as $kind => $month ) {
            if ( ! $month ) {
                continue;
            }
            $key = $kind . $month['name'] . $month['year'];
            if ( ! isset( $seen[ $key ] ) ) {
                $seen[ $key ] = true;
                $out[]        = array( 'kind' => $kind, 'name' => $month['name'], 'year' => $month['year'] );
            }
        }
        $date->modify( '+1 day' );
    }
    return $out;
}

/**
 * The category IDs listed in the settings for a month. Adar II falls back to
 * Adar's list when it has none of its own.
 */
function crd_month_category_ids( $month, $s = null ) {
    $s = $s ?: crd_settings();
    if ( 'civil' === $month['kind'] ) {
        $lists = crd_parse_month_lists( $s['civil_months'], crd_civil_month_names() );
        return $lists[ $month['name'] ] ?? array();
    }
    $lists = crd_parse_month_lists( $s['jewish_months'], crd_jewish_month_names() );
    if ( 'Adar II' === $month['name'] && empty( $lists['Adar II'] ) ) {
        return $lists['Adar'] ?? array();
    }
    return $lists[ $month['name'] ] ?? array();
}

/**
 * The months ahead with their categories (each category only under the first
 * month that lists it), leaving out months with no categories:
 * array( array( 'label' => 'Tevet 5787', 'terms' => array( WP_Term, … ) ), … ).
 */
function crd_upcoming_categories( $start, $s = null ) {
    $s     = $s ?: crd_settings();
    $used  = array();
    $out   = array();
    foreach ( crd_months_ahead( $start, $s['upcoming_days'] ) as $month ) {
        $terms = array();
        foreach ( crd_month_category_ids( $month, $s ) as $id ) {
            if ( isset( $used[ $id ] ) ) {
                continue;
            }
            $term = get_term( $id, 'category' );
            if ( $term && ! is_wp_error( $term ) ) {
                $used[ $id ] = true;
                $terms[]     = $term;
            }
        }
        if ( $terms ) {
            $out[] = array(
                'label' => $month['name'] . ' ' . $month['year'],
                'terms' => $terms,
            );
        }
    }
    return $out;
}
