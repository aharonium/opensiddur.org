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




function os_get_adjacent_date($start, $end) {
    global $wpdb;

    $prev_post = $wpdb->get_row($wpdb->prepare("
        SELECT post_date
        FROM $wpdb->posts
        WHERE post_type = 'post'
          AND post_status = 'publish'
          AND post_date < %s
        ORDER BY post_date DESC
        LIMIT 1
    ", $start));

    $next_post = $wpdb->get_row($wpdb->prepare("
        SELECT post_date
        FROM $wpdb->posts
        WHERE post_type = 'post'
          AND post_status = 'publish'
          AND post_date >= %s
        ORDER BY post_date ASC
        LIMIT 1
    ", $end));

    return [
        'prev_ts' => $prev_post ? strtotime($prev_post->post_date) : null,
        'next_ts' => $next_post ? strtotime($next_post->post_date) : null,
    ];
}

function os_get_adjacent_month_links() {

    if (!is_month()) return ['previous' => '', 'next' => ''];

    $year  = (int) get_query_var('year');
    $month = (int) get_query_var('monthnum');

    $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);

    $next_month = $month === 12 ? 1 : $month + 1;
    $next_year  = $month === 12 ? $year + 1 : $year;
    $end = sprintf('%04d-%02d-01 00:00:00', $next_year, $next_month);

    $adj = os_get_adjacent_date($start, $end);

    return [
        'previous' => $adj['prev_ts']
            ? '&#x1F844; (Previous month) :: <a href="' . esc_url(get_month_link(date('Y', $adj['prev_ts']), date('n', $adj['prev_ts']))) . '" class="prev-month">&#x1F4C5; ' . date_i18n('F Y', $adj['prev_ts']) . '</a>'
            : '',
        'next' => $adj['next_ts']
            ? '<a href="' . esc_url(get_month_link(date('Y', $adj['next_ts']), date('n', $adj['next_ts']))) . '" class="next-month">&#x1F4C5; ' . date_i18n('F Y', $adj['next_ts']) . '</a> :: (Next month) &#x1F846;'
            : '',
    ];
}

function os_get_adjacent_year_links() {

    if (!is_year()) return ['previous' => '', 'next' => ''];

    $year = (int) get_query_var('year');

    $start = "$year-01-01 00:00:00";
    $end   = ($year + 1) . "-01-01 00:00:00";

    $adj = os_get_adjacent_date($start, $end);

    return [
        'previous' => $adj['prev_ts']
            ? '&#x1F844; (Previous year) :: <a href="' . esc_url(get_year_link(date('Y', $adj['prev_ts']))) . '" class="prev-year">&#x1F4C5; ' . date('Y', $adj['prev_ts']) . '</a>'
            : '',
        'next' => $adj['next_ts']
            ? '<a href="' . esc_url(get_year_link(date('Y', $adj['next_ts']))) . '" class="next-year">&#x1F4C5; ' . date('Y', $adj['next_ts']) . '</a> :: (Next year) &#x1F846;'
            : '',
    ];
}

function os_get_adjacent_day_links() {

    if (!is_day()) return ['previous' => '', 'next' => ''];

    $year  = (int) get_query_var('year');
    $month = (int) get_query_var('monthnum');
    $day   = (int) get_query_var('day');

    $start = sprintf('%04d-%02d-%02d 00:00:00', $year, $month, $day);

    $end_ts = strtotime('+1 day', strtotime($start));
    $end = date('Y-m-d H:i:s', $end_ts);

    $adj = os_get_adjacent_date($start, $end);

    return [
        'previous' => $adj['prev_ts']
            ? '&#x1F844; (Previous day) :: <a href="' . esc_url(get_day_link(date('Y', $adj['prev_ts']), date('n', $adj['prev_ts']), date('j', $adj['prev_ts']))) . '" class="prev-day">&#x1F4C5; ' . date_i18n('j F Y', $adj['prev_ts']) . '</a>'
            : '',
        'next' => $adj['next_ts']
            ? '<a href="' . esc_url(get_day_link(date('Y', $adj['next_ts']), date('n', $adj['next_ts']), date('j', $adj['next_ts']))) . '" class="next-day">&#x1F4C5; ' . date_i18n('j F Y', $adj['next_ts']) . '</a> :: (Next day) &#x1F846;'
            : '',
    ];
}


function os_get_year_month_links($year) {
    global $wpdb;

    $months = $wpdb->get_col($wpdb->prepare("
        SELECT DISTINCT MONTH(post_date)
        FROM $wpdb->posts
        WHERE post_type = 'post'
          AND post_status = 'publish'
          AND YEAR(post_date) = %d
        ORDER BY post_date ASC
    ", $year));

    if (!$months) return '';

    $output = '<div class="year-month-links" style="margin-top:10px;">';

    foreach ($months as $m) {
        $month_name = date_i18n('F', mktime(0, 0, 0, $m, 1, $year));
        $link = get_month_link($year, $m);

        $output .= '<a href="' . esc_url($link) . '" class="year-month-link">' 
                . esc_html($month_name) 
                . '</a>&nbsp;&nbsp;';
    }

    $output .= '</div>';

    return $output;
}


function os_get_month_day_links($year, $month) {
    global $wpdb;

    $days = $wpdb->get_col($wpdb->prepare("
        SELECT DISTINCT DAY(post_date)
        FROM $wpdb->posts
        WHERE post_type = 'post'
          AND post_status = 'publish'
          AND YEAR(post_date) = %d
          AND MONTH(post_date) = %d
        ORDER BY post_date ASC
    ", $year, $month));

    if (!$days) return '';

    $days_with_posts = array_map('intval', $days);

    $first_day_timestamp = mktime(0, 0, 0, $month, 1, $year);

    // Sunday = 0, Monday = 1 ... Saturday = 6
    $starting_weekday = date('w', $first_day_timestamp);

    $days_in_month = cal_days_in_month(
        CAL_GREGORIAN,
        $month,
        $year
    );


    $output = '<div class="month-calendar" style="
        display:grid;
        grid-template-columns:repeat(7, 1fr);
        gap:5px;
        margin-top:10px;
        max-width:400px;
    ">';


    // Weekday headings
    foreach (['Sun','Mon','Tue','Wed','Thu','Fri','Sat'] as $weekday) {

        $output .= '<div style="
            text-align:center;
            font-weight:bold;
            font-size:0.9em;
        ">'
        . esc_html($weekday)
        . '</div>';
    }


    // Blank cells before month begins
    for ($i = 0; $i < $starting_weekday; $i++) {

        $output .= '<div></div>';
    }


    // Days
    for ($day = 1; $day <= $days_in_month; $day++) {

        $timestamp = mktime(
            0,
            0,
            0,
            $month,
            $day,
            $year
        );


        if (in_array($day, $days_with_posts)) {

            $link = get_day_link(
                $year,
                $month,
                $day
            );

            $output .= '<div style="
                text-align:center;
                font-weight:bold;
            ">';

            $output .= '<a href="' 
                . esc_url($link)
                . '" class="month-day-link">'
                . esc_html($day)
                . '</a>';

            $output .= '</div>';

        } else {

            $output .= '<div style="
                text-align:center;
                opacity:0.35;
            ">'
            . esc_html($day)
            . '</div>';
        }


    }


    // Fill final row
    $last_day_weekday = date(
        'w',
        mktime(0,0,0,$month,$days_in_month,$year)
    );

    for ($i = $last_day_weekday + 1; $i <= 6; $i++) {

        $output .= '<div></div>';
    }


    $output .= '</div>';

    return $output;
}




// Enqueue custom styles
function enqueue_custom_styles() {
    wp_enqueue_style(
        'custom-styles', 
        get_stylesheet_directory_uri() . '/css/custom-styles.css', 
        array(), 
        '1.0.0' // Version number for cache-busting
    );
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
