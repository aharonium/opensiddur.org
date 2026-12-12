<?php
/**
 * Plugin Name:       Open Siddur Upload Form
 * Description:       Companion to the Contact Form 7 upload form on opensiddur.org: splits it into steps, shows and hides conditional questions, suggests existing categories and tags, and checks conditional answers on the server.
 * Version:           1.0.5
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Requires Plugins:  contact-form-7
 * Author:            Aharon Varady (Open Siddur Project)
 * License:           LGPL-3.0-or-later
 * Text Domain:       opensiddur-upload-form
 */

defined( 'ABSPATH' ) || exit;

final class OS_Upload_Form {

	const VERSION    = '1.0.5';
	const MARKER     = 'os-upload-form';           // name of the hidden field that identifies the form
	const CRON_HOOK  = 'os_upload_form_build_terms';
	const OPT_VER    = 'os_upload_form_terms_ver';
	const TERMS_DIR  = 'opensiddur-upload';
	const TERMS_FILE = 'terms.json';

	public static function init() {
		add_filter( 'wpcf7_autop_or_not', [ __CLASS__, 'autop' ], 10, 2 );
		add_filter( 'wpcf7_form_elements', [ __CLASS__, 'maybe_enqueue' ] );
		add_filter( 'wpcf7_form_class_attr', [ __CLASS__, 'form_class' ] );
		add_filter( 'wpcf7_validate', [ __CLASS__, 'validate' ], 20, 2 );

		add_action( self::CRON_HOOK, [ __CLASS__, 'build_terms_file' ] );
		foreach ( [ 'created_term', 'edited_term', 'delete_term' ] as $hook ) {
			add_action( $hook, [ __CLASS__, 'terms_changed' ], 10, 3 );
		}

	}

	/* ------------------------------------------------------------------ *
	 * Which form is ours?
	 * ------------------------------------------------------------------ */

	private static function is_our_form( $form = null ) {
		if ( ! $form && class_exists( 'WPCF7_ContactForm' ) ) {
			$form = WPCF7_ContactForm::get_current();
		}
		if ( ! $form || ! method_exists( $form, 'prop' ) ) {
			return false;
		}
		return false !== strpos( (string) $form->prop( 'form' ), self::MARKER );
	}

	/** Turn off CF7's automatic <p> and <br> for this form only; the template is written as clean HTML. */
	public static function autop( $autop, $options = [] ) {
		if ( isset( $options['for'] ) && 'form' !== $options['for'] ) {
			return $autop;
		}
		return self::is_our_form() ? false : $autop;
	}

	public static function form_class( $class ) {
		if ( ! self::is_our_form() ) {
			return $class;
		}
		$class .= ' os-upload';
		if ( is_user_logged_in() ) {
			$class .= ' os-logged-in';
		}
		return $class;
	}

	/* ------------------------------------------------------------------ *
	 * Front-end assets (only on pages that show this form)
	 * ------------------------------------------------------------------ */

	public static function maybe_enqueue( $html ) {
		if ( false === strpos( $html, 'name="' . self::MARKER . '"' ) ) {
			return $html;
		}
		$url = plugin_dir_url( __FILE__ ) . 'assets/';
		wp_enqueue_style( 'os-upload-form', $url . 'upload-form.css', [], self::VERSION );
		wp_enqueue_script( 'os-upload-form', $url . 'upload-form.js', [], self::VERSION, true );
		wp_localize_script(
			'os-upload-form',
			'osUploadForm',
			[ 'termsUrl' => self::terms_url() ]
		);
		return $html;
	}

	/* ------------------------------------------------------------------ *
	 * Server-side checks for questions that are required only sometimes
	 * ------------------------------------------------------------------ */

