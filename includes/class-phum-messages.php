<?php
/**
 * Builds reports and the owner emails. Emails are sent with the site's own WordPress mail (free, every host).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Messages {

	/** Plain-language names for the problems the plugin can find on its own. */
	public static function labels() {
		return array(
			'F1' => __( 'The update could not be downloaded or installed', 'parsonshosting-update-monitor' ),
			'F2' => __( 'WordPress rolled the auto-update back', 'parsonshosting-update-monitor' ),
			'F3' => __( 'The plugin was left switched off after the update', 'parsonshosting-update-monitor' ),
			'F4' => __( 'The plugin caused a fatal error after the update', 'parsonshosting-update-monitor' ),
			'F5' => __( 'The site stopped loading properly after the update', 'parsonshosting-update-monitor' ),
			'F6' => __( 'The update started but never finished', 'parsonshosting-update-monitor' ),
		);
	}

	public static function label( $code ) {
		$l = self::labels();
		return isset( $l[ $code ] ) ? $l[ $code ] : (string) $code;
	}

	/** Site facts used in reports and, when an optional service is connected, sent to it. No paths, no admin URL. */
	public static function site() {
		return array(
			'site_url' => home_url( '/' ),
			'wp'       => get_bloginfo( 'version' ),
			'php'      => PHP_VERSION,
			'version'  => PHUM_VERSION,
		);
	}

	public static function plugin_name( $slug ) {
		$file = PHUM_Store::file_for( $slug );
		if ( $file ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$all = get_plugins();
			if ( ! empty( $all[ $file ]['Name'] ) ) {
				return wp_strip_all_tags( $all[ $file ]['Name'] );
			}
		}
		return (string) $slug;
	}

	public static function alert_id() {
		return wp_generate_uuid4();
	}

	/**
	 * @param array $e kind, slug, from, to, codes, detail.
	 */
	public static function report( array $e ) {
		$slug = (string) $e['slug'];
		return array(
			'alert_id' => isset( $e['alert_id'] ) ? (string) $e['alert_id'] : self::alert_id(),
			'kind'     => 'update_failed',
			'created'  => gmdate( 'c', PHUM_Store::now() ),
			'site'     => self::site(),
			'plugin'   => array(
				'slug' => $slug,
				'name' => self::plugin_name( $slug ),
				'from' => isset( $e['from'] ) ? (string) $e['from'] : '',
				'to'   => isset( $e['to'] ) ? (string) $e['to'] : '',
			),
			'codes'    => isset( $e['codes'] ) ? array_values( array_unique( (array) $e['codes'] ) ) : array(),
			'detail'   => array_values( array_map( array( 'PHUM_Detector', 'clean_detail' ), isset( $e['detail'] ) ? (array) $e['detail'] : array() ) ),
		);
	}

	public static function dedupe_key( $slug, $to, array $codes ) {
		sort( $codes );
		return md5( $slug . '|' . $to . '|' . implode( ',', $codes ) );
	}

	/** One email for a batch of problems. */
	public static function owner_email( array $reports, array $to ) {
		if ( ! $reports || ! $to ) {
			return null;
		}
		$url  = $reports[0]['site']['site_url'];
		$one  = 1 === count( $reports );
		$subj = $one
			/* translators: %s: site host name */
			? sprintf( __( 'A plugin update on %s needs attention', 'parsonshosting-update-monitor' ), self::host( $url ) )
			/* translators: 1: number of updates, 2: site host name */
			: sprintf( __( '%1$d plugin updates on %2$s need attention', 'parsonshosting-update-monitor' ), count( $reports ), self::host( $url ) );
		$intro = $one
			/* translators: %s: site address */
			? sprintf( __( 'Update Monitor noticed a problem with a plugin update on %s:', 'parsonshosting-update-monitor' ), $url )
			/* translators: %s: site address */
			: sprintf( __( 'Update Monitor noticed a problem with some plugin updates on %s:', 'parsonshosting-update-monitor' ), $url );
		$body  = array( __( 'Hello,', 'parsonshosting-update-monitor' ), '', $intro, '' );
		$items = array();
		foreach ( $reports as $r ) {
			$what = array();
			foreach ( $r['codes'] as $c ) {
				$label  = self::label( $c );
				$what[] = ( $what && 0 !== strpos( $label, 'WordPress' ) ) ? lcfirst( $label ) : $label; // keep "WordPress" capitalised
			}
			/* translators: 1: old version, 2: new version */
			$vers    = sprintf( __( 'version %1$s to %2$s', 'parsonshosting-update-monitor' ), $r['plugin']['from'] ? $r['plugin']['from'] : '?', $r['plugin']['to'] ? $r['plugin']['to'] : '?' );
			$body[]  = sprintf( '- %s (%s): %s.', $r['plugin']['name'], $vers, implode( '; ', $what ) );
			$items[] = array(
				'name'     => $r['plugin']['name'],
				'versions' => $vers,
				'what'     => implode( '; ', $what ) . '.',
			);
		}
		$next = __( 'Please check that your site is working and look at the plugin named above. If something is wrong, restoring a recent backup or turning that plugin off usually gets the site back.', 'parsonshosting-update-monitor' );
		$only = __( 'You get this email only when something goes wrong. Successful updates are not reported. The details are also in the Update problems log in your WordPress dashboard.', 'parsonshosting-update-monitor' );
		$body = array_merge( $body, array( '', $next, '', $only, '', 'ParsonsHosting', '' ), PHUM_Email_Html::text_footer( $url ) );
		$html = PHUM_Email_Html::build(
			array(
				'heading'    => $subj,
				'intro'      => $intro,
				'items'      => $items,
				'paragraphs' => array( $next, $only ),
				'site_url'   => $url,
				'admin_url'  => self::settings_url(),
			)
		);
		return array(
			'kind'     => 'owner_email',
			'alert_id' => 'em-' . $reports[0]['alert_id'],
			'to'       => array_values( $to ),
			'subject'  => $subj,
			'text'     => implode( "\n", $body ),
			'html'     => $html,
			'alerts'   => array_map(
				function ( $r ) {
					return $r['alert_id'];
				},
				$reports
			),
		);
	}

	/** Saved alert addresses, falling back to the site admin email. */
	public static function recipients() {
		$set  = PHUM_Settings::all();
		$list = PHUM_Settings::clean_emails( (array) $set['emails'] );
		if ( ! $list ) {
			$list = PHUM_Settings::clean_emails( array( get_option( 'admin_email' ) ) );
		}
		return $list;
	}

	/** The "Send test email" message. Never names a plugin. */
	public static function test_email( array $to ) {
		$to = PHUM_Settings::clean_emails( $to );
		if ( ! $to ) {
			return null;
		}
		$url = home_url( '/' );
		/* translators: %s: site address */
		$intro = sprintf( __( 'This is a test email from Update Monitor on %s.', 'parsonshosting-update-monitor' ), $url );
		$p1    = __( 'It confirms that Update Monitor emails reach this address. Nothing is wrong with your site and no plugin update has failed, so you do not need to do anything.', 'parsonshosting-update-monitor' );
		$p2    = __( 'You get real emails only when a plugin update goes wrong. Successful updates are not reported.', 'parsonshosting-update-monitor' );
		$body  = array_merge(
			array( __( 'TEST ONLY: this is not a real failure on your site.', 'parsonshosting-update-monitor' ), '', __( 'Hello,', 'parsonshosting-update-monitor' ), '', $intro, '', $p1, '', $p2, '', 'ParsonsHosting', '' ),
			PHUM_Email_Html::text_footer( $url )
		);
		/* translators: %s: site host name */
		$heading = sprintf( __( 'Update Monitor test email for %s', 'parsonshosting-update-monitor' ), self::host( $url ) );
		return array(
			'kind'     => 'owner_email',
			'purpose'  => 'test_button',
			'alert_id' => 'em-test-' . strtolower( wp_generate_password( 12, false, false ) ),
			'to'       => array_values( $to ),
			'subject'  => '[TEST] ' . $heading,
			'text'     => implode( "\n", $body ),
			'html'     => PHUM_Email_Html::build(
				array(
					'heading'    => $heading,
					'test'       => true,
					'intro'      => $intro,
					'paragraphs' => array( $p1, $p2 ),
					'site_url'   => $url,
					'admin_url'  => self::settings_url(),
				)
			),
			'alerts'   => array(),
		);
	}

	public static function settings_url() {
		return admin_url( 'admin.php?page=' . PHUM_Admin::PAGE );
	}

	public static function host( $url ) {
		$h = wp_parse_url( $url, PHP_URL_HOST );
		return $h ? $h : $url;
	}
}
