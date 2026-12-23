<?php
/**
 * Plugin Name: TEC Bot Guard — Must-Use
 * Description: Early protection layer for TEC Bot Guard. Runs before The Events Calendar loads to block bots and rate-limit dynamic event URLs.
 * Version: 1.0.0
 * Author: TEC Bot Guard Contributors
 * Text Domain: tec-bot-guard
 *
 * This file is copied to wp-content/mu-plugins/tec-bot-guard-mu.php on plugin
 * activation. It is loaded by WordPress before regular plugins, so it can
 * short-circuit on plugins_loaded before TEC boots.
 *
 * This file is intentionally SELF-CONTAINED: it runs before the companion
 * plugin's classes are loaded, so it reads the plugin options directly from
 * the database and uses only WordPress core functions.
 *
 * @package TEC_Bot_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

/**
 * Read the TEC Bot Guard options.
 *
 * @return array
 */
function tec_bot_guard_mu_options() {
	$defaults = [
		'enabled'            => true,
		'enable_rate_limit'  => true,
		'rate_limit_per_min' => 30,
		'rate_limit_status'  => 429,
		'protected_patterns' => '',
		// Date window (canonical window).
		'date_window_enabled'  => false,
		'window_months'        => 6,
		'date_window_scope'    => 'bots', // 'bots' | 'all'
		'date_window_layers'   => [ 'mu' ], // 'mu' | 'blocker' | 'dropin'
		// Cache headers on rejects.
		'cache_headers'        => true,
		'cache_ttl'            => 3600,
		'bot_ua_list'          => '',
		// Request logging (opt-in, disabled by default).
		'logging_enabled'      => false,
		'log_dir'              => '',
		'log_max_size'         => 5,
	];

	$saved = get_option( 'tec_bot_guard_options', [] );
	$saved = is_array( $saved ) ? $saved : [];

	return wp_parse_args( $saved, $defaults );
}

/**
 * Get the client IP address.
 *
 * @return string
 */
function tec_bot_guard_mu_client_ip() {
	$ip = '';

	if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
		$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
	}

	return $ip;
}

/**
 * Whether the current request URI matches a protected pattern.
 *
 * @param string $uri      The request URI.
 * @param string $patterns Newline-separated regex patterns.
 *
 * @return bool
 */
