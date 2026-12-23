<?php
/**
 * Main plugin bootstrap class.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Plugin
 *
 * Central orchestrator for the TEC Bot Guard plugin. Registers the settings
 * page and wires up the various protection layers.
 */
class Plugin {

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * The settings instance.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * The blocker instance.
	 *
	 * @var Blocker
	 */
	private $blocker;

	/**
	 * The cache invalidator instance.
	 *
	 * @var Cache_Invalidator
	 */
	private $cache_invalidator;

	/**
	 * The log viewer instance.
	 *
	 * @var Log_Viewer
	 */
	private $log_viewer;

	/**
	 * The front-end tag filter instance.
	 *
	 * @var Tag_Filter
	 */
	private $tag_filter;

	/**
	 * Get the singleton instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {
		$this->settings          = new Settings();
		$this->blocker           = new Blocker();
		$this->cache_invalidator = new Cache_Invalidator();
		$this->log_viewer        = new Log_Viewer();
		$this->tag_filter        = new Tag_Filter();

		$this->hooks();
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	private function hooks() {
		// Settings page.
		add_action( 'admin_menu', [ $this->settings, 'register_menu' ] );
		add_action( 'admin_init', [ $this->settings, 'register_settings' ] );
		add_action( 'admin_enqueue_scripts', [ $this->settings, 'enqueue_assets' ] );
		add_action( 'admin_enqueue_scripts', [ $this->settings, 'admin_menu_icon_css' ] );

		// Settings link on the Plugins page.
		add_filter( 'plugin_action_links_' . plugin_basename( TEC_BOT_GUARD_FILE ), [ $this->settings, 'plugin_action_links' ] );

		// Bot blocking.
		$this->blocker->hooks();

		// Cache invalidation + config refresh.
		$this->cache_invalidator->hooks();

		// Cache admin UI (flush endpoint, notices).
		$cache_admin = new Cache_Admin();
		$cache_admin->hooks();

		// Log viewer (AJAX + admin-post handlers).
		$this->log_viewer->hooks();

		// Front-end tag filter (Performance tab).
		$this->tag_filter->hooks();

		// WP-CLI commands.
		Cli::register();

		// Load text domain.
		add_action( 'init', [ $this, 'load_textdomain' ] );
	}

	/**
	 * Load the plugin text domain.
	 *
	 * @return void
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'tec-bot-guard', false, dirname( plugin_basename( TEC_BOT_GUARD_FILE ) ) . '/lang' );
	}

	/**
	 * Get the settings instance.
	 *
	 * @return Settings
	 */
	public function settings() {
		return $this->settings;
	}
}
