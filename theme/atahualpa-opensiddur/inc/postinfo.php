<?php
/**
 * Open Siddur child theme: postinfo tags
 *
 * Open Siddur versions of Atahualpa's bfa_image_files() and bfa_postinfo(), plus
 * get_category_image_caption(). bfa_postinfo() fills in the %tags% used in
 * Atahualpa's postinfo settings: add new tags here.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function bfa_image_files($matches) {
	$templateURI = get_template_directory_uri(); 

	return '<img src="' . $templateURI . 
	'/images/icons/' . $matches[1] . '" alt="" style="width: 10px; height: 12px;" />';
}

function get_category_image_caption($category_id, $context = 'html') {
    $image_url = custom_get_category_image($category_id, 'full');
    if (!empty($image_url)) {
        $attachment_id = attachment_url_to_postid($image_url);
        if (!empty($attachment_id)) {
            $caption = wp_get_attachment_caption($attachment_id);
            if ($caption) {
                switch ($context) {
                    case 'attr':
                        return esc_attr($caption);
                    case 'html':
                        return wp_kses_post($caption);
                    default:
                        return $caption; // raw
                }
            }
        }
    }
    return '';
}

function bfa_postinfo($postinfo_string) {

	// one theme option needed below for nofollow trackback / RSS links yes/no
	global $bfa_ata, $post;

	/* replace date format escape placeholders(#) with the actual escpae
	character (=backslashes). This function removes all backslashes from
	post info strings to avoid issues with hosts that have magic_quotes_gpc ON.
	But we want to keep the backslashes inside date items, because they are
	needed to escape literal strings inside dates */
	// $postinfo_string = str_replace("#", "\\", $postinfo_string);
	$postinfo_string = str_replace("#", "\\", (string) $postinfo_string);

	$postinfo = $postinfo_string;

	// Author public name
	if ( strpos($postinfo_string,'%author%') !== FALSE ) {
		ob_start(); 
			if ( function_exists( 'coauthors_posts_links' ) ) { 
			    coauthors_posts_links(); 
			} else { 
			    the_author_posts_link(); 
			}
			/* coauthors_posts_links(); remmed out and added the above due to a fatal error reported */ 
			$author = ob_get_contents(); 
		ob_end_clean();
		$author = (string) $author;		
		$postinfo = str_replace("%author%", $author, $postinfo);
	}

	// Public name of Author who last modified a post, since WordPress 2.8. 
	// Check first if function is available (= if this is WP 2.8+)
	if ( function_exists('the_modified_author') ) { 
		if ( strpos($postinfo_string,'%modified-author%') !== FALSE ) {
			ob_start(); 
				the_modified_author(); 
				$modified_author = ob_get_contents(); 
			ob_end_clean();
			$modified_author = (string) $modified_author;	
			$postinfo = str_replace("%modified-author%", $modified_author, $postinfo);
		}
	}

	// Author about yourself
	if ( strpos($postinfo_string,'%author-description%') !== FALSE ) {
		ob_start(); 
			the_author_meta('description'); 
			$author_description = ob_get_contents(); 
		ob_end_clean();
		$author_description = (string) $author_description;		
		$postinfo = str_replace("%author-description%", $author_description, $postinfo);
	}

	// Author login name
	if ( strpos($postinfo_string,'%author-login%') !== FALSE ) {
		ob_start(); 
			the_author_meta('user_login'); 
			$author_login = ob_get_contents(); 
		ob_end_clean();
		$author_login = (string) $author_login;			
		$postinfo = str_replace("%author-login%", $author_login, $postinfo);
	}

	// Author first name
	if ( strpos($postinfo_string,'%author-firstname%') !== FALSE ) {
		ob_start(); 
			the_author_meta('first_name'); 
			$author_firstname = ob_get_contents(); 
		ob_end_clean();
		$author_firstname = (string) $author_firstname;		
		$postinfo = str_replace("%author-firstname%", $author_firstname, $postinfo);
	}

	// Author last name
	if ( strpos($postinfo_string,'%author-lastname%') !== FALSE ) {
		ob_start(); 
			the_author_meta('last_name'); 
			$author_lastname = ob_get_contents(); 
		ob_end_clean();
		$author_lastname = (string) $author_lastname;		
		$postinfo = str_replace("%author-lastname%", $author_lastname, $postinfo);
	}

	// Author nickname
	if ( strpos($postinfo_string,'%author-nickname%') !== FALSE ) {
		ob_start(); 
			the_author_meta('nickname'); 
		 	$author_nickname = ob_get_contents(); 
		ob_end_clean();
		$author_nickname = (string) $author_nickname;			
		$postinfo = str_replace("%author-nickname%", $author_nickname, $postinfo);
	}

	// Author ID
	if ( strpos($postinfo_string,'%author-id%') !== FALSE ) {
		ob_start(); 
			the_author_meta('ID'); 
			$author_ID = ob_get_contents(); 
		ob_end_clean();
		$author_ID = (string) $author_ID;		
		$postinfo = str_replace("%author-id%", $author_ID, $postinfo);
	}
	

	// Author email address, clear text in HTML source code
	if ( strpos($postinfo_string,'%author-email-clear%') !== FALSE ) {
		ob_start(); 
			the_author_meta('email'); 
			$author_email_clear = ob_get_contents(); 
		ob_end_clean();
		$author_email_clear = (string) $author_email_clear;			
		$postinfo = str_replace("%author-email-clear%", $author_email_clear, $postinfo);
	}

	// Author email address obfuscated
