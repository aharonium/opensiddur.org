<?php
/**
 * Loaded by WP-CLI before WordPress (wp --require=scripts/wp-admin-context.php)
 * so "wp opensiddur export-json" renders posts the way the export2json web
 * export does, from wp-admin/admin-post.php: some plugins add or leave out
 * parts of a post's content depending on whether they run in wp-admin.
 */
if ( ! defined( 'WP_ADMIN' ) ) {
    define( 'WP_ADMIN', true );
}
