<?php
/**
 * Open Siddur Site Functions: resource types
 *
 * The kind of resource a post is (a printed book from scans, a sourcesheet, a
 * canonical haftarah...), kept as post metadata in the `resource_type` field,
 * with the title marker set from it. The field is the record; the emoji at the
 * start of the title is how it is shown.
 *
 * - The field is an ACF select ("Resource type") in the post and page editors.
 *   It is registered here in code, so it is versioned with the plugin and does
 *   not appear among ACF's editable field groups.
 * - The value stored is a stable slug (e.g. `scanned-print-book`), not the
 *   emoji, so a marker can be changed later without touching the data.
 * - Saving a post sets the start of its title from the field: the type's marker,
 *   or no marker for "None". When the field is empty (not yet classified) the
 *   title is left as it is, and a marker typed into the title fills the field.
 * - `wp opensiddur backfill-resource-types` fills the field from the markers
 *   already in titles; `wp opensiddur set-resource-type <type> <ids>...` sets
 *   it (and the titles) for a list of posts.
 * - posts.json and the per-post JSON files carry `resource_type`.
 *
 * Works without ACF too: everything but the editor field reads and writes
 * the post meta directly.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** The post meta key, which is also the ACF field name. */
const OPENSIDDUR_RESOURCE_TYPE_META = 'resource_type';
/** The ACF field key (stored by ACF beside the value as `_resource_type`). */
const OPENSIDDUR_RESOURCE_TYPE_FIELD_KEY = 'field_opensiddur_resource_type';
/** The value for "this post deliberately has no marker". */
const OPENSIDDUR_RESOURCE_TYPE_NONE = 'none';

/**
 * The resource types, in menu order: slug => array(
 *   'cp'      => the marker's code point,
 *   'name'    => the character's Unicode name (lowercase),
 *   'meaning' => what it marks, as in TITLE-MARKERS.md,
 *   'vs'      => optional variation selector written after the marker on new titles.
 * )
 * This is the one list in code; opensiddur_title_markers() is built from it.
 * Keep it in step with TITLE-MARKERS.md. Slugs are stored in the database and
 * the JSON backups: change a meaning or a marker freely, but not a slug.
 */
function opensiddur_resource_types() {
    return array(
        'scanned-print-book'          => array( 'cp' => 0x1F4D6, 'name' => 'open book', 'meaning' => 'A book we have from scans of a printed edition' ),
        'digital-book'                => array( 'cp' => 0x1F56E, 'name' => 'book', 'meaning' => 'A book published digitally, which we have as a Unicode text edition' ),
        'print-original'              => array( 'cp' => 0x1F5CD, 'name' => 'empty pages', 'meaning' => 'A digital original made for print: a PDF booklet or handout meant for paper' ),
        'web-original'                => array( 'cp' => 0x1F5CE, 'name' => 'document', 'meaning' => 'A digital original from the web, never formatted for print' ),
        'single-source'               => array( 'cp' => 0x1F4C4, 'name' => 'page facing up', 'meaning' => 'A single source, or a dvar tefilah' ),
        'sourcesheet'                 => array( 'cp' => 0x1F5D0, 'name' => 'pages', 'meaning' => 'A sourcesheet: multiple sources' ),
        'torah-reading'               => array( 'cp' => 0x1F4DC, 'name' => 'scroll', 'meaning' => 'Torah readings (not haftarot)' ),
        'canonical-haftarah-megillah' => array( 'cp' => 0x1F4AC, 'name' => 'speech balloon', 'meaning' => 'Canonical haftarot and megillot' ),
        'noncanonical-reading'        => array( 'cp' => 0x1F4C3, 'name' => 'page with curl', 'meaning' => 'A non-canonical work: extracanonical megillot and haftarot, and other texts outside the Tanakh that are read, studied or used rather than prayed (apocrypha, midrash, mussar, esoteric and magical texts, modern readings)' ),
        'periodical-article'          => array( 'cp' => 0x1F4F0, 'name' => 'newspaper', 'meaning' => 'A newspaper or periodical article' ),
        'scholarly-work'              => array( 'cp' => 0x1F4D5, 'name' => 'closed book', 'meaning' => 'A scholarly work about the Open Siddur Project', 'vs' => 0xFE0E ),
        'index-page'                  => array( 'cp' => 0x261E,  'name' => 'white right pointing index', 'meaning' => 'A site index page (for now)' ),
    );
}