/*	if ( strpos($postinfo_string,'%author-email%') !== FALSE ) {
		$postinfo = str_replace("%author-email%", antispambot(get_the_author_email()), $postinfo);
	}
*/

// Author email address obfuscated
if ( strpos($postinfo_string,'%author-email%') !== FALSE ) {
	$postinfo = str_replace(
		"%author-email%",
		antispambot( get_the_author_meta('user_email') ),
		$postinfo
	);
}


	// Author website URL
	if ( strpos($postinfo_string,'%author-url%') !== FALSE ) {
		ob_start(); 
			the_author_meta('url'); 
			$author_url = ob_get_contents(); 
		ob_end_clean();
		$author_url = (string) $author_url;			
		$postinfo = str_replace("%author-url%", $author_url, $postinfo);
	}

	// Author website link
	if ( strpos($postinfo_string,'%author-link%') !== FALSE ) {
		ob_start(); 
			coauthors_posts_links();
			$author_link = ob_get_contents(); 
		ob_end_clean();
		$author_link = (string) $author_link;				
		$postinfo = str_replace("%author-link%", $author_link, $postinfo);
	}
	
	
	// Featured full image link
	if ( strpos($postinfo_string,'%full-image-link%') !== FALSE ) {
		ob_start(); 
			the_post_thumbnail_url('full'); 
			//the_post_thumbnail_url('medium'); 
			// wp_get_attachment_url( get_post_thumbnail_id($post->ID), 'medium' );
			$full_image_link = ob_get_contents(); 
		ob_end_clean();
		$full_image_link = (string) $full_image_link;				
		$postinfo = str_replace("%full-image-link%", $full_image_link, $postinfo);
	}
	
	// Featured medium image link
	if ( strpos($postinfo_string,'%medium-image-link%') !== FALSE ) {
		ob_start(); 
			//the_post_thumbnail_url('featured_image_URL'); 
			the_post_thumbnail_url('medium'); 
			// wp_get_attachment_url( get_post_thumbnail_id($post->ID), 'medium' );
			$medium_image_link = ob_get_contents(); 
		ob_end_clean();
		$medium_image_link = (string) $medium_image_link;			
		$postinfo = str_replace("%medium-image-link%", $medium_image_link, $postinfo);
	}
	
		// Featured small image link
	if ( strpos($postinfo_string,'%small-image-link%') !== FALSE ) {
		ob_start(); 
			the_post_thumbnail_url('thumbnail'); 
			$small_image_link = ob_get_contents(); 
		ob_end_clean();
		$small_image_link = (string) $small_image_link;			
		$postinfo = str_replace("%small-image-link%", $small_image_link, $postinfo);
	}
	
	
	// Featured image caption
	if ( strpos($postinfo_string,'%image-caption%') !== FALSE ) {
		ob_start(); 
			the_post_thumbnail_caption(); 
			$image_caption = ob_get_contents(); 
		ob_end_clean();
		$image_caption = (string) $image_caption;		
		$postinfo = str_replace("%image-caption%", $image_caption, $postinfo);
	}
	

    // Category image link
    if (is_category() && strpos($postinfo_string, '%category-image-link%') !== FALSE) {
        $category_id = get_queried_object_id(); // Get the current category ID
        $category_image_data = get_category_image($category_id); // Get the category image data
        $category_image_url = $category_image_data['url']; // Extract the URL of the category image
        $postinfo = str_replace("%category-image-link%", (string) $category_image_url, $postinfo);
    }


    // Category image caption
    if (is_category() && strpos($postinfo_string, '%category-image-caption%') !== FALSE) {
        $category_id = get_queried_object_id(); // Get the current category ID
        $category_image_caption = get_category_image_caption($category_id); // Get the caption of the category image (but what if empty?)
        if (!$category_image_caption) { 
            $category_image_caption = '&#x1F9FF;';
        }
        $postinfo = str_replace("%category-image-caption%", (string) $category_image_caption, $postinfo);
    }	
    
    // Category ID
    if (is_category() && strpos($postinfo_string, '%category-id%') !== FALSE) {
        $category_id = get_queried_object_id(); // Get the current category ID
        $postinfo = str_replace("%category-id%", (string) $category_id, $postinfo);
    }    
	
	// Author posts archive link
	if ( strpos($postinfo_string,'%author-posts-link%') !== FALSE ) {
		ob_start(); 
			coauthors_posts_links();
			$author_posts_link = ob_get_contents(); 
		ob_end_clean();
		$author_posts_link = (string) $author_posts_link;		
		$postinfo = str_replace("%author-posts-link%", $author_posts_link, $postinfo);
	}
	
	//  LEGACY: %author-linked% replaced by %author-posts-link% in 3.3.2, but displays the same: Author posts archive link
	if ( strpos($postinfo_string,'%author-linked%') !== FALSE ) {
		ob_start(); 
			the_author_posts_link(); 
			$author_posts_link = ob_get_contents(); 
		ob_end_clean();
		$author_posts_link = (string) $author_posts_link;		
		$postinfo = str_replace("%author-linked%", $author_posts_link, $postinfo);
	}

	// Author post count
	if ( strpos($postinfo_string,'%author-post-count%') !== FALSE ) {
		ob_start(); 
			the_author_posts(); 
			$author_post_count = ob_get_contents(); 
		ob_end_clean();
		$author_post_count = (string) $author_post_count;		
		$postinfo = str_replace("%author-post-count%", $author_post_count, $postinfo);
	}

	// Author AOL Instant Messenger screenname
	if ( strpos($postinfo_string,'%author-aim%') !== FALSE ) {
		ob_start(); 
			the_author_meta('aim'); 
			$author_aim = ob_get_contents(); 
		ob_end_clean();
		$author_aim = (string) $author_aim;
		$postinfo = str_replace("%author-aim%", $author_aim, $postinfo);
	}

	// Author Yahoo IM ID
	if ( strpos($postinfo_string,'%author-yim%') !== FALSE ) {
		ob_start(); 
			the_author_meta('yim'); 
			$author_yim = ob_get_contents(); 
		ob_end_clean();
		$author_yim = (string) $author_yim;
		$postinfo = str_replace("%author-yim%", $author_yim, $postinfo);
	}

    // Author Gravatar 
    if (strpos($postinfo_string, '%gravatar%') !== FALSE) { 
        $gravatar = get_avatar(get_the_author_meta('ID'), 30); 
        $postinfo = str_replace("%gravatar%", (string) $gravatar, $postinfo); 
    }  
	
	// Date & Time
	if ( strpos($postinfo_string,'%date(') !== FALSE ) {
		$postinfo = preg_replace_callback("/%date\((.*?)'(.*?)'(.*?)\)%/is","bfa_parse_date_callback",$postinfo);
	}

	// Date & Time, last modified
	if ( strpos($postinfo_string,'%date-modified(') !== FALSE ) {
		$postinfo = preg_replace_callback("/%date-modified\((.*?)'(.*?)'(.*?)\)%/is","bfa_parse_date_modified_callback",$postinfo);
	}	

