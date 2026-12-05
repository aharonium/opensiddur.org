<?php
/**
 * One-off, second batch: apply the author lifespans accepted on the
 * source-date review sheet late on 4 December 2026.
 *
 * 1. Fills birth_date and death_date for 40 more authors (only where the
 *    field is empty).
 * 2. Narrows the source dates of 26 posts, by the same rules as
 *    apply-lifespans.php. For six authors whose bios give only a period
 *    ("fl. 13th c.", "died early 1950s"), the period bounds their works'
 *    dates; those periods are not written to their profiles.
 *
 * Run from the WordPress folder:
 *   wp eval-file ~/apply-lifespans-2.php            (lists what would change)
 *   wp eval-file ~/apply-lifespans-2.php apply      (makes the changes)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$apply = isset( $args[0] ) && 'apply' === $args[0];

// user ID, birth_date, death_date ('' = leave alone)
$profiles = array(
    array(  2410, '1757-00-00'  , '1832-00-00'   ), // Wolf Heidenheim
    array(   914, '1021-00-00'  , '1058-00-00'   ), // Shlomo ibn Gabirol
    array(   961, '1877-00-00'  , '1925-00-00'   ), // Nina Davis Salaman (translation)
    array(  1020, '1819-03-29'  , '1900-03-26'   ), // Isaac Mayer Wise
    array(   200, '1801-01-02'  , '1863-05-19'   ), // Jonas Ennery
    array(   214, '1807-03-11'  , '1890-04-03'   ), // Arnaud Aron
    array(  1115, '0882-00-00'  , '0942-00-00'   ), // Saadiah ben Yosef Gaon
    array(  1828, '1890-00-00'  , '1991-00-00'   ), // Angie Irma Cohon
    array(  1854, '1788-03-28'  , '1848-05-27'   ), // Maimon Fraenkel
    array(  1855, '1799-08-28'  , '1847-03-02'   ), // Immanuel Wohlwill
    array(    88, '1745-09-04'  , '1812-12-15'   ), // Schneur Zalman of Lyadi
    array(   273, '1977-00-00'  , '2016-00-00'   ), // Dafna Meir
    array(   328, '1873-00-00'  , ''             ), // the Congressional Record of the United States of America
    array(   332, '1881-03-15'  , '1972-00-00'   ), // Hyman E. Goldin
    array(   335, '1829-06-05'  , '1903-10-13'   ), // Marcus Jastrow
    array(   336, '1829-11-15'  , '1902-07-31'   ), // Benjamin Szold
    array(   471, '1894-00-00'  , '1947-00-00'   ), // Aharon Roth
    array(   482, '1772-04-04'  , '1810-10-16'   ), // Rebbe Naḥman
    array(   510, '1886-04-19'  , '1976-01-26'   ), // Isser Yehuda Unterman
    array(   517, '1888-05-23'  , '1989-09-22'   ), // Irving Berlin
    array(   518, '1711-00-00'  , '1771-00-00'   ), // Derbaremdiger Peretz
    array(   532, '1871-00-00'  , '1942-00-00'   ), // Hillel Zeitlin
    array(   546, '1917-00-00'  , '2004-00-00'   ), // Morrison David Bial
    array(   732, '1811-06-14'  , '1896-07-01'   ), // Harriet Beecher Stowe
    array(   734, '1827-05-28'  , '1903-04-15'   ), // Gustav Gottheil
    array(   773, '1825-02-09'  , '1893-04-18'   ), // Abraham Pereira Mendes
    array(   829, '-0622-00-00' , '-0570-00-00'  ), // Yeḥezqel ben Būzi haKohen
    array(   936, '1856-12-27'  , '1909-10-08'   ), // Naphtali Herz Imber
    array(  1395, '1100-00-00'  , '1171-06-09'   ), // Yaaqov ben Meir
    array(  1438, '1827-00-00'  , '1910-07-21'   ), // Mosheh ha-Levi
    array(  1468, '1890-00-00'  , '1967-10-27'   ), // Asher Mizrahi
    array(  1835, '1919-00-00'  , ''             ), // Women of Miẓpah
    array(  1844, '1823-04-13'  , '1897-11-11'   ), // Sabato Morais
    array(  1847, '1903-11-11'  , '1991-07-24'   ), // Isaac Bashevis Singer
    array(  1887, '1797-00-00'  , '1883-00-00'   ), // Salomon Plessner
    array(  2255, '1866-00-00'  , '1938-00-00'   ), // Jacob Gerstein
    array(  2389, '1779-00-00'  , '1850-00-00'   ), // Isaac Offenbach
    array(  2405, '1928-00-00'  , '2012-00-00'   ), // Moshe Lazar (transcription)
    array(  2465, '1892-00-00'  , '1974-00-00'   ), // Yosef Messas
    array(   918, '1939-00-00'  , '2017-00-00'   ), // Shlomoh Zrihen
);

// post ID, field, bound
$posts = array(
    array(  30699, 'date_src_start' , '1959-00-00'   ), // 1940-00-00 → 1959-00-00: Shlomoh Zrihen (1939–2017)
    array(  37907, 'date_src_start' , '1910-00-00'   ), // 1901-00-00 → 1910-00-00: Asher Mizrahi (1890–1967)
    array(  37641, 'date_src_start' , '1847-00-00'   ), // 1840-00-00 → 1847-00-00: Mosheh ha-Levi (1827–1910)
    array(   1260, 'date_src_start' , '1765-00-00'   ), // 1760-00-00 → 1765-00-00: Schneur Zalman of Lyadi (1745–1812)
    array(  46558, 'date_src_start' , '1756-00-00'   ), // 1740-00-00 → 1756-00-00: Morrison David Bial (1917–2004); Aharon ben Yaakov Perlov of Karlin (1736–1772)
    array(  15421, 'date_src_end'   , '1750-00-00'   ), // 1800-00-00 → 1750-00-00: Sarah bat Tovim (fl. late 17th/early 18th c.)
    array(  33504, 'date_src_end'   , '1750-00-00'   ), // 1800-00-00 → 1750-00-00: Sarah bat Tovim (fl. late 17th/early 18th c.)
    array(  33466, 'date_src_end'   , '1750-00-00'   ), // 1800-00-00 → 1750-00-00: Sarah bat Tovim (fl. late 17th/early 18th c.)
    array(  64464, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  64464, 'date_src_end'   , '1058-00-00'   ), // 1060-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  68074, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Isaac Seligman Baer (1825–1897); Shlomo ibn Gabirol (1021–1058)
    array(  51825, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  51825, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  52360, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  52360, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  52432, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  52432, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  52268, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Moses Gaster (1856–1939); Shlomo ibn Gabirol (1021–1058)
    array(  36073, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Marcus Jastrow (1829–1903); Benjamin Szold (1829–1902); Shlomo ibn Gabirol (1021–1058)
    array(  41281, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  41281, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  51563, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  51563, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  52246, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  52246, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  59422, 'date_src_start' , '1041-00-00'   ), // 1040-01-01 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  59422, 'date_src_end'   , '1058-00-00'   ), // 1070-01-01 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  41951, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  41951, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  46092, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  46092, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  37692, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  37692, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  30676, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  30676, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  37858, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  37858, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  37918, 'date_src_start' , '1041-00-00'   ), // 1040-00-00 → 1041-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  37918, 'date_src_end'   , '1058-00-00'   ), // 1100-00-00 → 1058-00-00: Shlomo ibn Gabirol (1021–1058)
    array(  33708, 'date_src_start' , '0902-00-00'   ), // 0901-00-00 → 0902-00-00: Saadiah ben Yosef Gaon (882–942)
);

function os_ls2_year( $value ) {
    return preg_match( '/^(-?\d{1,4})/', (string) $value, $m ) ? (int) $m[1] : null;
}

WP_CLI::log( '== Profile dates' );
$n_profile = 0;
foreach ( $profiles as list( $user_id, $birth, $death ) ) {
    $user = get_userdata( $user_id );
    if ( ! $user ) {
        WP_CLI::warning( "User $user_id not found" );
        continue;
    }
    foreach ( array( 'birth_date' => $birth, 'death_date' => $death ) as $key => $value ) {
        if ( '' === $value ) {
            continue;
        }
        $now = get_user_meta( $user_id, $key, true );
        if ( '' !== (string) $now ) {
            if ( $now !== $value ) {
                WP_CLI::log( sprintf( '%6d  %-10s kept "%s" (found %s)  %s', $user_id, $key, $now, $value, $user->display_name ) );
            }
            continue;
        }
        WP_CLI::log( sprintf( '%6d  %-10s %s  %s', $user_id, $key, $value, $user->display_name ) );
        $n_profile++;
        if ( $apply ) {
            update_user_meta( $user_id, $key, $value );
        }
    }
}

WP_CLI::log( '' );
WP_CLI::log( '== Source dates' );
$n_post = 0;
foreach ( $posts as list( $post_id, $field, $bound ) ) {
    $now   = get_post_meta( $post_id, $field, true );
    $now_y = os_ls2_year( $now );
    $b_y   = os_ls2_year( $bound );
    if ( null === $now_y ) {
        WP_CLI::log( sprintf( '%6d  %-14s skipped: holds "%s"', $post_id, $field, $now ) );
        continue;
    }
    $narrows = ( 'date_src_start' === $field ) ? ( $now_y < $b_y ) : ( $now_y > $b_y );
    if ( ! $narrows ) {
        continue; // already within the bound
    }
    WP_CLI::log( sprintf( '%6d  %-14s %s → %s  %s', $post_id, $field, $now, $bound, wp_strip_all_tags( get_the_title( $post_id ) ) ) );
    $n_post++;
    if ( $apply ) {
        update_post_meta( $post_id, $field, $bound, $now );
        update_post_meta( $post_id, $field . '_year', $b_y );
        clean_post_cache( $post_id );
    }
}

WP_CLI::log( '' );
WP_CLI::log( '== Posts whose Public Domain estimate reads one of these death dates' );
$ids = array_map( function ( $p ) { return $p[0]; }, $profiles );
global $wpdb;
$in  = implode( ',', array_map( 'intval', $ids ) );
$hits = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'publication_author' AND meta_value IN ($in)" );
foreach ( $hits as $hit ) {
    WP_CLI::log( sprintf( '%6d  publication author %d  %s', $hit->post_id, $hit->meta_value, wp_strip_all_tags( get_the_title( $hit->post_id ) ) ) );
}
if ( ! $hits ) {
    WP_CLI::log( 'None.' );
}

WP_CLI::log( '' );
if ( $apply ) {
    WP_CLI::success( "Set $n_profile profile dates and narrowed $n_post source dates." );
} else {
    WP_CLI::success( "$n_profile profile dates and $n_post source dates would change. Run again with 'apply' to change them." );
}
