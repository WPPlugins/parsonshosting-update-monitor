<?php
/**
 * F5 health probes: loopback requests to the front page and the login page.
 * Fail = HTTP 500+, no answer, or WordPress's "critical error" page. Two failures in a row
 * after an update are needed before anything is reported.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Health {
	const OPT = 'phum_probes';

	public static function init() {
		add_action( 'phum_probe', array( __CLASS__, 'probe' ) );
	}

	public static function targets() {
		return (array) apply_filters( 'phum_probe_urls', array( home_url( '/' ), wp_login_url() ) );
	}

	/** One request. Returns array(ok, why). */
	public static function check_url( $url, $timeout = 10 ) {
		// Loopback request to this same site: use WordPress core's own setting for local SSL checks, as core does.
		$verify = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$res    = wp_remote_get(
			add_query_arg( 'phum_probe', PHUM_Store::now(), $url ),
			array(
				'timeout'     => $timeout,
				'redirection' => 3,
				'sslverify'   => $verify,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				'user-agent'  => 'ParsonsHosting-UpdateMonitor/' . PHUM_VERSION,
			)
		);
		if ( is_wp_error( $res ) ) {
			return array( false, 'no answer (' . $res->get_error_code() . ')' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code >= 500 ) {
			return array( false, 'HTTP ' . $code );
		}
		$body = (string) wp_remote_retrieve_body( $res );
		if ( false !== stripos( $body, 'There has been a critical error on this website' ) ) {
			return array( false, 'critical error page' );
		}
		return array( true, 'HTTP ' . $code );
	}

	/** Short baseline before an update. Never blocks for long. */
	public static function quick_ok() {
		if ( ! apply_filters( 'phum_baseline_probe', true ) ) {
			return true;
		}
		// Bulk updates (WP-CLI, Smart Update) switch on maintenance mode before the first download,
		// so the front page answers 503 on purpose. That says nothing about the site's health.
		if ( is_file( ABSPATH . '.maintenance' ) ) {
			return true;
		}
		$r = self::check_url( home_url( '/' ), 5 );
		return $r[0];
	}

	public static function schedule_probes() {
		foreach ( (array) apply_filters( 'phum_probe_delays', array( 30, 100 ) ) as $d ) {
			wp_schedule_single_event( PHUM_Store::now() + (int) $d, 'phum_probe', array( (int) $d ) );
		}
	}

	public static function probe() {
		$ok  = true;
		$why = array();
		foreach ( self::targets() as $u ) {
			$r = self::check_url( $u );
			if ( ! $r[0] ) {
				$ok    = false;
				$why[] = wp_parse_url( $u, PHP_URL_PATH ) . ': ' . $r[1];
			}
		}
		$all   = PHUM_Store::get( self::OPT, array() );
		$all[] = array(
			't'   => PHUM_Store::now(),
			'ok'  => $ok,
			'why' => $why,
		);
		PHUM_Store::set( self::OPT, array_slice( $all, -20 ) );
		return $ok;
	}

	/** Verdict for probes taken after $since: fail only on 2 consecutive failures. */
	public static function verdict( $since ) {
		$run = 0;
		$det = array();
		foreach ( PHUM_Store::get( self::OPT, array() ) as $p ) {
			if ( $p['t'] < $since ) {
				continue;
			}
			if ( $p['ok'] ) {
				$run = 0;
				$det = array();
			} else {
				++$run;
				$det = array_merge( $det, $p['why'] );
				if ( $run >= 2 ) {
					return array(
						'result' => 'fail',
						'detail' => array_values( array_unique( $det ) ),
					);
				}
			}
		}
		return array(
			'result' => 'ok',
			'detail' => array(),
		);
	}
}
