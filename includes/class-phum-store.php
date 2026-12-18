<?php
/** Tiny option store. Everything is stored with autoload off. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PHUM_Store {
	public static function get( $key, $default = array() ) {
		$v = get_option( $key, null );
		return null === $v ? $default : $v;
	}

	public static function set( $key, $value ) {
		if ( '__phum_none__' === get_option( $key, '__phum_none__' ) ) {
			add_option( $key, $value, '', false );
			return;
		}
		update_option( $key, $value, false );
	}

	/** Plugin file ("akismet/akismet.php") to slug ("akismet"). Single-file plugins use the file name. */
	public static function slug( $plugin_file ) {
		$plugin_file = (string) $plugin_file;
		$dir         = dirname( $plugin_file );
		return ( '.' === $dir || '' === $dir ) ? basename( $plugin_file, '.php' ) : $dir;
	}

	/** Slug to plugin file, using the installed plugin list. */
	public static function file_for( $slug ) {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( array_keys( get_plugins() ) as $file ) {
			if ( self::slug( $file ) === $slug ) {
				return $file;
			}
		}
		return null;
	}

	public static function now() {
		return (int) apply_filters( 'phum_now', time() );
	}
}