/** A code point as the uppercase hex entity titles use, e.g. "&#x1F4D6;". */
function opensiddur_marker_entity( $cp ) {
    return '&#x' . strtoupper( dechex( $cp ) ) . ';';
}

/** The marker as it goes at the start of a title of this type, without the space ('' for none/unknown). */
function opensiddur_resource_type_marker( $slug ) {
    $types = opensiddur_resource_types();
    if ( ! isset( $types[ $slug ] ) ) {
        return '';
    }
    $t = $types[ $slug ];
    return opensiddur_marker_entity( $t['cp'] ) . ( isset( $t['vs'] ) ? opensiddur_marker_entity( $t['vs'] ) : '' );
}

/** A post's resource type slug: a type's slug, 'none', or '' when not yet classified. */
function opensiddur_get_resource_type( $post_id ) {
    $slug = (string) get_post_meta( $post_id, OPENSIDDUR_RESOURCE_TYPE_META, true );
    if ( OPENSIDDUR_RESOURCE_TYPE_NONE === $slug || isset( opensiddur_resource_types()[ $slug ] ) ) {
        return $slug;
    }
    return '';
}

/**
 * The resource type for the JSON files: null when not yet classified, else
 * {"slug", "meaning", "marker"} (marker null for "none").
 */
function opensiddur_resource_type_export( $post_id ) {
    $slug = opensiddur_get_resource_type( $post_id );
    if ( '' === $slug ) {
        return null;
    }
    if ( OPENSIDDUR_RESOURCE_TYPE_NONE === $slug ) {
        return array( 'slug' => $slug, 'meaning' => 'None of the listed types', 'marker' => null );
    }
    $t = opensiddur_resource_types()[ $slug ];
    return array( 'slug' => $slug, 'meaning' => $t['meaning'], 'marker' => opensiddur_marker_entity( $t['cp'] ) );
}

/**
 * Split a title (markers already written as entities) into its leading
 * resource-type marker and the rest.
 * Returns array( slug or '', the marker text as found incl. variation selector, rest of the title ).
 * Only resource-type markers count here; a flag or 🌐 at the start stays part of the title.
 */
function opensiddur_split_title_marker( $title ) {
    $title = (string) $title;
    if ( preg_match( '/^\s*&#x([0-9A-Fa-f]+);((?:&#x[Ff][Ee]0[EeFf];)?)\s*/', $title, $m ) ) {
        $cp = hexdec( $m[1] );
        foreach ( opensiddur_resource_types() as $slug => $t ) {
            if ( $t['cp'] === $cp ) {
                return array( $slug, '&#x' . $m[1] . ';' . $m[2], substr( $title, strlen( $m[0] ) ) );
            }
        }
    }
    return array( '', '', $title );
}

/**
 * The title with its leading marker set for this type: replaced, added, or
 * (for 'none') removed. An existing variation selector is kept when the marker
 * itself stays the same. For '' (not classified) the title is returned as is.
 */
function opensiddur_apply_resource_type_to_title( $title, $slug ) {
    if ( '' === $slug ) {
        return $title;
    }
    $title = opensiddur_normalize_title_markers( (string) $title );
    list( $current, $found, $rest ) = opensiddur_split_title_marker( $title );
    if ( OPENSIDDUR_RESOURCE_TYPE_NONE === $slug ) {
        return $rest;
    }
    if ( $current === $slug ) {
        return $found . ' ' . $rest; // keep its variation selector, tidy the space
    }
    return opensiddur_resource_type_marker( $slug ) . ' ' . $rest;
}


/**
 * A title for display in HTML with its leading resource-type marker wrapped in
 * <span class="os-title-marker">, so the theme can keep the marker out of bold
 * headings (a faux-bold SimpleCLM symbol is hard to read). Titles without a
 * marker are returned unchanged. For HTML output only: not for attributes,
 * feeds or plain text.
 */
