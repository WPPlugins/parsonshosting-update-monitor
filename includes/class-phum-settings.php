<?php
/**
 * Owner settings: which plugins to watch, who gets email, and two opt-in choices that are off until the owner turns
 * them on (WordPress auto-updates for newly watched plugins, and contact with ParsonsHosting servers).
 *
 * Activation only stores defaults and schedules the five-minute check. It never watches a plugin, never changes any
 * auto-update setting, never activates anything and never contacts a server.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Settings {
	const OPT        = 'phum_settings';
	const STATE      = 'phum_state';
	const ACTIVE     = 'phum_active';
	const MAX_EMAILS = 10;

	public static function defaults() {
		return array(
			'monitored'      => array(), // slug => true
			'emails'         => array(), // alert addresses
			'auto_update'    => false,   // opt-in: also turn on WordPress auto-updates when a plugin is added to the watch list
			'remote_consent' => false,   // opt-in: allow contact with ParsonsHosting servers (optional services only)
			'smart_update'   => false,   // owner says they use WP Toolkit Smart Update (status note only)
			'configured'     => false,
		);
	}

	public static function all() {
		$s = PHUM_Store::get( self::OPT, array() );
		return array_merge( self::defaults(), is_array( $s ) ? $s : array() );
	}

	public static function save( array $s ) {
		PHUM_Store::set( self::OPT, array_merge( self::defaults(), $s ) );
	}

	public static function get( $key ) {
		$s = self::all();
		return isset( $s[ $key ] ) ? $s[ $key ] : null;
	}

	public static function set( $key, $value ) {
		$s         = self::all();
		$s[ $key ] = $value;
		self::save( $s );
	}

	public static function activate() {
		if ( '__phum_none__' === get_option( self::OPT, '__phum_none__' ) ) {
			self::save( self::defaults() );
		}
		if ( ! wp_next_scheduled( 'phum_tick' ) ) {
			wp_schedule_event( PHUM_Store::now() + 60, 'phum_five_minutes', 'phum_tick' );
		}
	}

	public static function deactivate() {
		foreach ( array( 'phum_tick', 'phum_probe', 'phum_post_check', 'phum_flush', 'phum_service_status' ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/** Normalise a list of addresses: valid, unique, lowercase, capped. */
	public static function clean_emails( $raw ) {
		$list = is_array( $raw ) ? $raw : preg_split( '/[\s,;]+/', (string) $raw );
		$out  = array();
		foreach ( $list as $e ) {
			$e = strtolower( trim( (string) $e ) );
			if ( '' !== $e && is_email( $e ) && ! in_array( $e, $out, true ) ) {
				$out[] = $e;
			}
		}
		return array_slice( $out, 0, self::MAX_EMAILS );
	}

	public static function states() {
		$s = PHUM_Store::get( self::STATE, array() );
		return is_array( $s ) ? $s : array();
	}

	public static function state( $slug ) {
		$all = self::states();
		if ( isset( $all[ $slug ]['status'] ) ) {
			return $all[ $slug ];
		}
		$set = self::all();
		return array( 'status' => empty( $set['monitored'][ $slug ] ) ? 'off' : 'on' );
	}

	public static function set_state( $slug, array $state ) {
		$all            = self::states();
		$state['since'] = PHUM_Store::now();
		$all[ $slug ]   = $state;
		PHUM_Store::set( self::STATE, $all );
	}

	/** True when failures for this plugin should be reported. */
	public static function is_monitored( $slug ) {
		return 'on' === self::state( $slug )['status'];
	}

	/**
	 * Adds a plugin file to WordPress's own auto-update list (the same list as the "Enable auto-updates" link on the
	 * Plugins screen). Only called when the owner ticked "Also turn on WordPress auto-updates". Never removes entries.
	 *
	 * @return string 'enabled', 'already' or 'no_plugin'.
	 */
	public static function ensure_auto_update( $slug ) {
		$file = PHUM_Store::file_for( $slug );
		if ( ! $file ) {
			return 'no_plugin';
		}
		$list = get_site_option( 'auto_update_plugins', array() );
		$list = is_array( $list ) ? $list : array();
		if ( in_array( $file, $list, true ) ) {
			return 'already';
		}
		$list[] = $file;
		update_site_option( 'auto_update_plugins', $list );
		return 'enabled';
	}

	/** Owner toggle from the watch list. Returns the auto-update result when one was applied, else ''. */
	public static function owner_set( $slug, $on ) {
		$was = self::is_monitored( $slug );
		$s   = self::all();
		if ( $on ) {
			$s['monitored'][ $slug ] = true;
		} else {
			unset( $s['monitored'][ $slug ] );
		}
		self::save( $s );
		$state = array(
			'status' => $on ? 'on' : 'off',
			'by'     => 'owner',
		);
		$auto  = '';
		if ( $on && ! $was && ! empty( $s['auto_update'] ) ) {
			$auto                 = self::ensure_auto_update( $slug );
			$state['auto_update'] = $auto;
		}
		self::set_state( $slug, $state );
		return $auto;
	}

	public static function init() {
		add_action( 'deactivated_plugin', array( __CLASS__, 'on_deactivated_plugin' ), 10, 2 );
		add_action( 'phum_tick', array( __CLASS__, 'sync_inactive' ), 5 );
		add_action( 'init', array( __CLASS__, 'ensure_schedule' ), 20 );
	}

	/**
	 * Puts the five-minute check back if its scheduled event went missing (for example after a cron clean-up or a
	 * restored database), so checks do not silently stop until the plugin is deactivated and activated again.
	 */
	public static function ensure_schedule() {
		if ( wp_installing() || wp_next_scheduled( 'phum_tick' ) ) {
			return;
		}
		wp_schedule_event( PHUM_Store::now() + 60, 'phum_five_minutes', 'phum_tick' );
	}

	public static function self_file() {
		return plugin_basename( PHUM_FILE );
	}

	public static function current_active_files() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$out = array();
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( is_plugin_active( $file ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $file ) ) ) {
				$out[] = $file;
			}
		}
		return $out;
	}

	/** Takes a plugin off the watch list because it was deactivated. Never touches auto-updates. */
	public static function unwatch_because_inactive( $slug, $source = 'hook' ) {
		$slug = (string) $slug;
		if ( '' === $slug || PHUM_Store::slug( self::self_file() ) === $slug || ! self::is_monitored( $slug ) ) {
			return false;
		}
		$s = self::all();
		unset( $s['monitored'][ $slug ] );
		self::save( $s );
		self::set_state(
			$slug,
			array(
				'status' => 'off',
				'by'     => 'deactivate',
				'source' => (string) $source,
			)
		);
		return true;
	}

	public static function on_deactivated_plugin( $plugin, $network_deactivating = false ) {
		$file = plugin_basename( (string) $plugin );
		if ( $file === self::self_file() ) {
			return false;
		}
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! $network_deactivating && is_plugin_active_for_network( $file ) ) {
			return false;
		}
		$slug    = PHUM_Store::slug( $file );
		$watched = self::is_monitored( $slug );
		$did     = self::unwatch_because_inactive( $slug, $network_deactivating ? 'hook_network' : 'hook' );
		PHUM_Deactivations::record( $file, (bool) $network_deactivating, $watched, (bool) $did );
		$cur = get_option( self::ACTIVE, '__phum_none__' );
		if ( is_array( $cur ) ) {
			PHUM_Store::set( self::ACTIVE, array_values( array_diff( $cur, array( $file ) ) ) );
		}
		return $did;
	}

	/** Backup path on the five-minute check: unwatch a plugin that was active last time and is inactive now. */
	public static function sync_inactive() {
		$now  = self::current_active_files();
		$prev = get_option( self::ACTIVE, '__phum_none__' );
		if ( '__phum_none__' === $prev ) {
			PHUM_Store::set( self::ACTIVE, $now );
			return 'baseline';
		}
		$self = self::self_file();
		foreach ( is_array( $prev ) ? $prev : array() as $file ) {
			if ( $file === $self || in_array( $file, $now, true ) ) {
				continue;
			}
			self::unwatch_because_inactive( PHUM_Store::slug( $file ), 'tick' );
		}
		PHUM_Store::set( self::ACTIVE, $now );
		return 'checked';
	}
}

add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['phum_five_minutes'] = array(
			'interval' => 300,
			'display'  => 'Every 5 minutes (ParsonsHosting Update Monitor)',
		);
		return $s;
	}
);
