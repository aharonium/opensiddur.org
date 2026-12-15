<?php
/**
 * Keeps tasks in step with GitHub issues.
 *
 * Once a night (and on "Sync now"), issues with the chosen labels in the chosen
 * repositories are read from the GitHub REST API:
 *
 * - An issue with no task yet becomes a new task at the top of the active list.
 *   Its title, description, category, lead and visibility are set only then; later
 *   edits made in WordPress are never overwritten.
 * - An issue closed as completed marks its task Done, dated when it was closed.
 *   An issue closed as "not planned" marks it Declined.
 * - A reopened issue puts a Done or Declined task back to In progress.
 *   An open issue never changes the status of an active task, so Queued,
 *   In progress and Stalled stay as set by hand.
 *
 * Any task can also be linked to an issue by hand (the "GitHub issue" box on the
 * edit screen); linked tasks are kept in step whatever the issue's labels.
 * Deleting a linked task adds its issue to the ignore list, so it is not re-created.
 */

defined( 'ABSPATH' ) || exit;

class OST_GitHub {

	const OPTION  = 'ost_github';
	const LAST    = 'ost_github_last';
	const HOOK    = 'ost_github_sync';
	const API     = 'https://api.github.com';
	const ISSUE_RE = '#^https://github\.com/([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)/issues/(\d+)#';

	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	public static function defaults(): array {
		return array(
			'enabled'     => false,
			'repos'       => array( 'opensiddur/opensiddur-processor' ),
			'labels'      => array( 'encoding' => 'encoding-from-images' ),
			'leads'       => array(
				'EfraimFeinstein' => array( 'name' => 'Efraim Feinstein', 'user_id' => 2 ),
				'aharonium'       => array( 'name' => 'Aharon N. Varady', 'user_id' => 455 ),
			),
			'new_visible' => true,
			'ignored'     => array(),
		);
	}

