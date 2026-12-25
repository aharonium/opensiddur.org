<?php
/**
 * Builds the weekly digest feed.
 *
 * The digest covers whole weeks that end at a fixed moment (by default Friday
 * 02:30 New York time): each build takes the latest such moment before it and
 * the seven days before that. A Friday build after the cutoff therefore always
 * yields the same week, however often it is run, and consecutive weeks meet
 * without gap or overlap.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The digest's week: array( 'start' => DateTimeImmutable, 'end' => DateTimeImmutable ),
 * in the settings' time zone. The week includes posts published after 'start'
 * up to and including 'end'.
 *
 * @param string|null $end A date or date and time ("2026-12-18" or "2026-12-18 05:00",
 *                         in the settings' time zone) to end the week at instead.
 */
function crd_window( $end = null, $s = null ) {
    $s  = $s ?: crd_settings();
    $tz = crd_timezone( $s );

    if ( $end ) {
        $e = new DateTimeImmutable( $end, $tz );
        if ( ! preg_match( '/\d:\d/', $end ) ) {
            // A bare date ends at that day's cutoff time.
            $e = $e->setTime( ...array_map( 'intval', explode( ':', $s['cutoff_time'] ) ) );
        }
    } else {
        $now = new DateTimeImmutable( 'now', $tz );
        list( $h, $i ) = array_map( 'intval', explode( ':', $s['cutoff_time'] ) );
        $e = $now->setTime( $h, $i );
        for ( $n = 0; $n < 8 && ( (int) $e->format( 'w' ) !== (int) $s['cutoff_day'] || $e > $now ); $n++ ) {
            $e = $e->modify( '-1 day' )->setTime( $h, $i );
        }
    }
    return array(
        'start' => $e->modify( '-' . max( 1, (int) $s['days'] ) . ' days' ),
        'end'   => $e,
    );
}

/** Published posts of the week, newest or oldest first as the settings say. */
function crd_window_posts( $window, $s = null ) {
    $s     = $s ?: crd_settings();
    $utc   = new DateTimeZone( 'UTC' );
    $query = new WP_Query( array(
        'post_type'           => 'post',
        'post_status'         => 'publish',
        'posts_per_page'      => -1,
        'orderby'             => array( 'date' => 'oldest' === $s['order'] ? 'ASC' : 'DESC', 'ID' => 'ASC' ),
        'ignore_sticky_posts' => true,
        'no_found_rows'       => true,
        'suppress_filters'    => true, // keep post-order plugins out of it
        'date_query'          => array(
            array(
                'column'    => 'post_date_gmt',
                'after'     => $window['start']->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
                'before'    => $window['end']->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
                'inclusive' => true,
            ),
        ),
    ) );
    // 'inclusive' covers both ends; drop a post that falls exactly on the start,
    // since it belongs to the week before.
    $start = $window['start']->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
    return array_values( array_filter( $query->posts, function ( $p ) use ( $start ) {
        return $p->post_date_gmt > $start;
    } ) );
}

/** The link colour from the settings, as a safe #rrggbb. */
function crd_link_color( $s ) {
    return preg_match( '/^#[0-9a-f]{6}$/i', $s['link_color'] ?? '' ) ? $s['link_color'] : '#2980b9';
}

/** Removes characters XML 1.0 does not allow. */
function crd_clean( $text ) {
    return (string) preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $text );
}

