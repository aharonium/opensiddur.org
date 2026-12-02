<?php
/**
 * Open Siddur Site Functions: Languages & Scripts
 *
 * Languages & Scripts metabox (languages_meta, scripts_meta post meta), the
 * Languages admin column, and the /languages-scripts/ rewrite and query vars.
 * Used by: languages-scripts-admin, languages-scripts-index,
 * enhanced-category-description.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Add a "Languages" column to the admin post list
function add_languages_column($columns) {
    $columns['languages'] = 'Languages';
    return $columns;
}
add_filter('manage_posts_columns', 'add_languages_column');

// Populate the "Languages" column with data
function display_languages_column($column, $post_id) {
    if ($column === 'languages') {
        $languages_meta = get_post_meta($post_id, 'languages_meta', true);
        $languages = $languages_meta ? json_decode($languages_meta, true) : [];

        if (!empty($languages)) {
            $language_names = array_map(fn($lang) => esc_html($lang['name']), $languages);
            sort($language_names, SORT_NATURAL | SORT_FLAG_CASE); // Sort alphabetically, case-insensitive
            echo implode(', ', $language_names);
        } else {
            echo '<em>None</em>';
        }
    }
}
add_action('manage_posts_custom_column', 'display_languages_column', 10, 2);



// Add Languages & Scripts Metabox to Admin Post Editor
function add_languages_scripts_metabox() {
    add_meta_box(
        'languages_scripts_metabox',
        'Languages & Scripts',
        'render_languages_scripts_metabox',
        'post',
        'normal',
        'high'
    );
}
add_action('add_meta_boxes', 'add_languages_scripts_metabox');


// Render the Languages & Scripts metabox on post edit admin page
function render_languages_scripts_metabox($post) {
    $languages = get_post_meta($post->ID, 'languages_meta', true);
    $scripts = get_post_meta($post->ID, 'scripts_meta', true);

    $languages = $languages ? json_decode($languages, true) : [];
    $scripts = $scripts ? json_decode($scripts, true) : [];

    wp_nonce_field('save_languages_scripts', 'languages_scripts_nonce');

    ?>
    <h3>Languages</h3>
    <div id="languages-container">
        <?php foreach ($languages as $index => $language) : ?>
            <div class="language-entry">
                <input type="text" name="languages[<?php echo $index; ?>][name]" value="<?php echo esc_attr($language['name']); ?>" placeholder="Language Name">
                <input type="text" name="languages[<?php echo $index; ?>][code]" value="<?php echo esc_attr($language['code']); ?>" placeholder="Code">
                <input type="text" name="languages[<?php echo $index; ?>][standard]" value="<?php echo esc_attr($language['standard']); ?>" placeholder="Standard">
                <button type="button" class="remove-entry">Remove</button>
            </div>
        <?php endforeach; ?>
    </div>
    <button type="button" id="add-language">Add Language</button>

    <h3>Scripts</h3>
    <div id="scripts-container">
        <?php foreach ($scripts as $index => $script) : ?>
            <div class="script-entry">
                <input type="text" name="scripts[<?php echo $index; ?>][name]" value="<?php echo esc_attr($script['name']); ?>" placeholder="Script Name">
                <input type="text" name="scripts[<?php echo $index; ?>][code]" value="<?php echo esc_attr($script['code']); ?>" placeholder="Code">
                <input type="text" name="scripts[<?php echo $index; ?>][standard]" value="<?php echo esc_attr($script['standard']); ?>" placeholder="Standard">
                <button type="button" class="remove-entry">Remove</button>
            </div>
        <?php endforeach; ?>
    </div>
    <button type="button" id="add-script">Add Script</button>

    <script>
    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('add-language').addEventListener('click', function () {
            let container = document.getElementById('languages-container');
            let index = container.children.length;
            let entry = document.createElement('div');
            entry.classList.add('language-entry');
            entry.innerHTML = '<input type="text" name="languages[' + index + '][name]" placeholder="Language Name">' +
                '<input type="text" name="languages[' + index + '][code]" placeholder="Code">' +
                '<input type="text" name="languages[' + index + '][standard]" value="ISO 639-3" placeholder="Standard">' + // Pre-fill standard
                '<button type="button" class="remove-entry">Remove</button>';
            container.appendChild(entry);
        });

        document.getElementById('add-script').addEventListener('click', function () {
            let container = document.getElementById('scripts-container');
            let index = container.children.length;
            let entry = document.createElement('div');
            entry.classList.add('script-entry');
            entry.innerHTML = '<input type="text" name="scripts[' + index + '][name]" placeholder="Script Name">' +
                '<input type="text" name="scripts[' + index + '][code]" placeholder="Code">' +
                '<input type="text" name="scripts[' + index + '][standard]" value="ISO 15924" placeholder="Standard">' + // Pre-fill standard
                '<button type="button" class="remove-entry">Remove</button>';
            container.appendChild(entry);
        });

        document.addEventListener('click', function (event) {
            if (event.target.classList.contains('remove-entry')) {
                event.target.parentElement.remove();
            }
        });
    });
    </script>

    <style>
        .language-entry, .script-entry {
            margin-bottom: 10px;
        }
        .remove-entry {
            margin-left: 10px;
            color: red;
            cursor: pointer;
        }
    </style>
    <?php
}

// Save the metabox data
function save_languages_scripts_meta($post_id) {
    if (!isset($_POST['languages_scripts_nonce']) || !wp_verify_nonce($_POST['languages_scripts_nonce'], 'save_languages_scripts')) {
        return;
    }

    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;

    if (!current_user_can('edit_post', $post_id)) return;

    // Process Languages
    if (isset($_POST['languages']) && is_array($_POST['languages'])) {
        $languages = array_map(function($lang) {
            if (!empty($lang['code']) && !empty($lang['name'])) {
                $lang['code'] = strtolower($lang['code']); // Ensure lowercase ISO 639-3 language codes
                return $lang;
            }
            return null;
        }, array_values($_POST['languages']));

        $languages = array_filter($languages); // Remove any null values

        if (!empty($languages)) {
            update_post_meta($post_id, 'languages_meta', json_encode($languages, JSON_UNESCAPED_UNICODE));
        } else {
            delete_post_meta($post_id, 'languages_meta');
        }
    } else {
        delete_post_meta($post_id, 'languages_meta');
    }

    // Process Scripts
    if (isset($_POST['scripts']) && is_array($_POST['scripts'])) {
        $scripts = array_map(function($script) {
            if (!empty($script['code']) && !empty($script['name'])) {
                $script['code'] = ucfirst(strtolower($script['code'])); // Ensure ISO 15924 script codes start with uppercase
                return $script;
            }
            return null;
        }, array_values($_POST['scripts']));

        $scripts = array_filter($scripts); // Remove any null values

        if (!empty($scripts)) {
            update_post_meta($post_id, 'scripts_meta', json_encode($scripts, JSON_UNESCAPED_UNICODE));
        } else {
            delete_post_meta($post_id, 'scripts_meta');
        }
    } else {
        delete_post_meta($post_id, 'scripts_meta');
    }
}
add_action('save_post', 'save_languages_scripts_meta');


// Recognize Languages & Scripts base
function add_languages_scripts_rewrite_rule() {
    add_rewrite_rule('^languages-scripts/([^/]*)/?$', 'index.php?pagename=languages-scripts&language=$matches[1]', 'top');
}
add_action('init', 'add_languages_scripts_rewrite_rule');

function lsi_add_query_vars($vars) {
    $vars[] = 'language';
    $vars[] = 'script';
    return $vars;
}
add_filter('query_vars', 'lsi_add_query_vars');
