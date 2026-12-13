<?php
/**
 * JSON storage for requests (private) and tasks (public-safe).
 *
 * requests.json — visitor submissions awaiting review, including contact details.
 *                 Never copied to the GitHub repo.
 * tasks.json    — approved tasks and the category list. Contains no contact
 *                 details, and is copied to the repo working copy on every save.
 */

defined( 'ABSPATH' ) || exit;

class OST_Store {

	const TASKS    = 'tasks';
	const REQUESTS = 'requests';

	/** Task statuses, in workflow order. "Awaiting review" is the requests inbox. */
	public static function statuses(): array {
		return array(
			'queued'      => __( 'Queued', 'opensiddur-tasks' ),
			'in_progress' => __( 'In progress', 'opensiddur-tasks' ),
			'stalled'     => __( 'Stalled', 'opensiddur-tasks' ),
			'done'        => __( 'Done', 'opensiddur-tasks' ),
			'declined'    => __( 'Declined', 'opensiddur-tasks' ),
		);
	}

	public static function is_active( array $task ): bool {
		return in_array( $task['status'] ?? '', array( 'queued', 'in_progress', 'stalled' ), true );
	}

	public static function default_categories(): array {
		return array(
			array( 'slug' => 'feature-improvement', 'name' => 'Feature improvement' ),
			array( 'slug' => 'feature-request', 'name' => 'Feature request' ),
			array( 'slug' => 'item-correction', 'name' => 'Item correction' ),
			array( 'slug' => 'item-request', 'name' => 'Item request' ),
			array( 'slug' => 'other', 'name' => 'Other' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Locations
	 * ------------------------------------------------------------------ */

	/** Data folder. Define OPENSIDDUR_TASKS_DATA_DIR in wp-config.php to keep it outside the web root. */
	public static function dir(): string {
		if ( defined( 'OPENSIDDUR_TASKS_DATA_DIR' ) && OPENSIDDUR_TASKS_DATA_DIR ) {
			return untrailingslashit( OPENSIDDUR_TASKS_DATA_DIR );
		}
		$up = wp_upload_dir( null, false );
		return $up['basedir'] . '/opensiddur-tasks';
	}

	public static function using_fallback_dir(): bool {
		return ! ( defined( 'OPENSIDDUR_TASKS_DATA_DIR' ) && OPENSIDDUR_TASKS_DATA_DIR );
	}

	public static function path( string $name ): string {
		return self::dir() . '/' . $name . '.json';
	}

	/**
	 * An extra place to copy tasks.json on every save, or '' for none (the default).
	 * On opensiddur.org the nightly sync script copies it into the GitHub repo instead.
	 */
	public static function repo_copy_path(): string {
		return defined( 'OPENSIDDUR_TASKS_REPO_FILE' ) ? (string) OPENSIDDUR_TASKS_REPO_FILE : '';
	}

	/** Blocks every file in the folder except tasks.json, which is public by design. */
	public static function htaccess_rules(): string {
		return "# Open Siddur Project Tasks: only tasks.json may be downloaded.\n"
			. "<IfModule mod_authz_core.c>\n"
			. "Require all denied\n"
			. "<Files \"tasks.json\">\nRequire all granted\n</Files>\n"
			. "</IfModule>\n"
			. "<IfModule !mod_authz_core.c>\n"
			. "Order deny,allow\nDeny from all\n"
			. "<Files \"tasks.json\">\nAllow from all\n</Files>\n"
			. "</IfModule>\n";
	}

	/** Public address of tasks.json, or '' if the data folder is outside uploads. */
	public static function tasks_url(): string {
		if ( ! self::using_fallback_dir() ) {
			return '';
		}
		$up = wp_upload_dir( null, false );
		return $up['baseurl'] . '/opensiddur-tasks/tasks.json';
	}

	public static function ensure_dir(): bool {
		$dir = self::dir();
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return false;
		}
		// If the folder is inside the web root, block direct downloads.
		if ( self::using_fallback_dir() ) {
			$rules = self::htaccess_rules();
			if ( ! file_exists( $dir . '/.htaccess' ) || file_get_contents( $dir . '/.htaccess' ) !== $rules ) {
				file_put_contents( $dir . '/.htaccess', $rules );
			}
			if ( ! file_exists( $dir . '/index.php' ) ) {
				file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" );
			}
		}
		return is_writable( $dir );
	}

	/* ---------------------------------------------------------------------
	 * Reading and writing
	 * ------------------------------------------------------------------ */

	public static function defaults( string $name ): array {
		if ( self::TASKS === $name ) {
			return array(
				'version'    => 1,
				'updated'    => null,
				'next_id'    => 1,
				'categories' => self::default_categories(),
				'tasks'      => array(),
			);
		}
		return array(
			'version'  => 1,
			'next_id'  => 1,
			'requests' => array(),
		);
	}

	public static function read( string $name ): array {
		$file = self::path( $name );
		$data = null;
		if ( is_readable( $file ) ) {
			$data = json_decode( (string) file_get_contents( $file ), true );
		}
		if ( ! is_array( $data ) ) {
			return self::defaults( $name );
		}
		return array_merge( self::defaults( $name ), $data );
	}

	/**
	 * Locked read-modify-write. $fn receives the data by reference and may
	 * return any value, which update() passes back. Return false from $fn
	 * to abandon the change without writing.
	 *
	 * @return mixed|WP_Error
	 */
	public static function update( string $name, callable $fn ) {
		if ( ! self::ensure_dir() ) {
			return new WP_Error( 'ost_dir', sprintf( 'The data folder %s is missing or not writable.', self::dir() ) );
		}
		$lock = fopen( self::dir() . '/.lock', 'c' );
		if ( ! $lock || ! flock( $lock, LOCK_EX ) ) {
			return new WP_Error( 'ost_lock', 'Could not lock the data folder.' );
		}
		try {
			$data   = self::read( $name );
			$result = $fn( $data );
			if ( false === $result ) {
				return false;
			}
			if ( self::TASKS === $name ) {
				$data['updated'] = gmdate( 'c' );
				$data['tasks']   = self::renumber( $data['tasks'] );
			}
			$json = wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( false === $json ) {
				return new WP_Error( 'ost_json', 'Could not encode the data as JSON.' );
			}
			$file = self::path( $name );
			$tmp  = $file . '.tmp';
			if ( false === file_put_contents( $tmp, $json . "\n" ) || ! rename( $tmp, $file ) ) {
				return new WP_Error( 'ost_write', sprintf( 'Could not write %s.', $file ) );
			}
		} finally {
			flock( $lock, LOCK_UN );
			fclose( $lock );
		}
		if ( self::TASKS === $name ) {
			self::after_tasks_saved( $file );
		}
		return $result;
	}

	/** Copy tasks.json for the GitHub sync and clear cached copies of the list pages. */
	protected static function after_tasks_saved( string $file ): void {
		$copy = self::repo_copy_path();
		if ( $copy && wp_mkdir_p( dirname( $copy ) ) ) {
			@copy( $file, $copy ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}

		global $wpdb;
		$like = '%' . $wpdb->esc_like( '[opensiddur_tasks' ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE %s", $like ) );
		foreach ( $ids as $id ) {
			clean_post_cache( (int) $id );
			if ( function_exists( 'w3tc_flush_post' ) ) {
				w3tc_flush_post( (int) $id );
			}
		}
		/** Hook for any other cache (e.g. a Cloudflare purge). */
		do_action( 'opensiddur_tasks_changed', array_map( 'intval', $ids ) );
	}

	/* ---------------------------------------------------------------------
	 * Task helpers
	 * ------------------------------------------------------------------ */

	public static function sort_by_order( array $tasks ): array {
		usort( $tasks, fn( $a, $b ) => ( $a['order'] ?? 0 ) <=> ( $b['order'] ?? 0 ) );
		return $tasks;
	}

	/** Re-sorts by order and renumbers 1..n so positions stay tidy. */
	public static function renumber( array $tasks ): array {
		$tasks = self::sort_by_order( $tasks );
		foreach ( $tasks as $i => &$t ) {
			$t['order'] = $i + 1;
		}
		return array_values( $tasks );
	}

	/**
	 * Moves a task up, down, to the top or to the bottom. Active tasks
	 * (queued, in progress, stalled) move among active tasks only, and finished or
	 * declined tasks among themselves, so "up" always means one visible step.
	 */
	public static function move( array $tasks, int $id, string $where ): array {
		$tasks = self::renumber( $tasks );
		$found = null;
		foreach ( $tasks as $t ) {
			if ( (int) $t['id'] === $id ) {
				$found = $t;
			}
		}
		if ( ! $found ) {
			return $tasks;
		}
		$bucket  = self::is_active( $found );
		$slots   = array();
		$members = array();
		foreach ( $tasks as $i => $t ) {
			if ( self::is_active( $t ) === $bucket ) {
				$slots[]   = $i;
				$members[] = $t;
			}
		}
		$pos = array_search( $id, array_map( fn( $t ) => (int) $t['id'], $members ), true );
		$n   = count( $members );
		if ( 'up' === $where && $pos > 0 ) {
			array_splice( $members, $pos - 1, 2, array( $members[ $pos ], $members[ $pos - 1 ] ) );
		} elseif ( 'down' === $where && $pos < $n - 1 ) {
			array_splice( $members, $pos, 2, array( $members[ $pos + 1 ], $members[ $pos ] ) );
		} elseif ( 'top' === $where ) {
			$item = array_splice( $members, $pos, 1 );
			array_unshift( $members, $item[0] );
		} elseif ( 'bottom' === $where ) {
			$item      = array_splice( $members, $pos, 1 );
			$members[] = $item[0];
		}
		foreach ( $slots as $k => $i ) {
			$tasks[ $i ] = $members[ $k ];
		}
		foreach ( $tasks as $i => &$t ) {
			$t['order'] = $i + 1;
		}
		return $tasks;
	}

	public static function find_task( int $id ): ?array {
		foreach ( self::read( self::TASKS )['tasks'] as $t ) {
			if ( (int) $t['id'] === $id ) {
				return $t;
			}
		}
		return null;
	}

	public static function find_request( int $id ): ?array {
		foreach ( self::read( self::REQUESTS )['requests'] as $r ) {
			if ( (int) $r['id'] === $id ) {
				return $r;
			}
		}
		return null;
	}

	public static function categories(): array {
		$cats = self::read( self::TASKS )['categories'];
		return is_array( $cats ) && $cats ? $cats : self::default_categories();
	}

	/** What a category means, for tooltips and the legend ('' if not set). */
	public static function category_description( string $slug ): string {
		foreach ( self::categories() as $c ) {
			if ( $c['slug'] === $slug ) {
				return (string) ( $c['description'] ?? '' );
			}
		}
		return '';
	}

	public static function category_name( string $slug ): string {
		foreach ( self::categories() as $c ) {
			if ( $c['slug'] === $slug ) {
				return $c['name'];
			}
		}
		return $slug;
	}

	public static function new_request_count(): int {
		$n = 0;
		foreach ( self::read( self::REQUESTS )['requests'] as $r ) {
			if ( 'new' === ( $r['status'] ?? '' ) ) {
				++$n;
			}
		}
		return $n;
	}
}
