<?php
/**
 * Plugin deactivation log (local only). Records EVERY plugin deactivation WordPress announces (watched or not), so a plugin
 * that was switched off by hand is never blamed on Update Monitor or on an update.
 *
 * One non-autoloaded option, phum_deactivation_log, holds the 50 most recent entries. An entry holds the plugin slug,
 * name and version, the time (UTC, shown in site time), the user ID, login and display name when someone is logged in,
 * how it happened (dashboard, WP-CLI, network admin, another plugin or a background process, or during an update),
 * and whether the plugin was watched and was taken off the watch list. No IP addresses and nothing sensitive.
 * Deleting the plugin removes the option (uninstall.php).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Deactivations {
	const OPT        = 'phum_deactivation_log';
	const MAX        = 50;
	const PAGE_LIMIT = 10;

	/** True while an upgrader run is in progress in this request (set by our own upgrader hooks). */
	private static $updating = false;

	public static function init() {
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'mark_updating' ), 0, 1 );
		add_filter( 'upgrader_pre_install', array( __CLASS__, 'mark_updating' ), 0, 1 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_updating' ), PHP_INT_MAX, 0 );
	}

	public static function mark_updating( $value = null ) {
		self::$updating = true;
		return $value;
	}

	public static function clear_updating() {
		self::$updating = false;
	}

	/** Is an update the updater is doing in progress for this plugin (or in this request)? */
	public static function updating( $slug ) {
		if ( self::$updating ) {
			return true;
		}
		foreach ( array( 'upgrader_pre_download', 'upgrader_pre_install', 'upgrader_install_package_result', 'upgrader_post_install', 'upgrader_process_complete', 'automatic_updates_complete' ) as $hook ) {
			if ( doing_filter( $hook ) ) {
				return true;
			}
		}
		// The existing in-progress-update detection: an open, recent update attempt for this plugin.
		$a = PHUM_Detector::attempts();
		return is_array( $a ) && isset( $a[ $slug ] ) && empty( $a[ $slug ]['done'] ) && PHUM_Store::now() - (int) $a[ $slug ]['t'] < PHUM_Detector::STUCK;
	}

	public static function is_cli() {
		return (bool) apply_filters( 'phum_is_cli', defined( 'WP_CLI' ) && WP_CLI );
	}

	private static function clip( $s, $n ) {
		return substr( trim( preg_replace( '/[\x00-\x1f\x7f]+/', ' ', wp_strip_all_tags( (string) $s ) ) ), 0, $n );
	}

	/**
	 * Record one deactivation. Never throws, never blocks the deactivation.
	 *
	 * @param string $file                Plugin file (akismet/akismet.php).
	 * @param bool   $network_deactivating Whether WordPress says this is a network deactivation.
	 * @param bool   $was_watched          Watched just before this deactivation.
	 * @param bool   $unwatched            Taken off the watch list because of it.
	 */
	public static function record( $file, $network_deactivating, $was_watched, $unwatched ) {
		try {
			$slug = PHUM_Store::slug( $file );
			$name = $slug;
			$ver  = '';
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$all = get_plugins();
			if ( isset( $all[ $file ] ) ) {
				$name = '' !== trim( (string) $all[ $file ]['Name'] ) ? (string) $all[ $file ]['Name'] : $slug;
				$ver  = (string) $all[ $file ]['Version'];
			}
			$uid   = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
			$login = '';
			$disp  = '';
			if ( $uid > 0 ) {
				$u = get_userdata( $uid );
				if ( $u ) {
					$login = self::clip( $u->user_login, 60 );
					$disp  = self::clip( $u->display_name, 100 );
				}
			}
			if ( self::updating( $slug ) ) {
				$source = 'update';
			} elseif ( self::is_cli() ) {
				$source = 'cli';
			} elseif ( $network_deactivating ) {
				$source = 'network';
			} elseif ( $uid > 0 ) {
				$source = 'dashboard';
			} else {
				$source = 'other';
			}
			$via = '';
			if ( 'dashboard' === $source || 'network' === $source ) {
				$act = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- read only, for the log
				$via = 'deactivate-selected' === $act ? 'bulk' : ( 'deactivate' === $act ? 'single' : '' );
			}
			$all_log   = self::all();
			$all_log[] = array(
				't'         => PHUM_Store::now(),
				'slug'      => self::clip( $slug, 100 ),
				'name'      => self::clip( $name, 120 ),
				'version'   => self::clip( $ver, 40 ),
				'uid'       => $uid,
				'login'     => $login,
				'display'   => $disp,
				'source'    => $source,
				'via'       => $via,
				'network'   => (bool) $network_deactivating,
				'watched'   => (bool) $was_watched,
				'unwatched' => (bool) $unwatched,
			);
			PHUM_Store::set( self::OPT, array_slice( $all_log, -self::MAX ) );
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement
			// Logging must never get in the way of deactivating a plugin.
		}
	}

	/** All entries, oldest first. */
	public static function all() {
		$v = PHUM_Store::get( self::OPT, array() );
		return is_array( $v ) ? array_values( $v ) : array();
	}

	/** Newest first. */
	public static function recent( $limit ) {
		return array_slice( array_reverse( self::all() ), 0, max( 0, (int) $limit ) );
	}

	/** Plain words for how it happened. */
	public static function how( array $e ) {
		switch ( isset( $e['source'] ) ? $e['source'] : '' ) {
			case 'dashboard':
				return __( 'the WordPress dashboard', 'parsonshosting-update-monitor' );
			case 'cli':
				return __( 'WP-CLI (command line)', 'parsonshosting-update-monitor' );
			case 'network':
				return __( 'network admin', 'parsonshosting-update-monitor' );
			case 'update':
				return __( 'a plugin update', 'parsonshosting-update-monitor' );
		}
		return __( 'another plugin or a background process', 'parsonshosting-update-monitor' );
	}

	/** "login (Display Name)", "login", or '' when nobody was logged in. */
	public static function who( array $e ) {
		$login = isset( $e['login'] ) ? (string) $e['login'] : '';
		$disp  = isset( $e['display'] ) ? (string) $e['display'] : '';
		if ( '' === $login && '' === $disp ) {
			return '';
		}
		if ( '' === $login ) {
			return $disp;
		}
		return ( '' === $disp || $disp === $login ) ? $login : $login . ' (' . $disp . ')';
	}

	/**
	 * One plain sentence for the settings page (plain text; the caller escapes it).
	 * Example: "WooCommerce was deactivated by admin (Display Name) from the WordPress dashboard, Dec 4, 2026 1:20 AM"
	 */
	public static function sentence( array $e ) {
		$name = '' !== (string) $e['name'] ? (string) $e['name'] : (string) $e['slug'];
		$when = wp_date( 'M j, Y g:i A', (int) $e['t'] );
		$who  = self::who( $e );
		$src  = isset( $e['source'] ) ? $e['source'] : 'other';
		if ( 'update' === $src ) {
			/* translators: 1: plugin name, 2: date and time */
			$s = sprintf( __( '%1$s was deactivated during a plugin update (not a manual change), %2$s', 'parsonshosting-update-monitor' ), $name, $when );
		} elseif ( 'other' === $src ) {
			/* translators: 1: plugin name, 2: date and time */
			$s = sprintf( __( '%1$s was deactivated by another plugin or a background process, %2$s', 'parsonshosting-update-monitor' ), $name, $when );
		} elseif ( '' !== $who ) {
			/* translators: 1: plugin name, 2: user, 3: where from, 4: date and time */
			$s = sprintf( __( '%1$s was deactivated by %2$s from %3$s, %4$s', 'parsonshosting-update-monitor' ), $name, $who, self::how( $e ), $when );
		} else {
			/* translators: 1: plugin name, 2: where from, 3: date and time */
			$s = sprintf( __( '%1$s was deactivated from %2$s, %3$s', 'parsonshosting-update-monitor' ), $name, self::how( $e ), $when );
		}
		if ( ! empty( $e['unwatched'] ) ) {
			$s .= '. ' . __( 'It was taken off the watch list.', 'parsonshosting-update-monitor' );
		}
		return $s;
	}
}
