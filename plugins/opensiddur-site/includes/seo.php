<?php
/**
 * Open Siddur Site Functions: SEO and metadata
 *
 * Dublin Core meta tags, archive page head tags, and Yoast SEO title and
 * breadcrumb adjustments.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Add Dublin Core Meta Element Tags to the Post Header
function add_dublin_core_meta_tags() {
    if (is_single()) {
        global $post;

        // Get the metadata
        $post_id = $post->ID;
        $identifier = 'https://opensiddur.org/?p=' . $post_id;
        $title = get_the_title($post_id);
        $categories = get_the_category($post_id);
        $tags = get_the_tags($post_id);
        $language = get_bloginfo('language'); // Assuming default language
        $date = get_the_date('Y-m-d', $post_id);
        $description = get_the_excerpt($post_id);
        $source = $identifier; // Assuming source is the same as identifier
        $type = 'Text';
        $publisher = 'the Open Siddur Project';
        $creator = get_the_author_meta('display_name', $post->post_author);
        $contributors = [];
        
        if (function_exists('get_coauthors')) {
            $coauthors = get_coauthors($post_id);
            foreach ($coauthors as $coauthor) {
                if ($coauthor->ID != $post->post_author) {
                    $contributors[] = $coauthor->display_name;
                }
            }
        }
        
        $rights = 'https://opensiddur.org/copyright-policy/';
        $rightsholder = get_the_author_meta('display_name', $post->post_author);

        // Fetch and filter custom fields
        $custom_fields = get_post_custom($post_id);
        $license = '';
        if (isset($custom_fields['open_content_license'][0])) {
            // Extract URL from the custom field HTML
            $license_html = $custom_fields['open_content_license'][0];
            $license_url = extract_license_url($license_html);
            if ($license_url) {
                $license = $license_url;
            }
        }

        // Output the meta tags
        echo '<meta name="dc.identifier" content="' . esc_url($identifier) . '" />' . "\n";
        echo '<meta name="dc.title" content="' . esc_attr($title) . '" />' . "\n";
        
        if ($categories) {
            foreach ($categories as $category) {
                echo '<meta name="dc.subject" content="' . esc_attr($category->name) . '" />' . "\n";
            }
        }
        
        if ($tags) {
            foreach ($tags as $tag) {
                echo '<meta name="dc.subject" content="' . esc_attr($tag->name) . '" />' . "\n";
            }
        }
        
        echo '<meta name="dc.language" content="' . esc_attr($language) . '" />' . "\n";
        echo '<meta name="dc.date" content="' . esc_attr($date) . '" />' . "\n";
        echo '<meta name="dc.description" content="' . esc_attr($description) . '" />' . "\n";
        echo '<meta name="dc.source" content="' . esc_url($source) . '" />' . "\n";
        echo '<meta name="dc.type" content="' . esc_attr($type) . '" />' . "\n";
        echo '<meta name="dc.publisher" content="' . esc_attr($publisher) . '" />' . "\n";
        echo '<meta name="dc.creator" content="' . esc_attr($creator) . '" />' . "\n";
        
        if ($contributors) {
            foreach ($contributors as $contributor) {
                echo '<meta name="dc.contributor" content="' . esc_attr($contributor) . '" />' . "\n";
            }
        }
        
        echo '<meta name="dc.rights" content="' . esc_url($rights) . '" />' . "\n";
        echo '<meta name="dc.rightsholder" content="' . esc_attr($rightsholder) . '" />' . "\n";
        
        if ($license) {
            echo '<meta name="dc.license" content="' . esc_url($license) . '" />' . "\n";
        }
    }
}
add_action('wp_head', 'add_dublin_core_meta_tags');

// Improvement to Header info of archive pages
function add_jetpack_analytics_to_archive_pages() {
    if (is_category() || is_tag()) {
        // Get the current term (category or tag)
        $term = get_queried_object();
        
        // Bail out safely if no valid term object
        if (! $term || ! isset($term->term_id, $term->slug)) {
            return;
        }
        
        $term_type = is_category() ? 'category' : 'tag';
        $term_id = $term->term_id;
        $term_slug = $term->slug;
        
        // Canonical URL based on term ID
        $canonical_url = home_url("/index.php?$term_type" . "_ID=$term_id");
        
        // OpenGraph and Twitter card updates (if needed)
        echo '<meta property="og:type" content="website" />';
        echo '<meta property="og:url" content="' . esc_url($canonical_url) . '" />';
        echo '<meta property="og:title" content="' . esc_html(single_cat_title('', false)) . '" />';
        echo '<meta name="twitter:card" content="summary" />';
        echo '<meta name="twitter:url" content="' . esc_url($canonical_url) . '" />';
        
        // Output canonical tag for term ID
        echo '<link rel="canonical" href="' . esc_url($canonical_url) . '" />';
        
        // Optional: Add breadcrumbs for better tracking and navigation clarity
        /* if (function_exists('yoast_breadcrumb')) {
            yoast_breadcrumb('<p id="breadcrumbs">','</p>');
        } */
    }
}
add_action('wp_head', 'add_jetpack_analytics_to_archive_pages');


