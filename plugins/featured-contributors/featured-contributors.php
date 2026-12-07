<?php
/*
 * Plugin Name: Featured Contributors
 * Description: A plugin to showcase project contributors with contributor or author user roles with a minimum number of posts.
 * Version: 1.11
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
    wp_register_style( 'fc-styles',  plugin_dir_url( __FILE__ ) . 'css/fc-styles.css', array(), '1.11' ); // version busts cached copies
    wp_enqueue_style( 'fc-styles' );
    // Opens grouped thumbnails; enqueued only when a group is drawn.
    wp_register_script( 'fc-groups', plugin_dir_url( __FILE__ ) . 'js/fc-groups.js', array(), '1.11', array( 'in_footer' => true, 'strategy' => 'defer' ) );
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
 *   size            thumbnail width and height in pixels (default 100)
 *   show_names      print each name under its thumbnail (default true)
 *   counts          [user ID => number of resources], added to each tooltip
 *   show_counts     print the count, unlinked, after the name: "Name (3)" (default false)
 *   link            a callable taking a contributor record and returning the URL
 *                   for its thumbnail and name (default: the profile page)
 *   selected        a user ID to mark as the current choice (class fc-selected)
 *   group_siblings  show one person's accounts (records listing each other in
 *                   sibling_ids, e.g. "Name" and "Name (translations)") as one
 *                   thumbnail with a yellow ring, which opens into a thumbnail per
 *                   account on hover, tap or Enter and then stays open
 *                   (js/fc-groups.js). Without
 *                   JavaScript the accounts show separately. (default false)
 *   extra_ids       user IDs drawn but hidden until the container gets the class
 *                   fc-show-all (a person's group is hidden only if all its
 *                   accounts are); used for "and N more contributors"
 *   id              an id for the container
 *   after           HTML added inside the container after the thumbnails
 *   class           an extra class for the container
 */
function fc_render_contributors(array $contributors, array $args = []) {
    $args = array_merge([
        'size' => 100,
        'show_names' => true,
        'counts' => [],
        'show_counts' => false,
        'link' => null,
        'selected' => 0,
        'group_siblings' => false,
        'extra_ids' => [],
        'id' => '',
        'after' => '',
        'class' => '',
    ], $args);
    $extra = array_fill_keys(array_map('intval', (array) $args['extra_ids']), true);

    wp_enqueue_style('fc-styles');

    $size = (int) $args['size'];
    $classes = 'featured-contributors-container' . ($args['show_names'] ? '' : ' fc-no-names') . ($args['show_counts'] && $args['show_names'] ? ' fc-with-counts' : '') . ($args['class'] ? ' ' . $args['class'] : '');
    $style = $size !== 100 ? ' style="--fc-size: ' . $size . 'px;"' : '';

    $items = $args['group_siblings'] ? fc_group_siblings($contributors) : array_map(fn($c) => [$c], $contributors);

    $output = '<div' . ($args['id'] ? ' id="' . esc_attr($args['id']) . '"' : '') . ' class="' . esc_attr($classes) . '"' . $style . '>';
    foreach ($items as $members) {
        $item_args = $args;
        $item_args['item_extra'] = (bool) $extra;
        foreach ($members as $m) {
            if (!isset($extra[(int) ($m['author_id'] ?? 0)])) {
                $item_args['item_extra'] = false;
                break;
            }
        }
        $output .= count($members) > 1
            ? fc_render_contributor_group($members, $item_args)
            : fc_render_contributor_item($members[0], $item_args);
    }
    $output .= $args['after'];
    $output .= '</div>';

    return $output;
}

/**
 * Splits a list of records into items: a person's accounts that list each other
 * in sibling_ids become one item (in list order, placed where the first of them
 * stood); everyone else is an item of one.
 */
function fc_group_siblings(array $contributors) {
    $index_of = [];
    foreach ($contributors as $i => $c) {
        $index_of[(int) ($c['author_id'] ?? 0)] = $i;
    }

    // Connected accounts, by union-find over sibling_ids within this list.
    $parent = array_keys($contributors);
    $parent = array_combine($parent, $parent);
    $find = function ($i) use (&$parent, &$find) {
        return $parent[$i] === $i ? $i : ($parent[$i] = $find($parent[$i]));
    };
    foreach ($contributors as $i => $c) {
        foreach ((array) ($c['sibling_ids'] ?? []) as $sid) {
            if (isset($index_of[(int) $sid])) {
                $parent[$find($index_of[(int) $sid])] = $find($i);
            }
        }
    }

    $groups = [];
    foreach ($contributors as $i => $c) {
        $groups[$find($i)][] = $c;
    }
    // Within a person: the account without a role in brackets first (its photo
    // stands for the person), then the others by display name.
    foreach ($groups as &$members) {
        usort($members, function ($a, $b) {
            $a_role = fc_person_name($a['display_name'] ?? '') !== trim((string) ($a['display_name'] ?? ''));
            $b_role = fc_person_name($b['display_name'] ?? '') !== trim((string) ($b['display_name'] ?? ''));
            return ($a_role <=> $b_role) ?: strcasecmp((string) ($a['display_name'] ?? ''), (string) ($b['display_name'] ?? ''));
        });
    }
    unset($members);
    // Keep the list's order: each group sits where its first member stood.
    $items = [];
    $placed = [];
    foreach ($contributors as $i => $c) {
        $root = $find($i);
        if (!isset($placed[$root])) {
            $placed[$root] = true;
            $items[] = $groups[$root];
        }
    }
    return $items;
}

