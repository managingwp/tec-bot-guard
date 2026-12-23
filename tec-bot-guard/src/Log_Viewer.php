<?php
/**
 * Log viewer tab for the TEC Bot Guard settings page.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Log_Viewer
 *
 * Renders the read-only "Logs" tab on the settings page: a status bar, a
 * filterable newest-first table with pagination, a clear-log action, and a
 * 5-second auto-refresh via AJAX (no page reload).
 */
class Log_Viewer {

	/**
	 * The AJAX nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'tec_bot_guard_log_view';

	/**
	 * The available log actions (for the filter dropdown).
	 *
	 * @return array<string,string> Action => label.
	 */
	public static function actions() {
		return [
			'cache_hit'     => __( 'Cache hit', 'tec-bot-guard' ),
			'cache_miss'    => __( 'Cache miss', 'tec-bot-guard' ),
			'cache_stored'  => __( 'Cache stored', 'tec-bot-guard' ),
			'rate_limited'  => __( 'Rate limited', 'tec-bot-guard' ),
			'blocked'       => __( 'Blocked', 'tec-bot-guard' ),
			'challenge'     => __( 'Challenge', 'tec-bot-guard' ),
			'ical_disabled' => __( 'iCal disabled', 'tec-bot-guard' ),
			'passed'        => __( 'Passed', 'tec-bot-guard' ),
		];
	}

