<?php
/**
 * Open Siddur Site Functions: original scans and digital editions
 *
 * Adds up to two lines to the post footer, above the "Data:" line:
 *
 *   Original scan:    the printed book's page at the Internet Archive, by title,
 *                     then the PDF uploaded there and the IIIF manifest of its pages
 *   Digital edition:  the PDF and HTML editions made from encoded texts in
 *                     github.com/opensiddur/opensiddur-projects
 *
 * Where the information comes from:
 * - Digital editions: DOWNLOADS.md in opensiddur-projects, which every book
 *   release rewrites (file names change with each release, so links are never
 *   typed by hand). A book is matched to a post by what its own source files
 *   cite: the post's address, or else the Internet Archive scan that the post
 *   shows. Books that can't be matched that way are in
 *   opensiddur_editions_post_overrides().
 * - Scans: the Internet Archive viewer in posts whose Resource type is
 *   "scanned-print-book", plus any scan a matched book cites. The PDF's name
 *   is taken from the viewer's address where that gives it, and otherwise from
 *   the Internet Archive's metadata, as are the title and the PDF's size.
 *
 * All of it is fetched once a day by WP-Cron (or by "wp opensiddur
 * update-editions") and stored in two options. Showing a page never waits for
 * another site, and if one can't be reached, the last good data stays.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const OPENSIDDUR_EDITIONS_OPTION = 'opensiddur_editions';
const OPENSIDDUR_SCANS_OPTION    = 'opensiddur_ia_scans';
const OPENSIDDUR_EDITIONS_CRON   = 'opensiddur_update_editions';
const OPENSIDDUR_EDITIONS_REPO   = 'opensiddur/opensiddur-projects';
// Raise this when the way books are read changes, so that they are read again
const OPENSIDDUR_EDITIONS_FORMAT = 1;
// Raise this when the choice of a scan's PDF changes, so that all are looked up again
const OPENSIDDUR_SCANS_FORMAT    = 2;

/** The wording of the footer lines, all in one place. */
function opensiddur_editions_labels() {
    return apply_filters( 'opensiddur_editions_labels', array(
        'scan_row'     => 'Original scan:',
        'scan_page'    => 'Original scan at %s',        // where a title isn't known; %s: the Internet Archive, HebrewBooks.org
        'scan_pdf'     => 'PDF',
        'scan_iiif'    => 'IIIF manifest',
        'edition_row'  => 'Digital edition:',
        'edition_pdf'  => 'PDF (derived edition)',
        'edition_html' => 'HTML (derived edition)',
        'edition_read' => 'Read online',
        'expanded'     => 'expanded',
        'hebrew_only'  => 'Hebrew only',
        'with_english' => 'Hebrew with English',
    ) );
}

/**
 * Posts for books whose own source files don't lead to the right post:
 * "<project>/<variant>" => post ID, or an array of post IDs.
 */
function opensiddur_editions_post_overrides() {
    return apply_filters( 'opensiddur_editions_post_overrides', array(
        // Parts of the expanded maḥzor, each made from a different volume
        'machzor_expanded-opensiddur-he/second_day_evening'          => 69124,
        'machzor_expanded-opensiddur-he/second_day_morning'          => 69124,
        'machzor_expanded-opensiddur-he/second_day_afternoon'        => 69124,
        'machzor_expanded-opensiddur-he/shabbat_shuvah'              => 69124,
        'machzor_expanded-opensiddur-he/eve_of_atonement_minchah'    => 68916,
        'machzor_expanded-opensiddur-he/yom_kippur_conclusion_maariv' => 68922,
    ) );
}


/* ------------------------------------------------------------------ *
 * Reading the book release
 * ------------------------------------------------------------------ */

/** The body of a page elsewhere, or a WP_Error. */
function opensiddur_editions_fetch( $url, $limit = 0 ) {
    $args = array( 'timeout' => 30 );
    if ( $limit ) {
        $args['limit_response_size'] = $limit;
    }
    $response = wp_remote_get( $url, $args );
    if ( is_wp_error( $response ) ) {
        return new WP_Error( 'opensiddur_editions', "$url: " . $response->get_error_message() );
    }
    $code = (int) wp_remote_retrieve_response_code( $response );
    if ( 200 !== $code ) {
        return new WP_Error( 'opensiddur_editions', "$url: answered $code" );
    }
    return (string) wp_remote_retrieve_body( $response );
}

