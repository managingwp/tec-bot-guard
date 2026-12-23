<?php
/**
 * PSR-4 autoloader for the TEC Bot Guard plugin.
 *
 * Maps the `TEC_Bot_Guard\` namespace to the `src/` directory.
 *
 * @package TEC_Bot_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'TEC_Bot_Guard\\';

		// Bail if the class is not in our namespace.
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		// Strip the namespace prefix and convert to a file path.
		$relative = substr( $class, strlen( $prefix ) );
		$path     = TEC_BOT_GUARD_DIR . '/src/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}
);
