<?php
/**
 * Open Siddur Site Functions: rebuilding the JSON data files in the background
 *
 * The "Regenerate JSON" buttons used to do the work while the page loaded, which
 * takes longer than Cloudflare waits (error 524). Now a button only adds a job
 * to WP-Cron, which the server's own cron job runs outside the browser
 * (scripts/run-wp-cron.sh). The page shows how the job is getting on.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

const OPENSIDDUR_JSON_HOOK   = 'opensiddur_regenerate_json';
const OPENSIDDUR_JSON_STATUS = 'opensiddur_regenerate_json_status_'; // + the file's key

/** The files: the function that builds each one, and its page's texts. */
function opensiddur_json_files() {
    return array(
        'categories'   => array(
            'file'  => 'categories.json',
            'build' => 'generate_categories_json',
            'title' => 'Export Categories JSON',
            'about' => 'All categories, with their order, posts and related categories.',
        ),
        'contributors' => array(
            'file'  => 'contributors_by_id.json',
            'build' => 'export_contributors_by_id_json',
            'title' => 'Contributors by ID JSON',
            'about' => 'This JSON file is keyed by author ID for improved plugin performance and key-based access.',
        ),
        'posts'        => array(
            'file'  => 'posts.json',
            'build' => 'generate_posts_json',
            'title' => 'Export Posts JSON',
            'about' => 'All published posts, with their dates, contributors, categories, tags, languages and license.',
        ),
        'tags'         => array(
            'file'  => 'tags.json',
            'build' => 'generate_tags_json',
            'title' => 'Export Tags JSON',
            'about' => 'All tags, with their posts.',
        ),
    );
}

function opensiddur_json_status( $key ) {
    $status = get_option( OPENSIDDUR_JSON_STATUS . $key );
    return is_array( $status ) ? $status : array();
}

/** The job itself. */
function opensiddur_run_json_job( $key ) {
    $files = opensiddur_json_files();
    if ( ! isset( $files[ $key ] ) ) {
        return;
    }

    $started = time();
    $status  = array( 'state' => 'running', 'started' => $started );
    update_option( OPENSIDDUR_JSON_STATUS . $key, $status, false );

    // If PHP gives up partway (out of memory, say), record that
    $finished = false;
    register_shutdown_function( function () use ( $key, $started, &$finished ) {
        if ( ! $finished ) {
            $error = error_get_last();
            update_option( OPENSIDDUR_JSON_STATUS . $key, array(
                'state'   => 'failed',
                'started' => $started,
                'ended'   => time(),
                'reason'  => $error ? $error['message'] : 'It stopped before it was finished.',
            ), false );
        }
    } );

    try {
        $result = call_user_func( $files[ $key ]['build'] );
        $reason = is_string( $result ) ? $result : ''; // generate_tags_json() returns a message if it can't write
    } catch ( Throwable $e ) {
        $reason = $e->getMessage();
    }
    $finished = true;

    update_option( OPENSIDDUR_JSON_STATUS . $key, array(
        'state'   => '' === $reason ? 'done' : 'failed',
        'started' => $started,
        'ended'   => time(),
        'reason'  => $reason,
    ), false );
}
add_action( OPENSIDDUR_JSON_HOOK, 'opensiddur_run_json_job' );

/** A moment in the site's own time zone, e.g. "27 December, 8:15 am AKST". */
function opensiddur_json_time( $timestamp ) {
    return wp_date( 'j F, g:i a T', $timestamp );
}

/** One line on where the job stands. */
function opensiddur_json_status_text( $key ) {
    $status = opensiddur_json_status( $key );
    $state  = isset( $status['state'] ) ? $status['state'] : '';

    // A job that was killed outright can't say so
    if ( 'running' === $state && time() - $status['started'] < HOUR_IN_SECONDS ) {
        return sprintf( 'Being rebuilt now; started %s ago.', human_time_diff( $status['started'] ) );
    }
    if ( wp_next_scheduled( OPENSIDDUR_JSON_HOOK, array( $key ) ) ) {
        return 'Waiting to start. The server starts it the next time its cron job runs; you can leave this page.';
    }
    if ( 'running' === $state ) {
        return sprintf( 'The rebuild that started %s ended without a result; something stopped it.', opensiddur_json_time( $status['started'] ) );
    }
    if ( 'done' === $state ) {
        return sprintf(
            'Last rebuilt with this button %s; it took %s.',
            opensiddur_json_time( $status['ended'] ),
            human_time_diff( $status['started'], max( $status['ended'], $status['started'] + 1 ) )
        );
    }
    if ( 'failed' === $state ) {
        return sprintf( 'The last rebuild, %s, failed: %s', opensiddur_json_time( $status['ended'] ), $status['reason'] );
    }
    return '';
}

/** The admin page for one file. */
function opensiddur_json_page( $key ) {
    $files = opensiddur_json_files();
    $item  = $files[ $key ];

    $upload_dir = wp_upload_dir();
    $path       = trailingslashit( $upload_dir['basedir'] ) . $item['file'];
    $url        = trailingslashit( $upload_dir['baseurl'] ) . $item['file'];

    echo '<div class="wrap">';
    echo '<h1>' . esc_html( $item['title'] ) . '</h1>';

    if ( isset( $_POST['opensiddur_regenerate_json'] ) && current_user_can( 'manage_options' ) ) {
        check_admin_referer( 'opensiddur_regenerate_json_' . $key );
        $status  = opensiddur_json_status( $key );
        $running = isset( $status['state'] ) && 'running' === $status['state'] && time() - $status['started'] < HOUR_IN_SECONDS;
        if ( ! $running && ! wp_next_scheduled( OPENSIDDUR_JSON_HOOK, array( $key ) ) ) {
            $added = wp_schedule_single_event( time(), OPENSIDDUR_JSON_HOOK, array( $key ), true );
            if ( is_wp_error( $added ) ) {
                echo '<div class="notice notice-error"><p>The job could not be added: ' . esc_html( $added->get_error_message() ) . '</p></div>';
            }
        }
    }

    echo '<p>' . esc_html( $item['about'] ) . ' It is rebuilt every night.</p>';

    $text = opensiddur_json_status_text( $key );
    if ( '' !== $text ) {
        echo '<p role="status"><strong>' . esc_html( $text ) . '</strong></p>';
    }
    if ( file_exists( $path ) ) {
        clearstatcache( true, $path );
        echo '<p>' . esc_html( $item['file'] ) . ': ' . esc_html( size_format( filesize( $path ), 1 ) ) . ', last changed ' . esc_html( opensiddur_json_time( filemtime( $path ) ) ) . '.</p>';
    }

    echo '<form method="post" style="margin-bottom: 10px;">';
    wp_nonce_field( 'opensiddur_regenerate_json_' . $key );
    echo '<button type="submit" name="opensiddur_regenerate_json" value="1" class="button button-secondary">Regenerate JSON</button> ';
    echo '<a href="' . esc_url( remove_query_arg( '_wpnonce' ) ) . '" class="button button-secondary">Check progress</a>';
    echo '</form>';

    if ( file_exists( $path ) ) {
        echo '<a href="' . esc_url( $url ) . '" class="button button-primary" download>Download JSON</a>';
    } else {
        echo '<p><em>JSON file not found. Please regenerate it first.</em></p>';
    }
    echo '</div>';
}