// Tags, linked - sorted alpha-numerically by slug
/*
if (strpos($postinfo_string, '%tags-linked') !== FALSE) {
    while (strpos($postinfo, '%tags-linked') !== FALSE) {
        $tag_link_options = preg_match("/(.*)%tags-linked\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i", $postinfo_string, $tag_link_matches);
        
        $posttags = get_the_tags(); // Retrieve tags

        if ($posttags) {
            // Sort tags by slug alpha-numerically
            usort($posttags, function($a, $b) {
                return strcasecmp($a->slug, $b->slug); // Case-insensitive comparison
            });

            // Build the sorted list of tags with links
            $tag_links = array_map(function($tag) use ($tag_link_matches) {
                return '<a href="' . get_tag_link($tag->term_id) . '">' . esc_html($tag->name) . '</a>';
            }, $posttags);

            // Combine tags with the separator from $tag_link_matches[4]
            $tags_linked = implode($tag_link_matches[4], $tag_links);
        } else {
            $tags_linked = '';
        }

        // Replace the placeholder with the generated tag links
        $postinfo = preg_replace("/(.*)%tags-linked\((.*?)\)%(.*)/i", "\${1}" . $tags_linked . "\${3}", $postinfo);
    }	
}
*/

// Tags, linked - sorted alpha-numerically by slug
if ( strpos($postinfo_string, '%tags-linked') !== FALSE ) {
	while ( strpos($postinfo, '%tags-linked') !== FALSE ) {

		$tags_linked = ''; // RESET accumulator

		if ( ! preg_match(
			"/(.*)%tags-linked\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
			$postinfo_string,
			$tag_link_matches
		) ) {
			break; // malformed placeholder, fail safely
		}

		$posttags = get_the_tags();

		if ( $posttags ) {
			usort($posttags, function($a, $b) {
				return strcasecmp($a->slug, $b->slug);
			});

			$tag_links = array();
			foreach ( $posttags as $tag ) {
				$tag_links[] =
					'<a href="' . get_tag_link($tag->term_id) . '">' .
					esc_html($tag->name) .
					'</a>';
			}

			$tags_linked = implode($tag_link_matches[4], $tag_links);
		}

		$postinfo = preg_replace(
			"/(.*)%tags-linked\((.*?)\)%(.*)/i",
			"\${1}" . $tags_linked . "\${3}",
			$postinfo
		);
	}
}


	// Tags, linked. If post has no tags, categories are displayed instead -  since WP 2.3
/*	if ( strpos($postinfo_string,'%tags-cats-linked') !== FALSE ) {
		while ( strpos($postinfo,'%tags-cats-linked') !== FALSE ) {
			$tag_link_options = preg_match("/(.*)%tags-cats-linked\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
			$postinfo_string,$tag_link_matches);
			ob_start(); 
				the_tags($tag_link_matches[2], $tag_link_matches[4], $tag_link_matches[6]); 
				$tags_cats_linked = ob_get_contents(); 
			ob_end_clean();
			$postinfo = preg_replace("/(.*)%tags-cats-linked\((.*?)\)%(.*)/i", "\${1}" .
			$tags_cats_linked. "\${3}", $postinfo);
		}
	}
*/

