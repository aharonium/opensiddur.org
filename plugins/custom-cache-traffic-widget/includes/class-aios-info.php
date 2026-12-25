<?php
/**
 * What All In One Security has recorded, read from its own tables.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OpenSiddur_AIOS_Info {
	const CACHE  = 'opensiddur_aios_info';
	const NEWEST = 20000; // records looked at, at most: the table can grow very large

	public static function status( int $now ): array {
		$saved = get_transient( self::CACHE );
		if ( is_array( $saved ) ) {
			return $saved;
		}
		$info = self::look( $now );
		set_transient( self::CACHE, $info, 5 * MINUTE_IN_SECONDS );
		return $info;
	}

	private static function look( int $now ): array {
		global $wpdb;
		$info  = array( 'time' => $now, 'active' => defined( 'AIO_WP_SECURITY_VERSION' ), 'version' => defined( 'AIO_WP_SECURITY_VERSION' ) ? AIO_WP_SECURITY_VERSION : '', 'firewall' => self::firewall(), 'events' => null, 'covers' => null, 'locked' => null, 'blocked' => null );
		$audit = defined( 'AIOWPSEC_TBL_AUDIT_LOG' ) ? AIOWPSEC_TBL_AUDIT_LOG : $wpdb->base_prefix . 'aiowps_audit_log';
		$locks = defined( 'AIOWPSEC_TBL_LOGIN_LOCKOUT' ) ? AIOWPSEC_TBL_LOGIN_LOCKOUT : $wpdb->prefix . 'aiowps_login_lockdown';
		$block = defined( 'AIOWPSEC_TBL_PERM_BLOCK' ) ? AIOWPSEC_TBL_PERM_BLOCK : $wpdb->prefix . 'aiowps_permanent_block';
		$quiet = $wpdb->suppress_errors( true );

		if ( self::has( $audit ) ) {
			// The newest records by ID, so the whole table is never read
			$rows = $wpdb->get_results( $wpdb->prepare(
				"SELECT event_type, SUM(created >= %d) AS day, COUNT(*) AS week, COUNT(DISTINCT ip) AS ips
				 FROM ( SELECT event_type, ip, created FROM `$audit` ORDER BY id DESC LIMIT %d ) AS newest
				 WHERE created >= %d GROUP BY event_type ORDER BY week DESC",
				$now - DAY_IN_SECONDS, self::NEWEST, $now - WEEK_IN_SECONDS
			) );
			if ( ! $wpdb->last_error ) {
				$info['events'] = array_map( fn( $r ) => array( 'type' => $r->event_type, 'day' => (int) $r->day, 'week' => (int) $r->week, 'ips' => (int) $r->ips ), (array) $rows );
				// Is that limit reached before a week is up?
				$oldest = (int) $wpdb->get_var( $wpdb->prepare( "SELECT created FROM `$audit` ORDER BY id DESC LIMIT 1 OFFSET %d", self::NEWEST - 1 ) );
				if ( $oldest > $now - WEEK_IN_SECONDS ) {
					$info['covers'] = $oldest;
				}
			}
		}
		if ( self::has( $locks ) ) {
			$n              = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `$locks` WHERE released > %d", $now ) );
			$info['locked'] = $wpdb->last_error ? null : (int) $n;
		}
		if ( self::has( $block ) ) {
			$n               = $wpdb->get_var( "SELECT COUNT(*) FROM `$block`" );
			$info['blocked'] = $wpdb->last_error ? null : (int) $n;
		}
		$wpdb->suppress_errors( $quiet );
		return $info;
	}

	private static function has( string $table ): bool {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/** Is the PHP firewall set up? Null if this version of AIOS can't say. */
	private static function firewall(): ?bool {
		try {
			return method_exists( 'AIOWPSecurity_Utility_Firewall', 'is_firewall_setup' ) ? (bool) AIOWPSecurity_Utility_Firewall::is_firewall_setup() : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
