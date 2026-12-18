<?php
/**
 * Site Health (Tools > Site Health): one status test for recent update problems, and a section in the Info tab.
 * Free; uses only data stored on this site.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Site_Health {
	const WINDOW = 604800; // problems from the last 7 days

	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
		add_filter( 'debug_information', array( __CLASS__, 'info' ) );
	}

	public static function tests( $tests ) {
		$tests['direct']['phum_update_problems'] = array(
			'label' => __( 'Plugin update problems', 'parsonshosting-update-monitor' ),
			'test'  => array( __CLASS__, 'test' ),
		);
		return $tests;
	}

	public static function test() {
		$set     = PHUM_Settings::all();
		$watched = count( array_filter( (array) $set['monitored'] ) );
		$recent  = PHUM_Log::since( PHUM_Store::now() - self::WINDOW );
		$link    = '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . PHUM_Admin::PAGE . '&tab=problems' ) ) . '">' . esc_html__( 'Open the Update problems log', 'parsonshosting-update-monitor' ) . '</a></p>';
		$out     = array(
			'label'       => __( 'No plugin update problems in the last 7 days', 'parsonshosting-update-monitor' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Plugin updates', 'parsonshosting-update-monitor' ),
				'color' => 'blue',
			),
			/* translators: %d: number of watched plugins */
			'description' => '<p>' . esc_html( sprintf( _n( 'Update Monitor is watching %d plugin for failed updates.', 'Update Monitor is watching %d plugins for failed updates.', $watched, 'parsonshosting-update-monitor' ), $watched ) ) . '</p>',
			'actions'     => $link,
			'test'        => 'phum_update_problems',
		);
		if ( $recent ) {
			$items = '';
			foreach ( array_slice( array_reverse( $recent ), 0, 5 ) as $r ) {
				$items .= '<li>' . esc_html( $r['name'] . ' (' . $r['from'] . ' → ' . $r['to'] . '): ' . implode( '; ', array_map( array( 'PHUM_Messages', 'label' ), $r['codes'] ) ) ) . '</li>';
			}
			$out['status']         = 'recommended';
			$out['badge']['color'] = 'orange';
			/* translators: %d: number of problems */
			$out['label']       = sprintf( _n( '%d plugin update problem in the last 7 days', '%d plugin update problems in the last 7 days', count( $recent ), 'parsonshosting-update-monitor' ), count( $recent ) );
			$out['description'] = '<p>' . esc_html__( 'Update Monitor found a problem after a plugin update. Check that your site works and look at the plugins below.', 'parsonshosting-update-monitor' ) . '</p><ul>' . $items . '</ul>';
		} elseif ( 0 === $watched ) {
			$out['status']      = 'recommended';
			$out['label']       = __( 'No plugins are being watched for failed updates', 'parsonshosting-update-monitor' );
			$out['description'] = '<p>' . esc_html__( 'Choose the plugins Update Monitor should watch. Watching is free and runs on this site.', 'parsonshosting-update-monitor' ) . '</p>';
			$out['actions']     = '<p><a href="' . esc_url( admin_url( 'admin.php?page=' . PHUM_Admin::PAGE ) ) . '">' . esc_html__( 'Choose plugins to watch', 'parsonshosting-update-monitor' ) . '</a></p>';
		}
		return $out;
	}

	public static function info( $info ) {
		$set                                   = PHUM_Settings::all();
		$last                                  = PHUM_Log::recent( 1 );
		$info['parsonshosting-update-monitor'] = array(
			'label'  => __( 'ParsonsHosting Update Monitor', 'parsonshosting-update-monitor' ),
			'fields' => array(
				'version' => array(
					'label' => __( 'Version', 'parsonshosting-update-monitor' ),
					'value' => PHUM_VERSION,
				),
				'watched' => array(
					'label' => __( 'Watched plugins', 'parsonshosting-update-monitor' ),
					'value' => count( array_filter( (array) $set['monitored'] ) ),
				),
				'last'    => array(
					'label' => __( 'Last update problem', 'parsonshosting-update-monitor' ),
					'value' => $last ? wp_date( 'Y-m-d H:i', (int) $last[0]['t'] ) . ' (' . $last[0]['slug'] . ')' : __( 'None recorded', 'parsonshosting-update-monitor' ),
				),
				'consent' => array(
					'label' => __( 'Contact with ParsonsHosting servers allowed', 'parsonshosting-update-monitor' ),
					'value' => PHUM_Service::has_consent() ? __( 'Yes', 'parsonshosting-update-monitor' ) : __( 'No', 'parsonshosting-update-monitor' ),
				),
				'service' => array(
					'label' => __( 'Optional services connected', 'parsonshosting-update-monitor' ),
					'value' => PHUM_Service::is_connected() ? __( 'Yes', 'parsonshosting-update-monitor' ) : __( 'No', 'parsonshosting-update-monitor' ),
				),
			),
		);
		return $info;
	}
}
