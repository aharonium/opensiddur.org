<?php
/**
 * Parts shared by the page templates: archive.php (category, tag and date
 * lists), singular.php (single posts and pages) and index.php (fallback).
 * Moved here from the old all-in-one index.php, unchanged in what they show.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The Atahualpa theme options for a template, with the blog and post title
 * settings filled in (what the old index.php set up before get_header()).
 */
function atahualpa_opensiddur_template_options() {
    $opts    = bfa_get_options();
    $opts    = is_array( $opts ) ? $opts : array();
    $bfa_ata = isset( $opts[0] ) && is_array( $opts[0] ) ? $opts[0] : array();
    if ( isset( $opts[6] ) ) {
        $bfa_ata['h_blogtitle'] = $opts[6];
    }
    if ( isset( $opts[7] ) ) {
        $bfa_ata['h_posttitle'] = $opts[7];
    }
    return $bfa_ata;
}

/** A widget area set in the theme options (widget_center_top / widget_center_bottom). */
function atahualpa_opensiddur_widget_area( $bfa_ata, $key ) {
    if ( isset( $bfa_ata[ $key ] ) && '' !== $bfa_ata[ $key ] ) {
        echo bfa_parse_widget_areas( $bfa_ata[ $key ] );
    }
}

/* ---------------------------------------------------------------------------
 * Lists (archive.php)
 * ------------------------------------------------------------------------- */

/** Whether the category being shown has subcategories (it then shows them instead of posts). */
function atahualpa_opensiddur_is_parent_category() {
    return is_category() && has_term_have_children( get_queried_object_id() );
}

/** "Sorted Chronologically (old to new). Sort most recent first?" */
function atahualpa_opensiddur_sort_toggle() {
    $current_order = isset( $_GET['order'] ) ? $_GET['order'] : 'desc';
    $next_order    = ( 'desc' === $current_order ) ? 'asc' : 'desc';
    // Keeps any other query parameters, such as filters
    $base_url = add_query_arg( array( 'order' => $next_order ) );

    echo '<div class="sort-options">';
    echo '<span style="text-decoration: underline; text-underline-offset: 10px; text-decoration-thickness: from-font;">';
    if ( 'desc' === $current_order ) {
        echo 'Sorted Chronologically (old to new). Sort <a href="' . esc_url( $base_url ) . '">most recent first</a>?';
    } else {
        echo 'Sorted Chronologically (new to old). Sort <a href="' . esc_url( $base_url ) . '">oldest first</a>?';
    }
    echo '</span></div>';
    echo do_shortcode( '[spacer height="40px"]' );
}

/**
 * The sort in effect on a date or author page (see the Open Siddur Site
 * Functions plugin, includes/list-sort.php), or null elsewhere.
 */
function atahualpa_opensiddur_list_sort() {
    return function_exists( 'opensiddur_list_sort_state' ) ? opensiddur_list_sort_state() : null;
}

/**
 * Sort control above the list on date and author pages:
 *
 *   Sort by [Date shared|Source date]  [Newest first ⇅]
 *
 * Plain links styled as buttons (css/buttons.css), so a sorted list can be
 * bookmarked and shared and works without JavaScript; the filters in the
 * address (?col=, ?cat= …) are kept. The second button reverses the order.
 */
function atahualpa_opensiddur_sort_control() {
    $state = atahualpa_opensiddur_list_sort();
    if ( ! $state ) {
        return;
    }
    $sorts = array(
        'shared' => array(
            'label' => 'Date shared',
            'title' => 'When the resource was shared on the Open Siddur Project',
            'asc'   => 'Oldest first',
            'desc'  => 'Newest first',
        ),
        'source' => array(
            'label' => 'Source date',
            'title' => 'When the original text was written or first published (often approximate)',
            'asc'   => 'Earliest first',
            'desc'  => 'Latest first',
        ),
    );
    $current = $sorts[ $state['sort'] ];
    $other   = ( 'asc' === $state['order'] ) ? 'desc' : 'asc';

    echo '<div class="os-sort-control">';
    echo '<span class="os-sort-label" id="os-sort-label">Sort by</span>';
    echo '<span class="os-seg" role="group" aria-labelledby="os-sort-label">';
    foreach ( $sorts as $key => $sort ) {
        $selected = ( $key === $state['sort'] );
        printf(
            '<a class="os-btn%1$s" href="%2$s" title="%3$s"%4$s rel="nofollow">%5$s</a>',
            $selected ? ' is-selected' : '',
            esc_url( opensiddur_list_sort_link( $key, opensiddur_list_sort_default_order( $key ) ) ),
            esc_attr( $sort['title'] ),
            $selected ? ' aria-current="true"' : '',
            esc_html( $sort['label'] )
        );
    }
    echo '</span>';
    printf(
        '<a class="os-btn os-sort-dir" href="%1$s" title="%2$s" aria-label="%3$s" rel="nofollow">%4$s <span aria-hidden="true">&#x21C5;</span></a>',
        esc_url( opensiddur_list_sort_link( $state['sort'], $other ) ),
        esc_attr( 'Show ' . strtolower( $current[ $other ] ) . ' instead' ),
        esc_attr( 'Sorted ' . strtolower( $current[ $state['order'] ] ) . '. Show ' . strtolower( $current[ $other ] ) . ' instead.' ),
        esc_html( $current[ $state['order'] ] )
    );
    if ( 'source' === $state['sort'] ) {
        echo '<span class="os-sort-note">Resources without a source date are listed last.</span>';
    }
    echo '</div>';
}

