<?php
/**
 * Lists of posts: category, tag and date pages (and any other archive
 * without a template of its own). Author pages use author.php and search
 * results search.php.
 *
 * A parent category shows its subcategories instead of posts; only the last
 * level of categories lists posts.
 */

$bfa_ata = atahualpa_opensiddur_template_options();
get_header();
global $bfa_ata_postcount; // used by the parent theme's "first XX posts in full" option

$is_parent_category = atahualpa_opensiddur_is_parent_category();
$lists_posts        = ! $is_parent_category;

if ( have_posts() ) :
    $bfa_ata_postcount = 0;

    atahualpa_opensiddur_widget_area( $bfa_ata, 'widget_center_top' );

    if ( is_date() ) {
        atahualpa_opensiddur_date_header();
    }
    if ( is_category() ) {
        atahualpa_opensiddur_category_header(); // shows the subcategories of a parent category
    }
    if ( is_tag() ) {
        atahualpa_opensiddur_tag_header();
    }
    if ( $lists_posts && ( is_category() || is_tag() ) ) {
        atahualpa_opensiddur_filter_message();
        atahualpa_opensiddur_list_controls();
    }

    if ( $lists_posts ) :
        atahualpa_opensiddur_loadmore_open(); // "Load more" list wrapper, see inc/load-more.php

        while ( have_posts() ) :
            the_post();
            $bfa_ata_postcount++;
            ?>
            <div <?php post_class(); ?> id="post-<?php the_ID(); ?>"<?php echo atahualpa_opensiddur_loadmore_item_attrs(); ?>>
                <?php
                bfa_post_kicker( '<div class="post-kicker">', '</div>' );
                atahualpa_opensiddur_post_headline();
                bfa_post_byline( '<div class="post-byline">', '</div>' );
                bfa_post_pagination( '<p class="post-pagination"><strong>' . __( 'Pages:', 'atahualpa' ) . '</strong>', '</p>' );
                bfa_archives_page( '<div class="archives-page">', '</div>' );
                echo do_shortcode( '[spacer height="40px"]' );
                ?>
            </div><!-- / Post -->
            <?php
        endwhile;

        atahualpa_opensiddur_loadmore_close();
        atahualpa_opensiddur_loadmore_pager( 'center' ); // hidden by js/load-more.js, which loads further posts in its place
        echo do_shortcode( '[spacer height="40px"]' );

        if ( is_category() ) {
            bfa_post_footer( '<div class="post-footer">', '</div>' );
        }
    endif;

    atahualpa_opensiddur_widget_area( $bfa_ata, 'widget_center_bottom' );

    if ( $lists_posts && ( is_category() || is_tag() ) ) :
        echo do_shortcode( '[social_sharing]' );
    endif;

else :
    atahualpa_opensiddur_not_found();
endif;

get_footer();