/**
 * The books in DOWNLOADS.md, by "<project>/<variant>". Each has project,
 * variant, tag, title, and files: 'html' / 'pdf' => array( url, size ), and
 * maybe 'read' => an address where it can be read online.
 */
function opensiddur_editions_parse_downloads( $markdown ) {
    $books = array();
    $repo  = preg_quote( OPENSIDDUR_EDITIONS_REPO, '~' );
    foreach ( array_slice( preg_split( '/^## +/m', $markdown ), 1 ) as $section ) {
        $title = trim( strtok( $section, "\n" ) );
        $key   = '';
        $found = preg_match_all(
            '~\((https://github\.com/' . $repo . '/releases/download/(v\d+)/([a-z0-9_]+(?:-[a-z0-9_]+)*)-([a-z0-9_]+)-\2\.(html|pdf))\)(?: \(([\d.]+ [KMG]?B)\))?~',
            $section, $m, PREG_SET_ORDER
        );
        if ( ! $found ) {
            continue;
        }
        foreach ( $m as $f ) {
            $key = $f[3] . '/' . $f[4];
            if ( ! isset( $books[ $key ] ) ) {
                $books[ $key ] = array( 'project' => $f[3], 'variant' => $f[4], 'tag' => $f[2], 'title' => $title, 'files' => array() );
            }
            $books[ $key ]['files'][ $f[5] ] = array( 'url' => $f[1], 'size' => isset( $f[6] ) ? $f[6] : '' );
        }
        if ( preg_match( '~<(https://opensiddur\.github\.io/[^>\s]+)>~', $section, $r ) ) {
            $books[ $key ]['files']['read'] = array( 'url' => $r[1], 'size' => '' );
        }
    }
    foreach ( array_keys( $books ) as $key ) {
        if ( 0 === strpos( $key, 'preview-' ) ) { // typography samples
            unset( $books[ $key ] );
        }
    }
    return $books;
}

/** What a TEI file's header says about its source and license. */
function opensiddur_editions_parse_header( $xml ) {
    $out = array( 'posts' => array(), 'permalinks' => array(), 'ia' => array(), 'hebrewbooks' => array(), 'pointers' => array(), 'license' => '' );
    if ( preg_match( '~<tei:licence[^>]*\btarget="([^"]+)"~', $xml, $m ) ) {
        $out['license'] = $m[1];
    }
    if ( ! preg_match( '~<tei:sourceDesc\b.*?</tei:sourceDesc>~s', $xml, $m ) ) {
        return $out;
    }
    $source = html_entity_decode( $m[0], ENT_QUOTES | ENT_XML1, 'UTF-8' );
    preg_match_all( '~https?://(?:www\.)?opensiddur\.org/\?p=(\d+)~', $source, $m );
    $out['posts'] = array_values( array_unique( array_map( 'intval', $m[1] ) ) );
    preg_match_all( '~https?://(?:www\.)?opensiddur\.org/[a-z][^"<\s?]+~', $source, $m );
    $out['permalinks'] = array_values( array_unique( $m[0] ) );
    preg_match_all( '~archive\.org/(?:details|stream|download)/([^/"<\s?#]+)~', $source, $m );
    $out['ia'] = array_values( array_unique( $m[1] ) );
    preg_match_all( '~https?://(?:www\.)?hebrewbooks\.org/(\d+)~', $source, $m );
    $out['hebrewbooks'] = array_values( array_unique( array_map( 'intval', $m[1] ) ) );
    preg_match_all( '~<tei:ptr[^>]*\btarget="/([a-z0-9_-]+)/index~', $source, $m );
    $out['pointers'] = array_values( array_unique( $m[1] ) );
    return $out;
}

/** array( short name, how strict ) for a license address; strictness 0 if unknown. */
function opensiddur_editions_license( $url ) {
    if ( preg_match( '~creativecommons\.org/publicdomain/zero/([\d.]+)~', $url, $m ) ) {
        return array( 'CC0 ' . $m[1], 1 );
    }
    if ( preg_match( '~creativecommons\.org/licenses/by/([\d.]+)~', $url, $m ) ) {
        return array( 'CC BY ' . $m[1], 2 );
    }
    if ( preg_match( '~creativecommons\.org/licenses/by-sa/([\d.]+)~', $url, $m ) ) {
        return array( 'CC BY-SA ' . $m[1], 3 );
    }
    return array( '', 0 );
}

