<?php
/**
 * What Cloudflare counted: the last 24 full hours beside the 24 before them.
 *
 * W3 Total Cache's own Cloudflare widget sends Cloudflare the site's local time
 * marked as UTC, so on a site whose time zone isn't UTC it shows a different
 * hour from the one it names. This one asks in UTC.
 *
 * It signs in with the key saved in W3TC's Cloudflare settings. The key is read
 * when needed, sent only to api.cloudflare.com, and never stored, shown or
 * passed to the browser.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OpenSiddur_Traffic {
	const CACHE = 'opensiddur_cf_traffic';

	/** Returns the figures, or array( 'error' => why there are none ). */
	public static function status( int $now ): array {
		$saved = get_transient( self::CACHE );
		if ( is_array( $saved ) ) {
			return $saved;
		}
		$info = self::look( $now );
		set_transient( self::CACHE, $info, isset( $info['error'] ) ? MINUTE_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
		return $info;
	}

	private static function look( int $now ): array {
		$login = self::login();
		if ( ! $login ) {
			return array( 'error' => 'W3TC isn’t signed in to Cloudflare, so there is nothing to ask with.' );
		}
		$end   = $now - $now % HOUR_IN_SECONDS;
		$start = $end - 2 * DAY_IN_SECONDS;
		$range = sprintf( 'datetime_geq:"%s",datetime_lt:"%s",requestSource:"eyeball"', gmdate( 'Y-m-d\TH:i:s\Z', $start ), gmdate( 'Y-m-d\TH:i:s\Z', $end ) );
		$ask   = fn( $name, $filter, $sum = '' ) => "$name: httpRequestsAdaptiveGroups(limit:60,orderBy:[datetimeHour_ASC],filter:{{$range}$filter}){count dimensions{datetimeHour}$sum}";
		$query = '{viewer{zones(filter:{zoneTag:"' . $login['zone'] . '"}){'
			. $ask( 'all', '' ) . ' '
			. $ask( 'cached', ',cacheStatus_in:["hit","stale","revalidated","updating"]' ) . ' '
			. $ask( 'stopped', ',securityAction_in:["block","challenge","jschallenge","managed_challenge"]' ) . ' '
			. $ask( 'server', ',originResponseStatus_gt:0', ' sum{originResponseDurationMs}' )
			. '}}}';

		$response = wp_remote_post( 'https://api.cloudflare.com/client/v4/graphql', array(
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => $login['headers'],
			'body'        => wp_json_encode( array( 'query' => $query ) ),
		) );
		if ( is_wp_error( $response ) ) {
			return array( 'error' => 'Cloudflare couldn’t be reached: ' . $response->get_error_message() );
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		$zone = $data['data']['viewer']['zones'][0] ?? null;
		if ( ! empty( $data['errors'] ) || ! is_array( $zone ) ) {
			$why = $data['errors'][0]['message'] ?? 'HTTP ' . wp_remote_retrieve_response_code( $response );
			return array( 'error' => 'Cloudflare gave no figures: ' . mb_substr( (string) $why, 0, 200 ) . '. W3TC’s key may lack the “Analytics: Read” permission.' );
		}

		$middle = $end - DAY_IN_SECONDS;
		$empty  = array( 'all' => 0, 'cached' => 0, 'stopped' => 0, 'server' => 0, 'seconds' => 0 );
		$info   = array( 'time' => $now, 'from' => $middle, 'to' => $end, 'now' => $empty, 'before' => $empty, 'busiest' => null );
		foreach ( array( 'all', 'cached', 'stopped', 'server' ) as $name ) {
			foreach ( (array) ( $zone[ $name ] ?? array() ) as $row ) {
				$hour = (int) strtotime( (string) ( $row['dimensions']['datetimeHour'] ?? '' ) );
				$day  = $hour >= $middle ? 'now' : 'before';
				$info[ $day ][ $name ] += (int) $row['count'];
				if ( 'server' === $name ) {
					$seconds                  = (float) ( $row['sum']['originResponseDurationMs'] ?? 0 ) / 1000;
					$info[ $day ]['seconds'] += $seconds;
					if ( 'now' === $day && ( ! $info['busiest'] || $row['count'] > $info['busiest']['count'] ) ) {
						$info['busiest'] = array( 'time' => $hour, 'count' => (int) $row['count'] );
					}
				}
			}
		}
		return $info;
	}

	private static function login(): ?array {
		try {
			if ( ! function_exists( 'w3tc_config' ) ) {
				return null;
			}
			$config = w3tc_config();
			$get    = fn( $name ) => trim( (string) $config->get_string( array( 'cloudflare', $name ) ) );
			$key    = $get( 'key' );
			$email  = $get( 'email' );
			$zone   = $get( 'zone_id' );
		} catch ( \Throwable $e ) {
			return null;
		}
		if ( '' === $key || ! preg_match( '/^[a-f0-9]{32}$/i', $zone ) ) {
			return null;
		}
		$headers = array( 'Content-Type' => 'application/json' );
		// The older kind of key goes with an email address; tokens don't
		if ( 37 === strlen( $key ) || str_starts_with( $key, 'cfk_' ) ) {
			$headers += array( 'X-Auth-Key' => $key, 'X-Auth-Email' => $email );
		} else {
			$headers += array( 'Authorization' => 'Bearer ' . $key );
		}
		return array( 'zone' => $zone, 'headers' => $headers );
	}
}
