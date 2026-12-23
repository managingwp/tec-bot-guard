<?php
/**
 * Date window (canonical window) logic.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Date_Window
 *
 * Extracts a date from a TEC URL and decides whether it falls inside the
 * canonical window (current month ± N months). Mirrors the approach used by
 * the Calendar Crawl Guard plugin: dates outside the window are rejected with
 * 410 Gone so crawlers stop walking the infinite date tree.
 */
class Date_Window {

	/**
	 * Extract a YYYY-MM or YYYY-MM-DD date from a request URI.
	 *
	 * Checks query parameters first (eventDate, tribe-bar-date), then falls
	 * back to scanning path segments for date-shaped strings (pretty
	 * permalinks like /events/2024-04-09/ or /events/2024-04/).
	 *
	 * @param string $uri Request URI (path + query string).
	 *
	 * @return string YYYY-MM or YYYY-MM-DD, or '' when no date is present
	 *                (meaning "current", always in window).
	 */
	public static function extract_date( $uri ) {
		$uri = (string) $uri;

		// Query parameters (ugly form and tribe-bar-date).
		$query = parse_url( $uri, PHP_URL_QUERY );
		if ( is_string( $query ) && '' !== $query ) {
			parse_str( $query, $params );
			foreach ( [ 'eventDate', 'tribe-bar-date' ] as $key ) {
				if ( ! empty( $params[ $key ] ) && is_string( $params[ $key ] ) ) {
					$date = self::normalize( $params[ $key ] );
					if ( '' !== $date ) {
						return $date;
					}
				}
			}
		}

		// Path segments (pretty permalinks).
		$path = (string) parse_url( $uri, PHP_URL_PATH );
		if ( preg_match( '#/(\d{4}-\d{2}(?:-\d{2})?)/?#', $path, $m ) ) {
			return $m[1];
		}

		return '';
	}

	/**
	 * Normalize a raw date value to YYYY-MM or YYYY-MM-DD.
	 *
	 * @param string $raw Raw date.
	 *
	 * @return string Normalized date, or '' if unparseable.
	 */
	private static function normalize( $raw ) {
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		// Already YYYY-MM-DD or YYYY-MM.
		if ( preg_match( '/^\d{4}-\d{2}(-\d{2})?$/', $raw ) ) {
			return $raw;
		}

		// m-d-Y (TEC tribe-bar-date sometimes arrives in this form).
		if ( preg_match( '#^(\d{1,2})-(\d{1,2})-(\d{4})$#', $raw, $m ) ) {
			return sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[1], (int) $m[2] );
		}

		// Fallback.
		$ts = strtotime( $raw );
		if ( false !== $ts ) {
			return gmdate( 'Y-m-d', $ts );
		}

		return '';
	}

	/**
	 * Whether a date falls inside the canonical window.
	 *
	 * @param string $date   YYYY-MM or YYYY-MM-DD, or '' (current — always in window).
	 * @param int    $months Window radius in months.
	 *
	 * @return bool
	 */
	public static function in_window( $date, $months ) {
		$date = (string) $date;
		if ( '' === $date ) {
			return true;
		}

		$months = max( 0, (int) $months );
		$tz     = function_exists( 'wp_timezone' ) ? wp_timezone() : new \DateTimeZone( 'UTC' );

		try {
			$now   = new \DateTimeImmutable( 'now', $tz );
			$start = $now->modify( 'first day of this month' )->modify( "-{$months} months" )->setTime( 0, 0, 0 );
			// End = last day of the +N month. Computed from day 1 to avoid
			// PHP's month-overflow (e.g. Aug 31 + 6 months → Mar 3).
			$end = $now->modify( 'first day of this month' )->modify( '+' . ( $months + 1 ) . ' months' )->modify( '-1 day' )->setTime( 23, 59, 59 );

			if ( preg_match( '/^\d{4}-\d{2}$/', $date ) ) {
				$d = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . '-01 00:00:00', $tz );
			} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				$d = \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' 00:00:00', $tz );
			} else {
				return false;
			}

			if ( ! $d ) {
				return false;
			}

			return ( $d >= $start && $d <= $end );
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Whether the date in a request URI is outside the canonical window.
	 *
	 * @param string $uri    Request URI.
	 * @param int    $months Window radius in months.
	 *
	 * @return bool
	 */
	public static function is_out_of_window( $uri, $months ) {
		$date = self::extract_date( $uri );
		return ! self::in_window( $date, $months );
	}
}