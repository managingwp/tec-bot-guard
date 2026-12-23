<?php
/**
 * Tests for the top-level admin menu registration and the plugin-list
 * Settings action link.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Settings;

// --- WordPress function stubs used by register_menu() and
// plugin_action_links(). Guarded with function_exists so they never clash
// with the bootstrap stubs or a real WordPress install. ---

if ( ! function_exists( 'add_menu_page' ) ) {
	function add_menu_page( $page_title, $menu_title, $capability, $menu_slug, $callback = '', $icon_url = '', $position = null ) {
		global $tec_bot_guard_test_menu;
		$tec_bot_guard_test_menu = [
			'page_title' => $page_title,
			'menu_title' => $menu_title,
			'capability' => $capability,
			'menu_slug'  => $menu_slug,
			'callback'   => $callback,
			'icon_url'   => $icon_url,
			'position'   => $position,
		];
		return $menu_slug;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return $url;
	}
}

/**
 * Class Settings_Menu_Test
 */
class Settings_Menu_Test extends TestCase {

	/**
	 * Reset the captured menu args before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		global $tec_bot_guard_test_menu;
		$tec_bot_guard_test_menu = null;
	}

	/**
	 * Test that register_menu() registers a top-level page with the
	 * expected slug, icon, and position.
	 *
	 * @return void
	 */
	public function test_register_menu_registers_top_level_page() {
		$settings = new Settings();
		$settings->register_menu();

		global $tec_bot_guard_test_menu;
		$this->assertIsArray( $tec_bot_guard_test_menu );
		$this->assertSame( 'TEC Bot Guard', $tec_bot_guard_test_menu['page_title'] );
		$this->assertSame( 'TEC Bot Guard', $tec_bot_guard_test_menu['menu_title'] );
		$this->assertSame( 'manage_options', $tec_bot_guard_test_menu['capability'] );
		$this->assertSame( 'tec-bot-guard', $tec_bot_guard_test_menu['menu_slug'] );
		$this->assertSame(
			TEC_BOT_GUARD_URL . 'assets/img/tec-bot-guard-icon.png',
			$tec_bot_guard_test_menu['icon_url']
		);
		$this->assertSame( 6.1, $tec_bot_guard_test_menu['position'] );

		// Callback must be [Settings, 'render_page'].
		$this->assertIsArray( $tec_bot_guard_test_menu['callback'] );
		$this->assertInstanceOf( Settings::class, $tec_bot_guard_test_menu['callback'][0] );
		$this->assertSame( 'render_page', $tec_bot_guard_test_menu['callback'][1] );
	}

	/**
	 * Test that plugin_action_links() prepends a Settings link pointing at
	 * the top-level page and keeps the existing links.
	 *
	 * @return void
	 */
	public function test_plugin_action_links_prepends_settings_link() {
		$settings = new Settings();
		$links    = $settings->plugin_action_links(
			[ 'deactivate' => '<a href="plugins.php?action=deactivate">Deactivate</a>' ]
		);

		$this->assertCount( 2, $links );
		$this->assertStringContainsString( 'admin.php?page=tec-bot-guard', $links[0] );
		$this->assertStringContainsString( 'Settings', $links[0] );
		$this->assertStringContainsString( 'Deactivate', $links['deactivate'] );
	}
}