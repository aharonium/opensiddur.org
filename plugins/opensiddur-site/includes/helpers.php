<?php
/**
 * Open Siddur Site Functions: Shared helpers
 *
 * Small helpers used by several modules and by other plugins:
 * extract_license_url() (creative-commons-generator), custom_get_category_image()
 * (custom-category-grid), get_category_image(), os_load_json().
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Function to extract URL from HTML anchor tag
function extract_license_url($html) {
    if (preg_match('/<a\s+href=[\'"]([^\'"]+)[\'"]/', $html, $matches)) {
        return $matches[1];
    }
    return false;
}


/**
 * Get category image URL with fallback for both Pro and Free versions of the plugin.
 *
 * @param int $term_id The term ID for the category.
 * @param string $size The desired image size (e.g., 'thumbnail', 'medium', 'full').
 * @return string The image URL or an empty string if not found.
 */
function custom_get_category_image( $term_id, $size = 'full' ) {
    // Check if the Pro function exists
    if ( function_exists( 'pciwgas_pro_term_image' ) ) {
        return pciwgas_pro_term_image( $term_id, $size );
    }

    // Fallback to the Free function
    if ( function_exists( 'pciwgas_term_image' ) ) {
        return pciwgas_term_image( $term_id, $size );
    }

    // No function available
    return '';
}






// Function to get category image
function get_category_image($category_id) {
    $image_data = array(
        'url' => '',
        'title' => '',
        'caption' => ''
    );

    // Use the new custom_get_category_image function
    $pciwgas_image_url = custom_get_category_image($category_id, 'full');
    if ($pciwgas_image_url) {
        $image_data['url'] = $pciwgas_image_url;

        // Get the attachment ID from the URL
        $attachment_id = attachment_url_to_postid($pciwgas_image_url);
        if ($attachment_id) {
            $image_data['title'] = get_the_title($attachment_id);
            $image_data['caption'] = wp_get_attachment_caption($attachment_id);
        }
    }

    return $image_data;
}



function os_load_json($filename) {
    static $cache = [];

    if (!isset($cache[$filename])) {
        $cache[$filename] = json_decode(
            file_get_contents($filename),
            true
        );
    }

    return $cache[$filename];
}
