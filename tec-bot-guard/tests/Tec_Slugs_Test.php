<?php
/**
 * Tests for the TEC slug detection helper.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Tec_Slugs;

// --- WordPress function stubs used by Tec_Slugs. Guarded with
// function_exists so they never clash with the bootstrap stubs. ---

if ( ! function_exists( 'tribe_get_option' ) ) {
	function tribe_get_option( $key, $default = false ) {
		global $tec_bot_guard_test_tec_options;
		if ( isset( $tec_bot_guard_test_tec_options[ $key ] ) ) {
			return $tec_bot_guard_test_tec_options[ $key ];
		}
		return $default;
	}
}

/**
 * Class Tec_Slugs_Test
 */
class Tec_Slugs_Test extends TestCase {

	/**
	 * Reset the TEC options global before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		global $tec_bot_guard_test_tec_options;
		$tec_bot_guard_test_tec_options = [];
	}

	/**
	 * Test that the defaults are returned when TEC has no custom slugs.
	 *
	 * @return void
	 */
	public function test_defaults_when_options_unset() {
		$this->assertSame( 'events', Tec_Slugs::events_slug() );
		$this->assertSame( 'event', Tec_Slugs::single_event_slug() );
	}

	/**
	 * Test that custom slugs are returned.
	 *
	 * @return void
	 */
	public function test_custom_slugs() {
		global $tec_bot_guard_test_tec_options;
		$tec_bot_guard_test_tec_options = [
			'eventsSlug'       => 'calendar',
			'singleEventSlug'  => 'event',
		];

		$this->assertSame( 'calendar', Tec_Slugs::events_slug() );
		$this->assertSame( 'event', Tec_Slugs::single_event_slug() );
	}

	/**
	 * Test that empty or whitespace values fall back to the defaults.
	 *
	 * @return void
	 */
	public function test_empty_values_fall_back_to_defaults() {
		global $tec_bot_guard_test_tec_options;
		$tec_bot_guard_test_tec_options = [
			'eventsSlug'       => '   ',
			'singleEventSlug'  => '',
		];

		$this->assertSame( 'events', Tec_Slugs::events_slug() );
		$this->assertSame( 'event', Tec_Slugs::single_event_slug() );
	}

	/**
	 * Test that non-slug input is sanitized.
	 *
	 * @return void
	 */
	public function test_non_slug_input_is_sanitized() {
		global $tec_bot_guard_test_tec_options;
		$tec_bot_guard_test_tec_options = [
			'eventsSlug'       => 'My Events!',
			'singleEventSlug'  => 'Event_List',
		];

		$this->assertSame( 'my-events', Tec_Slugs::events_slug() );
		// WP's sanitize_title keeps underscores (only spaces/periods become hyphens).
		$this->assertSame( 'event_list', Tec_Slugs::single_event_slug() );
	}
}