// Tags, linked. If post has no tags, categories are displayed instead
if ( strpos($postinfo_string,'%tags-cats-linked') !== FALSE ) {
	while ( strpos($postinfo,'%tags-cats-linked') !== FALSE ) {

		if ( ! preg_match(
			"/(.*)%tags-cats-linked\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
			$postinfo_string,
			$tag_link_matches
		) ) {
			break;
		}

		ob_start();
			the_tags(
				$tag_link_matches[2],
				$tag_link_matches[4],
				$tag_link_matches[6]
			);
			$tags_cats_linked = ob_get_contents();
		ob_end_clean();

		$postinfo = preg_replace(
			"/(.*)%tags-cats-linked\((.*?)\)%(.*)/i",
			"\${1}" . $tags_cats_linked . "\${3}",
			$postinfo
		);
	}
}

	// Tags, not linked - since WP 2.3
/*	if ( strpos($postinfo_string,'%tags(') !== FALSE ) {
		while ( strpos($postinfo,'%tags(') !== FALSE ) {
		
			$tag_options = preg_match("/(.*)%tags\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
			$postinfo_string,$tag_matches);
			$posttags = get_the_tags();
		
			if ($posttags) { 
				foreach($posttags as $tag) {
				$tag_list .= $tag->name . $tag_matches[4]; 
				}
				// remove last separator
				$tag_list = preg_replace("/".$tag_matches[4]."$/mi", "", $tag_list);
				$tags = $tag_matches[2] . $tag_list . $tag_matches[6];
			} else { 
				$tags = ""; 
			}
			$postinfo = preg_replace("/(.*)%tags\((.*?)\)%(.*)/i", "\${1}" .$tags.
			"\${3}", $postinfo);
		}		
	}
*/

// Tags, not linked - since WP 2.3
if ( strpos($postinfo_string,'%tags(') !== FALSE ) {
	while ( strpos($postinfo,'%tags(') !== FALSE ) {

		if ( ! preg_match(
			"/(.*)%tags\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
			$postinfo_string,
			$tag_matches
		) ) {
			break;
		}

		$tag_list = ''; // INITIALIZE
		$tags     = '';

		$posttags = get_the_tags();

		if ( $posttags ) {
			foreach ( $posttags as $tag ) {
				$tag_list .= $tag->name . $tag_matches[4];
			}

			// remove last separator
			$tag_list = preg_replace(
				"/" . preg_quote($tag_matches[4], '/') . "$/mi",
				"",
				$tag_list
			);

			$tags = $tag_matches[2] . $tag_list . $tag_matches[6];
		}

		$postinfo = preg_replace(
			"/(.*)%tags\((.*?)\)%(.*)/i",
			"\${1}" . $tags . "\${3}",
			$postinfo
		);
	}
}

	// 1st category, unlinked
/*	if ( strpos($postinfo_string,'%category%') !== FALSE ) {
		$all_categories = get_the_category(); 
		$category = $all_categories[0]->cat_name;
		$category_notlinked = $category; 
		$postinfo = str_replace("%category%", $category_notlinked, $postinfo);
	}
*/

if ( strpos($postinfo_string, '%category%') !== FALSE ) {
    $all_categories = get_the_category();
    $category_name  = $all_categories[0]->cat_name ?? '';
    $postinfo = str_replace("%category%", (string) $category_name, $postinfo);
}



	// 1st category, linked
/*	if ( strpos($postinfo_string,'%category-linked%') !== FALSE ) {
		$all_categories = get_the_category(); 
		$category = $all_categories[0]->cat_name;
		$category_linked = '<a class="'.$category . '" href="' . get_category_link($all_categories[0]->cat_ID) .
        '">' . $category . '</a>';
		$postinfo = str_replace("%category-linked%", $category_linked, $postinfo);
	}
*/

if ( strpos($postinfo_string, '%category-linked%') !== FALSE ) {
    $all_categories = get_the_category();
    $cat            = $all_categories[0] ?? null;

    if ( $cat ) {
        $link = get_category_link($cat->term_id);
        $category_linked = is_wp_error($link)
            ? ''
            : '<a class="' . esc_attr($cat->slug) . '" href="' . esc_url($link) . '">' .
              esc_html($cat->cat_name) . '</a>';
    } else {
        $category_linked = '';
    }

    $postinfo = str_replace("%category-linked%", $category_linked, $postinfo);
}


	// Categories, linked with class name added 
/*	$categories_linked = '';
	if ( strpos($postinfo_string,'%categories-linked') !== FALSE ) {
		while ( strpos($postinfo,'%categories-linked') !== FALSE ) {
			$category_linked_separator = preg_match("/(.*)%categories-linked\('(.*?)'\)(.*)/i",
	        $postinfo_string,$category_linked_matches);
			ob_start(); 
			$categories = get_the_category();
			$items_in_categories = count($categories);
			$output = '';
			$categories_count = $items_in_categories;
			if($categories){
				foreach($categories as $category) { 
					$categories_count -= 1;
					if ($categories_count) { 
					  $seperator = $category_linked_matches[2];
					  }
					else {$seperator = '';}
					$categories_linked .= '<a class="'.$category->slug . '" href="'.get_category_link( $category->term_id ).'" title="' . esc_attr( $category->name ) . '">'.$category->cat_name.$seperator.'</a>';
				}
			}
			ob_end_clean();
			$postinfo = preg_replace("/(.*)%categories-linked\((.*?)\)%(.*)/i", "\${1}" .
    	    $categories_linked. "\${3}", $postinfo);
		}
	}
*/

