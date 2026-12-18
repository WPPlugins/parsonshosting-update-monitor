<?php
/**
 * F4: fatal errors that come from inside a monitored plugin's folder.
 * Registered before anything else so it runs even when a plugin kills the page.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Fatal_Watch {
	const OPT = 'phum_fatals';

	public static function register() {
		register_shutdown_function( array( __CLASS__, 'on_shutdown' ) );
	}

	public static function on_shutdown() {
		$e = error_get_last();
		if ( ! is_array( $e ) ) {
			return;
		}
		self::record_error( $e );
	}

	/** The error message without its stack trace, with server paths removed. */
	public static function first_part( $msg ) {
		$msg = (string) preg_replace( '/\s*Stack trace:.*$/s', '', $msg );
		return class_exists( 'PHUM_Detector' ) ? PHUM_Detector::clean_detail( $msg ) : $msg;
	}

	/** Public for tests. Returns the slug that was recorded, or null. */
	public static function record_error( array $e ) {
		$fatal = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR );
		if ( ! in_array( (int) $e['type'], $fatal, true ) || ! defined( 'WP_PLUGIN_DIR' ) || ! function_exists( 'get_option' ) || ( function_exists( 'phum_hosted_edition_active' ) && phum_hosted_edition_active() ) ) {
			return null;
		}
		$base = wp_normalize_path( trailingslashit( WP_PLUGIN_DIR ) );
		$file = wp_normalize_path( (string) $e['file'] );
		if ( 0 !== strpos( $file, $base ) ) {
			return null;
		}
		$rel  = substr( $file, strlen( $base ) );
		$slug = false !== strpos( $rel, '/' ) ? strstr( $rel, '/', true ) : basename( $rel, '.php' );
		$set  = get_option( 'phum_settings', array() );
		if ( empty( $set['monitored'][ $slug ] ) ) {
			return null;
		}
		try {
			$all = get_option( self::OPT, array() );
			$all = is_array( $all ) ? $all : array();
			// Keep only the first sighting per slug until the detector has looked at it.
			if ( ! isset( $all[ $slug ] ) ) {
				$all[ $slug ] = array(
					't'       => class_exists( 'PHUM_Store' ) ? PHUM_Store::now() : time(),
					'message' => substr( self::first_part( (string) $e['message'] ), 0, 500 ),
					'file'    => $rel,
					'line'    => (int) $e['line'],
				);
				update_option( self::OPT, $all, false );
			}
		} catch ( Throwable $t ) { // phpcs:ignore
			// The database may be gone too; nothing more can be recorded here.
		}
		return $slug;
	}
}
