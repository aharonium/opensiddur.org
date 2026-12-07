<?php
/**
 * A single post, page or attachment, including the static front page
 * (whose content comes mostly from widgets).
 */

$bfa_ata = atahualpa_opensiddur_template_options();
get_header();
global $bfa_ata_postcount; // used by the parent theme's "first XX posts in full" option

if ( have_posts() ) :
    $bfa_ata_postcount = 0;

    atahualpa_opensiddur_widget_area( $bfa_ata, 'widget_center_top' );

    while ( have_posts() ) :
        the_post();
        $bfa_ata_postcount++;

        bfa_next_previous_post_links( 'Top' ); // if activated at ATO -> Next/Previous Navigation
        ?>
        <div <?php is_page() ? post_class( 'post' ) : post_class(); ?> id="post-<?php the_ID(); ?>">
            <?php
            bfa_post_kicker( '<div class="post-kicker">', '</div>' );
            atahualpa_opensiddur_post_headline( is_single() ); // Favorites button on posts
            bfa_post_byline( '<div class="post-byline">', '</div>' );
            bfa_post_bodycopy( '<div class="post-bodycopy clearfix">', '</div>' );

            if ( is_single() ) {
                atahualpa_opensiddur_coauthor_credits(); // print only
            }

            bfa_post_pagination( '<p class="post-pagination"><strong>' . __( 'Pages:', 'atahualpa' ) . '</strong>', '</p>' );
            bfa_archives_page( '<div class="archives-page">', '</div>' ); // on the static page set at ATO -> Archives Pages
            echo do_shortcode( '[spacer height="40px"]' );

            if ( is_single() ) {
                bfa_post_footer( '<div class="post-footer">', '</div>' );
                echo do_shortcode( '[social_sharing]' );

                echo '<div class="accordion"><h2>Read a comment / Leave a comment (moderated)</h2></div>';
                echo '<div class="panel">';
                bfa_get_comments();
                echo '</div>';

                if ( function_exists( 'get_related_posts_slider' ) ) {
                    echo '&nbsp;<p />';
                    get_related_posts_slider(); // if this plugin dies: echo do_shortcode('[yarpp]');
                    echo '&nbsp;<p />';
                }
            }
            ?>
        </div><!-- / Post -->
        <?php
    endwhile;

    bfa_next_previous_post_links( 'Middle' );
    bfa_next_previous_post_links( 'Bottom' );
    echo do_shortcode( '[spacer height="40px"]' );

    if ( is_page() ) {
        bfa_post_footer( '<div class="post-footer">', '</div>' );
        echo do_shortcode( '[social_sharing]' );
    }

    atahualpa_opensiddur_widget_area( $bfa_ata, 'widget_center_bottom' );

else :
    atahualpa_opensiddur_not_found();
endif;

get_footer();
