<?php
/**
 * Puts finished transtropilation posts (Len Fellman) into the database.
 *
 * The posts are in the "posts" folder beside this script, one file for each
 * post ID, with posts/manifest.json. They are made by
 * scripts/transtropilation/publish.py.
 *
 * It changes the content of the listed posts and nothing else. For each post:
 *  - It is skipped if its content on the site is no longer the content that
 *    the new version was made from, or if it is open in the editor.
 *  - A post named in posts/by-hand.json is never touched, not even by "replace".
 *  - The old content is saved first, in the "backup" folder beside this
 *    script. A backup is never overwritten.
 *  - After saving, the post is read back. If the content did not go in
 *    exactly, or anything else about the post changed, the post is put back
 *    as it was and the script stops. The same if another plugin fails.
 *
 * Run from the WordPress folder:
 *   wp eval-file ~/transtropilations/apply-transtropilations.php                      (lists what would change)
 *   wp eval-file ~/transtropilations/apply-transtropilations.php apply 24432 27218    (changes these posts)
 *   wp eval-file ~/transtropilations/apply-transtropilations.php apply all            (changes every post on the list)
 *   wp eval-file ~/transtropilations/apply-transtropilations.php restore 24432        (puts back the old content)
 *   wp eval-file ~/transtropilations/apply-transtropilations.php replace 22856        (changes a post even though it was edited; needs IDs)
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) ) {
    exit;
}

$dir = __DIR__;
if ( ! is_file( "$dir/posts/manifest.json" ) ) {                  // some versions of WP-CLI don't give the script's own folder
    $dir = getenv( 'HOME' ) . '/transtropilations';
}
$manifest = is_file( "$dir/posts/manifest.json" ) ? json_decode( file_get_contents( "$dir/posts/manifest.json" ), true ) : null;
if ( ! $manifest ) {
    WP_CLI::error( "Can't find posts/manifest.json beside the script." );
}
$backups = "$dir/backup";

$args = isset( $args ) ? array_values( $args ) : array();
$mode = $args ? array_shift( $args ) : 'list';
if ( ! in_array( $mode, array( 'list', 'apply', 'restore', 'replace' ), true ) ) {
    WP_CLI::error( "Use no word at all (to list), or \"apply\", \"restore\" or \"replace\" with post IDs, or \"apply all\"." );
}
if ( 'list' !== $mode && ! $args ) {
    WP_CLI::error( "Which posts? Add their IDs, or \"all\"." );
}
if ( 'replace' === $mode && in_array( 'all', $args, true ) ) {
    WP_CLI::error( "\"replace\" writes over edited posts, so it needs their IDs. Nothing was changed." );
}
// Posts that are now kept by hand on the site. The script never touches them, whatever it is asked and whatever is on the list.
$by_hand = is_file( "$dir/posts/by-hand.json" ) ? json_decode( file_get_contents( "$dir/posts/by-hand.json" ), true ) : null;
if ( ! is_array( $by_hand ) ) {
    WP_CLI::error( "posts/by-hand.json is missing or damaged. Upload the zip again. Nothing was changed." );
}
foreach ( array_map( 'intval', $args ) as $id ) {
    if ( isset( $by_hand[ $id ] ) ) {
        WP_CLI::error( "Post $id ({$by_hand[ $id ]}) is kept by hand on the site, so this script leaves it alone. Nothing was changed." );
    }
}
$manifest = array_diff_key( $manifest, $by_hand );
$ids = ( ! $args || array( 'all' ) === $args ) ? array_keys( $manifest ) : array_map( 'intval', $args );
foreach ( $ids as $id ) {
    if ( ! isset( $manifest[ $id ] ) ) {
        WP_CLI::error( "Post $id is not on the list. Nothing was changed." );
    }
}

/** The same as digest() in publish.py. */
$digest = function ( $text ) {
    return md5( trim( str_replace( "\r\n", "\n", $text ) ) );
};

