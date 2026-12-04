<?php
/**
 * Open Siddur Site Functions: title markers
 *
 * The emoji at the start of a post title that say what kind of resource it is
 * (📖 a printed book from scans, 🗐 a sourcesheet, 💬 a canonical haftarah or
 * megillah...), and the flags inside a title that give a national context.
 * The legend is TITLE-MARKERS.md in this plugin's folder; opensiddur_title_markers()
 * below is the same list, for code.
 *
 * In the database a marker is always its uppercase hexadecimal entity, e.g.
 * "&#x1F4D6;", never the character itself or another spelling of the entity,
 * so titles sort and group consistently. WordPress's editors turn the entity
 * into the character when a post is saved; the filter below turns it back.
 * "wp opensiddur normalize-title-markers" does the same for existing titles.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The legend: code point => array( name, meaning ).
 * Keep in step with TITLE-MARKERS.md.
 */
function opensiddur_title_markers() {
    return array(
        // At the start of a title: what kind of resource this is
        0x1F4AC => array( 'speech balloon', 'Canonical haftarot and megillot' ),
        0x1F4C3 => array( 'page with curl', 'Non-canonical haftarot, megillot and other public readings' ),
        0x1F4C4 => array( 'page facing up', 'A single source, or a dvar tefilah' ),
        0x1F4D5 => array( 'closed book', 'A scholarly work about the Open Siddur Project' ),
        0x1F4D6 => array( 'open book', 'A book we have from scans of a printed edition' ),
        0x1F56E => array( 'book', 'A book published digitally, which we have as a Unicode text edition' ),
        0x1F4DC => array( 'scroll', 'Torah readings (not haftarot)' ),
        0x1F4F0 => array( 'newspaper', 'A newspaper or periodical article' ),
        0x1F5CD => array( 'empty pages', 'A digital original made for print: a PDF booklet or handout meant for paper' ),
        0x1F5CE => array( 'document', 'A digital original from the web, never formatted for print' ),
        0x1F5D0 => array( 'pages', 'A sourcesheet: multiple sources' ),
        0x261E  => array( 'white right pointing index', 'A site index page (for now)' ),
        // Inside a title: national or global context
        0x1F310 => array( 'globe with meridians', 'Global or international context' ),
        // Country flags are pairs of regional indicator letters, U+1F1E6 to U+1F1FF (see below)
    );
}

/** Whether a code point is a title marker: in the legend, or half of a flag. */
function opensiddur_is_title_marker( $cp ) {
    static $markers = null;
    if ( null === $markers ) {
        $markers = opensiddur_title_markers();
    }
    return isset( $markers[ $cp ] ) || ( $cp >= 0x1F1E6 && $cp <= 0x1F1FF );
}

/**
 * A title with every marker written as its uppercase hex entity, e.g.
 * "📖 Siddur" or "&#x1f4d6; Siddur" or "&#128214; Siddur" -> "&#x1F4D6; Siddur".
 * A variation selector right after a marker (U+FE0E text style, U+FE0F emoji
 * style) is kept, written as an entity too. Everything else is left as it is,
 * including other emoji, symbols and text in other scripts.
 */
