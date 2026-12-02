<?php
/**
 * Open Siddur Site Functions: User categories and tags
 *
 * Taxonomies for users, the profile fields that edit them, and their admin menus.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

//Extending User data to include categories and tags


// Register User Categories
function register_user_categories() {
    register_taxonomy(
        'user_category',
        'user',
        array(
            'public' => true,
            'labels' => array(
                'name' => 'User Categories',
                'singular_name' => 'User Category',
                'search_items' => 'Search User Categories',
                'all_items' => 'All User Categories',
                'edit_item' => 'Edit User Category',
                'update_item' => 'Update User Category',
                'add_new_item' => 'Add New User Category',
                'new_item_name' => 'New User Category Name',
                'menu_name' => 'User Categories',
            ),
            'rewrite' => array('slug' => 'user_category'),
        )
    );
}
add_action('init', 'register_user_categories');

// Register User Tags
function register_user_tags() {
    register_taxonomy(
        'user_tag',
        'user',
        array(
            'public' => true,
            'labels' => array(
                'name' => 'User Tags',
                'singular_name' => 'User Tag',
                'search_items' => 'Search User Tags',
                'all_items' => 'All User Tags',
                'edit_item' => 'Edit User Tag',
                'update_item' => 'Update User Tag',
                'add_new_item' => 'Add New User Tag',
                'new_item_name' => 'New User Tag Name',
                'menu_name' => 'User Tags',
            ),
            'rewrite' => array('slug' => 'user_tag'),
        )
    );
}
add_action('init', 'register_user_tags');

// Add user categories and tags to user profile
function add_user_taxonomies_to_profile($user) {
    // Get user categories and tags
    $user_categories = wp_get_object_terms($user->ID, 'user_category', array('fields' => 'names'));
    $user_tags = wp_get_object_terms($user->ID, 'user_tag', array('fields' => 'names'));

    ?>
    <h3>User Categories and Tags</h3>

    <table class="form-table">
        <tr>
            <th><label for="user_categories">User Categories</label></th>
            <td>
                <?php
                // Display user categories as checkboxes
                $categories = get_terms('user_category', array('hide_empty' => false));
                foreach ($categories as $category) {
                    $checked = in_array($category->name, $user_categories) ? 'checked="checked"' : '';
                    echo '<label><input type="checkbox" name="user_categories[]" value="' . esc_attr($category->term_id) . '" ' . $checked . '> ' . esc_html($category->name) . '</label><br>';
                }
                ?>
            </td>
        </tr>
        <tr>
            <th><label for="user_tags">User Tags</label></th>
            <td>
                <textarea name="user_tags" id="user_tags" rows="5" cols="30"><?php echo esc_html(implode(', ', $user_tags)); ?></textarea>
                <p class="description">Separate tags with commas.</p>
            </td>
        </tr>
    </table>
    <?php
}

add_action('show_user_profile', 'add_user_taxonomies_to_profile');
add_action('edit_user_profile', 'add_user_taxonomies_to_profile');

// Save user categories and tags
function save_user_taxonomies($user_id) {
    if (!current_user_can('edit_user', $user_id)) {
        return false;
    }

    // Save user categories
    if (isset($_POST['user_categories'])) {
        $user_categories = array_map('intval', $_POST['user_categories']);
        wp_set_object_terms($user_id, $user_categories, 'user_category', false);
    } else {
        wp_set_object_terms($user_id, array(), 'user_category', false);
    }

    // Save user tags
/*    if (isset($_POST['user_tags'])) {
        $user_tags = array_map('trim', explode(',', $_POST['user_tags']));
        wp_set_object_terms($user_id, $user_tags, 'user_tag', false);
    } else {
        wp_set_object_terms($user_id, array(), 'user_tag', false);
    } */
    
    // Save user tags
    if (isset($_POST['user_tags'])) {
        $raw_tags  = (string) $_POST['user_tags'];
        $user_tags = array_map('trim', explode(',', $raw_tags));
        wp_set_object_terms($user_id, $user_tags, 'user_tag', false);
    } else {
        wp_set_object_terms($user_id, array(), 'user_tag', false);
    }
}

add_action('personal_options_update', 'save_user_taxonomies');
add_action('edit_user_profile_update', 'save_user_taxonomies');

// Add menu items for managing user categories and tags under Users menu
function user_taxonomies_menu() {
    add_users_page(
        'User Categories', // Page title
        'User Categories', // Menu title
        'manage_options', // Capability
        'edit-tags.php?taxonomy=user_category', // Menu slug
        '', // Function
        20 // Position
    );

    add_users_page(
        'User Tags', // Page title
        'User Tags', // Menu title
        'manage_options', // Capability
        'edit-tags.php?taxonomy=user_tag', // Menu slug
        '', // Function
        21 // Position
    );
}

add_action('admin_menu', 'user_taxonomies_menu');

// Ensure the Users menu is highlighted when viewing user categories and tags
function set_current_menu() {
    global $parent_file, $submenu_file, $current_screen;
    
    if ($current_screen->taxonomy === 'user_category' || $current_screen->taxonomy === 'user_tag') {
        $parent_file = 'users.php';
        $submenu_file = 'edit-tags.php?taxonomy=' . $current_screen->taxonomy;
    }
}

add_action('admin_head', 'set_current_menu');

/* function my_rewrite_flush() {
    register_user_categories();
    register_user_tags();
    flush_rewrite_rules();
}
add_action('init', 'my_rewrite_flush', 20); */
