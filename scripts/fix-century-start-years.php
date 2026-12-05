<?php
/**
 * One-off fix: source date ranges that start on a round hundred.
 *
 * Many date_src_start values were filled in years ago from century tags, so a
 * range meant as "the 13th century" starts at 1200, which belongs to the 12th
 * century. This moves such starts one year on (1200-00-00 → 1201-00-00) and
 * updates date_src_start_year to match.
 *
 * Only changes a post when:
 *   - date_src_start is a year alone (YYYY-00-00), CE, and a round hundred, and
 *   - date_src_end is a later year, so the date is a range.
 * An exact year (1900-00-00 to 1900-00-00) and a full date (1900-05-03) are left alone.
 *
 * Run from the WordPress folder:
 *   wp eval-file ~/fix-century-start-years.php            (lists what would change)
 *   wp eval-file ~/fix-century-start-years.php apply      (makes the changes)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb;

$apply = isset( $args[0] ) && 'apply' === $args[0];

$rows = $wpdb->get_results(
    "SELECT s.post_id, s.meta_value AS start, e.meta_value AS end, p.post_title, p.post_status
       FROM {$wpdb->postmeta} s
       JOIN {$wpdb->posts} p ON p.ID = s.post_id
  LEFT JOIN {$wpdb->postmeta} e ON e.post_id = s.post_id AND e.meta_key = 'date_src_end'
      WHERE s.meta_key = 'date_src_start'
        AND s.meta_value REGEXP '^[0-9]{2}00-00-00$'
        AND p.post_type = 'post'
        AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')"
);

$count = 0;
foreach ( $rows as $row ) {
    $start_year = (int) substr( $row->start, 0, 4 );
    if ( $start_year <= 0 || ! preg_match( '/^(-?\d{1,4})/', (string) $row->end, $m ) ) {
        continue;
    }
    $end_year = (int) $m[1];
    if ( $end_year <= $start_year ) {
        continue; // an exact year, not a range
    }

    $new_year  = $start_year + 1;
    $new_start = sprintf( '%04d-00-00', $new_year );
    $count++;

    WP_CLI::log( sprintf( '%6d  %s → %s  (to %s)  %s', $row->post_id, $row->start, $new_start, $row->end, wp_strip_all_tags( $row->post_title ) ) );

    if ( $apply ) {
        update_post_meta( $row->post_id, 'date_src_start', $new_start, $row->start );
        update_post_meta( $row->post_id, 'date_src_start_year', $new_year );
        clean_post_cache( $row->post_id );
    }
}

if ( $apply ) {
    WP_CLI::success( "Changed $count posts." );
} else {
    WP_CLI::log( '' );
    WP_CLI::success( "$count posts would change. Run again with 'apply' to change them." );
}
