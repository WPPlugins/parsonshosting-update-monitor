<?php
/**
 * Mail delivery check for the settings page (free, works on any host).
 *
 * Update Monitor sends its alerts with wp_mail(), so any SMTP or mail-service plugin the site uses carries them.
 * This only looks at which plugins are active (no remote calls) and, if none is found, the settings page
 * recommends WP Mail SMTP or FluentSMTP. Nothing is ever installed or activated by Update Monitor.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Mail_Check {
	const DISMISS_META = 'phum_mail_tip_dismissed';

	/** Known mail plugins: main file => name. Filterable with phum_mail_plugins. */
	public static function known() {
		$list = array(
			'wp-mail-smtp/wp_mail_smtp.php'        => 'WP Mail SMTP',
			'wp-mail-smtp-pro/wp_mail_smtp.php'    => 'WP Mail SMTP Pro',
			'fluent-smtp/fluent-smtp.php'          => 'FluentSMTP',
			'post-smtp/postman-smtp.php'           => 'Post SMTP',
			'easy-wp-smtp/easy-wp-smtp.php'        => 'Easy WP SMTP',
			'smtp-mailer/main.php'                 => 'SMTP Mailer',
			'gosmtp/gosmtp.php'                    => 'GoSMTP',
			'suremails/suremails.php'              => 'SureMail',
			'wp-ses/wp-ses.php'                    => 'WP Offload SES Lite',
			'wp-offload-ses/wp-offload-ses.php'    => 'WP Offload SES',
			'mailgun/mailgun.php'                  => 'Mailgun',
			'sendgrid-email-delivery-simplified/wpsendgrid.php' => 'SendGrid',
			'mailin/sendinblue.php'                => 'Brevo',
			'smtp2go/smtp2go-wordpress-plugin.php' => 'SMTP2GO',
			'wp-smtp/wp-smtp.php'                  => 'WP SMTP',
		);
		$list = apply_filters( 'phum_mail_plugins', $list );
		return is_array( $list ) ? $list : array();
	}

	/** Names of active mail plugins (site or network). */
	public static function active_mail_plugins() {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$found = array();
		foreach ( self::known() as $file => $name ) {
			if ( is_plugin_active( $file ) || ( is_multisite() && is_plugin_active_for_network( $file ) ) ) {
				$found[ $name ] = $name;
			}
		}
		return array_values( $found );
	}

	public static function tip_dismissed( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		return $user_id > 0 && (bool) get_user_meta( $user_id, self::DISMISS_META, true );
	}

	/** Pure dismiss logic (tested directly). */
	public static function apply_dismiss() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return (bool) update_user_meta( get_current_user_id(), self::DISMISS_META, time() ) || self::tip_dismissed();
	}

	/** Link to look a recommended plugin up: the site's own installer if allowed, else its WordPress.org page. */
	public static function find_link( $slug, $term ) {
		if ( current_user_can( 'install_plugins' ) ) {
			return self_admin_url( 'plugin-install.php?tab=search&type=term&s=' . rawurlencode( $term ) );
		}
		return 'https://wordpress.org/plugins/' . rawurlencode( $slug ) . '/';
	}
}