/** The license's usual address, e.g. https://creativecommons.org/licenses/by-sa/4.0/ */
function opensiddur_editions_license_url( $url ) {
    return trailingslashit( preg_replace( '~^https?://(?:www\.)?~', 'https://', $url ) );
}

/**
 * Read every book of the current release: titles, files, sources, license.
 * Returns the data to store, or a WP_Error (then nothing should be stored).
 */
function opensiddur_editions_read_release( $markdown ) {
    $books = opensiddur_editions_parse_downloads( $markdown );
    if ( ! $books ) {
        return new WP_Error( 'opensiddur_editions', 'No books found in DOWNLOADS.md; has its layout changed?' );
    }
    $headers = array();
    $header  = function ( $tag, $path ) use ( &$headers ) {
        if ( ! isset( $headers[ $path ] ) ) {
            $xml = opensiddur_editions_fetch( 'https://raw.githubusercontent.com/' . OPENSIDDUR_EDITIONS_REPO . "/$tag/project/$path", 65536 );
            if ( is_wp_error( $xml ) ) {
                return $xml;
            }
            $headers[ $path ] = opensiddur_editions_parse_header( $xml );
        }
        return $headers[ $path ];
    };

    foreach ( $books as $key => $book ) {
        $settings = opensiddur_editions_fetch( 'https://raw.githubusercontent.com/' . OPENSIDDUR_EDITIONS_REPO . "/{$book['tag']}/settings/$key.yaml" );
        if ( is_wp_error( $settings ) ) {
            return $settings;
        }
        $file = preg_match( '/^\s+file_name:\s*["\']?([\w.-]+\.xml)/m', $settings, $m ) ? $m[1] : 'index.xml';
        $own  = $header( $book['tag'], $book['project'] . '/' . $file );
        if ( is_wp_error( $own ) ) {
            return $own;
        }

        // A file that only points to another project's sources takes them,
        // if it points to just one
        if ( ! $own['posts'] && ! $own['permalinks'] && ! $own['ia'] && 1 === count( $own['pointers'] ) ) {
            $own = $header( $book['tag'], $own['pointers'][0] . '/index.xml' );
            if ( is_wp_error( $own ) ) {
                return $own;
            }
        }

        // The license is the strictest among all the texts the book draws on
        preg_match_all( '/^\s*- ([a-z0-9_]+-[a-z0-9_-]+)\s*$/m', $settings, $m );
        $license = array( '', '', 0 ); // address, name, strictness
        $known   = true;
        foreach ( array_unique( array_merge( array( $book['project'] ), $m[1] ) ) as $project ) {
            $text = $header( $book['tag'], $project . '/index.xml' );
            if ( is_wp_error( $text ) ) {
                return $text;
            }
            list( $name, $strict ) = opensiddur_editions_license( $text['license'] );
            if ( ! $strict ) {
                $known = false;
            } elseif ( $strict > $license[2] ) {
                $license = array( opensiddur_editions_license_url( $text['license'] ), $name, $strict );
            }
        }

        $books[ $key ]['parallel']     = (bool) preg_match( '/^parallel:/m', $settings );
        $books[ $key ]['source']       = $own;
        $books[ $key ]['license_url']  = $known ? $license[0] : '';
        $books[ $key ]['license_name'] = $known ? $license[1] : '';
    }
    return $books;
}


/* ------------------------------------------------------------------ *
 * Scans
 * ------------------------------------------------------------------ */

/**
 * The Internet Archive items shown in a post's viewers: identifier => the
 * file name in the viewer's address, or ''.
 */
function opensiddur_editions_embedded_scans( $content ) {
    $items = array();
    // The address ends at the quotation mark that opened it: file names can hold the other kind
    if ( preg_match_all( '~\bsrc=(["\'])((?:https?:)?//(?:www\.)?archive\.org/(?:stream|details|embed)/.*?)\1~is', $content, $m ) ) {
        foreach ( $m[2] as $address ) {
            $address = html_entity_decode( $address, ENT_QUOTES, 'UTF-8' );
            if ( preg_match( '~archive\.org/(?:stream|details|embed)/([^/#?\s]+)(?:/([^/#?]+))?~i', $address, $x ) && ! isset( $items[ $x[1] ] ) ) {
                $items[ $x[1] ] = isset( $x[2] ) ? rawurldecode( $x[2] ) : '';
            }
        }
    }
    return $items;
}

