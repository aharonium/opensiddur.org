<?php
/**
 * Reads the part of a log that belongs to a period, without loading the file.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OpenSiddur_Log_Reader {

	/** At most this much of a log is read, counted from its end. */
	const MAX_BYTES = 24 * 1024 * 1024;

	/**
	 * The time in a "===== Fri Dec 25 08:17:01 AM UTC 2026 =====" line, or 0.
	 * (strtotime can take the year at the end for a time, so it is put in order first.)
	 */
	public static function start_time( string $line ): int {
		if ( 0 !== strncmp( $line, '=====', 5 ) ||
			! preg_match( '/^=====\s+\w{3}\s+(\w{3})\s+(\d{1,2})\s+(\d{1,2}:\d{2}:\d{2})(\s+[AP]M)?\s+(\S+)\s+(\d{4})\s+=====/', $line, $m ) ) {
			return 0;
		}
		return (int) strtotime( "$m[2] $m[1] $m[6] $m[3]$m[4] $m[5]" );
	}

	/** The time in a "[25-Dec-2026 18:00:00 UTC] ..." line, or 0. */
	public static function php_time( string $line ): int {
		if ( '[' !== ( $line[0] ?? '' ) || ! preg_match( '/^\[(\d{1,2}-\w{3}-\d{4} \d{2}:\d{2}:\d{2}) ([^\]]+)\]/', $line, $m ) ) {
			return 0;
		}
		return (int) strtotime( "$m[1] $m[2]" );
	}

	/**
	 * Calls $each( $line ) for every line from the first run that started at or
	 * after $since. Finds the place by halving, so an hour's lines at the end of
	 * a 20 MB log cost a few small reads.
	 */
	public static function each_line( string $file, int $since, callable $each ): bool {
		$fp = @fopen( $file, 'rb' );
		if ( ! $fp ) {
			return false;
		}
		$size = (int) fstat( $fp )['size'];
		$low  = max( 0, $size - self::MAX_BYTES );
		$high = $size;
		while ( $high - $low > 65536 ) {
			$middle = intdiv( $low + $high, 2 );
			fseek( $fp, $middle );
			fgets( $fp, 65536 ); // the rest of a line cut in two
			$found = 0;
			$at    = $middle;
			while ( ( $at = ftell( $fp ) ) < $high && false !== ( $line = fgets( $fp, 65536 ) ) ) {
				if ( $found = self::start_time( $line ) ) {
					break;
				}
			}
			if ( $found && $found < $since ) {
				$low = $at;
			} else {
				$high = $middle;
			}
		}

		fseek( $fp, $low );
		$inside = false;
		while ( false !== ( $line = fgets( $fp, 65536 ) ) ) {
			if ( ! $inside ) {
				$time   = self::start_time( $line ) ?: self::php_time( $line );
				$inside = $time >= $since;
			}
			if ( $inside ) {
				$each( rtrim( $line, "\r\n" ) );
			}
		}
		fclose( $fp );
		return true;
	}

	/** The last $max lines of the period, as text, with the number left out. */
	public static function text( string $file, int $since, int $max = 1500 ): ?array {
		$lines = array();
		$total = 0;
		$ok = self::each_line( $file, $since, function ( $line ) use ( &$lines, &$total, $max ) {
			$lines[] = mb_scrub( strlen( $line ) > 2000 ? substr( $line, 0, 2000 ) . ' …' : $line, 'UTF-8' );
			if ( ++$total % $max === 0 ) {
				$lines = array_slice( $lines, -$max );
			}
		} );
		return $ok ? array( 'text' => implode( "\n", array_slice( $lines, -$max ) ), 'left_out' => max( 0, $total - $max ) ) : null;
	}
}
