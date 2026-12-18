<?php
/**
 * wp opensiddur weekly-digest
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Writes the weekly digest feed.
 *
 * ## OPTIONS
 *
 * [--file=<path>]
 * : Where to write the feed, e.g. the repository's feeds/weekly-digest.xml.
 *
 * [--end=<date>]
 * : End the week at this date (at the cutoff time) or date and time, in the
 * digest's time zone, instead of at the latest cutoff. E.g. 2026-12-18.
 *
 * [--stdout]
 * : Print the feed instead of writing it.
 *
 * ## EXAMPLES
 *
 *     wp opensiddur weekly-digest --file=/home/varadyne/opensiddur.org-repo/feeds/weekly-digest.xml
 *     wp opensiddur weekly-digest --end=2026-12-11 --stdout
 *
 * @when after_wp_load
 */
function crd_cli_weekly_digest( $args, $assoc ) {
    $end = $assoc['end'] ?? null;
    if ( ! empty( $assoc['stdout'] ) ) {
        WP_CLI::line( rtrim( crd_build_feed( $end )['xml'] ) );
        return;
    }
    if ( empty( $assoc['file'] ) ) {
        WP_CLI::error( 'Give --file=<path> or --stdout.' );
    }
    $build = crd_write_feed( $assoc['file'], $end );
    if ( is_wp_error( $build ) ) {
        WP_CLI::error( $build->get_error_message() );
    }
    $w = $build['window'];
    WP_CLI::success( sprintf(
        'Weekly digest: %d resource%s published %s to %s, written to %s.',
        $build['count'],
        1 === $build['count'] ? '' : 's',
        $w['start']->format( 'Y-m-d H:i' ),
        $w['end']->format( 'Y-m-d H:i T' ),
        $assoc['file']
    ) );
}

WP_CLI::add_command( 'opensiddur weekly-digest', 'crd_cli_weekly_digest' );
