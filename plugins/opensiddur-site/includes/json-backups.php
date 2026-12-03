<?php
/**
 * Open Siddur Site Functions: JSON backups on GitHub
 *
 * 1. The "wp opensiddur export-json" command, which writes the per-post JSON
 *    backup files into a copy of the aharonium/opensiddur.org repository on
 *    the server (run nightly by scripts/sync-json-to-github.sh).
 * 2. Links from each published post or page to its backup file on GitHub:
 *    a <link rel="alternate"> in the page head, and a %json-backup-link%
 *    placeholder for the Atahualpa post footer (see the child theme's
 *    inc/postinfo.php).
 *
 * The links appear only when wp-config.php names the repository copy, e.g.
 *     define( 'OPENSIDDUR_JSON_REPO_DIR', '/home/USER/opensiddur.org-repo' );
 * and only once a post's file is there, so a link never points at a file
 * that hasn't been pushed yet.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'OPENSIDDUR_JSON_GITHUB_REPO', 'aharonium/opensiddur.org' );
define( 'OPENSIDDUR_JSON_GITHUB_BRANCH', 'master' );

/**
 * Where a post's backup file lives in the repository, e.g.
 * posts/prayers/lunisolar/.../some-slug_(69973).json
 *
 * Same rule as scripts/export_json.py: the folders are the permalink's path
 * without its last part, the file name is the slug plus the post ID.
 */
function opensiddur_json_backup_relpath( $post ) {
    $post = get_post( $post );
    if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
        return '';
    }
    $path  = (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH );
    $parts = array_values( array_filter( explode( '/', trim( $path, '/' ) ), 'strlen' ) );
    array_pop( $parts );
    foreach ( $parts as $part ) {
        if ( '.' === $part || '..' === $part ) {
            return '';
        }
    }
    $slug = str_replace( array( '/', '\\' ), '-', rawurldecode( $post->post_name ) );
    if ( '' === $slug ) {
        return '';
    }
    $dir = ( 'page' === $post->post_type ? 'pages' : 'posts' );
    return implode( '/', array_merge( array( $dir ), $parts, array( $slug . '_(' . $post->ID . ').json' ) ) );
}

/**
 * GitHub URL of a post's backup file, or '' if it isn't in the repository yet.
 * $kind: 'blob' (GitHub page with a download button) or 'raw' (the file itself).
 */
function opensiddur_json_backup_url( $post, $kind = 'blob' ) {
    $post = get_post( $post );
    if ( ! $post || 'publish' !== $post->post_status || post_password_required( $post ) ) {
        return '';
    }
    if ( ! defined( 'OPENSIDDUR_JSON_REPO_DIR' ) ) {
        return '';
    }
    $rel = opensiddur_json_backup_relpath( $post );
    if ( '' === $rel || ! file_exists( trailingslashit( OPENSIDDUR_JSON_REPO_DIR ) . $rel ) ) {
        return '';
    }
    $encoded = implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) );
    if ( 'raw' === $kind ) {
        return 'https://raw.githubusercontent.com/' . OPENSIDDUR_JSON_GITHUB_REPO . '/' . OPENSIDDUR_JSON_GITHUB_BRANCH . '/' . $encoded;
    }
    return 'https://github.com/' . OPENSIDDUR_JSON_GITHUB_REPO . '/blob/' . OPENSIDDUR_JSON_GITHUB_BRANCH . '/' . $encoded;
}

/** Link HTML for the post footer (the %json-backup-link% placeholder). */
function opensiddur_json_backup_link_html( $post = null ) {
    $url = opensiddur_json_backup_url( $post, 'blob' );
    if ( '' === $url ) {
        return '';
    }
    return '<a class="json-backup-link" href="' . esc_url( $url ) . '" rel="alternate" type="application/json" title="This post&#8217;s data as JSON, in the Open Siddur Project&#8217;s GitHub repository">JSON</a>';
}

/** <link rel="alternate"> in the head of single posts and pages, for crawlers and agents. */
function opensiddur_json_backup_head_link() {
    if ( ! is_singular( array( 'post', 'page' ) ) ) {
        return;
    }
    $url = opensiddur_json_backup_url( get_queried_object_id(), 'raw' );
    if ( '' !== $url ) {
        echo '<link rel="alternate" type="application/json" title="JSON backup on GitHub" href="' . esc_url( $url ) . '" />' . "\n";
    }
}
add_action( 'wp_head', 'opensiddur_json_backup_head_link', 20 );


