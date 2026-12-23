<?php
/**
 * Tests for the Settings page render (tabbed layout).
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Settings;

// --- WordPress function stubs used by render_page() and its section
// methods. Guarded with function_exists so they never clash with the
// bootstrap stubs or a real WordPress install. ---

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability, ...$args ) {
		return true;
	}
}

if ( ! function_exists( 'settings_fields' ) ) {
	function settings_fields( $option_group ) {
		echo '<input type="hidden" name="option_page" value="' . esc_attr( $option_group ) . '" />';
		echo '<input type="hidden" name="action" value="update" />';
		echo '<input type="hidden" name="_wpnonce" value="test-nonce" />';
	}
}

if ( ! function_exists( 'submit_button' ) ) {
	function submit_button( $text = null, $type = 'primary', $name = 'submit', $wrap = true, $other_attributes = null ) {
		echo '<p class="submit"><button type="submit" name="' . esc_attr( $name ) . '" class="button button-primary">' . esc_html( $text ? $text : 'Save Changes' ) . '</button></p>';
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

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) {
		echo $text;
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return $url;
	}
}

if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, $display = true ) {
		$result = (string) $checked === (string) $current ? ' checked="checked"' : '';
		if ( $display ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, $display = true ) {
		$result = (string) $selected === (string) $current ? ' selected="selected"' : '';
		if ( $display ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '', $scheme = null ) {
		return 'http://example.test/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '', $scheme = 'admin' ) {
		return 'http://example.test/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $args, $url = '' ) {
		if ( is_array( $args ) ) {
			return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
		}
		$key   = $args;
		$value = func_get_arg( 1 );
		$url   = func_get_arg( 2 );
		return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . rawurlencode( $key ) . '=' . rawurlencode( $value );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $key ) );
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

if ( ! function_exists( 'size_format' ) ) {
	function size_format( $bytes, $decimals = 0 ) {
		$bytes = (int) $bytes;
		if ( $bytes >= 1048576 ) {
			return number_format( $bytes / 1048576, $decimals ) . ' MB';
		}
		if ( $bytes >= 1024 ) {
			return number_format( $bytes / 1024, $decimals ) . ' KB';
		}
		return $bytes . ' B';
	}
}

if ( ! function_exists( 'wp_nonce_field' ) ) {
	function wp_nonce_field( $action = -1, $name = '_wpnonce', $referer = true, $echo = true ) {
		$field = '<input type="hidden" id="_wpnonce" name="' . $name . '" value="' . $action . '" />';
		if ( $referer ) {
			$field .= '<input type="hidden" name="_wp_http_referer" value="" />';
		}
		if ( $echo ) {
			echo $field;
		}
		return $field;
	}
}

if ( ! function_exists( 'wp_count_terms' ) ) {
	function wp_count_terms( $taxonomy = 'post_tag', $args = [] ) {
		global $tec_bot_guard_test_tag_count;
		return $tec_bot_guard_test_tag_count;
	}
}

/**
 * Class Settings_Render_Test
 */
class Settings_Render_Test extends TestCase {

	/**
	 * Set default options for the render.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		global $tec_bot_guard_test_options, $tec_bot_guard_test_filters, $tec_bot_guard_test_tec_options, $tec_bot_guard_test_tag_count;
		$tec_bot_guard_test_options = [
			'tec_bot_guard_options' => Settings::defaults(),
		];
		$tec_bot_guard_test_filters = [];
		$tec_bot_guard_test_tec_options = [];
		$tec_bot_guard_test_tag_count = 0;
	}

	/**
	 * Remove the ABSPATH-sibling log dir that Logger::log_dir() may create.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$abspath = realpath( ABSPATH );
		if ( false === $abspath ) {
			$abspath = ABSPATH;
		}
		$sibling = rtrim( dirname( rtrim( $abspath, '/' ) ), '/' ) . '/tec-bot-guard-logs';
		if ( is_dir( $sibling ) ) {
			@rmdir( $sibling );
		}
	}

	/**
	 * Capture the rendered settings page HTML.
	 *
	 * @return string
	 */
	private function render_page() {
		$settings = new Settings();
		ob_start();
		$settings->render_page();
		return (string) ob_get_clean();
	}

