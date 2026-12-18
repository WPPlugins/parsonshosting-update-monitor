<?php
/**
 * The Update Monitor page (its own menu item). Tabs: Watch list, Update problems, Optional services, Support.
 * Everything shown here is bundled with the plugin; the page itself makes no remote requests. Nothing is shown on any
 * other admin screen.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Admin {
	const PAGE      = 'parsonshosting-update-monitor';
	const TEST_LAST = 'phum_test_email_last';

	// Public ParsonsHosting pages (links only; nothing is fetched).
	const URL_HOME    = 'https://parsonshosting.com/';
	const URL_KB      = 'https://parsonshosting.com/knowledgebase';
	const URL_KB_FIND = 'https://parsonshosting.com/knowledgebase/search';
	const URL_TICKET  = 'https://parsonshosting.com/submitticket.php';
	const URL_CLIENT  = 'https://parsonshosting.com/clientarea.php';
	const URL_PRIVACY = 'https://parsonshosting.com/privacy-policy/';
	const URL_TERMS   = 'https://parsonshosting.com/terms-of-service.html';
	const URL_SMS     = 'https://parsonshosting.com/sms-terms/';

	const PRICE = '$5.99';

	/** The consent wording published on https://parsonshosting.com/sms-opt-in/. Keep both in step. */
	const SMS_CONSENT = 'Optional. By checking this box, you agree to receive recurring account-notification text messages from ParsonsHosting about failed WordPress plugin updates on sites you monitor. Message frequency varies. Message and data rates may apply. Reply HELP for help or STOP to opt out.';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PHUM_FILE ), array( __CLASS__, 'action_links' ) );
		foreach ( array( 'save', 'test_email', 'dismiss_mail_tip', 'consent', 'connect', 'disconnect', 'status', 'clear_log', 'sms_add', 'sms_remove', 'test_alert' ) as $a ) {
			add_action( 'admin_post_phum_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
	}

	public static function menu() {
		$hook = add_menu_page( __( 'Update Monitor', 'parsonshosting-update-monitor' ), __( 'Update Monitor', 'parsonshosting-update-monitor' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ), self::menu_icon(), 81 );
		if ( $hook ) {
			add_action( 'load-' . $hook, array( __CLASS__, 'help_tabs' ) );
		}
	}

	/** ParsonsHosting mark as a single-colour SVG data URI (WordPress recolours it). Same drawing as assets/img/menu-icon.svg. */
	public static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" width="20" height="20" fill="#a7aaad">'
			. '<path fill-rule="evenodd" d="M5.5 1h9A4.5 4.5 0 0 1 19 5.5v9a4.5 4.5 0 0 1-4.5 4.5h-9A4.5 4.5 0 0 1 1 14.5v-9A4.5 4.5 0 0 1 5.5 1Zm0 1.6A2.9 2.9 0 0 0 2.6 5.5v9a2.9 2.9 0 0 0 2.9 2.9h9a2.9 2.9 0 0 0 2.9-2.9v-9a2.9 2.9 0 0 0-2.9-2.9Z"/>'
			. '<path fill-rule="evenodd" transform="translate(1.55 .15) scale(.255)" d="M19 50V14h14.5C42 14 47 18.6 47 25.6S42 37.2 33.5 37.2H27.6V50Z M27.6 21.2v8.8h5.3c3.2 0 5.3-1.6 5.3-4.4s-2.1-4.4-5.3-4.4Z"/>'
			. '<path d="M4.9 14.2c1.9 2.5 8.3 2.5 10.3-.1l-.9-.7c-1.8 2-6.6 2-8.6.1Z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	public static function help_tabs() {
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}
		$screen->add_help_tab(
			array(
				'id'      => 'phum-help-overview',
				'title'   => __( 'Overview', 'parsonshosting-update-monitor' ),
				'content' => '<p>' . esc_html__( 'Update Monitor tells you when an update to a plugin you watch goes wrong: it could not install, was rolled back, left the plugin off, caused a fatal error, stopped the site loading, or stalled. Successful updates stay quiet. All of this is free and runs on your site.', 'parsonshosting-update-monitor' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'phum-help-email',
				'title'   => __( 'Email', 'parsonshosting-update-monitor' ),
				'content' => '<p>' . esc_html__( 'Emails are sent with your site\'s own WordPress mail, so a mail plugin such as WP Mail SMTP or FluentSMTP carries them if you use one. Use Send test email to check that they arrive.', 'parsonshosting-update-monitor' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'phum-help-services',
				'title'   => __( 'Optional services', 'parsonshosting-update-monitor' ),
				'content' => '<p>' . esc_html__( 'The outside site-down check is an optional paid service that runs on ParsonsHosting servers. It is off unless you allow contact with ParsonsHosting and connect a site key. See the Optional services tab for the price, trial terms and what is sent.', 'parsonshosting-update-monitor' ) . '</p>',
			)
		);
		$screen->set_help_sidebar(
			'<p><strong>' . esc_html__( 'For more information:', 'parsonshosting-update-monitor' ) . '</strong></p>'
			. '<p><a href="' . esc_url( self::URL_KB ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Help articles', 'parsonshosting-update-monitor' ) . '</a></p>'
			. '<p><a href="' . esc_url( self::URL_TICKET ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open a support ticket', 'parsonshosting-update-monitor' ) . '</a></p>'
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::page_url() ) . '">' . esc_html__( 'Settings', 'parsonshosting-update-monitor' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::PAGE ) ) {
			return;
		}
		wp_enqueue_style( 'phum-admin', plugins_url( 'assets/admin.css', PHUM_FILE ), array(), PHUM_VERSION );
		wp_enqueue_script( 'phum-admin', plugins_url( 'assets/admin.js', PHUM_FILE ), array(), PHUM_VERSION, true );
		wp_localize_script( 'phum-admin', 'phumAdmin', array( 'copied' => __( 'Copied', 'parsonshosting-update-monitor' ) ) );
	}

	public static function and_list( array $names ) {
		$names = array_values( array_filter( array_map( 'strval', $names ) ) );
		$n     = count( $names );
		if ( $n < 2 ) {
			return $n ? $names[0] : '';
		}
		return implode( ', ', array_slice( $names, 0, -1 ) ) . ' ' . __( 'and', 'parsonshosting-update-monitor' ) . ' ' . $names[ $n - 1 ];
	}

	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $tab, array( 'problems', 'services', 'support' ), true ) ? $tab : 'monitor';
	}

	public static function page_url( $tab = 'monitor', array $args = array() ) {
		$url = admin_url( 'admin.php?page=' . self::PAGE );
		if ( 'monitor' !== $tab ) {
			$args = array_merge( array( 'tab' => $tab ), $args );
		}
		return $args ? add_query_arg( $args, $url ) : $url;
	}

	private static function new_tab() {
		return '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'parsonshosting-update-monitor' ) . '</span>';
	}

	private static function ext_link( $url, $text, $class = '' ) {
		return '<a' . ( $class ? ' class="' . esc_attr( $class ) . '"' : '' ) . ' href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . self::new_tab() . '</a>';
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab = self::current_tab();
		echo '<div class="wrap phum-wrap">';
		self::render_header();
		if ( phum_hosted_edition_active() ) {
			echo '<div class="notice notice-info inline"><p>' . esc_html__( 'ParsonsHosting Plugin Monitor (the edition included with ParsonsHosting hosting) is active on this site and already does this job, so Update Monitor is idle. You can deactivate one of them.', 'parsonshosting-update-monitor' ) . '</p></div>';
			self::render_footer();
			echo '</div>';
			return;
		}
		self::render_tabs( $tab );
		self::render_notice();
		switch ( $tab ) {
			case 'problems':
				self::render_problems();
				break;
			case 'services':
				self::render_services();
				break;
			case 'support':
				self::render_support();
				break;
			default:
				self::render_monitor();
		}
		self::render_footer();
		echo '</div>';
	}

	private static function render_header() {
		echo '<div class="phum-head">';
		echo '<img class="phum-logo" src="' . esc_url( plugins_url( 'assets/img/ph-mark.svg', PHUM_FILE ) ) . '" width="48" height="48" alt="">';
		echo '<div class="phum-head-text"><h1 class="phum-title">ParsonsHosting <span class="phum-hl">' . esc_html__( 'Update Monitor', 'parsonshosting-update-monitor' ) . '</span></h1>';
		echo '<p class="phum-tagline">' . esc_html__( 'Tells you when a plugin update goes wrong. Quiet when it does not.', 'parsonshosting-update-monitor' ) . '</p></div>';
		echo '<div class="phum-head-meta"><span class="phum-chip">' . esc_html( 'v' . PHUM_VERSION ) . '</span>';
		echo '<span class="phum-by">' . esc_html__( 'by ParsonsHosting', 'parsonshosting-update-monitor' ) . ' &middot; <a href="' . esc_url( self::page_url( 'support' ) ) . '">' . esc_html__( 'Support', 'parsonshosting-update-monitor' ) . '</a></span></div>';
		echo '</div><hr class="wp-header-end">';
	}

	private static function render_tabs( $tab ) {
		$tabs = array(
			'monitor'  => __( 'Watch list', 'parsonshosting-update-monitor' ),
			'problems' => __( 'Update problems', 'parsonshosting-update-monitor' ),
			'services' => __( 'Optional services', 'parsonshosting-update-monitor' ),
			'support'  => __( 'Support', 'parsonshosting-update-monitor' ),
		);
		echo '<nav class="nav-tab-wrapper phum-tabs" aria-label="' . esc_attr__( 'Update Monitor sections', 'parsonshosting-update-monitor' ) . '">';
		foreach ( $tabs as $key => $label ) {
			$on = $key === $tab;
			echo '<a class="nav-tab' . ( $on ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::page_url( $key ) ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	private static function render_footer() {
		echo '<p class="phum-footer"><img src="' . esc_url( plugins_url( 'assets/img/ph-mark.svg', PHUM_FILE ) ) . '" width="16" height="16" alt=""> ';
		/* translators: %s: version */
		echo esc_html( sprintf( __( 'ParsonsHosting Update Monitor %s', 'parsonshosting-update-monitor' ), PHUM_VERSION ) ) . ' &middot; ' . esc_html( PHUM_Email_Html::ADDRESS );
		foreach ( array( array( self::URL_KB, __( 'Help articles', 'parsonshosting-update-monitor' ) ), array( self::URL_PRIVACY, __( 'Privacy', 'parsonshosting-update-monitor' ) ), array( self::URL_TERMS, __( 'Terms', 'parsonshosting-update-monitor' ) ) ) as $l ) {
			echo ' &middot; ' . self::ext_link( $l[0], $l[1] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</p>';
	}

	/** Messages after a form post: key => array( class, text ). */
	public static function notices() {
		return array(
			'saved'         => array( 'success', __( 'Saved.', 'parsonshosting-update-monitor' ) ),
			'saved_au'      => array( 'success', __( 'Saved. WordPress auto-updates were also turned on for the plugins you just added, as you asked.', 'parsonshosting-update-monitor' ) ),
			'te_sent'       => array( 'success', __( 'Your test email was sent to your saved addresses. It should arrive within a few minutes. If you do not see it, check your spam folder.', 'parsonshosting-update-monitor' ) ),
			'te_limit'      => array( 'warning', __( 'A test email was already sent in the last 24 hours. Please try again tomorrow.', 'parsonshosting-update-monitor' ) ),
			'te_noaddr'     => array( 'error', __( 'There is no email address saved yet. Add one, save, then send the test email.', 'parsonshosting-update-monitor' ) ),
			'te_fail'       => array( 'error', __( 'WordPress could not send the test email. Check your site\'s mail setup (see Mail delivery) and try again.', 'parsonshosting-update-monitor' ) ),
			'tip_dismissed' => array( 'success', __( 'Tip dismissed.', 'parsonshosting-update-monitor' ) ),
			'consent_on'    => array( 'success', __( 'Contact with ParsonsHosting servers is allowed. Nothing has been sent yet. Paste a site key and click Connect to start an optional service.', 'parsonshosting-update-monitor' ) ),
			'consent_off'   => array( 'success', __( 'Contact with ParsonsHosting servers is turned off. Any saved site key was removed from this site. Free features are unchanged.', 'parsonshosting-update-monitor' ) ),
			'connected'     => array( 'success', __( 'Connected to the ParsonsHosting Alert Service.', 'parsonshosting-update-monitor' ) ),
			'connect_fail'  => array( 'error', __( 'Could not connect. Check the site key and try again. Nothing else was changed.', 'parsonshosting-update-monitor' ) ),
			'no_consent'    => array( 'error', __( 'First allow contact with ParsonsHosting servers, then connect.', 'parsonshosting-update-monitor' ) ),
			'disconnected'  => array( 'success', __( 'Disconnected. The site key was removed from this site. Free features are unchanged.', 'parsonshosting-update-monitor' ) ),
			'status_ok'     => array( 'success', __( 'Service status checked.', 'parsonshosting-update-monitor' ) ),
			'status_fail'   => array( 'error', __( 'The service status could not be checked right now. Please try again later.', 'parsonshosting-update-monitor' ) ),
			'sms_added'     => array( 'success', __( 'A confirmation text was sent. Reply YES to it to finish. You are not enrolled until you reply YES.', 'parsonshosting-update-monitor' ) ),
			'sms_no_consent' => array( 'error', __( 'Please tick the consent box to receive text alerts. Nothing was sent.', 'parsonshosting-update-monitor' ) ),
			'sms_no_number' => array( 'error', __( 'Please enter a US or Canadian mobile number. Nothing was sent.', 'parsonshosting-update-monitor' ) ),
			'sms_fail'      => array( 'error', __( 'The confirmation text could not be requested. The reason is shown under Text message alerts.', 'parsonshosting-update-monitor' ) ),
			'sms_removed'   => array( 'success', __( 'The number was removed.', 'parsonshosting-update-monitor' ) ),
			'ta_email'      => array( 'success', __( 'A test email is queued for your alert addresses. Delivery depends on your mail provider, so check your spam folder if it does not show up.', 'parsonshosting-update-monitor' ) ),
			'ta_sms'        => array( 'success', __( 'A test text is queued for your confirmed number. Message and data rates may apply.', 'parsonshosting-update-monitor' ) ),
			'ta_limit'      => array( 'warning', __( 'All free test messages of this kind have been used for this site. Real alerts are not affected.', 'parsonshosting-update-monitor' ) ),
			'ta_wait'       => array( 'warning', __( 'Please wait about a minute between test messages, then try again. That one was not counted.', 'parsonshosting-update-monitor' ) ),
			'ta_nonumber'   => array( 'error', __( 'Confirm a phone number first: add one below and reply YES to the confirmation text. Nothing was sent.', 'parsonshosting-update-monitor' ) ),
			'ta_fail'       => array( 'error', __( 'The test message could not be requested. The reason is shown under the button. Click Check status to see how many tests are left.', 'parsonshosting-update-monitor' ) ),
			'log_cleared'   => array( 'success', __( 'The Update problems log was cleared.', 'parsonshosting-update-monitor' ) ),
		);
	}

	private static function render_notice() {
		$msg = isset( $_GET['phum_msg'] ) ? sanitize_key( wp_unslash( $_GET['phum_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$all = self::notices();
		if ( isset( $all[ $msg ] ) ) {
			echo '<div class="notice notice-' . esc_attr( $all[ $msg ][0] ) . ' is-dismissible"><p>' . esc_html( $all[ $msg ][1] ) . '</p></div>';
		}
	}

	private static function badge( $on ) {
		return $on
			? '<span class="phum-badge phum-on">' . esc_html__( 'watching', 'parsonshosting-update-monitor' ) . '</span>'
			: '<span class="phum-badge phum-off">' . esc_html__( 'not watched', 'parsonshosting-update-monitor' ) . '</span>';
	}

	private static function render_monitor() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$set = PHUM_Settings::all();
		echo '<p class="phum-lead">' . esc_html__( 'Choose the plugins to watch. If one of their updates goes wrong, Update Monitor records it in the Update problems log, shows it in Site Health and emails you. When updates work, you will not hear from it. All of this is free and runs on your site.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<div class="phum-grid"><div class="phum-main">';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" id="phum-save">';
		wp_nonce_field( 'phum_save' );
		echo '<input type="hidden" name="action" value="phum_save">';
		echo '<div class="phum-card"><h2>' . esc_html__( 'Which plugins should be watched?', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<p class="phum-muted">' . esc_html__( 'Only active plugins can be watched. Deactivating a plugin also removes it from the watch list.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<table class="phum-table"><thead><tr><th class="phum-col-check"></th><th>' . esc_html__( 'Plugin', 'parsonshosting-update-monitor' ) . '</th><th>' . esc_html__( 'Version', 'parsonshosting-update-monitor' ) . '</th><th>' . esc_html__( 'Status', 'parsonshosting-update-monitor' ) . '</th></tr></thead><tbody>';
		foreach ( get_plugins() as $file => $p ) {
			$slug   = PHUM_Store::slug( $file );
			$active = is_plugin_active( $file ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file ) );
			$on     = $active && PHUM_Settings::is_monitored( $slug );
			echo '<tr><td class="phum-col-check"><input type="checkbox" name="phum_monitor[]" value="' . esc_attr( $slug ) . '" ' . checked( $on, true, false ) . ' ' . disabled( ! $active, true, false ) . ' aria-label="' . esc_attr( $p['Name'] ) . '"></td>';
			echo '<td><strong>' . esc_html( $p['Name'] ) . '</strong>' . ( $active ? '' : ' ' . esc_html__( '(inactive)', 'parsonshosting-update-monitor' ) ) . '</td>';
			echo '<td>' . esc_html( $p['Version'] ) . '</td><td>' . self::badge( $on ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
		echo '<p><label><input type="checkbox" name="phum_auto_update" value="1" ' . checked( ! empty( $set['auto_update'] ), true, false ) . '> ' . esc_html__( 'Also turn on WordPress auto-updates for plugins I add to the watch list', 'parsonshosting-update-monitor' ) . '</label><br><span class="phum-muted">' . esc_html__( 'Off unless you tick it. It only adds plugins you newly watch to WordPress\'s own auto-update list, and never turns auto-updates off.', 'parsonshosting-update-monitor' ) . '</span></p>';
		echo '</div>';

		echo '<div class="phum-card"><h2>' . esc_html__( 'Who should be emailed if an update goes wrong?', 'parsonshosting-update-monitor' ) . '</h2>';
		/* translators: %d: maximum number of addresses */
		echo '<p class="phum-muted">' . esc_html( sprintf( __( 'One address per line, up to %d. If this is empty, the site admin email is used.', 'parsonshosting-update-monitor' ), PHUM_Settings::MAX_EMAILS ) ) . '</p>';
		echo '<label class="screen-reader-text" for="phum-emails">' . esc_html__( 'Email addresses', 'parsonshosting-update-monitor' ) . '</label>';
		echo '<textarea id="phum-emails" name="phum_emails" rows="4" class="large-text">' . esc_textarea( implode( "\n", (array) $set['emails'] ) ) . '</textarea>';
		echo '<p><label><input type="checkbox" name="phum_smart_update" value="1" ' . checked( ! empty( $set['smart_update'] ), true, false ) . '> ' . esc_html__( 'I use WP Toolkit Smart Update on this site', 'parsonshosting-update-monitor' ) . '</label></p>';
		echo '</div>';
		submit_button( __( 'Save', 'parsonshosting-update-monitor' ), 'primary phum-btn' );
		echo '</form>';
		self::render_changes();
		echo '</div><div class="phum-side">';
		self::render_mail_card();
		self::render_wpt_card();
		self::render_plan_card();
		echo '</div></div>';
	}

	private static function render_mail_card() {
		$found = PHUM_Mail_Check::active_mail_plugins();
		echo '<div class="phum-card" id="phum-mail"><h2>' . esc_html__( 'Mail delivery', 'parsonshosting-update-monitor' ) . '</h2>';
		if ( $found ) {
			echo '<div class="phum-callout phum-callout-ok"><p><strong>' . esc_html__( 'Mail delivery looks good.', 'parsonshosting-update-monitor' ) . '</strong> ';
			/* translators: %s: mail plugin name(s) */
			echo esc_html( sprintf( __( '%s is active, so emails go out through the mail service you already set up.', 'parsonshosting-update-monitor' ), self::and_list( $found ) ) ) . '</p></div>';
		} elseif ( ! PHUM_Mail_Check::tip_dismissed() ) {
			echo '<div class="phum-callout phum-callout-tip" id="phum-mail-tip"><p><strong>' . esc_html__( 'No mail plugin found.', 'parsonshosting-update-monitor' ) . '</strong> ';
			echo esc_html__( 'Emails are sent with your server\'s built-in mail, which some inboxes put in spam. For more dependable delivery, consider a free mail plugin set up with your email provider:', 'parsonshosting-update-monitor' ) . ' ';
			echo '<a href="' . esc_url( PHUM_Mail_Check::find_link( 'wp-mail-smtp', 'WP Mail SMTP' ) ) . '">WP Mail SMTP</a> ' . esc_html__( 'or', 'parsonshosting-update-monitor' ) . ' ';
			echo '<a href="' . esc_url( PHUM_Mail_Check::find_link( 'fluent-smtp', 'FluentSMTP' ) ) . '">FluentSMTP</a>.</p>';
			echo '<p class="phum-muted">' . esc_html__( 'Update Monitor never installs anything for you.', 'parsonshosting-update-monitor' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="phum-dismiss">';
			wp_nonce_field( 'phum_dismiss_mail_tip' );
			echo '<input type="hidden" name="action" value="phum_dismiss_mail_tip"><button type="submit" class="button-link">' . esc_html__( 'Dismiss', 'parsonshosting-update-monitor' ) . '</button></form></div>';
		} else {
			echo '<p class="phum-muted">' . esc_html__( 'No mail plugin found. Emails use your server\'s built-in mail.', 'parsonshosting-update-monitor' ) . '</p>';
		}
		echo '<div class="phum-test-email"><h3>' . esc_html__( 'Check that emails reach you', 'parsonshosting-update-monitor' ) . '</h3>';
		echo '<p>' . esc_html__( 'Send one test email to the saved addresses. It is clearly marked as a test. You can send one test email a day.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'phum_test_email' );
		echo '<input type="hidden" name="action" value="phum_test_email">';
		submit_button( __( 'Send test email', 'parsonshosting-update-monitor' ), 'secondary', 'submit', false );
		echo '</form></div></div>';
	}

	private static function render_wpt_card() {
		$state = PHUM_WPT::state();
		echo '<div class="phum-card" id="phum-wpt"><h2>' . esc_html__( 'WP Toolkit Smart Update', 'parsonshosting-update-monitor' ) . '</h2>';
		if ( 'detected' === $state ) {
			echo '<p>' . esc_html__( 'WP Toolkit is connected to this site. If Smart Update is on in WP Toolkit, it tests updates on a copy of the site first. Update Monitor still checks each update once it reaches the live site.', 'parsonshosting-update-monitor' ) . '</p>';
		} elseif ( 'owner' === $state ) {
			echo '<p>' . esc_html__( 'You said you use Smart Update. Update Monitor also notices plugin versions that change without a normal WordPress update run, and checks those too.', 'parsonshosting-update-monitor' ) . '</p>';
		} else {
			echo '<p class="phum-muted">' . esc_html__( 'WP Toolkit was not found on this site. That is fine: Update Monitor works with WordPress\'s own updates on any host.', 'parsonshosting-update-monitor' ) . '</p>';
		}
		echo '<p class="phum-muted">' . esc_html__( 'This is a status note only. Smart Update is turned on or off in WP Toolkit, not here.', 'parsonshosting-update-monitor' ) . '</p></div>';
	}

	/** Short free vs optional summary on the main tab, linking to the full details. */
	private static function render_plan_card() {
		echo '<div class="phum-card" id="phum-plan"><h2>' . esc_html__( 'Free and optional', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<p><span class="phum-badge phum-free-badge">' . esc_html__( 'Free', 'parsonshosting-update-monitor' ) . '</span> ' . esc_html__( 'Everything on this tab, the Update problems log, Site Health and email. No account, no time limit.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<p><span class="phum-badge phum-paid-badge">' . esc_html__( 'Optional, paid', 'parsonshosting-update-monitor' ) . '</span> ' . esc_html__( 'An outside site-down check, run on ParsonsHosting servers. Off unless you turn it on.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<p><a href="' . esc_url( self::page_url( 'services' ) ) . '">' . esc_html__( 'Price, trial terms and what is sent', 'parsonshosting-update-monitor' ) . '</a></p></div>';
	}

	private static function render_changes() {
		echo '<div class="phum-card" id="phum-changes"><h2>' . esc_html__( 'Recent plugin changes', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<p class="phum-muted">' . esc_html__( 'Deactivating a plugin by hand removes it from the watch list and is not reported as a problem.', 'parsonshosting-update-monitor' ) . '</p>';
		$rows = PHUM_Deactivations::recent( PHUM_Deactivations::PAGE_LIMIT );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No plugin deactivations have been recorded yet.', 'parsonshosting-update-monitor' ) . '</p>';
		} else {
			echo '<ul class="phum-changes">';
			foreach ( $rows as $e ) {
				echo '<li>' . esc_html( PHUM_Deactivations::sentence( $e ) ) . '</li>';
			}
			echo '</ul>';
		}
		echo '</div>';
	}

	private static function email_status_text( $s ) {
		$map = array(
			'queued'     => __( 'email waiting to send', 'parsonshosting-update-monitor' ),
			'sent'       => __( 'email sent', 'parsonshosting-update-monitor' ),
			'retrying'   => __( 'email will be retried', 'parsonshosting-update-monitor' ),
			'failed'     => __( 'email could not be sent', 'parsonshosting-update-monitor' ),
			'repeat'     => __( 'already emailed this week', 'parsonshosting-update-monitor' ),
			'no_address' => __( 'no email address saved', 'parsonshosting-update-monitor' ),
		);
		return isset( $map[ $s ] ) ? $map[ $s ] : '';
	}

	private static function service_status_text( $s ) {
		$map = array(
			'queued'   => __( 'text alert report waiting to send', 'parsonshosting-update-monitor' ),
			'sent'     => __( 'reported to the text alerts service', 'parsonshosting-update-monitor' ),
			'retrying' => __( 'text alert report will be retried', 'parsonshosting-update-monitor' ),
			'failed'   => __( 'text alert report could not be sent', 'parsonshosting-update-monitor' ),
			'not_sent' => __( 'text alert not sent (service not active or permission off)', 'parsonshosting-update-monitor' ),
		);
		return isset( $map[ $s ] ) ? $map[ $s ] : '';
	}

	private static function render_problems() {
		$rows = PHUM_Log::recent();
		echo '<p class="phum-lead">' . esc_html__( 'Problems found after updates to watched plugins, newest first. This log is kept on your site (the newest 50) and is free.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<div class="phum-card">';
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No update problems have been recorded.', 'parsonshosting-update-monitor' ) . '</p></div>';
			return;
		}
		echo '<table class="phum-table phum-problems"><thead><tr><th>' . esc_html__( 'When', 'parsonshosting-update-monitor' ) . '</th><th>' . esc_html__( 'Plugin', 'parsonshosting-update-monitor' ) . '</th><th>' . esc_html__( 'What happened', 'parsonshosting-update-monitor' ) . '</th><th>' . esc_html__( 'Notice', 'parsonshosting-update-monitor' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			echo '<tr><td>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $r['t'] ) ) . '</td>';
			echo '<td><strong>' . esc_html( $r['name'] ) . '</strong><br><span class="phum-muted">' . esc_html( ( $r['from'] ? $r['from'] : '?' ) . ' → ' . ( $r['to'] ? $r['to'] : '?' ) ) . '</span></td>';
			echo '<td><ul class="phum-list">';
			foreach ( $r['codes'] as $c ) {
				echo '<li>' . esc_html( PHUM_Messages::label( $c ) ) . '</li>';
			}
			echo '</ul>';
			foreach ( (array) $r['detail'] as $d ) {
				echo '<div class="phum-code">' . esc_html( $d ) . '</div>';
			}
			echo '</td><td>' . esc_html( self::email_status_text( $r['email'] ) );
			$svc = self::service_status_text( isset( $r['service'] ) ? $r['service'] : '' );
			if ( '' !== $svc ) {
				echo '<br>' . esc_html( $svc );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'phum_clear_log' );
		echo '<input type="hidden" name="action" value="phum_clear_log">';
		submit_button( __( 'Clear log', 'parsonshosting-update-monitor' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}

	/** The free list, as shown on the Optional services tab (also used by tests to match the readme). */
	public static function free_features() {
		return array(
			__( 'Watching the plugins you choose for failed updates: not installed, rolled back by WordPress, left switched off, fatal error, site not loading, or stalled', 'parsonshosting-update-monitor' ),
			__( 'Email alerts sent with your site\'s own WordPress mail', 'parsonshosting-update-monitor' ),
			__( 'The Update problems log on your site', 'parsonshosting-update-monitor' ),
			__( 'A Site Health check for recent update problems', 'parsonshosting-update-monitor' ),
			__( 'Mail plugin check and Send test email', 'parsonshosting-update-monitor' ),
			__( 'Recent plugin deactivations, WP Toolkit Smart Update status, and the Support tab', 'parsonshosting-update-monitor' ),
		);
	}

	private static function render_services() {
		echo '<p class="phum-lead">' . esc_html__( 'Update Monitor\'s own features are free and keep working with or without a subscription. Two optional paid services run on ParsonsHosting servers for things a plugin cannot do from inside your site: checking it from outside, and sending a text to your phone.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<div class="phum-split">';
		echo '<div class="phum-card" id="phum-free"><h2><span class="phum-badge phum-free-badge">' . esc_html__( 'Free', 'parsonshosting-update-monitor' ) . '</span> ' . esc_html__( 'Included in the plugin', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<p class="phum-muted">' . esc_html__( 'No account, no subscription, no time limit. Runs on your site and contacts no outside server.', 'parsonshosting-update-monitor' ) . '</p><ul class="phum-list">';
		foreach ( self::free_features() as $f ) {
			echo '<li>' . esc_html( $f ) . '</li>';
		}
		echo '</ul></div>';

		echo '<div class="phum-card" id="phum-paid"><h2><span class="phum-badge phum-paid-badge">' . esc_html__( 'Optional, paid', 'parsonshosting-update-monitor' ) . '</span> ' . esc_html__( 'ParsonsHosting Alert Service', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<ul class="phum-list">';
		/* translators: %s: monthly price */
		echo '<li><strong>' . esc_html__( 'Outside site-down check', 'parsonshosting-update-monitor' ) . '</strong> &ndash; <span class="phum-price">' . esc_html( sprintf( __( '%s per month', 'parsonshosting-update-monitor' ), self::PRICE ) ) . '</span>. ' . esc_html__( 'ParsonsHosting servers check your site from outside and email you if it stops answering, including when PHP or the database is down and WordPress cannot send mail. Included at no extra cost with ParsonsHosting hosting.', 'parsonshosting-update-monitor' ) . '</li>';
		/* translators: %s: monthly price */
		echo '<li><strong>' . esc_html__( 'Text message alerts', 'parsonshosting-update-monitor' ) . '</strong> &ndash; <span class="phum-price">' . esc_html( sprintf( __( '%s per month', 'parsonshosting-update-monitor' ), self::PRICE ) ) . '</span>. ' . esc_html__( 'A text to your phone when an update to a plugin you watch has a problem. Failed plugin update alerts only, no marketing texts. The same price on any host, including ParsonsHosting hosting. You add your number on this screen and finish by replying YES to a confirmation text. US and Canadian mobile numbers only. Message frequency varies. Message and data rates may apply. Reply HELP for help or STOP to opt out.', 'parsonshosting-update-monitor' ) . '</li>';
		echo '</ul>';
		echo '<h3>' . esc_html__( 'Subscription and trial terms', 'parsonshosting-update-monitor' ) . '</h3><ul class="phum-list">';
		echo '<li>' . esc_html__( 'Each paid service starts with a 7-day free trial. A payment card is required to start the trial.', 'parsonshosting-update-monitor' ) . '</li>';
		/* translators: %s: monthly price */
		echo '<li>' . esc_html( sprintf( __( 'After the trial, each service auto-renews at %s per month until you cancel. Cancel any time in the ParsonsHosting client area; cancel before the trial ends and you are not charged.', 'parsonshosting-update-monitor' ), self::PRICE ) ) . '</li>';
		echo '<li>' . esc_html__( 'Paid subscriptions give ongoing access to the live service, month to month.', 'parsonshosting-update-monitor' ) . '</li>';
		echo '<li>' . esc_html__( 'When a trial or subscription ends, only that service stops. Every free feature keeps working.', 'parsonshosting-update-monitor' ) . '</li>';
		echo '<li>' . esc_html__( 'The addresses that get site-down emails are managed in the ParsonsHosting client area. Phone numbers for text alerts are added on this screen, and replying STOP to a text ends texts to that number.', 'parsonshosting-update-monitor' ) . '</li>';
		echo '<li>' . esc_html__( 'Subscribers, including trial users, get priority support. A ParsonsHosting account is needed to subscribe and to open tickets.', 'parsonshosting-update-monitor' ) . '</li>';
		echo '</ul>';
		echo '<p>' . self::ext_link( self::URL_TERMS, __( 'Terms of Service', 'parsonshosting-update-monitor' ) ) . ' &middot; ' . self::ext_link( self::URL_PRIVACY, __( 'Privacy Policy', 'parsonshosting-update-monitor' ) ) . ' &middot; ' . self::ext_link( self::URL_SMS, __( 'SMS Terms', 'parsonshosting-update-monitor' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div></div>';

		self::render_connect();
	}

	private static function render_connect() {
		$consent = PHUM_Service::has_consent();
		echo '<div class="phum-card" id="phum-connect"><h2>' . esc_html__( 'Use the optional service on this site', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<div class="phum-consent"><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'phum_consent' );
		echo '<input type="hidden" name="action" value="phum_consent">';
		echo '<p><label><input type="checkbox" name="phum_consent" value="1" ' . checked( $consent, true, false ) . '> ' . esc_html__( 'Allow Update Monitor to contact ParsonsHosting servers for the optional service', 'parsonshosting-update-monitor' ) . '</label></p>';
		echo '<p class="phum-muted">' . esc_html__( 'Off by default. Until you tick this and connect a site key, the plugin contacts no ParsonsHosting server.', 'parsonshosting-update-monitor' ) . ' ';
		echo esc_html__( 'When connected, it sends: your site address; WordPress, PHP and Update Monitor versions; and your site key. When an update to a watched plugin starts and the site-down check is on, it also sends that plugin\'s slug and old and new version, so the service can check your site from outside soon after. If the text alerts service is on, it also sends the name, old and new version and problem types (not the error details) of a failed plugin update, and the phone number you type in below when you ask for a confirmation text. If you click a test button, it sends only which kind of test you asked for. It never sends user accounts, passwords, email addresses, content, error details, or server file paths.', 'parsonshosting-update-monitor' ) . '</p>';
		submit_button( __( 'Save permission', 'parsonshosting-update-monitor' ), 'secondary', 'submit', false );
		echo '</form></div>';
		if ( ! $consent ) {
			echo '<p class="phum-muted">' . esc_html__( 'Allow contact above to connect a site key.', 'parsonshosting-update-monitor' ) . '</p></div>';
			return;
		}
		$d = PHUM_Service::data();
		if ( '' === $d['key'] ) {
			echo '<p>' . esc_html__( 'Start a trial or subscription in the ParsonsHosting client area, copy the site key it gives you for this site, and paste it here.', 'parsonshosting-update-monitor' ) . ' ' . self::ext_link( self::URL_CLIENT, __( 'Open the client area', 'parsonshosting-update-monitor' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'phum_connect' );
			echo '<input type="hidden" name="action" value="phum_connect">';
			echo '<p><label for="phum-key">' . esc_html__( 'Site key', 'parsonshosting-update-monitor' ) . '</label><br><input type="text" id="phum-key" name="phum_key" class="regular-text code" autocomplete="off" spellcheck="false"></p>';
			submit_button( __( 'Connect', 'parsonshosting-update-monitor' ), 'primary phum-btn', 'submit', false );
			echo '</form></div>';
			return;
		}
		$st     = PHUM_Service::clean_status( $d['status'] );
		$states = array(
			'trial'     => __( 'Free trial', 'parsonshosting-update-monitor' ),
			'active'    => __( 'Active subscription', 'parsonshosting-update-monitor' ),
			'included'  => __( 'Included with your ParsonsHosting hosting', 'parsonshosting-update-monitor' ),
			'past_due'  => __( 'Payment due', 'parsonshosting-update-monitor' ),
			'cancelled' => __( 'Cancelled', 'parsonshosting-update-monitor' ),
			'expired'   => __( 'Ended', 'parsonshosting-update-monitor' ),
			'unknown'   => __( 'Not known yet', 'parsonshosting-update-monitor' ),
		);
		echo '<p><strong>' . esc_html__( 'Connected.', 'parsonshosting-update-monitor' ) . '</strong> ' . esc_html__( 'Status:', 'parsonshosting-update-monitor' ) . ' ' . esc_html( $states[ $st['state'] ] );
		if ( 'trial' === $st['state'] && $st['trial_ends'] ) {
			/* translators: %s: date */
			echo ' ' . esc_html( sprintf( __( '(ends %s)', 'parsonshosting-update-monitor' ), wp_date( get_option( 'date_format' ), $st['trial_ends'] ) ) );
		}
		echo '</p><ul class="phum-list">';
		echo '<li>' . esc_html__( 'Outside site-down check:', 'parsonshosting-update-monitor' ) . ' ' . esc_html( $st['services']['site_down'] ? __( 'on', 'parsonshosting-update-monitor' ) : __( 'off', 'parsonshosting-update-monitor' ) ) . '</li>';
		echo '<li>' . esc_html__( 'Text message alerts:', 'parsonshosting-update-monitor' ) . ' ' . esc_html( $st['services']['sms'] ? __( 'on', 'parsonshosting-update-monitor' ) : __( 'off', 'parsonshosting-update-monitor' ) );
		if ( $st['services']['sms'] && 'trial' === $st['features']['sms']['state'] && $st['features']['sms']['trial_ends'] ) {
			/* translators: %s: date */
			echo ' ' . esc_html( sprintf( __( '(free trial ends %s)', 'parsonshosting-update-monitor' ), wp_date( get_option( 'date_format' ), $st['features']['sms']['trial_ends'] ) ) );
		}
		echo '</li></ul>';
		if ( '' !== $d['error'] ) {
			echo '<p class="phum-muted">' . esc_html__( 'Last status check failed:', 'parsonshosting-update-monitor' ) . ' ' . esc_html( $d['error'] ) . '</p>';
		}
		if ( $st['services']['site_down'] ) {
			self::render_test_form( 'email', $d, $st );
		}
		self::render_sms( $d, $st );
		echo '<p class="phum-muted">' . esc_html__( 'Manage the service, alert addresses and billing in the client area.', 'parsonshosting-update-monitor' ) . ' ' . self::ext_link( self::URL_CLIENT, __( 'Client area', 'parsonshosting-update-monitor' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		foreach ( array(
			'status'     => __( 'Check status', 'parsonshosting-update-monitor' ),
			'disconnect' => __( 'Disconnect', 'parsonshosting-update-monitor' ),
		) as $act => $label ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">';
			wp_nonce_field( 'phum_' . $act );
			echo '<input type="hidden" name="action" value="phum_' . esc_attr( $act ) . '">';
			submit_button( $label, 'secondary', 'submit', false );
			echo '</form>';
		}
		echo '</div>';
	}

	/** Phone numbers for text alerts. Only shown while connected. The number is typed here, sent once, and never stored on this site. */
	private static function render_sms( array $d, array $st ) {
		echo '<div class="phum-sms" id="phum-sms"><h3>' . esc_html__( 'Text message alerts', 'parsonshosting-update-monitor' ) . '</h3>';
		if ( ! $st['services']['sms'] ) {
			echo '<p class="phum-muted">' . esc_html__( 'Text alerts are not on for this site key. Start the text alerts service in the ParsonsHosting client area, then click Check status.', 'parsonshosting-update-monitor' ) . '</p></div>';
			return;
		}
		if ( '' !== $d['sms_error'] ) {
			echo '<p class="phum-muted">' . esc_html__( 'Last text alerts request:', 'parsonshosting-update-monitor' ) . ' ' . esc_html( $d['sms_error'] ) . '</p>';
		}
		$labels = array(
			'pending'   => __( 'waiting for your YES reply to the confirmation text', 'parsonshosting-update-monitor' ),
			'confirmed' => __( 'confirmed, alerts on', 'parsonshosting-update-monitor' ),
			'stopped'   => __( 'opted out (reply START from that phone to join again)', 'parsonshosting-update-monitor' ),
		);
		if ( $st['sms_numbers'] ) {
			echo '<ul class="phum-list">';
			foreach ( $st['sms_numbers'] as $n ) {
				/* translators: 1: last two digits of a phone number, 2: status */
				echo '<li>' . esc_html( sprintf( __( 'Number ending in %1$s: %2$s', 'parsonshosting-update-monitor' ), $n['ending'], $labels[ $n['status'] ] ) ) . ' ';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
				wp_nonce_field( 'phum_sms_remove' );
				echo '<input type="hidden" name="action" value="phum_sms_remove"><input type="hidden" name="phum_ending" value="' . esc_attr( $n['ending'] ) . '">';
				submit_button( __( 'Remove', 'parsonshosting-update-monitor' ), 'link-delete', 'submit', false );
				echo '</form></li>';
			}
			echo '</ul>';
		}
		self::render_test_form( 'sms', $d, $st );
		if ( count( $st['sms_numbers'] ) >= 2 ) {
			echo '<p class="phum-muted">' . esc_html__( 'Two numbers are saved. Remove one to add another.', 'parsonshosting-update-monitor' ) . '</p></div>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'phum_sms_add' );
		echo '<input type="hidden" name="action" value="phum_sms_add">';
		echo '<p><label for="phum-phone">' . esc_html__( 'Mobile number (US or Canada)', 'parsonshosting-update-monitor' ) . '</label><br><input type="tel" id="phum-phone" name="phum_phone" class="regular-text" autocomplete="tel" placeholder="541-555-0100"></p>';
		echo '<p><label><input type="checkbox" name="phum_sms_consent" value="1" > ' . esc_html( self::SMS_CONSENT ) . '</label></p>';
		echo '<p class="phum-muted">' . self::ext_link( self::URL_PRIVACY, __( 'Privacy Policy', 'parsonshosting-update-monitor' ) ) . ' | ' . self::ext_link( self::URL_SMS, __( 'SMS Terms', 'parsonshosting-update-monitor' ) ) . ' | ' . self::ext_link( self::URL_TERMS, __( 'Terms of Service', 'parsonshosting-update-monitor' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p class="phum-muted">' . esc_html__( 'We text one confirmation message to this number. Reply YES to finish. You are not enrolled until you reply YES. Consent is not a condition of buying any product or service, and Update Monitor works without text alerts. Your number is sent to ParsonsHosting once, to start the confirmation, and is not saved on this site.', 'parsonshosting-update-monitor' ) . '</p>';
		submit_button( __( 'Send confirmation text', 'parsonshosting-update-monitor' ), 'primary phum-btn', 'submit', false );
		echo '</form></div>';
	}

	/**
	 * Free test message button with what is left (for example "3 of 3 left"). The service keeps the count. Shown only when
	 * the matching optional service is on and the service reports a test allowance. The text test also needs a number
	 * that is already confirmed.
	 */
	private static function render_test_form( $channel, array $d, array $st ) {
		if ( $st['test_limit'] < 1 ) {
			return;
		}
		$left      = (int) $st[ 'test_' . $channel . '_remaining' ];
		$has_phone = true;
		if ( 'sms' === $channel ) {
			$has_phone = (bool) array_filter(
				$st['sms_numbers'],
				function ( $n ) {
					return 'confirmed' === $n['status'];
				}
			);
		}
		$label    = 'email' === $channel ? __( 'Send test site-down email', 'parsonshosting-update-monitor' ) : __( 'Send test text', 'parsonshosting-update-monitor' );
		$disabled = ( $left < 1 || ! $has_phone ) ? array( 'disabled' => 'disabled' ) : array();
		echo '<form method="post" class="phum-test" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'phum_test_alert' );
		echo '<input type="hidden" name="action" value="phum_test_alert"><input type="hidden" name="phum_channel" value="' . esc_attr( $channel ) . '">';
		submit_button( $label, 'secondary', 'submit', false, $disabled );
		/* translators: 1: free tests left, 2: free tests in total */
		echo ' <span class="phum-muted">' . esc_html( sprintf( __( '%1$d of %2$d left', 'parsonshosting-update-monitor' ), $left, $st['test_limit'] ) ) . '</span>';
		if ( ! $has_phone ) {
			echo ' <span class="phum-muted">' . esc_html__( 'Confirm a phone number first.', 'parsonshosting-update-monitor' ) . '</span>';
		} elseif ( $left < 1 ) {
			echo ' <span class="phum-muted">' . esc_html__( 'All free tests are used. Real alerts still work.', 'parsonshosting-update-monitor' ) . '</span>';
		}
		if ( '' !== $d['test_error'] ) {
			echo '<br><span class="phum-muted">' . esc_html__( 'Last test request:', 'parsonshosting-update-monitor' ) . ' ' . esc_html( $d['test_error'] ) . '</span>';
		}
		echo '</form>';
	}

	/** Help articles on parsonshosting.com (checked Dec 4, 2026). Static list. */
	public static function help_articles() {
		$kb = 'https://parsonshosting.com/knowledgebase/';
		return array(
			array(
				'title' => __( 'Updates and plugins', 'parsonshosting-update-monitor' ),
				'links' => array(
					array( $kb . '36/How-do-I-keep-my-WordPress-site-secure-and-up-to-date.html', __( 'Keep WordPress secure and up to date', 'parsonshosting-update-monitor' ) ),
					array( $kb . '45/Whats-new-in-WordPress-7.2-and-how-do-I-update-my-site-safely.html', __( 'WordPress 7.2: what is new and how to update safely', 'parsonshosting-update-monitor' ) ),
					array( $kb . '30/How-do-I-make-my-WordPress-site-load-faster.html', __( 'Make your WordPress site load faster', 'parsonshosting-update-monitor' ) ),
				),
			),
			array(
				'title' => __( 'Your site', 'parsonshosting-update-monitor' ),
				'links' => array(
					array( $kb . '12/How-do-I-sign-in-to-my-WordPress-site-or-reset-my-password.html', __( 'Sign in to WordPress or reset your password', 'parsonshosting-update-monitor' ) ),
					array( $kb . '39/How-does-ParsonsHosting-protect-WordPress-at-every-layer.html', __( 'How ParsonsHosting protects WordPress', 'parsonshosting-update-monitor' ) ),
				),
			),
			array(
				'title' => __( 'Getting help', 'parsonshosting-update-monitor' ),
				'links' => array(
					array( $kb . '14/How-do-I-get-support-from-ParsonsHosting.html', __( 'How to get support from ParsonsHosting', 'parsonshosting-update-monitor' ) ),
					array( self::URL_KB, __( 'Browse all help articles', 'parsonshosting-update-monitor' ) ),
				),
			),
		);
	}

	/** Facts the owner can paste into a ticket. Shown on the page only; never sent anywhere by the plugin. */
	public static function ticket_details() {
		$theme = wp_get_theme();
		return implode(
			"\n",
			array(
				'Site: ' . home_url( '/' ),
				'WordPress: ' . get_bloginfo( 'version' ),
				'PHP: ' . PHP_VERSION,
				'Update Monitor: ' . PHUM_VERSION,
				'Theme: ' . $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ),
				'Multisite: ' . ( is_multisite() ? 'yes' : 'no' ),
			)
		);
	}

	private static function render_support() {
		echo '<p class="phum-lead">' . esc_html__( 'Find an answer in the ParsonsHosting help center, or ask the team. Links open parsonshosting.com in a new tab.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<div class="phum-grid"><div class="phum-main">';
		echo '<div class="phum-card" id="phum-kb"><h2>' . esc_html__( 'Search the help center', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<form method="get" action="' . esc_url( self::URL_KB_FIND ) . '" target="_blank" rel="noopener" class="phum-search" role="search">';
		echo '<label class="screen-reader-text" for="phum-kb-q">' . esc_html__( 'Search help articles', 'parsonshosting-update-monitor' ) . '</label>';
		echo '<input type="search" id="phum-kb-q" name="search" class="regular-text" placeholder="' . esc_attr__( 'For example: plugin update failed', 'parsonshosting-update-monitor' ) . '" required> ';
		echo '<button type="submit" class="button button-primary phum-btn">' . esc_html__( 'Search help center', 'parsonshosting-update-monitor' ) . self::new_tab() . '</button></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="phum-kb-groups">';
		foreach ( self::help_articles() as $g ) {
			echo '<div class="phum-kb-group"><h3>' . esc_html( $g['title'] ) . '</h3><ul>';
			foreach ( $g['links'] as $l ) {
				echo '<li>' . self::ext_link( $l[0], $l[1] ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</ul></div>';
		}
		echo '</div></div></div><div class="phum-side">';
		echo '<div class="phum-card" id="phum-ticket"><h2>' . esc_html__( 'Talk to a person', 'parsonshosting-update-monitor' ) . '</h2>';
		echo '<p>' . esc_html__( 'Open a support ticket in the ParsonsHosting client area. A ParsonsHosting account is required: you sign in, or create a free account, before you write your ticket. Subscribers to the optional services, including trial users, get priority support.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<p>' . self::ext_link( self::URL_TICKET, __( 'Open a support ticket', 'parsonshosting-update-monitor' ), 'button button-primary phum-btn' ) . ' ' . self::ext_link( self::URL_CLIENT, __( 'Client area', 'parsonshosting-update-monitor' ), 'button' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h3>' . esc_html__( 'Details to paste into your ticket', 'parsonshosting-update-monitor' ) . '</h3>';
		echo '<p class="phum-muted">' . esc_html__( 'These help the team answer sooner. They stay on this page: Update Monitor does not send them anywhere. Never include passwords.', 'parsonshosting-update-monitor' ) . '</p>';
		echo '<label class="screen-reader-text" for="phum-details">' . esc_html__( 'Site details', 'parsonshosting-update-monitor' ) . '</label>';
		echo '<textarea id="phum-details" class="large-text code" rows="6" readonly>' . esc_textarea( self::ticket_details() ) . '</textarea>';
		echo '<p><button type="button" class="button" data-phum-copy="phum-details">' . esc_html__( 'Copy details', 'parsonshosting-update-monitor' ) . '</button></p>';
		echo '</div></div></div>';
	}

	/* ---------- Form handlers. Each checks capability and nonce, then calls a pure apply_* method. ---------- */

	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'parsonshosting-update-monitor' ), 403 );
		}
	}

	private static function back( $msg, $tab = 'monitor' ) {
		wp_safe_redirect( self::page_url( $tab, array( 'phum_msg' => $msg ) ) );
		exit;
	}

	/**
	 * Cleans a plugin slug from the watch list form. Unlike sanitize_key(), this keeps dots and capital letters,
	 * which plugin folder names may contain (for example "my.plugin"). Only installed plugin slugs are ever saved.
	 *
	 * @param mixed $slug Raw value.
	 * @return string
	 */
	public static function clean_slug( $slug ) {
		return is_scalar( $slug ) ? (string) preg_replace( '/[^A-Za-z0-9._\-]/', '', (string) $slug ) : '';
	}

	/**
	 * Saves the watch list and options. Inactive plugins are never watched (and never switched on).
	 *
	 * @return string Notice key.
	 */
	public static function apply_save( array $chosen, $emails_raw, $auto_update, $smart_update ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$chosen            = array_map( array( __CLASS__, 'clean_slug' ), $chosen );
		$s                 = PHUM_Settings::all();
		$s['emails']       = PHUM_Settings::clean_emails( (string) $emails_raw );
		$s['auto_update']  = (bool) $auto_update;
		$s['smart_update'] = (bool) $smart_update;
		$s['configured']   = true;
		PHUM_Settings::save( $s );
		$any_au = false;
		foreach ( get_plugins() as $file => $p ) {
			$slug   = PHUM_Store::slug( $file );
			$active = is_plugin_active( $file ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file ) );
			$want   = $active && in_array( $slug, $chosen, true );
			if ( $want !== PHUM_Settings::is_monitored( $slug ) ) {
				if ( 'enabled' === PHUM_Settings::owner_set( $slug, $want ) ) {
					$any_au = true;
				}
			}
		}
		return $any_au ? 'saved_au' : 'saved';
	}

	public static function handle_save() {
		self::guard();
		check_admin_referer( 'phum_save' );
		$chosen = isset( $_POST['phum_monitor'] ) ? array_map( array( __CLASS__, 'clean_slug' ), array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['phum_monitor'] ) ) ) : array();
		$emails = isset( $_POST['phum_emails'] ) ? sanitize_textarea_field( wp_unslash( $_POST['phum_emails'] ) ) : '';
		self::back( self::apply_save( $chosen, $emails, ! empty( $_POST['phum_auto_update'] ), ! empty( $_POST['phum_smart_update'] ) ) );
	}

	/** Send test email: one a day, straight to the saved addresses with wp_mail(). */
	public static function apply_test_email() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return 'te_fail';
		}
		$now  = PHUM_Store::now();
		$last = (int) PHUM_Store::get( self::TEST_LAST, 0 );
		if ( $last > 0 && $now - $last < DAY_IN_SECONDS ) {
			return 'te_limit';
		}
		$email = PHUM_Messages::test_email( PHUM_Messages::recipients() );
		if ( ! $email ) {
			return 'te_noaddr';
		}
		PHUM_Store::set( self::TEST_LAST, $now );
		if ( true !== PHUM_Mailer::send( $email ) ) {
			PHUM_Store::set( self::TEST_LAST, $last );
			return 'te_fail';
		}
		return 'te_sent';
	}

	public static function handle_test_email() {
		self::guard();
		check_admin_referer( 'phum_test_email' );
		self::back( self::apply_test_email() );
	}

	public static function handle_dismiss_mail_tip() {
		self::guard();
		check_admin_referer( 'phum_dismiss_mail_tip' );
		PHUM_Mail_Check::apply_dismiss();
		self::back( 'tip_dismissed' );
	}

	/** Consent switch. Turning it off forgets the site key locally and makes no contact. */
	public static function apply_consent( $on ) {
		PHUM_Settings::set( 'remote_consent', (bool) $on );
		if ( ! $on ) {
			PHUM_Service::forget();
			return 'consent_off';
		}
		return 'consent_on';
	}

	public static function handle_consent() {
		self::guard();
		check_admin_referer( 'phum_consent' );
		self::back( self::apply_consent( ! empty( $_POST['phum_consent'] ) ), 'services' );
	}

	public static function apply_connect( $key ) {
		if ( ! PHUM_Service::has_consent() ) {
			return 'no_consent';
		}
		return true === PHUM_Service::connect( $key ) ? 'connected' : 'connect_fail';
	}

	public static function handle_connect() {
		self::guard();
		check_admin_referer( 'phum_connect' );
		$key = isset( $_POST['phum_key'] ) ? sanitize_text_field( wp_unslash( $_POST['phum_key'] ) ) : '';
		self::back( self::apply_connect( $key ), 'services' );
	}

	public static function handle_disconnect() {
		self::guard();
		check_admin_referer( 'phum_disconnect' );
		PHUM_Service::disconnect();
		self::back( 'disconnected', 'services' );
	}

	public static function handle_status() {
		self::guard();
		check_admin_referer( 'phum_status' );
		self::back( true === PHUM_Service::refresh_status() ? 'status_ok' : 'status_fail', 'services' );
	}

	/** Text alerts: add a number. Needs the consent box; contacts the service only after that. */
	public static function apply_sms_add( $phone, $consent ) {
		if ( ! $consent ) {
			return 'sms_no_consent';
		}
		if ( ! PHUM_Service::has_consent() || strlen( preg_replace( '/[^0-9]/', '', (string) $phone ) ) < 10 ) {
			return 'sms_no_number';
		}
		return true === PHUM_Service::sms_subscribe( $phone ) ? 'sms_added' : 'sms_fail';
	}

	public static function handle_sms_add() {
		self::guard();
		check_admin_referer( 'phum_sms_add' );
		$phone = isset( $_POST['phum_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phum_phone'] ) ) : '';
		self::back( self::apply_sms_add( $phone, ! empty( $_POST['phum_sms_consent'] ) ), 'services' );
	}

	public static function handle_sms_remove() {
		self::guard();
		check_admin_referer( 'phum_sms_remove' );
		$end = isset( $_POST['phum_ending'] ) ? sanitize_text_field( wp_unslash( $_POST['phum_ending'] ) ) : '';
		self::back( true === PHUM_Service::sms_remove( $end ) ? 'sms_removed' : 'sms_fail', 'services' );
	}

	/**
	 * Free test message ('email' or 'sms'). The service enforces the limit of 3 and the wait between tests; this only
	 * skips the request when it already knows the answer.
	 *
	 * @return string Notice key.
	 */
	public static function apply_test_alert( $channel ) {
		if ( ! isset( PHUM_Service::TEST_CHANNELS[ $channel ] ) || ! PHUM_Service::feature_active( PHUM_Service::TEST_CHANNELS[ $channel ] ) ) {
			return 'ta_fail';
		}
		$st = PHUM_Service::clean_status( PHUM_Service::data()['status'] );
		if ( $st['test_limit'] < 1 ) {
			return 'ta_fail';
		}
		if ( 'sms' === $channel && ! array_filter(
			$st['sms_numbers'],
			function ( $n ) {
				return 'confirmed' === $n['status'];
			}
		) ) {
			return 'ta_nonumber';
		}
		if ( $st[ 'test_' . $channel . '_remaining' ] < 1 ) {
			return 'ta_limit';
		}
		$r = PHUM_Service::send_test_alert( $channel );
		if ( true === $r ) {
			return 'email' === $channel ? 'ta_email' : 'ta_sms';
		}
		$data = $r->get_error_data();
		if ( is_array( $data ) && isset( $data['status'] ) && 429 === (int) $data['status'] ) {
			return ! empty( $data['limit_reached'] ) ? 'ta_limit' : ( ! empty( $data['retry_after'] ) ? 'ta_wait' : 'ta_fail' );
		}
		return 'ta_fail';
	}

	public static function handle_test_alert() {
		self::guard();
		check_admin_referer( 'phum_test_alert' );
		$channel = isset( $_POST['phum_channel'] ) ? sanitize_key( wp_unslash( $_POST['phum_channel'] ) ) : '';
		self::back( self::apply_test_alert( $channel ), 'services' );
	}

	public static function handle_clear_log() {
		self::guard();
		check_admin_referer( 'phum_clear_log' );
		PHUM_Log::clear();
		self::back( 'log_cleared', 'problems' );
	}
}