function opensiddur_title_marker_html( $title ) {
    if ( ! is_string( $title ) || '' === $title ) {
        return $title;
    }
    list( $slug, $found, $rest ) = opensiddur_split_title_marker( $title );
    if ( '' === $slug ) {
        return $title;
    }
    return '<span class="os-title-marker">' . $found . '</span> ' . $rest;
}


/* ---------------------------------------------------------------------------
 * The editor field (ACF)
 * ------------------------------------------------------------------------- */

function opensiddur_register_resource_type_field() {
    if ( ! function_exists( 'acf_add_local_field_group' ) ) {
        return;
    }
    $choices = array();
    foreach ( opensiddur_resource_types() as $slug => $t ) {
        // The character itself in the menu, so the editor sees the marker
        $choices[ $slug ] = mb_chr( $t['cp'], 'UTF-8' ) . ( isset( $t['vs'] ) ? mb_chr( $t['vs'], 'UTF-8' ) : '' ) . '  ' . $t['meaning'];
    }
    $choices[ OPENSIDDUR_RESOURCE_TYPE_NONE ] = 'None of these (no marker in the title)';

    acf_add_local_field_group( array(
        'key'                   => 'group_opensiddur_resource_type',
        'title'                 => 'Resource type',
        'fields'                => array(
            array(
                'key'           => OPENSIDDUR_RESOURCE_TYPE_FIELD_KEY,
                'label'         => 'Resource type',
                'name'          => OPENSIDDUR_RESOURCE_TYPE_META,
                'type'          => 'select',
                'instructions'  => 'Sets the marker at the start of the title when the post is saved. Leave empty to leave the title as it is.',
                'choices'       => $choices,
                'allow_null'    => 1,
                'multiple'      => 0,
                'ui'            => 0,
                'return_format' => 'value',
                'placeholder'   => '— Not yet classified —',
            ),
        ),
        'location'              => array(
            array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ),
            array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'page' ) ),
        ),
        'position'              => 'side',
        'style'                 => 'default',
        'menu_order'            => 0,
        'active'                => true,
        'show_in_rest'          => 0,
    ) );
}
add_action( 'acf/include_fields', 'opensiddur_register_resource_type_field' );


/* ---------------------------------------------------------------------------
 * Keeping the title and the field in step
 * ------------------------------------------------------------------------- */

/**
 * On every save of a post or page (editor, quick edit, REST, wp_update_post):
 * set the title's marker from the stored field. Runs after the entity
 * normalizer (priority 20). When the field has changed in this same save, the
 * acf/save_post hook below finishes the job, since ACF stores its fields only
 * after the post itself is saved.
 */
function opensiddur_resource_type_title_on_save( $data, $postarr ) {
    if ( ! isset( $data['post_type'], $data['post_title'] ) || ! in_array( $data['post_type'], array( 'post', 'page' ), true ) ) {
        return $data;
    }
    if ( in_array( $data['post_status'] ?? '', array( 'auto-draft', 'trash' ), true ) || empty( $postarr['ID'] ) ) {
        return $data;
    }
    $slug = opensiddur_get_resource_type( (int) $postarr['ID'] );
    if ( '' !== $slug ) {
        // wp_insert_post_data gives slashed data
        $title              = opensiddur_apply_resource_type_to_title( wp_unslash( $data['post_title'] ), $slug );
        $data['post_title'] = wp_slash( $title );
    }
    return $data;
}
add_filter( 'wp_insert_post_data', 'opensiddur_resource_type_title_on_save', 25, 2 );

/**
 * After ACF has stored the field: write the matching title. If the field is
 * empty and the title starts with a marker, fill the field from the title
 * instead, so a marker typed by hand is recorded.
 *
 * The title is written straight to the database (no new revision, no second
 * round of save hooks), as the normalize-title-markers command does.
 */
function opensiddur_sync_resource_type_after_save( $post_id ) {
    if ( ! is_numeric( $post_id ) ) {
        return; // options pages, users, terms...
    }
    opensiddur_sync_resource_type( (int) $post_id );
}
add_action( 'acf/save_post', 'opensiddur_sync_resource_type_after_save', 20 );

