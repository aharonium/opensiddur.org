<?php
/**
 * Open Siddur child theme: template helpers
 *
 * Functions called from this child theme's templates (index.php, search.php,
 * author.php), plus this theme's stylesheets in css/.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Function for modifying how category pages display subcategories.
 * Check if given term has child terms
 *
 * @param Integer $term_id
 * @param String $taxonomy
 *
 * @return Boolean
 */
function has_term_have_children( $term_id = '', $taxonomy = 'category' )
{
    // Check if we have a term value, if not, return false
    if ( !$term_id ) 
        return false;

    // Get term children
    // $term_children = get_term_children( filter_var( $term_id, FILTER_VALIDATE_INT ), filter_var( $taxonomy, FILTER_SANITIZE_STRING ) );

    $term_children = get_term_children(
        (int) $term_id,
        sanitize_key( $taxonomy )
    );

    // Return false if we have an empty array or WP_Error object
    if ( empty( $term_children ) || is_wp_error( $term_children ) )
    return false;

    return true;
}



// Generate "Siblinks" (i.e., links to sibling and cousin categories within a directory hierarchy)
function generate_siblinks($current_category_id) {
    // Load categories.json
    $categories_file = wp_upload_dir()['basedir'] . '/categories.json';
    if (!file_exists($categories_file)) {
        return ['previous' => '', 'next' => ''];
    }

    $categories = json_decode(file_get_contents($categories_file), true);

    // Find the current category
    $current_category = null;
    foreach ($categories as $category) {
        if ($category['id'] === $current_category_id) {
            $current_category = $category;
            break;
        }
    }

    if (!$current_category) return ['previous' => '', 'next' => ''];

    // Determine siblings based on ancestor_set_id if applicable
    $siblings = [];
    if ($current_category['ancestor_set_id']) {
        $ancestor_set_id = $current_category['ancestor_set_id'];
        $siblings = array_filter($categories, function($cat) use ($ancestor_set_id) {
            return $cat['ancestor_set_id'] === $ancestor_set_id;
        });

        // Sort siblings by hierarchical_id naturally
        usort($siblings, 'sort_hierarchical_ids_naturally');
    } else {
        // Otherwise, use siblings by parent_id
        $parent_id = $current_category['parent_id'];
        $siblings = array_filter($categories, function($cat) use ($parent_id) {
            return $cat['parent_id'] === $parent_id;
        });

        // Sort siblings by term_order
        usort($siblings, function($a, $b) {
            return $a['term_order'] <=> $b['term_order'];
        });
    }

    // Locate the current category within the siblings
    $current_index = null;
    foreach ($siblings as $index => $sibling) {
        if ($sibling['id'] === $current_category_id) {
            $current_index = $index;
            break;
        }
    }

    // Determine previous and next siblings
    $previous_sibling = $current_index > 0 ? $siblings[$current_index - 1] : null;
    $next_sibling = $current_index < count($siblings) - 1 ? $siblings[$current_index + 1] : null;

    // Ensure no "previous" link for the first category in a set
    if ($current_index === 0) {
        $previous_sibling = null;
    }

    // Wrap around to the last/first sibling in the set if needed
    if (!$previous_sibling && $current_index !== 0 && !empty($siblings)) {
        $previous_sibling = end($siblings);
    }
    if (!$next_sibling && !empty($siblings)) {
        $next_sibling = reset($siblings);
    }

    // Return the previous and next sibling links
    return [
        'previous' => $previous_sibling ? '&#x1F844; (Previous category) :: <a href="' . esc_url($previous_sibling['permalink']) . '" class="previous-siblink">&#x1F4C1; ' . esc_html($previous_sibling['name']) . '</a>' : '',
        'next' => $next_sibling ? '<a href="' . esc_url($next_sibling['permalink']) . '" class="next-siblink">&#x1F4C1; ' . esc_html($next_sibling['name']) . '</a> :: (Next Category) &#x1F846;' : '',
    ];
}




