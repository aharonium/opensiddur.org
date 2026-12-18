<?php
/**
 * Settings: defaults, reading, and the month → category lists.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** The civil months, in order, as they are written in the settings. */
function crd_civil_month_names() {
    return array( 'January', 'February', 'March', 'April', 'May', 'June', 'July',
        'August', 'September', 'October', 'November', 'December' );
}

/**
 * The Jewish months, in order from Tishrei, as they are written in the settings.
 * "Adar" is the month in an ordinary year, and also Adar II in a leap year
 * unless "Adar II" has its own line.
 */
function crd_jewish_month_names() {
    return array( 'Tishrei', 'Heshvan', 'Kislev', 'Tevet', 'Shevat', 'Adar I', 'Adar', 'Adar II',
        'Nissan', 'Iyyar', 'Sivan', 'Tammuz', 'Av', 'Elul' );
}

/** Other spellings accepted in the settings, all lower case, mapped to the names above. */
function crd_month_aliases() {
    return array(
        'jan' => 'January', 'feb' => 'February', 'mar' => 'March', 'apr' => 'April',
        'jun' => 'June', 'jul' => 'July', 'aug' => 'August', 'sep' => 'September',
        'sept' => 'September', 'oct' => 'October', 'nov' => 'November', 'dec' => 'December',
        'tishri' => 'Tishrei', 'tishre' => 'Tishrei',
        'cheshvan' => 'Heshvan', 'heshvan' => 'Heshvan', 'marheshvan' => 'Heshvan',
        'marcheshvan' => 'Heshvan', 'ḥeshvan' => 'Heshvan', 'hesvan' => 'Heshvan',
        'kislew' => 'Kislev', 'teves' => 'Tevet', 'tevet' => 'Tevet',
        'shvat' => 'Shevat', 'shevat' => 'Shevat', 'sh\'vat' => 'Shevat',
        'adar 1' => 'Adar I', 'adar rishon' => 'Adar I', 'adar alef' => 'Adar I',
        'adar 2' => 'Adar II', 'adar sheni' => 'Adar II', 'adar bet' => 'Adar II',
        'nisan' => 'Nissan', 'iyar' => 'Iyyar', 'iyyar' => 'Iyyar',
        'tamuz' => 'Tammuz', 'menachem av' => 'Av', 'menaḥem av' => 'Av',
    );
}

function crd_defaults() {
    return array(
        // When each week's digest ends: the latest of these moments before the
        // digest is built. The Friday cron job runs a little after it.
        'cutoff_day'      => 5,          // 0 = Sunday … 5 = Friday
        'cutoff_time'     => '02:30',
        'timezone'        => 'America/New_York',
        'days'            => 7,
        'order'           => 'newest',   // newest | oldest
        'feed_title'      => 'Open Siddur Project — new this week',
        'feed_url'        => 'https://raw.githubusercontent.com/aharonium/opensiddur.org/master/feeds/weekly-digest.xml',
        'excerpt_words'   => 40,
        'thumb_size'      => 'thumbnail',
        'thumb_px'        => 100,
        'desc_title'      => 1,          // put the title inside each item's description
        'fallback_image'  => '',
        'upcoming_on'     => 1,
        'upcoming_days'   => 7,
        'upcoming_pos'    => 'last',     // first | last
        'upcoming_title'  => 'Coming up in %s',
        'civil_months'    => implode( ":\n", crd_civil_month_names() ) . ':',
        'jewish_months'   => implode( ":\n", crd_jewish_month_names() ) . ':',
    );
}

function crd_settings() {
    $saved = get_option( 'crd_settings', array() );
    return array_merge( crd_defaults(), is_array( $saved ) ? $saved : array() );
}

function crd_timezone( $s = null ) {
    $s = $s ?: crd_settings();
    try {
        return new DateTimeZone( $s['timezone'] );
    } catch ( Exception $e ) {
        return new DateTimeZone( 'America/New_York' );
    }
}

/**
 * Reads a textarea of lines like "Nissan: 123, 456" into
 * array( 'Nissan' => array( 123, 456 ) ). Unknown month names are returned
 * in $unknown so the settings page can point them out.
 */
function crd_parse_month_lists( $text, $known, &$unknown = array() ) {
    $aliases = crd_month_aliases();
    $lower   = array();
    foreach ( $known as $name ) {
        $lower[ strtolower( $name ) ] = $name;
    }
    $out = array();
    foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
        $line = trim( $line );
        if ( '' === $line || '#' === $line[0] || false === strpos( $line, ':' ) ) {
            continue;
        }
        list( $name, $ids ) = array_map( 'trim', explode( ':', $line, 2 ) );
        $key  = strtolower( preg_replace( '/\s+/', ' ', $name ) );
        $name = $lower[ $key ] ?? ( $aliases[ $key ] ?? null );
        if ( null === $name || ! in_array( $name, $known, true ) ) {
            $unknown[] = $line;
            continue;
        }
        preg_match_all( '/\d+/', $ids, $m );
        $ids = array_map( 'intval', $m[0] );
        $out[ $name ] = array_values( array_unique( array_merge( $out[ $name ] ?? array(), $ids ) ) );
    }
    return $out;
}