/** The page links' replacement and the sort toggle, above a list. */
function atahualpa_opensiddur_list_controls() {
    atahualpa_opensiddur_loadmore_top_note(); // replaces the page links above the list, see inc/load-more.php
    bfa_next_previous_page_links( 'Top' );    // if activated at ATO -> Next/Previous Navigation
    if ( atahualpa_opensiddur_list_sort() ) {
        atahualpa_opensiddur_sort_control(); // date pages
        echo do_shortcode( '[spacer height="30px"]' );
    } else {
        atahualpa_opensiddur_sort_toggle();  // category and tag pages
    }
}

/** "Resources filtered by TAG: “…” (clear filter)", when a filter is applied to a category or tag list. */
function atahualpa_opensiddur_filter_message() {
    $message = '';

    if ( isset( $_GET['caat'] ) ) {
        $category = get_category_by_slug( $_GET['caat'] );
        if ( $category ) {
            $message = 'Resources filtered by CATEGORY: “' . esc_html( $category->name ) . '”';
        }
    } elseif ( isset( $_GET['taag'] ) ) {
        $tag = get_term_by( 'slug', $_GET['taag'], 'post_tag' );
        if ( $tag ) {
            $message = 'Resources filtered by TAG: “' . esc_html( $tag->name ) . '”';
        }
    } elseif ( isset( $_GET['col'] ) ) {
        $collab_user = get_user_by( 'ID', intval( $_GET['col'] ) );
        if ( $collab_user ) {
            $message = 'Resources filtered by COLLABORATOR: “' . esc_html( $collab_user->display_name ) . '”';
        }
    } elseif ( isset( $_GET['language'] ) && isset( $_GET['language_name'] ) ) {
        $message = 'Resources filtered by LANGUAGE: “' . esc_html( urldecode( $_GET['language_name'] ) ) . '”';
    } elseif ( isset( $_GET['daterange_start'] ) && isset( $_GET['daterange_end'] ) ) {
        $start = (int) $_GET['daterange_start'];
        $end   = (int) $_GET['daterange_end'];
        if ( $start && $end ) {
            $start_label = ( $start < 0 ) ? abs( $start ) . ' BCE' : $start . ' CE';
            $end_label   = ( $end < 0 ) ? abs( $end ) . ' BCE' : $end . ' CE';
            $message     = 'Resources filtered by DATE RANGE: “' . esc_html( $start_label ) . ' to ' . esc_html( $end_label ) . '”';
        }
    }

    if ( '' === $message ) {
        return;
    }
    // The unfiltered list (works for tags as well as categories)
    $base_url = get_term_link( get_queried_object() );
    if ( is_wp_error( $base_url ) ) {
        $base_url = '';
    }
    echo '<div class="filter-message" style="font-size: 18px; margin-bottom: 20px;">';
    echo $message . ' <a href="' . esc_url( $base_url ) . '" style="font-size: 16px; color: #0073aa;">(clear filter)</a>';
    echo '</div>';
    echo do_shortcode( '[spacer height="30px"]' );
}

/** Date page header (Custom Dates plugin) and the list controls. */
function atahualpa_opensiddur_date_header() {
    // Links to neighbouring dates, title, month/day links, progress figures
    // and contributor thumbnails
    if ( shortcode_exists( 'custom_dates' ) ) {
        echo do_shortcode( '[custom_dates]' );
    }
    // A line between the header (and its filter message) and the list
    echo '<hr class="os-list-divider" />';
    atahualpa_opensiddur_list_controls();
}

/**
 * Category page header: neighbouring categories, image, title, description,
 * tabs for complementary categories, and, for a parent category, its
 * subcategories (in place of posts).
 */
