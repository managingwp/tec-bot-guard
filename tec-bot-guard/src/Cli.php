<?php
/**
 * WP-CLI commands for the TEC Bot Guard plugin.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Cli
 *
 * Provides WP-CLI commands for managing the plugin:
 *
 *   wp tec-bot-guard status          Show plugin status and settings.
 *   wp tec-bot-guard flush-cache     Flush the page cache.
 *   wp tec-bot-guard block <ip>      Block an IP address (rate-limit).
 *   wp tec-bot-guard unblock <ip>    Unblock an IP address.
 *   wp tec-bot-guard test <url>      Test whether a URL is protected.
 *   wp tec-bot-guard seed-events     Seed test events across a wide date range.
 */
class Cli {

	/**
	 * Register the WP-CLI commands.
	 *
	 * @return void
	 */
	public static function register() {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		\WP_CLI::add_command( 'tec-bot-guard status', [ __CLASS__, 'cmd_status' ] );
		\WP_CLI::add_command( 'tec-bot-guard flush-cache', [ __CLASS__, 'cmd_flush_cache' ] );
		\WP_CLI::add_command( 'tec-bot-guard block', [ __CLASS__, 'cmd_block' ] );
		\WP_CLI::add_command( 'tec-bot-guard unblock', [ __CLASS__, 'cmd_unblock' ] );
		\WP_CLI::add_command( 'tec-bot-guard test', [ __CLASS__, 'cmd_test' ] );
		\WP_CLI::add_command( 'tec-bot-guard log status', [ __CLASS__, 'cmd_log_status' ] );
		\WP_CLI::add_command( 'tec-bot-guard log path', [ __CLASS__, 'cmd_log_path' ] );
		\WP_CLI::add_command( 'tec-bot-guard log tail', [ __CLASS__, 'cmd_log_tail' ] );
		\WP_CLI::add_command( 'tec-bot-guard log clear', [ __CLASS__, 'cmd_log_clear' ] );
		\WP_CLI::add_command( 'tec-bot-guard seed-events', [ __CLASS__, 'cmd_seed_events' ] );
	}

