<?php
/**
 * Open Siddur Site Functions: trōp in Latin-script texts
 *
 * Qadma and azla, and merkha and tipḥa, are pairs that wrap a phrase. The font TransTrop draws them as long curves, and has a shorter shape
 * for a geresh, merkha or tipḥa that is not in such a pair. In Unicode it is the same character either way. The font could choose by itself,
 * but browsers don't let it see the marks before and after (Chrome, December 2026). So this file finds those marks in anything with the
 * class "transtrop", and puts the letter in <span class="unpaired">. The CSS of that class (custom-fonts.css in the theme) asks TransTrop
 * for the shorter shape.
 *
 *   geresh  is paired if the mark before it is a qadma
 *   tipḥa   is paired if the mark before it is a merkha
 *   merkha  is paired if the mark after it is a tipḥa
 *
 * Only the page as it is displayed changes, never the post.
 *
 * To show the long curve by itself, as in a table of trōp, add the class "paired": <span class="transtrop paired">.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Before shortcodes are run, so that footnotes are still inside [foot] and can be passed over
add_filter( 'the_content', 'opensiddur_mark_unpaired_trop', 6 );

function opensiddur_mark_unpaired_trop( $html ) {
    if ( ! is_string( $html ) || false === strpos( $html, 'transtrop' ) || ! preg_match( '~[\x{059C}\x{05A5}\x{0596}]~u', $html ) ) {
        return $html;
    }

    $parts = preg_split( '~(<!--.*?-->|<[^>]*>|\[foot\].*?\[/foot\])~su', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
    if ( ! $parts ) {
        return $html;
    }

    $tag   = '';      // the element with the class, while inside one
    $depth = 0;       // elements of the same name inside it
    $skip  = false;   // it has the class "paired"
    $marks = array(); // its marks, in order: the mark, and the number of its letter
    $found = array(); // the letters with marks: part, place in the part, text

    foreach ( $parts as $i => $part ) {
        if ( $i % 2 ) { // a tag, a comment or a footnote
            if ( ! preg_match( '~^<(/?)([a-z][a-z0-9]*)\b([^>]*)>$~is', $part, $m ) ) {
                continue;
            }
            $name = strtolower( $m[2] );
            if ( '' === $tag ) {
                if ( ! $m[1] && preg_match( '~\bclass\s*=\s*(["\'])(.*?)\1~is', $m[3], $c ) ) {
                    $classes = preg_split( '~\s+~', $c[2] );
                    if ( in_array( 'transtrop', $classes, true ) ) {
                        $tag     = $name;
                        $depth   = 1;
                        $skip    = (bool) array_intersect( array( 'paired', 'azla' ), $classes );
                        $marks[] = array( '', -1 ); // no pair reaches from one element into another
                    }
                }
            } elseif ( $name === $tag ) {
                $depth += $m[1] ? -1 : 1;
                if ( ! $depth ) {
                    $tag = '';
                }
            }
            continue;
        }

        if ( '' === $tag || $skip ) {
            continue;
        }

        // a letter with its marks; a mark that a tag has parted from its letter; a sof pasuq
        preg_match_all( '~(?:\P{M}\p{M}*?)?[\x{0591}-\x{05AE}\x{05BD}]\p{M}*|\x{05C3}~u', $part, $all, PREG_OFFSET_CAPTURE );
        foreach ( $all[0] as $letter ) {
            $found[] = array( $i, $letter[1], $letter[0] );
            preg_match_all( '~[\x{0591}-\x{05AE}\x{05BD}\x{05C3}]~u', $letter[0], $m );
            foreach ( $m[0] as $mark ) {
                $marks[] = array( $mark, count( $found ) - 1 );
            }
        }
    }
    $marks[] = array( '', -1 );

    $unpaired = array(); // letter => whether all its marks that have two shapes are unpaired
    foreach ( $marks as $k => list( $mark, $letter ) ) {
        if ( "\u{059C}" === $mark ) {
            $alone = "\u{05A8}" !== $marks[ $k - 1 ][0];
        } elseif ( "\u{0596}" === $mark ) {
            $alone = "\u{05A5}" !== $marks[ $k - 1 ][0];
        } elseif ( "\u{05A5}" === $mark ) {
            $alone = "\u{0596}" !== $marks[ $k + 1 ][0];
        } else {
            continue;
        }
        $unpaired[ $letter ] = $alone && ( $unpaired[ $letter ] ?? true );
    }

    // from the last to the first, so that the places stay right
    foreach ( array_reverse( array_keys( array_filter( $unpaired ) ) ) as $letter ) {
        list( $i, $at, $text ) = $found[ $letter ];
        // a mark without its letter can't have a span of its own: the font couldn't place it
        if ( preg_match( '~^\P{M}~u', $text ) ) {
            $parts[ $i ] = substr_replace( $parts[ $i ], '<span class="unpaired">' . $text . '</span>', $at, strlen( $text ) );
        }
    }

    return implode( '', $parts );
}