function atahualpa_opensiddur_category_header() {
    $cattart    = get_queried_object();
    $cattart_id = $cattart->term_id;

    // Links to the previous and next sibling categories
    $siblinks = generate_siblinks( $cattart_id );
    echo '<div class="siblink-row" style="display: flex; justify-content: space-between; margin-bottom: 20px;">';
    echo '<div class="previous-siblink">' . ( $siblinks['previous'] ?? '' ) . '</div>';
    echo '<div class="next-siblink">' . ( $siblinks['next'] ?? '' ) . '</div>';
    echo '</div>';

    echo do_shortcode( '[spacer height="40px"]' );

    echo '<div class="category-description-container">';
    // Category image and SVG frame
    echo do_shortcode( '[custom_category_grid svg_width="350" image_percentage="85" image_size="medium" show_title="false" term_ids="' . esc_attr( $cattart_id ) . '"] ' );
    // Title and description
    echo '<div class="category-details">';
    echo '<h3 class="category-title" style="font-size: x-large;">';
    echo '<a href="/index.php?cat=' . esc_attr( $cattart_id ) . '" style="text-decoration: none; color: inherit; line-height: 1.5em;">';
    echo esc_html( single_cat_title( '', false ) );
    echo '</a>';
    echo '</h3>';
    if ( ! empty( term_description() ) ) {
        echo do_shortcode( '[enhanced_category_description]' );
    }
    echo '</div>'; // .category-details
    echo '</div>'; // .category-description-container

    atahualpa_opensiddur_complementary_tabs( $cattart_id );

    if ( atahualpa_opensiddur_is_parent_category() ) {
        // Subcategories in place of posts (only the last level of categories holds posts)
        echo do_shortcode( '<p /><br />[custom_category_grid svg_width="300" image_percentage="85" image_size="medium" gap="20" sub_categories="true" sort="term_order" term_ids="' . $cattart_id . '"] ' );
        echo do_shortcode( '[spacer height="40px"]' );
        echo '<hr />';
        echo do_shortcode( '[spacer height="40px"]' );
    } else {
        echo do_shortcode( '[spacer height="20px"]' );
    }
}

/** Tabs linking a category to its complementary categories (from categories.json). */
function atahualpa_opensiddur_complementary_tabs( $current_cat_id ) {
    $upload_dir      = wp_upload_dir();
    $categories_file = trailingslashit( $upload_dir['basedir'] ) . 'categories.json';
    if ( ! is_readable( $categories_file ) ) {
        return;
    }
    $categories_data = json_decode( file_get_contents( $categories_file ), true );
    if ( ! is_array( $categories_data ) ) {
        return;
    }

    $categories_by_id = array();
    foreach ( $categories_data as $cat ) {
        $categories_by_id[ $cat['id'] ] = $cat;
    }
    $current_cat = $categories_by_id[ $current_cat_id ] ?? null;
    if ( ! $current_cat || empty( $current_cat['complementary_cat_id'] ) ) {
        return;
    }

    // The current category and its complements, sorted by slug
    $ordered_cats = array( $current_cat );
    foreach ( $current_cat['complementary_cat_id'] as $comp_id ) {
        if ( isset( $categories_by_id[ $comp_id ] ) ) {
            $ordered_cats[] = $categories_by_id[ $comp_id ];
        }
    }
    usort( $ordered_cats, function ( $a, $b ) {
        return strcasecmp( $a['stub'], $b['stub'] );
    } );

    // Longest common prefix of the slugs; each tab is labelled by what follows it
    $stubs  = array_column( $ordered_cats, 'stub' );
    $prefix = $stubs[0];
    foreach ( $stubs as $stub ) {
        while ( strpos( $stub, $prefix ) !== 0 ) {
            $prefix = substr( $prefix, 0, -1 );
            if ( '' === $prefix ) {
                break;
            }
        }
    }
    $prefix = trim( $prefix );

    echo '<div class="complementary-tabs" style="margin-top: 30px;">';
    echo '<div class="tabs">';
    foreach ( $ordered_cats as $cat ) {
        $label = $cat['name'];
        if ( strpos( $cat['stub'], $prefix ) === 0 ) {
            $suffix = trim( str_replace( '-', ' ', substr( $cat['stub'], strlen( $prefix ) ) ) );
            $label  = '' !== $suffix ? ucwords( $suffix ) : 'Prayers';
        }
        $label = esc_html( $label );
        if ( $cat['id'] === $current_cat_id ) {
            echo "<span class='tab-button active'>{$label}</span>";
        } else {
            echo "<a class='tab-button' href='" . esc_url( get_category_link( $cat['id'] ) ) . "'>{$label}</a>";
        }
    }
    echo '</div></div>';
}

