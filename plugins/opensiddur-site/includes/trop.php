<?php
/**
 * Open Siddur Site Functions: trōp in Latin-script texts
 *
 * Azla (after a qadma) and geresh (without one) are one character in Unicode, U+059C. The font TransTrop has a shape for each. It could
 * choose by itself, but browsers don't let a font see the mark before (Chrome, December 2026). So this file finds each geresh that has no
 * qadma just before it, in anything with the class "transtrop", and puts its letter in <span class="geresh">. The CSS of that class
 * (custom-fonts.css in the theme) asks TransTrop for the other shape.
 *
 * Only the page as it is displayed changes, never the post.
 *
 * To show the azla by itself, as in a table of trōp, add the class "azla": <span class="transtrop azla">.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Before shortcodes are run, so that footnotes are still inside [foot] and can be passed over
add_filter( 'the_content', 'opensiddur_mark_lone_geresh', 6 );

function opensiddur_mark_lone_geresh( $html ) {
    if ( ! is_string( $html ) || false === strpos( $html, "\u{059C}" ) || false === strpos( $html, 'transtrop' ) ) {
        return $html;
    }

    $parts = preg_split( '~(<!--.*?-->|<[^>]*>|\[foot\].*?\[/foot\])~su', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
    if ( ! $parts ) {
        return $html; // not valid UTF-8
    }

    $tag   = '';    // the element with the class, while inside one
    $depth = 0;     // elements of the same name inside it
    $skip  = false; // it has the class "azla"
    $qadma = false; // the last mark was a qadma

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
                        $tag   = $name;
                        $depth = 1;
                        $skip  = in_array( 'azla', $classes, true );
                        $qadma = false;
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

        $new = preg_replace_callback(
            // a letter with its marks; a mark that a tag has parted from its letter; a sof pasuq
            '~(?:\P{M}\p{M}*?)?[\x{0591}-\x{05AE}\x{05BD}]\p{M}*|\x{05C3}~u',
            function ( $m ) use ( &$qadma ) {
                $lone = false;
                foreach ( preg_split( '~~u', $m[0], -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
                    if ( "\u{05A8}" === $char ) {
                        $qadma = true;
                    } elseif ( preg_match( '~[\x{0591}-\x{05AE}\x{05BD}\x{05C3}]~u', $char ) ) {
                        if ( "\u{059C}" === $char && ! $qadma ) {
                            $lone = true;
                        }
                        $qadma = false;
                    }
                }
                // a mark without its letter can't have a span of its own: the font couldn't place it
                return $lone && preg_match( '~^\P{M}~u', $m[0] ) ? '<span class="geresh">' . $m[0] . '</span>' : $m[0];
            },
            $part
        );
        if ( null !== $new ) {
            $parts[ $i ] = $new;
        }
    }

    return implode( '', $parts );
}
