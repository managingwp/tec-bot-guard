<?php
/**
 * Front-end tag filter (Performance tab).
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Tag_Filter
 *
 * Replaces TEC's per-tag canonical URL building (one `tribe_events_get_url()`
 * call per tag, each running ~2 uncached `get_term_by()` queries) with a
 * single-query filter:
 *
 * - `form` mode: one `tribe_events_get_url()` for the form action + one
 *   `get_terms()` for the options.
 * - `autocomplete` mode: an AJAX typeahead (≤ 20 results per keystroke).
 * - Any non-`off` mode short-circuits `tribe_rewrite_pre_canonical_url` so
 *   existing per-tag links (theme or TEC) skip the per-tag `get_term_by()`.
 *
 * The filter is rendered via the `[tec_bot_guard_tag_filter]` shortcode.
 */
class Tag_Filter {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_shortcode( 'tec_bot_guard_tag_filter', [ $this, 'render_filter' ] );

		$mode = Settings::get( 'tag_filter_mode', 'off' );

		if ( 'off' !== $mode ) {
			// Kill the per-tag get_term_by() for any existing tag= URLs.
			add_filter( 'tribe_rewrite_pre_canonical_url', [ $this, 'short_circuit_tag_urls' ], 10, 2 );
		}

		if ( 'autocomplete' === $mode ) {
			add_action( 'wp_ajax_tec_bot_guard_tag_search', [ $this, 'ajax_search' ] );
			add_action( 'wp_ajax_nopriv_tec_bot_guard_tag_search', [ $this, 'ajax_search' ] );
			add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		}
	}

	/**
	 * Enqueue the typeahead script (autocomplete mode only).
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		wp_enqueue_script(
			'tec-bot-guard-tag-filter',
			TEC_BOT_GUARD_URL . 'assets/js/tag-filter.js',
			[],
			TEC_BOT_GUARD_VERSION,
			true
		);

		wp_localize_script(
			'tec-bot-guard-tag-filter',
			'tecBotGuardTagFilter',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'listUrl' => tribe_events_get_url( [ 'eventDisplay' => 'list' ] ),
			]
		);
	}

	/**
	 * Render the tag filter shortcode output.
	 *
	 * @return string
	 */
	public function render_filter() {
		$mode = Settings::get( 'tag_filter_mode', 'off' );

		if ( 'form' === $mode ) {
			return $this->render_form();
		}

		if ( 'autocomplete' === $mode ) {
			return $this->render_autocomplete();
		}

		return '';
	}

	/**
	 * Render the dropdown-form filter: one query for the action URL, one
	 * query for the options — regardless of tag count.
	 *
	 * @return string
	 */
	private function render_form() {
		$action = tribe_events_get_url( [ 'eventDisplay' => 'list' ] );
		$terms  = get_terms(
			[
				'taxonomy' => 'post_tag',
				'number'   => 0,
				'orderby'  => 'count',
				'order'    => 'DESC',
			]
		);

		ob_start();
		?>
		<form method="get" action="<?php echo esc_url( $action ); ?>" class="tec-bot-guard-tag-filter">
			<select name="tag">
				<?php if ( is_array( $terms ) ) : ?>
					<?php foreach ( $terms as $term ) : ?>
						<option value="<?php echo esc_attr( $term->slug ); ?>"><?php echo esc_html( $term->name ); ?></option>
					<?php endforeach; ?>
				<?php endif; ?>
			</select>
			<button type="submit"><?php esc_html_e( 'Filter', 'tec-bot-guard' ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render the AJAX autocomplete filter.
	 *
	 * @return string
	 */
	private function render_autocomplete() {
		ob_start();
		?>
		<div class="tec-bot-guard-tag-filter" data-tec-bot-guard-tag-filter>
			<input type="text" data-tec-bot-guard-tag-search placeholder="<?php esc_attr_e( 'Search tags…', 'tec-bot-guard' ); ?>" autocomplete="off" />
			<input type="hidden" name="tag" data-tec-bot-guard-tag-value />
			<ul data-tec-bot-guard-tag-results></ul>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX search endpoint (public — no nonce, read-only term lookup).
	 *
	 * @return void
	 */
	public function ajax_search() {
		$q     = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
		$terms = get_terms(
			[
				'taxonomy' => 'post_tag',
				'name__like' => $q,
				'number'   => 20,
				'orderby'  => 'count',
				'order'    => 'DESC',
			]
		);

		if ( ! is_array( $terms ) ) {
			$terms = [];
		}

		wp_send_json(
			array_map(
				static function ( $term ) {
					return [
						'slug' => $term->slug,
						'name' => $term->name,
					];
				},
				$terms
			)
		);
	}

	/**
	 * Short-circuit TEC's canonical URL builder for tag= URLs.
	 *
	 * TEC's `tribe_events_get_url( [ 'tag' => $slug ] )` runs
	 * `get_dynamic_matchers()` → `get_term_by( 'slug', $tag, 'post_tag' )`
	 * (~2 uncached queries per tag). Returning the input URL unchanged skips
	 * that entirely; the "ugly" `?tag=...` URL is exactly the cheap
	 * query-string form the bot-guard layers are built to serve.
	 *
	 * @param string $canonical The canonical URL TEC built.
	 * @param string $url       The input URL.
	 *
	 * @return string
	 */
	public function short_circuit_tag_urls( $canonical, $url ) {
		if ( false !== strpos( (string) $url, 'tag=' ) ) {
			return $url;
		}

		return $canonical;
	}
}