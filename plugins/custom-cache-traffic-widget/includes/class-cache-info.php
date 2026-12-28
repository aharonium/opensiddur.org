<?php
/**
 * The state of the caches, and the page cache test.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OpenSiddur_Cache_Info {
	const QUICK = 0.3; // seconds

	public static function status( int $now ): array {
		$log     = OpenSiddur_Purge_Log::begin();
		$current = OpenSiddur_Purge_Log::minified_files();
		$names   = array_values( array_unique( array_merge( $current, $log['minified'] ) ) );
		sort( $names );
		$base = content_url( 'cache/minify/' );

		$full = $cf = $minify = null;
		foreach ( $log['entries'] as $e ) { // newest first
			$full   = $full ?? ( in_array( 'all', $e['emptied'], true ) || in_array( 'pages', $e['emptied'], true ) || 'ok' === $e['cf'] ? $e : null );
			$cf     = $cf ?? ( null !== $e['cf'] ? $e : null );
			$minify = $minify ?? ( in_array( 'minify', $e['emptied'], true ) ? $e : null );
		}
		$cleared = (int) $log['done'];
		foreach ( $log['entries'] as $e ) {
			if ( 'ok' === $e['cf'] ) {
				$cleared = max( $cleared, $e['time'] );
				break;
			}
		}

		return array(
			'rate'       => self::rate( $log['entries'], $now ),
			'since'      => $log['since'],
			'full'       => $full,
			'busy_until' => $full && $full['time'] + OPENSIDDUR_CACHE_WIDGET_BUSY > $now ? $full['time'] + OPENSIDDUR_CACHE_WIDGET_BUSY : null,
			'cf'         => $cf,
			'minify'     => $minify,
			'done'       => (int) $log['done'],
			// The minified files changed, and Cloudflare hasn't been cleared since
			'stale'      => (bool) ( $minify && $minify['time'] > $cleared ),
			'entries'    => array_slice( $log['entries'], 0, OPENSIDDUR_CACHE_WIDGET_SHOW ),
			'edits'      => $log['edits'],
			'spared'     => $log['spared'],
			// One line that clears the whole folder: a host and path, without https://
			'prefix'     => preg_replace( '~^https?://~', '', untrailingslashit( $base ) ),
			'urls'       => array_map( fn( $n ) => $base . $n . self::suffix(), $names ),
			'settings'   => self::settings(),
			'details'    => self::details( $current ),
		);
	}

	/** How often every page was emptied lately, and what did it most in the last day. */
	private static function rate( array $entries, int $now ): array {
		$day    = $week = 0;
		$causes = array();
		foreach ( $entries as $e ) {
			if ( ! array_intersect( array( 'all', 'pages' ), $e['emptied'] ) ) {
				continue;
			}
			$age   = $now - $e['time'];
			$week += (int) ( $age < WEEK_IN_SECONDS );
			if ( $age < DAY_IN_SECONDS ) {
				++$day;
				$cause            = $e['by'] . ( empty( $e['why'] ) ? '' : ': ' . $e['why'] );
				$causes[ $cause ] = ( $causes[ $cause ] ?? 0 ) + 1;
			}
		}
		arsort( $causes );
		$oldest = $entries ? (int) end( $entries )['time'] : $now;
		return array(
			'day'     => $day,
			'week'    => $week,
			// The log is full and doesn't reach back a whole week
			'partial' => count( $entries ) >= OpenSiddur_Purge_Log::KEEP && $now - $oldest < WEEK_IN_SECONDS,
			'often'   => $day > OPENSIDDUR_CACHE_WIDGET_OFTEN,
			'cause'   => (string) ( array_key_first( $causes ) ?? '' ),
			'times'   => $causes ? reset( $causes ) : 0,
		);
	}

	/**
	 * W3TC may end each address with a number, such as ?x63873, that changes when
	 * everything is emptied. Cloudflare files its copy under the whole address,
	 * so clearing the address without it would clear nothing.
	 */
	private static function suffix(): string {
		$id = substr( (string) get_option( 'w3tc_browsercache_flush_timestamp' ), 0, 5 );
		return '' !== $id && self::on( 'browsercache.enabled' ) && self::on( 'browsercache.cssjs.replace' ) ? '?x' . $id : '';
	}

	private static function config() {
		try {
			return function_exists( 'w3tc_config' ) ? w3tc_config() : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/** Null means W3TC couldn't be asked. */
	private static function on( $key ): ?bool {
		try {
			$config = self::config();
			return $config ? (bool) $config->get_boolean( $key ) : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	private static function settings(): array {
		return array(
			'w3tc'       => defined( 'W3TC_VERSION' ) ? W3TC_VERSION : null,
			'pages'      => self::on( 'pgcache.enabled' ),
			'home'       => self::on( 'pgcache.cache.home' ),
			'minify'     => self::on( 'minify.enabled' ),
			'cf_on_edit' => self::on( array( 'cloudflare', 'pagecache' ) ),
			'no404'      => self::on( 'browsercache.no404wp' ),
		);
	}

	private static function details( array $current ): array {
		$dir   = OpenSiddur_Purge_Log::minify_dir();
		$bytes = $newest = 0;
		foreach ( $current as $name ) {
			$bytes += (int) @filesize( "$dir/$name" );
			$newest = max( $newest, (int) @filemtime( "$dir/$name" ) );
		}
		$free = @disk_free_space( WP_CONTENT_DIR );
		return array(
			'files' => array( 'path' => $dir, 'found' => is_dir( $dir ), 'count' => count( $current ), 'size' => size_format( $bytes ) ?: '0 B', 'newest' => $newest ),
			'lines' => array(
				'Plugin'             => OPENSIDDUR_CACHE_WIDGET_VERSION . ', ' . dirname( __DIR__ ),
				'Record kept in'     => 'the option ' . OpenSiddur_Purge_Log::OPTION,
				'W3 Total Cache'     => defined( 'W3TC_VERSION' ) ? W3TC_VERSION : 'not active',
				'All In One Security' => defined( 'AIO_WP_SECURITY_VERSION' ) ? AIO_WP_SECURITY_VERSION : 'not active',
				'WordPress'          => get_bloginfo( 'version' ),
				'PHP'                => PHP_VERSION,
				'WordPress time zone' => wp_timezone_string(),
				'Server time zone'   => date_default_timezone_get(),
			),
		);
	}

	/** One example of each kind of page. */
	public static function test_pages(): array {
		$pages = array( 'home' => array( 'Home page', home_url( '/' ) ) );
		$post  = get_posts( array( 'numberposts' => 1, 'post_status' => 'publish', 'orderby' => 'date' ) )[0] ?? null;
		if ( $post ) {
			$pages['post']   = array( 'Newest post', get_permalink( $post ) );
			$pages['author'] = array( 'Contributor page', get_author_posts_url( (int) $post->post_author ) );
			$pages['year']   = array( 'Year page', get_year_link( (int) get_the_date( 'Y', $post ) ) );
		}
		$category = get_categories( array( 'orderby' => 'count', 'order' => 'DESC', 'number' => 1 ) )[0] ?? null;
		if ( $category ) {
			$pages['category'] = array( 'Largest category', get_category_link( $category ) );
		}
		return $pages;
	}

	/**
	 * Asks for a page twice, as a visitor who isn't logged in. The first may
	 * fill the cache, so the second should come from it. W3TC signs each page
	 * with the time it was built: the same time twice means a saved copy.
	 */
	public static function test( string $key ): ?array {
		$page = self::test_pages()[ $key ] ?? null;
		if ( ! $page ) {
			return null;
		}
		$result = array( 'name' => $page[0], 'url' => $page[1], 'cached' => null, 'reason' => '', 'seconds' => null, 'cookies' => array(), 'control' => '' );
		$built  = array();
		for ( $i = 0; $i < 2; $i++ ) {
			$start    = microtime( true );
			$response = wp_remote_get( $page[1], array( 'timeout' => 25, 'redirection' => 3 ) );
			if ( is_wp_error( $response ) ) {
				$result['reason'] = $response->get_error_message();
				return $result;
			}
			$result['seconds'] = round( microtime( true ) - $start, 2 );
			$code              = (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code ) {
				$result['reason'] = "The page answered with HTTP $code";
				return $result;
			}
			$end     = substr( wp_remote_retrieve_body( $response ), -4000 );
			$built[] = preg_match( '/Served from: .* @ ([\d: -]+) by W3 Total Cache/', $end, $m ) ? $m[1] : '';
			$result['reason'] = preg_match( '/Page Caching using [^\r\n]*?\(([^\r\n]+)\)/', $end, $m ) ? $m[1] : '';
			// Either of these stops W3TC from saving a page. Names only, never values
			$result['cookies'] = array_values( array_unique( array_map( fn( $c ) => $c->name, wp_remote_retrieve_cookies( $response ) ) ) );
			$control           = wp_remote_retrieve_header( $response, 'cache-control' );
			$result['control'] = is_array( $control ) ? implode( ', ', $control ) : (string) $control;
			if ( 0 === $i ) {
				sleep( 1 ); // so two builds can't carry the same second
			}
		}
		if ( $built[0] && $built[1] ) {
			$result['cached'] = $built[0] === $built[1] && '' === $result['reason'];
		} elseif ( '' === $result['reason'] ) {
			// No signature (removed when the HTML is minified, say), so go by the
			// time: WordPress can't build a page this quickly
			$result['cached'] = $result['seconds'] < self::QUICK ? true : null;
			$result['reason'] = $result['cached'] ? 'Judged by its speed' : 'W3TC left no signature on the page, and it was too slow to be sure';
		}
		return $result;
	}
}
