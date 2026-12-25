<?php
/**
 * Settings: defaults, reading, and the month lists.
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
 * unless "Adar II" has lines of its own.
 */
function crd_jewish_month_names() {
    return array( 'Tishrei', 'Heshvan', 'Kislev', 'Tevet', 'Shevat', 'Adar I', 'Adar', 'Adar II',
        'Nissan', 'Iyyar', 'Sivan', 'Tammuz', 'Av', 'Elul' );
}

/** The Islamic months (Umm al-Qura calendar), in order from Muharram. */
function crd_islamic_month_names() {
    return array( 'Muharram', 'Safar', 'Rabi al-Awwal', 'Rabi al-Thani', 'Jumada al-Ula',
        'Jumada al-Akhirah', 'Rajab', 'Shaban', 'Ramadan', 'Shawwal', 'Dhu al-Qadah', 'Dhu al-Hijjah' );
}

/** Other spellings accepted in the settings, all lower case, mapped to the names above. */
function crd_month_aliases() {
    return array(
        'jan' => 'January', 'feb' => 'February', 'mar' => 'March', 'apr' => 'April',
        'jun' => 'June', 'jul' => 'July', 'aug' => 'August', 'sep' => 'September',
        'sept' => 'September', 'oct' => 'October', 'nov' => 'November', 'dec' => 'December',
        'tishri' => 'Tishrei', 'tishre' => 'Tishrei',
        'cheshvan' => 'Heshvan', 'marheshvan' => 'Heshvan', 'marcheshvan' => 'Heshvan',
        'marḥeshvan' => 'Heshvan', 'ḥeshvan' => 'Heshvan', 'hesvan' => 'Heshvan',
        'kislew' => 'Kislev', 'teves' => 'Tevet', 'ṭevet' => 'Tevet',
        'shvat' => 'Shevat', 'shəvat' => 'Shevat', "sh'vat" => 'Shevat',
        'adar rishon' => 'Adar I', 'adar alef' => 'Adar I',
        'adar sheni' => 'Adar II', 'adar bet' => 'Adar II',
        'nisan' => 'Nissan', 'iyar' => 'Iyyar',
        'tamuz' => 'Tammuz', 'menachem av' => 'Av', 'menaḥem av' => 'Av',
        'ramadhan' => 'Ramadan', 'shawal' => 'Shawwal', "sha'ban" => 'Shaban', 'shaaban' => 'Shaban',
        'muharam' => 'Muharram', 'dhul hijjah' => 'Dhu al-Hijjah', 'dhu al-hijja' => 'Dhu al-Hijjah',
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
        'excerpt_full'    => 1,          // show hand-written excerpts in full
        'link_color'      => '#2980b9',  // the Zoho template's link blue
        'thumb_size'      => 'thumbnail',
        'thumb_px'        => 100,
        'desc_title'      => 0,          // put the title inside each item's description (off: the email template shows it)
        'fallback_image'  => '',
        'heading_on'      => 1,          // first item: the digest's dates, linked to the month's date page
        'prev_mode'       => 'off',      // off | once | always: add the week before's resources
        'prev_once_end'   => '',         // with 'once': the date the digest's week ends (Y-m-d)
        'prev_title'      => 'Resources from last week',
        'upcoming_on'     => 1,
        'upcoming_days'   => 7,
        'upcoming_pos'    => 'last',     // first | last
        'upcoming_title'  => 'Coming up in %s',
        'civil_months'    => implode( ":\n", crd_civil_month_names() ) . ':',
        'jewish_months'   => implode( ":\n", crd_jewish_month_names() ) . ':',
        'islamic_months'  => 'Ramadan:',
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
 * Reads a month list. Each line is a month name, optionally a day or a range
 * of days, a colon, and what to link, in order, separated by commas:
 *
 *     Nissan: 1216, 409, 1078
 *     Tishrei 1-10: 5090, 406          # the Days of Awe
 *     Tevet 13: https://opensiddur.org/?p=31723
 *     December 24: 6788, p31723
 *
 * A number is a category ID; "p" and a number, or a link ending in ?p=<number>,
 * is a post. Everything after " #" is a note and is ignored, as are lines
 * starting with #.
 *
 * Returns a list of array( 'month' => name, 'from' => day, 'to' => day,
 * 'items' => array( array( 'c', 123 ), array( 'p', 456 ) ), 'line' => text ).
 * Lines naming no known month, and pieces of lines that are neither a number,
 * a post nor a note, are returned in $unknown.
 */
function crd_parse_month_lists( $text, $known, &$unknown = array() ) {
    $aliases = crd_month_aliases();
    $lower   = array();
    foreach ( $known as $name ) {
        $lower[ mb_strtolower( $name ) ] = $name;
    }
    $rules = array();
    foreach ( preg_split( '/\R/u', (string) $text ) as $line ) {
        $line = trim( $line );
        if ( '' === $line || '#' === $line[0] ) {
            continue;
        }
        $body = trim( preg_replace( '/\s#.*$/u', '', $line ) );
        if ( false === strpos( $body, ':' ) ) {
            $unknown[] = $line;
            continue;
        }
        list( $head, $rest ) = array_map( 'trim', explode( ':', $body, 2 ) );
        preg_match( '/^(.*?)(?:\s+(\d{1,2})(?:\s*[-–]\s*(\d{1,2}))?)?$/u', $head, $m );
        $key  = mb_strtolower( preg_replace( '/\s+/u', ' ', $m[1] ) );
        $name = $lower[ $key ] ?? ( $aliases[ $key ] ?? null );
        if ( null === $name || ! in_array( $name, $known, true ) ) {
            $unknown[] = $line;
            continue;
        }
        $from = ! empty( $m[2] ) ? (int) $m[2] : 1;
        $to   = ! empty( $m[3] ) ? (int) $m[3] : ( ! empty( $m[2] ) ? $from : 31 );

        $items = array();
        foreach ( preg_split( '/[\s,]+/u', $rest, -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
            if ( preg_match( '/^\d+$/', $token ) ) {
                $items[] = array( 'c', (int) $token );
            } elseif ( preg_match( '/^p:?(\d+)$/i', $token, $t ) || preg_match( '/[?&]p=(\d+)/', $token, $t ) ) {
                $items[] = array( 'p', (int) $t[1] );
            } else {
                $unknown[] = $line;
                break;
            }
        }
        $rules[] = array( 'month' => $name, 'from' => $from, 'to' => $to, 'items' => $items, 'line' => $line );
    }
    return $rules;
}

/** All three lists, keyed by kind. */
function crd_all_month_rules( $s = null, &$unknown = array() ) {
    $s = $s ?: crd_settings();
    return array(
        'jewish'  => crd_parse_month_lists( $s['jewish_months'], crd_jewish_month_names(), $unknown ),
        'islamic' => crd_parse_month_lists( $s['islamic_months'], crd_islamic_month_names(), $unknown ),
        'civil'   => crd_parse_month_lists( $s['civil_months'], crd_civil_month_names(), $unknown ),
    );
}
