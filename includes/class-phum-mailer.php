<?php
/**
 * Sends the owner failure email with WordPress's own mail (wp_mail). Free, on every site, no account needed.
 *
 * wp_mail() uses whatever the site is set up with: the host's mail, an SMTP plugin, a relay such as SendGrid.
 * The email is composed and batched exactly as before (PHUM_Messages::owner_email, PHUM_Reporter): only update
 * failures, one email per batch to all the saved addresses, the same failure not repeated for 7 days. Only the
 * delivery step is here.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Mailer {
	/**
	 * Send one owner_email report. Returns true when WordPress accepted it (or when there is nothing usable to send),
	 * or a WP_Error to keep it in the local outbox and retry with backoff.
	 *
	 * @param array $report Built by PHUM_Messages::owner_email().
	 * @return true|WP_Error
	 */
	public static function send( array $report ) {
		if ( 'owner_email' !== ( isset( $report['kind'] ) ? $report['kind'] : '' ) ) {
			return new WP_Error( 'phum_not_email', 'Not an owner email.' );
		}
		$to = array();
		foreach ( (array) ( isset( $report['to'] ) ? $report['to'] : array() ) as $a ) {
			$a = trim( (string) $a );
			if ( '' === $a || preg_match( '/[\s,;<>"]/', $a ) ) {
				continue; // anything with a space, line break or separator is not one plain address
			}
			$a = sanitize_email( $a );
			if ( $a && is_email( $a ) ) {
				$to[ strtolower( $a ) ] = $a;
			}
		}
		$subject = trim( preg_replace( '/[\r\n]+/', ' ', (string) ( isset( $report['subject'] ) ? $report['subject'] : '' ) ) );
		$text    = (string) ( isset( $report['text'] ) ? $report['text'] : '' );
		$html    = (string) ( isset( $report['html'] ) ? $report['html'] : '' ); // older queued reports may have none
		if ( ! $to || '' === $subject || '' === trim( $text ) ) {
			return true; // nothing usable; retrying would never change that
		}
		$failed = null;
		$catch  = function ( $err ) use ( &$failed ) {
			$failed = $err;
		};
		add_action( 'wp_mail_failed', $catch );
		if ( '' !== trim( $html ) ) {
			$ok = self::with_html_parts(
				$text,
				function () use ( $to, $subject, $html ) {
					return wp_mail( array_values( $to ), $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
				}
			);
		} else {
			$ok = wp_mail( array_values( $to ), $subject, $text, array( 'Content-Type: text/plain; charset=UTF-8' ) );
		}
		remove_action( 'wp_mail_failed', $catch );
		if ( $ok ) {
			return true;
		}
		return new WP_Error( 'phum_mail_failed', $failed instanceof WP_Error ? substr( wp_strip_all_tags( $failed->get_error_message() ), 0, 200 ) : 'WordPress could not send the email right now.' );
	}

	/**
	 * Runs $send (one wp_mail() call with an HTML body) with a phpmailer_init hook that adds the plain-text
	 * alternative and embeds the bundled logo as cid:phum-logo. The hook is added just before and removed just
	 * after, so it only ever touches our own message. If another plugin replaces wp_mail() entirely the HTML still
	 * reads fine: the header has a text wordmark next to the logo.
	 *
	 * @param string   $text Plain-text alternative.
	 * @param callable $send Returns wp_mail()'s result.
	 * @return bool
	 */
	public static function with_html_parts( $text, $send ) {
		$text = (string) $text;
		$logo = PHUM_Email_Html::logo_path();
		$hook = function ( $phpmailer ) use ( $text, $logo ) {
			$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName
			if ( is_readable( $logo ) ) {
				try {
					$phpmailer->addEmbeddedImage( $logo, PHUM_Email_Html::LOGO_CID, 'parsonshosting.png', 'base64', 'image/png' );
				} catch ( Exception $e ) {
					unset( $e ); // the text wordmark still carries the brand
				}
			}
		};
		add_action( 'phpmailer_init', $hook, 1000 );
		try {
			$ok = (bool) call_user_func( $send );
		} finally {
			remove_action( 'phpmailer_init', $hook, 1000 );
		}
		return $ok;
	}
}
