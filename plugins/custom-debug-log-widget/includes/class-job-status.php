<?php
/**
 * Works out from a job's log how it has been doing over a period.
 *
 *   ok       every run that was due ran and succeeded
 *   warn     some failed, or were stopped or missed, and others succeeded
 *   down     nothing has succeeded since the last run was due, or it has stopped running
 *   unknown  there is no log to go by
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenSiddur_Job_Status {

	/** When a daily or weekly job was last due, given its time on the server clock (UTC). */
	public static function last_due( array $job, int $now ): int {
		$due = strtotime( gmdate( 'Y-m-d', $now ) . ' ' . $job['at'] . ' UTC' );
		for ( $i = 0; $i < 8; $i++, $due -= DAY_IN_SECONDS ) {
			if ( $due <= $now && ( empty( $job['weekday'] ) || (int) gmdate( 'N', $due ) === (int) $job['weekday'] ) ) {
				break;
			}
		}
		return $due;
	}

	/**
	 * Where to start reading. A daily job can't be judged by the last two
	 * hours, so its period always goes back to when it was last due (and to the
	 * time before, while today's is not yet overdue).
	 */
	public static function since( array $job, int $period, int $now ): int {
		$since = $now - $period;
		if ( isset( $job['at'] ) ) {
			$due = self::last_due( $job, $now );
			if ( $now - $due < $job['grace'] + $job['longest'] ) {
				$due -= empty( $job['weekday'] ) ? DAY_IN_SECONDS : WEEK_IN_SECONDS;
			}
			$since = min( $since, $due - MINUTE_IN_SECONDS );
		}
		return $since;
	}

	public static function check( array $job, int $period, int $now ): array {
		$file = (string) $job['log'];
		$out  = array(
			'name' => $job['name'], 'when' => $job['when'], 'state' => 'unknown', 'summary' => '', 'notes' => array(),
			'last_success' => 0, 'last_took' => null, 'next' => self::next_due( $job, $now ), 'log' => $file, 'has_log' => false,
		);
		if ( '' === $file || ! @is_readable( $file ) ) {
			$out['summary'] = '' === $file ? 'No log is set up.' : 'The log is missing, or WordPress may not read it.';
			return $out;
		}
		$out['has_log'] = true;
		$since = self::since( $job, $period, $now );

		// Read the runs. Each starts with a "===== date =====" line. A run that
		// found the one before it still going says "Skipped", inside that one's lines.
		$runs   = array();
		$open   = null; // the run whose result is still to come
		$latest = null;
		$php    = array( 'fatal' => 0, 'warning' => 0, 'notice' => 0 );
		$fatals = array();
		OpenSiddur_Log_Reader::each_line( $file, $since, function ( $line ) use ( &$runs, &$open, &$latest, &$php, &$fatals, $since ) {
			$first = $line[0] ?? '';
			if ( '=' === $first && ( $time = OpenSiddur_Log_Reader::start_time( $line ) ) ) {
				$runs[] = array( 'start' => $time, 'result' => '', 'took' => null, 'why' => '' );
				$latest = array_key_last( $runs );
				if ( null === $open ) {
					$open = $latest;
				}
			} elseif ( 'S' === $first && null !== $latest && 0 === strncmp( $line, 'Skipped:', 8 ) ) {
				$runs[ $latest ]['result'] = 'skipped';
				if ( $open === $latest ) {
					$open = null;
				}
			} elseif ( 'R' === $first && preg_match( '/^Result: (SUCCESS|FAILURE)(.*)/', $line, $m ) ) {
				// A new run can only start once the lock is free, so an older
				// open run was stopped, and this is the latest one's result.
				$i = ( null !== $latest && '' === $runs[ $latest ]['result'] ) ? $latest : $open;
				if ( null !== $i ) {
					$runs[ $i ]['result'] = 'SUCCESS' === $m[1] ? 'ok' : 'failed';
					$runs[ $i ]['why']    = 'SUCCESS' === $m[1] ? '' : trim( $m[2], ' ()' );
					if ( preg_match( '/(\d+)s\b/', $m[2], $t ) ) {
						$runs[ $i ]['took'] = (int) $t[1];
					}
				}
				$open = null;
			} elseif ( '[' === $first && preg_match( '/^\[[^\]]+\] PHP (Fatal error|Parse error|Warning|Notice|Deprecated):\s+(.*)/', $line, $m ) ) {
				if ( 'F' === $m[1][0] || 'Pa' === substr( $m[1], 0, 2 ) ) {
					$php['fatal']++;
					$text = mb_strimwidth( mb_scrub( $m[2], 'UTF-8' ), 0, 220, '…', 'UTF-8' );
					$fatals[ $text ] = ( $fatals[ $text ] ?? 0 ) + 1;
				} else {
					$php[ 'Warning' === $m[1] ? 'warning' : 'notice' ]++;
				}
			}
		} );

		// Runs with no result: still going, or stopped from outside
		$last_real = null;
		$silent    = isset( $job['silent'] ) && $now - (int) filemtime( $file ) > $job['silent'];
		foreach ( $runs as $i => $r ) {
			if ( 'skipped' !== $r['result'] ) {
				$last_real = $i;
			}
		}
		$count = array( 'ok' => 0, 'failed' => 0, 'stopped' => 0, 'skipped' => 0, 'running' => 0 );
		foreach ( $runs as $i => &$r ) {
			if ( '' === $r['result'] ) {
				$r['result'] = ( $i === $last_real && ! $silent && $now - $r['start'] < $job['longest'] ) ? 'running' : 'stopped';
				$r['why']    = 'running' === $r['result'] ? '' : 'Ended without a result (stopped from outside?)';
			}
			$count[ $r['result'] ]++;
			if ( 'ok' === $r['result'] ) {
				$out['last_success'] = $r['start'];
				$out['last_took']    = $r['took'];
			}
		}
		unset( $r );
		$bad = $count['failed'] + $count['stopped'];

		// Runs that should have started and didn't
		$missed = 0;
		$quiet  = false;
		if ( isset( $job['every'] ) ) {
			$starts = array_column( $runs, 'start' );
			foreach ( array_slice( $starts, 1 ) as $k => $start ) {
				$gap = $start - $starts[ $k ];
				if ( $gap > 2 * $job['every'] ) {
					$missed += (int) round( $gap / $job['every'] ) - 1;
				}
			}
			$quiet = ! $starts || $now - end( $starts ) > $job['grace'];
			$down  = $quiet || ( $bad && ! $count['ok'] ) || self::last_all_bad( $runs, 3 );
		} else {
			$due     = self::last_due( $job, $now );
			$since_due = array_filter( $runs, fn( $r ) => $r['start'] >= $due - MINUTE_IN_SECONDS && 'skipped' !== $r['result'] );
			$results = array_column( $since_due, 'result' );
			$quiet   = ! $since_due && $now - $due > $job['grace'];
			$down    = $quiet || ( $results && ! array_intersect( array( 'ok', 'running' ), $results ) );
		}

		$out['state'] = $down ? 'down' : ( $bad || $missed || $php['fatal'] ? 'warn' : 'ok' );

		// In words
		$parts = array();
		if ( $count['ok'] ) {
			$parts[] = number_format_i18n( $count['ok'] ) . ' succeeded';
		}
		if ( $count['failed'] ) {
			$parts[] = number_format_i18n( $count['failed'] ) . ' failed';
		}
		if ( $count['stopped'] ) {
			$parts[] = number_format_i18n( $count['stopped'] ) . ' stopped partway';
		}
		if ( $missed ) {
			$parts[] = number_format_i18n( $missed ) . ' missed';
		}
		if ( $count['running'] ) {
			$parts[] = '1 running now';
		}
		$out['summary'] = $parts ? implode( ', ', $parts ) : 'No runs';
		if ( $quiet ) {
			$out['notes'][] = array( 'text' => isset( $job['every'] ) ? 'Nothing has started lately. Is the cron job still set up?' : 'The last run that was due did not start.' );
		}
		foreach ( array_slice( array_reverse( array_filter( $runs, fn( $r ) => in_array( $r['result'], array( 'failed', 'stopped' ), true ) ) ), 0, 3 ) as $r ) {
			$out['notes'][] = array( 'time' => $r['start'], 'text' => '' !== $r['why'] ? mb_scrub( $r['why'], 'UTF-8' ) : 'Failed' );
		}
		if ( $php['fatal'] ) {
			arsort( $fatals );
			$out['notes'][] = array( 'text' => sprintf( 'PHP fatal errors: %s. Most often: %s', number_format_i18n( $php['fatal'] ), array_key_first( $fatals ) ) );
		}
		$out['since']     = $since;
		$out['covers']    = ( $runs && $runs[0]['start'] - $since > 2 * ( $job['every'] ?? PHP_INT_MAX / 4 ) ) ? $runs[0]['start'] : 0;
		$out['php']       = isset( $job['every'] ) ? $php : null;
		$out['size']      = size_format( filesize( $file ), 1 );
		return $out;
	}

	/** Did the last $n finished runs all go wrong? */
	private static function last_all_bad( array $runs, int $n ): bool {
		$done = array_filter( $runs, fn( $r ) => in_array( $r['result'], array( 'ok', 'failed', 'stopped' ), true ) );
		$last = array_slice( array_column( $done, 'result' ), -$n );
		return count( $last ) === $n && ! in_array( 'ok', $last, true );
	}

	private static function next_due( array $job, int $now ): int {
		if ( ! isset( $job['at'] ) ) {
			return 0;
		}
		return self::last_due( $job, $now ) + ( empty( $job['weekday'] ) ? DAY_IN_SECONDS : WEEK_IN_SECONDS );
	}

	/** The files a job uses, for troubleshooting. Nothing here opens or takes a lock. */
	public static function files( array $job ): array {
		$script = (string) ( $job['script'] ?? '' );
		$set    = array();
		if ( '' !== $script && @is_readable( $script ) &&
			preg_match_all( '/^(LOG|LOCK|STATE)="([^"$]+)"/m', (string) file_get_contents( $script, false, null, 0, 65536 ), $m ) ) {
			$set = array_combine( $m[1], $m[2] );
		}
		$out   = array( self::file( 'Log', (string) $job['log'] ) );
		if ( isset( $set['LOG'] ) && $set['LOG'] !== $job['log'] ) {
			$out[] = self::file( 'Log set in the script (not the one read here)', $set['LOG'] );
		}
		if ( '' !== $script ) {
			$out[] = self::file( 'Script', $script );
		}
		if ( isset( $set['LOCK'] ) ) {
			$out[] = self::file( 'Lock file', $set['LOCK'] );
		}
		if ( isset( $set['STATE'] ) ) {
			$state = self::file( 'State file', $set['STATE'] );
			if ( $state['found'] && @is_readable( $set['STATE'] ) ) {
				$state['holds'] = mb_scrub( str_replace( "\n", ', ', trim( (string) file_get_contents( $set['STATE'], false, null, 0, 2000 ) ) ), 'UTF-8' );
			}
			$out[] = $state;
		}
		return $out;
	}

	private static function file( string $label, string $path ): array {
		$found = '' !== $path && @file_exists( $path );
		return array(
			'label'    => $label,
			'path'     => $path,
			'found'    => $found,
			'size'     => $found ? size_format( filesize( $path ), 1 ) : '',
			'modified' => $found ? (int) filemtime( $path ) : 0,
		);
	}

	/** Versions and settings, for troubleshooting. No keys or passwords. */
	public static function system(): array {
		$repo = defined( 'OPENSIDDUR_JSON_REPO_DIR' ) ? (string) OPENSIDDUR_JSON_REPO_DIR : '';
		return array_filter( array(
			'WordPress'         => get_bloginfo( 'version' ) . ', in ' . untrailingslashit( ABSPATH ),
			'PHP'               => PHP_VERSION . ' (' . PHP_SAPI . '), memory limit ' . ini_get( 'memory_limit' ),
			'WordPress time zone' => wp_timezone_string() . ' (now ' . wp_date( 'Y-m-d H:i:s T' ) . ')',
			'Server time zone'  => 'the cron jobs and the sync logs use the server clock, UTC',
			'DISABLE_WP_CRON'   => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'on' : 'off',
			'Repository copy'   => $repo,
		) );
	}

	/** Things WordPress knows anyway, for the line at the bottom. */
	public static function extras( int $now ): array {
		$out = array();

		// WP-Cron events that are more than 15 minutes late
		$late = array();
		foreach ( (array) _get_cron_array() as $time => $hooks ) {
			if ( is_numeric( $time ) && $time < $now - 15 * MINUTE_IN_SECONDS ) {
				$late = array_merge( $late, array_keys( (array) $hooks ) );
			}
		}
		$out[] = array(
			'label' => 'Overdue WP-Cron events',
			'text'  => $late ? count( $late ) . ': ' . implode( ', ', array_slice( array_unique( $late ), 0, 4 ) ) . ( count( array_unique( $late ) ) > 4 ? '…' : '' ) : 'none',
			'bad'   => (bool) $late,
		);

		// UpdraftPlus's last full backup
		$last = get_option( 'updraft_last_backup' );
		if ( is_array( $last ) && ! empty( $last['backup_time'] ) ) {
			$failed = isset( $last['success'] ) && ! $last['success'];
			$out[]  = array( 'label' => 'Last UpdraftPlus backup', 'time' => (int) $last['backup_time'], 'text' => $failed ? 'with errors' : '', 'bad' => $failed );
		}
		return $out;
	}
}