if ( defined( 'WP_CLI' ) && WP_CLI ) {

    /**
     * Writes the JSON backup files of published posts and pages into a copy of
     * the opensiddur.org GitHub repository.
     */
    class OpenSiddur_Export_JSON_Command {

        const LAST_RUN_OPTION = 'opensiddur_export_json_last_run';

        /**
         * Write the per-post JSON backup files into the repository copy.
         *
         * A file is rewritten only when something besides last_updated has
         * changed, so a bulk change of modified dates doesn't touch every file.
         * Files of posts that are no longer published, or that moved to another
         * category folder, are removed every run.
         *
         * ## OPTIONS
         *
         * --dir=<dir>
         * : The repository copy (the folder that holds posts/ and pages/).
         *
         * [--all]
         * : Check every published post and page (the weekly full pass). Without
         * it, only those modified since the last run (minus an hour) are checked.
         *
         * [--ids=<ids>]
         * : Only these post IDs, comma separated.
         *
         * [--dry-run]
         * : Change nothing; report which files would change and which fields differ.
         *
         * [--show-diffs=<n>]
         * : Print where the content of the first <n> changed posts starts to differ.
         *
         * [--pause=<ms>]
         * : Milliseconds to wait after each post, to go easy on the server.
         * ---
         * default: 100
         * ---
         *
         * ## EXAMPLES
         *
         *     wp opensiddur export-json --dir=$HOME/opensiddur.org-repo --all --dry-run
         *     wp opensiddur export-json --dir=$HOME/opensiddur.org-repo
         *
         * @subcommand export-json
         */
        public function export_json( $args, $assoc ) {
            $dir = rtrim( (string) $assoc['dir'], '/' );
            if ( ! is_dir( $dir . '/posts' ) || ! is_dir( $dir . '/pages' ) ) {
                WP_CLI::error( "$dir doesn't look like the repository copy (no posts/ and pages/ folders)." );
            }
            $dry   = ! empty( $assoc['dry-run'] );
            $pause = max( 0, (int) $assoc['pause'] ) * 1000;
            $started_gmt = gmdate( 'Y-m-d H:i:s' );

            // Every published post and page
            $published = array_map( 'intval', get_posts( array(
                'post_type'        => array( 'post', 'page' ),
                'post_status'      => 'publish',
                'posts_per_page'   => -1,
                'fields'           => 'ids',
                'orderby'          => 'ID',
                'order'            => 'ASC',
                'suppress_filters' => true,
            ) ) );
            $published_set = array_flip( $published );

            // Backup files now in the repository, by post ID
            $existing = $this->scan( $dir );

            // Which posts to check
            if ( ! empty( $assoc['ids'] ) ) {
                $todo = array_values( array_filter( array_map( 'intval', explode( ',', $assoc['ids'] ) ), function ( $id ) use ( $published_set ) {
                    return isset( $published_set[ $id ] );
                } ) );
            } elseif ( ! empty( $assoc['all'] ) ) {
                $todo = $published;
            } else {
                $last = get_option( self::LAST_RUN_OPTION );
                if ( ! $last ) {
                    WP_CLI::error( 'No earlier run recorded; run once with --all.' );
                }
                $since = gmdate( 'Y-m-d H:i:s', strtotime( $last . ' UTC' ) - HOUR_IN_SECONDS );
                $todo  = array_map( 'intval', get_posts( array(
                    'post_type'        => array( 'post', 'page' ),
                    'post_status'      => 'publish',
                    'posts_per_page'   => -1,
                    'fields'           => 'ids',
                    'suppress_filters' => true,
                    'date_query'       => array( array( 'column' => 'post_modified_gmt', 'after' => $since, 'inclusive' => true ) ),
                ) ) );
                // New posts that have no file yet
                foreach ( $published as $id ) {
                    if ( ! isset( $existing[ $id ] ) ) {
                        $todo[] = $id;
                    }
                }
                $todo = array_values( array_unique( $todo ) );
            }

            // Each post is rendered as if it were the only one on the page, as the
            // web export does: plugins' page counters (e.g. the footnotes plugin's
            // container number) are put back as they were before the first post.
            $statics = $this->snapshot_statics();
            $content_diffs = array();
            $failed_ids = array();

            $count = array( 'written' => 0, 'new' => 0, 'moved' => 0, 'unchanged' => 0, 'removed' => 0, 'failed' => 0 );
            $field_changes = array();

            $progress = WP_CLI\Utils\make_progress_bar( 'Checking ' . count( $todo ) . ' posts and pages', count( $todo ) );
            foreach ( $todo as $i => $id ) {
                $this->restore_statics( $statics );
                $rel  = opensiddur_json_backup_relpath( $id );
                $data = null;
                $why  = 'no data or no file path';
                if ( $rel ) {
                    // A plugin that breaks while rendering one post (e.g. a shortcode
                    // that expects a web request) skips that post, not the whole run.
                    // Its file is left as it was.
                    ob_start();
                    try {
                        $data = opensiddur_post_export_data( $id );
                    } catch ( Throwable $e ) {
                        $data = null;
                        $why  = get_class( $e ) . ': ' . $e->getMessage() . ' (' . basename( $e->getFile() ) . ':' . $e->getLine() . ')';
                    }
                    ob_end_clean();
                }
                if ( ! $data ) {
                    $count['failed']++;
                    $failed_ids[] = $id;
                    WP_CLI::warning( "Post $id skipped, file left as it was: $why" );
                    $progress->tick();
                    continue;
                }

                $old_paths = isset( $existing[ $id ] ) ? $existing[ $id ] : array();
                $old_raw   = null;
                if ( in_array( $rel, $old_paths, true ) ) {
                    $old_raw = file_get_contents( $dir . '/' . $rel );
                } elseif ( $old_paths ) {
                    $old_raw = file_get_contents( $dir . '/' . $old_paths[0] );
                }
                $old = ( null !== $old_raw ) ? json_decode( $old_raw, true ) : null;

                // Keep the old last_updated when nothing else changed
                $compare = $data;
                if ( is_array( $old ) && isset( $old['last_updated'] ) ) {
                    $compare['last_updated'] = $old['last_updated'];
                }
                $new_raw = opensiddur_post_export_encode( $compare );
                $in_place = ( array( $rel ) === $old_paths );

                if ( $in_place && $new_raw === $old_raw ) {
                    $count['unchanged']++;
                } else {
                    if ( is_array( $old ) ) {
                        // Compare like with like: leave out the ID fields older files don't have yet
                        $report = $data;
                        if ( ! array_key_exists( 'author_id', $old ) ) {
                            unset( $report['author_id'], $report['category_terms'], $report['tag_terms'], $report['content_raw'] );
                            foreach ( $report['coauthors'] as $k => $c ) {
                                unset( $report['coauthors'][ $k ]['id'] );
                            }
                        }
                        foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $report ) ) ) as $f ) {
                            if ( 'last_updated' !== $f && ( ! array_key_exists( $f, $old ) || ! array_key_exists( $f, $report ) || $old[ $f ] !== $report[ $f ] ) ) {
                                $field_changes[ $f ] = ( isset( $field_changes[ $f ] ) ? $field_changes[ $f ] : 0 ) + 1;
                                if ( 'content' === $f ) {
                                    $content_diffs[] = $rel;
                                    if ( count( $content_diffs ) <= (int) ( isset( $assoc['show-diffs'] ) ? $assoc['show-diffs'] : 0 ) ) {
                                        $this->print_diff( $rel, (string) $old['content'], (string) $report['content'] );
                                    }
                                }
                            }
                        }
                    }
                    // Something real changed: write with the current last_updated
                    $new_raw = opensiddur_post_export_encode( $data );
                    if ( null === $old_raw ) {
                        $count['new']++;
                    } elseif ( ! $in_place ) {
                        $count['moved']++;
                    } else {
                        $count['written']++;
                    }
                    if ( $dry ) {
                        WP_CLI::debug( "Would write $rel" );
                    } else {
                        wp_mkdir_p( dirname( $dir . '/' . $rel ) );
                        if ( false === file_put_contents( $dir . '/' . $rel, $new_raw ) ) {
                            WP_CLI::error( "Could not write $rel" );
                        }
                        foreach ( $old_paths as $p ) {
                            if ( $p !== $rel ) {
                                $this->remove( $dir, $p );
                            }
                        }
                    }
                }

                $progress->tick();
                if ( $pause ) {
                    usleep( $pause );
                }
                if ( 0 === ( $i + 1 ) % 100 && function_exists( 'wp_cache_flush_runtime' ) ) {
                    wp_cache_flush_runtime();
                }
            }
            $progress->finish();

            // Files of posts that are no longer published. Skipped if the list of
            // published posts looks wrong, so a database hiccup can't empty the repo.
            $gone = array_diff_key( $existing, $published_set );
            if ( count( $published ) < 0.9 * count( $existing ) ) {
                WP_CLI::warning( count( $published ) . ' published vs ' . count( $existing ) . ' files: not removing anything.' );
            } else {
                foreach ( $gone as $id => $paths ) {
                    foreach ( $paths as $p ) {
                        $count['removed']++;
                        if ( $dry ) {
                            WP_CLI::log( "Would remove $p" );
                        } else {
                            $this->remove( $dir, $p );
                        }
                    }
                }
            }

            // Skipped posts are tried again on the next full (--all) run.
            if ( ! $dry && empty( $assoc['ids'] ) ) {
                update_option( self::LAST_RUN_OPTION, $started_gmt, false );
            }

            foreach ( $count as $k => $v ) {
                WP_CLI::log( str_pad( $k, 10 ) . $v );
            }
            if ( $field_changes ) {
                arsort( $field_changes );
                WP_CLI::log( 'Fields that changed (besides last_updated):' );
                foreach ( $field_changes as $f => $n ) {
                    WP_CLI::log( '  ' . str_pad( $f, 16 ) . $n );
                }
            }
            if ( $content_diffs ) {
                WP_CLI::log( 'Some posts whose content changed:' );
                foreach ( array_slice( $content_diffs, 0, 10 ) as $p ) {
                    WP_CLI::log( '  ' . $p );
                }
            }
            if ( $failed_ids ) {
                WP_CLI::warning( 'Skipped (file left as it was): ' . implode( ', ', $failed_ids ) );
            }
            // Stop the nightly script from committing if something is badly wrong
            if ( $todo && $count['failed'] > max( 10, 0.05 * count( $todo ) ) ) {
                WP_CLI::error( $count['failed'] . ' of ' . count( $todo ) . ' posts failed.' );
            }
            WP_CLI::success( $dry ? 'Dry run: nothing changed.' : 'Done.' );
        }

        /** Show the first place two versions of a post's content differ. */
        private function print_diff( $rel, $old, $new ) {
            $n = min( strlen( $old ), strlen( $new ) );
            $i = 0;
            while ( $i < $n && $old[ $i ] === $new[ $i ] ) {
                $i++;
            }
            $start = max( 0, $i - 150 );
            WP_CLI::log( "\n=== $rel (first difference at character $i; old " . strlen( $old ) . ', new ' . strlen( $new ) . ' characters)' );
            WP_CLI::log( '--- old: ' . mb_strcut( $old, $start, 450 ) );
            WP_CLI::log( '+++ new: ' . mb_strcut( $new, $start, 450 ) );
        }

        /** Current values of plugins' static properties (numbers, strings, arrays only). */
        private function snapshot_statics() {
            $saved = array();
            foreach ( get_declared_classes() as $class ) {
                $rc = new ReflectionClass( $class );
                if ( $rc->isInternal() ) {
                    continue;
                }
                foreach ( $rc->getProperties( ReflectionProperty::IS_STATIC ) as $prop ) {
                    if ( $prop->getDeclaringClass()->getName() !== $class ) {
                        continue;
                    }
                    $prop->setAccessible( true );
                    if ( ! $prop->isInitialized() ) {
                        continue;
                    }
                    $value = $prop->getValue();
                    if ( is_scalar( $value ) || is_array( $value ) || null === $value ) {
                        $saved[] = array( $prop, $value );
                    }
                }
            }
            return $saved;
        }

        private function restore_statics( $saved ) {
            foreach ( $saved as $item ) {
                try {
                    $item[0]->setValue( null, $item[1] );
                } catch ( Throwable $e ) {
                    // a read-only or typed property that can't take the old value: leave it
                }
            }
        }

        /** Map post ID => backup file paths (relative), from posts/ and pages/. */
        private function scan( $dir ) {
            $found = array();
            foreach ( array( 'posts', 'pages' ) as $top ) {
                $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir . '/' . $top, FilesystemIterator::SKIP_DOTS ) );
                foreach ( $it as $file ) {
                    if ( preg_match( '/_\((\d+)\)\.json$/', $file->getFilename(), $m ) ) {
                        $found[ (int) $m[1] ][] = substr( $file->getPathname(), strlen( $dir ) + 1 );
                    }
                }
            }
            return $found;
        }

        /** Delete a backup file and any folders it leaves empty. */
        private function remove( $dir, $rel ) {
            @unlink( $dir . '/' . $rel );
            $d = dirname( $dir . '/' . $rel );
            while ( strlen( $d ) > strlen( $dir . '/pages' ) && is_dir( $d ) && 2 === count( scandir( $d ) ) ) {
                @rmdir( $d );
                $d = dirname( $d );
            }
        }
    }

    WP_CLI::add_command( 'opensiddur', 'OpenSiddur_Export_JSON_Command' );
}
