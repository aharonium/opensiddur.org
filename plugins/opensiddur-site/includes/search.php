<?php
/**
 * Open Siddur Site Functions: Ajax Search Pro
 *
 * Hebrew-aware indexing and query cleaning for Ajax Search Pro, and its result tweaks.
 *
 * Moved verbatim from the Atahualpa theme's functions.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * AJAX Search Pro functions
 */
 
function hebrew_unvocalize( $str ) {
    // PHP 8+ safety: guarantee string
    $str = (string) $str;
	$hebrew_common_ligatures = array(
		'ײַ' => 'ײ',
		'ﬠ' => 'ע',
		'ﬡ' => 'א',
		'ﬢ' => 'ד',
		'ﬣ' => 'ה',
		'ﬤ' => 'כ',
		'ﬥ' => 'ל',
		'ﬦ' => 'ם',
		'ﬧ' => 'ר',
		'ﬨ' => 'ת',
		'שׁ' => 'ש',
		'שׂ' => 'ש',
		'שּׁ' => 'ש',
		'שּׂ' => 'ש',
		'אַ' => 'א',
		'אָ' => 'א',
		'אּ' => 'א',
		'בּ' => 'ב',
		'גּ' => 'ג',
		'דּ' => 'ד',
		'הּ' => 'ה',
		'וּ' => 'ו',
		'זּ' => 'ז',
		'טּ' => 'ט',
		'יּ' => 'י',
		'ךּ' => 'ך',
		'כּ' => 'כ',
		'לּ' => 'ל',
		'מּ' => 'מ',
		'נּ' => 'נ',
		'סּ' => 'ס',
		'ףּ' => 'ף',
		'פּ' => 'פ',
		'צּ' => 'צ',
		'קּ' => 'ק',
		'רּ' => 'ר',
		'שּ' => 'ש',
		'תּ' => 'ת',
		'וֹ' => 'ו',
		'בֿ' => 'ב',
		'כֿ' => 'כ',
		'פֿ' => 'פ',
		'ﭏ' => 'אל'
	);
	$new_kw = trim( preg_replace('/\p{Mn}/u', '', $str) );
	foreach( $hebrew_common_ligatures as $word1 => $word2 ) {
		$new_kw = trim(str_replace( $word1, $word2, $new_kw ));
	}
	return $new_kw;
}

function asp_normalize_punctuation($str) {
    // Ensure string
    $str = (string) $str;

    // Remove common punctuation characters
    $str = preg_replace('/[-\'’"“”_.,:;!?(){}\[\]\/\\\\]/u', '', $str);

    return $str;
}

//remove diacritics from search index and search queries
add_filter('asp_indexing_keywords', 'diacritic_asp_indexing_keywords', 10, 1);
function diacritic_asp_indexing_keywords($keywords) {
	$new_kw_arr = array();

	foreach ($keywords as $keyword => $arr) {

		$new_kw = hebrew_unvocalize($keyword);
		$new_kw = asp_normalize_punctuation($new_kw);

		if ($new_kw != '') {
			if (!isset($new_kw_arr[$new_kw])) {
				$new_kw_arr[$new_kw] = array($new_kw, 1);
			} else {
				$new_kw_arr[$new_kw][1]++;
			}
		}
	}

	return $new_kw_arr;
}

add_filter('asp_search_phrase_after_cleaning', 'asp_clean_search_phrase', 10, 1);
function asp_clean_search_phrase($str) {

    $str = hebrew_unvocalize($str);
    $str = asp_normalize_punctuation($str);

    return $str;
}

// Show folder and tag icons before category and tag results in Ajax Search Pro
$GLOBALS['disable_new_status_in_titles'] = false;

add_filter('asp_results', 'asp_display_tax_name_in_results');
function asp_display_tax_name_in_results($results) {
    foreach ($results as $k => &$r) {
        if (isset($r->content_type)) {
            // Check for taxonomy terms
            if ($r->content_type == 'term') {
                $taxonomy = get_taxonomy($r->taxonomy);
                if ($taxonomy && !is_wp_error($taxonomy)) {
                    switch ($r->taxonomy) {
                        case 'category':
                            $name = "&#x1F4C1;"; // Folder emoji
                            break;
                        case 'post_tag':
                            $name = "&#x1F516;"; // Bookmark emoji
                            break;
                        default:
                            $name = esc_html($taxonomy->labels->name); // Default case for other taxonomies
                    }
                    $r->title = $name . " " . esc_html($r->title);
                }
            }
            // Check for author pages
            elseif ($r->content_type == 'user' || isset($r->user_id)) {
                $author_name = get_the_author_meta('display_name', $r->id);
                $r->title = "&#x270D; " . esc_html($author_name); // Writing hand emoji
            }
        }
    }
    return $results;
}


//scrolling fix for ajax search pro
add_action('wp_footer', 'asp_remove_wheels');
function asp_remove_wheels() {
	?>
	<script>
	jQuery(function($){
		$(".asp_main_container").on("asp_results_show", function(event, id, instance, phrase) { 
		  $('.asp_r .results').off('mousewheel');
		});
		$('.asp_r .results').off('mousewheel');
	});
	</script>
	<?php
}
