<?php
/**
 * Removes everything ParsonsHosting Update Monitor stored on this site. Contacts no server.
 */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}
foreach ( array( 'phum_settings', 'phum_state', 'phum_active', 'phum_problems', 'phum_queue', 'phum_outbox', 'phum_sent', 'phum_service', 'phum_attempts', 'phum_versions', 'phum_fatals', 'phum_probes', 'phum_heartbeat', 'phum_deactivation_log', 'phum_test_email_last' ) as $phum_option ) {
	delete_option( $phum_option );
	delete_site_option( $phum_option );
}
foreach ( array( 'phum_tick', 'phum_probe', 'phum_post_check', 'phum_flush', 'phum_service_status' ) as $phum_hook ) {
	wp_unschedule_hook( $phum_hook );
}
delete_metadata( 'user', 0, 'phum_mail_tip_dismissed', '', true );