if ( strpos($postinfo_string, '%categories-linked') !== FALSE ) {
    while ( strpos($postinfo, '%categories-linked') !== FALSE ) {

        preg_match(
            "/(.*)%categories-linked\('(.*?)'\)(.*)/i",
            $postinfo_string,
            $category_linked_matches
        );

        $separator = $category_linked_matches[2] ?? '';
        $categories_linked = '';

        $categories = get_the_category();

        if ( $categories ) {
            $count = count($categories);
            foreach ( $categories as $category ) {
                $count--;
                $sep = $count ? $separator : '';
                $categories_linked .=
                    '<a class="' . esc_attr($category->slug) . '" href="' .
                    esc_url(get_category_link($category->term_id)) . '">' .
                    esc_html($category->cat_name) . $sep . '</a>';
            }
        }

        $postinfo = preg_replace(
            "/(.*)%categories-linked\((.*?)\)%(.*)/i",
            "\${1}{$categories_linked}\${3}",
            $postinfo
        );
    }
}




	// Categories, not linked
/*	if ( strpos($postinfo_string,'%categories(') !== FALSE ) {
		while ( strpos($postinfo,'%categories(') !== FALSE ) {
			$category_separator = preg_match("/(.*)%categories\('(.*?)'\)(.*)/i",
	        $postinfo_string,$category_matches);
			$categories = "";
			foreach((get_the_category()) as $category) { 
				$categories .= $category->cat_name . $category_matches[2]; 
			} 
			// remove last separator
			$categories = preg_replace("/".$category_matches[2]."$/mi", "", $categories);
			$postinfo = preg_replace("/(.*)%categories\((.*?)\)%(.*)/i", "\${1}" .
	        $categories. "\${3}", $postinfo);
		}
	}
*/

if ( strpos($postinfo_string, '%categories(') !== FALSE ) {
    while ( strpos($postinfo, '%categories(') !== FALSE ) {

        preg_match(
            "/(.*)%categories\('(.*?)'\)(.*)/i",
            $postinfo_string,
            $category_matches
        );

        $separator  = $category_matches[2] ?? '';
        $categories = '';

        foreach ( (array) get_the_category() as $category ) {
            $categories .= $category->cat_name . $separator;
        }

        if ( $separator !== '' ) {
            $categories = preg_replace(
                "/" . preg_quote($separator, '/') . "$/",
                "",
                $categories
            );
        }

        $postinfo = preg_replace(
            "/(.*)%categories\((.*?)\)%(.*)/i",
            "\${1}{$categories}\${3}",
            $postinfo
        );
    }
}

	// Comment link
/*	if ( strpos($postinfo_string,'%comments(') !== FALSE ) {
		while ( strpos($postinfo,'%comments(') !== FALSE ) {
		
			$comment_options = preg_match("/(.*)%comments\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
	        $postinfo_string,$comment_matches);
        
			if ( !comments_open() AND $comment_matches[8] == "dontshow" ) { 
				$comment_link = ''; 
			} else { 
				ob_start(); 
					comments_popup_link($comment_matches[2], $comment_matches[4],
    	     		 $comment_matches[6], 'comments-link', $comment_matches[8]);
					$comment_link = ob_get_contents(); 
				ob_end_clean(); 
			}

			if (!comments_open() ) {
				if ($post->comment_count == 0) {
					$comment_link = '<strong>' . $comment_matches[8] . '</strong>';
				} else {
					$comment_link = $comment_link . ' - <strong>(' . $comment_matches[8] . ')</strong>';
					}
			}
			if ( !comments_open() AND $comment_matches[8] == "dontshow" ) { 
				$comment_link = ''; 
			}
		
			$postinfo = preg_replace("/(.*)%comments\((.*?)\)%(.*)/i", "\${1}" .
    	    $comment_link. "\${3}", $postinfo);
        }
	}
*/

if ( strpos($postinfo_string, '%comments(') !== FALSE ) {
    while ( strpos($postinfo, '%comments(') !== FALSE ) {

        preg_match(
            "/(.*)%comments\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
            $postinfo_string,
            $comment_matches
        );

        $no_comments_text = $comment_matches[8] ?? '';

        if ( !comments_open() && $no_comments_text === 'dontshow' ) {
            $comment_link = '';
        } else {
            ob_start();
                comments_popup_link(
                    $comment_matches[2] ?? '',
                    $comment_matches[4] ?? '',
                    $comment_matches[6] ?? '',
                    'comments-link',
                    $no_comments_text
                );
                $comment_link = ob_get_contents();
            ob_end_clean();
        }

        $comment_link = (string) $comment_link;

        if ( !comments_open() ) {
            if ( $post->comment_count == 0 ) {
                $comment_link = '<strong>' . esc_html($no_comments_text) . '</strong>';
            } else {
                $comment_link .= ' - <strong>(' . esc_html($no_comments_text) . ')</strong>';
            }
        }

        $postinfo = preg_replace(
            "/(.*)%comments\((.*?)\)%(.*)/i",
            "\${1}{$comment_link}\${3}",
            $postinfo
        );
    }
}



	// Comments Feed link