/** IDs of the published posts that are scans of printed books. */
function opensiddur_editions_scan_posts() {
    return array_map( 'intval', get_posts( array(
        'post_type'        => 'post',
        'post_status'      => 'publish',
        'posts_per_page'   => -1,
        'fields'           => 'ids',
        'meta_key'         => OPENSIDDUR_RESOURCE_TYPE_META,
        'meta_value'       => 'scanned-print-book',
        'suppress_filters' => true,
    ) ) );
}

/**
 * Choose an item's PDF from its metadata: the one that was uploaded, not those
 * the Internet Archive makes from it with its own OCR ("..._text.pdf") or in
 * black and white ("..._bw.pdf"). Where no PDF was uploaded (only page images,
 * say), its plain PDF. Nothing is chosen when the item holds several different
 * PDFs and the viewer doesn't say which.
 */
function opensiddur_editions_choose_pdf( $files, $viewer_file ) {
    $by_book = array();
    foreach ( (array) $files as $f ) {
        $name = isset( $f['name'] ) ? (string) $f['name'] : '';
        if ( ! preg_match( '/^(.*?)(?:_text|_bw)?\.pdf$/i', $name, $m )
            || ( isset( $f['private'] ) && 'true' === (string) $f['private'] )
            || ( isset( $f['format'] ) && false !== stripos( $f['format'], 'encrypted' ) ) ) {
            continue;
        }
        if ( isset( $f['source'] ) && 'original' === $f['source'] ) {
            $rank = 0;
        } else {
            $rank = preg_match( '/_(?:text|bw)\.pdf$/i', $name ) ? 2 : 1;
        }
        $by_book[ $m[1] ][] = array( 'pdf' => $name, 'size' => isset( $f['size'] ) ? (int) $f['size'] : 0, 'rank' => $rank );
    }
    if ( '' !== $viewer_file && isset( $by_book[ $viewer_file ] ) ) {
        $versions = $by_book[ $viewer_file ];
    } elseif ( 1 === count( $by_book ) ) {
        $versions = reset( $by_book );
    } else {
        // Several different PDFs: clear only if just one of them was uploaded
        $versions = array_values( array_filter( array_merge( array(), ...array_values( $by_book ) ), function ( $v ) {
            return 0 === $v['rank'];
        } ) );
        if ( 1 !== count( $versions ) ) {
            return array( 'pdf' => '', 'size' => 0 );
        }
    }
    usort( $versions, function ( $a, $b ) {
        return $a['rank'] <=> $b['rank'];
    } );
    return $versions[0];
}

/** Whether a scan has been looked up, and by the present rules. */
function opensiddur_editions_scan_is_current( $scans, $id ) {
    return isset( $scans[ $id ]['format'] ) && OPENSIDDUR_SCANS_FORMAT === $scans[ $id ]['format'];
}

/** Look one item up: array( title, pdf, size, checked, gone, format ), or a WP_Error. */
function opensiddur_editions_look_up_scan( $id, $viewer_file ) {
    $body = opensiddur_editions_fetch( 'https://archive.org/metadata/' . rawurlencode( $id ) );
    if ( is_wp_error( $body ) ) {
        return $body;
    }
    $data = json_decode( $body, true );
    if ( ! is_array( $data ) || isset( $data['error'] ) ) {
        return new WP_Error( 'opensiddur_editions', "$id: the Internet Archive's answer couldn't be read" );
    }
    if ( ! $data || ! empty( $data['is_dark'] ) || empty( $data['files'] ) ) {
        return array( 'title' => '', 'pdf' => '', 'size' => 0, 'checked' => time(), 'gone' => true, 'format' => OPENSIDDUR_SCANS_FORMAT );
    }
    $title = isset( $data['metadata']['title'] ) ? $data['metadata']['title'] : '';
    $pdf   = opensiddur_editions_choose_pdf( $data['files'], $viewer_file );
    return array(
        'title'   => (string) ( is_array( $title ) ? reset( $title ) : $title ),
        'pdf'     => $pdf['pdf'],
        'size'    => $pdf['size'],
        'checked' => time(),
        'gone'    => false,
        'format'  => OPENSIDDUR_SCANS_FORMAT,
    );
}


