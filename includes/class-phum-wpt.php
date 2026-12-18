<?php
/**
 * WP Toolkit Smart Update: status note only. Looks for WP Toolkit's local markers (its must-use plugin file and the
 * presence of its constant; the constant's value is never read). Nothing is switched and nothing is contacted.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_WPT {

	public static function local_markers() {
		return array(
			'mu_plugin' => file_exists( WPMU_PLUGIN_DIR . '/wp-toolkit.php' ),
			'constant'  => defined( 'WP_TOOLKIT_API_TOKEN' ),
		);
	}

	/** 'detected' (WP Toolkit markers found), 'owner' (owner ticked "I use Smart Update"), or 'none'. */
	public static function state() {
		$m = self::local_markers();
		if ( $m['mu_plugin'] || $m['constant'] ) {
			return 'detected';
		}
		return PHUM_Settings::get( 'smart_update' ) ? 'owner' : 'none';
	}
}