	/**
	 * Extract a tab panel's HTML (from its opening div to the next panel).
	 *
	 * @param string $html The full page HTML.
	 * @param string $tab  The tab slug.
	 *
	 * @return string
	 */
	private function panel_html( $html, $tab ) {
		$start = strpos( $html, 'id="tec-bot-guard-tab-' . $tab . '"' );
		if ( false === $start ) {
			return '';
		}
		$next = strpos( $html, 'tec-bot-guard-tab-panel', $start + 1 );
		if ( false === $next ) {
			return substr( $html, $start );
		}
		return substr( $html, $start, $next - $start );
	}

	/**
	 * Test that the page renders eight tab anchors.
	 *
	 * @return void
	 */
	public function test_renders_seven_tab_anchors() {
		$html = $this->render_page();
		$this->assertSame( 8, substr_count( $html, 'class="nav-tab"' ) );
	}

	/**
	 * Test that the page renders eight tab panels.
	 *
	 * @return void
	 */
	public function test_renders_seven_tab_panels() {
		$html = $this->render_page();
		$this->assertSame( 8, substr_count( $html, 'tec-bot-guard-tab-panel' ) );
		// Each panel has a data-tab attribute; the nav links add eight more.
		$this->assertSame( 16, substr_count( $html, 'data-tab="' ) );
	}

	/**
	 * Test that every option field is present in the single form.
	 *
	 * @return void
	 */
	public function test_all_option_fields_rendered() {
		$html = $this->render_page();

		$fields = [
			'[enabled]',
			'[block_bots]',
			'[allow_googlebot]',
			'[block_status]',
			'[challenge_mode]',
			'[bot_ua_list]',
			'[enable_cache]',
			'[enable_tec_html_cache]',
			'[cache_ttl]',
			'[cache_headers]',
			'[cache_meta_tags]',
			'[cache_hit_headers]',
			'[date_window_enabled]',
			'[window_months]',
			'[date_window_scope]',
			'[date_window_layers][]',
			'[enable_rate_limit]',
			'[rate_limit_per_min]',
			'[rate_limit_status]',
			'[ical_scope]',
			'[disable_ical]',
			'[disable_outlook_ical]',
			'[tag_filter_mode]',
			'[logging_enabled]',
			'[log_dir]',
			'[log_max_size]',
			'[protected_patterns]',
		];

		foreach ( $fields as $field ) {
			$this->assertStringContainsString( 'tec_bot_guard_options' . $field, $html, 'Missing option field: ' . $field );
		}
	}

	/**
	 * Test that the page renders inside a single options form with a submit
	 * button, plus the separate cache-flush form.
	 *
	 * @return void
	 */
	public function test_single_form_with_submit() {
		$html = $this->render_page();
		$this->assertSame( 1, substr_count( $html, '<form method="post" action="options.php">' ) );
		$this->assertSame( 2, substr_count( $html, '</form>' ) );
		$this->assertStringContainsString( 'button button-primary', $html );
	}

	/**
	 * Test that the Caching tab shows live cache stats and a Clear cache
	 * button wired to the flush form (HTML5 form attribute, no nesting).
	 *
	 * @return void
	 */
	public function test_cache_status_row_and_flush_form() {
		$html = $this->render_page();

		// Cache status row with a file count and the flush button.
		$this->assertStringContainsString( 'Cache status', $html );
		$this->assertStringContainsString( 'files,', $html );
		$this->assertStringContainsString( 'Clear cache', $html );
		$this->assertStringContainsString( 'form="tec-bot-guard-flush-form"', $html );

		// The flush form lives after the main form, posts to admin-post.php
		// with the flush action and a nonce.
		$main_form_end = strpos( $html, '</form>' );
		$flush_form    = strpos( $html, 'id="tec-bot-guard-flush-form"', $main_form_end );
		$this->assertNotFalse( $flush_form, 'Flush form must come after the main form' );
		$this->assertStringContainsString( 'action="http://example.test/wp-admin/admin-post.php"', $html );
		$this->assertStringContainsString( 'name="action" value="tec_bot_guard_flush_cache"', $html );
		$this->assertStringContainsString( 'name="_wpnonce" value="tec_bot_guard_flush_cache"', $html );
	}