/* ------------------------------------------------------------------ *
 * The daily update
 * ------------------------------------------------------------------ */

/**
 * Bring the stored data up to date.
 *
 * $args: force (read the release again even if it hasn't changed), max_scans
 * (how many Internet Archive items to look up; 0: no limit), log (a function
 * that takes a line of text).
 */
function opensiddur_update_editions( $args = array() ) {
    $args = wp_parse_args( $args, array( 'force' => false, 'max_scans' => 40, 'log' => null ) );
    $log  = is_callable( $args['log'] ) ? $args['log'] : function () {};
    $problem = function ( $text ) use ( $log ) {
        $log( 'Problem: ' . $text );
        error_log( 'Open Siddur editions: ' . $text );
    };

    $old  = get_option( OPENSIDDUR_EDITIONS_OPTION );
    $data = is_array( $old ) ? $old : array( 'hash' => '', 'books' => array(), 'by_post' => array(), 'shown' => array() );

    // 1. The book release, if it is a new one
    $markdown = opensiddur_editions_fetch( 'https://raw.githubusercontent.com/' . OPENSIDDUR_EDITIONS_REPO . '/HEAD/DOWNLOADS.md' );
    if ( is_wp_error( $markdown ) ) {
        $problem( $markdown->get_error_message() . '. Keeping the earlier list of books.' );
    } else {
        $hash = OPENSIDDUR_EDITIONS_FORMAT . ':' . md5( $markdown );
        if ( $args['force'] || $hash !== $data['hash'] ) {
            $books = opensiddur_editions_read_release( $markdown );
            if ( is_wp_error( $books ) ) {
                $problem( $books->get_error_message() . '. Keeping the earlier list of books.' );
            } else {
                $data['books'] = $books;
                $data['hash']  = $hash;
            }
        }
    }

    // 2. Which post each book belongs to (worked out again every time, since
    //    posts change too)
    $scan_posts = opensiddur_editions_scan_posts();
    $viewers    = array(); // item => the file its viewer shows
    $shown_in   = array(); // item => posts
    foreach ( $scan_posts as $post_id ) {
        foreach ( opensiddur_editions_embedded_scans( get_post_field( 'post_content', $post_id, 'raw' ) ) as $id => $file ) {
            $shown_in[ $id ][] = $post_id;
            if ( empty( $viewers[ $id ] ) ) {
                $viewers[ $id ] = $file;
            }
        }
    }
    $overrides       = opensiddur_editions_post_overrides();
    $data['by_post'] = array();
    $unmatched       = array();
    foreach ( $data['books'] as $key => $book ) {
        $source = $book['source'];
        $posts  = array();
        if ( isset( $overrides[ $key ] ) ) {
            $posts = (array) $overrides[ $key ];
        } else {
            $posts = $source['posts'];
            foreach ( $source['permalinks'] as $url ) {
                $id = url_to_postid( $url );
                if ( ! $id ) { // the post has moved to another category since
                    $slug  = basename( (string) wp_parse_url( $url, PHP_URL_PATH ) );
                    $found = '' !== $slug ? get_posts( array( 'name' => $slug, 'post_type' => 'post', 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => 2, 'suppress_filters' => true ) ) : array();
                    $id    = 1 === count( $found ) ? $found[0] : 0;
                }
                $posts[] = $id;
            }
            if ( ! array_filter( $posts ) ) {
                foreach ( $source['ia'] as $id ) {
                    $posts = array_merge( $posts, isset( $shown_in[ $id ] ) ? $shown_in[ $id ] : array() );
                }
            }
        }
        $posts = array_filter( array_unique( array_map( 'intval', $posts ) ), function ( $id ) {
            return $id && 'publish' === get_post_status( $id ) && 'post' === get_post_type( $id );
        } );
        foreach ( $posts as $id ) {
            $data['by_post'][ $id ][] = $key;
        }
        if ( ! $posts ) {
            $unmatched[] = $key;
        }
        foreach ( $source['ia'] as $id ) {
            $viewers += array( $id => '' );
        }
    }
    update_option( OPENSIDDUR_EDITIONS_OPTION, $data, false );
    $log( sprintf( '%d books, on %d posts.', count( $data['books'] ), count( $data['by_post'] ) ) );
    foreach ( $data['by_post'] as $id => $keys ) {
        $log( "  Post $id: " . implode( ', ', $keys ) );
    }
    if ( $unmatched ) {
        $log( 'Books with no post: ' . implode( ', ', $unmatched ) );
    }

    // 3. Scans not looked up yet, then those looked up longest ago (after 90 days)
    $scans = (array) get_option( OPENSIDDUR_SCANS_OPTION, array() );
    $scans = array_intersect_key( $scans, $viewers );
    $todo  = array();
    foreach ( array_keys( $viewers ) as $id ) {
        $checked = opensiddur_editions_scan_is_current( $scans, $id ) ? (int) $scans[ $id ]['checked'] : 0;
        if ( $checked < time() - 90 * DAY_IN_SECONDS ) {
            $todo[ $id ] = $checked;
        }
    }
    asort( $todo );
    $waiting = count( $todo );
    if ( $args['max_scans'] > 0 ) {
        $todo = array_slice( $todo, 0, (int) $args['max_scans'], true );
    }
    $done   = 0;
    $failed = 0;
    foreach ( array_keys( $todo ) as $id ) {
        $id   = (string) $id;
        $scan = opensiddur_editions_look_up_scan( $id, (string) $viewers[ $id ] );
        if ( is_wp_error( $scan ) ) {
            $log( 'Problem: ' . $scan->get_error_message() );
            if ( ++$failed >= 5 ) {
                $problem( '5 scans could not be looked up; trying the rest next time. Last reason: ' . $scan->get_error_message() );
                break;
            }
            continue;
        }
        $scans[ $id ] = $scan;
        if ( 0 === ++$done % 25 ) {
            update_option( OPENSIDDUR_SCANS_OPTION, $scans, false );
            $log( "  $done scans looked up..." );
        }
        usleep( 300000 ); // go easy on the Internet Archive
    }
    update_option( OPENSIDDUR_SCANS_OPTION, $scans, false );
    $log( sprintf( '%d scans, on %d posts; %d looked up now, %d left for next time.', count( $viewers ), count( $scan_posts ), $done, $waiting - $done ) );
    foreach ( $scans as $id => $scan ) {
        $where = isset( $shown_in[ $id ] ) ? ' (post ' . implode( ', ', $shown_in[ $id ] ) . ')' : '';
        if ( $scan['gone'] ) {
            $log( "  No longer at the Internet Archive: $id$where" );
        } elseif ( '' === $scan['pdf'] ) {
            $log( "  No single PDF open to the public, linking to its page: $id$where" );
        }
    }

    // 4. Take the pages whose lines changed out of the page cache
    $before  = $data['shown'];
    $after   = array();
    $changed = array();
    foreach ( array_unique( array_merge( $scan_posts, array_keys( $data['by_post'] ) ) ) as $id ) {
        $after[ $id ] = md5( opensiddur_editions_footer_html( $id ) );
    }
    foreach ( array_keys( $after + $before ) as $id ) {
        if ( ! isset( $after[ $id ], $before[ $id ] ) || $after[ $id ] !== $before[ $id ] ) {
            $changed[] = $id;
        }
    }
    $data['shown'] = $after;
    update_option( OPENSIDDUR_EDITIONS_OPTION, $data, false );
    if ( count( $changed ) > 60 ) {
        $log( count( $changed ) . ' posts have new lines: too many to clear from the page cache one by one. Purge the page cache once (Performance > Purge All Caches).' );
    } elseif ( $changed ) {
        if ( function_exists( 'w3tc_flush_post' ) ) {
            foreach ( $changed as $id ) {
                w3tc_flush_post( $id );
            }
        }
        $log( 'Posts whose lines changed: ' . implode( ', ', $changed ) );
    } else {
        $log( 'No post\'s lines changed.' );
    }
}

