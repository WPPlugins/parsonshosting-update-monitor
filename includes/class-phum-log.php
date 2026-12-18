<?php
/**
 * Local "Update problems" log: one row per detected problem, kept in this site's database (newest 50).
 * Free, never sent anywhere by itself, and shown on the Update problems tab and in Site Health.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Log {
	const OPT = 'phum_problems';
	const MAX = 50;

	public static function all() {
		$v = PHUM_Store::get( self::OPT, array() );
		return is_array( $v ) ? $v : array();
	}

	/**
	 * @param array $report Built by PHUM_Messages::report().
	 */
	public static function add( array $report, $email = 'queued' ) {
		$all   = self::all();
		$all[] = array(
			'id'      => (string) $report['alert_id'],
			't'       => PHUM_Store::now(),
			'slug'    => (string) $report['plugin']['slug'],
			'name'    => (string) $report['plugin']['name'],
			'from'    => (string) $report['plugin']['from'],
			'to'      => (string) $report['plugin']['to'],
			'codes'   => array_values( (array) $report['codes'] ),
			'detail'  => array_slice( array_values( (array) $report['detail'] ), 0, 5 ),
			'email'   => (string) $email,
			'service' => '',
		);
		PHUM_Store::set( self::OPT, array_slice( $all, -self::MAX ) );
	}

	/** Sets a field (email or service) on the rows with these alert ids. */
	public static function mark( array $ids, $field, $value ) {
		if ( ! in_array( $field, array( 'email', 'service' ), true ) ) {
			return;
		}
		$all = self::all();
		foreach ( $all as $i => $row ) {
			if ( in_array( $row['id'], $ids, true ) ) {
				$all[ $i ][ $field ] = (string) $value;
			}
		}
		PHUM_Store::set( self::OPT, $all );
	}

	/** Newest first. */
	public static function recent( $limit = self::MAX ) {
		return array_slice( array_reverse( self::all() ), 0, (int) $limit );
	}

	public static function since( $t ) {
		return array_values(
			array_filter(
				self::all(),
				function ( $r ) use ( $t ) {
					return (int) $r['t'] >= (int) $t;
				}
			)
		);
	}

	public static function clear() {
		PHUM_Store::set( self::OPT, array() );
	}
}