	/**
	 * Test that the iCal tab panel holds the scope select and the two export
	 * toggles, and that the Advanced panel no longer holds them.
	 *
	 * @return void
	 */
	public function test_ical_panel_holds_export_fields() {
		$html = $this->render_page();

		$ical = $this->panel_html( $html, 'ical' );
		$this->assertStringContainsString( 'tec_bot_guard_options[ical_scope]', $ical );
		$this->assertStringContainsString( 'tec_bot_guard_options[disable_ical]', $ical );
		$this->assertStringContainsString( 'tec_bot_guard_options[disable_outlook_ical]', $ical );
		$this->assertStringContainsString( 'value="off"', $ical );
		$this->assertStringContainsString( 'value="bots"', $ical );
		$this->assertStringContainsString( 'value="all"', $ical );

		$advanced = $this->panel_html( $html, 'advanced' );
		$this->assertStringNotContainsString( 'tec_bot_guard_options[disable_ical]', $advanced );
		$this->assertStringNotContainsString( 'tec_bot_guard_options[disable_outlook_ical]', $advanced );
	}

	/**
	 * Test that the Performance tab panel holds the tag filter mode select
	 * with the three option values.
	 *
	 * @return void
	 */
	public function test_performance_panel_holds_tag_filter_mode() {
		$html = $this->render_page();

		$performance = $this->panel_html( $html, 'performance' );
		$this->assertStringContainsString( 'tec_bot_guard_options[tag_filter_mode]', $performance );
		$this->assertStringContainsString( 'value="off"', $performance );
		$this->assertStringContainsString( 'value="form"', $performance );
		$this->assertStringContainsString( 'value="autocomplete"', $performance );
		$this->assertStringContainsString( 'tec_bot_guard_tag_filter', $performance );
	}

	/**
	 * Test that the Potential Issues section warns when the site has more
	 * than 100 tags and the improved filter is off.
	 *
	 * @return void
	 */
	public function test_potential_issues_warns_over_100_tags() {
		global $tec_bot_guard_test_tag_count;
		$tec_bot_guard_test_tag_count = 101;

		$html    = $this->render_page();
		$general = $this->panel_html( $html, 'general' );

		$this->assertStringContainsString( 'Potential Issues', $general );
		$this->assertStringContainsString( '101 tags detected', $general );
		$this->assertStringContainsString( '≈202 queries per page load', $general );
		$this->assertStringContainsString( 'Performance tab', $general );
	}

	/**
	 * Test that no warning is shown when the tag count is low.
	 *
	 * @return void
	 */
	public function test_potential_issues_no_warning_under_100_tags() {
		global $tec_bot_guard_test_tag_count;
		$tec_bot_guard_test_tag_count = 50;

		$html    = $this->render_page();
		$general = $this->panel_html( $html, 'general' );

		$this->assertStringContainsString( 'Potential Issues', $general );
		$this->assertStringNotContainsString( 'tags detected', $general );
		$this->assertStringContainsString( '50 tags — no action needed', $general );
	}

	/**
	 * Test that the warning is suppressed when the improved filter is active.
	 *
	 * @return void
	 */
	public function test_potential_issues_no_warning_when_filter_active() {
		global $tec_bot_guard_test_tag_count, $tec_bot_guard_test_options;
		$tec_bot_guard_test_tag_count = 101;
		$tec_bot_guard_test_options   = [
			'tec_bot_guard_options' => array_merge( Settings::defaults(), [ 'tag_filter_mode' => 'form' ] ),
		];

		$html    = $this->render_page();
		$general = $this->panel_html( $html, 'general' );

		$this->assertStringContainsString( 'Potential Issues', $general );
		$this->assertStringNotContainsString( 'tags detected', $general );
		$this->assertStringContainsString( '101 tags — improved filter active', $general );
	}

