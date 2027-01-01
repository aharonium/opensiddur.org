<?php
/**
 * Notes each time a cache is emptied. W3 Total Cache announces its purges but
 * keeps no record of them, so the record starts when this plugin is activated.
 *
 * Whatever one request empties becomes one entry, written once, at the very end
 * of that request. Requests that empty nothing write nothing.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OpenSiddur_Purge_Log {
	const OPTION = 'opensiddur_purge_log';
	const KEEP   = 40; // entries
	const DAYS   = 14; // days of counting edits

	private static array $emptied   = array(); // all, minify, pages, or what W3TC calls it
	private static array $posts     = array(); // IDs whose pages were cleared
	private static ?string $cf      = null;    // 'ok', or what went wrong
	private static ?array $minified = null;    // names in the minify folder, just before it is emptied
	private static string $why      = '';      // what set it off, as far as can be told
	private static array $terms     = array(); // names of terms about to be edited
	private static bool $spare      = false;   // the edit in progress changes nothing readers can see
	private static int $spared      = 0;
	private static string $job      = '';      // the WP-Cron job that was running

	public static function listen(): void {
		add_action( 'w3tc_flush_all', array( __CLASS__, 'all' ), 1 );
		add_action( 'w3tc_flush_minify', array( __CLASS__, 'minify' ), 1 );
		add_action( 'w3tc_flush_posts', array( __CLASS__, 'pages' ), 1 );
		add_action( 'w3tc_flush_post', array( __CLASS__, 'post' ), 1 );
		// W3TC empties every page when a term is edited (at priority 0)
		add_action( 'edit_terms', array( __CLASS__, 'before_term' ), 10, 2 );
		add_action( 'edited_term', array( __CLASS__, 'term' ), PHP_INT_MIN, 3 );
		add_action( 'edited_term', array( __CLASS__, 'after_term' ), PHP_INT_MAX );
		// Yoast SEO asks W3TC to empty every page whenever its settings are saved (at priority 10)
		add_action( 'update_option_wpseo', array( __CLASS__, 'yoast' ), PHP_INT_MIN, 2 );
		add_action( 'update_option_wpseo', array( __CLASS__, 'after_yoast' ), PHP_INT_MAX );
		add_filter( 'w3tc_preflush_posts', array( __CLASS__, 'allow' ) );
		// Any request WordPress makes to Cloudflare's purge address, with its answer
		add_action( 'http_api_debug', array( __CLASS__, 'request' ), 10, 5 );
		// W3TC sends its own purges at 100000
		add_action( 'shutdown', array( __CLASS__, 'save' ), PHP_INT_MAX );
	}

	public static function all( $extras = null ): void {
		$only = is_array( $extras ) ? (string) ( $extras['only'] ?? '' ) : '';
		self::$emptied[ '' === $only ? 'all' : sanitize_key( $only ) ] = true;
		self::explain();
	}

	public static function minify(): void {
		self::$emptied['minify'] = true;
		self::$minified          = self::$minified ?? self::minified_files();
	}

	public static function pages(): void {
		self::$emptied['pages'] = true;
		self::explain();
	}

	public static function before_term( $term_id, $taxonomy ): void {
		$term = get_term( (int) $term_id, (string) $taxonomy );
		if ( $term instanceof WP_Term ) {
			self::$terms[ (int) $term_id ] = array( $term->name, $term->slug, $term->parent );
		}
	}

	/**
	 * Co-Authors Plus keeps a term for each contributor, whose description only
	 * serves its own author search. It may rewrite that when a post is saved.
	 * Readers never see it, so if nothing else about the term has changed, no
	 * page needs to be emptied for it. Every other edit of a term still counts.
	 */
	public static function term( $term_id, $tt_id, $taxonomy ): void {
		$term   = get_term( (int) $term_id, (string) $taxonomy );
		$before = self::$terms[ (int) $term_id ] ?? null;
		if ( ! $term instanceof WP_Term ) {
			return;
		}
		self::$spare = 'author' === $taxonomy && null !== $before && array( $term->name, $term->slug, $term->parent ) === $before;
	}

	public static function after_term(): void {
		self::$spare = false;
	}

	/**
	 * Among its settings, Yoast SEO keeps a list of recent posts that have no SEO
	 * title or description of their own, for a reminder it gives to editors. A
	 * daily WP-Cron job renews it, and saving a post may clear it. Readers never
	 * see it, so if nothing else in the settings has changed, no page needs to be
	 * emptied for it. Every other change of the settings still counts.
	 */
	public static function yoast( $before, $after ): void {
		if ( ! is_array( $before ) || ! is_array( $after ) ) {
			return;
		}
		$notes = array( 'default_seo_title' => true, 'default_seo_meta_desc' => true );
		self::$spare = $before !== $after && self::same( array_diff_key( $before, $notes ), array_diff_key( $after, $notes ) );
	}

	private static function same( array $one, array $other ): bool {
		ksort( $one );
		ksort( $other );
		return $one === $other;
	}

	public static function after_yoast(): void {
		self::$spare = false;
	}

	public static function allow( $allowed ) {
		if ( self::$spare && $allowed ) {
			++self::$spared;
			return false;
		}
		return $allowed;
	}

	/** Keeps the first cause found: later ones usually follow from it. */
	private static function explain(): void {
		if ( '' !== self::$why ) {
			return;
		}
		if ( wp_doing_cron() ) {
			self::$job = (string) ( $GLOBALS['wp_current_filter'][0] ?? '' );
		}
		$hooks = array(
			'edited_term'        => 'a term was edited',
			'delete_term'        => 'a term was deleted',
			'wp_update_nav_menu' => 'a menu was saved',
			'switch_theme'       => 'the theme was switched',
		);
		foreach ( $hooks as $hook => $text ) {
			if ( doing_action( $hook ) ) {
				self::$why = $text;
				if ( 'edited_term' === $hook && self::$terms ) {
					$id        = array_key_last( self::$terms );
					$term      = get_term( $id );
					self::$why = $term instanceof WP_Term ? sprintf( '“%s” (%s) was edited', $term->name, $term->taxonomy ) : $text;
				}
				break;
			}
		}
		$plugin = self::caller();
		if ( '' !== $plugin ) {
			self::$why .= ( '' === self::$why ? 'the plugin ' : ', by the plugin ' ) . $plugin;
		}
		if ( '' === self::$why && is_admin() && preg_grep( '/^w3tc_flush/', array_keys( $_GET + $_POST ) ) ) { // phpcs:ignore -- only looks at the names
			self::$why = 'W3TC’s own purge button';
		}
	}

	/** The folder of the plugin that started this, other than W3TC and this one. */
	private static function caller(): string {
		$plugins = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 60 ) as $frame ) {
			$file = isset( $frame['file'] ) ? wp_normalize_path( $frame['file'] ) : '';
			if ( str_starts_with( $file, $plugins ) ) {
				$folder = strtok( substr( $file, strlen( $plugins ) ), '/' );
				if ( ! in_array( $folder, array( 'w3-total-cache', basename( dirname( __DIR__ ) ) ), true ) ) {
					return $folder;
				}
			}
		}
		return '';
	}

	public static function post( $post_id = 0 ): void {
		self::$posts[ (int) $post_id ] = true;
	}

	public static function request( $response, $context, $class, $args, $url ): void {
		if ( ! is_string( $url ) || ! str_starts_with( $url, 'https://api.cloudflare.com/' ) || ! str_contains( $url, '/purge_cache' ) ) {
			return;
		}
		if ( is_wp_error( $response ) ) {
			self::$cf = $response->get_error_message();
			return;
		}
		$answer   = json_decode( (string) ( $response['body'] ?? '' ), true );
		self::$cf = ! empty( $answer['success'] )
			? 'ok'
			: (string) ( $answer['errors'][0]['message'] ?? 'no usable answer (HTTP ' . (int) ( $response['response']['code'] ?? 0 ) . ')' );
	}

	public static function save(): void {
		if ( ! self::$emptied && ! self::$posts && ! self::$spared && null === self::$cf ) {
			return;
		}
		$log = self::read();
		$now = time();

		if ( self::$posts ) {
			$day                  = gmdate( 'Y-m-d', $now );
			$log['edits'][ $day ] = ( $log['edits'][ $day ] ?? 0 ) + 1;
			$log['edits']         = array_slice( $log['edits'], -self::DAYS, null, true );
		}
		if ( self::$spared ) {
			$log['spared'] = array( 'count' => ( $log['spared']['count'] ?? 0 ) + self::$spared, 'time' => $now );
		}
		// Clearing one post's pages is routine, and is only counted
		if ( self::$emptied || null !== self::$cf ) {
			array_unshift( $log['entries'], array(
				'time'    => $now,
				'emptied' => array_keys( self::$emptied ),
				'posts'   => count( self::$posts ),
				'cf'      => null === self::$cf ? null : mb_substr( self::$cf, 0, 200 ),
				'by'      => self::who(),
				'why'     => mb_substr( self::$why, 0, 200 ),
			) );
			$log['entries'] = array_slice( $log['entries'], 0, self::KEEP );
		}
		if ( self::$minified ) {
			$log['minified'] = self::$minified;
		}
		update_option( self::OPTION, $log, false );
		self::$emptied = self::$posts = array();
		self::$cf      = self::$minified = null;
		self::$why     = '';
		self::$spared  = 0;
	}

	/** You cleared the files by hand in Cloudflare, which WordPress can't see. */
	public static function mark_done(): void {
		$log         = self::read();
		$log['done'] = time();
		update_option( self::OPTION, $log, false );
	}

	public static function read(): array {
		$log = get_option( self::OPTION );
		$log = is_array( $log ) ? $log : array();
		return $log + array( 'since' => time(), 'entries' => array(), 'edits' => array(), 'minified' => array(), 'done' => 0, 'spared' => array( 'count' => 0, 'time' => 0 ) );
	}

	/** Remembers when the record began, so an empty one isn't misleading. */
	public static function begin(): array {
		$log = self::read();
		if ( false === get_option( self::OPTION ) ) {
			update_option( self::OPTION, $log, false );
		}
		return $log;
	}

	public static function minify_dir(): string {
		return WP_CONTENT_DIR . '/cache/minify';
	}

	/** Names such as 59f87.css. The compressed copies beside them have no address of their own. */
	public static function minified_files(): array {
		$names = array();
		foreach ( (array) @scandir( self::minify_dir() ) as $name ) {
			if ( is_string( $name ) && preg_match( '/^[\w.-]+\.(css|js)$/', $name ) ) {
				$names[] = $name;
				if ( count( $names ) >= 1000 ) {
					break;
				}
			}
		}
		return $names;
	}

	private static function who(): string {
		// First, since a system cron may run WP-Cron through WP-CLI. The job's
		// name can only be told while it runs, so all() and pages() note it.
		if ( wp_doing_cron() ) {
			return 'WP-Cron' . ( '' !== self::$job ? ' (' . self::$job . ')' : '' );
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'WP-CLI';
		}
		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$name = $user && $user->exists() ? $user->display_name : 'a request with no one logged in';
		return $name . ( did_action( 'upgrader_process_complete' ) ? ', during an update' : '' );
	}
}