	/**
	 * Show plugin status and settings.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard status
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_status( $args, $assoc_args ) {
		$options = Settings::get_options();

		\WP_CLI::log( 'TEC Bot Guard status:' );
		\WP_CLI::log( '  Enabled:            ' . ( $options['enabled'] ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Bot blocking:       ' . ( $options['block_bots'] ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Caching:            ' . ( $options['enable_cache'] ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Rate limiting:      ' . ( $options['enable_rate_limit'] ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Disable iCal:       ' . ( $options['disable_ical'] ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Disable Outlook:    ' . ( $options['disable_outlook_ical'] ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Rate limit/min:     ' . $options['rate_limit_per_min'] );
		\WP_CLI::log( '  Cache TTL (s):      ' . $options['cache_ttl'] );

		// Drop-in / mu-plugin status.
		$wp_content = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ( ABSPATH . 'wp-content' );
		\WP_CLI::log( '  Drop-in installed:  ' . ( file_exists( $wp_content . '/advanced-cache.php' ) ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Mu-plugin installed: ' . ( file_exists( $wp_content . '/mu-plugins/tec-bot-guard-mu.php' ) ? 'yes' : 'no' ) );
		\WP_CLI::log( '  WP_CACHE defined:   ' . ( defined( 'WP_CACHE' ) && WP_CACHE ? 'yes' : 'no' ) );
	}

	/**
	 * Flush the page cache.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard flush-cache
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_flush_cache( $args, $assoc_args ) {
		Cache::flush();
		\WP_CLI::success( 'Page cache flushed.' );
	}

	/**
	 * Block an IP address (add to the rate-limit blocklist).
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard block 192.168.1.100
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_block( $args, $assoc_args ) {
		if ( empty( $args[0] ) ) {
			\WP_CLI::error( 'Usage: wp tec-bot-guard block <ip>' );
		}

		$ip = sanitize_text_field( $args[0] );
		$key = 'tec_bot_guard_blocked_' . md5( $ip );

		// Set a very high counter so the rate limiter blocks immediately.
		set_transient( $key, PHP_INT_MAX, DAY_IN_SECONDS );

		\WP_CLI::success( "Blocked IP: $ip" );
	}

	/**
	 * Unblock an IP address.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard unblock 192.168.1.100
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_unblock( $args, $assoc_args ) {
		if ( empty( $args[0] ) ) {
			\WP_CLI::error( 'Usage: wp tec-bot-guard unblock <ip>' );
		}

		$ip = sanitize_text_field( $args[0] );
		$key = 'tec_bot_guard_blocked_' . md5( $ip );

		delete_transient( $key );

		\WP_CLI::success( "Unblocked IP: $ip" );
	}

	/**
	 * Test whether a URL is protected.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard test "/events/list/?tribe-bar-date=2024-04-09"
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_test( $args, $assoc_args ) {
		if ( empty( $args[0] ) ) {
			\WP_CLI::error( 'Usage: wp tec-bot-guard test <uri>' );
		}

		$uri = sanitize_text_field( $args[0] );
		$detector = new Bot_Detector( $uri, '' );

		if ( $detector->is_protected_url() ) {
			\WP_CLI::success( "URL is protected: $uri" );
		} else {
			\WP_CLI::warning( "URL is NOT protected: $uri" );
		}
	}

	/**
	 * Show request-logging status.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard log status
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_log_status( $args, $assoc_args ) {
		$log_dir = Logger::log_dir();
		$log_file = Logger::log_file();

		\WP_CLI::log( 'Request logging status:' );
		\WP_CLI::log( '  Enabled:        ' . ( Settings::get( 'logging_enabled', false ) ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Active:         ' . ( Logger::is_active() ? 'yes' : 'no' ) );
		\WP_CLI::log( '  Directory:      ' . ( false === $log_dir ? '(none — not writable)' : $log_dir ) );
		\WP_CLI::log( '  Log file:       ' . ( '' === $log_file ? '(none)' : $log_file ) );
		\WP_CLI::log( '  File size:      ' . ( '' !== $log_file && file_exists( $log_file ) ? size_format( filesize( $log_file ) ) : '0 B' ) );
		\WP_CLI::log( '  Entries:        ' . number_format_i18n( Logger::entry_count() ) );
		\WP_CLI::log( '  Max size (MB):  ' . (int) Settings::get( 'log_max_size', 5 ) );
	}

	/**
	 * Print the resolved log path.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard log path
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_log_path( $args, $assoc_args ) {
		$log_file = Logger::log_file();

		if ( '' === $log_file ) {
			\WP_CLI::error( 'No writable log directory found. Enable logging and check permissions.' );
		}

		\WP_CLI::log( $log_file );
	}

	/**
	 * Print the last N log entries (JSONL), newest first.
	 *
	 * ## OPTIONS
	 *
	 * [--lines=<n>]
	 * : Number of entries to print. Default: 50.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard log tail
	 *     wp tec-bot-guard log tail --lines=10
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_log_tail( $args, $assoc_args ) {
		$lines = isset( $assoc_args['lines'] ) ? max( 1, (int) $assoc_args['lines'] ) : 50;

		$entries = Logger::read_tail( $lines );

		if ( empty( $entries ) ) {
			\WP_CLI::log( 'No log entries yet.' );
			return;
		}

		foreach ( $entries as $entry ) {
			\WP_CLI::log( wp_json_encode( $entry ) );
		}
	}

	/**
	 * Clear (truncate) the request log.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard log clear
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_log_clear( $args, $assoc_args ) {
		if ( Logger::clear() ) {
			\WP_CLI::success( 'Request log cleared.' );
		} else {
			\WP_CLI::error( 'Failed to clear the request log.' );
		}
	}

	/**
	 * Seed a spread of test events across a wide date range.
	 *
	 * Creates events with dates evenly spaced from -$months to +$months
	 * around today, so the plugin's date-window behavior (default: current
	 * month ±6 months) can be tested end-to-end with real content.
	 *
	 * Idempotent: skips when enough tribe_events already exist. Use --force
	 * to delete previously seeded events (marked with _tec_bot_guard_seed)
	 * and re-create them.
	 *
	 * ## OPTIONS
	 *
	 * [--count=<n>]
	 * : Number of events to create. Default: 50.
	 *
	 * [--months=<n>]
	 * : Spread range in months (min 7 so the ±6-month window edge is crossed).
	 *   Default: 12.
	 *
	 * [--force]
	 * : Delete existing seed events before re-creating.
	 *
	 * ## EXAMPLES
	 *
	 *     wp tec-bot-guard seed-events
	 *     wp tec-bot-guard seed-events --count=100 --months=24
	 *     wp tec-bot-guard seed-events --force
	 *
	 * @param array $args       Positional args.
	 * @param array $assoc_args Associative args.
	 *
	 * @return void
	 */
	public static function cmd_seed_events( $args, $assoc_args ) {
		$count  = isset( $assoc_args['count'] ) ? max( 1, (int) $assoc_args['count'] ) : 50;
		$months = isset( $assoc_args['months'] ) ? max( 7, (int) $assoc_args['months'] ) : 12;
		$force  = isset( $assoc_args['force'] ) && $assoc_args['force'];

		// Idempotent: skip when enough events already exist (unless --force).
		if ( ! $force ) {
			$existing = wp_count_posts( 'tribe_events' );
			$publish  = isset( $existing->publish ) ? (int) $existing->publish : 0;
			if ( $publish >= $count ) {
				\WP_CLI::log( sprintf( 'Already seeded (%d events present); use --force to re-seed.', $publish ) );
				return;
			}
		}

		// --force: remove previously seeded events (marked with _tec_bot_guard_seed).
		if ( $force ) {
			$old = get_posts( [
				'post_type'   => 'tribe_events',
				'post_status' => 'any',
				'meta_key'    => '_tec_bot_guard_seed',
				'numberposts' => -1,
				'fields'      => 'ids',
			] );
			foreach ( $old as $post_id ) {
				wp_delete_post( $post_id, true );
			}
			if ( $old ) {
				\WP_CLI::log( sprintf( 'Removed %d previously seeded events.', count( $old ) ) );
			}
		}

		$dates   = self::seed_event_dates( $count, $months );
		$tz_name = get_option( 'timezone_string' ) ?: 'UTC';

		foreach ( $dates as $i => $d ) {
			$post_id = wp_insert_post( [
				'post_type'    => 'tribe_events',
				'post_title'   => sprintf( 'Seed Event %d', $i + 1 ),
				'post_status'  => 'publish',
				'post_content' => 'Seeded test event for the TEC Bot Guard test environment.',
			], true );

			if ( is_wp_error( $post_id ) ) {
				\WP_CLI::warning( sprintf( 'Failed to create event %d: %s', $i + 1, $post_id->get_error_message() ) );
				continue;
			}

			update_post_meta( $post_id, '_EventStartDate', $d['start'] );
			update_post_meta( $post_id, '_EventEndDate', $d['end'] );
			update_post_meta( $post_id, '_EventStartDateUTC', $d['start_utc'] );
			update_post_meta( $post_id, '_EventEndDateUTC', $d['end_utc'] );
			update_post_meta( $post_id, '_EventTimezone', $tz_name );
			update_post_meta( $post_id, '_EventDuration', 7200 );
			update_post_meta( $post_id, '_tec_bot_guard_seed', 1 );
		}

		\WP_CLI::success( sprintf(
			'Seeded %d events from %s to %s (%s).',
			count( $dates ),
			$dates[0]['start'],
			$dates[ count( $dates ) - 1 ]['start'],
			$tz_name
		) );
	}

