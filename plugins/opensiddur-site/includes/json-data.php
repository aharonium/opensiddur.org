<?php
/**
 * Open Siddur Site Functions: Site JSON data files
 *
 * Builds wp-content/uploads/categories.json, contributors_by_id.json,
 * posts.json and tags.json (daily cron + admin download pages).
 * Read by: author-contributions, contributor-activity-heatmap,
 * creative-commons-generator, custom-contributors-index, custom-license-index,
 * featured-contributors.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Function to get category data with additional fields, including hierarchical ID
function get_category_data($category, $hierarchical_prefix = '') {
    $category_id = $category->term_id;
    $subcategories = get_categories(array('parent' => $category_id, 'hide_empty' => false));

    // Generate a hierarchical ID based on term order and the hierarchical prefix
    $term_order = (int) $category->term_order; // Correctly fetching term_order directly
    $hierarchical_id = $hierarchical_prefix ? "$hierarchical_prefix" : (string)$term_order;

    // Fetch only post IDs assigned directly to this category (exclude subcategories)
    $posts = get_posts(array(
        'numberposts' => -1,
        'post_status' => 'publish',
        'fields' => 'ids', // Only return post IDs
        'tax_query' => array(
            array(
                'taxonomy' => 'category',
                'field' => 'term_id',
                'terms' => $category_id,
                'include_children' => false, // Exclude posts from child categories
            ),
        ),
    ));

    // Debug log to verify post count and posts retrieved
    //if (defined('WP_DEBUG') && WP_DEBUG) {
      //  error_log("Generating data for Category ID {$category_id}: Found " . count($posts) . " posts.");
    //}

    // Determine the ancestor_set_id by checking parent categories for the special mark
    $ancestor_set_id = null;

    // Only assign ancestor_set_id if this is a terminal category (subcategory_count = 0)
/*    if (count($subcategories) === 0) {
        $parent_id = $category->parent;
        while ($parent_id) {
            $parent_category = get_category($parent_id);
            if (strpos($parent_category->name, '◆') !== false) {
                $ancestor_set_id = $parent_category->term_id;
                break;
            }
            $parent_id = $parent_category->parent; // Move up the hierarchy
        }
    }
*/

// Only assign ancestor_set_id if this is a terminal category (subcategory_count = 0)
if (count($subcategories) === 0) {
    $parent_id = $category->parent;
    while ($parent_id) {
        $parent_category = get_category($parent_id);

        if (
            $parent_category &&
            ! is_wp_error($parent_category) &&
            strpos((string) $parent_category->name, '◆') !== false
        ) {
            $ancestor_set_id = $parent_category->term_id;
            break;
        }

        $parent_id = $parent_category ? $parent_category->parent : 0;
    }
}
    
    
    return array(
        'name' => $category->name,
        'id' => $category_id,
        'stub' => $category->slug,
        'description' => $category->description,
        'featured_image' => get_category_image($category_id),
        'permalink' => get_category_link($category_id),
        'category_page_link' => home_url('/index.php?cat=' . $category_id),
        'subcategory_count' => count($subcategories),
        'subcategories' => wp_list_pluck($subcategories, 'term_id'),
        'parent_id' => $category->parent,
        'post_count' => count($posts),
        'post_ids' => $posts, // Now this contains only the post IDs
        'term_order' => $term_order, // Correctly fetching term_order directly from $category
        'hierarchical_id' => $hierarchical_id, // Add the hierarchical ID here
        'ancestor_set_id' => $ancestor_set_id, // Set to the marked ancestor ID, or null
    );
}

// Recursive function to gather categories by hierarchy and term order, without nesting
function gather_categories_hierarchically($parent_id = 0, &$categories_data = [], $hierarchical_prefix = '') {
    // Fetch categories with the specified parent and order by term_order
    $categories = get_categories(array(
        'parent' => $parent_id,
        'hide_empty' => false,
        'orderby' => 'term_order',
        'order' => 'ASC',
    ));

    foreach ($categories as $category) {
        // Build the hierarchical ID based on the current level's prefix and term_order
        $new_hierarchical_id = $hierarchical_prefix ? "$hierarchical_prefix." . $category->term_order : (string)$category->term_order;

        // Gather data for the current category using get_category_data
        $category_data = get_category_data($category, $new_hierarchical_id);
        
        // Add the category data to the list
        $categories_data[] = $category_data;

        // Recursively gather data for subcategories with the updated hierarchical ID prefix
        gather_categories_hierarchically($category->term_id, $categories_data, $new_hierarchical_id);
    }

    return $categories_data;
}

