<?php
/**
 * Settings page and options for the TEC Bot Guard plugin.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Settings
 *
 * Registers the admin settings page and the plugin options using the
 * WordPress Settings API. All options are stored in a single array under
 * the `tec_bot_guard_options` option name.
 */
class Settings {

	/**
	 * The option name that holds all plugin settings.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'tec_bot_guard_options';

	/**
	 * The settings page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'tec-bot-guard';

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return [
			// Master switch.
			'enabled'              => true,

			// Bot blocking.
			'block_bots'           => true,
			'bot_ua_list'          => self::default_bot_ua_list(),
			'allow_googlebot'      => false,
			'block_status'         => 403,
			'challenge_mode'       => 'block', // 'block' | 'challenge'

			// Caching.
			'enable_cache'         => true,
			'cache_ttl'            => DAY_IN_SECONDS,
			'enable_tec_html_cache'=> true,

			// Rate limiting.
			'enable_rate_limit'    => true,
			'rate_limit_per_min'   => 30,
			'rate_limit_status'    => 429,

			// Date window (canonical window).
			'date_window_enabled'  => false,
			'window_months'        => 6,
			'date_window_scope'    => 'bots', // 'bots' | 'all'
			'date_window_layers'   => [ 'mu' ], // 'mu' | 'blocker' | 'dropin'

			// Cache headers on rejects.
			'cache_headers'        => true,

			// Cache hints on cached pages.
			'cache_meta_tags'      => true,
			'cache_hit_headers'    => true,

			// iCal / export endpoints.
			'ical_scope'           => 'all', // 'off' | 'bots' | 'all'
			'disable_ical'         => true,
			'disable_outlook_ical' => true,

			// Front-end tag filter.
			'tag_filter_mode'      => 'off', // 'off' | 'form' | 'autocomplete'

			// Request logging (opt-in, disabled by default).
			'logging_enabled'      => false,
			'log_dir'              => '',
			'log_max_size'         => 5,

			// URL patterns to protect (regex, one per line).
			'protected_patterns'   => self::default_protected_patterns(),
		];
	}

	/**
	 * Default bot user-agent list (one per line).
	 *
	 * @return string
	 */
	public static function default_bot_ua_list() {
		return implode(
			"\n",
			[
				'Googlebot',
				'Baiduspider',
				'Bytespider',
				'GPTBot',
				'ChatGPT-User',
				'OAI-SearchBot',
				'CCBot',
				'ClaudeBot',
				'Claude-Web',
				'PerplexityBot',
				'Amazonbot',
				'Applebot-Extended',
				'facebookexternalhit',
				'ia_archiver',
				'MJ12bot',
				'AhrefsBot',
				'SemrushBot',
				'DotBot',
				'YandexBot',
				'bingbot',
			]
		);
	}

	/**
	 * Default protected URL patterns (regex, one per line).
	 *
	 * These match the dynamic event archive URLs seen in the access logs.
	 * The archive pattern is built from the detected TEC events slug so
	 * custom-slug sites (e.g. /calendar/) are protected too.
	 *
	 * @return string
	 */
	public static function default_protected_patterns() {
		return implode(
			"\n",
			[
				// Pretty archive path with any view/date/pagination.
				'#/' . preg_quote( Tec_Slugs::events_slug(), '#' ) . '(/[a-z0-9\-/]*)?(\?|$)#i',
				// Ugly front-page form.
				'#[?&]post_type=tribe_events#i',
				// Any eventDisplay query arg.
				'#[?&]eventDisplay=#i',
				// Any tribe-bar-date query arg.
				'#[?&]tribe-bar-date=#i',
				// Any eventDate query arg.
				'#[?&]eventDate=#i',
				// iCal / Outlook export.
				'#[?&](ical|outlook-ical)=#i',
			]
		);
	}

	/**
	 * Get all options merged with defaults.
	 *
	 * @return array
	 */
	public static function get_options() {
		$saved = get_option( self::OPTION_NAME, [] );
		$saved = is_array( $saved ) ? $saved : [];

		return wp_parse_args( $saved, self::defaults() );
	}

