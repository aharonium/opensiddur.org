<?php
/**
 * One-off fix: the 11 malformed source and translation dates found on
 * 4 December 2026, corrected to the -YYYY-MM-DD form.
 *
 * A value is changed only if it still holds the malformed value below, so a
 * date fixed by hand in the meantime is left alone. The *_year field that
 * goes with a source or translation date is updated to match.
 *
 * Run from the WordPress folder:
 *   wp eval-file ~/fix-malformed-dates.php            (lists what would change)
 *   wp eval-file ~/fix-malformed-dates.php apply      (makes the changes)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$apply = isset( $args[0] ) && 'apply' === $args[0];

// post ID, field, malformed value, corrected value
$fixes = array(
    array( 66767, 'date_trans_start', '2026',        '2026-00-00' ),
    array( 66913, 'date_src_end',     '2021-04-30A', '2021-04-30' ),
    array( 63302, 'date_src_end',     '1200-00',     '1200-00-00' ),
    array( 63340, 'date_src_end',     '1200-00',     '1200-00-00' ),
    array( 63358, 'date_src_end',     '1200-00',     '1200-00-00' ),
    array( 63364, 'date_src_end',     '1200-00',     '1200-00-00' ),
    array( 63402, 'date_src_end',     '1200-00',     '1200-00-00' ),
    array( 63413, 'date_src_end',     '1200-00',     '1200-00-00' ),
    array( 63418, 'date_src_end',     '1200-00',     '1200-00-00' ),
    array( 65711, 'date_src_start',   '0900-00-000', '0900-00-00' ),
    array( 25245, 'date_src_end',     '-400-00-00',  '-0400-00-00' ),
);

$changed = 0;
foreach ( $fixes as list( $post_id, $field, $old, $new ) ) {
    $now = get_post_meta( $post_id, $field, true );
    if ( $now !== $old ) {
        WP_CLI::log( sprintf( '%6d  %-16s skipped: now holds "%s"', $post_id, $field, $now ) );
        continue;
    }
    WP_CLI::log( sprintf( '%6d  %-16s %s → %s', $post_id, $field, $old, $new ) );
    $changed++;
    if ( $apply ) {
        update_post_meta( $post_id, $field, $new, $old );
        update_post_meta( $post_id, $field . '_year', (int) $new ); // "-0400-00-00" → -400
        clean_post_cache( $post_id );
    }
}

if ( $apply ) {
    WP_CLI::success( "Changed $changed dates." );
} else {
    WP_CLI::log( '' );
    WP_CLI::success( "$changed dates would change. Run again with 'apply' to change them." );
}