/** All of a post but its content and the times it was last changed. */
$rest = function ( $id ) {
    clean_post_cache( $id );
    $post = get_post( $id, ARRAY_A );
    unset( $post['post_content'], $post['post_modified'], $post['post_modified_gmt'], $post['post_content_filtered'] );
    unset( $post['ancestors'], $post['page_template'], $post['comment_count'] );
    unset( $post['tags_input'], $post['post_category'] );         // lists of names; the tags and categories themselves are compared below
    $meta = get_post_meta( $id );
    foreach ( array_keys( $meta ) as $key ) {
        if ( preg_match( '/^_(edit_|oembed_|encloseme|pingme|wp_old_)|view|hits|cache/', $key ) ) {
            unset( $meta[ $key ] );                               // these come and go by themselves
        }
    }
    unset( $meta['content_modified_gmt'] );                       // the site's "Last revised" date, which follows the content
    ksort( $meta );
    $terms = array();
    foreach ( get_object_taxonomies( get_post_type( $id ) ) as $taxonomy ) {
        $found = wp_get_object_terms( $id, $taxonomy, array( 'fields' => 'ids' ) );
        if ( ! is_wp_error( $found ) ) {
            sort( $found );
            $terms[ $taxonomy ] = $found;
        }
    }
    return array( 'post' => $post, 'meta' => $meta, 'terms' => $terms );
};

/** Names what differs between two results of $rest. */
$differences = function ( $a, $b ) {
    $out = array();
    foreach ( $a as $part => $values ) {
        foreach ( array_unique( array_merge( array_keys( $values ), array_keys( $b[ $part ] ) ) ) as $key ) {
            if ( ( isset( $values[ $key ] ) ? $values[ $key ] : null ) != ( isset( $b[ $part ][ $key ] ) ? $b[ $part ][ $key ] : null ) ) {
                $out[] = "$part: $key";
            }
        }
    }
    return $out;
};

/** Saves the content. Returns an error message, or ''. */
$save = function ( $id, $content ) {
    try {
        $done = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $content ) ), true );
    } catch ( Throwable $e ) {
        clean_post_cache( $id );
        return 'another plugin failed while the post was being saved: ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ', line ' . $e->getLine() . ')';
    }
    if ( is_wp_error( $done ) ) {
        return $done->get_error_message();
    }
    clean_post_cache( $id );
    if ( function_exists( 'w3tc_flush_post' ) ) {
        w3tc_flush_post( $id );
    }
    return '';
};

/** Puts a post back as it was, writing straight to the database so that no plugin can interfere. */
$undo = function ( $id, $old, $before, $changed ) use ( $differences, $rest ) {
    global $wpdb;
    $row = array( 'post_content' => $old );
    foreach ( $changed as $what ) {
        list( $part, $key ) = explode( ': ', $what, 2 );
        if ( 'post' === $part && is_scalar( $before['post'][ $key ] ) ) {
            $row[ $key ] = $before['post'][ $key ];
        } elseif ( 'meta' === $part ) {
            delete_post_meta( $id, $key );
            foreach ( isset( $before['meta'][ $key ] ) ? $before['meta'][ $key ] : array() as $value ) {
                add_post_meta( $id, wp_slash( $key ), wp_slash( maybe_unserialize( $value ) ) );
            }
        } elseif ( 'terms' === $part ) {
            wp_set_object_terms( $id, $before['terms'][ $key ], $key );
        }
    }
    $wpdb->update( $wpdb->posts, $row, array( 'ID' => $id ) );
    clean_post_cache( $id );
    return get_post( $id )->post_content === $old && ! $differences( $before, $rest( $id ) );
};

// With no one logged in, WordPress would strip classes and other markup from the content as it is saved.
kses_remove_filters();

// Some plugins (Yoast SEO) draw the whole page as a post is saved, and Advanced iFrame fails when it is
// drawn from the Terminal. Leave its frames out, for this run of the script only; the site isn't affected.
foreach ( $GLOBALS['shortcode_tags'] as $tag => $callback ) {
    $owner = is_array( $callback ) ? ( is_object( $callback[0] ) ? get_class( $callback[0] ) : $callback[0] ) : '';
    if ( 0 === strpos( $tag, 'advanced_iframe' ) || 0 === stripos( (string) $owner, 'advancediframe' ) ) {
        add_shortcode( $tag, '__return_empty_string' );
    }
}