/*	if ( strpos($postinfo_string,'%comments-rss') !== FALSE ) {
		while ( strpos($postinfo,'%comments-rss') !== FALSE ) {
		
			$comments_rss_link_text = preg_match("/(.*)%comments-rss\('(.*?)'(.*)/i",
	        $postinfo_string,$comments_rss_matches);
        
			ob_start(); 
				post_comments_feed_link($comments_rss_matches[2]); 
				$comments_rss_link = ob_get_contents(); 
			ob_end_clean();
			
			// make link nofollow if set in theme options
			if ( $bfa_ata['nofollow'] == "Yes" ) 
				$comments_rss_link = str_replace('href=', 'rel="nofollow" href=', $comments_rss_link);
			
			$postinfo = preg_replace("/(.*)%comments-rss\((.*?)\)%(.*)/i", "\${1}" .
        	$comments_rss_link. "\${3}", $postinfo);
		}
	}
*/

// Comments Feed link
if ( strpos($postinfo_string, '%comments-rss') !== FALSE ) {
    while ( strpos($postinfo, '%comments-rss') !== FALSE ) {

        preg_match(
            "/(.*)%comments-rss\('(.*?)'(.*)/i",
            $postinfo_string,
            $comments_rss_matches
        );

        ob_start();
            post_comments_feed_link($comments_rss_matches[2] ?? '');
            $comments_rss_link = ob_get_contents();
        ob_end_clean();

        $comments_rss_link = (string) $comments_rss_link;

        if ( ($bfa_ata['nofollow'] ?? '') === 'Yes' ) {
            $comments_rss_link = str_replace(
                'href=',
                'rel="nofollow" href=',
                $comments_rss_link
            );
        }

        $postinfo = preg_replace(
            "/(.*)%comments-rss\((.*?)\)%(.*)/i",
            "\${1}{$comments_rss_link}\${3}",
            $postinfo
        );
    }
}



	// Trackback URL
/*	if ( strpos($postinfo_string,'%trackback%') !== FALSE ) {
		$trackback_url = trackback_url(FALSE);
		$postinfo = str_replace("%trackback%", $trackback_url, $postinfo);
	}
*/

if ( strpos($postinfo_string, '%trackback%') !== FALSE ) {
    $trackback_url = (string) trackback_url(FALSE);
    $postinfo = str_replace("%trackback%", $trackback_url, $postinfo);
}



	// Trackback Link
/*	if ( strpos($postinfo_string,'%trackback-linked(') !== FALSE ) {
		while ( strpos($postinfo,'%trackback-linked(') !== FALSE ) {
			$trackback_url = trackback_url(FALSE);
			$trackback_link_text = preg_match("/(.*)%trackback-linked\('(.*?)'(.*)/i",
   	     $postinfo_string,$trackback_matches);
			$trackback_link = '<a href="' . $trackback_url . '">' . $trackback_matches[2] . '</a>';
		
			// make link nofollow if set in theme options
			if ( $bfa_ata['nofollow'] == "Yes" ) {
				$trackback_link = str_replace('href=', 'rel="nofollow" href=', $trackback_link); 
			}
		
			$postinfo = preg_replace("/(.*)%trackback-linked\((.*?)\)%(.*)/i", "\${1}" .
	        $trackback_link. "\${3}", $postinfo);
		}
	}
*/

if ( strpos($postinfo_string, '%trackback-linked(') !== FALSE ) {
    while ( strpos($postinfo, '%trackback-linked(') !== FALSE ) {

        $trackback_url = (string) trackback_url(FALSE);

        preg_match(
            "/(.*)%trackback-linked\('(.*?)'(.*)/i",
            $postinfo_string,
            $trackback_matches
        );

        $trackback_link = '<a href="' . $trackback_url . '">' .
                          ($trackback_matches[2] ?? '') .
                          '</a>';

        if ( ($bfa_ata['nofollow'] ?? '') === 'Yes' ) {
            $trackback_link = str_replace(
                'href=',
                'rel="nofollow" href=',
                $trackback_link
            );
        }

        $postinfo = preg_replace(
            "/(.*)%trackback-linked\((.*?)\)%(.*)/i",
            "\${1}{$trackback_link}\${3}",
            $postinfo
        );
    }
}


	// Trackback RDF
/*	if ( strpos($postinfo_string,'%trackback-rdf%') !== FALSE ) {
		ob_start(); 
			trackback_rdf(); 
			$trackback_rdf = "<!-- " . ob_get_contents() . " -->"; 
		ob_end_clean();
		$postinfo = str_replace("%trackback-rdf%", $trackback_rdf, $postinfo);
	}
*/

if ( strpos($postinfo_string, '%trackback-rdf%') !== FALSE ) {
    ob_start();
        trackback_rdf();
        $trackback_rdf = "<!-- " . ob_get_contents() . " -->";
    ob_end_clean();

    $trackback_rdf = (string) $trackback_rdf;

    $postinfo = str_replace("%trackback-rdf%", $trackback_rdf, $postinfo);
}



	// Permalink
