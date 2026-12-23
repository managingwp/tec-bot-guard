<?php
/**
 * Tests for the Settings sanitizer (date-window layer defaults).
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Settings;

// --- WordPress function stubs used by Settings::sanitize(). Guarded with
// function_exists so they never clash with the bootstrap stubs. ---

if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $str ) {
		return trim( (string) $str );
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $path ) {
		return rtrim( (string) $path, '/\\' );
	}
}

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
 * Class Settings_Sanitize_Test
 */
class Settings_Sanitize_Test extends TestCase {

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
	 * Test that an empty layer selection falls back to the mu-plugin.
	 *
	 * @return void
	 */
	public function test_empty_layers_default_to_mu() {
		$settings = new Settings();
		$clean    = $settings->sanitize( [ 'date_window_enabled' => 1 ] );
		$this->assertSame( [ 'mu' ], $clean['date_window_layers'] );
	}

	/**
	 * Test that an explicit layer selection is preserved.
	 *
	 * @return void
	 */
	public function test_explicit_layers_preserved() {
		$settings = new Settings();
		$clean    = $settings->sanitize( [ 'date_window_layers' => [ 'blocker' ] ] );
		$this->assertSame( [ 'blocker' ], $clean['date_window_layers'] );
	}

	/**
	 * Test that invalid layer values fall back to the mu-plugin.
	 *
	 * @return void
	 */
	public function test_invalid_layers_default_to_mu() {
		$settings = new Settings();
		$clean    = $settings->sanitize( [ 'date_window_layers' => [ 'bogus' ] ] );
		$this->assertSame( [ 'mu' ], $clean['date_window_layers'] );
	}

	/**
	 * Test that the cache hint toggles are boolean-cast.
	 *
	 * @return void
	 */
	public function test_cache_hint_toggles_are_boolean() {
		$settings = new Settings();
		$clean    = $settings->sanitize( [ 'cache_meta_tags' => 1, 'cache_hit_headers' => 0 ] );
		$this->assertTrue( $clean['cache_meta_tags'] );
		$this->assertFalse( $clean['cache_hit_headers'] );
	}

	/**
	 * Test that the iCal scope select is validated.
	 *
	 * @return void
	 */
	public function test_ical_scope_sanitization() {
		$settings = new Settings();

		$clean = $settings->sanitize( [ 'ical_scope' => 'off' ] );
		$this->assertSame( 'off', $clean['ical_scope'] );

		$clean = $settings->sanitize( [ 'ical_scope' => 'bots' ] );
		$this->assertSame( 'bots', $clean['ical_scope'] );

		$clean = $settings->sanitize( [ 'ical_scope' => 'all' ] );
		$this->assertSame( 'all', $clean['ical_scope'] );

		// Invalid values fall back to the default ('all').
		$clean = $settings->sanitize( [ 'ical_scope' => 'maybe' ] );
		$this->assertSame( 'all', $clean['ical_scope'] );
	}

	/**
	 * Test that the tag filter mode select is validated.
	 *
	 * @return void
	 */
	public function test_tag_filter_mode_sanitization() {
		$settings = new Settings();

		$clean = $settings->sanitize( [ 'tag_filter_mode' => 'off' ] );
		$this->assertSame( 'off', $clean['tag_filter_mode'] );

		$clean = $settings->sanitize( [ 'tag_filter_mode' => 'form' ] );
		$this->assertSame( 'form', $clean['tag_filter_mode'] );

		$clean = $settings->sanitize( [ 'tag_filter_mode' => 'autocomplete' ] );
		$this->assertSame( 'autocomplete', $clean['tag_filter_mode'] );

		// Invalid values fall back to the default ('off').
		$clean = $settings->sanitize( [ 'tag_filter_mode' => 'maybe' ] );
		$this->assertSame( 'off', $clean['tag_filter_mode'] );
	}

	/**
	 * Test that the default protected patterns use the default events slug
	 * when TEC has no custom slug configured.
	 *
	 * @return void
	 */
	public function test_default_patterns_use_default_events_slug() {
		$patterns = Settings::default_protected_patterns();

		$this->assertStringContainsString( '#/events(/[a-z0-9\-/]*)?(\?|$)#i', $patterns );
		$this->assertStringContainsString( '#[?&]post_type=tribe_events#i', $patterns );
	}

	/**
	 * Test that the default protected patterns use the detected events slug
	 * when TEC has a custom slug configured (e.g. 'calendar').
	 *
	 * @return void
	 */
	public function test_default_patterns_use_detected_events_slug() {
		global $tec_bot_guard_test_tec_options;
		$tec_bot_guard_test_tec_options = [ 'eventsSlug' => 'calendar' ];

		$patterns = Settings::default_protected_patterns();

		$this->assertStringContainsString( '#/calendar(/[a-z0-9\-/]*)?(\?|$)#i', $patterns );
		$this->assertStringNotContainsString( '#/events(', $patterns );
	}
}