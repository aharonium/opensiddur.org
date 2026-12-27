<?php
/**
 * Open Siddur Site Functions: Third-party plugin and service tweaks
 *
 * Contact Form 7, YARPP, Jetpack, Scriptless Social Sharing, Sefaria linker.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Contact Form Functions
 */
 
// for adding referer page as a hidden field in CF7
function getRefererPage( $form_tag ) {
    if ( isset( $form_tag['name'] ) && $form_tag['name'] === 'referer-page' ) {
        $referrer = $_SERVER['HTTP_REFERER'] ?? 'No Referrer';
        $form_tag['values'][] = esc_html( $referrer );
    }
    return $form_tag;
}

if ( ! is_admin() ) {
    add_filter( 'wpcf7_form_tag', 'getRefererPage' );
}



/**
 * YARRP function
 */
 
// Remove YARRP Thumbnails
add_filter( 'yarpp_add_image_size', '__return_false' );


/*
function disable_jetpack_auto_placement() {
    remove_filter( 'the_content', 'sharing_display', 19 ); // Remove from post content
    remove_filter( 'the_excerpt', 'sharing_display', 19 ); // Remove from excerpts
}
add_action( 'loop_start', 'disable_jetpack_auto_placement' );
*/


// Add Bluesky button to Scriptless Social Sharing plugin
add_filter( 'scriptlesssocialsharing_register', function( $buttons ) {
    $buttons['bluesky'] = array(
        'label'    => 'Bluesky',
        'url_base' => 'https://bsky.app/intent/compose',
        'args'     => array(
            'query_args' => array(
                'text' => '%%custom_text%%', // text must be contained within placeholders
            ),
            'color'      => '#3333cc', // Optional: Custom button color.
            'icon'       => '', // Optional: SVG icon for Bluesky.
        ),
    );
    return $buttons;
}, 20 ); // Higher priority ensures it overrides other filters.

add_filter( 'scriptlesssocialsharing_bluesky_query_args', function( $query_args, $id, $attributes, $setting ) {
    global $post;

    if ( ! $post instanceof WP_Post ) {
        return $query_args;
    }

    $post_title = get_the_title( $post->ID );
    $shortlink  = site_url( '?p=' . $post->ID );

    // Adding two spaces to separate the title from the URL.
    $query_args['text'] = $post_title . '  ' . $shortlink;

    return $query_args;
}, 20, 4 );


// Removes Sefaria's original linker.js (v2 and earlier) from non-single post pages

function opensiddur_start_output_buffer() {
    ob_start('opensiddur_filter_footer_scripts');
}
add_action('wp_head', 'opensiddur_start_output_buffer');

function opensiddur_filter_footer_scripts($content) {
    if (!is_single()) {
        // Remove Sefaria v2 linker.js only (preserve v3)
        $content = preg_replace('#<script[^>]+sefaria\.org/linker\.js[^>]*></script>#', '', $content);
        
        // Keep linker.v3.js! Don't remove that one.

        // Remove other unused scripts from non-single views
        $content = preg_replace('#<script[^>]+sortable\.js[^>]*></script>#', '', $content);
        $content = preg_replace('#<script[^>]+column-toggle-container\.js[^>]*></script>#', '', $content);
        $content = preg_replace('#<script[^>]+dragtable\.js[^>]*></script>#', '', $content);
        $content = preg_replace('#<script[^>]+advanced-iframe/js/ai_external\.js[^>]*></script>#', '', $content);
        
        // Optional: remove v2-style inline init script
        $content = preg_replace('#<script>\s*sefaria\.link\([^)]*\);\s*</script>#', '', $content);
    }

    return $content;
}


// Load Sefaria's linker script last, and only on single posts: elsewhere it is
// the slowest script on the page. This stays on v2 on purpose. Both v2 and v3
// link words that aren't references, and in v2 that can be prevented in a post
// by breaking up the word with an entity such as a zero-width space.

add_action('wp_footer', function () {
    if (!is_single()) {
        return;
    }
    ?>
    <script src="https://www.sefaria.org/linker.v2.js" charset="utf-8"></script>
    <script>
    window.addEventListener('load', function () {
        sefaria.link({ mode: 'popup-click' });
    });
    </script>
    <?php
}, 9999); 