add_action( 'init', function () {
    if ( ! wp_next_scheduled( OPENSIDDUR_EDITIONS_CRON ) ) {
        wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', OPENSIDDUR_EDITIONS_CRON );
    }
} );
add_action( OPENSIDDUR_EDITIONS_CRON, function () {
    opensiddur_update_editions();
} );


/* ------------------------------------------------------------------ *
 * The footer lines
 * ------------------------------------------------------------------ */

function opensiddur_editions_row( $label, $html ) {
    return '<div style="padding: 0px 10px 10px 10px;"><span><strong>' . esc_html( $label ) . '</strong>&nbsp;&nbsp;&nbsp;</span>' . $html . '</div>';
}

function opensiddur_editions_link( $url, $text, $class, $type = '', $hint = '' ) {
    return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $url ) . '"' . ( $type ? ' type="' . esc_attr( $type ) . '"' : '' ) . ( $hint ? ' title="' . esc_attr( $hint ) . '"' : '' ) . '>' . esc_html( $text ) . '</a>';
}

/** One entry stands on the label's own line; several make a list, each with its title. */
function opensiddur_editions_entries( $entries ) {
    if ( 1 === count( $entries ) ) {
        return '<span>' . $entries[0]['html'] . '</span>';
    }
    $out = '<ul style="margin-top: 5px;">';
    foreach ( $entries as $e ) {
        $out .= '<li>' . ( '' !== $e['title'] ? '<bdi>' . esc_html( $e['title'] ) . '</bdi>: ' : '' ) . $e['html'] . '</li>';
    }
    return $out . '</ul>';
}

