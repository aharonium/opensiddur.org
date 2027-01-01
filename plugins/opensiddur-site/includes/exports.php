<?php
/**
 * Open Siddur Site Functions: Export endpoints
 *
 * Per-post exports (JSON, XML, HTML, ODT) and the list of all post/page IDs,
 * served through wp-admin/admin-post.php, with their access control.
 * Used by scripts/export_json.py.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/*
 * Access control for the export endpoints below
 * (wp-admin/admin-post.php?action=export2json, export_xml, export_html,
 * export_odt, export_all_ids).
 *
 * A request is allowed only if it comes from:
 *   1. a logged-in user who can edit posts (the WordPress admin backend).
 *      Drafts can be exported only by users allowed to read them; or
 *   2. a script that sends the secret key in an "X-OpenSiddur-Export-Key"
 *      header (scripts/export_json.py). The key is defined in wp-config.php:
 *          define( 'OPENSIDDUR_EXPORT_KEY', '...at least 32 random characters...' );
 *      Key-authenticated requests can export only published posts and pages.
 *
 * Everyone else, including crawlers, gets a 403. If the key is not defined,
 * only logged-in users can export.
 */
function opensiddur_export_actions() {
    return array( 'export2json', 'export_xml', 'export_html', 'export_odt', 'export_all_ids' );
}

function opensiddur_export_key_is_valid() {
    if ( ! defined( 'OPENSIDDUR_EXPORT_KEY' ) || strlen( (string) OPENSIDDUR_EXPORT_KEY ) < 32 ) {
        return false;
    }
    $sent = isset( $_SERVER['HTTP_X_OPENSIDDUR_EXPORT_KEY'] )
        ? (string) $_SERVER['HTTP_X_OPENSIDDUR_EXPORT_KEY']
        : '';
    return $sent !== '' && hash_equals( (string) OPENSIDDUR_EXPORT_KEY, $sent );
}

function opensiddur_guard_export_endpoints() {
    global $pagenow;

    if ( 'admin-post.php' !== $pagenow ) {
        return;
    }
    $action = isset( $_REQUEST['action'] ) ? (string) $_REQUEST['action'] : '';
    if ( ! in_array( $action, opensiddur_export_actions(), true ) ) {
        return;
    }

    nocache_headers();
    header( 'X-Robots-Tag: noindex, nofollow', true );

    $post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;

    // 1. Logged-in users from the admin backend
    if ( is_user_logged_in() ) {
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_die( 'You are not allowed to export posts.', 'Forbidden', array( 'response' => 403 ) );
        }
        if ( $post_id && ! current_user_can( 'read_post', $post_id ) ) {
            wp_die( 'You are not allowed to export this post.', 'Forbidden', array( 'response' => 403 ) );
        }
        return;
    }

    // 2. Scripts with the export key
    if ( ! opensiddur_export_key_is_valid() ) {
        wp_die( 'Forbidden', 'Forbidden', array( 'response' => 403 ) );
    }
    if ( $post_id && 'publish' !== get_post_status( $post_id ) ) {
        wp_die( 'Post not found', 'Not Found', array( 'response' => 404 ) );
    }
}
// admin-post.php runs admin_init before it calls the export action.
add_action( 'admin_init', 'opensiddur_guard_export_endpoints', 1 );



// Export Post Data in JSON format

/**
 * The data saved in a post's JSON backup file. Used by export2json() below
 * (admin-post.php?action=export2json) and by the "wp opensiddur export-json"
 * command (cli.php), so both always produce the same file.
 *
 * The fields after 'slug' were added in Dec 2026: author_id, category_terms,
 * tag_terms and an 'id' in each coauthor, so readers can match names to the IDs
 * used in posts.json, tags.json, categories.json and contributors_by_id.json;
 * and content_raw, the post's content as stored in the database (shortcodes
 * and footnote markers as typed), beside 'content', the rendered HTML.
 */
