<?php
/**
 * Plugin Name:       ParsonsHosting Update Monitor
 * Plugin URI:        https://parsonshosting.com/plugin-notifications/
 * Description:       Watches the plugins you choose for failed updates, keeps a local log of update problems, adds a Site Health check and emails you with your site's own mail. Optional paid ParsonsHosting services add an outside site-down check and text message alerts.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            ParsonsHosting - Andy
 * Author URI:        https://parsonshosting.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       parsonshosting-update-monitor
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PHUM_VERSION', '1.0.0' );
define( 'PHUM_FILE', __FILE__ );
define( 'PHUM_DIR', __DIR__ );

foreach ( array( 'store', 'settings', 'log', 'messages', 'email-html', 'mailer', 'mail-check', 'service', 'reporter', 'health', 'fatal-watch', 'deactivations', 'detector', 'wpt', 'site-health', 'admin' ) as $phum_part ) {
	require_once PHUM_DIR . '/includes/class-phum-' . $phum_part . '.php';
}
unset( $phum_part );

PHUM_Fatal_Watch::register(); // early, so a fatal error while plugins load is still seen

register_activation_hook( __FILE__, array( 'PHUM_Settings', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'PHUM_Settings', 'deactivate' ) );

/**
 * True when the ParsonsHosting hosted edition (ParsonsHosting Plugin Monitor) is active on this site. That edition does
 * the same job, so this plugin then stays idle and only shows a note on its own page.
 */
function phum_hosted_edition_active() {
	return defined( 'PHPM_VERSION' );
}

add_action(
	'plugins_loaded',
	function () {
		PHUM_Admin::init();
		if ( phum_hosted_edition_active() ) {
			return;
		}
		PHUM_Settings::init();
		PHUM_Detector::init();
		PHUM_Health::init();
		PHUM_Reporter::init();
		PHUM_Deactivations::init();
		PHUM_Service::init();
		PHUM_Site_Health::init();
	},
	20
);