function opensiddur_normalize_title_markers( $title ) {
    if ( ! is_string( $title ) || '' === $title ) {
        return $title;
    }
    $entity = function ( $cp ) {
        return '&#x' . strtoupper( dechex( $cp ) ) . ';';
    };
    // 1. Entities (hex in either case, or decimal, possibly double-encoded as &amp;#...;)
    $title = preg_replace_callback(
        '/&(?:amp;)?#(?:[xX]([0-9a-fA-F]+)|([0-9]+));/',
        function ( $m ) use ( $entity ) {
            $cp = ( '' !== $m[1][0] ) ? hexdec( $m[1][0] ) : (int) $m[2][0];
            if ( 0x261E === $cp && 0 !== $m[0][1] ) {
                return $m[0][0]; // ☞ is a marker only at the start of a title
            }
            $m = array_map( function ( $g ) { return is_array( $g ) ? $g[0] : $g; }, $m );
            if ( opensiddur_is_title_marker( $cp ) || 0xFE0E === $cp || 0xFE0F === $cp ) {
                return $entity( $cp );
            }
            return $m[0];
        },
        $title, -1, $count, PREG_OFFSET_CAPTURE
    );
    // 2. Markers typed as characters, with any variation selector after them
    $title = preg_replace_callback(
        '/([\x{1F000}-\x{1FFFF}\x{2600}-\x{27BF}])([\x{FE0E}\x{FE0F}]?)/u',
        function ( $m ) use ( $entity ) {
            $cp = mb_ord( $m[1][0], 'UTF-8' );
            if ( ! opensiddur_is_title_marker( $cp ) || ( 0x261E === $cp && 0 !== $m[0][1] ) ) {
                return $m[0][0];
            }
            $m = array_map( function ( $g ) { return $g[0]; }, $m );
            return $entity( $cp ) . ( '' !== $m[2] ? $entity( mb_ord( $m[2], 'UTF-8' ) ) : '' );
        },
        $title, -1, $count, PREG_OFFSET_CAPTURE
    );
    // 3. A variation selector typed as a character right after a marker entity
    $title = preg_replace_callback(
        '/(&#x([0-9A-F]+);)([\x{FE0E}\x{FE0F}])/u',
        function ( $m ) use ( $entity ) {
            if ( ! opensiddur_is_title_marker( hexdec( $m[2] ) ) ) {
                return $m[0];
            }
            return $m[1] . $entity( mb_ord( $m[3], 'UTF-8' ) );
        },
        $title
    );
    return $title;
}

/** Keep markers as entities whenever a post or page is saved (editor, quick edit, REST). */
function opensiddur_normalize_title_markers_on_save( $data ) {
    if ( isset( $data['post_type'], $data['post_title'] ) && in_array( $data['post_type'], array( 'post', 'page', 'revision' ), true ) ) {
        $data['post_title'] = opensiddur_normalize_title_markers( $data['post_title'] );
    }
    return $data;
}
add_filter( 'wp_insert_post_data', 'opensiddur_normalize_title_markers_on_save', 20 );


if ( defined( 'WP_CLI' ) && WP_CLI ) {

    /**
     * Write the title markers of existing posts and pages as uppercase hex entities.
     *
     * Only the titles change, directly in the database: no revisions, no change
     * to modified dates, no save hooks. Posts of every status are included
     * (published, drafts, private...). The JSON backups pick up the new titles
     * at the next full (Sunday) run, or straight away with the export-json
     * command the summary prints.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Change nothing; list every title that would change.
     *
     * [--ids=<ids>]
     * : Only these post IDs, comma separated.
     *
     * ## EXAMPLES
     *
     *     wp opensiddur normalize-title-markers --dry-run
     *     wp opensiddur normalize-title-markers
     *
     * @when after_wp_load
     */
    function opensiddur_cli_normalize_title_markers( $args, $assoc ) {
        global $wpdb;
        $dry = ! empty( $assoc['dry-run'] );

        $where = "post_type IN ('post','page') AND post_status NOT IN ('auto-draft','inherit','trash')";
        if ( ! empty( $assoc['ids'] ) ) {
            $ids    = array_filter( array_map( 'intval', explode( ',', $assoc['ids'] ) ) );
            $where .= ' AND ID IN (' . implode( ',', $ids ) . ')';
        }
        $rows = $wpdb->get_results( "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE $where ORDER BY ID" );

        $changed = array();
        foreach ( $rows as $row ) {
            $new = opensiddur_normalize_title_markers( $row->post_title );
            if ( $new === $row->post_title ) {
                continue;
            }
            $changed[] = (int) $row->ID;
            WP_CLI::log( "{$row->ID} ({$row->post_status})\n  - {$row->post_title}\n  + {$new}" );
            if ( ! $dry ) {
                $wpdb->update( $wpdb->posts, array( 'post_title' => $new ), array( 'ID' => $row->ID ) );
                clean_post_cache( (int) $row->ID );
            }
        }

        WP_CLI::log( '' );
        WP_CLI::log( count( $rows ) . ' titles checked, ' . count( $changed ) . ( $dry ? ' would change.' : ' changed.' ) );
        if ( $changed && ! $dry ) {
            WP_CLI::log( 'To update their JSON backups now rather than on Sunday:' );
            WP_CLI::log( '  wp opensiddur export-json --dir=<repository copy> --ids=' . implode( ',', $changed ) );
        }
        WP_CLI::success( $dry ? 'Dry run: nothing changed.' : 'Done.' );
    }
    WP_CLI::add_command( 'opensiddur normalize-title-markers', 'opensiddur_cli_normalize_title_markers' );
}