$counts = array( 'changed' => 0, 'ready' => 0, 'already done' => 0, 'skipped' => 0 );
foreach ( $ids as $id ) {
    $title = "$id  {$manifest[ $id ]['title']}";
    $post  = get_post( $id );
    if ( ! $post ) {
        WP_CLI::warning( "$title: SKIPPED, there is no such post." );
        ++$counts['skipped'];
        continue;
    }
    $now  = $digest( $post->post_content );
    $file = "$backups/$id.html";

    if ( 'restore' === $mode ) {
        if ( ! is_file( $file ) ) {
            WP_CLI::warning( "$title: SKIPPED, there is no backup." );
            ++$counts['skipped'];
            continue;
        }
        if ( $now !== $manifest[ $id ]['after'] ) {
            WP_CLI::warning( "$title: SKIPPED, it has been changed since this script saved it (or is already restored)." );
            ++$counts['skipped'];
            continue;
        }
        $new = file_get_contents( $file );
    } else {
        $source = "$dir/posts/$id.html";
        $new    = is_file( $source ) ? file_get_contents( $source ) : '';
        if ( $now === $manifest[ $id ]['after'] ) {
            WP_CLI::log( "$title: already done." );
            ++$counts['already done'];
            continue;
        }
        if ( $digest( $new ) !== $manifest[ $id ]['after'] ) {
            WP_CLI::warning( "$title: SKIPPED, posts/$id.html is missing or damaged. Upload it again." );
            ++$counts['skipped'];
            continue;
        }
        if ( 'replace' !== $mode && ! in_array( $now, (array) $manifest[ $id ]['before'], true ) ) {
            WP_CLI::warning( "$title: SKIPPED, the post has been edited since the new version was made." );
            ++$counts['skipped'];
            continue;
        }
    }
    $lock = explode( ':', (string) get_post_meta( $id, '_edit_lock', true ) );
    if ( (int) $lock[0] > time() - 150 ) {
        WP_CLI::warning( "$title: SKIPPED, it is open in the editor." );
        ++$counts['skipped'];
        continue;
    }
    if ( 'list' === $mode ) {
        WP_CLI::log( sprintf( '%s: ready (%s characters now, %s new).', $title, number_format( strlen( $post->post_content ) ), number_format( strlen( $new ) ) ) );
        ++$counts['ready'];
        continue;
    }

    $old = $post->post_content;
    if ( 'restore' !== $mode ) {
        if ( ! is_dir( $backups ) && ! mkdir( $backups, 0700, true ) ) {
            WP_CLI::error( "Can't make the folder $backups. Stopped before changing post $id." );
        }
        if ( ! is_file( $file ) ) {
            file_put_contents( $file, $old );
        }
        if ( file_get_contents( $file ) !== $old ) {              // not written whole, or an earlier backup of another version
            $file = "$backups/$id-" . gmdate( 'Ymd-His' ) . '.html';
            file_put_contents( $file, $old );
            if ( file_get_contents( $file ) !== $old ) {
                WP_CLI::error( "Can't write the backup $file. Stopped before changing post $id." );
            }
        }
    }

    $before  = $rest( $id );
    $problem = $save( $id, $new );
    if ( ! $problem && $digest( get_post( $id )->post_content ) !== $digest( $new ) ) {
        $problem = 'the content did not go in exactly as written';
    }
    $moved = $differences( $before, $rest( $id ) );
    if ( $moved && ! $problem ) {
        $problem = 'something other than the content changed (' . implode( ', ', $moved ) . ')';
    }
    if ( $problem ) {
        $back = $undo( $id, $old, $before, $moved ) ? 'The post is back as it was' : "The post could NOT be put back fully; its old content is in $file";
        WP_CLI::error( "$title: $problem. $back. Stopped; {$counts['changed']} post(s) were changed before this one." );
    }
    WP_CLI::log( "$title: " . ( 'restore' === $mode ? 'old content restored.' : 'changed.' ) );
    ++$counts['changed'];
}

$summary = array();
foreach ( $counts as $what => $n ) {
    if ( $n ) {
        $summary[] = "$n $what";
    }
}
WP_CLI::success( implode( ', ', $summary ) . ( 'list' === $mode ? '. Nothing was changed; this was only the list.' : '.' ) );