/** The "Original scan:" line, or ''. */
function opensiddur_editions_scan_line( $post, $books ) {
    $labels = opensiddur_editions_labels();
    $items  = array();
    if ( 'scanned-print-book' === opensiddur_get_resource_type( $post->ID ) ) {
        $items = opensiddur_editions_embedded_scans( $post->post_content );
    }
    $hebrewbooks = array();
    foreach ( $books as $book ) {
        // A compiled book also cites the volumes it borrows from; only a book's
        // own scan belongs here
        if ( false === strpos( $book['project'], '_expanded-' ) ) {
            $items      += array_fill_keys( $book['source']['ia'], '' );
            $hebrewbooks = array_merge( $hebrewbooks, $book['source']['hebrewbooks'] );
        }
    }

    $scans   = $items ? (array) get_option( OPENSIDDUR_SCANS_OPTION, array() ) : array();
    $entries = array();
    foreach ( $items as $id => $file ) {
        $id   = (string) $id;
        $scan = isset( $scans[ $id ] ) ? $scans[ $id ] : array( 'title' => '', 'pdf' => '', 'size' => 0, 'gone' => false );
        // A viewer address like /stream/<id>/<file> names the PDF itself (two posts can
        // show different files of one item), and its file name serves as a title until
        // the item is looked up. Otherwise the PDF is the one found by the lookup.
        $current = opensiddur_editions_scan_is_current( $scans, $id );
        $pdf     = '' !== $file ? $file . '.pdf' : ( $current ? $scan['pdf'] : '' );
        $size    = $current && $pdf === $scan['pdf'] ? $scan['size'] : 0;
        if ( '' === $scan['title'] ) {
            $scan['title'] = $file;
        }
        if ( $scan['gone'] ) {
            continue;
        }
        $page = 'https://archive.org/details/' . rawurlencode( $id );
        // The title, linked to the item's page; then, in parentheses, the uploaded
        // PDF and the IIIF manifest of the page images, which the Internet Archive
        // generates for each item
        $title = '' !== $scan['title'] ? $scan['title'] : sprintf( $labels['scan_page'], 'the Internet Archive' );
        $files = array();
        if ( '' !== $pdf ) {
            $address = 'https://archive.org/download/' . rawurlencode( $id ) . '/' . implode( '/', array_map( 'rawurlencode', explode( '/', $pdf ) ) );
            $files[] = opensiddur_editions_link( $address, $labels['scan_pdf'], 'scan-pdf-link', 'application/pdf', $size ? size_format( $size ) : '' );
        }
        $files[]   = opensiddur_editions_link( 'https://iiif.archive.org/iiif/' . rawurlencode( $id ) . '/manifest.json', $labels['scan_iiif'], 'scan-iiif-link', 'application/ld+json' );
        $entries[] = array(
            'title' => '',
            'html'  => '<bdi dir="ltr">' . opensiddur_editions_link( $page, $title, 'scan-page-link' ) . '</bdi> (' . implode( ' | ', $files ) . ')',
        );
    }
    foreach ( array_unique( $hebrewbooks ) as $n ) {
        $entries[] = array( 'title' => '', 'html' => opensiddur_editions_link( 'https://www.hebrewbooks.org/' . (int) $n, sprintf( $labels['scan_page'], 'HebrewBooks.org' ), 'scan-page-link' ) );
    }
    return $entries ? opensiddur_editions_row( $labels['scan_row'], opensiddur_editions_entries( $entries ) ) : '';
}