/** Tag page header. */
function atahualpa_opensiddur_tag_header() {
    $taggart_id = get_queried_object()->term_id;
    echo do_shortcode( '[spacer height="40px"]' );
    echo '<div class="category-description-container"><span class="category-title">';
    echo '<a href="/index.php?tag_ID=' . esc_attr( $taggart_id ) . '" style="text-decoration: none; color: inherit; line-height: 1.5em;"><strong>&#x1F516; ' . single_cat_title( '', false ) . '</strong></a>';
    echo '</span></div>';
    echo do_shortcode( '[spacer height="40px"]' );
}

/* ---------------------------------------------------------------------------
 * Every post
 * ------------------------------------------------------------------------- */

/**
 * The post's headline: the "new" emoji for posts under 31 days old, the title
 * with its marker, and, on single posts, the Favorites button.
 */
function atahualpa_opensiddur_post_headline( $with_favorites = false ) {
    $post_id = get_the_ID();
    $created = new DateTime( get_the_date( 'Y-m-d H:i:s', $post_id ) );
    $current = new DateTime( current_time( 'mysql' ) );
    $newemoji = ( $created->diff( $current )->days < 31 ) ? atahualpa_opensiddur_new_emoji() : '';

    echo '<div class="post-headline" style="display: flex; align-items: flex-start; justify-content: space-between;">';
    echo '<h1 style="margin: 0;"><a style="text-decoration: none; color: inherit;" href="/?p=' . $post_id . '">' . $newemoji . atahualpa_opensiddur_title_html() . '</a></h1>';
    if ( $with_favorites ) {
        echo do_shortcode( '[favorite_button]' );
    }
    echo '</div>';
}

/** Co-author credits with avatars and bios, shown only when printing (Co-Authors Plus). */
function atahualpa_opensiddur_coauthor_credits() {
    if ( ! class_exists( 'coauthors_plus' ) ) {
        return;
    }
    echo '<hr /><div class="print-only co-author-credit-box">';
    foreach ( get_coauthors() as $key => $co_author ) {
        echo '<div class="co-author-wrap co-author-number-' . ( $key + 1 ) . '">';
        echo '<div class="co-author-avatar">';
        echo '<a href="/profile/' . $co_author->user_nicename . '">' . get_avatar( $co_author->user_email, '96' ) . '</a>';
        echo '</div>';
        echo '<div class="co-author-content">';
        echo '<div class="co-author-display-name"><a href="/profile/' . $co_author->user_nicename . '">' . $co_author->display_name . '</a></div>';
        $description = get_the_author_meta( 'description', $co_author->ID );
        if ( $description ) {
            echo '<div class="co-author-bio">' . $description . '</div>';
        }
        echo '</div>'; // .co-author-content
        echo '</div>'; // .co-author-wrap
        echo '<div class="co-author-spacer"></div>';
    }
    echo '</div>';
    echo '<span class="co-author-clear"></span>';
}

/** What the old index.php showed when nothing matched (also the 404 page). */
function atahualpa_opensiddur_not_found() {
    echo '<h2>' . esc_html__( 'Not Found', 'atahualpa' ) . '</h2>';
    echo '<p>' . esc_html__( "Sorry, but you are looking for something that isn't here.", 'atahualpa' ) . '</p>';
}

/**
 * The links under a contributor's biography: "Off-site link" (the Website field
 * of their profile) and "Donations link" (the Donation Link field, from the
 * Custom Contributor Fields plugin). Each opens on hover or keyboard focus to
 * show its address, which is part of the link; screens without a mouse show
 * the addresses at once. Styles: .author-links in css/custom-styles.css.
 */
function atahualpa_opensiddur_author_links( $user ) {
    $donation = (string) get_user_meta( $user->ID, 'donation_link', true );
    if ( '' === $donation ) {
        // Someone with several accounts (transcription, translation…) may have it on another one
        foreach ( get_sibling_accounts( $user->ID ) as $sibling ) {
            $donation = (string) get_user_meta( $sibling->ID, 'donation_link', true );
            if ( '' !== $donation ) {
                break;
            }
        }
    }
    $html = '';
    foreach ( array( 'Off-site link' => $user->user_url, 'Donations link' => $donation ) as $label => $url ) {
        $href = esc_url( $url );
        if ( '' === $href ) {
            continue;
        }
        // Show addresses in Hebrew and other scripts as people read them
        $shown = rawurldecode( $url );
        $shown = preg_match( '//u', $shown ) && ! preg_match( '/[\s\p{C}]/u', $shown ) ? $shown : $url;
        $html .= '<a class="author-link" href="' . $href . '" target="_blank" rel="noopener"><span class="author-link-label">' . $label . '</span>'
            . '<span class="author-link-url"><bdi dir="ltr">' . esc_html( $shown ) . '</bdi></span></a>';
    }
    return '' === $html ? '' : '<div class="author-links">' . $html . '</div>';
}
