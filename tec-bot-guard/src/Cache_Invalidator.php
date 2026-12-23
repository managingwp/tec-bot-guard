<?php
/**
 * Cache invalidation and config refresh hooks.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Cache_Invalidator
 *
 * Flushes the page cache when events change and rewrites the drop-in config
 * when plugin settings change.
 */
class Cache_Invalidator {

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function hooks() {
		// Flush cache when an event is saved, updated, trashed, or deleted.
		add_action( 'save_post_tribe_events', [ $this, 'flush_on_event_change' ], 20 );
		add_action( 'trashed_post', [ $this, 'flush_on_event_change' ], 20 );
		add_action( 'untrashed_post', [ $this, 'flush_on_event_change' ], 20 );
		add_action( 'before_delete_post', [ $this, 'flush_on_event_change' ], 20 );

		// Rewrite the drop-in config when settings are updated.
		add_action( 'update_option_' . Settings::OPTION_NAME, [ $this, 'refresh_config' ], 10, 2 );
	}

	/**
	 * Flush the page cache when an event changes.
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return void
	 */
	public function flush_on_event_change( $post_id ) {
		$post_type = get_post_type( $post_id );

		// Only flush for events (and their related post types).
		if ( 'tribe_events' !== $post_type ) {
			return;
		}

		Cache::flush();
	}

	/**
	 * Rewrite the drop-in config when settings change.
	 *
	 * @param mixed $old_value The old option value.
	 * @param mixed $new_value The new option value.
	 *
	 * @return void
	 */
	public function refresh_config( $old_value, $new_value ) {
		Cache::write_config();

		// If caching was toggled off, flush existing pages.
		$old_enabled = is_array( $old_value ) && ! empty( $old_value['enable_cache'] );
		$new_enabled = is_array( $new_value ) && ! empty( $new_value['enable_cache'] );

		if ( $old_enabled && ! $new_enabled ) {
			Cache::flush();
		}
	}
}
