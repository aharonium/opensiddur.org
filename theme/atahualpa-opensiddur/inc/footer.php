<?php
/**
 * Open Siddur child theme: footer
 *
 * Open Siddur version of Atahualpa's bfa_footer_output(): subscribe form,
 * Pushke block and footer links.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Atahualpa theme footer mod
 */
 
// Powered by Atahualpa (modified by ANV)
/*
function bfa_footer_output($footer_content) {
	global $bfa_ata;
	echo do_shortcode('[xyz-ihs snippet="Subscribe"]');
	echo do_shortcode('[spacer height="40px"]');
    $footer_content .= '
        <div class="footer-container">
        <div class="footer-left">
            <span lang="en">
                <a href="/about-this-project/policies/terms-of-use/">TERMS OF USE</a> ✶ 
                <a href="/about-this-project/policies/copyright-policy/">COPYRIGHT</a> ✶ 
                <a href="/about-this-project/policies/privacy-policy/">PRIVACY</a> ✶ 
                <a href="/contribute/upload/">UPLOAD</a> ✶ 
                <a href="/contact">CONTACT</a>
            </span>
        </div>
        <div class="footer-right">
            <a href="/index.php?tag_ID=4634" style="text-decoration: none;">
            <span lang="he" style="font-weight: normal;">&#x1FAAC;&#xFE0E; בסיעתא דארעא</span>
            </a>
        </div>
        </div>';
	return $footer_content;
}
*/

/*
function bfa_footer_output($footer_content) {
    global $bfa_ata;

    // Render the form content via shortcode
    $form_html = do_shortcode('[xyz-ihs snippet="Subscribe"]');

    // Add a hidden container and auto-reveal script, with reserved height
    $footer_content .= '
        <div class="subscribe-block" style="margin-bottom: 2em;">
            <div id="subscribe-form-wrapper" class="subscribe-form-wrappa">
                <div id="subscribe-form-container" style="display: none;">
                    ' . $form_html . '
                </div>
            </div>
        </div>
        <script>
        document.addEventListener("DOMContentLoaded", function () {
            setTimeout(function () {
                const container = document.getElementById("subscribe-form-container");
                if (container) {
                    container.style.display = "block";
                }
            }, 1000); // 1000 milliseconds = 1 second
        });
        </script>
        ';

    // Spacer before footer content
    $footer_content .= do_shortcode('[spacer height="40px"]');

    // Footer HTML
    $footer_content .= '
        <div class="footer-container">
            <div class="footer-left">
                <span lang="en">
                    <a href="/?p=8011">TERMS OF USE</a> ✶ 
                    <a href="/?p=8016">COPYRIGHT</a> ✶ 
                    <a href="/?p=8008">PRIVACY</a> ✶ 
                    <a href="/?p=781">UPLOAD</a> ✶ 
                    <a href="/?p=28454">SUPPORT THIS PROJECT</a> ✶                     
                    <a href="/?p=76">CONTACT</a>
                </span>
            </div>
            <div class="footer-right">
                <a href="/index.php?tag_ID=4634" style="text-decoration: none;">
                    <span class="arets" lang="heb-Hebr" style="font-weight: normal;">&#x1FAAC;&#xFE0E; בסיעתא דארעא</span>
                </a>
            </div>
        </div>';

    return $footer_content;
}

*/

function bfa_footer_output($footer_content) {
    global $bfa_ata;

    // Render the subscription form
    $form_html = do_shortcode('[xyz-ihs snippet="Subscribe"]');

    // Only show the Pushke widget on posts and archive-like views
    $show_pushke = ! is_front_page() && ! is_page();

    // Begin footer top section
    $footer_content .= '
        <div class="footer-top-row">
            <div class="subscribe-block">
                <div id="subscribe-form-wrapper" class="subscribe-form-wrappa">
                    <div id="subscribe-form-container" style="display:none;">
                        ' . $form_html . '
                    </div>
                </div>
            </div>';

    if ( $show_pushke ) {

        $footer_content .= '
            <div class="pushke-block">
                ' . do_shortcode('[xyz-ihs snippet="Pushke-post-footer"]') . '
            </div>';

    }

    $footer_content .= '
        </div>

        <script>
        document.addEventListener("DOMContentLoaded", function () {
            setTimeout(function () {
                const container = document.getElementById("subscribe-form-container");
                if (container) {
                    container.style.display = "block";
                }
            }, 1000);
        });
        </script>
    ';

    // Spacer before footer content
    $footer_content .= do_shortcode('[spacer height="40px"]');

    // Footer HTML
    $footer_content .= '
        <div class="footer-container">
            <div class="footer-left">
                <span lang="en">
                    <a href="/?p=8011">TERMS OF USE</a> ✶
                    <a href="/?p=8016">COPYRIGHT</a> ✶
                    <a href="/?p=8008">PRIVACY</a> ✶
                    <a href="/?p=781">UPLOAD</a> ✶
                    <a href="/?p=28454">SUPPORT THIS PROJECT</a> ✶
                    <a href="/?p=76">CONTACT</a>
                </span>
            </div>
            <div class="footer-right">
                <a href="/index.php?tag_ID=4634" style="text-decoration:none;">
                    <span class="arets" lang="heb-Hebr" style="font-weight:normal;">&#x1FAAC;&#xFE0E; בסיעתא דארעא</span>
                </a>
            </div>
        </div>';

    return $footer_content;
}