	/**
	 * Test that the mu-plugin status bar renders exactly once, on the
	 * General tab (moved from the Date Window tab).
	 *
	 * @return void
	 */
	public function test_muplugin_status_on_general_tab() {
		$html = $this->render_page();

		// Exactly one status bar on the page.
		$this->assertSame( 1, substr_count( $html, 'class="tec-bot-guard-status' ) );

		// It lives inside the General panel, before the Blocking panel.
		$general  = strpos( $html, 'id="tec-bot-guard-tab-general"' );
		$blocking = strpos( $html, 'id="tec-bot-guard-tab-blocking"' );
		$status   = strpos( $html, 'class="tec-bot-guard-status' );
		$this->assertNotFalse( $general );
		$this->assertNotFalse( $blocking );
		$this->assertNotFalse( $status );
		$this->assertGreaterThan( $general, $status );
		$this->assertLessThan( $blocking, $status );
	}

	/**
	 * Test that the example out-of-window URLs use the default events slug
	 * when TEC has no custom slug configured.
	 *
	 * @return void
	 */
	public function test_example_urls_use_default_events_slug() {
		$html = $this->render_page();

		$this->assertStringContainsString( '/events/list/?tribe-bar-date=', $html );
		$this->assertStringContainsString( '/events/list/page/2/?tribe-bar-date=', $html );
		$this->assertStringContainsString( '/events/month/', $html );
		$this->assertStringContainsString( '/events/20', $html );
	}

	/**
	 * Test that the example out-of-window URLs use the detected events slug
	 * when TEC has a custom slug configured (e.g. 'calendar').
	 *
	 * @return void
	 */
	public function test_example_urls_use_detected_events_slug() {
		global $tec_bot_guard_test_tec_options;
		$tec_bot_guard_test_tec_options = [ 'eventsSlug' => 'calendar' ];

		$html = $this->render_page();

		$this->assertStringContainsString( '/calendar/list/?tribe-bar-date=', $html );
		$this->assertStringContainsString( '/calendar/list/page/2/?tribe-bar-date=', $html );
		$this->assertStringContainsString( '/calendar/month/', $html );
		$this->assertStringContainsString( '/calendar/20', $html );
		$this->assertStringNotContainsString( '/events/list/', $html );
	}

	/**
	 * Test that the detected TEC slugs row renders on the General tab with
	 * the default slugs when TEC has no custom slug configured.
	 *
	 * @return void
	 */
	public function test_slug_status_renders_default_slugs() {
		$html = $this->render_page();

		$this->assertStringContainsString( 'tec-bot-guard-slugs', $html );
		$this->assertStringContainsString( '<code>events</code>', $html );
		$this->assertStringContainsString( '<code>event</code>', $html );
		$this->assertStringContainsString( 'http://example.test/events/', $html );
		$this->assertStringContainsString( 'http://example.test/event/single-post-name/', $html );
	}

	/**
	 * Test that the detected TEC slugs row reflects custom slugs.
	 *
	 * @return void
	 */
	public function test_slug_status_renders_detected_slugs() {
		global $tec_bot_guard_test_tec_options;
		$tec_bot_guard_test_tec_options = [
			'eventsSlug'      => 'calendar',
			'singleEventSlug' => 'event',
		];

		$html = $this->render_page();

		$this->assertStringContainsString( '<code>calendar</code>', $html );
		$this->assertStringContainsString( '<code>event</code>', $html );
		$this->assertStringContainsString( 'http://example.test/calendar/', $html );
		$this->assertStringContainsString( 'http://example.test/event/single-post-name/', $html );
	}
}