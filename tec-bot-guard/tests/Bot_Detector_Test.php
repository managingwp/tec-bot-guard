<?php
/**
 * Tests for the Bot_Detector class.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Bot_Detector;
use TEC_Bot_Guard\Settings;

/**
 * Class Bot_Detector_Test
 */
class Bot_Detector_Test extends TestCase {

	/**
	 * Set up test options.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		global $tec_bot_guard_test_options;
		$tec_bot_guard_test_options = [
			'tec_bot_guard_options' => Settings::defaults(),
		];
	}

	/**
	 * Test that a known bot user-agent is detected.
	 *
	 * @return void
	 */
	public function test_detects_googlebot() {
		$detector = new Bot_Detector(
			'/events/list/?tribe-bar-date=2024-04-09',
			'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'
		);

		$this->assertTrue( $detector->is_bot() );
		$this->assertTrue( $detector->is_googlebot() );
	}

	/**
	 * Test that a normal browser is not detected as a bot.
	 *
	 * @return void
	 */
	public function test_does_not_detect_normal_browser() {
		$detector = new Bot_Detector(
			'/events/list/',
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36'
		);

		$this->assertFalse( $detector->is_bot() );
	}

	/**
	 * Test that a protected dynamic URL is detected.
	 *
	 * @return void
	 */
	public function test_detects_protected_url() {
		$detector = new Bot_Detector( '/events/list/?tribe-bar-date=2024-04-09', '' );
		$this->assertTrue( $detector->is_protected_url() );
	}

	/**
	 * Test that the ugly front-page form is detected.
	 *
	 * @return void
	 */
	public function test_detects_ugly_url() {
		$detector = new Bot_Detector(
			'/?post_type=tribe_events&eventDisplay=day&paged=2&eventDate=2025-07-23',
			''
		);
		$this->assertTrue( $detector->is_protected_url() );
	}

	/**
	 * Test that a normal page is not protected.
	 *
	 * @return void
	 */
	public function test_normal_page_not_protected() {
		$detector = new Bot_Detector( '/about-us/', '' );
		$this->assertFalse( $detector->is_protected_url() );
	}

	/**
	 * Test that an iCal export is detected.
	 *
	 * @return void
	 */
	public function test_detects_ical_export() {
		$detector = new Bot_Detector( '/events/list/?outlook-ical=1', '' );
		$this->assertTrue( $detector->is_ical_export() );
	}

	/**
	 * Test that a bot on a protected URL should be blocked.
	 *
	 * @return void
	 */
	public function test_should_block_bot_on_protected_url() {
		$detector = new Bot_Detector(
			'/events/list/?tribe-bar-date=2024-04-09',
			'Mozilla/5.0 (compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)'
		);

		$this->assertTrue( $detector->should_block() );
	}

	/**
	 * Test that a normal browser on a protected URL should NOT be blocked.
	 *
	 * @return void
	 */
	public function test_should_not_block_normal_browser() {
		$detector = new Bot_Detector(
			'/events/list/',
			'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0'
		);

		$this->assertFalse( $detector->should_block() );
	}
}
