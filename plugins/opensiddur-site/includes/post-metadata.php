<?php
/**
 * Open Siddur Site Functions: Post date metadata
 *
 * Year range admin column and the date_src_..._year and date_trans_..._year fields saved
 * with each post (read by creative-commons-generator).
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
function display_sorted_posts() {
    global $wpdb;

    // Query posts and their custom fields
    $posts = $wpdb->get_results("
        SELECT 
            p.ID as post_id,
            p.menu_order,
            p.post_title,
            m1.meta_value as date_src_start,
            m2.meta_value as date_src_end,
            m3.meta_value as date_trans_start,
            m4.meta_value as date_trans_end
        FROM 
            {$wpdb->posts} p
        LEFT JOIN {$wpdb->postmeta} m1 ON p.ID = m1.post_id AND m1.meta_key = 'date_src_start'
        LEFT JOIN {$wpdb->postmeta} m2 ON p.ID = m2.post_id AND m2.meta_key = 'date_src_end'
        LEFT JOIN {$wpdb->postmeta} m3 ON p.ID = m3.post_id AND m3.meta_key = 'date_trans_start'
        LEFT JOIN {$wpdb->postmeta} m4 ON p.ID = m4.post_id AND m4.meta_key = 'date_trans_end'
        WHERE 
            p.post_status = 'publish'
        ORDER BY 
            CAST(SUBSTRING(m1.meta_value, 1, 4) AS SIGNED) DESC, -- Year of date_src_start
            CAST(SUBSTRING(m1.meta_value, 6, 2) AS SIGNED) DESC, -- Month of date_src_start
            CAST(SUBSTRING(m1.meta_value, 9, 2) AS SIGNED) DESC, -- Day of date_src_start
            p.post_title DESC,                                   -- Post title (descending)
            CAST(SUBSTRING(m3.meta_value, 1, 4) AS SIGNED) DESC, -- Year of date_trans_start
            CAST(SUBSTRING(m3.meta_value, 6, 2) AS SIGNED) DESC, -- Month of date_trans_start
            CAST(SUBSTRING(m3.meta_value, 9, 2) AS SIGNED) DESC  -- Day of date_trans_start
    ");

    if (!$posts) {
        echo '<p>No posts found.</p>';
        return;
    }

    // Display results
    echo '<table border="1" cellpadding="5" cellspacing="0">';
    echo '<thead>
        <tr>
            <th>Post ID</th>
            <th>Menu Order</th>
            <th>Post Title</th>
            <th>Date Src Start</th>
            <th>Date Src End</th>
            <th>Date Trans Start</th>
            <th>Date Trans End</th>
        </tr>
    </thead>';
    echo '<tbody>';

    foreach ($posts as $post) {
        echo '<tr>';
        echo '<td>' . esc_html($post->post_id) . '</td>';
        echo '<td>' . esc_html($post->menu_order) . '</td>';
        echo '<td>' . esc_html($post->post_title) . '</td>';
        echo '<td>' . esc_html($post->date_src_start) . '</td>';
        echo '<td>' . esc_html($post->date_src_end) . '</td>';
        echo '<td>' . esc_html($post->date_trans_start) . '</td>';
        echo '<td>' . esc_html($post->date_trans_end) . '</td>';
        echo '</tr>';
    }

    echo '</tbody>';
    echo '</table>';
}

// Hook this function to a shortcode for testing
add_shortcode('display_sorted_posts', 'display_sorted_posts');
*/


// Add custom column to the Posts admin page
add_filter('manage_posts_columns', 'add_year_range_column');
function add_year_range_column($columns) {
    $columns['year_range'] = __('Year Range', 'textdomain');
    return $columns;
}

// Populate the custom column with data, including date_trans range
add_action('manage_posts_custom_column', 'populate_year_range_with_trans_column', 10, 2);
function populate_year_range_with_trans_column($column_name, $post_id) {
    if ($column_name === 'year_range') {
        // Get date_src and date_trans fields
        $date_src_start = get_post_meta($post_id, 'date_src_start', true);
        $date_src_end = get_post_meta($post_id, 'date_src_end', true);
        $date_trans_start = get_post_meta($post_id, 'date_trans_start', true);
        $date_trans_end = get_post_meta($post_id, 'date_trans_end', true);

        // Extract years
        $src_start_year = extract_year($date_src_start);
        $src_end_year = extract_year($date_src_end);
        $trans_start_year = extract_year($date_trans_start);
        $trans_end_year = extract_year($date_trans_end);

        // Format the date_src range
        $output = '';
        if ($src_start_year && $src_end_year) {
            $output = ($src_start_year === $src_end_year) ? $src_start_year : "$src_start_year – $src_end_year";
        } elseif ($src_start_year) {
            $output = $src_start_year;
        } else {
            $output = __('N/A', 'textdomain');
        }

        // Format the date_trans range
        $trans_output = '';
        if ($trans_start_year && $trans_end_year) {
            $trans_output = ($trans_start_year === $trans_end_year) ? $trans_start_year : "$trans_start_year – $trans_end_year";
        } elseif ($trans_start_year) {
            $trans_output = $trans_start_year;
        }

        // Append the trans range in parentheses if available
        if (!empty($trans_output)) {
            $output .= " ($trans_output)";
        }

        echo esc_html($output);
    }
}

// Helper function to extract the year from a date
function extract_year($date) {
    if (preg_match('/^(-?\d+)-/', $date, $matches)) {
        $year = $matches[1];

        // Replace dash with Unicode minus sign for BCE years
        return $year[0] === '-' ? '−' . substr($year, 1) : $year;
    }
    return ''; // Return empty string if no match
}


function update_year_fields_on_save( $post_id ) {
    // Only update for posts (not pages or other post types)
    if ( get_post_type( $post_id ) !== 'post' ) {
        return;
    }

    // Avoid autosave and revision updates
    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    // Ensure user has permission to edit post
    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    // Extract the year values from the full date fields
    $date_src_start = get_post_meta( $post_id, 'date_src_start', true );
    $date_src_end = get_post_meta( $post_id, 'date_src_end', true );
    $date_trans_start = get_post_meta( $post_id, 'date_trans_start', true );
    $date_trans_end = get_post_meta( $post_id, 'date_trans_end', true );

    // Helper function to extract year from date
    $extract_year = function( $date ) {
        if ( $date && preg_match( '/^-?\d{4}/', $date, $match ) ) {
            return (int) $match[0];
        }
        return null;
    };

    // Update the year fields based on extracted values
    update_post_meta( $post_id, 'date_src_start_year', $extract_year( $date_src_start ) );
    update_post_meta( $post_id, 'date_src_end_year', $extract_year( $date_src_end ) );
    update_post_meta( $post_id, 'date_trans_start_year', $extract_year( $date_trans_start ) );
    update_post_meta( $post_id, 'date_trans_end_year', $extract_year( $date_trans_end ) );
}
add_action( 'save_post', 'update_year_fields_on_save' );