/** A display name without a trailing role in brackets: "Name (translations)" → "Name". */
function fc_person_name($display_name) {
    $name = trim(preg_replace('/\s*\([^)]*\)\s*$/', '', (string) $display_name));
    return $name !== '' ? $name : (string) $display_name;
}

function fc_count_text($n) {
    return sprintf(_n('%s resource', '%s resources', $n), number_format_i18n($n));
}

/** One contributor's thumbnail. */
function fc_render_contributor_item(array $contributor, array $args) {
    $size = (int) $args['size'];
    $id = (int) ($contributor['author_id'] ?? 0);
    $name = (string) ($contributor['display_name'] ?? '');
    $url = is_callable($args['link']) ? call_user_func($args['link'], $contributor) : ($contributor['profile_page_link'] ?? '');
    $count = isset($args['counts'][$id]) ? (int) $args['counts'][$id] : null;
    $tooltip = $name . ($count !== null ? ' — ' . fc_count_text($count) : '');

    $avatar = '<img src="' . esc_url($contributor['avatar_url'] ?? '') . '" width="' . $size . '" height="' . $size . '" alt="' . esc_attr($name) . '" loading="lazy" />';
    $item_class = 'featured-contributor' . ($args['selected'] && $id === (int) $args['selected'] ? ' fc-selected' : '') . (!empty($args['item_extra']) ? ' fc-extra' : '');

    $output = '<div class="' . $item_class . '">';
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

    return $output;
}

/**
 * One person with several accounts: a ringed thumbnail (the "face") that opens
 * a panel of the accounts' own thumbnails. The face is hidden and the accounts
 * shown in the row until js/fc-groups.js marks the group ready.
 */
function fc_render_contributor_group(array $members, array $args) {
    static $n = 0;
    $n++;
    $panel_id = 'fc-group-' . $n;

    wp_enqueue_script('fc-groups');

    $size = (int) $args['size'];
    $first = $members[0];
    $name = fc_person_name($first['display_name'] ?? '');

    $total = null;
    $selected = false;
    foreach ($members as $m) {
        $id = (int) ($m['author_id'] ?? 0);
        if (isset($args['counts'][$id])) {
            $total = (int) $total + (int) $args['counts'][$id];
        }
        if ($args['selected'] && $id === (int) $args['selected']) {
            $selected = true;
        }
    }

    $label = sprintf('%s: %s accounts%s. Show them.', $name, number_format_i18n(count($members)), $total !== null ? ', ' . fc_count_text($total) : '');

    $output = '<div class="featured-contributor fc-group' . ($selected ? ' fc-selected' : '') . (!empty($args['item_extra']) ? ' fc-extra' : '') . '">';
    $args['item_extra'] = false; // the group as a whole is hidden or shown

    // The face mirrors an ordinary thumbnail's markup (so names line up), with
    // the picture as the button that opens the group and the name linked like
    // the first account's.
    $url = is_callable($args['link']) ? call_user_func($args['link'], $first) : ($first['profile_page_link'] ?? '');
    $button = '<button type="button" class="fc-group-toggle" aria-expanded="false" aria-controls="' . $panel_id . '" title="' . esc_attr($label) . '">'
        . '<img src="' . esc_url($first['avatar_url'] ?? '') . '" width="' . $size . '" height="' . $size . '" alt="' . esc_attr($label) . '" loading="lazy" />'
        . '</button>';

    $output .= '<div class="fc-group-face">' . $button;
    if ($args['show_names']) {
        if ($args['show_counts']) {
            $output .= '<p><a href="' . esc_url($url) . '">' . esc_html($name) . '</a>';
            if ($total !== null) {
                $output .= ' <span class="fc-count">(' . esc_html(number_format_i18n($total)) . ')</span>';
            }
            $output .= '</p>';
        } else {
            $output .= '<br><a href="' . esc_url($url) . '"><p>' . esc_html($name) . '</p></a>';
        }
    }
    $output .= '</div>';

    $output .= '<div class="fc-group-members" id="' . $panel_id . '">';
    foreach ($members as $m) {
        $output .= fc_render_contributor_item($m, $args);
    }
    $output .= '</div>';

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
        'shuffle' => 'false',          // Whether to shuffle display order
        'group_siblings' => 'false'    // One ringed thumbnail per person with several accounts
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

    return fc_render_contributors($contributors, [
        'group_siblings' => filter_var($atts['group_siblings'], FILTER_VALIDATE_BOOLEAN),
    ]);
}

add_shortcode('featured_contributors', 'fc_display_contributors');
