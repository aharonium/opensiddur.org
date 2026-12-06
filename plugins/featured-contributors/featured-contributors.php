<?php
/*
 * Plugin Name: Featured Contributors
 * Description: A plugin to showcase project contributors with contributor or author user roles with a minimum number of posts.
 * Version: 1.3
 * Author: Aharon Varady
 * Author URI: https://github.com/aharonium/
 * Plugin URI: https://github.com/aharonium/opensiddur.org/plugins/featured-contributors
 * License: LGPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/lgpl-3.0.html
 * Requires PHP: 7.4
 * Requires at least: 5.2
 * Requires Plugins: opensiddur-site
 * Tested up to: 6.4
 * Tags: front page, contributors, authors, user avatars, shortcode, WordPress plugin
 * Text Domain: featured-contributors
 *
 * Note: This plugin relies on helper functions and JSON files from the Open Siddur Site Functions plugin (opensiddur-site).
 * Acknowledgment: Special thanks to ChatGPT by OpenAI for considerable assistance and technical guidance during this plugin's development process.
*/

// Enqueue plugin styles for avatars layout
function fc_enqueue_styles() {
    wp_register_style( 'fc-styles',  plugin_dir_url( __FILE__ ) . 'css/fc-styles.css', array(), '1.3' ); // version busts cached copies
    wp_enqueue_style( 'fc-styles' );
}
add_action('wp_enqueue_scripts', 'fc_enqueue_styles');


// Contributor records from contributors_by_id.json, keyed by user ID (read once per request).
function fc_load_contributors_json() {
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $data = [];
    $json_file = wp_upload_dir()['basedir'] . '/contributors_by_id.json';
    if (file_exists($json_file)) {
        $decoded = json_decode(file_get_contents($json_file), true);
        if (is_array($decoded)) {
            $data = $decoded;
        }
    }
    return $data;
}

/**
 * Records for the given user IDs, in the same shape as contributors_by_id.json.
 * Users missing from the JSON file (e.g. new since its last nightly rebuild)
 * get a record built from their WordPress profile. Used by the Custom Dates plugin.
 */
function fc_get_contributor_records(array $ids) {
    $data = fc_load_contributors_json();
    $records = [];
    foreach ($ids as $id) {
        $id = (int) $id;
        if (isset($data[$id])) {
            $records[] = $data[$id];
            continue;
        }
        $user = get_userdata($id);
        if (!$user) {
            continue;
        }
        $records[] = [
            'author_id' => $id,
            'display_name' => $user->display_name,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'avatar_url' => get_avatar_url($id),
            'profile_page_link' => home_url('/profile/' . $user->user_nicename),
        ];
    }
    return $records;
}

/**
 * HTML for a row of contributor thumbnails.
 *
 * $args:
 *   size         thumbnail width and height in pixels (default 100)
 *   show_names   print each name under its thumbnail (default true)
 *   counts       [user ID => number of resources], added to each tooltip
 *   show_counts  print the count, unlinked, after the name: "Name (3)" (default false)
 *   link         a callable taking a contributor record and returning the URL
 *                for its thumbnail and name (default: the profile page)
 *   selected     a user ID to mark as the current choice (class fc-selected)
 *   class        an extra class for the container
 */