/*	if ( strpos($postinfo_string,'%permalink%') !== FALSE ) {
		ob_start(); 
			the_permalink(); 
			$permalink = ob_get_contents(); 
		ob_end_clean();
		$postinfo = str_replace("%permalink%", $permalink, $postinfo);
	}
*/
    if ( strpos($postinfo_string, '%permalink%') !== FALSE ) {
        ob_start();
            the_permalink();
            $permalink = ob_get_contents();
        ob_end_clean();

        $permalink = (string) $permalink;

        $postinfo = str_replace("%permalink%", $permalink, $postinfo);
    }

	// Post ID
/*	if ( strpos($postinfo_string,'%post-id%') !== FALSE ) {
		ob_start(); 
			the_ID(); 
			$post_id = ob_get_contents(); 
		ob_end_clean();
		$postinfo = str_replace("%post-id%", $post_id, $postinfo);
	}
*/

    if ( strpos($postinfo_string, '%post-id%') !== FALSE ) {
        ob_start();
            the_ID();
            $post_id = ob_get_contents();
        ob_end_clean();

        $post_id = (string) $post_id;

        $postinfo = str_replace("%post-id%", $post_id, $postinfo);
    }
	
	// Post Slug
    if ( strpos($postinfo_string, '%post-slug%') !== FALSE ) {
        $post_slug = (string) get_post_field('post_name', get_post());
        $postinfo  = str_replace("%post-slug%", $post_slug, $postinfo);
    }

	// Source and translation date rows for the byline ("Source date:", "Translated:"),
	// empty rows left out. %dates-rows% adds, on a date spanning more than one year,
	// an invitation to help date it more precisely; %dates-rows-brief% (for lists) doesn't.
	// Provided by the Open Siddur Site Functions plugin (includes/post-dates.php).
    if ( strpos($postinfo_string, '%dates-rows%') !== FALSE ) {
        $dates_rows = function_exists('opensiddur_dates_rows_html') ? opensiddur_dates_rows_html( get_post(), is_singular() ) : '';
        $postinfo = str_replace("%dates-rows%", $dates_rows, $postinfo);
    }
    if ( strpos($postinfo_string, '%dates-rows-brief%') !== FALSE ) {
        $dates_rows = function_exists('opensiddur_dates_rows_html') ? opensiddur_dates_rows_html( get_post(), false ) : '';
        $postinfo = str_replace("%dates-rows-brief%", $dates_rows, $postinfo);
    }

	// The footer's "Last revised:" line: when the post's text last changed, or
	// nothing when that isn't known or isn't later than the date it was shared.
    if ( strpos($postinfo_string, '%content-modified-line%') !== FALSE ) {
        $content_modified = function_exists('opensiddur_content_modified_line_html') ? opensiddur_content_modified_line_html( get_post() ) : '';
        $postinfo = str_replace("%content-modified-line%", $content_modified, $postinfo);
    }

	// Link to this post's JSON backup file on GitHub (empty until the file is there).
	// Provided by the Open Siddur Site Functions plugin (includes/json-backups.php).
    if ( strpos($postinfo_string, '%json-backup-link%') !== FALSE ) {
        $json_backup_link = function_exists('opensiddur_json_backup_link_html') ? opensiddur_json_backup_link_html( get_post() ) : '';
        $postinfo = str_replace("%json-backup-link%", $json_backup_link, $postinfo);
    }
/*
	if ( strpos($postinfo_string,'%post-slug%') !== FALSE ) {
		ob_start(); 
			$post_slug = get_post_field( 'post_name', get_post() );
			// $post_slug = ob_get_contents(); 
		ob_end_clean();
		$postinfo = str_replace("%post-slug%", $post_slug, $postinfo);
	}
*/
	// Post Title