function tec_bot_guard_mu_is_protected( $uri, $patterns ) {
	$patterns = array_filter( array_map( 'trim', explode( "\n", $patterns ) ) );

	foreach ( $patterns as $pattern ) {
		if ( @preg_match( $pattern, $uri ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Rate-limit the current request by IP.
 *
 * @return void
 */
function tec_bot_guard_mu_rate_limit() {
	$options = tec_bot_guard_mu_options();

	if ( empty( $options['enabled'] ) || empty( $options['enable_rate_limit'] ) ) {
		return;
	}

	$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';

	if ( ! tec_bot_guard_mu_is_protected( $uri, $options['protected_patterns'] ) ) {
		return;
	}

	$ip = tec_bot_guard_mu_client_ip();
	if ( '' === $ip ) {
		return;
	}

	$limit = max( 1, (int) $options['rate_limit_per_min'] );
	$key   = 'tec_bot_guard_rl_' . md5( $ip . '|' . $uri );

	$count = (int) get_transient( $key );

	if ( $count >= $limit ) {
		$status = (int) $options['rate_limit_status'];
		$status = in_array( $status, [ 429, 403 ], true ) ? $status : 429;

		// Log the rate-limit rejection (buffered; flushed at shutdown).
		if ( ! empty( $options['logging_enabled'] ) ) {
			tec_bot_guard_mu_log( 'rate_limited', [ 'status' => $status, 'layer' => 'mu' ] );
		}

		status_header( $status );
		nocache_headers();
		header( 'Retry-After: 60' );

		$message = 429 === $status
			? __( 'Too Many Requests', 'tec-bot-guard' )
			: __( 'Forbidden', 'tec-bot-guard' );

		wp_die(
			esc_html( $message ),
			esc_html( $message ),
			[ 'response' => $status ]
		);
	}

	// Increment the counter (expires after 60 seconds).
	set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
}

/**
 * Get the site timezone (WP core equivalent, safe before TEC loads).
 *
 * @return DateTimeZone
 */
function tec_bot_guard_mu_timezone() {
	if ( function_exists( 'wp_timezone' ) ) {
		return wp_timezone();
	}

	$tz = get_option( 'timezone_string' );
	if ( $tz ) {
		try {
			return new DateTimeZone( $tz );
		} catch ( Exception $e ) {
			// Fall through to offset-based timezone.
		}
	}

	$offset = (float) get_option( 'gmt_offset', 0 );
	$hours  = (int) floor( $offset );
	$mins   = (int) round( 60 * ( $offset - $hours ) );

	return new DateTimeZone( sprintf( '%+03d:%02d', $hours, $mins ) );
}

/**
 * Normalize a raw date value to YYYY-MM or YYYY-MM-DD.
 *
 * @param string $raw Raw date.
 *
 * @return string Normalized date, or '' if unparseable.
 */
function tec_bot_guard_mu_normalize_date( $raw ) {
	$raw = trim( (string) $raw );
	if ( '' === $raw ) {
		return '';
	}

	if ( preg_match( '/^\d{4}-\d{2}(-\d{2})?$/', $raw ) ) {
		return $raw;
	}

	// m-d-Y (TEC tribe-bar-date sometimes arrives in this form).
	if ( preg_match( '#^(\d{1,2})-(\d{1,2})-(\d{4})$#', $raw, $m ) ) {
		return sprintf( '%04d-%02d-%02d', (int) $m[3], (int) $m[1], (int) $m[2] );
	}

	$ts = strtotime( $raw );
	if ( false !== $ts ) {
		return gmdate( 'Y-m-d', $ts );
	}

	return '';
}

/**
 * Extract a YYYY-MM or YYYY-MM-DD date from a request URI.
 *
 * @param string $uri Request URI (path + query string).
 *
 * @return string Normalized date, or '' when no date is present.
 */
function tec_bot_guard_mu_extract_date( $uri ) {
	$uri = (string) $uri;

	$query = parse_url( $uri, PHP_URL_QUERY );
	if ( is_string( $query ) && '' !== $query ) {
		parse_str( $query, $params );
		foreach ( [ 'eventDate', 'tribe-bar-date' ] as $key ) {
			if ( ! empty( $params[ $key ] ) && is_string( $params[ $key ] ) ) {
				$date = tec_bot_guard_mu_normalize_date( $params[ $key ] );
				if ( '' !== $date ) {
					return $date;
				}
			}
		}
	}

	$path = (string) parse_url( $uri, PHP_URL_PATH );
	if ( preg_match( '#/(\d{4}-\d{2}(?:-\d{2})?)/?#', $path, $m ) ) {
		return $m[1];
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
function tec_bot_guard_mu_in_window( $date, $months ) {
	$date = (string) $date;
	if ( '' === $date ) {
		return true;
	}

	$months = max( 0, (int) $months );
	$tz     = tec_bot_guard_mu_timezone();

	try {
		$now   = new DateTimeImmutable( 'now', $tz );
		$start = $now->modify( 'first day of this month' )->modify( "-{$months} months" )->setTime( 0, 0, 0 );
		// End = last day of the +N month. Computed from day 1 to avoid
		// PHP's month-overflow (e.g. Aug 31 + 6 months → Mar 3).
		$end = $now->modify( 'first day of this month' )->modify( '+' . ( $months + 1 ) . ' months' )->modify( '-1 day' )->setTime( 23, 59, 59 );

		if ( preg_match( '/^\d{4}-\d{2}$/', $date ) ) {
			$d = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . '-01 00:00:00', $tz );
		} elseif ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$d = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $date . ' 00:00:00', $tz );
		} else {
			return false;
		}

		if ( ! $d ) {
			return false;
		}

		return ( $d >= $start && $d <= $end );
	} catch ( Exception $e ) {
		return false;
	}
}

/**
 * Whether a user-agent matches the bot block list (substring, case-insensitive).
 *
 * @param string $ua   User-agent.
 * @param string $list Newline-separated fragments.
 *
 * @return bool
 */
function tec_bot_guard_mu_is_bot_ua( $ua, $list ) {
	$ua = strtolower( (string) $ua );
	if ( '' === $ua ) {
		return false;
	}

	$list = array_filter( array_map( 'trim', explode( "\n", (string) $list ) ) );
	foreach ( $list as $fragment ) {
		if ( '' !== $fragment && false !== strpos( $ua, strtolower( $fragment ) ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Enforce the date window: reject out-of-window calendar dates with 410 Gone.
 *
 * Runs on plugins_loaded before TEC loads. Self-contained — reads options
 * directly from the DB and uses only WP core functions.
 *
 * @return void
 */
function tec_bot_guard_mu_date_window() {
	$options = tec_bot_guard_mu_options();

	if ( empty( $options['enabled'] ) || empty( $options['date_window_enabled'] ) ) {
		return;
	}
	if ( ! in_array( 'mu', (array) $options['date_window_layers'], true ) ) {
		return;
	}

	$uri = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
	if ( '' === $uri ) {
		return;
	}

	// Scope: bots only → UA must match the block list.
	if ( 'all' !== $options['date_window_scope'] ) {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( ! tec_bot_guard_mu_is_bot_ua( $ua, $options['bot_ua_list'] ) ) {
			return;
		}
	}

	$date = tec_bot_guard_mu_extract_date( $uri );
	if ( tec_bot_guard_mu_in_window( $date, (int) $options['window_months'] ) ) {
		return;
	}

	// Out of window → 410 Gone.
	if ( ! headers_sent() ) {
		if ( ! empty( $options['cache_headers'] ) ) {
			$ttl = max( 0, (int) $options['cache_ttl'] );
			if ( $ttl > 0 ) {
				header( 'Cache-Control: public, max-age=' . $ttl );
				header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT' );
			}
		} else {
			nocache_headers();
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
	}

	status_header( 410 );
	echo '410 Gone';
	exit;
}

/**
 * Resolve the log directory (auto-detected, outside the WP root).
 *
 * Mirrors the plugin's Logger::log_dir() resolution order, self-contained:
 *  1. Manual override from options (log_dir).
 *  2. dirname( ABSPATH ) . '/tec-bot-guard-logs' — sibling of the web root.
 *  3. WP_CONTENT_DIR . '/tec-bot-guard-logs' — wp-content fallback.
 *
 * @return string|false The resolved directory, or false when none is writable.
 */
function tec_bot_guard_mu_log_dir() {
	$options  = tec_bot_guard_mu_options();
	$override = trim( (string) $options['log_dir'] );

	if ( '' !== $override ) {
		if ( ! is_dir( $override ) ) {
			@mkdir( $override, 0755, true );
		}
		if ( is_dir( $override ) && is_writable( $override ) ) {
			return $override;
		}

		return false;
	}

	$candidates = [];

	if ( defined( 'ABSPATH' ) ) {
		// Normalize (realpath) so a trailing '/..' or symlink in ABSPATH
		// resolves to the real web root before taking its parent.
		$abspath = ABSPATH;
		$real    = realpath( $abspath );
		if ( false !== $real ) {
			$abspath = $real;
		}
		$candidates[] = rtrim( dirname( rtrim( $abspath, '/' ) ), '/' ) . '/tec-bot-guard-logs';
	}
	if ( defined( 'WP_CONTENT_DIR' ) ) {
		$candidates[] = WP_CONTENT_DIR . '/tec-bot-guard-logs';
	}

	foreach ( $candidates as $dir ) {
		if ( ! is_dir( $dir ) ) {
			@mkdir( $dir, 0755, true );
		}
		// is_dir() guard: a plain file blocking the path must be skipped.
		if ( is_dir( $dir ) && is_writable( $dir ) ) {
			return $dir;
		}
	}

	return false;
}

/**
 * Buffer a log entry (no I/O — flushed once at shutdown).
 *
 * Self-contained equivalent of Logger::log(). No-op unless logging is
 * enabled. Bounded to 10 entries per request (excess dropped silently).
 *
 * @param string $action The action taken (rate_limited, ...).
 * @param array  $data   Extra fields (status, layer, ...).
 *
 * @return void
 */
function tec_bot_guard_mu_log( $action, $data = [] ) {
	global $tec_bot_guard_mu_log_buffer;

	if ( ! is_array( $tec_bot_guard_mu_log_buffer ) ) {
		$tec_bot_guard_mu_log_buffer = [];
	}

	$options = tec_bot_guard_mu_options();
	if ( empty( $options['enabled'] ) || empty( $options['logging_enabled'] ) ) {
		return;
	}
	if ( count( $tec_bot_guard_mu_log_buffer ) >= 10 ) {
		return;
	}

	$entry = array_merge(
		[
			'ts'     => gmdate( 'c' ),
			'ip'     => tec_bot_guard_mu_client_ip(),
			'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '',
			'uri'    => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
			'ua'     => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
			'action' => (string) $action,
		],
		(array) $data
	);

	$tec_bot_guard_mu_log_buffer[] = $entry;
}

/**
 * Write all buffered entries with a single append.
 *
 * One fopen('a') + fwrite + fclose per request. No LOCK_EX (O_APPEND is
 * atomic for small lines), no fflush/fsync (informational log). Best-effort:
 * failures are silently dropped. Runs the size check + rotation first.
 *
 * @return void
 */
function tec_bot_guard_mu_flush() {
	global $tec_bot_guard_mu_log_buffer;

	if ( empty( $tec_bot_guard_mu_log_buffer ) ) {
		return;
	}

	$dir = tec_bot_guard_mu_log_dir();
	if ( false === $dir ) {
		$tec_bot_guard_mu_log_buffer = [];
		return;
	}

	$file     = $dir . '/tec-bot-guard.log';
	$options  = tec_bot_guard_mu_options();
	$max_size = max( 1, (int) $options['log_max_size'] ) * 1024 * 1024;

	// Rotate first (keep 5 files: .log, .log.1 ... .log.4).
	if ( file_exists( $file ) && filesize( $file ) >= $max_size ) {
		for ( $i = 3; $i >= 1; $i-- ) {
			$from = $file . '.' . $i;
			$to   = $file . '.' . ( $i + 1 );
			if ( file_exists( $from ) ) {
				@rename( $from, $to );
			}
		}
		@rename( $file, $file . '.1' );
	}

	$lines = '';
	foreach ( $tec_bot_guard_mu_log_buffer as $entry ) {
		$lines .= wp_json_encode( $entry ) . "\n";
	}
	$tec_bot_guard_mu_log_buffer = [];

	$fp = @fopen( $file, 'a' );
	if ( false === $fp ) {
		return;
	}
	@fwrite( $fp, $lines );
	@fclose( $fp );
}

// Run the date window check before the rate limiter (410s take precedence
// over 429s), and both before TEC (and other plugins) load.
add_action( 'plugins_loaded', 'tec_bot_guard_mu_date_window', 1 );
add_action( 'plugins_loaded', 'tec_bot_guard_mu_rate_limit', 1 );

// Flush buffered log entries at shutdown — fires even after wp_die()/exit.
register_shutdown_function( 'tec_bot_guard_mu_flush' );