function opensiddur_post_export_data($post_id) {
    $post = get_post($post_id);
    if (!$post) {
        return null;
    }

    if (function_exists('get_coauthors')) {
        $coauthors = get_coauthors($post_id);
        $coauthors_details = array_map(function($coauthor) {
            return array(
                'name' => $coauthor->display_name,
                'bio' => get_the_author_meta('description', $coauthor->ID),
                'website' => get_the_author_meta('user_url', $coauthor->ID),
                'avatar' => get_avatar_url($coauthor->ID),
                'profile_link' => home_url('/profile/' . $coauthor->user_nicename),
                'id' => (int) $coauthor->ID
            );
        }, $coauthors);
    } else {
        $author = get_userdata($post->post_author);
        $coauthors_details = array(
            array(
                'name' => $author->display_name,
                'bio' => get_the_author_meta('description', $author->ID),
                'website' => get_the_author_meta('user_url', $author->ID),
                'avatar' => get_avatar_url($author->ID),
                'profile_link' => home_url('/profile/' . $author->user_nicename),
                'id' => (int) $author->ID
            )
        );
    }

    $custom_fields = get_post_custom($post_id);
    $custom_fields_filtered = array();
    $allowed_custom_fields = array('open_content_license', '_yoast_wpseo_primary_category', '_thumbnail_id', 'date_src_start', 'date_src_end', 'languages_meta', 'scripts_meta');

    foreach ($allowed_custom_fields as $field) {
        if (isset($custom_fields[$field])) {
            $values = array_values(array_unique(array_filter($custom_fields[$field], function ($v) {
                return trim((string) $v) !== '';
            })));
            if (!empty($values)) {
                $custom_fields_filtered[$field] = $values;
            }
        }
    }

    $featured_image_id = get_post_thumbnail_id($post_id);
    $featured_image = array();
    if ($featured_image_id) {
        $image_src = wp_get_attachment_image_src($featured_image_id, 'full');
        $featured_image = array(
            'url' => $image_src[0],
            'title' => get_the_title($featured_image_id),
            'caption' => wp_get_attachment_caption($featured_image_id)
        );
    }

    // Each category and tag with its ID, in the same order as 'categories' and 'tags'
    $term_list = function($taxonomy) use ($post_id) {
        $terms = wp_get_post_terms($post_id, $taxonomy);
        if (is_wp_error($terms)) {
            return array();
        }
        return array_map(function($term) {
            return array('id' => (int) $term->term_id, 'name' => $term->name);
        }, $terms);
    };

    return array(
        'post_id' => $post_id,
        'title' => $post->post_title,
        'author' => get_the_author_meta('display_name', $post->post_author),
        'coauthors' => $coauthors_details,
        'date' => get_the_date('', $post_id),
        'last_updated' => get_the_modified_date('', $post_id),
        'excerpt' => get_the_excerpt($post_id),
        'content' => apply_filters('the_content', $post->post_content),
        'categories' => wp_get_post_categories($post_id, array('fields' => 'names')),
        'tags' => wp_get_post_tags($post_id, array('fields' => 'names')),
        'custom_fields' => $custom_fields_filtered,
        'featured_image' => $featured_image,
        'source_link' => home_url('/?p=' . $post_id),
        'permalink' => get_permalink($post_id),
        'slug' => $post->post_name,
        'author_id' => (int) $post->post_author,
        'category_terms' => $term_list('category'),
        'tag_terms' => $term_list('post_tag'),
        'content_raw' => $post->post_content,
        'resource_type' => function_exists('opensiddur_resource_type_export') ? opensiddur_resource_type_export($post_id) : null,
        'found_in' => opensiddur_index_export($post_id),
        'original_source' => opensiddur_original_source_export($post_id)
    );
}

/**
 * Encode export data exactly as the backup files on GitHub are written
 * (the same bytes scripts/export_json.py wrote).
 */
function opensiddur_post_export_encode($data) {
    return json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS);
}