	public static function settings(): array {
		$s = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $s ) ? $s : array() );
	}

	public static function save_settings( array $s ): void {
		update_option( self::OPTION, array_merge( self::defaults(), $s ), false );
		self::schedule();
	}

	/** Schedules the nightly run when enabled, and removes it when not. */
	public static function schedule(): void {
		$next = wp_next_scheduled( self::HOOK );
		if ( self::settings()['enabled'] ) {
			if ( ! $next ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::HOOK );
			}
		} elseif ( $next ) {
			wp_clear_scheduled_hook( self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/* ---------------------------------------------------------------------
	 * Links between tasks and issues
	 * ------------------------------------------------------------------ */

	/** "owner/repo#123" for an issue address, or '' if it is not one. */
	public static function key_from_url( string $url ): string {
		return preg_match( self::ISSUE_RE, trim( $url ), $m ) ? strtolower( $m[1] ) . '#' . (int) $m[2] : '';
	}

	public static function task_key( array $task ): string {
		return empty( $task['github']['url'] ) ? '' : self::key_from_url( (string) $task['github']['url'] );
	}

	/** Records issues of deleted tasks so the sync does not bring them back. */
	public static function ignore_tasks( array $tasks ): void {
		$keys = array_filter( array_map( array( __CLASS__, 'task_key' ), $tasks ) );
		if ( ! $keys ) {
			return;
		}
		$s            = self::settings();
		$s['ignored'] = array_values( array_unique( array_merge( $s['ignored'], $keys ) ) );
		self::save_settings( $s );
	}

	/* ---------------------------------------------------------------------
	 * GitHub API
	 * ------------------------------------------------------------------ */

	/** @return array|WP_Error Decoded JSON. */
	protected static function get( string $path, array $query = array() ) {
		$headers = array(
			'Accept'               => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
			'User-Agent'           => 'opensiddur-tasks/' . OST_VERSION . ' (+' . home_url( '/' ) . ')',
		);
		// Optional, for a higher rate limit. Define it in wp-config.php, never in the repository.
		if ( defined( 'OPENSIDDUR_GITHUB_TOKEN' ) && OPENSIDDUR_GITHUB_TOKEN ) {
			$headers['Authorization'] = 'Bearer ' . OPENSIDDUR_GITHUB_TOKEN;
		}
		$url = add_query_arg( $query, self::API . $path );
		$res = wp_remote_get( $url, array( 'headers' => $headers, 'timeout' => 20 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			$msg = is_array( $body ) && ! empty( $body['message'] ) ? $body['message'] : 'HTTP ' . $code;
			return new WP_Error( 'ost_github', sprintf( 'GitHub %s: %s', $path, $msg ) );
		}
		return $body;
	}

	/** Every issue (not pull request) in $repo with $label, open or closed. */
	protected static function issues_with_label( string $repo, string $label ) {
		$all = array();
		for ( $page = 1; $page <= 10; $page++ ) {
			$batch = self::get( "/repos/$repo/issues", array( 'labels' => rawurlencode( $label ), 'state' => 'all', 'per_page' => 100, 'page' => $page ) );
			if ( is_wp_error( $batch ) ) {
				return $batch;
			}
			foreach ( $batch as $issue ) {
				if ( ! array_key_exists( 'pull_request', $issue ) ) {
					$all[] = $issue;
				}
			}
			if ( count( $batch ) < 100 ) {
				break;
			}
		}
		return $all;
	}

	/* ---------------------------------------------------------------------
	 * The sync
	 * ------------------------------------------------------------------ */

	/**
	 * Runs one sync. Returns a summary array, also saved for the settings page.
	 *
	 * @param bool $forced Run even when the nightly sync is turned off ("Sync now").
	 */
	public static function run( bool $forced = false ): array {
		$s       = self::settings();
		$summary = array( 'time' => gmdate( 'c' ), 'created' => array(), 'closed' => array(), 'declined' => array(), 'reopened' => array(), 'errors' => array() );
		if ( ! $s['enabled'] && ! $forced ) {
			return $summary;
		}

		// 1. Fetch the labelled issues.
		$issues = array(); // key => [ issue, repo, label ]
		foreach ( $s['repos'] as $repo ) {
			foreach ( $s['labels'] as $label => $category ) {
				$got = self::issues_with_label( $repo, $label );
				if ( is_wp_error( $got ) ) {
					$summary['errors'][] = $got->get_error_message();
					continue;
				}
				foreach ( $got as $issue ) {
					$key = strtolower( $repo ) . '#' . (int) $issue['number'];
					if ( ! isset( $issues[ $key ] ) ) {
						$issues[ $key ] = array( $issue, $repo, $label );
					}
				}
			}
		}

		// 2. Fetch issues linked by hand that the label search did not return.
		$tasks = OST_Store::read( OST_Store::TASKS )['tasks'];
		foreach ( $tasks as $t ) {
			$key = self::task_key( $t );
			if ( $key && ! isset( $issues[ $key ] ) ) {
				list( $repo, $num ) = explode( '#', $key );
				$issue = self::get( "/repos/$repo/issues/" . (int) $num );
				if ( is_wp_error( $issue ) ) {
					$summary['errors'][] = $issue->get_error_message();
					continue;
				}
				$issues[ $key ] = array( $issue, $repo, '' );
			}
		}

		// 3. Apply, under the store's lock.
		$result = OST_Store::update(
			OST_Store::TASKS,
			function ( &$data ) use ( $issues, $s, &$summary ) {
				$changed = false;
				$linked  = array(); // issue key => task id
				foreach ( $data['tasks'] as $t ) {
					$key = self::task_key( $t );
					if ( $key ) {
						$linked[ $key ] = (int) $t['id'];
					}
				}
				foreach ( $issues as $key => list( $issue, $repo, $label ) ) {
					$open = 'open' === ( $issue['state'] ?? '' );
					if ( isset( $linked[ $key ] ) ) {
						$index = null;
						foreach ( $data['tasks'] as $i => $candidate ) {
							if ( (int) $candidate['id'] === $linked[ $key ] ) {
								$index = $i;
							}
						}
						if ( null === $index ) {
							continue;
						}
						$t          = &$data['tasks'][ $index ];
						$label_text = sprintf( '#%d %s', (int) $t['id'], $t['title'] );
						if ( ! $open && OST_Store::is_active( $t ) ) {
							$declined = 'not_planned' === ( $issue['state_reason'] ?? '' );
							$t['status']         = $declined ? 'declined' : 'done';
							$t['date_completed'] = $declined ? null : self::iso( $issue['closed_at'] ?? '' );
							$summary[ $declined ? 'declined' : 'closed' ][] = $label_text;
							$t['date_updated'] = gmdate( 'c' );
							$changed           = true;
						} elseif ( $open && in_array( $t['status'] ?? '', array( 'done', 'declined' ), true ) ) {
							$t['status']         = 'in_progress';
							$t['date_completed'] = null;
							$summary['reopened'][] = $label_text;
							$t['date_updated']   = gmdate( 'c' );
							$changed             = true;
						}
						$t['github']['state'] = $open ? 'open' : 'closed';
						unset( $t );
						continue;
					}
					// New task: only for open issues found by label, and not ignored.
					if ( ! $open || '' === $label || in_array( $key, $s['ignored'], true ) ) {
						continue;
					}
					$author = $issue['assignee']['login'] ?? ( $issue['user']['login'] ?? '' );
					$new    = array(
						'id'             => (int) $data['next_id'],
						'order'          => 0,
						'status'         => 'queued',
						'date_added'     => gmdate( 'c' ),
						'date_completed' => null,
						'request_id'     => null,
						'title'          => sanitize_text_field( $issue['title'] ?? '' ),
						'description'    => self::description( $issue, $repo ),
						'category'       => (string) $s['labels'][ $label ],
						'visible'        => (bool) $s['new_visible'],
						'lead'           => $s['leads'][ $author ] ?? array( 'name' => '', 'user_id' => 0 ),
						'requested_by'   => '',
						'related_url'    => esc_url_raw( $issue['html_url'] ?? '' ),
						'date_submitted' => self::iso( $issue['created_at'] ?? '' ),
						'date_updated'   => gmdate( 'c' ),
						'github'         => array( 'url' => esc_url_raw( $issue['html_url'] ?? '' ), 'state' => 'open' ),
					);
					$data['tasks'][] = $new;
					$data['next_id'] = (int) $data['next_id'] + 1;
					$data['tasks']   = OST_Store::move( $data['tasks'], $new['id'], 'top' );
					$summary['created'][] = sprintf( '#%d %s', $new['id'], $new['title'] );
					$changed        = true;
					$linked[ $key ] = $new['id'];
				}
				return $changed ? true : false;
			}
		);
		if ( is_wp_error( $result ) ) {
			$summary['errors'][] = $result->get_error_message();
		}
		foreach ( $summary['errors'] as $e ) {
			error_log( 'opensiddur-tasks GitHub sync: ' . $e ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions
		}
		update_option( self::LAST, $summary, false );
		return $summary;
	}

	protected static function iso( string $date ): string {
		$ts = strtotime( $date );
		return $ts ? gmdate( 'c', $ts ) : gmdate( 'c' );
	}

	/** The issue's first paragraph as plain text, and a link to the issue. */
	protected static function description( array $issue, string $repo ): string {
		$body  = (string) ( $issue['body'] ?? '' );
		$first = trim( preg_split( '/\R\s*\R/', trim( $body ) )[0] ?? '' );
		$first = trim( preg_replace( array( '/^\s*(#+|>+)\s*/m', '/[*_`]+/', '/\[([^\]]*)\]\([^)]*\)/' ), array( '', '', '$1' ), $first ) );
		if ( mb_strlen( $first ) > 500 ) {
			$first = rtrim( mb_substr( $first, 0, 500 ) ) . '…';
		}
		$link = sprintf( '<a href="%s">%s#%d</a>', esc_url( $issue['html_url'] ?? '' ), esc_html( $repo ), (int) ( $issue['number'] ?? 0 ) );
		$html = '' !== $first ? '<p>' . esc_html( $first ) . '</p>' : '';
		/* translators: %s: link to the GitHub issue */
		return $html . '<p>' . sprintf( esc_html__( 'Tracked on GitHub: %s', 'opensiddur-tasks' ), $link ) . '</p>';
	}
}