// Main function to generate categories.json with hierarchical ordering and flat structure
function generate_categories_json() {
    $categories_data = gather_categories_hierarchically();

    // Index categories by ID for easier access later
    $categories_by_id = [];
    foreach ($categories_data as $category) {
        $categories_by_id[$category['id']] = $category;
    }

    // Identify terminal categories
    $terminal_categories = array_filter($categories_data, function($cat) {
        return $cat['subcategory_count'] === 0;
    });

    // Build a map of stub base => list of category IDs (group by base slug)
    $stub_groups = [];
    $suffixes = ['readings', 'mahzorim', 'siddurim', 'seder', 'haggadot']; // Define suffixes

    foreach ($terminal_categories as $cat) {
        $stub = $cat['stub'];
        $base_stub = $stub;

        foreach ($suffixes as $suffix) {
            if (preg_match('/-' . preg_quote($suffix, '/') . '$/', $stub)) {
                $base_stub = preg_replace('/-' . preg_quote($suffix, '/') . '$/', '', $stub);
                break;
            }
        }

        $stub_groups[$base_stub][] = $cat['id'];
    }

    // Build a complementary ID map for each terminal category
    $complementary_map = [];
    foreach ($stub_groups as $base_stub => $ids) {
        foreach ($ids as $id) {
            $complementary_map[$id] = array_values(array_diff($ids, [$id]));
        }
    }

    // Assign complementary_cat_id back into categories_by_id
    foreach ($complementary_map as $id => $related_ids) {
        if (isset($categories_by_id[$id])) {
            $categories_by_id[$id]['complementary_cat_id'] = $related_ids;
        }
    }

    // For non-terminal categories, ensure complementary_cat_id is at least an empty array
    foreach ($categories_by_id as $id => &$cat) {
        if (!isset($cat['complementary_cat_id'])) {
            $cat['complementary_cat_id'] = [];
        }
    }
    unset($cat);

    // Final flat array of categories
    $categories_data = array_values($categories_by_id);

    // Write JSON with hash check
    $json_data = json_encode($categories_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $upload_dir = wp_upload_dir();
    $json_file_path = trailingslashit($upload_dir['basedir']) . 'categories.json';
    $hash_file_path = trailingslashit($upload_dir['basedir']) . 'categories_hash.txt';
    $current_hash = hash('sha256', $json_data);

    if (file_exists($hash_file_path)) {
        $saved_hash = file_get_contents($hash_file_path);
        if ($current_hash === $saved_hash) {
            return;
        }
    }

    file_put_contents($json_file_path, $json_data);
    file_put_contents($hash_file_path, $current_hash);
}


// Schedule the cron job to regenerate categories.json hourly

if (!wp_next_scheduled('generate_categories_json_cron')) {
    wp_schedule_event(time(), 'daily', 'generate_categories_json_cron');
}
// Hook the cron event to the function
add_action('generate_categories_json_cron', 'generate_categories_json');


// Admin page to manually regenerate and download the JSON file
add_action('admin_menu', 'export_categories_json_menu');

function export_categories_json_menu() {
    add_submenu_page(
        'edit.php', // Change to 'edit.php' or 'users.php' if it's in a different menu
        'Export Cats JSON', 
        'Export Cats JSON', 
        'manage_options', 
        'export-categories-json', 
        'export_categories_json_page'
    );
}

function export_categories_json_page() {
    // Get the upload directory path and the JSON file URL
    $upload_dir = wp_upload_dir();
    $json_file_path = trailingslashit($upload_dir['basedir']) . 'categories.json';
    $json_file_url = trailingslashit($upload_dir['baseurl']) . 'categories.json';

    // Check if the "regenerate" action was requested and handle regeneration
    if (isset($_POST['regenerate_json'])) {
        generate_categories_json(); // Manually regenerate the JSON file
        echo '<div class="notice notice-success is-dismissible"><p>Categories JSON file regenerated successfully.</p></div>';
    }

    // Display the admin page content with regenerate and download buttons
    echo '<div class="wrap">';
    echo '<h1>Export Categories JSON</h1>';
    echo '<p>Click the button below to download the latest categories JSON file, or regenerate it if needed.</p>';
    
    // Regenerate JSON button
    echo '<form method="POST" style="margin-bottom: 10px;">';
    echo '<input type="hidden" name="regenerate_json" value="1">';
    echo '<button type="submit" class="button button-secondary">Regenerate JSON</button>';
    echo '</form>';
    
    // Download JSON button
    if (file_exists($json_file_path)) {
        echo '<a href="' . esc_url($json_file_url) . '" class="button button-primary" download>Download JSON</a>';
    } else {
        echo '<p><em>JSON file not found. Please regenerate the file first.</em></p>';
    }

    echo '</div>';
}



// Natural order sorting for hierarchical IDs
function sort_hierarchical_ids_naturally($a, $b) {
    $a_parts = array_map('intval', explode('.', $a['hierarchical_id']));
    $b_parts = array_map('intval', explode('.', $b['hierarchical_id']));
    
    $max_depth = max(count($a_parts), count($b_parts));
    for ($i = 0; $i < $max_depth; $i++) {
        $a_value = $a_parts[$i] ?? 0; // Default to 0 if no value exists at this depth
        $b_value = $b_parts[$i] ?? 0;
        if ($a_value !== $b_value) {
            return $a_value <=> $b_value; // Compare numerically
        }
    }
    return 0; // Equal if all parts match
}

// Retrieve all post IDs where the user is involved (primary author or co-author).
function get_all_user_post_ids($user_id) {
    // Perform the query for all posts by the user.
    $query = new WP_Query(array(
        'author' => $user_id,
        'post_type' => 'post',
        'post_status' => 'publish',
        'posts_per_page' => -1, // Retrieve all posts
        'fields' => 'ids',      // Return only post IDs
    ));

    // If posts are found, return the post IDs.
    return $query->posts;
}


function export_contributors_by_id_json() {
    $authors = get_users(array(
        'role__in' => array('contributor', 'author'),
    ));

    $authors_temp = [];
    $base_name_map = [];

    foreach ($authors as $author) {
        //$first_name = trim(strtolower($author->first_name));
        //$last_name = trim(strtolower($author->last_name));
        $first_name = trim(strtolower((string) ($author->first_name ?? '')));
        $last_name  = trim(strtolower((string) ($author->last_name ?? '')));

        $base_name = $first_name . ' ' . $last_name;

        $authors_temp[] = [
            'author' => $author,
            'base_name' => $base_name
        ];

        if (!isset($base_name_map[$base_name])) {
            $base_name_map[$base_name] = [];
        }
        $base_name_map[$base_name][] = $author->ID;
    }

    $authors_data = [];

    foreach ($authors_temp as $entry) {
        $author = $entry['author'];
        $base_name = $entry['base_name'];
        $author_id = $author->ID;

        $status = in_array('contributor', $author->roles) ? 'active' :
                  (in_array('author', $author->roles) ? 'inactive' : '');

        $display_name = (string) ($author->display_name ?? '');
        //$display_name = $author->display_name;
        $role_label = null;

        // Extract role label from parentheses in display_name
        if (preg_match('/\(([^)]+)\)\s*$/', $display_name, $matches)) {
            $role_label = trim($matches[1]);
        }

        $post_count = count_user_posts($author_id);
        if ($post_count < 1) {
            continue;
        }
        $post_ids = get_all_user_post_ids($author_id);
        $avatar_url = get_avatar_url($author_id);
        $description = get_user_meta($author_id, 'description', true);
        $birth_date = get_user_meta($author_id, 'birth_date', true);
        $death_date = get_user_meta($author_id, 'death_date', true);
        $website = $author->user_url;
        $author_slug = $author->user_nicename;
        $profile_page_link = home_url('/profile/' . $author_slug);

        $last_active = null;
        if (!empty($post_ids)) {
            $dates = array_map(function($pid) {
                return get_post_field('post_date', $pid);
            }, $post_ids);
            rsort($dates);
            $last_active = $dates[0] ?? null;
        }

        $sibling_ids = array_values(array_filter($base_name_map[$base_name], function($id) use ($author_id) {
            return $id !== $author_id;
        }));

        $authors_data[$author_id] = array(
            'display_name' => $display_name,
            'first_name' => $author->first_name,
            'last_name' => $author->last_name,
            'base_name' => $base_name,
            'post_count' => $post_count,
            'post_ids' => $post_ids,
            'avatar_url' => $avatar_url,
            'description' => $description,
            'birth_date' => $birth_date,
            'death_date' => $death_date,
            'website' => $website,
            'author_slug' => $author_slug,
            'author_id' => $author_id,
            'profile_page_link' => $profile_page_link,
            'status' => $status,
            // Organizations and publications also have the role "subscriber"
            'type' => in_array('subscriber', $author->roles, true) ? 'organization' : 'person',
            'last_active' => $last_active,
            'role_label' => $role_label,
            'sibling_ids' => $sibling_ids,
        );
    }

    ksort($authors_data); // Optional: sort by author ID for predictability

    $upload_dir = wp_upload_dir();
    $json_file_path = trailingslashit($upload_dir['basedir']) . 'contributors_by_id.json';
    $hash_file_path = trailingslashit($upload_dir['basedir']) . 'contributors_by_id_hash.txt';

    $json_data = json_encode($authors_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $current_hash = hash('sha256', $json_data);

    if (file_exists($hash_file_path)) {
        $saved_hash = file_get_contents($hash_file_path);
        if ($current_hash === $saved_hash) {
            return; // Skip regeneration
        }
    }

    file_put_contents($json_file_path, $json_data);
    file_put_contents($hash_file_path, $current_hash);
    
    // Clear cached shortcode output
    delete_transient('cci_rendered_index_html');    
}

// Schedule the cron job for generating contributors_by_id.json to run hourly

if (!wp_next_scheduled('generate_contributors_by_id_json')) {
    wp_schedule_event(time(), 'daily', 'generate_contributors_by_id_json');
}
// Hook to the cron job
add_action('generate_contributors_by_id_json', 'export_contributors_by_id_json');


// Add Export Contributors by ID JSON to the Users submenu
function export_contributors_by_id_json_menu() {
    add_submenu_page(
        'users.php', 
        'Export Contributors JSON', 
        'Export Contributors JSON', 
        'manage_options', 
        'download-contributors-by-id-json', 
        'download_contributors_by_id_json_page'
    );
}
add_action('admin_menu', 'export_contributors_by_id_json_menu');

// Create the download page
function download_contributors_by_id_json_page() {
    $upload_dir = wp_upload_dir();
    $json_file_url = trailingslashit($upload_dir['baseurl']) . 'contributors_by_id.json';

    if (isset($_POST['regenerate_contributors_by_id_json'])) {
        export_contributors_by_id_json();
        echo '<div class="notice notice-success is-dismissible"><p>contributors_by_id.json regenerated successfully.</p></div>';
    }

    echo '<div class="wrap">';
    echo '<h1>Contributors by ID JSON</h1>';
    echo '<p>This JSON file is keyed by author ID for improved plugin performance and key-based access.</p>';
    
    // Regenerate JSON button
    echo '<form method="POST" style="margin-bottom: 10px;">';
    echo '<input type="hidden" name="regenerate_contributors_by_id_json" value="1">';
    echo '<button type="submit" class="button button-secondary">Regenerate JSON</button>';
    echo '</form>';

    // Download JSON button
    echo '<a href="' . esc_url($json_file_url) . '" class="button button-primary" download>Download JSON</a>';
    echo '</div>';
}


// Generate Posts JSON
function generate_posts_json() {
    $args = [
        'post_type' => 'post',
        'post_status' => 'publish',
        'posts_per_page' => -1,
    ];

    $query = new WP_Query($args);
    $posts = $query->posts;
    $posts_data = [];

    foreach ($posts as $post) {
        setup_postdata($post);
        $post_id = $post->ID;

        // Get authors
        $authors = [];
        if (function_exists('get_coauthors')) {
            $coauthors = get_coauthors($post_id);
        } else {
            $coauthors = [get_userdata($post->post_author)];
        }

        foreach ($coauthors as $author) {
            $roles = $author->roles;
            if (array_intersect($roles, ['author', 'contributor', 'subscriber'])) {
                $authors[] = $author->display_name . ' (' . $author->ID . ')';
            }
        }

        // Get categories
        $categories = [];
        $category_objects = get_the_category($post_id);
        foreach ($category_objects as $cat) {
            $categories[] = $cat->name . ' (' . $cat->term_id . ')';
        }

        // Get tags
        $tags = [];
        $tag_objects = get_the_tags($post_id);
        if (!empty($tag_objects)) {
            foreach ($tag_objects as $tag) {
                $tags[] = $tag->name . ' (' . $tag->term_id . ')';
            }
        }

        // Get languages and scripts
        $languages_raw = get_post_meta($post_id, 'languages_meta', true);
        $scripts_raw = get_post_meta($post_id, 'scripts_meta', true);
        $languages_decoded = is_string($languages_raw) ? json_decode($languages_raw, true) : [];
        $scripts_decoded = is_string($scripts_raw) ? json_decode($scripts_raw, true) : [];

        $languages = [];
        if (is_array($languages_decoded)) {
            foreach ($languages_decoded as $lang) {
                if (!empty($lang['name']) && !empty($lang['code']) && !empty($lang['standard'])) {
                    $languages[] = $lang['standard'] . ': ' . $lang['code'] . ' (' . $lang['name'] . ')';
                }
            }
        }

        $scripts = [];
        if (is_array($scripts_decoded)) {
            foreach ($scripts_decoded as $script) {
                if (!empty($script['name']) && !empty($script['code']) && !empty($script['standard'])) {
                    $scripts[] = $script['standard'] . ': ' . $script['code'] . ' (' . $script['name'] . ')';
                }
            }
        }

        // Use post_id as the key
        $posts_data[$post_id] = [
            'post_title' => get_the_title($post_id),
            'post_date' => get_the_date('Y-m-d', $post_id),
            'last_modified' => get_the_modified_date('Y-m-d', $post_id),
            'authors' => $authors,
            'categories' => $categories,
            'tags' => $tags,
            'date_src_start' => get_post_meta($post_id, 'date_src_start', true),
            'date_src_end' => get_post_meta($post_id, 'date_src_end', true),
            'date_trans_start' => get_post_meta($post_id, 'date_trans_start', true),
            'date_trans_end' => get_post_meta($post_id, 'date_trans_end', true),
            'open_content_license' => get_post_meta($post_id, 'open_content_license', true),
            'resource_type' => opensiddur_resource_type_export($post_id),
            // publication_year and publication_country (ACF) are left out until
            // those fields are finished; the country field's default is misleading.
            'languages' => $languages,
            'scripts' => $scripts,
            'post_slug' => $post->post_name,
            'source_link' => home_url('/?p=' . $post_id),
            'permalink' => get_permalink($post_id)
        ];
    }

    wp_reset_postdata();

    $json_data = json_encode($posts_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    $upload_dir = wp_upload_dir();
    $json_file_path = trailingslashit($upload_dir['basedir']) . 'posts.json';
    $hash_file_path = trailingslashit($upload_dir['basedir']) . 'posts_hash.txt';

    $current_hash = hash('sha256', $json_data);
    $saved_hash = file_exists($hash_file_path) ? file_get_contents($hash_file_path) : '';

    if ($current_hash !== $saved_hash) {
        file_put_contents($json_file_path, $json_data);
        file_put_contents($hash_file_path, $current_hash);
    }
}

// Schedule the cron job to regenerate posts.json daily

add_action('init', function() {
    if (!wp_next_scheduled('generate_posts_json_cron')) {
        wp_schedule_event(time(), 'daily', 'generate_posts_json_cron');
    }
});
// Hook the cron event to the function
add_action('generate_posts_json_cron', 'generate_posts_json');


add_action('admin_menu', 'export_posts_json_menu');
function export_posts_json_menu() {
    add_submenu_page(
        'edit.php',
        'Export Posts JSON',
        'Export Posts JSON',
        'manage_options',
        'export-posts-json',
        'export_posts_json_page'
    );
}

function export_posts_json_page() {
    $upload_dir = wp_upload_dir();
    $json_file_path = trailingslashit($upload_dir['basedir']) . 'posts.json';
    $json_file_url = trailingslashit($upload_dir['baseurl']) . 'posts.json';

    if (isset($_POST['regenerate_json'])) {
        generate_posts_json();
        echo '<div class="notice notice-success is-dismissible"><p>Posts JSON file regenerated successfully.</p></div>';
    }

    echo '<div class="wrap">';
    echo '<h1>Export Posts JSON</h1>';
    echo '<form method="POST"><input type="hidden" name="regenerate_json" value="1">';
    echo '<button type="submit" class="button button-secondary">Regenerate JSON</button></form>';

    if (file_exists($json_file_path)) {
        echo '<a href="' . esc_url($json_file_url) . '" class="button button-primary" download>Download JSON</a>';
    } else {
        echo '<p><em>JSON file not found. Please regenerate the file first.</em></p>';
    }

    echo '</div>';
}


// Add "Export Tags JSON" submenu under Posts
add_action('admin_menu', function () {
    add_submenu_page(
        'edit.php',
        'Export Tags JSON',
        'Export Tags JSON',
        'manage_options',
        'export-tags-json',
        'export_tags_json_page'
    );
});

// Callback to export the tags JSON
function export_tags_json_page() {
    $upload_dir = wp_upload_dir();
    $json_file_path = trailingslashit($upload_dir['basedir']) . 'tags.json';
    $json_file_url = trailingslashit($upload_dir['baseurl']) . 'tags.json';

    if (isset($_POST['regenerate_json'])) {
        generate_tags_json();
        echo '<div class="notice notice-success is-dismissible"><p>Tags JSON file regenerated successfully.</p></div>';
    }

    echo '<div class="wrap">';
    echo '<h1>Export Tags JSON</h1>';
    echo '<form method="POST"><input type="hidden" name="regenerate_json" value="1">';
    echo '<button type="submit" class="button button-secondary">Regenerate JSON</button></form>';

    if (file_exists($json_file_path)) {
        echo '<a href="' . esc_url($json_file_url) . '" class="button button-primary" download>Download Tags JSON</a>';
    } else {
        echo '<p><em>JSON file not found. Please regenerate the file first.</em></p>';
    }

    echo '</div>';
}


// Function to generate the tags.json file
function generate_tags_json() {
    $tags = get_tags(['hide_empty' => false]);
    $tags_data = [];

    foreach ($tags as $tag) {
        $post_ids = get_objects_in_term($tag->term_id, 'post_tag');

        $tags_data[] = [
            'tag_id' => $tag->term_id,
            'tag_name' => $tag->name,
            'tag_slug' => $tag->slug,
            'post_ids' => $post_ids,
        ];
    }

    // Always in the same order, so that a backup shows only what really changed
    usort($tags_data, function ($a, $b) {
        return (int) $a['tag_id'] <=> (int) $b['tag_id'];
    });

    $json_data = json_encode($tags_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

    $upload_dir = wp_upload_dir();
    $json_file_path = trailingslashit($upload_dir['basedir']) . 'tags.json';

    return file_put_contents($json_file_path, $json_data) !== false ?: 'Failed to write file.';
}

// Schedule the cron job to regenerate tags.json daily

add_action('init', function() {
    if (!wp_next_scheduled('generate_tags_json_cron')) {
        wp_schedule_event(time(), 'daily', 'generate_tags_json_cron');
    }
});
// Hook the cron event to the function
add_action('generate_tags_json_cron', 'generate_tags_json');