/**
 * The same after every save, including quick edit and saves without ACF.
 * ACF stores its fields on save_post at priority 10, so they are in by now.
 * Running twice is harmless: the second run finds nothing to change.
 */
function opensiddur_sync_resource_type_on_save_post( $post_id, $post ) {
    if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
        return;
    }
    opensiddur_sync_resource_type( (int) $post_id );
}
add_action( 'save_post', 'opensiddur_sync_resource_type_on_save_post', 20, 2 );

function opensiddur_sync_resource_type( $post_id ) {
    global $wpdb;
    $post = get_post( $post_id );
    if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) || in_array( $post->post_status, array( 'auto-draft', 'trash', 'inherit' ), true ) ) {
        return;
    }
    $slug = opensiddur_get_resource_type( $post_id );
    if ( '' === $slug ) {
        list( $from_title ) = opensiddur_split_title_marker( opensiddur_normalize_title_markers( $post->post_title ) );
        if ( '' !== $from_title ) {
            opensiddur_set_resource_type( $post_id, $from_title );
        }
        return;
    }
    $title = opensiddur_apply_resource_type_to_title( $post->post_title, $slug );
    if ( $title !== $post->post_title ) {
        $wpdb->update( $wpdb->posts, array( 'post_title' => $title ), array( 'ID' => $post_id ) );
        clean_post_cache( $post_id );
    }
}

/** Store a resource type the way ACF would (value plus field-key reference). */
function opensiddur_set_resource_type( $post_id, $slug ) {
    update_post_meta( $post_id, OPENSIDDUR_RESOURCE_TYPE_META, $slug );
    update_post_meta( $post_id, '_' . OPENSIDDUR_RESOURCE_TYPE_META, OPENSIDDUR_RESOURCE_TYPE_FIELD_KEY );
}


/* ---------------------------------------------------------------------------
 * Posts and Pages lists: a "Type" column and a filter
 * ------------------------------------------------------------------------- */

function opensiddur_resource_type_column( $columns ) {
    $new = array();
    foreach ( $columns as $key => $label ) {
        $new[ $key ] = $label;
        if ( 'title' === $key ) {
            $new['resource_type'] = 'Type';
        }
    }
    return $new;
}
add_filter( 'manage_posts_columns', 'opensiddur_resource_type_column' );
add_filter( 'manage_pages_columns', 'opensiddur_resource_type_column' );

function opensiddur_resource_type_column_value( $column, $post_id ) {
    if ( 'resource_type' !== $column ) {
        return;
    }
    $slug = opensiddur_get_resource_type( $post_id );
    if ( '' === $slug ) {
        echo '<span title="Not yet classified" style="color:#999">—</span>';
    } elseif ( OPENSIDDUR_RESOURCE_TYPE_NONE === $slug ) {
        echo '<span title="None of these">∅</span>';
    } else {
        $t = opensiddur_resource_types()[ $slug ];
        echo '<span title="' . esc_attr( $t['meaning'] ) . '" style="font-size:1.4em">' . opensiddur_marker_entity( $t['cp'] ) . '</span>';
    }
}
add_action( 'manage_posts_custom_column', 'opensiddur_resource_type_column_value', 10, 2 );
add_action( 'manage_pages_custom_column', 'opensiddur_resource_type_column_value', 10, 2 );

function opensiddur_resource_type_column_style() {
    echo '<style>.column-resource_type{width:3.5em;text-align:center}</style>';
}
add_action( 'admin_head-edit.php', 'opensiddur_resource_type_column_style' );