	private static function posted( $name ) {
		if ( ! isset( $_POST[ $name ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- CF7 verifies the submission.
			return '';
		}
		$v = wp_unslash( $_POST[ $name ] ); // phpcs:ignore
		if ( is_array( $v ) ) {
			$v = implode( ' ', $v );
		}
		return trim( sanitize_text_field( $v ) );
	}

	private static function starts( $value, $prefix ) {
		return '' !== $value && 0 === strpos( $value, $prefix );
	}

	public static function validate( $result, $tags ) {
		if ( '' === self::posted( self::MARKER ) ) {
			return $result; // not our form
		}

		$by_name = [];
		foreach ( (array) $tags as $tag ) {
			if ( is_object( $tag ) && ! empty( $tag->name ) ) {
				$by_name[ $tag->name ] = $tag;
			}
		}
		$fail = function ( $name, $message ) use ( $result, $by_name ) {
			if ( isset( $by_name[ $name ] ) && $result->is_valid( $name ) ) {
				$result->invalidate( $by_name[ $name ], $message );
			}
		};

		$origin  = self::posted( 'os-origin' );
		$kind    = self::posted( 'os-kind' );
		$license = self::posted( 'os-license' );

		// Translations, transcriptions and adaptations need their original named.
		if ( self::starts( $origin, "It's my" ) && '' === self::posted( 'os-source-work' ) ) {
			$fail( 'os-source-work', __( 'Please name the original work and its author.', 'opensiddur-upload-form' ) );
		}

		// Translations and adaptations of someone else's work need its license and the creator's endorsement status.
		if ( self::starts( $origin, "It's my translation or adaptation of someone" ) ) {
			if ( '' === self::posted( 'os-source-license' ) ) {
				$fail( 'os-source-license', __( "Please choose the original's license.", 'opensiddur-upload-form' ) );
			}
			if ( '' === self::posted( 'os-endorsed' ) ) {
				$fail( 'os-endorsed', __( 'Please choose one.', 'opensiddur-upload-form' ) );
			}
		}

		// The font license is for fonts.
		if ( self::starts( $license, 'SIL Open Font' ) && ! self::starts( $kind, 'A font' ) ) {
			$fail( 'os-license', __( 'The SIL Open Font License is for fonts. Choose "A font" under "What kind of work is it?", or pick a Creative Commons license.', 'opensiddur-upload-form' ) );
		}

		return $result;
	}

	/* ------------------------------------------------------------------ *
	 * Category and tag suggestions: a static JSON file in uploads,
	 * rebuilt daily and shortly after any category or tag changes.
	 * A static file gets past page caching, Cloudflare and REST blocks.
	 * ------------------------------------------------------------------ */

	private static function terms_path() {
		$up = wp_upload_dir( null, false );
		return [
			'dir' => trailingslashit( $up['basedir'] ) . self::TERMS_DIR,
			'url' => trailingslashit( $up['baseurl'] ) . self::TERMS_DIR,
		];
	}

	private static function terms_url() {
		$p = self::terms_path();
		if ( ! file_exists( $p['dir'] . '/' . self::TERMS_FILE ) ) {
			self::build_terms_file();
		}
		return add_query_arg( 'v', (string) get_option( self::OPT_VER, '0' ), $p['url'] . '/' . self::TERMS_FILE );
	}

	private static function clean( $s ) {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	public static function build_terms_file() {
		$cats = get_terms( [ 'taxonomy' => 'category', 'hide_empty' => false ] );
		$tags = get_terms( [ 'taxonomy' => 'post_tag', 'hide_empty' => true ] );
		if ( is_wp_error( $cats ) || is_wp_error( $tags ) ) {
			return false;
		}

		$by_id = [];
		foreach ( $cats as $t ) {
			$by_id[ $t->term_id ] = $t;
		}
		$out_c = [];
		foreach ( $cats as $t ) {
			if ( 'uncategorized' === $t->slug ) {
				continue;
			}
			$path  = [ self::clean( $t->name ) ];
			$p     = $t->parent;
			$guard = 0;
			while ( $p && isset( $by_id[ $p ] ) && $guard++ < 20 ) {
				array_unshift( $path, self::clean( $by_id[ $p ]->name ) );
				$p = $by_id[ $p ]->parent;
			}
			$out_c[] = [
				'n' => self::clean( $t->name ),
				'p' => implode( ' › ', $path ),
				'c' => (int) $t->count,
			];
		}
		$out_t = [];
		foreach ( $tags as $t ) {
			$out_t[] = [ 'n' => self::clean( $t->name ), 'c' => (int) $t->count ];
		}

		$json = wp_json_encode(
			[ 'built' => gmdate( 'c' ), 'categories' => $out_c, 'tags' => $out_t ],
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		$p = self::terms_path();
		if ( ! wp_mkdir_p( $p['dir'] ) ) {
			return false;
		}
		$file = $p['dir'] . '/' . self::TERMS_FILE;
		$tmp  = $file . '.tmp';
		if ( false === file_put_contents( $tmp, $json ) || ! rename( $tmp, $file ) ) {
			return false;
		}
		update_option( self::OPT_VER, (string) time(), false );
		return true;
	}

	public static function terms_changed( $term_id, $tt_id = 0, $taxonomy = '' ) {
		if ( ! in_array( $taxonomy, [ 'category', 'post_tag' ], true ) ) {
			return;
		}
		// Many edits in a row (e.g. bulk edits) make one rebuild, two minutes later.
		if ( ! wp_next_scheduled( self::CRON_HOOK, [ 'soon' ] ) ) {
			wp_schedule_single_event( time() + 120, self::CRON_HOOK, [ 'soon' ] );
		}
	}

	public static function activate() {
		self::build_terms_file();
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::CRON_HOOK, [ 'soon' ] );
	}

}

OS_Upload_Form::init();
register_activation_hook( __FILE__, [ 'OS_Upload_Form', 'activate' ] );
register_deactivation_hook( __FILE__, [ 'OS_Upload_Form', 'deactivate' ] );
