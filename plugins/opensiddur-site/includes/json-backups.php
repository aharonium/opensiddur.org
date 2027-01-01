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
function opensiddur_json_backup_relpath( $post, $permalink = null ) {
    $post = get_post( $post );
    if ( ! $post || ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) {
        return '';
    }
    // The command passes the permalink from the post's export: under WP-CLI,
    // get_permalink() can pick a different category (e.g. Yoast's primary
    // category applies only in web requests).
    if ( null === $permalink ) {
        $permalink = get_permalink( $post );
    }
    $path  = (string) wp_parse_url( $permalink, PHP_URL_PATH );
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

/**
 * The post footer's download lines (the %json-backup-link% placeholder): the
 * "Original scan:" and "Digital edition:" lines where a post has them (see
 * editions.php), then the "Data:" line, once the post's file is on GitHub.
 * Whole lines, styled like the footer's other lines.
 */
function opensiddur_json_backup_link_html( $post = null ) {
    $editions = opensiddur_original_source_footer_html( $post ) . opensiddur_index_footer_html( $post ) . opensiddur_editions_footer_html( $post );
    $url = opensiddur_json_backup_url( $post, 'blob' );
    if ( '' === $url ) {
        return $editions;
    }
    return $editions . '<div style="padding: 0px 10px 10px 10px;">'
        . '<span><strong>Data:</strong>&nbsp;&nbsp;&nbsp;</span>'
        . '<span><a class="json-backup-link" href="' . esc_url( $url ) . '" rel="alternate" type="application/json" title="Opens the file in the Open Siddur Project&#8217;s GitHub repository">Download a JSON file of the contents of this page and its metadata</a></span>'
        . '</div>';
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
        // Posts a run stopped before checking (--max-minutes); the next run starts with them
        const PENDING_OPTION  = 'opensiddur_export_json_pending';

        /**
         * Write the per-post JSON backup files into the repository copy.
         *
         * A file is rewritten only when something besides last_updated has
         * changed, so a bulk change of modified dates doesn't touch every file.
         * Files of posts that are no longer published, or that moved to another
         * category folder, are removed every run.
         *
         * Guard against a damaged database (e.g. after a restore that turned
         * 4-byte characters into "?"): if a post's title, excerpt or raw content
         * would lose characters outside the Basic Multilingual Plane (cuneiform,
         * Ugaritic, Old South Arabian, emoji...) or in the Private Use Area
         * (Tengwar, pIqaD...), or most of its Hebrew, or gains garbled sequences
         * like "×©" (UTF-8 read as Latin-1), its file is left as it was and the
         * post is listed under "held". The nightly script still commits the
         * other files.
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
         * [--allow-char-loss]
         * : Write files even where characters outside the Basic Multilingual
         * Plane or in the Private Use Area would disappear (see below). Use it
         * with --ids after checking that the change in those posts is wanted.
         *
         * [--show-diffs=<n>]
         * : Print where the content of the first <n> changed posts starts to differ.
         *
         * [--pause=<ms>]
         * : Milliseconds to wait after each request, to go easy on the server.
         * ---
         * default: 1000
         * ---
         *
         * [--max-minutes=<n>]
         * : Stop after about this many minutes (0: no limit). The posts not yet
         * checked are saved, and the next run checks them first. The nightly
         * script uses this so that a long run (a weekly full pass, or many posts
         * changed at once) is spread over several nights instead of being
         * stopped by the host.
         * ---
         * default: 0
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
            $max_seconds = max( 0, (int) ( isset( $assoc['max-minutes'] ) ? $assoc['max-minutes'] : 0 ) ) * 60;
            $started_gmt = gmdate( 'Y-m-d H:i:s' );
            $started_at  = microtime( true );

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

            // Posts an earlier run stopped before checking go first
            $pending = array();
            if ( empty( $assoc['ids'] ) ) {
                $pending = array_values( array_filter( array_map( 'intval', (array) get_option( self::PENDING_OPTION, array() ) ), function ( $id ) use ( $published_set ) {
                    return isset( $published_set[ $id ] );
                } ) );
                if ( $pending ) {
                    WP_CLI::log( count( $pending ) . ' posts left over from an earlier run are checked first.' );
                    $todo = array_values( array_unique( array_merge( $pending, $todo ) ) );
                }
            }
            $left_over = array();

            // Each post's data comes from the site's own export address
            // (admin-post.php?action=export2json), exactly as scripts/export_json.py
            // always fetched it: rendered in a normal web request, so every plugin
            // behaves as it does on the site. WP-CLI only compares and writes files.
            $content_diffs = array();
            $failed_ids = array();
            $moved_list = array();
            $failures_in_a_row = 0;

            $count = array( 'written' => 0, 'new' => 0, 'moved' => 0, 'unchanged' => 0, 'removed' => 0, 'held' => 0, 'failed' => 0 );
            $held_ids = array();
            $field_changes = array();

            $progress = WP_CLI\Utils\make_progress_bar( 'Checking ' . count( $todo ) . ' posts and pages', count( $todo ) );
            foreach ( $todo as $i => $id ) {
                if ( $max_seconds && ( microtime( true ) - $started_at ) > $max_seconds ) {
                    $left_over = array_slice( $todo, $i );
                    break;
                }
                list( $data, $why ) = $this->fetch_export( $id );
                $rel = $data ? opensiddur_json_backup_relpath( $id, (string) $data['permalink'] ) : '';
                if ( $data && '' === $rel ) {
                    $data = null;
                    $why  = 'no file path from its permalink';
                }
                if ( $pause ) {
                    usleep( $pause );
                }
                if ( ! $data ) {
                    $count['failed']++;
                    $failed_ids[] = $id;
                    WP_CLI::warning( "Post $id skipped, file left as it was: $why" );
                    $progress->tick();
                    if ( ++$failures_in_a_row >= 10 ) {
                        WP_CLI::error( '10 posts in a row failed; stopping. Last reason: ' . $why );
                    }
                    continue;
                }
                $failures_in_a_row = 0;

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

                $loss = ( is_array( $old ) && empty( $assoc['allow-char-loss'] ) ) ? $this->char_loss( $old, $data ) : '';

                if ( $in_place && $new_raw === $old_raw ) {
                    $count['unchanged']++;
                } elseif ( '' !== $loss ) {
                    $count['held']++;
                    $held_ids[] = $id;
                    WP_CLI::warning( "Post $id held, file left as it was: $loss" );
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
                        if ( count( $moved_list ) < 10 ) {
                            $moved_list[] = implode( ', ', $old_paths ) . "\n    -> $rel";
                        }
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

            // Skipped posts are tried again on the next full (--all) run. Posts
            // not reached before --max-minutes are saved for the next run.
            if ( ! $dry && empty( $assoc['ids'] ) ) {
                update_option( self::LAST_RUN_OPTION, $started_gmt, false );
                if ( $left_over ) {
                    update_option( self::PENDING_OPTION, $left_over, false );
                } else {
                    delete_option( self::PENDING_OPTION );
                }
            }
            $checked = count( $todo ) - count( $left_over );
            if ( $left_over ) {
                WP_CLI::log( sprintf( 'Stopped after %d minutes: %d of %d checked; %d left for the next run.', round( ( microtime( true ) - $started_at ) / 60 ), $checked, count( $todo ), count( $left_over ) ) );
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
            if ( $moved_list ) {
                WP_CLI::log( 'Some files that moved:' );
                foreach ( $moved_list as $m ) {
                    WP_CLI::log( '  ' . $m );
                }
            }
            if ( $content_diffs ) {
                WP_CLI::log( 'Some posts whose content changed:' );
                foreach ( array_slice( $content_diffs, 0, 10 ) as $p ) {
                    WP_CLI::log( '  ' . $p );
                }
            }
            if ( $held_ids ) {
                WP_CLI::warning( 'Held because characters would be lost (files left as they were): ' . implode( ', ', $held_ids ) . '. If the change is wanted, run again with --ids=<those IDs> --allow-char-loss.' );
            }
            if ( $failed_ids ) {
                WP_CLI::warning( 'Skipped (file left as it was): ' . implode( ', ', $failed_ids ) );
            }
            // Stop the nightly script from committing if something is badly wrong
            if ( $checked && $count['failed'] > max( 10, 0.05 * $checked ) ) {
                WP_CLI::error( $count['failed'] . ' of ' . $checked . ' posts failed.' );
            }
            WP_CLI::success( $dry ? 'Dry run: nothing changed.' : 'Done.' );
        }

        /**
         * '' if nothing is lost, else a description: which fields of the new
         * export have fewer characters outside the Basic Multilingual Plane, or
         * in the Private Use Area, than the file on GitHub.
         */
        private function char_loss( $old, $new ) {
            $lost = array();
            foreach ( array( 'title', 'excerpt', 'content_raw' ) as $f ) {
                if ( ! isset( $old[ $f ], $new[ $f ] ) || ! is_string( $old[ $f ] ) || ! is_string( $new[ $f ] ) ) {
                    continue;
                }
                // Count "&#x1F4D6;" as the character it stands for, so turning a
                // title's 📖 into its entity isn't mistaken for a loss
                $before = html_entity_decode( $old[ $f ], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $after  = html_entity_decode( $new[ $f ], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
                $kinds = array(
                    'outside the BMP' => '/[\x{10000}-\x{10FFFF}]/u',
                    'Private Use Area' => '/[\x{E000}-\x{F8FF}]/u',
                );
                foreach ( $kinds as $kind => $re ) {
                    $a = (int) preg_match_all( $re, $before );
                    $b = (int) preg_match_all( $re, $after );
                    if ( $b < $a ) {
                        $lost[] = "$f: " . ( $a - $b ) . " of $a characters $kind";
                    }
                }
                // Hebrew lost in bulk (more than 20 letters and 10%), as when a
                // character-set mix-up turns it into "×©×œ×•×" or "????"
                $a = (int) preg_match_all( '/[\x{0590}-\x{05FF}\x{FB1D}-\x{FB4F}]/u', $before );
                $b = (int) preg_match_all( '/[\x{0590}-\x{05FF}\x{FB1D}-\x{FB4F}]/u', $after );
                if ( $a - $b > 20 && $b < 0.9 * $a ) {
                    $lost[] = "$f: " . ( $a - $b ) . " of $a Hebrew characters";
                }
                // New mojibake: UTF-8 read as Latin-1 ("Ã©", "â€™", "×©")
                $re = '/[\x{00C2}\x{00C3}\x{00D7}\x{00E2}][\x{0080}-\x{00BF}\x{0152}-\x{0178}\x{2013}-\x{203A}]/u';
                $a = (int) preg_match_all( $re, $before );
                $b = (int) preg_match_all( $re, $after );
                if ( $b - $a > 5 ) {
                    $lost[] = "$f: " . ( $b - $a ) . ' new garbled sequences like "Ã©" or "×©"';
                }
            }
            return implode( '; ', $lost );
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

        /**
         * Write the site's settings backups into the repository copy.
         *
         * theme/theme.txt is Atahualpa's settings, as its "Export" button gives
         * them (the bfa_ata4 option, JSON-encoded). theme/widgets.wie is the
         * widgets, as Widget Importer & Exporter's "Export Widgets" gives them
         * (made with that plugin's own code). A file is rewritten only when it
         * changed.
         *
         * ## OPTIONS
         *
         * --dir=<dir>
         * : The repository copy.
         *
         * [--dry-run]
         * : Change nothing; report which files would change.
         *
         * ## EXAMPLES
         *
         *     wp opensiddur export-settings --dir=$HOME/opensiddur.org-repo --dry-run
         *
         * @subcommand export-settings
         */
        public function export_settings( $args, $assoc ) {
            $dir = rtrim( (string) $assoc['dir'], '/' );
            if ( ! is_dir( $dir . '/theme' ) ) {
                WP_CLI::error( "$dir doesn't look like the repository copy (no theme/ folder)." );
            }
            $dry = ! empty( $assoc['dry-run'] );

            // Atahualpa's settings (theme/atahualpa/download.php does the same)
            $theme = get_option( 'bfa_ata4' );
            if ( is_array( $theme ) && $theme ) {
                $this->write_if_changed( $dir, 'theme/theme.txt', json_encode( $theme ), $dry );
            } else {
                WP_CLI::warning( 'theme/theme.txt: no Atahualpa settings (bfa_ata4) found; file left as it was.' );
            }

            // Widgets, with Widget Importer & Exporter's own export code
            $wie = WP_PLUGIN_DIR . '/widget-importer-exporter/includes';
            if ( ! function_exists( 'wie_generate_export_data' ) && file_exists( $wie . '/export.php' ) && file_exists( $wie . '/widgets.php' ) ) {
                require_once $wie . '/widgets.php';
                require_once $wie . '/export.php';
            }
            if ( function_exists( 'wie_generate_export_data' ) ) {
                $widgets = wie_generate_export_data();
                if ( is_string( $widgets ) && strlen( $widgets ) > 2 ) {
                    $this->write_if_changed( $dir, 'theme/widgets.wie', $widgets, $dry );
                } else {
                    WP_CLI::warning( 'theme/widgets.wie: the export came out empty; file left as it was.' );
                }
            } else {
                WP_CLI::warning( 'theme/widgets.wie: Widget Importer & Exporter not found; file left as it was.' );
            }
        }

        private function write_if_changed( $dir, $rel, $contents, $dry ) {
            $path = $dir . '/' . $rel;
            if ( file_exists( $path ) && file_get_contents( $path ) === $contents ) {
                WP_CLI::log( "$rel: unchanged" );
                return;
            }
            if ( $dry ) {
                WP_CLI::log( "$rel: would be updated" );
                return;
            }
            if ( false === file_put_contents( $path, $contents ) ) {
                WP_CLI::error( "Could not write $rel" );
            }
            WP_CLI::log( "$rel: updated" );
        }

        /**
         * Some plugins put a new random number in a page each time it is shown
         * (Akismet in every form, a 'styles-copier' script in others). Fixed
         * values keep those pages from looking changed in every backup.
         */
        private function steady_content( $content ) {
            $steady = preg_replace(
                array( '/(name="_wpcf7_ak_js" value=")\d+/', '/\bstyles-copier-[0-9a-f]+/' ),
                array( '${1}0', 'styles-copier-0' ),
                $content
            );
            return null === $steady ? $content : $steady;
        }

        /** What came back instead of JSON: its size, and how it starts and ends. */
        private function describe_body( $body ) {
            if ( '' === trim( $body ) ) {
                return 'the answer was empty (PHP probably ran out of memory or time; see the debug log)';
            }
            $brief = function ( $text ) {
                return trim( preg_replace( '/\s+/', ' ', wp_check_invalid_utf8( $text, true ) ) );
            };
            return sprintf( '%s bytes, starting "%s" and ending "%s"', number_format( strlen( $body ) ), $brief( substr( $body, 0, 150 ) ), $brief( substr( $body, -150 ) ) );
        }

        /**
         * One post's export from admin-post.php?action=export2json, decoded.
         * Returns array( data or null, reason ). Stops the run if access is refused.
         */
        private function fetch_export( $id ) {
            $headers = array();
            if ( defined( 'OPENSIDDUR_EXPORT_KEY' ) ) {
                $headers['X-OpenSiddur-Export-Key'] = OPENSIDDUR_EXPORT_KEY;
            } else {
                WP_CLI::error( 'OPENSIDDUR_EXPORT_KEY is not defined in wp-config.php.' );
            }
            // The values that let the request past Cloudflare (as in export_json.secrets)
            if ( defined( 'OPENSIDDUR_BACKUP_SECRET' ) ) {
                $headers['X-OpenSiddur-Backup'] = OPENSIDDUR_BACKUP_SECRET;
            }
            $args = array(
                'timeout'     => 60,
                'redirection' => 0,
                'headers'     => $headers,
                'user-agent'  => defined( 'OPENSIDDUR_BACKUP_CLIENT' ) ? OPENSIDDUR_BACKUP_CLIENT : 'opensiddur-export-json',
            );
            $url = add_query_arg( array( 'action' => 'export2json', 'post_id' => $id, 'extension' => '.json' ), admin_url( 'admin-post.php' ) );

            $why = '';
            for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
                $response = wp_remote_get( $url, $args );
                if ( is_wp_error( $response ) ) {
                    $why = $response->get_error_message();
                } else {
                    $code = (int) wp_remote_retrieve_response_code( $response );
                    if ( 401 === $code || 403 === $code ) {
                        WP_CLI::error( "Access refused (HTTP $code). A Cloudflare block page means OPENSIDDUR_BACKUP_CLIENT or OPENSIDDUR_BACKUP_SECRET in wp-config.php is wrong; a WordPress 'Forbidden' page means OPENSIDDUR_EXPORT_KEY is." );
                    }
                    if ( 404 === $code ) {
                        return array( null, 'not found or not published (HTTP 404)' );
                    }
                    $body = wp_remote_retrieve_body( $response );
                    $data = json_decode( $body, true );
                    if ( 200 === $code && is_array( $data ) && isset( $data['post_id'], $data['content'] ) ) {
                        $data['content'] = $this->steady_content( (string) $data['content'] );
                        return array( $data, '' );
                    }
                    $why = "HTTP $code, " . ( is_array( $data ) ? 'unexpected JSON' : 'not JSON; ' . $this->describe_body( $body ) );
                }
                sleep( 5 * $attempt );
            }
            return array( null, $why );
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