/** A "All resource types" dropdown above the list, including "Not yet classified". */
function opensiddur_resource_type_filter_dropdown( $post_type ) {
    if ( ! in_array( $post_type, array( 'post', 'page' ), true ) ) {
        return;
    }
    $current = isset( $_GET['resource_type'] ) ? sanitize_key( wp_unslash( $_GET['resource_type'] ) ) : '';
    echo '<select name="resource_type"><option value="">All resource types</option>';
    echo '<option value="unclassified"' . selected( $current, 'unclassified', false ) . '>Not yet classified</option>';
    foreach ( opensiddur_resource_types() as $slug => $t ) {
        echo '<option value="' . esc_attr( $slug ) . '"' . selected( $current, $slug, false ) . '>' . opensiddur_marker_entity( $t['cp'] ) . ' ' . esc_html( $t['meaning'] ) . '</option>';
    }
    echo '<option value="none"' . selected( $current, 'none', false ) . '>None of these</option>';
    echo '</select>';
}
add_action( 'restrict_manage_posts', 'opensiddur_resource_type_filter_dropdown' );

function opensiddur_resource_type_filter_query( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() || empty( $_GET['resource_type'] ) ) {
        return;
    }
    global $pagenow;
    if ( 'edit.php' !== $pagenow ) {
        return;
    }
    $want = sanitize_key( wp_unslash( $_GET['resource_type'] ) );
    $meta = (array) $query->get( 'meta_query' );
    if ( 'unclassified' === $want ) {
        $meta[] = array(
            'relation' => 'OR',
            array( 'key' => OPENSIDDUR_RESOURCE_TYPE_META, 'compare' => 'NOT EXISTS' ),
            array( 'key' => OPENSIDDUR_RESOURCE_TYPE_META, 'value' => '' ),
        );
    } elseif ( OPENSIDDUR_RESOURCE_TYPE_NONE === $want || isset( opensiddur_resource_types()[ $want ] ) ) {
        $meta[] = array( 'key' => OPENSIDDUR_RESOURCE_TYPE_META, 'value' => $want );
    } else {
        return;
    }
    $query->set( 'meta_query', $meta );
}
add_action( 'pre_get_posts', 'opensiddur_resource_type_filter_query' );


/* ---------------------------------------------------------------------------
 * WP-CLI: fill the field from existing titles
 * ------------------------------------------------------------------------- */