	/**
	 * Build a deterministic spread of event start/end dates.
	 *
	 * Pure helper (no WP_CLI calls) so it is unit-testable without booting
	 * WordPress. Month offsets are evenly spaced from -$months to +$months,
	 * guaranteeing coverage beyond the plugin's default ±6-month date window.
	 * Days of month vary so events don't all land on the same day.
	 *
	 * @param int                   $count  Number of events (>= 1).
	 * @param int                   $months Spread range in months (>= 1).
	 * @param DateTimeImmutable|null $now    Reference "today" (defaults to now).
	 *
	 * @return array[] List of ['start', 'end', 'start_utc', 'end_utc'] in Y-m-d H:i:s.
	 */
	public static function seed_event_dates( $count, $months, $now = null ) {
		$count  = max( 1, (int) $count );
		$months = max( 1, (int) $months );

		$tz_name = get_option( 'timezone_string' );
		$tz      = $tz_name ? new \DateTimeZone( $tz_name ) : new \DateTimeZone( 'UTC' );

		if ( null === $now ) {
			$now = new \DateTimeImmutable( 'now', $tz );
		} else {
			// Interpret "today" in the site's timezone.
			$now = $now->setTimezone( $tz );
		}

		$utc   = new \DateTimeZone( 'UTC' );
		$dates = [];

		for ( $i = 0; $i < $count; $i++ ) {
			// Evenly spaced month offsets from -$months to +$months.
			$offset = ( 1 === $count ) ? 0 : (int) round( -$months + ( 2 * $months * $i ) / ( $count - 1 ) );
			// Vary the day of month so events don't all land on the same day.
			$day = ( $i * 7 ) % 28 + 1;

			$month = $now->modify( sprintf( '%+d months', $offset ) );
			$start = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'm' ), $day )->setTime( 10, 0, 0 );
			$end   = $start->setTime( 12, 0, 0 );

			$dates[] = [
				'start'     => $start->format( 'Y-m-d H:i:s' ),
				'end'       => $end->format( 'Y-m-d H:i:s' ),
				'start_utc' => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
				'end_utc'   => $end->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			];
		}

		return $dates;
	}
}
