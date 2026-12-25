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

	public static function listen(): void {
		add_action( 'w3tc_flush_all', array( __CLASS__, 'all' ), 1 );
		add_action( 'w3tc_flush_minify', array( __CLASS__, 'minify' ), 1 );
		add_action( 'w3tc_flush_posts', array( __CLASS__, 'pages' ), 1 );
		add_action( 'w3tc_flush_post', array( __CLASS__, 'post' ), 1 );
		// Any request WordPress makes to Cloudflare's purge address, with its answer
		add_action( 'http_api_debug', array( __CLASS__, 'request' ), 10, 5 );
		// W3TC sends its own purges at 100000
		add_action( 'shutdown', array( __CLASS__, 'save' ), PHP_INT_MAX );
	}

	public static function all( $extras = null ): void {
		$only = is_array( $extras ) ? (string) ( $extras['only'] ?? '' ) : '';
		self::$emptied[ '' === $only ? 'all' : sanitize_key( $only ) ] = true;
	}

	public static function minify(): void {
		self::$emptied['minify'] = true;
		self::$minified          = self::$minified ?? self::minified_files();
	}

	public static function pages(): void {
		self::$emptied['pages'] = true;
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
		if ( ! self::$emptied && ! self::$posts && null === self::$cf ) {
			return;
		}
		$log = self::read();
		$now = time();

		if ( self::$posts ) {
			$day                  = gmdate( 'Y-m-d', $now );
			$log['edits'][ $day ] = ( $log['edits'][ $day ] ?? 0 ) + 1;
			$log['edits']         = array_slice( $log['edits'], -self::DAYS, null, true );
		}
		// Clearing one post's pages is routine, and is only counted
		if ( self::$emptied || null !== self::$cf ) {
			array_unshift( $log['entries'], array(
				'time'    => $now,
				'emptied' => array_keys( self::$emptied ),
				'posts'   => count( self::$posts ),
				'cf'      => null === self::$cf ? null : mb_substr( self::$cf, 0, 200 ),
				'by'      => self::who(),
			) );
			$log['entries'] = array_slice( $log['entries'], 0, self::KEEP );
		}
		if ( self::$minified ) {
			$log['minified'] = self::$minified;
		}
		update_option( self::OPTION, $log, false );
		self::$emptied = self::$posts = array();
		self::$cf      = self::$minified = null;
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
		return $log + array( 'since' => time(), 'entries' => array(), 'edits' => array(), 'minified' => array(), 'done' => 0 );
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
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'WP-CLI';
		}
		if ( wp_doing_cron() ) {
			return 'WP-Cron';
		}
		$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
		$name = $user && $user->exists() ? $user->display_name : 'a request with no one logged in';
		return $name . ( did_action( 'upgrader_process_complete' ) ? ', during an update' : '' );
	}
}