if ( defined( 'WP_CLI' ) && WP_CLI ) {

    /**
     * Fill the resource_type field from the marker at the start of each title.
     *
     * Only posts whose field is empty are filled; a post whose field disagrees
     * with its title is listed, not changed. Titles are not changed (run
     * normalize-title-markers first, so every marker is an entity). Posts of
     * every status are included.
     *
     * ## OPTIONS
     *
     * [--dry-run]
     * : Change nothing; list what would be filled.
     *
     * [--ids=<ids>]
     * : Only these post IDs, comma separated.
     *
     * ## EXAMPLES
     *
     *     wp opensiddur backfill-resource-types --dry-run
     *     wp opensiddur backfill-resource-types
     *
     * @when after_wp_load
     */
    function opensiddur_cli_backfill_resource_types( $args, $assoc ) {
        global $wpdb;
        $dry = ! empty( $assoc['dry-run'] );

        $where = "post_type IN ('post','page') AND post_status NOT IN ('auto-draft','inherit','trash')";
        if ( ! empty( $assoc['ids'] ) ) {
            $ids    = array_filter( array_map( 'intval', explode( ',', $assoc['ids'] ) ) );
            $where .= ' AND ID IN (' . implode( ',', $ids ) . ')';
        }
        $rows = $wpdb->get_results( "SELECT ID, post_title, post_status FROM {$wpdb->posts} WHERE $where ORDER BY ID" );

        $filled = $conflicts = $already = 0;
        $changed = array();
        $counts  = array();
        foreach ( $rows as $row ) {
            list( $from_title ) = opensiddur_split_title_marker( opensiddur_normalize_title_markers( $row->post_title ) );
            if ( '' === $from_title ) {
                continue;
            }
            $stored = opensiddur_get_resource_type( (int) $row->ID );
            if ( $stored === $from_title ) {
                $already++;
                continue;
            }
            if ( '' !== $stored ) {
                $conflicts++;
                WP_CLI::warning( "{$row->ID}: field is '{$stored}' but the title's marker is '{$from_title}' (left as is): {$row->post_title}" );
                continue;
            }
            $filled++;
            $changed[] = (int) $row->ID;
            $counts[ $from_title ] = ( $counts[ $from_title ] ?? 0 ) + 1;
            WP_CLI::log( "{$row->ID} ({$row->post_status}) {$from_title}: {$row->post_title}" );
            if ( ! $dry ) {
                opensiddur_set_resource_type( (int) $row->ID, $from_title );
            }
        }

        WP_CLI::log( '' );
        foreach ( $counts as $slug => $n ) {
            WP_CLI::log( sprintf( '  %-28s %d', $slug, $n ) );
        }
        WP_CLI::log( count( $rows ) . " posts checked: {$filled}" . ( $dry ? ' would be filled' : ' filled' ) . ", {$already} already set, {$conflicts} conflicts." );
        if ( $changed && ! $dry ) {
            WP_CLI::log( 'Their JSON backups pick up resource_type at the next full run, or now with:' );
            WP_CLI::log( '  wp opensiddur export-json --dir=<repository copy> --ids=' . implode( ',', $changed ) );
        }
        WP_CLI::success( $dry ? 'Dry run: nothing changed.' : 'Done.' );
    }
    WP_CLI::add_command( 'opensiddur backfill-resource-types', 'opensiddur_cli_backfill_resource_types' );

    /**
     * Set the resource type of the given posts, and the marker in their titles.
     *
     * Replaces whatever type the field had. Titles are written straight to the
     * database (no revisions, no change to modified dates), as with
     * normalize-title-markers.
     *
     * ## OPTIONS
     *
     * <type>
     * : A type's slug (see TITLE-MARKERS.md), or "none" for no marker.
     *
     * <ids>...
     * : Post IDs, separated by spaces or commas.
     *
     * [--dry-run]
     * : Change nothing; list what would change.
     *
     * ## EXAMPLES
     *
     *     wp opensiddur set-resource-type noncanonical-reading 14162 64919 --dry-run
     *
     * @when after_wp_load
     */
    function opensiddur_cli_set_resource_type( $args, $assoc ) {
        global $wpdb;
        $dry  = ! empty( $assoc['dry-run'] );
        $slug = array_shift( $args );
        if ( OPENSIDDUR_RESOURCE_TYPE_NONE !== $slug && ! isset( opensiddur_resource_types()[ $slug ] ) ) {
            WP_CLI::error( "Unknown type '{$slug}'. Types: " . implode( ', ', array_keys( opensiddur_resource_types() ) ) . ', none' );
        }
        $ids = array_filter( array_map( 'intval', preg_split( '/[\s,]+/', implode( ',', $args ) ) ) );

        $changed = array();
        foreach ( $ids as $id ) {
            $post = get_post( $id );
            if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
                WP_CLI::warning( "{$id}: no such post or page" );
                continue;
            }
            $old_type  = opensiddur_get_resource_type( $id );
            $new_title = opensiddur_apply_resource_type_to_title( $post->post_title, $slug );
            if ( $old_type === $slug && $new_title === $post->post_title ) {
                WP_CLI::log( "{$id}: already {$slug}" );
                continue;
            }
            $changed[] = $id;
            WP_CLI::log( "{$id}: " . ( '' === $old_type ? '(not set)' : $old_type ) . " -> {$slug}\n  - {$post->post_title}\n  + {$new_title}" );
            if ( ! $dry ) {
                opensiddur_set_resource_type( $id, $slug );
                if ( $new_title !== $post->post_title ) {
                    $wpdb->update( $wpdb->posts, array( 'post_title' => $new_title ), array( 'ID' => $id ) );
                }
                clean_post_cache( $id );
            }
        }

        WP_CLI::log( '' );
        WP_CLI::log( count( $ids ) . ' posts given, ' . count( $changed ) . ( $dry ? ' would change.' : ' changed.' ) );
        if ( $changed && ! $dry ) {
            WP_CLI::log( 'To update their JSON backups now:' );
            WP_CLI::log( '  wp opensiddur export-json --dir=<repository copy> --ids=' . implode( ',', $changed ) );
        }
        WP_CLI::success( $dry ? 'Dry run: nothing changed.' : 'Done.' );
    }
    WP_CLI::add_command( 'opensiddur set-resource-type', 'opensiddur_cli_set_resource_type' );
}