	/**
	 * Get a single option value.
	 *
	 * @param string $key     The option key.
	 * @param mixed  $default Fallback value.
	 *
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$options = self::get_options();

		return isset( $options[ $key ] ) ? $options[ $key ] : $default;
	}

	/**
	 * Register the top-level admin menu page.
	 *
	 * Position 6.1 places the menu directly below The Events Calendar's
	 * Events menu (position 6).
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'TEC Bot Guard', 'tec-bot-guard' ),
			__( 'TEC Bot Guard', 'tec-bot-guard' ),
			'manage_options',
			self::PAGE_SLUG,
			[ $this, 'render_page' ],
			TEC_BOT_GUARD_URL . 'assets/img/tec-bot-guard-icon.png',
			6.1
		);
	}

	/**
	 * Constrain the sidebar menu icon to 20x20.
	 *
	 * WordPress core does not size custom menu icon images — the
	 * `#adminmenu .wp-menu-image img` rule only sets padding and opacity —
	 * so a PNG icon renders at its intrinsic size (60x60 here). Scope a
	 * fix to our menu item only, matching the 20x20 treatment of the
	 * admin bar icon. The 7px top padding centers the 20px image in the
	 * 34px-tall icon cell (core's 9px padding assumes a 16px image).
	 *
	 * @return void
	 */
	public function admin_menu_icon_css() {
		wp_add_inline_style(
			'common',
			'#adminmenu #toplevel_page_tec-bot-guard .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;}'
		);
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins page.
	 *
	 * @param array $links Existing plugin action links.
	 *
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'admin.php' ) ) ),
			esc_html__( 'Settings', 'tec-bot-guard' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Enqueue the settings page tab script (admin only).
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'toplevel_page_' . self::PAGE_SLUG !== $screen->id ) {
			return;
		}

		wp_enqueue_script(
			'tec-bot-guard-settings-tabs',
			TEC_BOT_GUARD_URL . 'assets/js/settings-tabs.js',
			[],
			TEC_BOT_GUARD_VERSION,
			true
		);
	}

	/**
	 * Register settings with the Settings API.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_NAME,
			self::OPTION_NAME,
			[
				'type'              => 'array',
				'sanitize_callback' => [ $this, 'sanitize' ],
				'default'           => self::defaults(),
			]
		);

		// General section.
		add_settings_section(
			'tec_bot_guard_general',
			__( 'General', 'tec-bot-guard' ),
			null,
			self::PAGE_SLUG
		);

		// Bot blocking section.
		add_settings_section(
			'tec_bot_guard_blocking',
			__( 'Bot Blocking', 'tec-bot-guard' ),
			null,
			self::PAGE_SLUG
		);

		// Caching section.
		add_settings_section(
			'tec_bot_guard_caching',
			__( 'Caching', 'tec-bot-guard' ),
			null,
			self::PAGE_SLUG
		);

		// Rate limiting section.
		add_settings_section(
			'tec_bot_guard_rate_limit',
			__( 'Rate Limiting', 'tec-bot-guard' ),
			null,
			self::PAGE_SLUG
		);

		// Export endpoints section.
		add_settings_section(
			'tec_bot_guard_exports',
			__( 'Export Endpoints', 'tec-bot-guard' ),
			null,
			self::PAGE_SLUG
		);

		// Request logging section.
		add_settings_section(
			'tec_bot_guard_logging',
			__( 'Request Logging', 'tec-bot-guard' ),
			null,
			self::PAGE_SLUG
		);
	}

	/**
	 * Sanitize submitted options.
	 *
	 * @param array $input The raw submitted values.
	 *
	 * @return array
	 */
	public function sanitize( $input ) {
		$defaults = self::defaults();
		$input    = is_array( $input ) ? $input : [];
		$clean    = [];

		// Booleans.
		foreach (
			[
				'enabled',
				'block_bots',
				'allow_googlebot',
				'enable_cache',
				'enable_tec_html_cache',
				'enable_rate_limit',
				'date_window_enabled',
				'cache_headers',
				'cache_meta_tags',
				'cache_hit_headers',
				'disable_ical',
				'disable_outlook_ical',
				'logging_enabled',
			] as $bool_key
		) {
			$clean[ $bool_key ] = ! empty( $input[ $bool_key ] );
		}

		// Integers.
		$clean['block_status']       = isset( $input['block_status'] ) ? absint( $input['block_status'] ) : $defaults['block_status'];
		$clean['rate_limit_status']  = isset( $input['rate_limit_status'] ) ? absint( $input['rate_limit_status'] ) : $defaults['rate_limit_status'];
		$clean['rate_limit_per_min'] = isset( $input['rate_limit_per_min'] ) ? max( 1, absint( $input['rate_limit_per_min'] ) ) : $defaults['rate_limit_per_min'];
		$clean['cache_ttl']          = isset( $input['cache_ttl'] ) ? max( 60, absint( $input['cache_ttl'] ) ) : $defaults['cache_ttl'];
		$clean['window_months']      = isset( $input['window_months'] ) ? max( 0, min( 120, absint( $input['window_months'] ) ) ) : $defaults['window_months'];
		$clean['log_max_size']       = isset( $input['log_max_size'] ) ? max( 1, absint( $input['log_max_size'] ) ) : $defaults['log_max_size'];

		// Text fields.
		$clean['log_dir'] = isset( $input['log_dir'] ) ? untrailingslashit( sanitize_text_field( $input['log_dir'] ) ) : $defaults['log_dir'];

		// Selects.
		$clean['challenge_mode'] = isset( $input['challenge_mode'] ) && in_array( $input['challenge_mode'], [ 'block', 'challenge' ], true )
			? $input['challenge_mode']
			: $defaults['challenge_mode'];

		$clean['date_window_scope'] = isset( $input['date_window_scope'] ) && in_array( $input['date_window_scope'], [ 'bots', 'all' ], true )
			? $input['date_window_scope']
			: $defaults['date_window_scope'];

		$clean['ical_scope'] = isset( $input['ical_scope'] ) && in_array( $input['ical_scope'], [ 'off', 'bots', 'all' ], true )
			? $input['ical_scope']
			: $defaults['ical_scope'];

		$clean['tag_filter_mode'] = isset( $input['tag_filter_mode'] ) && in_array( $input['tag_filter_mode'], [ 'off', 'form', 'autocomplete' ], true )
			? $input['tag_filter_mode']
			: $defaults['tag_filter_mode'];

		// Arrays.
		$layers = isset( $input['date_window_layers'] ) && is_array( $input['date_window_layers'] ) ? $input['date_window_layers'] : [];
		$clean['date_window_layers'] = array_values( array_intersect( [ 'mu', 'blocker', 'dropin' ], array_map( 'sanitize_key', $layers ) ) );

		// The mu-plugin is the default enforcement layer: when no layer is
		// selected (e.g. an older saved option or a partial form), fall back
		// to it so the date window is never silently unenforced.
		if ( empty( $clean['date_window_layers'] ) ) {
			$clean['date_window_layers'] = [ 'mu' ];
		}

		// Text areas.
		$clean['bot_ua_list']         = isset( $input['bot_ua_list'] ) ? sanitize_textarea_field( $input['bot_ua_list'] ) : $defaults['bot_ua_list'];
		$clean['protected_patterns']  = isset( $input['protected_patterns'] ) ? sanitize_textarea_field( $input['protected_patterns'] ) : $defaults['protected_patterns'];

		return $clean;
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Tab dispatch: the Logs tab is rendered by Log_Viewer.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : '';
		if ( 'logs' === $tab ) {
			$viewer = new Log_Viewer();
			$viewer->render();
			return;
		}

		$options = self::get_options();
		$log_dir = Logger::log_dir();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'TEC Bot Guard', 'tec-bot-guard' ); ?></h1>
			<?php self::render_tabs( 'settings' ); ?>
			<p>
				<?php esc_html_e( 'Limit server resource usage from AI and scraping bots hitting dynamic event archive URLs. Configure which layers are active below.', 'tec-bot-guard' ); ?>
			</p>

			<form method="post" action="options.php">
				<?php settings_fields( self::OPTION_NAME ); ?>

				<nav class="nav-tab-wrapper tec-bot-guard-tabs">
					<?php foreach ( $this->tabs() as $slug => $label ) : ?>
						<a class="nav-tab" href="#tec-bot-guard-tab-<?php echo esc_attr( $slug ); ?>" data-tab="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php endforeach; ?>
				</nav>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-general" data-tab="general">
					<?php $this->render_general_section( $options ); ?>
				</div>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-blocking" data-tab="blocking">
					<?php $this->render_blocking_section( $options ); ?>
				</div>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-caching" data-tab="caching">
					<?php $this->render_caching_section( $options ); ?>
				</div>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-date-window" data-tab="date-window">
					<?php $this->render_date_window_section( $options ); ?>
				</div>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-rate-limit" data-tab="rate-limit">
					<?php $this->render_rate_limit_section( $options ); ?>
				</div>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-ical" data-tab="ical">
					<?php $this->render_ical_section( $options ); ?>
				</div>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-advanced" data-tab="advanced">
					<?php $this->render_advanced_section( $options, $log_dir ); ?>
				</div>

				<div class="tec-bot-guard-tab-panel" id="tec-bot-guard-tab-performance" data-tab="performance">
					<?php $this->render_performance_section( $options ); ?>
				</div>

				<?php submit_button(); ?>
			</form>

			<?php
			// The "Clear cache" button in the Caching tab references this form
			// via the HTML5 `form` attribute (a nested form would be invalid).
			?>
			<form id="tec-bot-guard-flush-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="tec_bot_guard_flush_cache" />
				<?php wp_nonce_field( 'tec_bot_guard_flush_cache' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * The settings page tabs, in display order.
	 *
	 * @return array<string,string> Tab slug => label.
	 */
	private function tabs() {
		return [
			'general'     => __( 'General', 'tec-bot-guard' ),
			'blocking'    => __( 'Bot Blocking', 'tec-bot-guard' ),
			'caching'     => __( 'Caching', 'tec-bot-guard' ),
			'date-window' => __( 'Date Window', 'tec-bot-guard' ),
			'rate-limit'  => __( 'Rate Limiting', 'tec-bot-guard' ),
			'ical'        => __( 'iCal', 'tec-bot-guard' ),
			'advanced'    => __( 'Advanced', 'tec-bot-guard' ),
			'performance' => __( 'Performance', 'tec-bot-guard' ),
		];
	}

	/**
	 * Render the General tab section.
	 *
	 * @param array $options The merged plugin options.
	 *
	 * @return void
	 */
	private function render_general_section( array $options ) {
		?>
		<h2><?php esc_html_e( 'General', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable plugin', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enabled]" value="1" <?php checked( $options['enabled'] ); ?> />
						<?php esc_html_e( 'Master switch. When off, all protection layers are disabled.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'mu-plugin status', 'tec-bot-guard' ); ?></th>
				<td>
					<?php $this->render_muplugin_status(); ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Detected TEC slugs', 'tec-bot-guard' ); ?></th>
				<td>
					<?php $this->render_slug_status(); ?>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Potential Issues', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Tag count', 'tec-bot-guard' ); ?></th>
				<td>
					<?php
					$tag_count = (int) wp_count_terms( 'post_tag' );
					if ( $tag_count > 100 && 'off' === $options['tag_filter_mode'] ) {
						printf(
							/* translators: 1: tag count, 2: estimated queries per page load. */
							esc_html__( '⚠️ %1$d tags detected. The Events Calendar builds one canonical URL per tag on the front-end tag filter, running ~2 database queries per tag (≈%2$d queries per page load). Enable the improved tag filter on the Performance tab.', 'tec-bot-guard' ),
							$tag_count,
							$tag_count * 2
						);
					} elseif ( $tag_count > 100 ) {
						printf(
							/* translators: %d: tag count. */
							esc_html__( '%d tags — improved filter active.', 'tec-bot-guard' ),
							$tag_count
						);
					} else {
						printf(
							/* translators: %d: tag count. */
							esc_html__( '%d tags — no action needed.', 'tec-bot-guard' ),
							$tag_count
						);
					}
					?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the Bot Blocking tab section.
	 *
	 * @param array $options The merged plugin options.
	 *
	 * @return void
	 */
	private function render_blocking_section( array $options ) {
		?>
		<h2><?php esc_html_e( 'Bot Blocking', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Block known bots', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[block_bots]" value="1" <?php checked( $options['block_bots'] ); ?> />
						<?php esc_html_e( 'Block requests from known bot user-agents on protected URLs.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Allow Googlebot', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[allow_googlebot]" value="1" <?php checked( $options['allow_googlebot'] ); ?> />
						<?php esc_html_e( 'Never block Googlebot, even on protected URLs.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-block-status"><?php esc_html_e( 'Block status code', 'tec-bot-guard' ); ?></label></th>
				<td>
					<select id="tec-bot-guard-block-status" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[block_status]">
						<option value="403" <?php selected( $options['block_status'], 403 ); ?>>403 Forbidden</option>
						<option value="410" <?php selected( $options['block_status'], 410 ); ?>>410 Gone</option>
						<option value="429" <?php selected( $options['block_status'], 429 ); ?>>429 Too Many Requests</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-challenge-mode"><?php esc_html_e( 'Bot response mode', 'tec-bot-guard' ); ?></label></th>
				<td>
					<select id="tec-bot-guard-challenge-mode" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[challenge_mode]">
						<option value="block" <?php selected( $options['challenge_mode'], 'block' ); ?>><?php esc_html_e( 'Hard block (status code above)', 'tec-bot-guard' ); ?></option>
						<option value="challenge" <?php selected( $options['challenge_mode'], 'challenge' ); ?>><?php esc_html_e( 'JS challenge (proof-of-work)', 'tec-bot-guard' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Hard block returns the status code immediately. JS challenge serves a lightweight page that requires JavaScript to pass, reducing false positives on legit SEO crawlers.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-ua-list"><?php esc_html_e( 'Bot user-agents', 'tec-bot-guard' ); ?></label></th>
				<td>
					<textarea id="tec-bot-guard-ua-list" class="large-text code" rows="8" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[bot_ua_list]"><?php echo esc_textarea( $options['bot_ua_list'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One user-agent fragment per line. Matched case-insensitively as substrings.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the Caching tab section (Caching + Cache Headers tables).
	 *
	 * @param array $options The merged plugin options.
	 *
	 * @return void
	 */
	private function render_caching_section( array $options ) {
		?>
		<h2><?php esc_html_e( 'Caching', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable caching', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enable_cache]" value="1" <?php checked( $options['enable_cache'] ); ?> />
						<?php esc_html_e( 'Serve cached HTML for protected URLs (via advanced-cache.php drop-in).', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable TEC HTML cache', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enable_tec_html_cache]" value="1" <?php checked( $options['enable_tec_html_cache'] ); ?> />
						<?php esc_html_e( 'Enable The Events Calendar built-in HTML cache for List and Day views (Month is cached by default).', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-cache-ttl"><?php esc_html_e( 'Cache TTL (seconds)', 'tec-bot-guard' ); ?></label></th>
				<td>
					<input type="number" id="tec-bot-guard-cache-ttl" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[cache_ttl]" value="<?php echo esc_attr( $options['cache_ttl'] ); ?>" min="60" step="60" />
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Cache status', 'tec-bot-guard' ); ?></th>
				<td>
					<?php
					$cache_stats = Cache::stats();
					printf(
						/* translators: 1: number of cached files, 2: human-readable size. */
						esc_html__( '%1$d files, %2$s', 'tec-bot-guard' ),
						$cache_stats['files'],
						esc_html( size_format( $cache_stats['bytes'] ) )
					);
					?>
					<button type="submit" class="button button-secondary" form="tec-bot-guard-flush-form">
						<?php esc_html_e( 'Clear cache', 'tec-bot-guard' ); ?>
					</button>
					<p class="description"><?php esc_html_e( 'Removes all cached calendar pages. The cache rebuilds on the next visit.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Cache Headers', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Cache headers on rejects', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[cache_headers]" value="1" <?php checked( $options['cache_headers'] ); ?> />
						<?php esc_html_e( 'Send Cache-Control / Expires on 403/410 rejections so a front cache (nginx, Cloudflare, Varnish) serves repeat bot hits without PHP. Never applied to 429 rate-limit responses.', 'tec-bot-guard' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Uses the cache TTL from the Caching section above.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Cache meta tags in cached pages', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[cache_meta_tags]" value="1" <?php checked( $options['cache_meta_tags'] ); ?> />
						<?php esc_html_e( 'Inject <meta http-equiv> Cache-Control / Expires tags into the <head> of cached calendar pages, so every hit (from the drop-in or any upstream cache) carries the caching hints in the HTML itself.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Cache headers on cached responses', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[cache_hit_headers]" value="1" <?php checked( $options['cache_hit_headers'] ); ?> />
						<?php esc_html_e( 'Send Cache-Control / Expires / Last-Modified HTTP headers on cached page hits, and answer If-Modified-Since with 304 Not Modified (saves bandwidth for re-crawling bots).', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the Date Window tab section.
	 *
	 * @param array $options The merged plugin options.
	 *
	 * @return void
	 */
	private function render_date_window_section( array $options ) {
		?>
		<h2><?php esc_html_e( 'Date Window', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable date window', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[date_window_enabled]" value="1" <?php checked( $options['date_window_enabled'] ); ?> />
						<?php esc_html_e( 'Reject calendar dates outside a canonical window with 410 Gone, collapsing the infinite date tree crawlers walk.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-window-months"><?php esc_html_e( 'Canonical window (months)', 'tec-bot-guard' ); ?></label></th>
				<td>
					<input type="number" id="tec-bot-guard-window-months" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[window_months]" value="<?php echo esc_attr( $options['window_months'] ); ?>" min="0" max="120" />
					<p class="description"><?php esc_html_e( 'Keep the current month plus/minus this many months crawlable. Dates outside the window are rejected with 410 Gone.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Apply to', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="radio" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[date_window_scope]" value="bots" <?php checked( $options['date_window_scope'], 'bots' ); ?> />
						<?php esc_html_e( 'Bots only (recommended)', 'tec-bot-guard' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Only requests from known bot user-agents are checked. Real users can still browse old dates.', 'tec-bot-guard' ); ?></p>
					<label>
						<input type="radio" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[date_window_scope]" value="all" <?php checked( $options['date_window_scope'], 'all' ); ?> />
						<?php esc_html_e( 'All requests', 'tec-bot-guard' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Every request is checked, regardless of user-agent. Stronger URL-space collapse, but real visitors hitting old dates get 410.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Enforce at', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[date_window_layers][]" value="mu" <?php checked( in_array( 'mu', $options['date_window_layers'], true ) ); ?> />
						<?php esc_html_e( 'mu-plugin (default)', 'tec-bot-guard' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Runs on plugins_loaded before The Events Calendar loads — skips TEC and the main query.', 'tec-bot-guard' ); ?></p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[date_window_layers][]" value="blocker" <?php checked( in_array( 'blocker', $options['date_window_layers'], true ) ); ?> />
						<?php esc_html_e( 'Blocker (template_redirect)', 'tec-bot-guard' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Simplest, but WordPress and TEC have already booted by then.', 'tec-bot-guard' ); ?></p>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[date_window_layers][]" value="dropin" <?php checked( in_array( 'dropin', $options['date_window_layers'], true ) ); ?> />
						<?php esc_html_e( 'Drop-in (advanced-cache.php)', 'tec-bot-guard' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Runs before WordPress core loads — deepest savings, but the most complex to maintain.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Example out-of-window URLs', 'tec-bot-guard' ); ?></th>
				<td>
					<p class="description"><?php esc_html_e( 'Five example URLs with dates outside the configured window (computed relative to today). Test them with a bot user-agent, e.g.:', 'tec-bot-guard' ); ?></p>
					<p><code>curl -s -o /dev/null -w '%{http_code}\n' -A 'Googlebot' 'URL'</code></p>
					<ul class="tec-bot-guard-examples">
						<?php foreach ( $this->example_out_of_window_urls() as $label => $url ) : ?>
							<li>
								<strong><?php echo esc_html( $label ); ?>:</strong>
								<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $url ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the Rate Limiting tab section.
	 *
	 * @param array $options The merged plugin options.
	 *
	 * @return void
	 */
	private function render_rate_limit_section( array $options ) {
		?>
		<h2><?php esc_html_e( 'Rate Limiting', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable rate limiting', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[enable_rate_limit]" value="1" <?php checked( $options['enable_rate_limit'] ); ?> />
						<?php esc_html_e( 'Rate-limit requests per IP on protected URLs.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-rate-limit"><?php esc_html_e( 'Requests per minute', 'tec-bot-guard' ); ?></label></th>
				<td>
					<input type="number" id="tec-bot-guard-rate-limit" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[rate_limit_per_min]" value="<?php echo esc_attr( $options['rate_limit_per_min'] ); ?>" min="1" />
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-rate-status"><?php esc_html_e( 'Rate-limit status code', 'tec-bot-guard' ); ?></label></th>
				<td>
					<select id="tec-bot-guard-rate-status" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[rate_limit_status]">
						<option value="429" <?php selected( $options['rate_limit_status'], 429 ); ?>>429 Too Many Requests</option>
						<option value="403" <?php selected( $options['rate_limit_status'], 403 ); ?>>403 Forbidden</option>
					</select>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the iCal tab section (iCal / Outlook export endpoints).
	 *
	 * @param array $options The merged plugin options.
	 *
	 * @return void
	 */
	private function render_ical_section( array $options ) {
		?>
		<h2><?php esc_html_e( 'iCal / Outlook Exports', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="tec-bot-guard-ical-scope"><?php esc_html_e( 'Block scope', 'tec-bot-guard' ); ?></label></th>
				<td>
					<select id="tec-bot-guard-ical-scope" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[ical_scope]">
						<option value="off" <?php selected( $options['ical_scope'], 'off' ); ?>><?php esc_html_e( 'Allow all requests', 'tec-bot-guard' ); ?></option>
						<option value="bots" <?php selected( $options['ical_scope'], 'bots' ); ?>><?php esc_html_e( 'Block bots only', 'tec-bot-guard' ); ?></option>
						<option value="all" <?php selected( $options['ical_scope'], 'all' ); ?>><?php esc_html_e( 'Block everyone', 'tec-bot-guard' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Who gets blocked on the enabled export endpoints below. "Block bots only" uses the bot user-agent list from the Bot Blocking tab.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Disable iCal export', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[disable_ical]" value="1" <?php checked( $options['disable_ical'] ); ?> />
						<?php esc_html_e( 'Return 410 Gone for ?ical=1 requests.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Disable Outlook iCal export', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[disable_outlook_ical]" value="1" <?php checked( $options['disable_outlook_ical'] ); ?> />
						<?php esc_html_e( 'Return 410 Gone for ?outlook-ical=1 requests.', 'tec-bot-guard' ); ?>
					</label>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the Performance tab section (front-end tag filter).
	 *
	 * @param array $options The merged plugin options.
	 *
	 * @return void
	 */
	private function render_performance_section( array $options ) {
		?>
		<h2><?php esc_html_e( 'Performance', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="tec-bot-guard-tag-filter-mode"><?php esc_html_e( 'Front-end tag filter', 'tec-bot-guard' ); ?></label></th>
				<td>
					<select id="tec-bot-guard-tag-filter-mode" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[tag_filter_mode]">
						<option value="off" <?php selected( $options['tag_filter_mode'], 'off' ); ?>><?php esc_html_e( 'Disabled (default)', 'tec-bot-guard' ); ?></option>
						<option value="form" <?php selected( $options['tag_filter_mode'], 'form' ); ?>><?php esc_html_e( 'Dropdown form', 'tec-bot-guard' ); ?></option>
						<option value="autocomplete" <?php selected( $options['tag_filter_mode'], 'autocomplete' ); ?>><?php esc_html_e( 'AJAX search', 'tec-bot-guard' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'The Events Calendar builds one canonical URL per tag on tag filters, running ~2 database queries per tag. This replaces that with a single query. Use the [tec_bot_guard_tag_filter] shortcode to render the filter.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the Advanced tab section (Request Logging and Protected URL
	 * Patterns tables).
	 *
	 * @param array $options The merged plugin options.
	 * @param mixed $log_dir The resolved log directory (string|false).
	 *
	 * @return void
	 */
	private function render_advanced_section( array $options, $log_dir ) {
		?>
		<h2><?php esc_html_e( 'Request Logging', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable request logging', 'tec-bot-guard' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[logging_enabled]" value="1" <?php checked( $options['logging_enabled'] ); ?> />
						<?php esc_html_e( 'Log every request to a protected TEC URL and what the plugin did with it (served from cache, cached, rate-limited, blocked, challenged, iCal disabled, or passed through).', 'tec-bot-guard' ); ?>
					</label>
					<p class="description"><?php esc_html_e( 'Disabled by default. When enabled, entries are buffered in memory and written once per request, so logging has negligible impact on response time.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Log directory', 'tec-bot-guard' ); ?></th>
				<td>
					<?php if ( false !== $log_dir ) : ?>
						<p class="description">
							<?php esc_html_e( 'Auto-detected (outside the WordPress root):', 'tec-bot-guard' ); ?>
							<code><?php echo esc_html( $log_dir ); ?></code>
						</p>
					<?php else : ?>
						<p class="description" style="color:#b32d2e;">
							<?php esc_html_e( 'No writable log directory found. Logging is inactive — check permissions for the auto-detected locations.', 'tec-bot-guard' ); ?>
						</p>
					<?php endif; ?>
					<label for="tec-bot-guard-log-dir"><?php esc_html_e( 'Override (optional)', 'tec-bot-guard' ); ?></label>
					<input type="text" id="tec-bot-guard-log-dir" class="regular-text code" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[log_dir]" value="<?php echo esc_attr( $options['log_dir'] ); ?>" placeholder="<?php echo esc_attr( rtrim( dirname( rtrim( ABSPATH, '/' ) ), '/' ) . '/tec-bot-guard-logs' ); ?>" />
					<p class="description"><?php esc_html_e( 'Leave empty to auto-detect a folder outside the WordPress root (e.g. a sibling of the web root). The folder is never web-accessible.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="tec-bot-guard-log-max-size"><?php esc_html_e( 'Max log size (MB)', 'tec-bot-guard' ); ?></label></th>
				<td>
					<input type="number" id="tec-bot-guard-log-max-size" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[log_max_size]" value="<?php echo esc_attr( $options['log_max_size'] ); ?>" min="1" max="100" />
					<p class="description"><?php esc_html_e( 'When the log exceeds this size it is rotated (5 files kept).', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Protected URL Patterns', 'tec-bot-guard' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="tec-bot-guard-patterns"><?php esc_html_e( 'Regex patterns', 'tec-bot-guard' ); ?></label></th>
				<td>
					<textarea id="tec-bot-guard-patterns" class="large-text code" rows="8" name="<?php echo esc_attr( self::OPTION_NAME ); ?>[protected_patterns]"><?php echo esc_textarea( $options['protected_patterns'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One regex per line, matched against the full request URI. These identify the dynamic event URLs to protect.', 'tec-bot-guard' ); ?></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render the Settings/Logs tab navigation.
	 *
	 * @param string $active The active tab: 'settings' or 'logs'.
	 *
	 * @return void
	 */
	public static function render_tabs( $active ) {
		$settings_url = add_query_arg( 'page', self::PAGE_SLUG, admin_url( 'admin.php' ) );
		$logs_url     = add_query_arg(
			[
				'page' => self::PAGE_SLUG,
				'tab'  => 'logs',
			],
			admin_url( 'admin.php' )
		);
		?>
		<nav class="nav-tab-wrapper">
			<a href="<?php echo esc_url( $settings_url ); ?>" class="nav-tab <?php echo 'settings' === $active ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Settings', 'tec-bot-guard' ); ?></a>
			<a href="<?php echo esc_url( $logs_url ); ?>" class="nav-tab <?php echo 'logs' === $active ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Logs', 'tec-bot-guard' ); ?></a>
		</nav>
		<?php
	}

	/**
	 * Generate five example out-of-window URLs for the settings page.
	 *
	 * Dates are computed relative to the configured window (window + 1/2/3/6/12
	 * months ago), so they are always outside it regardless of the
	 * window_months setting.
	 *
	 * @return array<string,string> Label => URL.
	 */
	private function example_out_of_window_urls() {
		$window = max( 0, (int) Settings::get( 'window_months', 6 ) );
		$tz     = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );
		$now    = new \DateTimeImmutable( 'now', $tz );

		$ago = static function ( $months ) use ( $now ) {
			return $now->modify( '-' . (int) $months . ' months' );
		};

		$home = home_url( '/' );
		$slug = Tec_Slugs::events_slug();

		return [
			__( 'List view + tribe-bar-date', 'tec-bot-guard' )     => add_query_arg( 'tribe-bar-date', $ago( $window + 1 )->format( 'Y-m-d' ), $home . $slug . '/list/' ),
			__( 'Ugly form + eventDate', 'tec-bot-guard' )          => add_query_arg(
				[
					'post_type'    => 'tribe_events',
					'eventDisplay' => 'day',
					'eventDate'    => $ago( $window + 2 )->format( 'Y-m-d' ),
				],
				$home
			),
			__( 'List page 2 + tribe-bar-date', 'tec-bot-guard' )   => add_query_arg( 'tribe-bar-date', $ago( $window + 3 )->format( 'Y-m-d' ), $home . $slug . '/list/page/2/' ),
			__( 'Month view path', 'tec-bot-guard' )                => $home . $slug . '/month/' . $ago( $window + 6 )->format( 'Y-m' ) . '/',
			__( 'Day path', 'tec-bot-guard' )                       => $home . $slug . '/' . $ago( $window + 12 )->format( 'Y-m-d' ) . '/',
		];
	}

	/**
	 * Render the mu-plugin status bar.
	 *
	 * Shows whether wp-content/mu-plugins/tec-bot-guard-mu.php is installed
	 * and whether it matches the bundled source (hash comparison). An
	 * outdated mu-plugin needs a deactivate/reactivate cycle to update.
	 *
	 * @return void
	 */
	private function render_muplugin_status() {
		$wp_content = defined( 'WP_CONTENT_DIR' )
			? WP_CONTENT_DIR
			: ( defined( 'ABSPATH' ) ? rtrim( ABSPATH, '/' ) . '/wp-content' : '' );

		if ( '' === $wp_content ) {
			echo '<span class="tec-bot-guard-status tec-bot-guard-status-missing">' . esc_html__( 'Unknown', 'tec-bot-guard' ) . '</span>';
			return;
		}

		$mu_file  = $wp_content . '/mu-plugins/' . Activator::MUPLUGIN_FILENAME;
		$bundled  = TEC_BOT_GUARD_DIR . '/mu-plugin/tec-bot-guard-mu.php';

		if ( ! file_exists( $mu_file ) ) {
			echo '<span class="tec-bot-guard-status tec-bot-guard-status-missing">' . esc_html__( 'Not installed', 'tec-bot-guard' ) . '</span>';
			echo '<p class="description">' . esc_html__( 'The mu-plugin is not installed. Deactivate and reactivate the plugin to install it.', 'tec-bot-guard' ) . '</p>';
			return;
		}

		$installed_hash = md5_file( $mu_file );
		$bundled_hash   = file_exists( $bundled ) ? md5_file( $bundled ) : '';

		if ( $installed_hash === $bundled_hash ) {
			echo '<span class="tec-bot-guard-status tec-bot-guard-status-active">' . esc_html__( 'Active', 'tec-bot-guard' ) . '</span>';
			echo '<p class="description">' . esc_html__( 'The mu-plugin is installed and up to date. It runs before The Events Calendar loads.', 'tec-bot-guard' ) . '</p>';
		} else {
			echo '<span class="tec-bot-guard-status tec-bot-guard-status-outdated">' . esc_html__( 'Outdated', 'tec-bot-guard' ) . '</span>';
			echo '<p class="description">' . esc_html__( 'The installed mu-plugin differs from the bundled version. Deactivate and reactivate the plugin to update it.', 'tec-bot-guard' ) . '</p>';
		}
	}

	/**
	 * Render the detected TEC slug status.
	 *
	 * Shows the Events URL slug and Single event URL slug detected from The
	 * Events Calendar settings (Events → Settings → General → Viewing), with
	 * preview links mirroring TEC's own previews. These slugs drive the
	 * example out-of-window URLs and the default protected patterns.
	 *
	 * @return void
	 */
	private function render_slug_status() {
		$events_slug = Tec_Slugs::events_slug();
		$single_slug = Tec_Slugs::single_event_slug();

		$events_url = home_url( '/' . $events_slug . '/' );
		$single_url = home_url( '/' . $single_slug . '/single-post-name/' );
		?>
		<ul class="tec-bot-guard-slugs">
			<li>
				<strong><?php esc_html_e( 'Events URL slug:', 'tec-bot-guard' ); ?></strong>
				<code><?php echo esc_html( $events_slug ); ?></code>
				<a href="<?php echo esc_url( $events_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $events_url ); ?></a>
			</li>
			<li>
				<strong><?php esc_html_e( 'Single event URL slug:', 'tec-bot-guard' ); ?></strong>
				<code><?php echo esc_html( $single_slug ); ?></code>
				<a href="<?php echo esc_url( $single_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $single_url ); ?></a>
			</li>
		</ul>
		<p class="description"><?php esc_html_e( 'Detected from The Events Calendar settings (Events → Settings → General → Viewing). Used for the example out-of-window URLs and the default protected patterns.', 'tec-bot-guard' ); ?></p>
		<?php
	}
}
