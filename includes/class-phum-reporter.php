<?php
/**
 * Turns detected problems into a local log row and one owner email per batch (free, wp_mail). Update problems are not
 * sent to any outside server unless the owner has turned on the optional text alerts service and it is active for
 * this site; then only the plugin name, versions and problem codes are reported (PHUM_Service::send_event()). An email
 * or report that cannot be delivered right away waits in a small local outbox and is retried with backoff.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Reporter {
	const PENDING    = 'phum_queue';
	const OUTBOX     = 'phum_outbox';
	const SENT       = 'phum_sent';
	const REPEAT_TTL = 604800; // the same problem for the same plugin is emailed once a week at most
	const OUTBOX_CAP = 100;
	const MAX_TRIES  = 10;

	public static function init() {
		add_action( 'phum_tick', array( __CLASS__, 'flush' ), 50 );
		add_action( 'phum_flush', array( __CLASS__, 'flush' ) );
	}

	public static function queue( array $event ) {
		$q   = PHUM_Store::get( self::PENDING, array() );
		$q   = is_array( $q ) ? $q : array();
		$q[] = $event;
		PHUM_Store::set( self::PENDING, $q );
		if ( ! wp_next_scheduled( 'phum_flush' ) ) {
			wp_schedule_single_event( PHUM_Store::now() + 30, 'phum_flush' );
		}
	}

	public static function outbox() {
		$o = PHUM_Store::get( self::OUTBOX, array() );
		return is_array( $o ) ? $o : array();
	}

	public static function flush() {
		$pending = PHUM_Store::get( self::PENDING, array() );
		PHUM_Store::set( self::PENDING, array() );
		$now  = PHUM_Store::now();
		$sent = PHUM_Store::get( self::SENT, array() );
		$sent = is_array( $sent ) ? $sent : array();
		foreach ( $sent as $k => $t ) {
			if ( $now - (int) $t > self::REPEAT_TTL ) {
				unset( $sent[ $k ] );
			}
		}
		$to    = PHUM_Messages::recipients();
		$fresh = array();
		$box   = self::outbox();
		foreach ( is_array( $pending ) ? $pending : array() as $e ) {
			if ( empty( $e['slug'] ) || empty( $e['codes'] ) ) {
				continue;
			}
			$r   = PHUM_Messages::report( $e );
			$key = PHUM_Messages::dedupe_key( $r['plugin']['slug'], $r['plugin']['to'], $r['codes'] );
			if ( isset( $sent[ $key ] ) ) {
				PHUM_Log::add( $r, 'repeat' );
			} else {
				$sent[ $key ] = $now;
				PHUM_Log::add( $r, $to ? 'queued' : 'no_address' );
				$fresh[] = $r;
			}
		}
		PHUM_Store::set( self::SENT, $sent );
		$email = PHUM_Messages::owner_email( $fresh, $to );
		if ( $email ) {
			$box[] = array(
				'type'    => 'owner_email',
				'report'  => $email,
				'tries'   => 0,
				'next_at' => 0,
			);
		}
		if ( $fresh && PHUM_Service::feature_active( 'sms' ) ) {
			foreach ( $fresh as $r ) {
				$box[] = array(
					'type'    => 'event',
					'report'  => $r,
					'tries'   => 0,
					'next_at' => 0,
				);
				PHUM_Log::mark( array( $r['alert_id'] ), 'service', 'queued' );
			}
		}
		PHUM_Store::set( self::OUTBOX, array_slice( $box, -self::OUTBOX_CAP ) );
		return self::deliver();
	}

	/** Tries everything in the outbox that is due. Returns the number of items still waiting. */
	public static function deliver() {
		$now  = PHUM_Store::now();
		$keep = array();
		foreach ( self::outbox() as $item ) {
			if ( (int) $item['next_at'] > $now ) {
				$keep[] = $item;
				continue;
			}
			if ( 'owner_email' === $item['type'] ) {
				$res   = PHUM_Mailer::send( $item['report'] );
				$ids   = (array) $item['report']['alerts'];
				$field = 'email';
			} elseif ( 'event' === $item['type'] ) {
				$res   = PHUM_Service::send_event( $item['report'] );
				$ids   = array( $item['report']['alert_id'] );
				$field = 'service';
				if ( is_wp_error( $res ) ) {
					$status = (int) ( is_array( $res->get_error_data() ) && isset( $res->get_error_data()['status'] ) ? $res->get_error_data()['status'] : 0 );
					if ( 'phum_no_consent' === $res->get_error_code() || in_array( $status, array( 400, 401, 403, 404 ), true ) ) {
						PHUM_Log::mark( $ids, $field, 'not_sent' ); // permission off, or the service says no: asking again will not help
						continue;
					}
				}
			} else {
				continue;
			}
			if ( true === $res ) {
				PHUM_Log::mark( $ids, $field, 'sent' );
				continue;
			}
			++$item['tries'];
			if ( $item['tries'] >= self::MAX_TRIES ) {
				PHUM_Log::mark( $ids, $field, 'failed' );
				continue;
			}
			$item['next_at'] = $now + min( 3600, 60 * ( 2 ** $item['tries'] ) );
			PHUM_Log::mark( $ids, $field, 'retrying' );
			$keep[] = $item;
		}
		PHUM_Store::set( self::OUTBOX, $keep );
		return count( $keep );
	}
}
