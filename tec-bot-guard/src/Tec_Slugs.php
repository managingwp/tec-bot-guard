<?php
/**
 * TEC slug detection.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Tec_Slugs
 *
 * Reads the events archive slug and single-event slug from The Events
 * Calendar settings (Events → Settings → General → Viewing), falling back
 * to the TEC defaults ('events' / 'event') when TEC is not active.
 *
 * TEC stores these in its options array and exposes them via
 * tribe_get_option(): 'eventsSlug' (default 'events', plural) and
 * 'singleEventSlug' (default 'event', singular).
 */
class Tec_Slugs {

	/**
	 * The events archive slug (Events URL slug, e.g. 'events' or 'calendar').
	 *
	 * @return string
	 */
	public static function events_slug() {
		$slug = function_exists( 'tribe_get_option' )
			? tribe_get_option( 'eventsSlug', 'events' )
			: 'events';

		$slug = sanitize_title( (string) $slug );

		return '' !== $slug ? $slug : 'events';
	}

	/**
	 * The single event slug (Single event URL slug, e.g. 'event').
	 *
	 * @return string
	 */
	public static function single_event_slug() {
		$slug = function_exists( 'tribe_get_option' )
			? tribe_get_option( 'singleEventSlug', 'event' )
			: 'event';

		$slug = sanitize_title( (string) $slug );

		return '' !== $slug ? $slug : 'event';
	}
}