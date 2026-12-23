<?php
/**
 * PHPUnit bootstrap for TEC Bot Guard tests.
 *
 * Loads the plugin's autoloader and stubs the WordPress functions the classes
 * depend on, so the unit tests can run without a full WordPress install.
 *
 * @package TEC_Bot_Guard
 */

// Define the plugin constants the autoloader needs.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/../' );
}
if ( ! defined( 'TEC_BOT_GUARD_DIR' ) ) {
	define( 'TEC_BOT_GUARD_DIR', dirname( __DIR__ ) );
}
if ( ! defined( 'TEC_BOT_GUARD_FILE' ) ) {
	define( 'TEC_BOT_GUARD_FILE', TEC_BOT_GUARD_DIR . '/tec-bot-guard.php' );
}
if ( ! defined( 'TEC_BOT_GUARD_URL' ) ) {
	define( 'TEC_BOT_GUARD_URL', 'http://example.test/wp-content/plugins/tec-bot-guard/' );
}

// Load the autoloader.
require_once TEC_BOT_GUARD_DIR . '/src/autoload.php';

// --- Minimal WordPress function stubs used by the classes under test ---

// WordPress time constants.
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
	define( 'HOUR_IN_SECONDS', 60 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 24 * HOUR_IN_SECONDS );
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default = false ) {
		// Allow tests to set options via a global.
		global $tec_bot_guard_test_options;
		if ( isset( $tec_bot_guard_test_options[ $option ] ) ) {
			return $tec_bot_guard_test_options[ $option ];
		}
		return $default;
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	function wp_parse_args( $args, $defaults = [] ) {
		if ( ! is_array( $args ) ) {
			$args = [];
		}
		return array_merge( $defaults, $args );
	}
}

if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone() {
		return new DateTimeZone( 'UTC' );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( (string) $str );
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	function sanitize_title( $title, $context = 'save' ) {
		$title = strtolower( trim( (string) $title ) );
		$title = preg_replace( '/[^a-z0-9\-_]/', '-', $title );
		$title = preg_replace( '/-+/', '-', $title );
		return trim( $title, '-' );
	}
}

if ( ! function_exists( 'wp_mkdir_p' ) ) {
	function wp_mkdir_p( $target ) {
		@mkdir( $target, 0755, true );
		return is_dir( $target );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, $options = 0, $depth = 512 ) {
		return json_encode( $data, $options, $depth );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $tag, $value ) {
		global $tec_bot_guard_test_filters;
		if ( ! empty( $tec_bot_guard_test_filters[ $tag ] ) ) {
			foreach ( $tec_bot_guard_test_filters[ $tag ] as $callback ) {
				$value = call_user_func( $callback, $value );
			}
		}
		return $value;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $callback ) {
		global $tec_bot_guard_test_filters;
		$tec_bot_guard_test_filters[ $tag ][] = $callback;
	}
}