// Fixing Author page title and og:title caused by YoastSEO

add_filter('wpseo_title', function($title) {
    if (is_author()) {
        $curauth = get_queried_object();
        return $curauth->display_name . ' • ' . get_bloginfo('name');
    }
    return $title;
});
add_filter('wpseo_opengraph_title', function($title) {
    if (is_author()) {
        $curauth = get_queried_object();
        return $curauth->display_name . ' • ' . get_bloginfo('name');
    }
    return $title;
});

// Modify Yoast SEO breadcrumb to show "Tag: X" only on tag pages
add_filter('wpseo_breadcrumb_links', 'custom_yoast_tag_breadcrumb_links');

function custom_yoast_tag_breadcrumb_links($links) {
    // Ensure this modification only applies on tag archive pages
    if (is_tag() && !is_author() && !is_category()) {
        $tag = get_queried_object(); // Get the current tag object

        // Modify the last breadcrumb element with "Tag: X"
        $links[count($links) - 1]['text'] = 'tag: ' . esc_html($tag->name);
    }
    return $links;
}

// Shorten long post titles in Yoast breadcrumbs,
// counting only non-Hebrew (Latin, punctuation, etc.) text.
add_filter('wpseo_breadcrumb_links', 'os_shorten_post_breadcrumb_title');

function os_shorten_post_breadcrumb_title($links) {

    if (!is_singular()) {
        return $links;
    }

    $max_latin_length = 100;

    $last = count($links) - 1;

    if (!isset($links[$last]['text'])) {
        return $links;
    }

    $title = wp_strip_all_tags($links[$last]['text']);

    // Count only non-Hebrew characters.
    $latin = preg_replace('/[\p{Hebrew}\x{0591}-\x{05C7}]/u', '', $title);

    if (mb_strlen($latin) <= $max_latin_length) {
        return $links;
    }

    $latin_count = 0;
    $result = '';

    // Split into Unicode characters.
    $chars = preg_split('//u', $title, -1, PREG_SPLIT_NO_EMPTY);

    foreach ($chars as $char) {

        // Hebrew letters or Hebrew combining marks don't count.
        if (preg_match('/[\p{Hebrew}\x{0591}-\x{05C7}]/u', $char)) {
            $result .= $char;
            continue;
        }

        // Stop once we've reached the Latin limit.
        if ($latin_count >= $max_latin_length) {
            break;
        }

        $result .= $char;
        $latin_count++;
    }

    // Trim back to the last space if possible.
    $space = mb_strrpos($result, ' ');
    if ($space !== false) {
        $result = mb_substr($result, 0, $space);
    }

    $links[$last]['text'] = rtrim($result) . '…';

    return $links;
}


add_filter('wpseo_breadcrumb_links', 'ac_modify_author_breadcrumb');

function ac_modify_author_breadcrumb($links) {
    // Check if we're on an author archive page or a filtered author page.
    if (is_author() || (is_author() && (get_query_var('cat') || get_query_var('tag')))) {

        // Get the queried author object.
        $author_id = get_queried_object_id();
        $author = get_userdata($author_id);
        if (!$author) {
            return $links; // Exit if no author found.
        }

        // Create a new breadcrumb link with the author’s display name.
        $author_link = array(
            'url'  => get_author_posts_url($author_id),
            'text' => $author->display_name,
        );

        // Add the author link to the end of the breadcrumb links.
        if (isset($_GET['tag'])) {
            $links[] = $author_link;
        }
    }

    return $links;
}


add_filter('wpseo_breadcrumb_links', 'os_modify_date_breadcrumbs');

function os_modify_date_breadcrumbs($links) {

    if (!is_date()) {
        return $links;
    }

    $new_links = array();

    // YEAR archive: /2026/
    if (is_year()) {
        $year = get_query_var('year');

        $new_links[] = array(
            'text' => (string) $year,
        );

        return $new_links;
    }

    // MONTH archive: /2026/04/
    if (is_month()) {
        $year  = get_query_var('year');
        $month = get_query_var('monthnum');

        // Year (linked)
        $new_links[] = array(
            'url'  => get_year_link($year),
            'text' => (string) $year,
        );

        // Month (current)
        $new_links[] = array(
            'text' => date_i18n('F', mktime(0, 0, 0, $month, 1)),
        );

        return $new_links;
    }

    // DAY archive (optional but consistent)
    if (is_day()) {
        $year  = get_query_var('year');
        $month = get_query_var('monthnum');
        $day   = get_query_var('day');

        $new_links[] = array(
            'url'  => get_year_link($year),
            'text' => (string) $year,
        );

        $new_links[] = array(
            'url'  => get_month_link($year, $month),
            'text' => date_i18n('F', mktime(0, 0, 0, $month, 1)),
        );

        $new_links[] = array(
            'text' => (string) $day,
        );

        return $new_links;
    }

    return $links;
}
