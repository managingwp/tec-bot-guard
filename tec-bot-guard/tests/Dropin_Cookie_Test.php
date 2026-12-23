<?php
/**
 * Tests for the drop-in's logged-in cookie check.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;

/**
 * Class Dropin_Cookie_Test
 *
 * Includes the self-contained drop-in in test mode (TEC_BOT_GUARD_DROPIN_TEST
 * skips the request-time main logic) and exercises tec_bot_guard_is_logged_in().
 */
class Dropin_Cookie_Test extends TestCase {

	/**
	 * Include the drop-in once, in test mode.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		if ( ! defined( 'TEC_BOT_GUARD_DROPIN_TEST' ) ) {
			define( 'TEC_BOT_GUARD_DROPIN_TEST', true );
		}
		require_once dirname( __DIR__ ) . '/dropin/advanced-cache.php';
	}

	/**
	 * Reset $_COOKIE between tests.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$_COOKIE = [];
	}

	/**
	 * Test that a WordPress auth cookie marks the request as logged in.
	 *
	 * @return void
	 */
	public function test_wordpress_logged_in_cookie() {
		$_COOKIE['wordpress_logged_in_abcdef1234567890'] = 'admin|1|abcdef|xyz';
		$this->assertTrue( tec_bot_guard_is_logged_in() );
	}

	/**
	 * Test that the wp-postpass cookie marks the request as logged in.
	 *
	 * @return void
	 */
	public function test_wp_postpass_cookie() {
		$_COOKIE['wp-postpass'] = 'hashed-password';
		$this->assertTrue( tec_bot_guard_is_logged_in() );
	}

	/**
	 * Test that no cookies means not logged in.
	 *
	 * @return void
	 */
	public function test_no_cookies() {
		$this->assertFalse( tec_bot_guard_is_logged_in() );
	}

	/**
	 * Test that unrelated cookies do not mark the request as logged in.
	 *
	 * @return void
	 */
	public function test_unrelated_cookies() {
		$_COOKIE['wp-settings-1']      = 'libraryContent=browse';
		$_COOKIE['comment_author_abc'] = 'Some Visitor';
		$_COOKIE['wordpress_test_cookie'] = 'WP Cookie check';
		$this->assertFalse( tec_bot_guard_is_logged_in() );
	}

	/**
	 * Test that a cookie merely containing the prefix is not enough.
	 *
	 * @return void
	 */
	public function test_prefix_is_not_substring() {
		$_COOKIE['mywordpress_logged_in_thing'] = 'x';
		$this->assertFalse( tec_bot_guard_is_logged_in() );
	}
}