<?php
/**
 * One-off: apply the author lifespans accepted on 4 December 2026.
 *
 * 1. Fills the birth_date and death_date profile fields (Custom
 *    Contributor Fields) for 63 authors. A field that already holds a
 *    value is left as it is.
 * 2. Narrows the source dates of 56 posts to their authors' lifetimes:
 *    the start no earlier than the earliest author's birth + 20 years (or
 *    that author's earliest exactly dated work, if earlier; an
 *    organization's founding year), the end no later than the latest
 *    author's death. A date is only ever narrowed: if the post's live
 *    value is already within the bound, it is left alone. The matching
 *    *_year field is updated too.
 *
 * Also lists posts whose "publication author" (used by the license
 * plugin's Public Domain estimate) is one of these authors, since their
 * estimate may change once a death date is set.
 *
 * Run from the WordPress folder:
 *   wp eval-file ~/apply-lifespans.php            (lists what would change)
 *   wp eval-file ~/apply-lifespans.php apply      (makes the changes)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$apply = isset( $args[0] ) && 'apply' === $args[0];

// user ID, birth_date, death_date ('' = leave alone)
$profiles = array(
    array(  2409, '1920-00-00'  , '2020-00-00'   ), // Jenny Marmorstein (translation)
    array(  1863, '1873-12-22'  , '1963-01-22'   ), // Lilian Helen Montagu
    array(   303, '1741-00-00'  , '1804-00-00'   ), // Seril Rappaport
    array(  1751, '1811-11-09'  , '1873-02-09'   ), // Menaḥem Mendel Stern
    array(  2242, '1924-08-28'  , '2014-07-03'   ), // Zalman Schachter-Shalomi (translation)
    array(   739, '1876-00-00'  , '1940-00-00'   ), // Herbert Adler (translation)
    array(   960, '1740-00-00'  , '1809-00-00'   ), // Levi Yitsḥaq Derbarmdiger Rosakov of Berditchev
    array(  1856, '1784-11-01'  , '1862-11-17'   ), // Gotthold Salomon
    array(  2382, '1851-08-02'  , '1935-03-25'   ), // Alice Montefiore Lucas (translation)
    array(    29, '1924-08-28'  , '2014-07-03'   ), // Zalman Schachter-Shalomi
    array(    84, '1825-09-18'  , '1897-03-00'   ), // Isaac Seligman Baer
    array(   199, '1806-12-12'  , '1868-02-01'   ), // Isaac Leeser (translation)
    array(   220, '1565-00-00'  , '1630-03-24'   ), // Isaiah Horowitz
    array(   415, '1880-05-23'  , '1953-09-04'   ), // Ben Tsiyon Meir Ḥai Uziel
    array(   853, '1736-00-00'  , '1772-00-00'   ), // Aharon ben Yaakov Perlov of Karlin
    array(  1629, '1824-00-00'  , '1833-00-00'   ), // Reformed Society of Israelites
    array(  1715, '1810-00-00'  , '1882-00-00'   ), // Leopold Stein
    array(  1838, '1817-00-00'  , '1886-00-00'   ), // James Koppel Gutheim
    array(  1950, '1816-06-02'  , '1847-09-16'   ), // Grace Aguilar
    array(  2258, '1796-00-00'  , '1860-00-00'   ), // David de Aaron de Sola (translation)
    array(  2272, '1860-00-00'  , '1932-00-00'   ), // Benjamin Feigenbaum
    array(    41, '1933-00-00'  , '2025-10-20'   ), // Arthur Waskow
    array(    90, '1917-02-03'  , '1994-10-29'   ), // Shlomo Goren
    array(   280, '1852-05-18'  , '1915-04-03'   ), // Yitsḥok Leybush Peretz
    array(   281, '1759-11-10'  , '1805-05-09'   ), // Friedrich Schiller
    array(   304, '1835-09-01'  , '1909-08-30'   ), // Yosef Ḥayyim miBaghdad
    array(   350, '1533-00-00'  , '1600-00-00'   ), // Elazar ben Moshe Azikri
    array(   351, '1868-00-00'  , '1940-00-00'   ), // Dr. Hillel Farḥi (translation)
    array(   359, '1815-00-00'  , '1898-00-00'   ), // Rosa Emma Salaman
    array(   414, '1809-11-10'  , '1879-11-02'   ), // David Einhorn
    array(   456, '1849-07-22'  , '1887-11-19'   ), // Emma Lazarus
    array(   479, '1887-01-26'  , '1977-04-01'   ), // Eugene Kohn
    array(   522, '1856-09-17'  , '1939-03-05'   ), // Moses Gaster
    array(   536, '1953-00-00'  , '2024-00-00'   ), // Ellen Bernstein
    array(   688, '1818-12-08'  , '1890-12-02'   ), // David Asher (translation)
    array(   738, '1846-00-00'  , '1906-00-00'   ), // Arthur Davis (translation)
    array(   832, '1889-00-00'  , '1952-00-00'   ), // Berl Lapin (translation)
    array(   869, '1890-00-00'  , '1971-00-00'   ), // Raphael Barukh Toledano
    array(   918, ''            , '2017-00-00'   ), // Shlomoh Zrihen
    array(   953, '1808-10-21'  , '1895-11-16'   ), // Samuel Francis Smith
    array(   972, '1808-00-00'  , '1864-05-15'   ), // Marcus Heinrich Bresslau
    array(  1337, '1851-08-02'  , '1935-03-25'   ), // Alice Montefiore Lucas
    array(  1423, '1794-10-07'  , '1870-07-16'   ), // David Lévi Alvarès
    array(  1451, ''            , '1918-00-00'   ), // Refael Antebi Tabbush
    array(  1607, '1784-00-00'  , '1860-00-00'   ), // David Nunes Carvalho
    array(  1839, '1840-00-00'  , '1929-00-00'   ), // Frederick Lucian Hosmer
    array(  1868, '1887-00-00'  , '1949-00-00'   ), // Louis M. Epstein
    array(  1906, '1792-04-25'  , '1866-03-29'   ), // John Keble
    array(  1909, '1927-00-00'  , '2013-00-00'   ), // Yosef Goldstein
    array(  1947, '1770-00-00'  , '1844-00-00'   ), // Hyman Hurwitz
    array(  1948, '1784-10-24'  , '1885-07-28'   ), // Moses Montefiore
    array(  1951, '1786-00-00'  , '1854-00-00'   ), // Sarah Aguilar
    array(  1952, '1889-00-00'  , '1938-00-00'   ), // Morris Lichtenstein
    array(  2035, '1845-00-00'  , '1929-00-00'   ), // Edward Benjamin Morris Browne
    array(  2049, '1876-00-00'  , '1947-00-00'   ), // Hillel Meitin (translation)
    array(  2207, '1706-00-00'  , '1790-00-00'   ), // Benjamin Franklin
    array(  2248, '1968-00-00'  , '2024-00-00'   ), // Baruch Jean Thaler (translation)
    array(  2271, '1866-00-00'  , '1938-00-00'   ), // Leon Zolotkof
    array(  2294, '1861-00-00'  , '1914-00-00'   ), // Gershon Rosenzweig (translation)
    array(  2310, '1876-00-00'  , '1933-00-00'   ), // Elsie Davis (translation)
    array(  2326, '1930-00-00'  , '2006-00-00'   ), // Clarke Dewey Wells
    array(  2327, '1940-00-00'  , '2018-00-00'   ), // Carol Talbot Gaddy Graywing
    array(  2464, ''            , '1748-00-00'   ), // Mordecai ben Jacob Ẓahalon
);

// post ID, field, bound
$posts = array(
    array(  46551, 'date_src_end'   , '1949-00-00'   ), // 2000-00-00 → 1949-00-00: Louis M. Epstein (1887–1949)
    array(  27579, 'date_src_start' , '1876-00-00'   ), // 1835-00-00 → 1876-00-00: Moses Gaster (1856–1939)
    array(  29744, 'date_src_start' , '1910-00-00'   ), // 1901-00-00 → 1910-00-00: Raphael Barukh Toledano (1890–1971)
    array(  13004, 'date_src_start' , '1855-00-00'   ), // 1840-00-00 → 1855-00-00: Yosef Ḥayyim miBaghdad (1835–1909)
    array(  50886, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50872, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51154, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50879, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50970, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51136, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50938, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51123, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51127, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51118, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51113, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51146, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51099, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51105, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50919, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50891, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50945, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50962, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50800, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50915, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50600, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50596, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50795, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50993, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51011, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50989, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51084, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51075, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50984, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50570, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50592, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50788, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50949, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50772, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50821, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50826, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50979, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50831, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50868, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50587, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50813, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  51149, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  50855, 'date_src_start' , '1835-00-00'   ), // 1830-00-00 → 1835-00-00: Grace Aguilar (1816–1847)
    array(  29329, 'date_src_start' , '1756-00-00'   ), // 1740-00-00 → 1756-00-00: Aharon ben Yaakov Perlov of Karlin (1736–1772)
    array(  29329, 'date_src_end'   , '1772-00-00'   ), // 1800-00-00 → 1772-00-00: Aharon ben Yaakov Perlov of Karlin (1736–1772)
    array(  12839, 'date_src_start' , '1779-00-00'   ), // 1740-00-00 → 1779-00-00: Friedrich Schiller (1759–1805)
    array(  38383, 'date_src_start' , '1760-00-00'   ), // 1740-00-00 → 1760-00-00: Levi Yitsḥaq Derbarmdiger Rosakov of Berditchev (1740–1809)
    array(  31809, 'date_src_start' , '1760-00-00'   ), // 1740-00-00 → 1760-00-00: Levi Yitsḥaq Derbarmdiger Rosakov of Berditchev (1740–1809)
    array(  37679, 'date_src_start' , '1553-00-00'   ), // 1540-00-00 → 1553-00-00: Elazar ben Moshe Azikri (1533–1600)
    array(  30092, 'date_src_start' , '1553-00-00'   ), // 1540-00-00 → 1553-00-00: Elazar ben Moshe Azikri (1533–1600)
    array(  15816, 'date_src_start' , '1553-00-00'   ), // 1540-00-00 → 1553-00-00: Elazar ben Moshe Azikri (1533–1600)
    array(  10031, 'date_src_start' , '1553-00-00'   ), // 1540-00-00 → 1553-00-00: Elazar ben Moshe Azikri (1533–1600)
    array(  39069, 'date_src_start' , '1553-00-00'   ), // 1540-00-00 → 1553-00-00: Elazar ben Moshe Azikri (1533–1600)
);

function os_ls_year( $value ) {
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
    $now_y = os_ls_year( $now );
    $b_y   = os_ls_year( $bound );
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
