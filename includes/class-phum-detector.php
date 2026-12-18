<?php
/**
 * Update failure detection inside WordPress (F1-F6). An outside check of the site (F7) is only done by the optional
 * ParsonsHosting site-down service, and only when the owner has turned it on (PHUM_Service::send_watch()).
 *
 * An attempt is recorded when the upgrader starts on a monitored plugin, or when the
 * installed version changes without one (e.g. WP Toolkit applying a Smart Update result).
 * Every attempt gets a post-update check about 2 minutes later.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Detector {
	const ATTEMPTS = 'phum_attempts';
	const VERSIONS = 'phum_versions';
	const STUCK    = 600;  // F6: no completion after 10 minutes
	const CHECK_IN = 120;  // post-update check delay

	public static function init() {
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'on_pre_download' ), 1, 4 );
		add_filter( 'upgrader_pre_download', array( __CLASS__, 'after_pre_download' ), PHP_INT_MAX, 4 );
		add_filter( 'upgrader_install_package_result', array( __CLASS__, 'on_install_result' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_complete' ), 10, 2 );
		add_action( 'automatic_updates_complete', array( __CLASS__, 'on_auto_complete' ), 10, 1 );
		add_action( 'phum_post_check', array( __CLASS__, 'post_check' ), 10, 1 );
		add_action( 'phum_tick', array( __CLASS__, 'tick' ), 10 );
	}

	private static function plugin_from_extra( $hook_extra ) {
		return ( is_array( $hook_extra ) && ! empty( $hook_extra['plugin'] ) ) ? (string) $hook_extra['plugin'] : null;
	}

	private static function installed_version( $file ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
		$all = get_plugins();
		return isset( $all[ $file ]['Version'] ) ? (string) $all[ $file ]['Version'] : '';
	}

	private static function target_version( $file ) {
		$t = get_site_transient( 'update_plugins' );
		return ( is_object( $t ) && isset( $t->response[ $file ]->new_version ) ) ? (string) $t->response[ $file ]->new_version : '';
	}

	public static function attempts() {
		return PHUM_Store::get( self::ATTEMPTS, array() );
	}

	private static function save_attempts( array $a ) {
		PHUM_Store::set( self::ATTEMPTS, $a );
	}

	/** Record the start of an update. Public for tests. */
	public static function start_attempt( $file, $source = 'upgrader' ) {
		$slug = PHUM_Store::slug( $file );
		if ( ! PHUM_Settings::is_monitored( $slug ) ) {
			return null;
		}
		$a = self::attempts();
		if ( isset( $a[ $slug ] ) && empty( $a[ $slug ]['done'] ) && PHUM_Store::now() - $a[ $slug ]['t'] < self::STUCK ) {
			return $a[ $slug ];
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$a[ $slug ] = array(
			'file'       => $file,
			'from'       => self::installed_version( $file ),
			'to'         => self::target_version( $file ),
			'was_active' => is_plugin_active( $file ) || is_plugin_active_for_network( $file ),
			't'          => PHUM_Store::now(),
			'done'       => false,
			'source'     => $source,
			'codes'      => array(),
			'detail'     => array(),
			'baseline'   => PHUM_Health::quick_ok(),
		);
		self::save_attempts( $a );
		// Optional site-down service only: ask ParsonsHosting to check the site from outside after this update. Does nothing
		// unless the owner allowed contact with ParsonsHosting, connected a site key, and the service is active.
		PHUM_Service::send_watch( $slug, $a[ $slug ]['from'], $a[ $slug ]['to'] );
		return $a[ $slug ];
	}

	/** Add a failure code to the open attempt (creates one if needed). */
	public static function flag( $file, $code, $detail = '' ) {
		$slug = PHUM_Store::slug( $file );
		if ( ! PHUM_Settings::is_monitored( $slug ) ) {
			return;
		}
		$a = self::attempts();
		if ( empty( $a[ $slug ] ) || ! empty( $a[ $slug ]['reported'] ) ) {
			self::start_attempt( $file, 'flag' );
			$a = self::attempts();
		}
		if ( ! in_array( $code, $a[ $slug ]['codes'], true ) ) {
			$a[ $slug ]['codes'][] = $code;
		}
		if ( '' !== $detail ) {
			$a[ $slug ]['detail'][] = substr( self::clean_detail( $detail ), 0, 300 );
		}
		self::save_attempts( $a );
	}

	/** Removes server file paths from a reason text (shown in the log and, if connected, sent to the service). */
	public static function clean_detail( $text ) {
		$text  = wp_strip_all_tags( (string) $text );
		$roots = array_filter( array( defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : '', defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '', untrailingslashit( ABSPATH ) ) );
		foreach ( $roots as $r ) {
			$text = str_replace( array( wp_normalize_path( $r ), $r ), '', $text );
		}
		// Any other absolute path (any file type, folder or Windows path): keep the last name only. Web addresses are left alone.
		$urls = array();
		$text = preg_replace_callback(
			'#\b[a-z][a-z0-9+.\-]*://[^\s"\'<>]+#i',
			function ( $m ) use ( &$urls ) {
				$urls[] = $m[0];
				return "\x01" . ( count( $urls ) - 1 ) . "\x01";
			},
			$text
		);
		$text = preg_replace( '#[\\\\/]+(?=\s|$)#', '', (string) $text ); // trailing slash of a folder path
		$text = preg_replace( '#(?<![\w.\-:/\\\\])(?:[A-Za-z]:)?[\\\\/](?:[^\s"\'<>\\\\/]+[\\\\/])+([^\s"\'<>\\\\/]*)#', '$1', (string) $text );
		$text = preg_replace_callback(
			'/\x01(\d+)\x01/',
			function ( $m ) use ( $urls ) {
				return $urls[ (int) $m[1] ];
			},
			(string) $text
		);
		return trim( (string) $text );
	}

	public static function on_pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		$file = self::plugin_from_extra( $hook_extra );
		if ( $file ) {
			self::start_attempt( $file );
		}
		return $reply;
	}

	public static function after_pre_download( $reply, $package, $upgrader = null, $hook_extra = array() ) {
		$file = self::plugin_from_extra( $hook_extra );
		if ( $file && is_wp_error( $reply ) ) {
			self::flag( $file, 'F1', $reply->get_error_message() );
		}
		return $reply;
	}

	public static function on_install_result( $result, $hook_extra ) {
		$file = self::plugin_from_extra( $hook_extra );
		if ( $file && is_wp_error( $result ) ) {
			self::flag( $file, 'F1', $result->get_error_message() );
		}
		return $result;
	}

	public static function on_complete( $upgrader, $extra ) {
		if ( ! is_array( $extra ) || ( isset( $extra['type'] ) && 'plugin' !== $extra['type'] ) ) {
			return;
		}
		$files = isset( $extra['plugins'] ) ? (array) $extra['plugins'] : ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() );
		$a     = self::attempts();
		foreach ( $files as $file ) {
			$slug = PHUM_Store::slug( $file );
			if ( isset( $a[ $slug ] ) && empty( $a[ $slug ]['done'] ) ) {
				$a[ $slug ]['done']    = true;
				$a[ $slug ]['done_at'] = PHUM_Store::now();
				self::schedule_check( $slug );
			}
		}
		self::save_attempts( $a );
	}

	/** F2: WordPress 6.6+ auto-update failed or rolled back. */
	public static function on_auto_complete( $results ) {
		if ( empty( $results['plugin'] ) || ! is_array( $results['plugin'] ) ) {
			return;
		}
		foreach ( $results['plugin'] as $r ) {
			$file = isset( $r->item->plugin ) ? $r->item->plugin : null;
			$res  = isset( $r->result ) ? $r->result : null;
			// WordPress reports success as true. An error, false or nothing at all means it did not finish.
			if ( $file && true !== $res && ! ( is_array( $res ) && $res ) ) {
				self::flag( $file, 'F2', is_wp_error( $res ) ? $res->get_error_code() . ': ' . $res->get_error_message() : 'WordPress did not finish the auto-update.' );
				$a    = self::attempts();
				$slug = PHUM_Store::slug( $file );
				if ( isset( $a[ $slug ] ) ) {
					$a[ $slug ]['done'] = true;
					self::save_attempts( $a );
					self::schedule_check( $slug );
				}
			}
		}
	}

	private static function schedule_check( $slug ) {
		$delay = (int) apply_filters( 'phum_post_check_delay', self::CHECK_IN );
		if ( ! wp_next_scheduled( 'phum_post_check', array( $slug ) ) ) {
			wp_schedule_single_event( PHUM_Store::now() + $delay, 'phum_post_check', array( $slug ) );
		}
		PHUM_Health::schedule_probes();
	}

	/** Runs ~2 minutes after an update finished. Decides F3/F4/F5 and queues one report. */
	public static function post_check( $slug ) {
		$a = self::attempts();
		if ( empty( $a[ $slug ] ) || ! empty( $a[ $slug ]['reported'] ) ) {
			return;
		}
		$at   = $a[ $slug ];
		$file = $at['file'];
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$now_v = self::installed_version( $file );
		if ( '' === $at['to'] && $now_v !== $at['from'] ) {
			$at['to'] = $now_v;
		}
		// F1 (fallback): WordPress ran the update but the plugin is still on the old version. This catches
		// failures that never reach our install hooks, such as a package that cannot be unpacked.
		if ( '' !== $at['to'] && '' !== $now_v && $now_v === $at['from'] && $at['to'] !== $at['from'] && ! array_intersect( $at['codes'], array( 'F1', 'F2', 'F6' ) ) ) {
			$at['codes'][]  = 'F1';
			$at['detail'][] = sprintf( 'The plugin is still on version %s; the update to %s was not installed.', $at['from'], $at['to'] );
		}
		// F3: was on, now off (and the file still exists).
		if ( $at['was_active'] && '' !== $now_v && ! is_plugin_active( $file ) && ! is_plugin_active_for_network( $file ) ) {
			$at['codes'][] = 'F3';
		}
		// F4: recorded fatal from inside this plugin, or WordPress paused it (recovery mode).
		$fatals = PHUM_Store::get( PHUM_Fatal_Watch::OPT, array() );
		if ( isset( $fatals[ $slug ] ) && $fatals[ $slug ]['t'] >= $at['t'] - 5 ) {
			$at['codes'][]  = 'F4';
			$at['detail'][] = substr( self::clean_detail( $fatals[ $slug ]['message'] ), 0, 300 ) . ' (' . $fatals[ $slug ]['file'] . ':' . $fatals[ $slug ]['line'] . ')';
		}
		if ( isset( $fatals[ $slug ] ) ) {
			unset( $fatals[ $slug ] );
			PHUM_Store::set( PHUM_Fatal_Watch::OPT, $fatals );
		}
		if ( function_exists( 'wp_paused_plugins' ) ) {
			$paused = wp_paused_plugins()->get_all();
			if ( isset( $paused[ $slug ] ) ) {
				$at['codes'][] = 'F4';
			}
		}
		// F5: two failed probes in a row after the update.
		$h = PHUM_Health::verdict( $at['t'] );
		if ( 'fail' === $h['result'] ) {
			$at['codes'][] = 'F5';
			if ( empty( $at['baseline'] ) ) {
				$at['detail'][] = 'The site was already not loading properly before this update started.';
			}
			$at['detail'] = array_merge( $at['detail'], array_map( array( __CLASS__, 'clean_detail' ), $h['detail'] ) );
		}
		$at['codes']    = array_values( array_unique( $at['codes'] ) );
		$at['reported'] = true;
		$a[ $slug ]     = $at;
		self::save_attempts( $a );
		if ( $at['codes'] ) {
			PHUM_Reporter::queue(
				array(
					'kind'   => 'update_failed',
					'slug'   => $slug,
					'from'   => $at['from'],
					'to'     => $at['to'],
					'codes'  => $at['codes'],
					'detail' => $at['detail'],
				)
			);
		}
	}

	/** Every 5 minutes: F6 (stuck), unseen version changes, heartbeat, tidy-up. */
	public static function tick() {
		$now = PHUM_Store::now();
		$a   = self::attempts();
		foreach ( $a as $slug => $at ) {
			if ( empty( $at['done'] ) && $now - $at['t'] >= self::STUCK ) {
				$v                  = self::installed_version( $at['file'] );
				$a[ $slug ]['done'] = true;
				if ( $v === $at['from'] ) {
					$a[ $slug ]['codes'][] = 'F6';
				}
				self::save_attempts( $a );
				self::post_check( $slug );
				$a = self::attempts();
			} elseif ( ! empty( $at['reported'] ) && $now - $at['t'] > 7 * DAY_IN_SECONDS ) {
				unset( $a[ $slug ] );
				self::save_attempts( $a );
			}
		}
		self::watch_versions();
		PHUM_Store::set(
			'phum_heartbeat',
			array(
				't' => $now,
				'v' => PHUM_VERSION,
			)
		);
	}

	/** A monitored plugin's version changed with no upgrader run we saw: check it too. */
	public static function watch_versions() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		wp_clean_plugins_cache( false );
		$seen = PHUM_Store::get( self::VERSIONS, array() );
		$cur  = array();
		$a    = self::attempts();
		foreach ( get_plugins() as $file => $p ) {
			$slug = PHUM_Store::slug( $file );
			if ( ! PHUM_Settings::is_monitored( $slug ) ) {
				continue;
			}
			$cur[ $slug ] = (string) $p['Version'];
			if ( isset( $seen[ $slug ] ) && $seen[ $slug ] !== $cur[ $slug ] && ( empty( $a[ $slug ] ) || $a[ $slug ]['t'] < PHUM_Store::now() - self::STUCK ) ) {
				$a[ $slug ] = array(
					'file'       => $file,
					'from'       => $seen[ $slug ],
					'to'         => $cur[ $slug ],
					'was_active' => is_plugin_active( $file ),
					't'          => PHUM_Store::now(),
					'done'       => true,
					'source'     => 'observed',
					'codes'      => array(),
					'detail'     => array(),
					'baseline'   => true,
				);
				self::save_attempts( $a );
				self::schedule_check( $slug );
			}
		}
		PHUM_Store::set( self::VERSIONS, $cur );
	}
}
