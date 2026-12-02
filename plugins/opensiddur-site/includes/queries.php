<?php
/**
 * Open Siddur Site Functions: Queries, query vars and redirects
 *
 * tag_ID / user_ID redirects, archive and author page filtering,
 * category/tag ordering, license page query vars, and the ?w= week guard.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Add means of accessing tags via the tag_ID
function redirect_tag_id_to_slug() {
    if ( isset( $_GET['tag_ID'] ) ) {
        $tag_id = intval( $_GET['tag_ID'] );
        $tag = get_tag( $tag_id );
        if ( $tag ) {
            wp_redirect( get_tag_link( $tag_id ), 301 );
            exit;
        }
    }
}
add_action( 'template_redirect', 'redirect_tag_id_to_slug' );


// Visitor re-arrangement of asc/desc category and tag page menu_order 
function change_category_tag_menu_order( $query ) {
    // Ensure we're not in the admin panel and this is the main query
    if ( ! is_admin() && $query->is_main_query() ) {
        
        // For category and tag archive pages
        if ( is_category() || is_tag() ) {
            // Check if 'order' is set in the query string
            $user_order = isset($_GET['order']) ? $_GET['order'] : '';

            if ($user_order === 'asc') {
                // Sort by menu_order in ascending order
                $query->set( 'orderby', 'menu_order' );
                $query->set( 'order', 'ASC' );
            } elseif ($user_order === 'desc') {
                // Sort by menu_order in descending order
                $query->set( 'orderby', 'menu_order' );
                $query->set( 'order', 'DESC' );
            } else {
                // Default sorting by menu_order in descending order if no user input
                $query->set( 'orderby', 'menu_order' );
                $query->set( 'order', 'DESC' );
            }
        }
    }
}
add_action( 'pre_get_posts', 'change_category_tag_menu_order' );


// Add means of accessing authors via the user_ID

function redirect_user_id_to_slug() {
    if ( isset( $_GET['user_ID'] ) ) {
        $user_id = intval( $_GET['user_ID'] );
        $user = get_userdata( $user_id );
        if ( $user ) {
            // Build the profile link using the user's slug
            $profile_url = home_url( '/profile/' . $user->user_nicename );
            wp_redirect( $profile_url, 301 ); // Permanent redirect
            exit;
        }
    }
}
add_action( 'template_redirect', 'redirect_user_id_to_slug' );


// Helper function to get collaborative posts
function get_collaborative_posts($author_id, $collab_id) {
    $json_file = wp_upload_dir()['basedir'] . '/contributors_by_id.json';
    if (!file_exists($json_file)) {
        return [];
    }

    $contributors = json_decode(file_get_contents($json_file), true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return [];
    }

    // Helper function to get all post IDs including siblings
    $get_all_post_ids = function($id) use ($contributors) {
        if (!isset($contributors[$id])) return [];

        $all_ids = [$id];
        if (!empty($contributors[$id]['sibling_ids'])) {
            $all_ids = array_merge($all_ids, $contributors[$id]['sibling_ids']);
        }

        $posts = [];
        foreach ($all_ids as $aid) {
            if (isset($contributors[$aid])) {
                $posts = array_merge($posts, $contributors[$aid]['post_ids'] ?? []);
            }
        }

        return array_unique($posts);
    };

    $author_posts = $get_all_post_ids($author_id);
    $collab_posts = $get_all_post_ids($collab_id);

    if (empty($author_posts) || empty($collab_posts)) {
        return [];
    }

    return array_values(array_intersect($author_posts, $collab_posts));
}


// Author page filtering by category, tag, collaborator, date range, and language.
function modify_author_query($query) {
    if ($query->is_author() && $query->is_main_query() && !is_admin()) {
        $curauth = get_user_by('slug', get_query_var('author_name'));

        // 🔒 PHP 8 guard: author may not exist
        if ( ! $curauth || ! isset( $curauth->ID ) ) {
            return;
        }        

        // Get filter parameters from URL
        $order     = isset($_GET['order']) ? sanitize_text_field($_GET['order']) : 'asc';
        $category  = isset($_GET['cat']) ? sanitize_text_field($_GET['cat']) : null;
        $tag       = isset($_GET['tag']) ? sanitize_text_field($_GET['tag']) : null;
        $collab    = isset($_GET['collab']) ? intval($_GET['collab']) : null;
        $daterange = isset($_GET['daterange']) ? sanitize_text_field($_GET['daterange']) : null;
        $language  = isset($_GET['language']) ? sanitize_text_field($_GET['language']) : null;

        // Initialize query parameters
        $query_params = [
            'orderby'        => 'menu_order',
            'order'          => $order,
            'posts_per_page' => 20,
        ];

        // Filter by collaborator (if present)
        if ($collab) {
            $post_ids = get_collaborative_posts($curauth->ID, $collab);
            $query_params['post__in'] = empty($post_ids) ? [0] : $post_ids;
        } else {
            $query_params['author'] = $curauth->ID;
        }

        // Filter by category (if present)
        if ($category) {
            $query_params['category_name'] = $category;
        }

        // Filter by tag (if present)
        if ($tag) {
            $query_params['tag'] = $tag;
        }

        // Filter by language (if present)
        if ($language) {
            $query_params['meta_query'][] = [
                'key'     => 'languages_meta',
                'value'   => '"code":"' . $language . '"',
                'compare' => 'LIKE'
            ];
        }

        // Handle date range filtering
        $daterange_start = isset($_GET['daterange_start']) ? (int) $_GET['daterange_start'] : null;
        $daterange_end = isset($_GET['daterange_end']) ? (int) $_GET['daterange_end'] : null;

        if ($daterange_start !== null && $daterange_end !== null && $daterange_start <= $daterange_end) {
            $query_params['meta_query'][] = [
                'relation' => 'AND',
                [
                    'key'     => 'date_src_start_year',
                    'value'   => $daterange_start,
                    'compare' => '>=',
                    'type'    => 'NUMERIC',
                ],
                [
                    'key'     => 'date_src_end_year',
                    'value'   => $daterange_end,
                    'compare' => '<=',
                    'type'    => 'NUMERIC',
                ],
            ];

            unset($query_params['author'], $query_params['tag'], $query_params['category__in']);
        }

        // Apply query modifications
        foreach ($query_params as $key => $value) {
            $query->set($key, $value);
        }
    }
}
add_action('pre_get_posts', 'modify_author_query');



// Category page filtering by category, tag, author, language, and date range.
function modify_category_query($query) {
    if ($query->is_category() && $query->is_main_query() && !is_admin()) {
        $order           = isset($_GET['order']) ? sanitize_text_field($_GET['order']) : 'desc';
        $tag             = isset($_GET['taag']) ? sanitize_text_field($_GET['taag']) : null;
        $cat_slug        = isset($_GET['caat']) ? sanitize_text_field($_GET['caat']) : null;  
        $collab_id       = isset($_GET['col']) ? intval($_GET['col']) : null;
        $language        = isset($_GET['language']) ? sanitize_text_field($_GET['language']) : null;
        $daterange_start = isset($_GET['daterange_start']) ? (int) $_GET['daterange_start'] : null;
        $daterange_end   = isset($_GET['daterange_end']) ? (int) $_GET['daterange_end'] : null;

        $category = get_queried_object();
        /* $category_id = $category->term_id; */
        if ( ! $category || ! isset( $category->term_id ) ) {
            return;
        }
        $category_id = (int) $category->term_id;


        $query_params = [
            'orderby'        => 'menu_order',
            'order'          => $order,
            'posts_per_page' => 20,
        ];

        if ($tag) {
            $query_params['tag'] = $tag;
        }

        $upload_dir = wp_upload_dir()['basedir'];
        $categories_file = $upload_dir . '/categories.json';
        $contributors_file = $upload_dir . '/contributors_by_id.json';

        $cat_posts = null;
        if ($cat_slug && file_exists($categories_file)) {
            $categories = json_decode(file_get_contents($categories_file), true);
            $cat_obj = get_category_by_slug($cat_slug);
            if ($cat_obj) {
                foreach ($categories as $cat) {
                    if ($cat['id'] === $cat_obj->term_id) {
                        $cat_posts = $cat['post_ids'];
                        break;
                    }
                }
                if ($cat_posts !== null) {
                    $query_params['post__in'] = !empty($cat_posts) ? $cat_posts : [0];
                }
            }
        }

        if ($collab_id && file_exists($contributors_file) && file_exists($categories_file)) {
            $contributors = json_decode(file_get_contents($contributors_file), true);
            $categories = json_decode(file_get_contents($categories_file), true);

            $author_posts = [];
            if (isset($contributors[$collab_id])) {
                $author_posts = $contributors[$collab_id]['post_ids'];
            }

            $category_posts = [];
            foreach ($categories as $cat) {
                if ($cat['id'] === $category_id) {
                    $category_posts = $cat['post_ids'];
                    break;
                }
            }

            $filtered_posts = array_intersect($author_posts, $category_posts);
            $query_params['post__in'] = !empty($filtered_posts) ? $filtered_posts : [0];
        }

        if ($language) {
            $query_params['meta_query'][] = [
                'key'     => 'languages_meta',
                'value'   => '"code":"' . $language . '"',
                'compare' => 'LIKE'
            ];
        }

        if ($daterange_start !== null && $daterange_end !== null && $daterange_start <= $daterange_end) {
            $meta_query = [
                'relation' => 'AND',
                [
                    'key'     => 'date_src_start_year',
                    'value'   => $daterange_start,
                    'compare' => '>=',
                    'type'    => 'NUMERIC',
                ],
                [
                    'key'     => 'date_src_end_year',
                    'value'   => $daterange_end,
                    'compare' => '<=',
                    'type'    => 'NUMERIC',
                ],
            ];

            // When a date range is present, remove other post filters
            $tag = $cat_slug = $collab_id = null;

            $query->set('meta_query', $meta_query);
        }

        foreach ($query_params as $key => $value) {
            $query->set($key, $value);
        }
    }
}
add_action('pre_get_posts', 'modify_category_query');



//Recognize License page base
function lix_add_query_vars($vars) {
    $vars[] = 'license';
    $vars[] = 'category';
    return $vars;
}
add_filter('query_vars', 'lix_add_query_vars');


//Function to make sure the legacy Wordpress $w=N query applies only to week numbers

add_filter( 'request', function( $query_vars ) {

    if ( isset( $query_vars['w'] ) ) {
        $week = (int) $query_vars['w'];

        if ( $week > 53 || $week < 1 ) {
            unset( $query_vars['w'] );
        }
    }

    return $query_vars;

}, 1 );
?>
