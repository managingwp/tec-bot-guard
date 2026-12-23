<?php
/**
 * File-based page cache for the advanced-cache.php drop-in.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Cache
 *
 * Manages the file-based page cache used by the advanced-cache.php drop-in.
 * The drop-in runs before WordPress core loads, so it cannot use WP functions.
 * Instead, the plugin writes a self-contained config file that the drop-in
 * reads, and the cache is stored as plain files on disk.
 */
class Cache {

	/**
	 * The cache directory name (relative to wp-content).
	 *
	 * @var string
	 */
	const CACHE_DIR_NAME = 'tec-bot-guard-cache';

	/**
	 * The config filename inside the cache directory.
	 *
	 * @var string
	 */
	const CONFIG_FILENAME = 'config.php';

	/**
	 * Get the absolute path to the cache directory.
	 *
	 * @return string
	 */
	public static function cache_dir() {
		$wp_content = self::wp_content_dir();

		return $wp_content . '/' . self::CACHE_DIR_NAME;
	}

	/**
	 * Get the absolute path to the config file.
	 *
	 * @return string
	 */
	public static function config_path() {
		return self::cache_dir() . '/' . self::CONFIG_FILENAME;
	}

	/**
	 * Write the config file that the drop-in reads.
	 *
	 * Called on activation and whenever settings change.
	 *
	 * @return bool True on success.
	 */
	public static function write_config() {
		$dir = self::cache_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}

		// Ensure the cache directory is writable by the web server. The
		// drop-in's output-buffer callback runs as the web server user, so it
		// must be able to write page files here.
		@chmod( $dir, 0755 );

		if ( ! is_writable( $dir ) ) {
			return false;
		}

		$options = Settings::get_options();

		$config = [
			'enabled'            => (bool) $options['enabled'] && (bool) $options['enable_cache'],
			'cache_ttl'          => (int) $options['cache_ttl'],
			'protected_patterns' => array_values( array_filter( array_map( 'trim', explode( "\n", $options['protected_patterns'] ) ) ) ),
			'cache_dir'          => self::cache_dir(),
			// Date window (canonical window).
			'date_window_enabled'  => (bool) $options['date_window_enabled'],
			'window_months'        => (int) $options['window_months'],
			'date_window_scope'    => (string) $options['date_window_scope'],
			'date_window_layers'   => array_values( (array) $options['date_window_layers'] ),
			'bot_ua_list'          => array_values( array_filter( array_map( 'trim', explode( "\n", $options['bot_ua_list'] ) ) ) ),
			// Cache headers on rejects.
			'cache_headers'        => (bool) $options['cache_headers'],
			// Cache hints on cached pages.
			'cache_meta_tags'      => (bool) $options['cache_meta_tags'],
			'cache_hit_headers'    => (bool) $options['cache_hit_headers'],
			'timezone_string'      => self::timezone_string(),
			// Request logging (resolved dir so the self-contained drop-in
			// never re-resolves paths; false = inactive).
			'logging_enabled'      => (bool) $options['logging_enabled'],
			'log_dir'              => Logger::log_dir(),
			'log_max_size'         => (int) $options['log_max_size'],
		];

		$php = "<?php\n/**\n * TEC Bot Guard cache config (auto-generated). Do not edit.\n */\nreturn " . var_export( $config, true ) . ";\n";

		return (bool) @file_put_contents( self::config_path(), $php );
	}

	/**
	 * Get the site timezone string for the self-contained drop-in.
	 *
	 * @return string
	 */
	private static function timezone_string() {
		if ( function_exists( 'wp_timezone_string' ) ) {
			return wp_timezone_string();
		}

		$tz = get_option( 'timezone_string' );
		if ( $tz ) {
			return $tz;
		}

		$offset = (float) get_option( 'gmt_offset', 0 );
		$hours  = (int) floor( $offset );
		$mins   = (int) round( 60 * ( $offset - $hours ) );

		return sprintf( '%+03d:%02d', $hours, $mins );
	}

	/**
	 * Delete the config file.
	 *
	 * Called on deactivation.
	 *
	 * @return void
	 */
	public static function delete_config() {
		if ( file_exists( self::config_path() ) ) {
			@unlink( self::config_path() );
		}
	}

	/**
	 * Flush the entire page cache.
	 *
	 * @return void
	 */
	public static function flush() {
		$dir = self::cache_dir();
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$files = glob( $dir . '/page-*.html' );
		if ( is_array( $files ) ) {
			foreach ( $files as $file ) {
				@unlink( $file );
			}
		}
	}

	/**
	 * Get page cache statistics.
	 *
	 * Counts the same `page-*.html` files flush() removes, so the settings
	 * page can show live stats and the flush notice can report what was
	 * cleared.
	 *
	 * @return array{files:int, bytes:int} File count and total size in bytes.
	 */
	public static function stats() {
		$dir = self::cache_dir();
		if ( ! is_dir( $dir ) ) {
			return [ 'files' => 0, 'bytes' => 0 ];
		}

		$files = glob( $dir . '/page-*.html' );
		if ( ! is_array( $files ) ) {
			return [ 'files' => 0, 'bytes' => 0 ];
		}

		$bytes = 0;
		foreach ( $files as $file ) {
			$size = @filesize( $file );
			if ( false !== $size ) {
				$bytes += $size;
			}
		}

		return [ 'files' => count( $files ), 'bytes' => $bytes ];
	}

	/**
	 * Get the wp-content directory path.
	 *
	 * @return string
	 */
	private static function wp_content_dir() {
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			return WP_CONTENT_DIR;
		}

		if ( function_exists( 'WP_CONTENT_DIR' ) ) {
			return WP_CONTENT_DIR();
		}

		if ( defined( 'ABSPATH' ) ) {
			return rtrim( ABSPATH, '/' ) . '/wp-content';
		}

		return '';
	}
}
