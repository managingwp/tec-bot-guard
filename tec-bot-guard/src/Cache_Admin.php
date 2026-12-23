<?php
/**
 * Admin UI for the page cache: flush endpoint, admin bar node, notices.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Cache_Admin
 *
 * Provides the "Clear cache" controls for the TEC Bot Guard page cache:
 * a nonce-protected flush action on admin-post.php, a status row on the
 * settings page, and a top admin bar node. Scope is page cache files only
 * (page-*.html) — rate-limit transients are NOT cleared.
 */
class Cache_Admin {

	/**
	 * The admin-post action name.
	 *
	 * @var string
	 */
	const FLUSH_ACTION = 'tec_bot_guard_flush_cache';

	/**
	 * The nonce action.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'tec_bot_guard_flush_cache';

	/**
	 * The transient that carries the flush notice.
	 *
	 * @var string
	 */
	const NOTICE_TRANSIENT = 'tec_bot_guard_flush_notice';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		add_action( 'admin_post_tec_bot_guard_flush_cache', [ $this, 'handle_flush' ] );
		// Without a nopriv handler, WP core answers anonymous admin-post
		// requests with a bare 400 before our code runs. Registering the
		// nopriv variant lets check_admin_referer() reject them with a
		// proper 403 instead.
		add_action( 'admin_post_nopriv_tec_bot_guard_flush_cache', [ $this, 'handle_flush' ] );
		add_action( 'admin_notices', [ $this, 'admin_notice' ] );
		add_action( 'admin_bar_menu', [ $this, 'admin_bar_node' ], 100 );
	}

	/**
	 * Build the flush URL (admin-post.php + nonce).
	 *
	 * @return string
	 */
	public function flush_url() {
		return admin_url(
			'admin-post.php?action=' . self::FLUSH_ACTION . '&_wpnonce=' . wp_create_nonce( self::NONCE_ACTION )
		);
	}

	/**
	 * Handle the flush action: verify nonce + capability, flush, redirect.
	 *
	 * @return void
	 */
	public function handle_flush() {
		check_admin_referer( self::NONCE_ACTION );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Forbidden', 'tec-bot-guard' ), 403 );
		}

		Cache::flush();

		set_transient( self::NOTICE_TRANSIENT, Cache::stats(), 60 );

		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . Settings::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Render the flush notice (admin pages only).
	 *
	 * @return void
	 */
	public function admin_notice() {
		$stats = get_transient( self::NOTICE_TRANSIENT );
		if ( ! is_array( $stats ) ) {
			return;
		}
		delete_transient( self::NOTICE_TRANSIENT );

		$files = isset( $stats['files'] ) ? (int) $stats['files'] : 0;
		$bytes = isset( $stats['bytes'] ) ? (int) $stats['bytes'] : 0;
		?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php
				printf(
					/* translators: 1: number of files, 2: human-readable size. */
					esc_html__( 'TEC Bot Guard cache cleared — %1$d files, %2$s.', 'tec-bot-guard' ),
					$files,
					esc_html( size_format( $bytes ) )
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Add the "Clear cache" node to the top admin bar (front-end and admin).
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar The admin bar object.
	 *
	 * @return void
	 */
	public function admin_bar_node( $wp_admin_bar ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Parent node: icon only (no text). WP_Admin_Bar has no meta['icon']
		// support, so the image goes in the title; the screen-reader-text
		// span keeps the label accessible without showing it. No href — the
		// node is a dropdown with the actions below.
		$wp_admin_bar->add_node(
			[
				'id'    => 'tec-bot-guard-flush',
				'title' => '<img src="' . esc_url( TEC_BOT_GUARD_URL . 'assets/img/tec-bot-guard-icon.png' ) . '" alt="" style="width:20px;height:20px;vertical-align:middle;" />'
					. '<span class="screen-reader-text">' . esc_html__( 'TEC Bot Guard', 'tec-bot-guard' ) . '</span>',
				'meta'  => [
					'title' => __( 'TEC Bot Guard', 'tec-bot-guard' ),
				],
			]
		);

		// Dropdown: clear the page cache.
		$wp_admin_bar->add_node(
			[
				'id'     => 'tec-bot-guard-flush-clear',
				'parent' => 'tec-bot-guard-flush',
				'title'  => __( 'Clear cache', 'tec-bot-guard' ),
				'href'   => $this->flush_url(),
				'meta'   => [
					'title' => __( 'Flush the TEC Bot Guard page cache', 'tec-bot-guard' ),
				],
			]
		);

		// Dropdown: open the settings page.
		$wp_admin_bar->add_node(
			[
				'id'     => 'tec-bot-guard-flush-settings',
				'parent' => 'tec-bot-guard-flush',
				'title'  => __( 'Settings', 'tec-bot-guard' ),
				'href'   => admin_url( 'admin.php?page=' . Settings::PAGE_SLUG ),
			]
		);
	}
}