/** The "Digital edition:" line, or ''. */
function opensiddur_editions_edition_line( $books ) {
    if ( ! $books ) {
        return '';
    }
    $labels  = opensiddur_editions_labels();
    $entries = array();
    $tag     = '';
    foreach ( $books as $book ) {
        $links = array();
        foreach ( array( 'pdf' => 'application/pdf', 'html' => 'text/html', 'read' => '' ) as $kind => $type ) {
            if ( isset( $book['files'][ $kind ] ) ) {
                $f       = $book['files'][ $kind ];
                $links[] = opensiddur_editions_link( $f['url'], $labels[ 'edition_' . $kind ], 'edition-' . $kind . '-link', $type )
                    . ( '' !== $f['size'] ? ', ' . esc_html( $f['size'] ) : '' );
            }
        }
        $html = implode( ' &middot; ', $links );
        if ( '' !== $book['license_name'] ) {
            $html .= ' (' . opensiddur_editions_link( $book['license_url'], $book['license_name'], 'edition-license-link' ) . ')';
        }
        $kinds = array();
        if ( false !== strpos( $book['project'], '_expanded-' ) && false === stripos( $book['title'], $labels['expanded'] ) ) {
            $kinds[] = $labels['expanded'];
        }
        $kinds[]   = $book['parallel'] ? $labels['with_english'] : $labels['hebrew_only'];
        $entries[] = array( 'title' => $book['title'] . ' (' . implode( ', ', $kinds ) . ')', 'html' => $html );
        $tag       = $book['tag'];
    }
    $note = '';
    if ( preg_match( '/^v(\d{4})(\d\d)(\d\d)$/', $tag, $m ) ) {
        $note = '<div><small>Generated from texts encoded by the Open Siddur Project. Release of '
            . opensiddur_editions_link( 'https://github.com/' . OPENSIDDUR_EDITIONS_REPO . '/releases/tag/' . $tag, (int) $m[3] . ' ' . gmdate( 'F Y', gmmktime( 0, 0, 0, (int) $m[2], 1, (int) $m[1] ) ), 'edition-release-link' )
            . '.</small></div>';
    }
    return opensiddur_editions_row( $labels['edition_row'], opensiddur_editions_entries( $entries ) . $note );
}

/** Both lines for a post, or '' when it has neither. */
function opensiddur_editions_footer_html( $post = null ) {
    $post = get_post( $post );
    if ( ! $post || 'post' !== $post->post_type || 'publish' !== $post->post_status || post_password_required( $post ) ) {
        return '';
    }
    $data  = get_option( OPENSIDDUR_EDITIONS_OPTION );
    $books = array();
    if ( isset( $data['by_post'][ $post->ID ] ) ) {
        foreach ( $data['by_post'][ $post->ID ] as $key ) {
            if ( isset( $data['books'][ $key ] ) ) {
                $books[] = $data['books'][ $key ];
            }
        }
        // The book itself first, then services expanded from it
        usort( $books, function ( $a, $b ) {
            return (int) ( false !== strpos( $a['project'], '_expanded-' ) ) <=> (int) ( false !== strpos( $b['project'], '_expanded-' ) );
        } );
    }
    return opensiddur_editions_scan_line( $post, $books ) . opensiddur_editions_edition_line( $books );
}


if ( defined( 'WP_CLI' ) && WP_CLI ) {
    /**
     * Update the post footer's "Original scan" and "Digital edition" lines.
     *
     * Runs by itself once a day; by hand it is needed only the first time, or to
     * show a new book release at once.
     *
     * ## OPTIONS
     *
     * [--force]
     * : Read the book release again even if it hasn't changed.
     *
     * [--max-scans=<n>]
     * : Look up at most this many scans at the Internet Archive (0: no limit).
     * ---
     * default: 0
     * ---
     *
     * ## EXAMPLES
     *
     *     wp opensiddur update-editions
     */
    WP_CLI::add_command( 'opensiddur update-editions', function ( $args, $assoc ) {
        opensiddur_update_editions( array(
            'force'     => ! empty( $assoc['force'] ),
            'max_scans' => isset( $assoc['max-scans'] ) ? (int) $assoc['max-scans'] : 0,
            'log'       => function ( $line ) {
                WP_CLI::log( $line );
            },
        ) );
        WP_CLI::success( 'Done.' );
    } );
}
