<?php
/**
 * Fallback template, used where WordPress finds no more specific one (the
 * 404 page, for one). The pages themselves are built in:
 *
 *   singular.php  single posts, pages, attachments, the front page
 *   archive.php   category, tag and date lists
 *   author.php    contributor profiles
 *   search.php    search results
 *
 * Shared parts live in inc/template-parts.php.
 */

if ( is_singular() ) {
    require __DIR__ . '/singular.php';
} else {
    require __DIR__ . '/archive.php';
}