function export2json() {
    if (!isset($_GET['post_id'])) {
        wp_die('No post ID provided');
    }

    $post_id = intval($_GET['post_id']);
    $data = opensiddur_post_export_data($post_id);
    if (!$data) {
        wp_die('Post not found');
    }

    $filename = $data['slug'] . '.json';

    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
}

add_action('admin_post_export2json', 'export2json');
add_action('admin_post_nopriv_export2json', 'export2json');



// Export Data to XML format
function export2xml() {
    if (!isset($_GET['post_id'])) {
        wp_die('No post ID provided');
    }

    $post_id = intval($_GET['post_id']);
    $post = get_post($post_id);
    if (!$post) {
        wp_die('Post not found');
    }

    if (function_exists('get_coauthors')) {
        $coauthors = get_coauthors($post_id);
        $coauthors_details = array_map(function($coauthor) {
            return array(
                'name' => $coauthor->display_name,
                'bio' => get_the_author_meta('description', $coauthor->ID),
                'website' => get_the_author_meta('user_url', $coauthor->ID),
                'avatar' => get_avatar_url($coauthor->ID),
                'profile_link' => home_url('/profile/' . $coauthor->user_nicename)
            );
        }, $coauthors);
    } else {
        $author = get_userdata($post->post_author);
        $coauthors_details = array(
            array(
                'name' => $author->display_name,
                'bio' => get_the_author_meta('description', $author->ID),
                'website' => get_the_author_meta('user_url', $author->ID),
                'avatar' => get_avatar_url($author->ID),
                'profile_link' => home_url('/profile/' . $author->user_nicename)
            )
        );
    }

    $custom_fields = get_post_custom($post_id);
    $custom_fields_filtered = array();
    $allowed_custom_fields = array('open_content_license', '_yoast_wpseo_primary_category', '_thumbnail_id', 'date_src_start', 'date_src_end', 'languages_meta', 'scripts_meta');

    foreach ($allowed_custom_fields as $field) {
        if (isset($custom_fields[$field])) {
            $custom_fields_filtered[$field] = $custom_fields[$field];
        }
    }

    $featured_image_id = get_post_thumbnail_id($post_id);
    $featured_image = array();
    if ($featured_image_id) {
        $image_src = wp_get_attachment_image_src($featured_image_id, 'full');
        $featured_image = array(
            'url' => $image_src[0],
            'title' => get_the_title($featured_image_id),
            'caption' => wp_get_attachment_caption($featured_image_id)
        );
    }

    $data = array(
        'post_id' => $post_id,
        'title' => $post->post_title,
        'author' => get_the_author_meta('display_name', $post->post_author),
        'coauthors' => $coauthors_details,
        'date' => get_the_date('', $post_id),
        'last_updated' => get_the_modified_date('', $post_id),
        'excerpt' => get_the_excerpt($post_id),
        'content' => apply_filters('the_content', $post->post_content),
        'categories' => wp_get_post_categories($post_id, array('fields' => 'names')),
        'tags' => wp_get_post_tags($post_id, array('fields' => 'names')),
        'custom_fields' => $custom_fields_filtered,
        'featured_image' => $featured_image,
        'source_link' => home_url('/?p=' . $post_id),
        'permalink' => get_permalink($post_id) 
    );

    $dom = new DOMDocument('1.0', 'UTF-8');
    $dom->formatOutput = true;

    $root = $dom->createElement('post');
    $dom->appendChild($root);

    $root->appendChild($dom->createElement('title', htmlspecialchars($data['title'])));
    $root->appendChild($dom->createElement('author', htmlspecialchars($data['author'])));

    $coauthors_xml = $dom->createElement('coauthors');
    $root->appendChild($coauthors_xml);
    foreach ($data['coauthors'] as $coauthor) {
        $coauthor_xml = $dom->createElement('coauthor');
        $coauthors_xml->appendChild($coauthor_xml);
        $coauthor_xml->appendChild($dom->createElement('name', htmlspecialchars($coauthor['name'])));
        $coauthor_xml->appendChild($dom->createElement('bio', htmlspecialchars($coauthor['bio'])));
        $coauthor_xml->appendChild($dom->createElement('website', htmlspecialchars($coauthor['website'])));
        $coauthor_xml->appendChild($dom->createElement('avatar', htmlspecialchars($coauthor['avatar'])));
        $coauthor_xml->appendChild($dom->createElement('profile_link', htmlspecialchars($coauthor['profile_link'])));
    }
    $root->appendChild($dom->createElement('date', htmlspecialchars($data['date'])));
    $root->appendChild($dom->createElement('last_updated', htmlspecialchars($data['last_updated'])));
    $root->appendChild($dom->createElement('excerpt', htmlspecialchars($data['excerpt'])));

    $content_node = $dom->createElement('content');
    $content_cdata = $dom->createCDATASection($data['content']);
    $content_node->appendChild($content_cdata);
    $root->appendChild($content_node);

    $categories_xml = $dom->createElement('categories');
    $root->appendChild($categories_xml);
    foreach ($data['categories'] as $category) {
        $categories_xml->appendChild($dom->createElement('category', htmlspecialchars($category)));
    }

    $tags_xml = $dom->createElement('tags');
    $root->appendChild($tags_xml);
    foreach ($data['tags'] as $tag) {
        $tags_xml->appendChild($dom->createElement('tag', htmlspecialchars($tag)));
    }

    $custom_fields_xml = $dom->createElement('custom_fields');
    $root->appendChild($custom_fields_xml);
    foreach ($data['custom_fields'] as $key => $value) {
        $custom_fields_xml->appendChild($dom->createElement($key, htmlspecialchars(is_array($value) ? implode(',', $value) : $value)));
    }

    $featured_image_xml = $dom->createElement('featured_image');
    $root->appendChild($featured_image_xml);
    if (!empty($data['featured_image'])) {
        $featured_image_xml->appendChild($dom->createElement('url', htmlspecialchars($data['featured_image']['url'])));
        $featured_image_xml->appendChild($dom->createElement('title', htmlspecialchars($data['featured_image']['title'])));
        $featured_image_xml->appendChild($dom->createElement('caption', htmlspecialchars($data['featured_image']['caption'])));
    }

    $root->appendChild($dom->createElement('permalink', htmlspecialchars($data['permalink'])));
    $root->appendChild($dom->createElement('source_link', htmlspecialchars($data['source_link'])));

    $post_slug = $post->post_name;
    $filename = $post_slug . '.xml';

    header('Content-Type: application/xml; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $dom->saveXML();
    exit;
}

add_action('admin_post_export_xml', 'export2xml');
add_action('admin_post_nopriv_export_xml', 'export2xml');



// Export data to HTML format
function export2html() {
    if (!isset($_GET['post_id'])) {
        wp_die('No post ID provided');
    }

    $post_id = intval($_GET['post_id']);
    $post = get_post($post_id);
    if (!$post) {
        wp_die('Post not found');
    }

    if (function_exists('get_coauthors')) {
        $coauthors = get_coauthors($post_id);
        $coauthors_details = array_map(function($coauthor) {
            return array(
                'name' => $coauthor->display_name,
                'bio' => get_the_author_meta('description', $coauthor->ID),
                'website' => get_the_author_meta('user_url', $coauthor->ID),
                'avatar' => get_avatar_url($coauthor->ID),
                'profile_link' => home_url('/profile/' . $coauthor->user_nicename)
            );
        }, $coauthors);
    } else {
        $author = get_userdata($post->post_author);
        $coauthors_details = array(
            array(
                'name' => $author->display_name,
                'bio' => get_the_author_meta('description', $author->ID),
                'website' => get_the_author_meta('user_url', $author->ID),
                'avatar' => get_avatar_url($author->ID),
                'profile_link' => home_url('/profile/' . $author->user_nicename)
            )
        );
    }

    $custom_fields = get_post_custom($post_id);
    $custom_fields_filtered = array();
    $allowed_custom_fields = array('open_content_license', 'date_src_start', 'date_src_end', 'languages_meta', 'scripts_meta');

    foreach ($allowed_custom_fields as $field) {
        if (isset($custom_fields[$field])) {
            $custom_fields_filtered[$field] = $custom_fields[$field];
        }
    }

    $featured_image_id = get_post_thumbnail_id($post_id);
    $featured_image = array();
    if ($featured_image_id) {
        $image_src = wp_get_attachment_image_src($featured_image_id, 'full');
        $featured_image = array(
            'url' => $image_src[0],
            'title' => get_the_title($featured_image_id),
            'caption' => wp_get_attachment_caption($featured_image_id)
        );
    }

    $source_link = home_url('/?p=' . $post_id);

    // Process content
    $content = $post->post_content;

    // Apply content filters
    $content = apply_filters('the_content', $content);
    
    // Replace all HTML entities with their reserved characters
    $content = htmlspecialchars_decode($content, ENT_QUOTES | ENT_HTML5);

    // Remove [expander_maker] shortcodes and content between them
    $content = preg_replace('/\[expander_.*?_maker\]/s', '', $content);
    
    // Add max-height to all images
    $content = preg_replace('/<img (.*?)>/', '<img $1 style="max-height:250px;">', $content);

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars_decode($post->post_title); ?> • the Open Siddur Project</title>
    </head>
    <body>
        <h1><?php echo htmlspecialchars_decode($post->post_title); ?></h1>
        <p><strong>Source Link:</strong> <a href="<?php echo htmlspecialchars_decode($source_link); ?>"><?php echo htmlspecialchars_decode($source_link); ?></a></p>
        <?php foreach ($custom_fields_filtered as $key => $value): ?>
            <strong></strong><?php echo htmlspecialchars_decode($key); ?>:</strong> <?php echo htmlspecialchars_decode(is_array($value) ? implode(', ', $value) : $value); ?>
        <?php endforeach; ?>
        <p><strong>Date:</strong> <?php echo htmlspecialchars_decode(get_the_date('', $post_id)); ?></p>
        <p><strong>Last Updated:</strong> <?php echo htmlspecialchars_decode(get_the_modified_date('', $post_id)); ?></p>
        <p><strong>Categories:</strong> <?php echo htmlspecialchars_decode(implode(', ', wp_get_post_categories($post_id, array('fields' => 'names')))); ?></p>
        <p><strong>Tags:</strong> <?php echo htmlspecialchars_decode(implode(', ', wp_get_post_tags($post_id, array('fields' => 'names')))); ?></p>
        <p><strong>Excerpt:</strong> <?php echo htmlspecialchars_decode(get_the_excerpt($post_id)); ?></p>
        <hr />
        <div><strong>Content:</strong> <?php echo htmlspecialchars_decode($content); ?></div>
        </hr />
        <p><strong>Contributor:</strong> <?php echo htmlspecialchars_decode(get_the_author_meta('display_name', $post->post_author)); ?></p>
        <p><strong>Co-authors:</strong></p>
        <ul>
        <?php foreach ($coauthors_details as $coauthor): ?>
            <li>
                <img src="<?php echo htmlspecialchars_decode($coauthor['avatar']); ?>" alt="<?php echo htmlspecialchars_decode($coauthor['name']); ?>" style="max-height:96px;"><br>
                <strong>Name:</strong> <?php echo htmlspecialchars_decode($coauthor['name']); ?><br>
                <strong>Bio:</strong> <?php echo htmlspecialchars_decode($coauthor['bio']); ?><br>
                <strong>Website:</strong> <a href="<?php echo htmlspecialchars_decode($coauthor['website']); ?>"><?php echo htmlspecialchars_decode($coauthor['website']); ?></a><br>
                <strong>Profile Link:</strong> <a href="<?php echo htmlspecialchars_decode($coauthor['profile_link']); ?>"><?php echo htmlspecialchars_decode($coauthor['profile_link']); ?></a>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php if (!empty($featured_image)): ?>
            <p><strong>Featured Image:</strong><br>
                <img src="<?php echo htmlspecialchars_decode($featured_image['url']); ?>" alt="<?php echo htmlspecialchars_decode($featured_image['title']); ?>" style="max-height:250px;"><br>
                <strong>Title:</strong> <?php echo htmlspecialchars_decode($featured_image['title']); ?><br>
                <strong>Caption:</strong> <?php echo htmlspecialchars_decode($featured_image['caption']); ?>
            </p>
        <?php endif; ?>
    </body>
    </html>
    <?php
    $html_content = ob_get_clean();

    $post_slug = $post->post_name;
    $filename = $post_slug . '.html';

    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $html_content;
    exit;
}

add_action('admin_post_export_html', 'export2html');
add_action('admin_post_nopriv_export_html', 'export2html');


// Export data to ODT file (essentially the same as HTML but more reliable and straightforward than generating via PHPWord)
function export2odt() {
    if (!isset($_GET['post_id'])) {
        wp_die('No post ID provided');
    }

    $post_id = intval($_GET['post_id']);
    $post = get_post($post_id);
    if (!$post) {
        wp_die('Post not found');
    }

    if (function_exists('get_coauthors')) {
        $coauthors = get_coauthors($post_id);
        $coauthors_details = array_map(function($coauthor) {
            return array(
                'name' => $coauthor->display_name,
                'bio' => get_the_author_meta('description', $coauthor->ID),
                'website' => get_the_author_meta('user_url', $coauthor->ID),
                'avatar' => get_avatar_url($coauthor->ID),
                'profile_link' => home_url('/profile/' . $coauthor->user_nicename)
            );
        }, $coauthors);
    } else {
        $author = get_userdata($post->post_author);
        $coauthors_details = array(
            array(
                'name' => $author->display_name,
                'bio' => get_the_author_meta('description', $author->ID),
                'website' => get_the_author_meta('user_url', $author->ID),
                'avatar' => get_avatar_url($author->ID),
                'profile_link' => home_url('/profile/' . $author->user_nicename)
            )
        );
    }

    $custom_fields = get_post_custom($post_id);
    $custom_fields_filtered = array();
    $allowed_custom_fields = array('open_content_license', 'date_src_start', 'date_src_end', 'languages_meta', 'scripts_meta');

    foreach ($allowed_custom_fields as $field) {
        if (isset($custom_fields[$field])) {
            $custom_fields_filtered[$field] = $custom_fields[$field];
        }
    }

    $featured_image_id = get_post_thumbnail_id($post_id);
    $featured_image = array();
    if ($featured_image_id) {
        $image_src = wp_get_attachment_image_src($featured_image_id, 'full');
        $featured_image = array(
            'url' => $image_src[0],
            'title' => get_the_title($featured_image_id),
            'caption' => wp_get_attachment_caption($featured_image_id)
        );
    }

    $source_link = home_url('/?p=' . $post_id);

    // Process content
    $content = $post->post_content;

    // Apply content filters
    $content = apply_filters('the_content', $content);
    
    // Replace all HTML entities with their reserved characters
    $content = htmlspecialchars_decode($content, ENT_QUOTES | ENT_HTML5);

    // Remove [expander_maker] shortcodes and content between them
    $content = preg_replace('/\[expander_.*?_maker\]/s', '', $content);
    
    // Add max-height to all images
    $content = preg_replace('/<img (.*?)>/', '<img $1 style="max-height:250px;">', $content);

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title><?php echo htmlspecialchars_decode($post->post_title); ?> • the Open Siddur Project</title>
    </head>
    <body>
        <h1><?php echo htmlspecialchars_decode($post->post_title); ?></h1>
        <p><strong>Source Link:</strong> <a href="<?php echo htmlspecialchars_decode($source_link); ?>"><?php echo htmlspecialchars_decode($source_link); ?></a></p>
        <?php foreach ($custom_fields_filtered as $key => $value): ?>
            <strong></strong><?php echo htmlspecialchars_decode($key); ?>:</strong> <?php echo htmlspecialchars_decode(is_array($value) ? implode(', ', $value) : $value); ?>
        <?php endforeach; ?>
        <p><strong>Date:</strong> <?php echo htmlspecialchars_decode(get_the_date('', $post_id)); ?></p>
        <p><strong>Last Updated:</strong> <?php echo htmlspecialchars_decode(get_the_modified_date('', $post_id)); ?></p>
        <p><strong>Categories:</strong> <?php echo htmlspecialchars_decode(implode(', ', wp_get_post_categories($post_id, array('fields' => 'names')))); ?></p>
        <p><strong>Tags:</strong> <?php echo htmlspecialchars_decode(implode(', ', wp_get_post_tags($post_id, array('fields' => 'names')))); ?></p>
        <p><strong>Excerpt:</strong> <?php echo htmlspecialchars_decode(get_the_excerpt($post_id)); ?></p>
        <hr />
        <div><strong>Content:</strong> <?php echo htmlspecialchars_decode($content); ?></div>
        </hr />
        <p><strong>Contributor:</strong> <?php echo htmlspecialchars_decode(get_the_author_meta('display_name', $post->post_author)); ?></p>
        <p><strong>Co-authors:</strong></p>
        <ul>
        <?php foreach ($coauthors_details as $coauthor): ?>
            <li>
                <img src="<?php echo htmlspecialchars_decode($coauthor['avatar']); ?>" alt="<?php echo htmlspecialchars_decode($coauthor['name']); ?>" style="max-height:150px; width: auto;"><br>
                <strong>Name:</strong> <?php echo htmlspecialchars_decode($coauthor['name']); ?><br>
                <strong>Bio:</strong> <?php echo htmlspecialchars_decode($coauthor['bio']); ?><br>
                <strong>Website:</strong> <a href="<?php echo htmlspecialchars_decode($coauthor['website']); ?>"><?php echo htmlspecialchars_decode($coauthor['website']); ?></a><br>
                <strong>Profile Link:</strong> <a href="<?php echo htmlspecialchars_decode($coauthor['profile_link']); ?>"><?php echo htmlspecialchars_decode($coauthor['profile_link']); ?></a>
            </li>
        <?php endforeach; ?>
        </ul>
        <?php if (!empty($featured_image)): ?>
            <p><strong>Featured Image:</strong><br>
                <img src="<?php echo htmlspecialchars_decode($featured_image['url']); ?>" alt="<?php echo htmlspecialchars_decode($featured_image['title']); ?>" style="max-height:250px;"><br>
                <strong>Title:</strong> <?php echo htmlspecialchars_decode($featured_image['title']); ?><br>
                <strong>Caption:</strong> <?php echo htmlspecialchars_decode($featured_image['caption']); ?>
            </p>
        <?php endif; ?>
    </body>
    </html>
    <?php
    $html_content = ob_get_clean();

    $post_slug = $post->post_name;
    $filename = $post_slug . '.odt';

    header('Content-Type: text/html; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo $html_content;
    exit;
}

add_action('admin_post_export_odt', 'export2odt');
add_action('admin_post_nopriv_export_odt', 'export2odt');


// Function to export all post and page IDs
function export_all_ids() {
    $post_ids = get_posts(array(
        'post_type' => 'post',
        'posts_per_page' => -1,
        'fields' => 'ids'
    ));

    $page_ids = get_posts(array(
        'post_type' => 'page',
        'posts_per_page' => -1,
        'fields' => 'ids'
    ));

    wp_send_json_success(array('posts' => $post_ids, 'pages' => $page_ids));
}

add_action('admin_post_export_all_ids', 'export_all_ids');
add_action('admin_post_nopriv_export_all_ids', 'export_all_ids');