/*	if ( strpos($postinfo_string,'%post-title%') !== FALSE ) {
		ob_start(); 
			the_title(); 
			$post_title = ob_get_contents(); 
		ob_end_clean();
		$postinfo = str_replace("%post-title%", $post_title, $postinfo);
	}
*/

    if ( strpos($postinfo_string, '%post-title%') !== FALSE ) {
        ob_start();
            the_title();
            $post_title = ob_get_contents();
        ob_end_clean();

        $post_title = (string) $post_title;

        $postinfo = str_replace("%post-title%", $post_title, $postinfo);
    }


	// Post Excerpt
	if ( strpos($postinfo_string,'%post-excerpt%') !== FALSE ) {
		ob_start(); 
			the_excerpt(); 
			$post_excerpt = ob_get_contents(); 
		ob_end_clean();
		// $postinfo = str_replace("%post-excerpt%", $post_excerpt, $postinfo);
		$postinfo = str_replace(
            "%post-excerpt%",
            (string) $post_excerpt,
            $postinfo
        );
	} 

	// Edit post
	if ( strpos($postinfo_string,'%edit(') !== FALSE ) {
		while ( strpos($postinfo,'%edit(') !== FALSE ) {
			$edit_options = preg_match("/(.*)%edit\('(.*?)'(.*?)'(.*?)'(.*?)'(.*?)'(.*)/i",
	        $postinfo_string,$edit_matches);
			ob_start(); 
				edit_post_link($edit_matches[4], $edit_matches[2], $edit_matches[6]);
	        	$edit_link = ob_get_contents();
			ob_end_clean();
			$postinfo = preg_replace("/(.*)%edit\((.*?)\)%(.*)/i", "\${1}" .
   	     $edit_link. "\${3}", $postinfo);
		}
	}

	// Print
	if ( strpos($postinfo_string,'%print(') !== FALSE ) {
		while ( strpos($postinfo,'%print(') !== FALSE ) {
			$print_text = preg_match("/(.*)%print\('(.*?)'(.*)/i",$postinfo_string,$print_text_matches);
			$print_link = '<a href="javascript:window.print()">' .$print_text_matches[2]. '</a>';
			$postinfo = preg_replace("/(.*)%print\((.*?)\)%(.*)/i", "\${1}" .
	        $print_link. "\${3}", $postinfo);
		}
	}

	// For the "WP-Email" plugin
	if ( strpos($postinfo_string,'%wp-email%') !== FALSE ) {
		$wp_email = ( function_exists('wp_email') ? email_link($email_post_text = '',
        $email_page_text = '', $echo = FALSE) : "" );
		// $postinfo = str_replace("%wp-email%", $wp_email, $postinfo);
		$postinfo = str_replace("%wp-email%", (string) $wp_email, $postinfo);
	}

	// For the "WP-Print" plugin
	if ( strpos($postinfo_string,'%wp-print%') !== FALSE ) {
		$wp_print = ( function_exists('wp_print') ? print_link($print_post_text = '',
        $print_page_text = '', $echo = FALSE) : "" );
		//$postinfo = str_replace("%wp-print%", $wp_print, $postinfo);
		$postinfo = str_replace("%wp-print%", (string) $wp_print, $postinfo);
	}

	// For the "WP-PostViews" plugin
	if ( strpos($postinfo_string,'%wp-postviews%') !== FALSE ) {
		$wp_postviews = ( function_exists('the_views') ? the_views($display = FALSE) : "" );
		//$postinfo = str_replace("%wp-postviews%", $wp_postviews, $postinfo);
		$postinfo = str_replace("%wp-postviews%", (string) $wp_postviews, $postinfo);
	}

	// For the "WP-PostRatings" plugin
	if ( strpos($postinfo_string,'%wp-postratings%') !== FALSE ) {
		$wp_postratings = ( function_exists('the_ratings') ?
        the_ratings($start_tag = 'span', $custom_id = 0, $display = FALSE) : "" );
		//$postinfo = str_replace("%wp-postratings%", $wp_postratings, $postinfo);
		$postinfo = str_replace("%wp-postratings%", (string) $wp_postratings, $postinfo);
	}

	// For the "Sociable" plugin
	if ( strpos($postinfo_string,'%sociable%') !== FALSE ) {
		ob_start(); 
			//$sociable = ( (function_exists('sociable_html2') AND function_exists( do_sociable() ) ) ? do_sociable() : "");
			$sociable = ( function_exists('do_sociable') ? (string) do_sociable() : "" );
			$sociable = ob_get_contents();
		ob_end_clean();
		$postinfo = str_replace("%sociable%", $sociable, $postinfo);
	}

	// For the "Share This" plugin
	if ( strpos($postinfo_string,'%share-this%') !== FALSE ) {
		ob_start();
			if ( function_exists('sharethis_button') ) { 
				sharethis_button(); 
				$share_this = ob_get_contents(); 
			} else { 
				$share_this = ""; 
			}
		ob_end_clean();
        // Ensure string for PHP 8+
        $share_this = (string) $share_this;
		$postinfo = str_replace("%share-this%", $share_this, $postinfo);
	} 

	// Images
	if ( strpos($postinfo_string,'<image(') !== FALSE ) 
		$postinfo = preg_replace_callback("|<image\((.*?)\)>|","bfa_image_files",$postinfo);

	/* The meta = ALL custom fields:values, formatted by Wordpress as
	unordered list <ul><li>..</li><li>..</li></ul> */
/*	if ( strpos($postinfo_string,'%meta%') !== FALSE ) {
		ob_start(); 
			the_meta(); 
			$the_meta = ob_get_contents(); 
		ob_end_clean();
		// 3.4.3.: remove bfa_ata metas */
/*		$the_meta = preg_replace("/<li>(.*)bfa_ata(.*)<\/li>/i", "", $the_meta);
		$postinfo = str_replace("%meta%", $the_meta, $postinfo);
	}
*/

    /* The meta = ALL custom fields:values, formatted by Wordpress as
    unordered list <ul><li>..</li><li>..</li></ul> */
    if ( strpos($postinfo_string, '%meta%') !== FALSE ) {

        ob_start();
            the_meta();
            $the_meta = ob_get_contents();
        ob_end_clean();

        // Ensure string for PHP 8+
        $the_meta = (string) $the_meta;

        // 3.4.3.: remove bfa_ata metas
        $the_meta = preg_replace(
            "/<li>(.*)bfa_ata(.*)<\/li>/i",
            "",
            $the_meta
        );

        $postinfo = str_replace("%meta%", $the_meta, $postinfo);
    }

	// Single post meta values, not formatted
	if ( strpos($postinfo_string,'%meta(') !== FALSE ) 
		$postinfo = preg_replace_callback("|%meta\('(.*?)'\)%|","bfa_meta_value",$postinfo);

	// Since 3.6.7, parse widget areas
	$postinfo = bfa_parse_widget_areas($postinfo);	
		
	return $postinfo;
}