	/**
	 * Register hooks (AJAX handlers + admin-post clear action).
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'wp_ajax_tec_bot_guard_log_entries', [ $this, 'ajax_entries' ] );
		add_action( 'wp_ajax_tec_bot_guard_log_clear', [ $this, 'ajax_clear' ] );
		add_action( 'admin_post_tec_bot_guard_log_clear', [ $this, 'admin_post_clear' ] );
	}

	/**
	 * Render the Logs tab.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page      = isset( $_GET['log_page'] ) ? max( 1, absint( $_GET['log_page'] ) ) : 1;
		$per_page  = isset( $_GET['log_per_page'] ) ? max( 1, min( 200, absint( $_GET['log_per_page'] ) ) ) : 50;
		$action    = isset( $_GET['log_action'] ) ? sanitize_key( $_GET['log_action'] ) : '';
		$actions   = self::actions();
		$data      = Logger::read_page( $page, $per_page, $action );
		$log_file  = Logger::log_file();
		$log_dir   = Logger::log_dir();
		$active    = Logger::is_active();
		$nonce     = wp_create_nonce( self::NONCE_ACTION );

		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'TEC Bot Guard', 'tec-bot-guard' ); ?></h1>
			<?php Settings::render_tabs( 'logs' ); ?>
			<style>
			.tec-bot-guard-action { display:inline-block; padding:1px 8px; border-radius:10px; font-size:11px; line-height:18px; background:#f0f0f1; color:#3c434a; }
			.tec-bot-guard-action-cache_hit, .tec-bot-guard-action-cache_stored { background:#edfaef; color:#00a32a; }
			.tec-bot-guard-action-cache_miss { background:#f0f6fc; color:#2271b1; }
			.tec-bot-guard-action-rate_limited { background:#fcf9e8; color:#996800; }
			.tec-bot-guard-action-blocked, .tec-bot-guard-action-challenge { background:#fcf0f1; color:#b32d2e; }
			.tec-bot-guard-action-ical_disabled { background:#f6f7f7; color:#646970; }
			.tec-bot-guard-action-passed { background:#f0f0f1; color:#3c434a; }
			.tec-bot-guard-log-filters, .tec-bot-guard-log-clear { display:inline-block; margin:0 12px 12px 0; }
			.tec-bot-guard-log-autorefresh { margin-left:12px; }
			.tec-bot-guard-log-pagination p { margin:8px 0; }
			.tec-bot-guard-log-pagination a { margin-left:12px; }
			</style>
			<div class="tec-bot-guard-log-viewer">
			<h2><?php esc_html_e( 'Request Log', 'tec-bot-guard' ); ?></h2>

			<?php if ( ! $active ) : ?>
				<div class="notice notice-warning inline">
					<p>
						<?php esc_html_e( 'Request logging is disabled or the log directory is not writable. Enable it in the Settings tab to start collecting entries.', 'tec-bot-guard' ); ?>
					</p>
				</div>
			<?php endif; ?>

			<div class="tec-bot-guard-log-status">
				<p>
					<strong><?php esc_html_e( 'Status:', 'tec-bot-guard' ); ?></strong>
					<?php echo $active ? '<span style="color:#00a32a">' . esc_html__( 'Active', 'tec-bot-guard' ) . '</span>' : '<span style="color:#b32d2e">' . esc_html__( 'Inactive', 'tec-bot-guard' ) . '</span>'; ?>
					&nbsp;|&nbsp;
					<strong><?php esc_html_e( 'Directory:', 'tec-bot-guard' ); ?></strong>
					<code><?php echo esc_html( false === $log_dir ? __( 'none', 'tec-bot-guard' ) : $log_dir ); ?></code>
					&nbsp;|&nbsp;
					<strong><?php esc_html_e( 'File size:', 'tec-bot-guard' ); ?></strong>
					<?php echo esc_html( $this->format_bytes( $log_file && file_exists( $log_file ) ? filesize( $log_file ) : 0 ) ); ?>
					&nbsp;|&nbsp;
					<strong><?php esc_html_e( 'Entries:', 'tec-bot-guard' ); ?></strong>
					<?php echo esc_html( number_format_i18n( Logger::entry_count() ) ); ?>
					&nbsp;|&nbsp;
					<strong><?php esc_html_e( 'Rotated files:', 'tec-bot-guard' ); ?></strong>
					<?php echo esc_html( $this->rotated_file_count( $log_file ) ); ?>
				</p>
			</div>

			<form method="get" class="tec-bot-guard-log-filters">
				<input type="hidden" name="page" value="<?php echo esc_attr( Settings::PAGE_SLUG ); ?>" />
				<input type="hidden" name="tab" value="logs" />
				<label for="tec-bot-guard-log-action">
					<?php esc_html_e( 'Action:', 'tec-bot-guard' ); ?>
					<select id="tec-bot-guard-log-action" name="log_action">
						<option value=""><?php esc_html_e( 'All actions', 'tec-bot-guard' ); ?></option>
						<?php foreach ( $actions as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $action, $value ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label for="tec-bot-guard-log-per-page">
					<?php esc_html_e( 'Per page:', 'tec-bot-guard' ); ?>
					<select id="tec-bot-guard-log-per-page" name="log_per_page">
						<?php foreach ( [ 50, 100, 200 ] as $n ) : ?>
							<option value="<?php echo esc_attr( $n ); ?>" <?php selected( $per_page, $n ); ?>><?php echo esc_html( $n ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<?php submit_button( __( 'Filter', 'tec-bot-guard' ), 'secondary', 'filter', false ); ?>
				<label class="tec-bot-guard-log-autorefresh">
					<input type="checkbox" id="tec-bot-guard-log-autorefresh" />
					<?php esc_html_e( 'Auto-refresh (5 s)', 'tec-bot-guard' ); ?>
				</label>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="tec-bot-guard-log-clear" onsubmit="return confirm('<?php echo esc_js( __( 'Clear the entire request log? This cannot be undone.', 'tec-bot-guard' ) ); ?>');">
				<input type="hidden" name="action" value="tec_bot_guard_log_clear" />
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( $nonce ); ?>" />
				<?php submit_button( __( 'Clear log', 'tec-bot-guard' ), 'delete', 'clear-log', false ); ?>
			</form>

			<table class="widefat striped tec-bot-guard-log-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Time', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'IP', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'Method', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'URL', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'Layer', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'Action', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'Status', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'ms', 'tec-bot-guard' ); ?></th>
						<th><?php esc_html_e( 'Note', 'tec-bot-guard' ); ?></th>
					</tr>
				</thead>
				<tbody id="tec-bot-guard-log-rows">
					<?php if ( empty( $data['entries'] ) ) : ?>
						<tr class="tec-bot-guard-log-empty">
							<td colspan="9">
								<?php esc_html_e( 'No log entries yet — enable logging and visit a protected URL.', 'tec-bot-guard' ); ?>
							</td>
						</tr>
					<?php else : ?>
						<?php foreach ( $data['entries'] as $entry ) : ?>
							<?php $this->render_row( $entry ); ?>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>

			<div class="tec-bot-guard-log-pagination">
				<p>
					<?php
					printf(
						/* translators: 1: current page, 2: total pages, 3: total entries */
						esc_html__( 'Page %1$d of %2$d (%3$s entries)', 'tec-bot-guard' ),
						(int) $page,
						(int) $data['pages'],
						esc_html( number_format_i18n( $data['total'] ) )
					);
					?>
					<?php if ( $page > 1 ) : ?>
						<a href="<?php echo esc_url( $this->page_url( $page - 1, $per_page, $action ) ); ?>">&laquo; <?php esc_html_e( 'Newer', 'tec-bot-guard' ); ?></a>
					<?php endif; ?>
					<?php if ( $page < $data['pages'] ) : ?>
						<a href="<?php echo esc_url( $this->page_url( $page + 1, $per_page, $action ) ); ?>"><?php esc_html_e( 'Older', 'tec-bot-guard' ); ?> &raquo;</a>
					<?php endif; ?>
				</p>
			</div>
		</div>

		<script>
		(function () {
			var rows = document.getElementById( 'tec-bot-guard-log-rows' );
			var toggle = document.getElementById( 'tec-bot-guard-log-autorefresh' );
			if ( ! rows || ! toggle ) {
				return;
			}
			var nonce = <?php echo wp_json_encode( $nonce ); ?>;
			var perPage = <?php echo (int) $per_page; ?>;
			var actionFilter = <?php echo wp_json_encode( $action ); ?>;
			var timer = null;

			function refresh() {
				var url = ajaxurl + '?action=tec_bot_guard_log_entries&_wpnonce=' + encodeURIComponent( nonce )
					+ '&log_per_page=' + perPage + '&log_action=' + encodeURIComponent( actionFilter );
				fetch( url )
					.then( function ( r ) { return r.json(); } )
					.then( function ( res ) {
						if ( ! res || ! res.success || ! res.data || ! res.data.rows ) {
							return;
						}
						rows.innerHTML = res.data.rows;
					} )
					.catch( function () {} );
			}

			toggle.addEventListener( 'change', function () {
				if ( toggle.checked ) {
					timer = setInterval( refresh, 5000 );
					refresh();
				} else if ( timer ) {
					clearInterval( timer );
					timer = null;
				}
			} );
		})();
		</script>
		<?php
	}

	/**
	 * Render a single log table row.
	 *
	 * @param array $entry The decoded log entry.
	 *
	 * @return void
	 */
	private function render_row( array $entry ) {
		$actions = self::actions();
		$action  = isset( $entry['action'] ) ? (string) $entry['action'] : '';
		$label   = isset( $actions[ $action ] ) ? $actions[ $action ] : $action;
		$uri     = isset( $entry['uri'] ) ? (string) $entry['uri'] : '';
		$ts      = isset( $entry['ts'] ) ? (string) $entry['ts'] : '';
		?>
		<tr>
			<td><?php echo esc_html( $this->format_ts( $ts ) ); ?></td>
			<td><?php echo esc_html( isset( $entry['ip'] ) ? $entry['ip'] : '' ); ?></td>
			<td><?php echo esc_html( isset( $entry['method'] ) ? $entry['method'] : '' ); ?></td>
			<td title="<?php echo esc_attr( $uri ); ?>"><?php echo esc_html( $this->truncate( $uri, 60 ) ); ?></td>
			<td><?php echo esc_html( isset( $entry['layer'] ) ? $entry['layer'] : '' ); ?></td>
			<td><span class="tec-bot-guard-action tec-bot-guard-action-<?php echo esc_attr( $action ); ?>"><?php echo esc_html( $label ); ?></span></td>
			<td><?php echo esc_html( isset( $entry['status'] ) ? $entry['status'] : '' ); ?></td>
			<td><?php echo esc_html( isset( $entry['ms'] ) ? $entry['ms'] : '' ); ?></td>
			<td><?php echo esc_html( isset( $entry['note'] ) ? $entry['note'] : '' ); ?></td>
		</tr>
		<?php
	}

	/**
	 * AJAX handler: return the current page of entries as HTML rows.
	 *
	 * @return void
	 */
	public function ajax_entries() {
		check_ajax_referer( self::NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Forbidden' ], 403 );
		}

		$per_page = isset( $_GET['log_per_page'] ) ? max( 1, min( 200, absint( $_GET['log_per_page'] ) ) ) : 50;
		$action   = isset( $_GET['log_action'] ) ? sanitize_key( $_GET['log_action'] ) : '';
		$data     = Logger::read_page( 1, $per_page, $action );

		ob_start();
		if ( empty( $data['entries'] ) ) {
			echo '<tr class="tec-bot-guard-log-empty"><td colspan="9">' . esc_html__( 'No log entries yet — enable logging and visit a protected URL.', 'tec-bot-guard' ) . '</td></tr>';
		} else {
			foreach ( $data['entries'] as $entry ) {
				$this->render_row( $entry );
			}
		}
		$rows = ob_get_clean();

		wp_send_json_success(
			[
				'rows'  => $rows,
				'total' => $data['total'],
				'pages' => $data['pages'],
			]
		);
	}

	/**
	 * AJAX handler: clear the log file.
	 *
	 * @return void
	 */
	public function ajax_clear() {
		check_ajax_referer( self::NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => 'Forbidden' ], 403 );
		}

		wp_send_json_success( [ 'cleared' => Logger::clear() ] );
	}

	/**
	 * Admin-post handler: clear the log and redirect back to the Logs tab.
	 *
	 * @return void
	 */
	public function admin_post_clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'tec-bot-guard' ), 403 );
		}
		check_admin_referer( self::NONCE_ACTION );

		Logger::clear();

		wp_safe_redirect(
			add_query_arg(
				[
					'page' => Settings::PAGE_SLUG,
					'tab'  => 'logs',
				],
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Build a pagination URL for the Logs tab.
	 *
	 * @param int    $page     Page number.
	 * @param int    $per_page Entries per page.
	 * @param string $action   Action filter ('' = all).
	 *
	 * @return string
	 */
	private function page_url( $page, $per_page, $action ) {
		return add_query_arg(
			[
				'page'         => Settings::PAGE_SLUG,
				'tab'          => 'logs',
				'log_page'     => $page,
				'log_per_page' => $per_page,
				'log_action'   => $action,
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Count rotated log files (.log.1 ... .log.4).
	 *
	 * @param string $log_file Absolute path to the current log file.
	 *
	 * @return int
	 */
	private function rotated_file_count( $log_file ) {
		if ( '' === $log_file ) {
			return 0;
		}

		$count = 0;
		for ( $i = 1; $i <= 4; $i++ ) {
			if ( file_exists( $log_file . '.' . $i ) ) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Format a byte count for display.
	 *
	 * @param int $bytes Byte count.
	 *
	 * @return string
	 */
	private function format_bytes( $bytes ) {
		$bytes = max( 0, (int) $bytes );

		if ( $bytes >= 1048576 ) {
			return number_format_i18n( $bytes / 1048576, 1 ) . ' MB';
		}
		if ( $bytes >= 1024 ) {
			return number_format_i18n( $bytes / 1024, 1 ) . ' KB';
		}

		return number_format_i18n( $bytes ) . ' B';
	}

	/**
	 * Format an ISO 8601 timestamp for display (site timezone).
	 *
	 * @param string $ts ISO 8601 timestamp.
	 *
	 * @return string
	 */
	private function format_ts( $ts ) {
		if ( '' === $ts ) {
			return '';
		}

		$time = strtotime( $ts );
		if ( false === $time ) {
			return esc_html( $ts );
		}

		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		return date_i18n( $format, $time );
	}

	/**
	 * Truncate a string for table display.
	 *
	 * @param string $str   The string.
	 * @param int    $limit Max length.
	 *
	 * @return string
	 */
	private function truncate( $str, $limit ) {
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $str ) > $limit ) {
			return mb_substr( $str, 0, $limit ) . '&hellip;';
		}
		if ( strlen( $str ) > $limit ) {
			return substr( $str, 0, $limit ) . '&hellip;';
		}

		return $str;
	}
}