function crd_x( $text ) {
    return htmlspecialchars( crd_clean( $text ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
}

function crd_cdata( $text ) {
    return '<![CDATA[' . str_replace( ']]>', ']]]]><![CDATA[>', crd_clean( $text ) ) . ']]>';
}

/** Plain text from HTML or text with entities (title markers like &#x1F4D6; become the emoji). */
function crd_plain( $html ) {
    return trim( html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
}

function crd_post_title( $post ) {
    return crd_plain( $post->post_title );
}

/**
 * The post's excerpt as HTML: a hand-written excerpt in full (with its italics
 * and bold), unless the settings say to cut it too; otherwise the start of the
 * post's text, cut to the set number of words.
 */
function crd_post_excerpt_html( $post, $s ) {
    $manual = '' !== trim( $post->post_excerpt );
    if ( $manual && ! empty( $s['excerpt_full'] ) ) {
        $html = wp_kses( $post->post_excerpt, array( 'em' => array(), 'i' => array(), 'strong' => array(), 'b' => array() ) );
        $html = preg_replace( '/\s+/u', ' ', trim( $html ) );
        // Keep characters as characters (title markers, Hebrew), and escape only what HTML needs.
        $html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $html = str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $html );
        return preg_replace( '#&lt;(/?)(em|i|strong|b)&gt;#i', '<$1$2>', $html );
    }
    return esc_html( crd_post_excerpt( $post, $s ) );
}

/** The excerpt as plain text, cut to the set number of words. */
function crd_post_excerpt( $post, $s ) {
    $text = '' !== trim( $post->post_excerpt ) ? $post->post_excerpt : strip_shortcodes( $post->post_content );
    $text = crd_plain( preg_replace( '/<(br|\/p|\/div|\/h\d|\/li)[^>]*>/i', '$0 ', $text ) );
    $text = preg_replace( '/\s+/u', ' ', $text );
    return wp_trim_words( $text, max( 5, (int) $s['excerpt_words'] ), ' …' );
}

/** Contributor names: Co-Authors Plus authors when it is active, else the post's author. */
function crd_post_contributors( $post ) {
    $names = array();
    if ( function_exists( 'get_coauthors' ) ) {
        foreach ( get_coauthors( $post->ID ) as $author ) {
            $names[] = $author->display_name;
        }
    }
    if ( ! $names ) {
        $names[] = get_the_author_meta( 'display_name', $post->post_author );
    }
    return array_values( array_unique( array_filter( array_map( 'crd_plain', $names ) ) ) );
}

function crd_join_names( $names ) {
    if ( count( $names ) < 2 ) {
        return implode( '', $names );
    }
    $last = array_pop( $names );
    return implode( ', ', $names ) . ' and ' . $last;
}

/**
 * The featured image at the thumbnail size, as array( url, width, height, path ),
 * or the fallback image (url only), or null.
 */
function crd_post_thumbnail( $post, $s ) {
    $id = get_post_thumbnail_id( $post );
    if ( $id ) {
        $src = wp_get_attachment_image_src( $id, $s['thumb_size'] );
        if ( $src && $src[0] ) {
            $path = '';
            $file = get_attached_file( $id );
            if ( $file ) {
                $candidate = trailingslashit( dirname( $file ) ) . wp_basename( $src[0] );
                $path      = file_exists( $candidate ) ? $candidate : ( file_exists( $file ) && wp_basename( $file ) === wp_basename( $src[0] ) ? $file : '' );
            }
            return array(
                'url'    => $src[0],
                'width'  => (int) $src[1],
                'height' => (int) $src[2],
                'path'   => $path,
                'mime'   => get_post_mime_type( $id ) ?: 'image/jpeg',
            );
        }
    }
    if ( $s['fallback_image'] ) {
        return array( 'url' => $s['fallback_image'], 'width' => 0, 'height' => 0, 'path' => '', 'mime' => '' );
    }
    return null;
}

/**
 * An item's description: a two-cell table, thumbnail on the left and title,
 * contributors, date and excerpt on the right, styled inline so email
 * programs keep the layout.
 */
function crd_item_html( $post, $s ) {
    $link  = get_permalink( $post );
    $title = crd_post_title( $post );
    $thumb = crd_post_thumbnail( $post, $s );
    $px    = max( 40, (int) $s['thumb_px'] );
    $date  = wp_date( 'j F Y', strtotime( $post->post_date_gmt . ' UTC' ), crd_timezone( $s ) );
    $names = crd_join_names( crd_post_contributors( $post ) );
    $meta  = ( $names ? 'by ' . $names . ' · ' : '' ) . $date;

    $font = "font-family:Arial,Helvetica,sans-serif;";
    $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:100%;margin:0 0 4px 0;"><tr>';

    if ( $thumb ) {
        $h = ( $thumb['width'] && $thumb['height'] ) ? (int) round( $thumb['height'] * $px / $thumb['width'] ) : 0;
        $html .= '<td width="' . ( $px + 14 ) . '" valign="top" style="width:' . ( $px + 14 ) . 'px;vertical-align:top;padding:2px 14px 0 0;">'
            . '<a href="' . esc_url( $link ) . '"><img src="' . esc_url( $thumb['url'] ) . '" width="' . $px . '"'
            . ( $h ? ' height="' . $h . '"' : '' ) . ' alt="" style="display:block;border:0;outline:none;text-decoration:none;width:' . $px . 'px;'
            . ( $h ? 'height:' . $h . 'px;' : 'height:auto;' ) . 'max-width:' . $px . 'px;"></a></td>';
    }

    $html .= '<td valign="top" style="vertical-align:top;' . $font . '">';
    if ( ! empty( $s['desc_title'] ) ) {
        $html .= '<p style="margin:0 0 4px 0;font-size:17px;line-height:1.3;font-weight:bold;">'
            . '<a href="' . esc_url( $link ) . '" style="color:' . crd_link_color( $s ) . ';text-decoration:none;">' . esc_html( $title ) . '</a></p>';
    }
    $html .= '<p style="margin:0 0 6px 0;font-size:13px;line-height:1.4;color:#666666;">' . esc_html( $meta ) . '</p>';
    $excerpt = crd_post_excerpt_html( $post, $s );
    if ( '' !== $excerpt ) {
        $html .= '<p dir="auto" style="margin:0;font-size:15px;line-height:1.45;color:#222222;text-align:start;">' . $excerpt . '</p>';
    }
    $html .= '</td></tr></table>';
    return $html;
}

/**
 * Whether the digest for this week includes the week before it: never, every
 * week, or only in the digest whose week ends on the date chosen in the settings.
 */
function crd_previous_applies( $window, $s ) {
    if ( 'always' === $s['prev_mode'] ) {
        return true;
    }
    return 'once' === $s['prev_mode'] && $s['prev_once_end'] === $window['end']->format( 'Y-m-d' );
}

/**
 * The extra item listing the week before's resources (a small thumbnail, the
 * title and contributors for each), or null if it is off or that week had none.
 */
function crd_previous_item( $window, $s ) {
    if ( ! crd_previous_applies( $window, $s ) ) {
        return null;
    }
    $prev  = array( 'start' => $window['start']->modify( '-' . max( 1, (int) $s['days'] ) . ' days' ), 'end' => $window['start'] );
    $posts = crd_window_posts( $prev, $s );
    if ( ! $posts ) {
        return null;
    }
    $color = crd_link_color( $s );
    $font  = 'font-family:Arial,Helvetica,sans-serif;';
    $px    = 60;
    $title = str_replace( '%s', $prev['end']->format( 'j F Y' ), $s['prev_title'] );
    $html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:100%;">';
    if ( ! empty( $s['desc_title'] ) ) {
        $html .= '<tr><td colspan="2" style="' . $font . 'padding:0 0 8px 0;font-size:17px;line-height:1.3;font-weight:bold;color:#222222;">' . esc_html( $title ) . '</td></tr>';
    }
    foreach ( $posts as $post ) {
        $link  = get_permalink( $post );
        $thumb = crd_post_thumbnail( $post, $s );
        $names = crd_join_names( crd_post_contributors( $post ) );
        $date  = wp_date( 'j F Y', strtotime( $post->post_date_gmt . ' UTC' ), crd_timezone( $s ) );
        $html .= '<tr><td width="' . ( $px + 12 ) . '" valign="top" style="width:' . ( $px + 12 ) . 'px;vertical-align:top;padding:0 12px 10px 0;">';
        if ( $thumb ) {
            $h = ( $thumb['width'] && $thumb['height'] ) ? (int) round( $thumb['height'] * $px / $thumb['width'] ) : 0;
            $html .= '<a href="' . esc_url( $link ) . '"><img src="' . esc_url( $thumb['url'] ) . '" width="' . $px . '"' . ( $h ? ' height="' . $h . '"' : '' )
                . ' alt="" style="display:block;border:0;outline:none;text-decoration:none;width:' . $px . 'px;' . ( $h ? 'height:' . $h . 'px;' : 'height:auto;' ) . '"></a>';
        }
        $html .= '</td><td valign="top" style="vertical-align:top;padding:0 0 10px 0;' . $font . '">'
            . '<p style="margin:0 0 2px 0;font-size:15px;line-height:1.35;font-weight:bold;"><a href="' . esc_url( $link ) . '" style="color:' . $color . ';text-decoration:none;">' . esc_html( crd_post_title( $post ) ) . '</a></p>'
            . '<p style="margin:0;font-size:13px;line-height:1.4;color:#666666;">' . esc_html( ( $names ? 'by ' . $names . ' · ' : '' ) . $date ) . '</p>'
            . '</td></tr>';
    }
    $html .= '</table>';

    return array(
        'title'   => $title,
        'link'    => home_url( '/' ),
        'guid'    => home_url( '/?weekly-digest=' . $window['end']->format( 'Y-m-d' ) . '-previous' ),
        'date'    => $prev['end'],
        'html'    => $html,
        'creator' => array(),
        'cats'    => array(),
        'thumb'   => null,
        'count'   => count( $posts ),
    );
}

/** The extra item linking what the month lists give for the days ahead, or null if there is nothing. */
function crd_upcoming_item( $window, $s ) {
    if ( empty( $s['upcoming_on'] ) ) {
        return null;
    }
    $groups = crd_upcoming_groups( $window['end']->format( 'Y-m-d' ), $s );
    if ( ! $groups ) {
        return null;
    }
    $font  = 'font-family:Arial,Helvetica,sans-serif;';
    $html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:100%;"><tr><td style="' . $font . '">';
    if ( ! empty( $s['desc_title'] ) ) {
        $html .= '<p style="margin:0 0 6px 0;font-size:17px;line-height:1.3;font-weight:bold;color:#222222;">' . esc_html( crd_upcoming_title( $groups ) ) . '</p>';
    }
    foreach ( $groups as $g ) {
        $links = array();
        foreach ( $g['links'] as $l ) {
            $links[] = '<a href="' . esc_url( $l['url'] ) . '" style="color:' . crd_link_color( $s ) . ';text-decoration:none;">' . esc_html( $l['text'] ) . '</a>';
        }
        $html .= '<p style="margin:0 0 6px 0;font-size:15px;line-height:1.5;color:#222222;"><strong>' . esc_html( $g['label'] ) . ':</strong> ' . implode( ' · ', $links ) . '</p>';
    }
    $html .= '</td></tr></table>';

    $date = $window['end']->format( 'Y-m-d' );
    return array(
        'title'   => crd_upcoming_title( $groups ),
        'link'    => home_url( '/' ),
        'guid'    => home_url( '/?weekly-digest=' . $date . '-upcoming' ),
        'date'    => $window['end'],
        'html'    => $html,
        'creator' => array(),
        'cats'    => array(),
        'thumb'   => null,
    );
}

function crd_upcoming_title( $groups ) {
    $labels = array();
    foreach ( $groups as $g ) {
        $labels[] = $g['label'];
    }
    $s = crd_settings();
    $months = crd_join_names( $labels );
    return false !== strpos( $s['upcoming_title'], '%s' ) ? str_replace( '%s', $months, $s['upcoming_title'] ) : trim( $s['upcoming_title'] . ' ' . $months );
}

/**
 * A range of dates in one calendar: "18–25 December 2026",
 * "27 November – 4 December 2026", "29 December 2026 – 5 January 2027".
 * Each date is array( 'name' => month, 'year' => …, 'day' => … ).
 */
function crd_date_range_text( $a, $b ) {
    if ( $a['year'] !== $b['year'] ) {
        return "{$a['day']} {$a['name']} {$a['year']} – {$b['day']} {$b['name']} {$b['year']}";
    }
    if ( $a['name'] !== $b['name'] ) {
        return "{$a['day']} {$a['name']} – {$b['day']} {$b['name']} {$b['year']}";
    }
    return "{$a['day']}–{$b['day']} {$b['name']} {$b['year']}";
}

/** The digest's first and last days, as arrays( 'civil' => …, 'jewish' => … ). */
function crd_window_days( $window ) {
    $first = $window['start']->format( 'Y-m-d' ); // the day the week starts (after the cutoff)
    $last  = $window['end']->format( 'Y-m-d' );
    $civil = function ( $ymd ) {
        $d = new DateTime( $ymd . ' 12:00:00', new DateTimeZone( 'UTC' ) );
        return array( 'name' => $d->format( 'F' ), 'year' => (int) $d->format( 'Y' ), 'day' => (int) $d->format( 'j' ), 'ymd' => $ymd );
    };
    return array(
        'civil'  => array( $civil( $first ), $civil( $last ) ),
        'jewish' => array( crd_jewish_date_of( $first ), crd_jewish_date_of( $last ) ),
    );
}

/** The heading's text: "18–25 December 2026 | 8–15 Tevet 5787". */
function crd_heading_text( $window ) {
    $days = crd_window_days( $window );
    $text = crd_date_range_text( $days['civil'][0], $days['civil'][1] );
    if ( $days['jewish'][0] && $days['jewish'][1] ) {
        $text .= ' | ' . crd_date_range_text( $days['jewish'][0], $days['jewish'][1] );
    }
    return $text;
}

/**
 * The first item: the digest's dates as its title (the email template shows
 * it as a heading, linked to the month's date page), and a line linking the
 * date page of each civil month in the week, with the number of resources.
 */
function crd_heading_item( $window, $s, $count, $prev_count ) {
    if ( empty( $s['heading_on'] ) ) {
        return null;
    }
    $days   = crd_window_days( $window );
    $color  = crd_link_color( $s );
    $months = array();
    foreach ( $days['civil'] as $d ) {
        list( $y, $m ) = array_map( 'intval', explode( '-', $d['ymd'] ) );
        $months[ sprintf( '%04d-%02d', $y, $m ) ] = '<a href="' . esc_url( get_month_link( $y, $m ) ) . '" style="color:' . $color . ';text-decoration:none;">'
            . esc_html( $d['name'] . ' ' . $d['year'] ) . '</a>';
    }
    $line = $count . ' new resource' . ( 1 === $count ? '' : 's' ) . ' this week';
    if ( $prev_count ) {
        $line .= ', and ' . $prev_count . ' from last week';
    }
    $line = esc_html( $line ) . '. See everything published in ' . implode( ' and ', $months ) . '.';

    $title = crd_heading_text( $window );
    $html  = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border-collapse:collapse;width:100%;"><tr><td style="font-family:Arial,Helvetica,sans-serif;">';
    if ( ! empty( $s['desc_title'] ) ) {
        $html .= '<p style="margin:0 0 6px 0;font-size:17px;line-height:1.3;font-weight:bold;color:#222222;">' . esc_html( $title ) . '</p>';
    }
    $html .= '<p style="margin:0;font-size:14px;line-height:1.45;color:#666666;">' . $line . '</p></td></tr></table>';

    list( $y, $m ) = array_map( 'intval', explode( '-', $days['civil'][1]['ymd'] ) );
    return array(
        'title'   => $title,
        'link'    => get_month_link( $y, $m ),
        'guid'    => home_url( '/?weekly-digest=' . $window['end']->format( 'Y-m-d' ) . '-dates' ),
        'date'    => $window['end'],
        'html'    => $html,
        'creator' => array(),
        'cats'    => array(),
        'thumb'   => null,
    );
}

/** "the week ending 18 December 2026" */
function crd_range_label( $window ) {
    return 'the week ending ' . $window['end']->format( 'j F Y' );
}

/**
 * Builds the feed. Returns array( 'xml' => string, 'count' => posts, 'window' => window,
 * 'items' => the items' data, for the preview ).
 */
function crd_build_feed( $end = null ) {
    $s      = crd_settings();
    $window = crd_window( $end, $s );
    $posts  = crd_window_posts( $window, $s );
    $utc    = new DateTimeZone( 'UTC' );

    $items = array();
    foreach ( $posts as $post ) {
        $cats = array();
        foreach ( get_the_category( $post->ID ) as $c ) {
            $cats[] = crd_plain( $c->name );
        }
        $items[] = array(
            'title'   => crd_post_title( $post ),
            'link'    => get_permalink( $post ),
            'guid'    => get_permalink( $post ),
            'date'    => new DateTimeImmutable( $post->post_date_gmt, $utc ),
            'html'    => crd_item_html( $post, $s ),
            'creator' => crd_post_contributors( $post ),
            'cats'    => $cats,
            'thumb'   => crd_post_thumbnail( $post, $s ),
            'excerpt' => crd_post_excerpt( $post, $s ),
        );
    }

    $previous = crd_previous_item( $window, $s );
    if ( $previous ) {
        $items[] = $previous;
    }

    $heading = $items ? crd_heading_item( $window, $s, count( $posts ), $previous ? $previous['count'] : 0 ) : null;
    if ( $heading ) {
        array_unshift( $items, $heading );
    }

    $upcoming = crd_upcoming_item( $window, $s );
    if ( $upcoming && $items ) {
        if ( 'first' === $s['upcoming_pos'] ) {
            array_splice( $items, $heading ? 1 : 0, 0, array( $upcoming ) );
        } else {
            $items[] = $upcoming;
        }
    }

    $range = crd_range_label( $window );
    $icon  = get_site_icon_url( 144 );
    $now   = new DateTimeImmutable( 'now', $utc );

    $x  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $x .= '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:media="http://search.yahoo.com/mrss/">' . "\n";
    $x .= "<channel>\n";
    $x .= '  <title>' . crd_x( $s['feed_title'] ) . "</title>\n";
    $x .= '  <link>' . crd_x( home_url( '/' ) ) . "</link>\n";
    if ( $s['feed_url'] ) {
        $x .= '  <atom:link href="' . crd_x( $s['feed_url'] ) . '" rel="self" type="application/rss+xml" />' . "\n";
    }
    $x .= '  <description>' . crd_x( sprintf( 'New resources published on %s in %s.', wp_parse_url( home_url(), PHP_URL_HOST ), $range ) ) . "</description>\n";
    $x .= '  <language>' . crd_x( str_replace( '_', '-', get_locale() ) ) . "</language>\n";
    $x .= '  <lastBuildDate>' . $now->format( DATE_RSS ) . "</lastBuildDate>\n";
    $x .= '  <pubDate>' . $window['end']->setTimezone( $utc )->format( DATE_RSS ) . "</pubDate>\n";
    $x .= '  <generator>Custom RSS Digest ' . CRD_VERSION . "</generator>\n";
    if ( $icon ) {
        $x .= "  <image>\n    <url>" . crd_x( $icon ) . "</url>\n    <title>" . crd_x( $s['feed_title'] ) . "</title>\n    <link>" . crd_x( home_url( '/' ) ) . "</link>\n  </image>\n";
    }

    foreach ( $items as $it ) {
        $x .= "  <item>\n";
        $x .= '    <title>' . crd_x( $it['title'] ) . "</title>\n";
        $x .= '    <link>' . crd_x( $it['link'] ) . "</link>\n";
        $x .= '    <guid isPermaLink="' . ( $it['guid'] === $it['link'] ? 'true' : 'false' ) . '">' . crd_x( $it['guid'] ) . "</guid>\n";
        $x .= '    <pubDate>' . $it['date']->setTimezone( $utc )->format( DATE_RSS ) . "</pubDate>\n";
        foreach ( $it['creator'] as $name ) {
            $x .= '    <dc:creator>' . crd_cdata( $name ) . "</dc:creator>\n";
        }
        foreach ( $it['cats'] as $cat ) {
            $x .= '    <category>' . crd_cdata( $cat ) . "</category>\n";
        }
        $x .= '    <description>' . crd_cdata( $it['html'] ) . "</description>\n";
        $x .= '    <content:encoded>' . crd_cdata( $it['html'] ) . "</content:encoded>\n";
        if ( $it['thumb'] ) {
            $t    = $it['thumb'];
            $dims = $t['width'] ? ' width="' . $t['width'] . '" height="' . $t['height'] . '"' : '';
            $x   .= '    <media:thumbnail url="' . crd_x( $t['url'] ) . '"' . $dims . " />\n";
            $x   .= '    <media:content url="' . crd_x( $t['url'] ) . '" medium="image"' . ( $t['mime'] ? ' type="' . crd_x( $t['mime'] ) . '"' : '' ) . $dims . " />\n";
            if ( $t['path'] && $t['mime'] ) {
                $x .= '    <enclosure url="' . crd_x( $t['url'] ) . '" length="' . (int) filesize( $t['path'] ) . '" type="' . crd_x( $t['mime'] ) . "\" />\n";
            }
        }
        $x .= "  </item>\n";
    }
    $x .= "</channel>\n</rss>\n";

    return array(
        'xml'    => $x,
        'count'  => count( $posts ),
        'window' => $window,
        'items'  => $items,
        'range'  => $range,
    );
}

/** Builds the feed and writes it to $path. Returns the build, or WP_Error. */
function crd_write_feed( $path, $end = null ) {
    $build = crd_build_feed( $end );
    $dir   = dirname( $path );
    if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
        return new WP_Error( 'crd_dir', 'Cannot create ' . $dir );
    }
    $tmp = $path . '.tmp';
    if ( false === file_put_contents( $tmp, $build['xml'] ) || ! rename( $tmp, $path ) ) {
        @unlink( $tmp );
        return new WP_Error( 'crd_write', 'Cannot write ' . $path );
    }
    return $build;
}
