<?php
/**
 * Client for the optional, paid ParsonsHosting Alert Service (outside site-down check and text message alerts).
 *
 * Nothing in this file contacts any server unless BOTH are true:
 *   1. the owner ticked "Allow this plugin to contact ParsonsHosting servers" (off by default), and
 *   2. the owner pasted a site key from the ParsonsHosting client area and clicked Connect.
 * Turning the permission off removes the saved key at once, with no further contact. All requests use HTTPS with
 * certificate checks on. Every free feature works the same whether or not a service is connected.
 *
 * Text alerts add two things, both only when the text alerts service is active for the site: a failed-update report
 * (plugin name, versions and problem codes, no error details) and the phone number the owner types in and consents
 * to. The phone number is sent once, to start the confirmation text, and is never stored on this site.
 *
 * Free test messages: with either service on, the owner may ask the service for a few sample alerts (an email, or a
 * text to a number they already confirmed). The request carries only the site key, the site address and which kind of
 * test. The limit (3 per kind per site) is kept and enforced by the service, not here, so this site cannot raise it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Service {
	const OPT      = 'phum_service';
	const API_BASE = 'https://license-api.parsonshosting.com/update-monitor/v1';
	const TIMEOUT  = 10;

	/** Test message kinds and the optional service each one needs. */
	const TEST_CHANNELS = array(
		'email' => 'site_down',
		'sms'   => 'sms',
	);

	public static function init() {
		add_action( 'phum_service_status', array( __CLASS__, 'refresh_status' ) );
	}

	/** API base URL. Filterable for testing against a staging copy of the service. */
	public static function base() {
		return untrailingslashit( (string) apply_filters( 'phum_service_base', self::API_BASE ) );
	}

	public static function data() {
		$d = PHUM_Store::get( self::OPT, array() );
		return array_merge(
			array(
				'key'          => '',
				'connected_at' => 0,
				'status'       => array(),
				'checked_at'   => 0,
				'error'        => '',
				'sms_error'    => '',
				'test_error'   => '',
			),
			is_array( $d ) ? $d : array()
		);
	}

	private static function save( array $d ) {
		PHUM_Store::set( self::OPT, $d );
	}

	public static function has_consent() {
		return true === PHUM_Settings::get( 'remote_consent' );
	}

	public static function is_connected() {
		$d = self::data();
		return self::has_consent() && '' !== $d['key'];
	}

	/** True when the service says this optional feature is active for the site (trial, paid or included with hosting). */
	public static function feature_active( $feature ) {
		if ( ! self::is_connected() ) {
			return false;
		}
		$st = self::data()['status'];
		return ! empty( $st['services'][ $feature ] );
	}

	public static function clean_key( $raw ) {
		$k = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $raw );
		return substr( (string) $k, 0, 100 );
	}

	/** Normalises the status the service returns so the page can show it safely. */
	public static function clean_status( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$state = isset( $raw['state'] ) ? sanitize_key( $raw['state'] ) : 'unknown';
		$all   = array( 'trial', 'active', 'included', 'past_due', 'cancelled', 'expired', 'unknown' );
		if ( ! in_array( $state, $all, true ) ) {
			$state = 'unknown';
		}
		$features = array();
		foreach ( array( 'site_down', 'sms' ) as $f ) {
			$fs             = isset( $raw['features'][ $f ]['state'] ) ? sanitize_key( $raw['features'][ $f ]['state'] ) : 'none';
			$features[ $f ] = array(
				'state'      => in_array( $fs, $all, true ) ? $fs : 'none',
				'trial_ends' => isset( $raw['features'][ $f ]['trial_ends'] ) ? (int) $raw['features'][ $f ]['trial_ends'] : 0,
			);
		}
		$numbers = array();
		foreach ( isset( $raw['sms_numbers'] ) && is_array( $raw['sms_numbers'] ) ? array_slice( $raw['sms_numbers'], 0, 2 ) : array() as $n ) {
			$ns = isset( $n['status'] ) ? sanitize_key( $n['status'] ) : '';
			if ( isset( $n['ending'] ) && in_array( $ns, array( 'pending', 'confirmed', 'stopped' ), true ) ) {
				$numbers[] = array(
					'ending' => substr( preg_replace( '/[^0-9]/', '', (string) $n['ending'] ), 0, 2 ),
					'status' => $ns,
				);
			}
		}
		$limit = isset( $raw['test_limit'] ) ? max( 0, min( 10, (int) $raw['test_limit'] ) ) : 0; // 0 = this service does not offer test messages.
		return array(
			'test_limit'           => $limit,
			'test_email_remaining' => $limit && isset( $raw['test_email_remaining'] ) ? max( 0, min( $limit, (int) $raw['test_email_remaining'] ) ) : 0,
			'test_sms_remaining'   => $limit && isset( $raw['test_sms_remaining'] ) ? max( 0, min( $limit, (int) $raw['test_sms_remaining'] ) ) : 0,
			'state'       => $state,
			'hosted'      => ! empty( $raw['hosted'] ),
			'trial_ends'  => isset( $raw['trial_ends'] ) ? (int) $raw['trial_ends'] : 0,
			'services'    => array(
				'site_down' => ! empty( $raw['services']['site_down'] ),
				'sms'       => ! empty( $raw['services']['sms'] ),
			),
			'features'    => $features,
			'sms_numbers' => $numbers,
		);
	}

	/**
	 * One request to the service. Refuses (no contact at all) without the owner's permission.
	 *
	 * @return array|WP_Error Decoded JSON reply.
	 */
	public static function request( $path, array $body, $blocking = true ) {
		if ( ! self::has_consent() ) {
			return new WP_Error( 'phum_no_consent', __( 'Contact with ParsonsHosting servers is turned off.', 'parsonshosting-update-monitor' ) );
		}
		$res = wp_remote_post(
			self::base() . '/' . ltrim( $path, '/' ),
			array(
				'timeout'     => $blocking ? self::TIMEOUT : 3,
				'blocking'    => (bool) $blocking,
				'sslverify'   => true,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'user-agent'  => 'ParsonsHosting-UpdateMonitor/' . PHUM_VERSION,
				'body'        => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( ! $blocking ) {
			return array();
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = is_array( $json ) && ! empty( $json['message'] ) ? sanitize_text_field( (string) $json['message'] ) : sprintf( 'HTTP %d', $code );
			$data = array( 'status' => $code );
			if ( is_array( $json ) ) {
				$data['limit_reached'] = ! empty( $json['limit_reached'] );
				$data['retry_after']   = isset( $json['retry_after'] ) ? (int) $json['retry_after'] : 0;
				$data['counts']        = array_intersect_key( $json, array_flip( array( 'test_limit', 'test_email_remaining', 'test_sms_remaining' ) ) );
			}
			return new WP_Error( 'phum_service_http', substr( $msg, 0, 200 ), $data );
		}
		return is_array( $json ) ? $json : array();
	}

	/** Connect with a site key. Called only from the Optional services form. */
	public static function connect( $raw_key ) {
		$key = self::clean_key( $raw_key );
		if ( '' === $key ) {
			return new WP_Error( 'phum_bad_key', __( 'Please paste the site key from your ParsonsHosting client area.', 'parsonshosting-update-monitor' ) );
		}
		$r = self::request(
			'connect',
			array(
				'site_key' => $key,
				'site'     => PHUM_Messages::site(),
			)
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		self::save(
			array(
				'key'          => $key,
				'connected_at' => PHUM_Store::now(),
				'status'       => self::clean_status( isset( $r['status'] ) ? $r['status'] : array() ),
				'checked_at'   => PHUM_Store::now(),
				'error'        => '',
			)
		);
		if ( ! wp_next_scheduled( 'phum_service_status' ) ) {
			wp_schedule_event( PHUM_Store::now() + DAY_IN_SECONDS, 'daily', 'phum_service_status' );
		}
		return true;
	}

	/** Once a day while connected, or when the owner clicks Check status. */
	public static function refresh_status() {
		if ( ! self::is_connected() ) {
			wp_clear_scheduled_hook( 'phum_service_status' );
			return false;
		}
		$d               = self::data();
		$r               = self::request(
			'status',
			array(
				'site_key' => $d['key'],
				'site_url' => home_url( '/' ),
			)
		);
		$d['checked_at'] = PHUM_Store::now();
		if ( is_wp_error( $r ) ) {
			$d['error'] = $r->get_error_message();
			self::save( $d );
			return $r;
		}
		$d['status'] = self::clean_status( isset( $r['status'] ) ? $r['status'] : array() );
		$d['error']  = '';
		self::save( $d );
		return true;
	}

	/** Disconnect: tells the service (only if permission is still on), then forgets the key locally either way. */
	public static function disconnect() {
		$d = self::data();
		if ( '' !== $d['key'] && self::has_consent() ) {
			self::request(
				'disconnect',
				array(
					'site_key' => $d['key'],
					'site_url' => home_url( '/' ),
				)
			);
		}
		self::forget();
	}

	/** Removes the key and status locally. No contact. */
	public static function forget() {
		PHUM_Store::set( self::OPT, array() );
		wp_clear_scheduled_hook( 'phum_service_status' );
	}

	/**
	 * Text alerts only: one failed-update report. Sends the plugin's name, old and new version and the problem codes
	 * (F1 to F6). No error details, file paths or addresses. Blocking, because it runs from the background queue and
	 * is retried there.
	 *
	 * @param array $r Report built by PHUM_Messages::report().
	 * @return true|WP_Error
	 */
	public static function send_event( array $r ) {
		if ( ! self::feature_active( 'sms' ) ) {
			return new WP_Error( 'phum_sms_off', __( 'Text alerts are not active for this site.', 'parsonshosting-update-monitor' ), array( 'status' => 403 ) );
		}
		$res = self::request(
			'event',
			array(
				'site_key'    => self::data()['key'],
				'site_url'    => home_url( '/' ),
				'alert_id'    => (string) $r['alert_id'],
				'detected_at' => (string) $r['created'],
				'plugin'      => array(
					'slug' => (string) $r['plugin']['slug'],
					'name' => (string) $r['plugin']['name'],
					'from' => (string) $r['plugin']['from'],
					'to'   => (string) $r['plugin']['to'],
				),
				'codes'       => array_values( array_map( 'strval', (array) $r['codes'] ) ),
			)
		);
		return is_wp_error( $res ) ? $res : true;
	}

	/** Remembers the last text-alerts error (or clears it) so the page can show it. */
	private static function note_sms( $error ) {
		$d              = self::data();
		$d['sms_error'] = (string) $error;
		self::save( $d );
	}

	/**
	 * Starts text alerts for a number the owner typed and consented to. The service texts a confirmation message; the
	 * number is not saved on this site. Only called from the Optional services form, after the consent box is ticked.
	 *
	 * @return true|WP_Error
	 */
	public static function sms_subscribe( $phone ) {
		if ( ! self::feature_active( 'sms' ) ) {
			return new WP_Error( 'phum_sms_off', __( 'Text alerts are not active for this site.', 'parsonshosting-update-monitor' ) );
		}
		$r = self::request(
			'sms_subscribe',
			array(
				'site_key'        => self::data()['key'],
				'site_url'        => home_url( '/' ),
				'phone'           => substr( preg_replace( '/[^0-9+().\- ]/', '', (string) $phone ), 0, 25 ),
				'consent'         => true,
				'consent_version' => '1',
			)
		);
		if ( is_wp_error( $r ) ) {
			self::note_sms( $r->get_error_message() );
			return $r;
		}
		self::note_sms( '' );
		self::refresh_status();
		return true;
	}

	/** Removes a saved number, identified by its last two digits. */
	public static function sms_remove( $ending ) {
		if ( ! self::is_connected() ) {
			return new WP_Error( 'phum_not_connected', __( 'Not connected.', 'parsonshosting-update-monitor' ) );
		}
		$r = self::request(
			'sms_remove',
			array(
				'site_key' => self::data()['key'],
				'site_url' => home_url( '/' ),
				'ending'   => substr( preg_replace( '/[^0-9]/', '', (string) $ending ), 0, 2 ),
			)
		);
		if ( is_wp_error( $r ) ) {
			self::note_sms( $r->get_error_message() );
			return $r;
		}
		self::note_sms( '' );
		self::refresh_status();
		return true;
	}

	/** Stores the test counts the service just reported, so the page shows the right numbers without another request. */
	private static function note_test( $error, $counts ) {
		$d               = self::data();
		$d['test_error'] = (string) $error;
		if ( is_array( $counts ) && isset( $counts['test_limit'] ) ) {
			$d['status'] = array_merge( is_array( $d['status'] ) ? $d['status'] : array(), array_intersect_key( $counts, array_flip( array( 'test_limit', 'test_email_remaining', 'test_sms_remaining' ) ) ) );
		}
		self::save( $d );
	}

	/**
	 * Free test message. Asks the service to queue one sample alert (kind: 'email' or 'sms'). The service decides: it
	 * checks the service is active, a confirmed number exists (text), the 60 second wait and the limit of 3.
	 *
	 * @param string $channel 'email' or 'sms'.
	 * @return true|WP_Error
	 */
	public static function send_test_alert( $channel ) {
		if ( ! isset( self::TEST_CHANNELS[ $channel ] ) ) {
			return new WP_Error( 'phum_test_kind', __( 'Choose an email or a text test.', 'parsonshosting-update-monitor' ) );
		}
		if ( ! self::feature_active( self::TEST_CHANNELS[ $channel ] ) ) {
			return new WP_Error( 'phum_test_off', __( 'This service is not active for this site.', 'parsonshosting-update-monitor' ) );
		}
		$r = self::request(
			'test_alert',
			array(
				'site_key' => self::data()['key'],
				'site_url' => home_url( '/' ),
				'channel'  => $channel,
			)
		);
		if ( is_wp_error( $r ) ) {
			$data = $r->get_error_data();
			self::note_test( $r->get_error_message(), is_array( $data ) && isset( $data['counts'] ) ? $data['counts'] : array() );
			return $r;
		}
		self::note_test( '', $r );
		return true;
	}

	/**
	 * Site-down service only: a watched plugin update has started, so the service checks the site from outside a few
	 * minutes later. Non-blocking, so the update never waits on it.
	 */
	public static function send_watch( $slug, $from, $to ) {
		if ( ! self::feature_active( 'site_down' ) ) {
			return false;
		}
		self::request(
			'watch',
			array(
				'site_key'   => self::data()['key'],
				'site_url'   => home_url( '/' ),
				'plugin'     => array(
					'slug' => (string) $slug,
					'from' => (string) $from,
					'to'   => (string) $to,
				),
				'started_at' => gmdate( 'c', PHUM_Store::now() ),
			),
			false
		);
		return true;
	}
}
