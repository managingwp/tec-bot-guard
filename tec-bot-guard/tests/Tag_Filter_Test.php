<?php
/**
 * Tests for the Tag_Filter class (front-end tag filter).
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Tag_Filter;

// --- WordPress function stubs used by Tag_Filter. Guarded with
// function_exists so they never clash with the bootstrap stubs. ---

if ( ! function_exists( 'add_shortcode' ) ) {
	function add_shortcode( $tag, $callback ) {
		return true;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $tag, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'wp_enqueue_script' ) ) {
	function wp_enqueue_script( $handle, $src = '', $deps = [], $ver = false, $in_footer = false ) {
		return true;
	}
}

if ( ! function_exists( 'wp_localize_script' ) ) {
	function wp_localize_script( $handle, $object_name, $l10n ) {
		return true;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( $path = '', $scheme = 'admin' ) {
		return 'http://example.test/wp-admin/' . ltrim( $path, '/' );
	}
}

if ( ! function_exists( 'tribe_events_get_url' ) ) {
	function tribe_events_get_url( $args = [] ) {
		return 'http://example.test/events/list/';
	}
}

if ( ! function_exists( 'get_terms' ) ) {
	function get_terms( $args = [] ) {
		global $tec_bot_guard_test_terms, $tec_bot_guard_test_get_terms_args;
		$tec_bot_guard_test_get_terms_args = $args;
		return $tec_bot_guard_test_terms;
	}
}

if ( ! function_exists( 'wp_send_json' ) ) {
	function wp_send_json( $data ) {
		global $tec_bot_guard_test_json;
		$tec_bot_guard_test_json = $data;
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ) {
		return $url;
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( $text, $domain = 'default' ) {
		echo $text;
	}
}

if ( ! function_exists( 'esc_attr_e' ) ) {
	function esc_attr_e( $text, $domain = 'default' ) {
		echo $text;
	}
}

/**
 * Class Tag_Filter_Test
 */
class Tag_Filter_Test extends TestCase {

	/**
	 * Reset globals before each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		global $tec_bot_guard_test_options, $tec_bot_guard_test_terms, $tec_bot_guard_test_get_terms_args, $tec_bot_guard_test_json;
		$tec_bot_guard_test_options        = [];
		$tec_bot_guard_test_terms          = [];
		$tec_bot_guard_test_get_terms_args = [];
		$tec_bot_guard_test_json           = null;
		unset( $_GET['q'] );
	}

	/**
	 * Build a stub term object.
	 *
	 * @param string $slug The term slug.
	 * @param string $name The term name.
	 *
	 * @return stdClass
	 */
	private function term( $slug, $name ) {
		return (object) [
			'slug' => $slug,
			'name' => $name,
		];
	}

	/**
	 * Test that form mode renders a form with one option per term.
	 *
	 * @return void
	 */
	public function test_render_filter_form_mode() {
		global $tec_bot_guard_test_options, $tec_bot_guard_test_terms;
		$tec_bot_guard_test_options = [
			'tec_bot_guard_options' => [ 'tag_filter_mode' => 'form' ],
		];
		$tec_bot_guard_test_terms   = [
			$this->term( 'jazz', 'Jazz' ),
			$this->term( 'blues', 'Blues' ),
			$this->term( 'folk', 'Folk' ),
		];

		$filter = new Tag_Filter();
		$html   = $filter->render_filter();

		$this->assertStringContainsString( '<form', $html );
		$this->assertStringContainsString( '<select name="tag"', $html );
		$this->assertStringContainsString( 'action="http://example.test/events/list/"', $html );
		$this->assertSame( 3, substr_count( $html, '<option' ) );
		$this->assertStringContainsString( 'value="jazz"', $html );
		$this->assertStringContainsString( 'value="blues"', $html );
		$this->assertStringContainsString( 'value="folk"', $html );
	}

	/**
	 * Test that off mode renders nothing.
	 *
	 * @return void
	 */
	public function test_render_filter_off_mode() {
		global $tec_bot_guard_test_options;
		$tec_bot_guard_test_options = [
			'tec_bot_guard_options' => [ 'tag_filter_mode' => 'off' ],
		];

		$filter = new Tag_Filter();
		$this->assertSame( '', $filter->render_filter() );
	}

	/**
	 * Test that autocomplete mode renders the search input and hidden field.
	 *
	 * @return void
	 */
	public function test_render_filter_autocomplete_mode() {
		global $tec_bot_guard_test_options;
		$tec_bot_guard_test_options = [
			'tec_bot_guard_options' => [ 'tag_filter_mode' => 'autocomplete' ],
		];

		$filter = new Tag_Filter();
		$html   = $filter->render_filter();

		$this->assertStringContainsString( 'data-tec-bot-guard-tag-search', $html );
		$this->assertStringContainsString( 'data-tec-bot-guard-tag-value', $html );
		$this->assertStringNotContainsString( '<select', $html );
	}

	/**
	 * Test that tag= URLs are returned unchanged and other URLs pass through.
	 *
	 * @return void
	 */
	public function test_short_circuit_tag_urls() {
		$filter = new Tag_Filter();

		$url = 'http://example.com/events/list/?tag=foo';
		$this->assertSame( $url, $filter->short_circuit_tag_urls( 'http://example.com/events/tag/foo/', $url ) );

		$canonical = 'http://example.com/events/list/';
		$this->assertSame( $canonical, $filter->short_circuit_tag_urls( $canonical, 'http://example.com/events/list/' ) );
	}

	/**
	 * Test that the AJAX search caps results at 20 and returns slug/name
	 * pairs.
	 *
	 * @return void
	 */
	public function test_ajax_search_returns_capped_slug_name_items() {
		global $tec_bot_guard_test_terms, $tec_bot_guard_test_get_terms_args, $tec_bot_guard_test_json;
		$_GET['q'] = 'mus';

		$terms = [];
		for ( $i = 1; $i <= 25; $i++ ) {
			$terms[] = $this->term( 'tag-' . $i, 'Tag ' . $i );
		}
		$tec_bot_guard_test_terms = $terms;

		$filter = new Tag_Filter();
		$filter->ajax_search();

		// The query args passed to get_terms enforce the cap.
		$this->assertSame( 20, $tec_bot_guard_test_get_terms_args['number'] );
		$this->assertSame( 'mus', $tec_bot_guard_test_get_terms_args['name__like'] );

		// wp_send_json received slug/name pairs.
		$this->assertIsArray( $tec_bot_guard_test_json );
		$this->assertCount( 25, $tec_bot_guard_test_json );
		$this->assertSame( 'tag-1', $tec_bot_guard_test_json[0]['slug'] );
		$this->assertSame( 'Tag 1', $tec_bot_guard_test_json[0]['name'] );
		$this->assertArrayHasKey( 'slug', $tec_bot_guard_test_json[0] );
		$this->assertArrayHasKey( 'name', $tec_bot_guard_test_json[0] );
	}
}