// The date archive helpers (os_get_adjacent_*_links, os_get_year_month_links,
// os_get_month_day_links) moved to the Custom Dates plugin (plugins/custom-dates),
// which renders the whole date page header through the [custom_dates] shortcode.




/**
 * The current post's title for a heading, with its resource-type marker (and
 * nothing else) wrapped in <span class="os-title-marker"> so css/custom-styles.css
 * can keep it out of bold. Needs the Open Siddur Site Functions plugin; without
 * it the title is returned as is. HTML output only, never inside an attribute.
 */
function atahualpa_opensiddur_title_html( $title = null ) {
    if ( null === $title ) {
        $title = get_the_title();
    }
    return function_exists( 'opensiddur_title_marker_html' ) ? opensiddur_title_marker_html( $title ) : $title;
}

/** The 🆕 shown before the titles of posts less than 31 days old, kept out of bold the same way. */
function atahualpa_opensiddur_new_emoji() {
    return '<span class="os-title-marker">&#x1F195;</span> ';
}

// Enqueue custom styles
function enqueue_custom_styles() {
    wp_enqueue_style(
        'custom-styles', 
        get_stylesheet_directory_uri() . '/css/custom-styles.css', 
        array(), 
        '1.1.0' // Version number for cache-busting: raise it when the file changes
    );

    // Shared button styles (rest, hover, selected, focus) for the light and dark themes.
    $buttons_css = get_stylesheet_directory() . '/css/buttons.css';
    if ( file_exists( $buttons_css ) ) {
        wp_enqueue_style(
            'opensiddur-buttons',
            get_stylesheet_directory_uri() . '/css/buttons.css',
            array(),
            (string) filemtime( $buttons_css ) // changes whenever the file does
        );
    }
}
add_action('wp_enqueue_scripts', 'enqueue_custom_styles');

// Helper function to get sibling accounts by first and last name for Author pages.
function get_sibling_accounts($current_user_id) {
    // Get the current user's first and last name
    $current_user = get_userdata($current_user_id);
    $first_name = get_user_meta($current_user_id, 'first_name', true);
    $last_name = get_user_meta($current_user_id, 'last_name', true);

    if (!$first_name || !$last_name) {
        return []; // If either name is missing, return an empty array
    }

    // Query for users with the same first and last name
    $sibling_accounts = get_users([
        'meta_query' => [
            'relation' => 'AND',
            [
                'key'     => 'first_name',
                'value'   => $first_name,
                'compare' => '='
            ],
            [
                'key'     => 'last_name',
                'value'   => $last_name,
                'compare' => '='
            ]
        ],
        'exclude' => [$current_user_id] // Exclude the current user
    ]);

    return $sibling_accounts;
}

function get_sibling_accounts_with_roles($main_id) {
    $json_path = wp_upload_dir()['basedir'] . '/contributors_by_id.json';
    if (!file_exists($json_path)) {
        return [];
    }

    $data = json_decode(file_get_contents($json_path), true);
    if (!isset($data[$main_id])) {
        return [];
    }

    $main_entry = $data[$main_id];
    $sibling_ids = $main_entry['sibling_ids'] ?? [];

    // Include the main ID (in case we’re not on the original page)
    array_unshift($sibling_ids, $main_id); // Adds main ID to the front of the array

    $result = [];
    foreach ($sibling_ids as $id) {
        if (!isset($data[$id])) {
            continue;
        }

        $user = get_user_by('ID', $id);
        if (!$user) continue;

        $result[] = [
            'user' => $user,
            'role_label' => $data[$id]['role_label']
        ];
    }

    return $result;
}


//Helper function for the above with use in the author's template
function get_main_account_id($user_id) {
    $siblings = get_sibling_accounts_with_roles($user_id);
    foreach ($siblings as $entry) {
        if ($entry['role_label'] === null) {
            return $entry['user']->ID;
        }
    }
    return $user_id; // fallback if no null role_label found
}




function custom_fonts_stylesheet() {
    wp_enqueue_style('custom-fonts', get_stylesheet_directory_uri() . '/css/custom-fonts.css');
}
add_action('wp_enqueue_scripts', 'custom_fonts_stylesheet');