function fc_render_contributors(array $contributors, array $args = []) {
    $args = array_merge([
        'size' => 100,
        'show_names' => true,
        'counts' => [],
        'show_counts' => false,
        'link' => null,
        'selected' => 0,
        'class' => '',
    ], $args);

    wp_enqueue_style('fc-styles');

    $size = (int) $args['size'];
    $classes = 'featured-contributors-container' . ($args['show_names'] ? '' : ' fc-no-names') . ($args['show_counts'] && $args['show_names'] ? ' fc-with-counts' : '') . ($args['class'] ? ' ' . $args['class'] : '');
    $style = $size !== 100 ? ' style="--fc-size: ' . $size . 'px;"' : '';

    $output = '<div class="' . esc_attr($classes) . '"' . $style . '>';
    foreach ($contributors as $contributor) {
        $id = (int) ($contributor['author_id'] ?? 0);
        $name = (string) ($contributor['display_name'] ?? '');
        $url = is_callable($args['link']) ? call_user_func($args['link'], $contributor) : ($contributor['profile_page_link'] ?? '');
        $count = isset($args['counts'][$id]) ? (int) $args['counts'][$id] : null;
        $tooltip = $name;
        if ($count !== null) {
            $tooltip .= ' — ' . sprintf(_n('%s resource', '%s resources', $count), number_format_i18n($count));
        }

        $avatar = '<img src="' . esc_url($contributor['avatar_url'] ?? '') . '" width="' . $size . '" height="' . $size . '" alt="' . esc_attr($name) . '" loading="lazy" />';
        $item_class = 'featured-contributor' . ($args['selected'] && $id === (int) $args['selected'] ? ' fc-selected' : '');

        $output .= '<div class="' . $item_class . '">';
        if ($args['show_counts'] && $args['show_names']) {
            // Thumbnail and name linked; the count after the name is plain text.
            $output .= '<a href="' . esc_url($url) . '" title="' . esc_attr($tooltip) . '">' . $avatar . '</a>';
            $output .= '<p><a href="' . esc_url($url) . '">' . esc_html($name) . '</a>';
            if ($count !== null) {
                $output .= ' <span class="fc-count">(' . esc_html(number_format_i18n($count)) . ')</span>';
            }
            $output .= '</p>';
        } else {
            $output .= '<a href="' . esc_url($url) . '" title="' . esc_attr($tooltip) . '">' . $avatar;
            if ($args['show_names']) {
                $output .= '<br><p>' . esc_html($name) . '</p>';
            }
            $output .= '</a>';
        }
        $output .= '</div>';
    }
    $output .= '</div>';

    return $output;
}


// Function to read and filter contributors from the JSON file
function get_featured_contributors($status, $min_posts, $weeks = 0, $limit = 10, $omit = '', $shuffle = false) {
    $contributors_data = fc_load_contributors_json();
    if (!$contributors_data) {
        return [];
    }

    $omit_ids = !empty($omit) ? array_map('intval', explode(',', $omit)) : [];
    $cutoff_date = ($weeks > 0) ? strtotime("-{$weeks} weeks") : null;

    // Filter contributors
    $filtered_contributors = array_filter($contributors_data, function($contributor) use ($status, $omit_ids, $min_posts, $cutoff_date) {
        if ($contributor['status'] !== $status) {
            return false;
        }
        if ($contributor['post_count'] < $min_posts) {
            return false;
        }
        if (in_array($contributor['author_id'], $omit_ids)) {
            return false;
        }
        if ($cutoff_date && isset($contributor['last_active'])) {
            $last_active_time = strtotime($contributor['last_active']);
            if ($last_active_time < $cutoff_date) {
                return false;
            }
        }
        return true;
    });

    $filtered_contributors = array_values($filtered_contributors);

    // If limit is less than available, pick a random subset
    if ($limit < count($filtered_contributors)) {
        $keys = array_rand($filtered_contributors, $limit);
        $selected = is_array($keys)
            ? array_map(fn($k) => $filtered_contributors[$k], $keys)
            : [$filtered_contributors[$keys]];
    } else {
        $selected = $filtered_contributors;
    }

    // Shuffle or sort display
    if ($shuffle) {
        shuffle($selected);
    } else {
        usort($selected, fn($a, $b) => strcasecmp($a['last_name'], $b['last_name']));
    }

    return $selected;
}


// Shortcode function to display contributors
function fc_display_contributors($atts) {
    // Default shortcode attributes
    $atts = shortcode_atts(array(
        'status' => 'active',          // 'active' or 'inactive'
        'min_posts' => 1,              // Minimum post count
        'weeks' => 0,                  // Optional activity window
        'limit' => 40,                 // Max contributors to show
        'omit' => '',                  // Comma-separated user IDs to omit
        'shuffle' => 'false'           // Whether to shuffle display order
    ), $atts);

    $shuffle = filter_var($atts['shuffle'], FILTER_VALIDATE_BOOLEAN);

    // Get contributors (selection logic happens inside based on limit)
    $contributors = get_featured_contributors(
        $atts['status'],
        $atts['min_posts'],
        $atts['weeks'],
        $atts['limit'],
        $atts['omit'],
        $shuffle // pass to internal shuffle logic
    );

    if (empty($contributors)) {
        return '<p>No contributors found.</p>';
    }

    return fc_render_contributors($contributors);
}

add_shortcode('featured_contributors', 'fc_display_contributors');
