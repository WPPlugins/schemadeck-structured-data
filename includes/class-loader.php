<?php
/**
 * Lightweight class loader.
 *
 * @package BeAlpha\SchemaDeck
 */

namespace BeAlpha\SchemaDeck;

defined( 'ABSPATH' ) || exit;

final class Loader {
	/**
	 * Registers the autoloader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Loads SchemaDeck classes.
	 *
	 * @param string $class_name Fully qualified class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative   = substr( $class_name, strlen( $prefix ) );
		$parts      = explode( '\\', $relative );
		$class_name = array_pop( $parts );
		$path       = SCHEMADECK_PATH . 'includes/';

		if ( $parts ) {
			$path .= strtolower( implode( '/', $parts ) ) . '/';
		}

		$file = $path . 'class-' . strtolower( str_replace( '_', '-', $class_name ) ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
