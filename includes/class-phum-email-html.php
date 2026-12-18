<?php
/**
 * Branded HTML version of the owner emails. Free on every site.
 *
 * The plain-text body built by PHUM_Messages stays the source of truth and is always sent as the text
 * alternative. The HTML part says the same thing in a light, branded layout: table based, inline styles,
 * 600px wide, system fonts. The only image is the ParsonsHosting mark, bundled with the plugin and embedded
 * in the message (cid:phum-logo). No remote images, no tracking pixels, no tracked links.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Email_Html {
	const LOGO_CID = 'phum-logo';
	const ADDRESS  = '1900 NE Third Street, Suite 106, PMB 1077, Bend, OR 97701';

	/** Path of the bundled logo embedded in the email. */
	public static function logo_path() {
		return PHUM_DIR . '/assets/img/email-logo.png';
	}

	/** Plain-text footer lines (also used by PHUM_Messages for the text part). */
	public static function text_footer( $site_url ) {
		return array(
			'--',
			/* translators: %s: site address */
			sprintf( __( 'Sent by ParsonsHosting Update Monitor on %s.', 'parsonshosting-update-monitor' ), $site_url ),
			'ParsonsHosting, ' . self::ADDRESS,
		);
	}

	/**
	 * @param array $a {
	 *   @type string $heading    Main line (no [TEST] prefix).
	 *   @type bool   $test       Show the yellow TEST ONLY bar.
	 *   @type string $intro      Sentence before the list.
	 *   @type array  $items      Each: name, versions, what.
	 *   @type array  $paragraphs Plain sentences after the list.
	 *   @type string $site_url   Site address.
	 *   @type string $admin_url  Update Monitor settings page (button), optional.
	 * }
	 * @return string HTML document.
	 */
	public static function build( array $a ) {
		$a    = array_merge(
			array(
				'heading'    => '',
				'test'       => false,
				'intro'      => '',
				'items'      => array(),
				'paragraphs' => array(),
				'site_url'   => '',
				'admin_url'  => '',
			),
			$a
		);
		$font = 'font-family:Arial,Helvetica,sans-serif;';
		$ink  = '#15191d';
		$h    = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html( $a['heading'] ) . '</title></head>';
		$h   .= '<body style="margin:0;padding:0;background:#eef2ef;">';
		$h   .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#eef2ef;"><tr><td align="center" style="padding:24px 12px;">';
		$h   .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;background:#fbfcfa;border:1px solid #d5dcd7;border-radius:10px;overflow:hidden;">';
		$h   .= '<tr><td style="height:6px;line-height:6px;font-size:0;background:#c4201a;">&nbsp;</td></tr>';
		// Header: embedded logo + text wordmark (still reads when images are blocked).
		$h .= '<tr><td style="padding:18px 28px 14px;border-bottom:1px solid #e3e8e4;"><table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>';
		$h .= '<td style="vertical-align:middle;padding-right:12px;"><img src="cid:' . self::LOGO_CID . '" width="40" height="40" alt="" style="display:block;border:0;width:40px;height:40px;"></td>';
		$h .= '<td style="vertical-align:middle;' . $font . 'color:' . $ink . ';"><div style="font-size:12px;letter-spacing:.06em;text-transform:uppercase;color:#565f67;">ParsonsHosting</div><div style="font-size:19px;font-weight:bold;">Update Monitor</div></td>';
		$h .= '</tr></table></td></tr>';
		if ( $a['test'] ) {
			$h .= '<tr><td style="padding:10px 28px;background:#ffe94a;' . $font . 'font-size:14px;font-weight:bold;color:' . $ink . ';">' . esc_html__( 'TEST ONLY: this is not a real failure on your site.', 'parsonshosting-update-monitor' ) . '</td></tr>';
		}
		$h .= '<tr><td style="padding:24px 28px 8px;' . $font . 'color:' . $ink . ';font-size:15px;line-height:1.55;">';
		$h .= '<h1 style="margin:0 0 16px;font-size:21px;line-height:1.3;color:' . $ink . ';' . $font . '">' . esc_html( $a['heading'] ) . '</h1>';
		$h .= '<p style="margin:0 0 12px;">Hello,</p>';
		if ( '' !== $a['intro'] ) {
			$h .= '<p style="margin:0 0 14px;">' . esc_html( $a['intro'] ) . '</p>';
		}
		if ( $a['items'] ) {
			$h .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px;border-left:4px solid #c4201a;background:#fdf3f2;">';
			foreach ( $a['items'] as $it ) {
				$h .= '<tr><td style="padding:10px 14px;' . $font . 'font-size:15px;color:' . $ink . ';border-bottom:1px solid #f3dcd9;">';
				$h .= '<strong>' . esc_html( (string) $it['name'] ) . '</strong> <span style="color:#3b4249;">(' . esc_html( (string) $it['versions'] ) . ')</span><br>';
				$h .= '<span style="color:#3b4249;">' . esc_html( (string) $it['what'] ) . '</span></td></tr>';
			}
			$h .= '</table>';
		}
		foreach ( $a['paragraphs'] as $p ) {
			$h .= '<p style="margin:0 0 14px;">' . esc_html( (string) $p ) . '</p>';
		}
		if ( '' !== $a['admin_url'] ) {
			$h .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 18px;"><tr><td style="background:#1a5fb4;border-radius:6px;">';
			$h .= '<a href="' . esc_url( $a['admin_url'] ) . '" style="display:inline-block;padding:11px 20px;' . $font . 'font-size:15px;font-weight:bold;color:#ffffff;text-decoration:none;">' . esc_html__( 'Open Update Monitor', 'parsonshosting-update-monitor' ) . '</a></td></tr></table>';
		}
		$h .= '<p style="margin:0 0 18px;">ParsonsHosting</p>';
		$h .= '</td></tr>';
		// Footer.
		$h .= '<tr><td style="padding:16px 28px 20px;border-top:1px solid #e3e8e4;background:#f4f7f5;' . $font . 'font-size:12px;line-height:1.55;color:#565f67;">';
		/* translators: %s: site address */
		$h .= '<p style="margin:0 0 6px;">' . esc_html( sprintf( __( 'Sent by ParsonsHosting Update Monitor on %s.', 'parsonshosting-update-monitor' ), $a['site_url'] ) ) . ' ' . esc_html__( 'To change who gets these emails, open Update Monitor in your WordPress dashboard.', 'parsonshosting-update-monitor' ) . '</p>';
		$h .= '<p style="margin:0;">ParsonsHosting &middot; ' . esc_html( self::ADDRESS ) . '</p>';
		$h .= '</td></tr></table>';
		$h .= '</td></tr></table></body></html>';
		return $h;
	}
}
