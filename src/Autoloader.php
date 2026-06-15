<?php
/**
 * Lightweight PSR-4 autoloader.
 *
 * @package BlingWcfm
 */

namespace BlingWcfm;

defined( 'ABSPATH' ) || exit;

final class Autoloader {
	/**
	 * Registers the autoloader.
	 */
	public static function register(): void {
		spl_autoload_register( array( __CLASS__, 'autoload' ) );
	}

	/**
	 * Loads classes in the BlingWcfm namespace.
	 *
	 * @param string $class Class name.
	 */
	public static function autoload( string $class ): void {
		$prefix = __NAMESPACE__ . '\\';

		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative = substr( $class, strlen( $prefix ) );
		$file     = BLING_WCFM_PATH . 'src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}

