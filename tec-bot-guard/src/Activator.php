<?php
/**
 * Activation and deactivation hooks.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Activator
 *
 * Handles plugin activation and deactivation. On activation it installs the
 * `advanced-cache.php` drop-in and the mu-plugin (the deepest protection
 * layers). On deactivation it removes them.
 */
class Activator {

	/**
	 * The drop-in filename in wp-content/.
	 *
	 * @var string
	 */
	const DROPIN_FILENAME = 'advanced-cache.php';

	/**
	 * The mu-plugin filename in wp-content/mu-plugins/.
	 *
	 * @var string
	 */
	const MUPLUGIN_FILENAME = 'tec-bot-guard-mu.php';

	/**
	 * Run on plugin activation.
	 *
	 * @return void
	 */
	public static function activate() {
		// Persist default options so the mu-plugin (which reads the raw option
		// from the DB) has the protected patterns and settings available even
		// before the user visits the settings page.
		if ( false === get_option( Settings::OPTION_NAME, false ) ) {
			add_option( Settings::OPTION_NAME, Settings::defaults() );
		}

		self::install_dropin();
		self::install_muplugin();
		Cache::write_config();

		// Flush any stale entries (e.g. pages cached before a drop-in upgrade
		// that may contain admin-bar markup for logged-in users).
		Cache::flush();
	}

	/**
	 * Run on plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		self::remove_dropin();
		self::remove_muplugin();
		Cache::delete_config();
		Cache::flush();
	}

	/**
	 * Install the advanced-cache.php drop-in.
	 *
	 * @return bool True on success.
	 */
	public static function install_dropin() {
		$wp_content = self::wp_content_dir();
		if ( ! $wp_content ) {
			return false;
		}

		$target = $wp_content . '/' . self::DROPIN_FILENAME;

		// Don't overwrite an existing drop-in from another plugin.
		if ( file_exists( $target ) && ! self::is_ours( $target ) ) {
			return false;
		}

		$source = TEC_BOT_GUARD_DIR . '/dropin/advanced-cache.php';
		if ( ! file_exists( $source ) ) {
			return false;
		}

		$ok = @copy( $source, $target );
		if ( $ok ) {
			// Ensure WP_CACHE is defined so the drop-in is loaded.
			self::ensure_wp_cache_constant();
		}

		return $ok;
	}

	/**
	 * Remove the advanced-cache.php drop-in if it is ours.
	 *
	 * @return bool True on success.
	 */
	public static function remove_dropin() {
		$wp_content = self::wp_content_dir();
		if ( ! $wp_content ) {
			return false;
		}

		$target = $wp_content . '/' . self::DROPIN_FILENAME;
		if ( file_exists( $target ) && self::is_ours( $target ) ) {
			return @unlink( $target );
		}

		return false;
	}

	/**
	 * Install the mu-plugin.
	 *
	 * @return bool True on success.
	 */
	public static function install_muplugin() {
		$wp_content = self::wp_content_dir();
		if ( ! $wp_content ) {
			return false;
		}

		$mu_dir = $wp_content . '/mu-plugins';
		if ( ! is_dir( $mu_dir ) ) {
			wp_mkdir_p( $mu_dir );
		}

		$target = $mu_dir . '/' . self::MUPLUGIN_FILENAME;
		$source = TEC_BOT_GUARD_DIR . '/mu-plugin/tec-bot-guard-mu.php';

		if ( ! file_exists( $source ) ) {
			return false;
		}

		return @copy( $source, $target );
	}

	/**
	 * Remove the mu-plugin.
	 *
	 * @return bool True on success.
	 */
	public static function remove_muplugin() {
		$wp_content = self::wp_content_dir();
		if ( ! $wp_content ) {
			return false;
		}

		$target = $wp_content . '/mu-plugins/' . self::MUPLUGIN_FILENAME;
		if ( file_exists( $target ) ) {
			return @unlink( $target );
		}

		return false;
	}

	/**
	 * Get the wp-content directory path.
	 *
	 * @return string|false
	 */
	private static function wp_content_dir() {
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			return WP_CONTENT_DIR;
		}

		if ( function_exists( 'WP_CONTENT_DIR' ) ) {
			return WP_CONTENT_DIR();
		}

		// Fallback: derive from ABSPATH.
		if ( defined( 'ABSPATH' ) ) {
			return rtrim( ABSPATH, '/' ) . '/wp-content';
		}

		return false;
	}

	/**
	 * Check whether a drop-in file is ours (contains our marker).
	 *
	 * @param string $file Absolute path to the file.
	 *
	 * @return bool
	 */
	private static function is_ours( $file ) {
		$contents = @file_get_contents( $file );
		return false !== strpos( (string) $contents, 'TEC_BOT_GUARD_DROPIN' );
	}

	/**
	 * Ensure the WP_CACHE constant is defined in wp-config.php.
	 *
	 * This is best-effort: if we cannot safely edit wp-config.php we skip it
	 * and log a notice. The drop-in still works if WP_CACHE is defined by
	 * other means (e.g. another caching plugin).
	 *
	 * @return void
	 */
	private static function ensure_wp_cache_constant() {
		if ( defined( 'WP_CACHE' ) ) {
			return;
		}

		$config_path = ABSPATH . 'wp-config.php';
		if ( ! file_exists( $config_path ) || ! is_writable( $config_path ) ) {
			return;
		}

		$contents = file_get_contents( $config_path );
		if ( false === $contents || false !== strpos( $contents, "define( 'WP_CACHE'" ) ) {
			return;
		}

		// Insert the constant before the "stop editing" marker if present.
		$marker = "/* That's all, stop editing! Happy publishing. */";
		if ( false !== strpos( $contents, $marker ) ) {
			$contents = str_replace(
				$marker,
				"define( 'WP_CACHE', true );\n\n" . $marker,
				$contents
			);
		} else {
			$contents .= "\n\ndefine( 'WP_CACHE', true );\n";
		}

		@file_put_contents( $config_path, $contents );
	}
}
