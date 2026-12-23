<?php
/**
 * Tests for the drop-in's cache meta tag helper.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;

/**
 * Class Dropin_Meta_Tags_Test
 *
 * Includes the self-contained drop-in in test mode (TEC_BOT_GUARD_DROPIN_TEST
 * skips the request-time main logic) and exercises
 * tec_bot_guard_cache_meta_tags().
 */
class Dropin_Meta_Tags_Test extends TestCase {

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
	 * Test that the meta tags carry the TTL and a GMT Expires date.
	 *
	 * @return void
	 */
	public function test_meta_tags_include_ttl_and_expires() {
		$tags = tec_bot_guard_cache_meta_tags( 3600 );

		$this->assertStringContainsString( '<meta http-equiv="Cache-Control" content="public, max-age=3600" />', $tags );
		$this->assertStringContainsString( '<meta http-equiv="Expires" content="', $tags );
		$this->assertStringContainsString( ' GMT" />', $tags );
	}

	/**
	 * Test that a zero TTL produces no meta tags.
	 *
	 * @return void
	 */
	public function test_zero_ttl_returns_empty() {
		$this->assertSame( '', tec_bot_guard_cache_meta_tags( 0 ) );
	}

	/**
	 * Test that a negative TTL is clamped to zero (no meta tags).
	 *
	 * @return void
	 */
	public function test_negative_ttl_returns_empty() {
		$this->assertSame( '', tec_bot_guard_cache_meta_tags( -5 ) );
	}
}