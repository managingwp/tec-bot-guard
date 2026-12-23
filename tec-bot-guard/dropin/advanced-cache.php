<?php
/**
 * TEC Bot Guard — advanced-cache.php drop-in.
 *
 * This file is copied to wp-content/advanced-cache.php on plugin activation.
 * It runs BEFORE WordPress core fully loads, making it the deepest
 * plugin-controlled layer. It can serve a cached response and exit() without
 * booting the rest of WordPress.
 *
 * This file is intentionally SELF-CONTAINED: it cannot use WordPress
 * functions (they are not loaded yet). It reads a config file written by the
 * plugin and stores cached pages as plain files.
 *
 * Marker: TEC_BOT_GUARD_DROPIN (used by the Activator to detect ownership).
 *
 * @package TEC_Bot_Guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	die( '-1' );
}

// Marker used by the Activator to identify this drop-in as ours.
define( 'TEC_BOT_GUARD_DROPIN', true );

/**
 * Load the cache config written by the plugin.
 *
 * @return array|null The config array, or null if unavailable/disabled.
 */
function tec_bot_guard_load_config() {
	$wp_content = defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : ( ABSPATH . 'wp-content' );
	$config_file = $wp_content . '/tec-bot-guard-cache/config.php';

	if ( ! file_exists( $config_file ) ) {
		return null;
	}

	$config = include $config_file;

	if ( ! is_array( $config ) || empty( $config['enabled'] ) ) {
		return null;
	}

	return $config;
}

/**
 * Whether the current request URI matches a protected pattern.
 *
 * @param string $uri      The request URI.
 * @param array  $patterns The protected regex patterns.
 *
 * @return bool
 */
function tec_bot_guard_is_protected( $uri, $patterns ) {
	foreach ( $patterns as $pattern ) {
		if ( @preg_match( $pattern, $uri ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Build the cache key (filename) for the current request.
 *
 * @param string $uri The request URI.
 *
 * @return string
 */
function tec_bot_guard_cache_key( $uri ) {
	return 'page-' . md5( $uri ) . '.html';
}

/**
 * Whether the current request is from a logged-in user.
 *
 * WordPress is not loaded yet at this point, so we cannot call
 * is_user_logged_in(). Instead we check for the presence of WordPress auth
 * cookies: any key starting with `wordpress_logged_in_` (present for every
 * logged-in user, not just admins) or `wp-postpass` (password-protected
 * posts). Logged-in pages embed the admin bar and personalized content, so
 * they must never be served from or written to the cache.
 *
 * @return bool
 */
function tec_bot_guard_is_logged_in() {
	if ( empty( $_COOKIE ) || ! is_array( $_COOKIE ) ) {
		return false;
	}

	foreach ( array_keys( $_COOKIE ) as $name ) {
		$name = (string) $name;
		if ( 0 === strpos( $name, 'wordpress_logged_in_' ) || 'wp-postpass' === $name ) {
			return true;
		}
	}

	return false;
}

/**
 * Try to serve a cached page. Returns true if served (and exits).
 *
 * @param array $config The cache config.
 *
 * @return bool
 */
function tec_bot_guard_serve_cache( $config ) {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';

	if ( ! tec_bot_guard_is_protected( $uri, $config['protected_patterns'] ) ) {
		return false;
	}

	// Never serve cached pages to logged-in users (admin bar, personalization).
	if ( tec_bot_guard_is_logged_in() ) {
		return false;
	}

	$cache_file = rtrim( $config['cache_dir'], '/' ) . '/' . tec_bot_guard_cache_key( $uri );

	if ( ! file_exists( $cache_file ) ) {
		return false;
	}

	// Check TTL.
	$ttl = (int) $config['cache_ttl'];
	if ( $ttl > 0 && ( time() - filemtime( $cache_file ) ) > $ttl ) {
		@unlink( $cache_file );
		return false;
	}

	$html = @file_get_contents( $cache_file );
	if ( false === $html ) {
		return false;
	}

	// Log the cache hit (buffered; flushed before exit below).
	tec_bot_guard_log( $config, 'cache_hit', [ 'status' => 200, 'note' => basename( $cache_file ) ] );

	// Serve the cached page.
	if ( ! headers_sent() ) {
		header( 'Content-Type: text/html; charset=UTF-8' );
		header( 'X-TEC-Bot-Guard: HIT' );

		// Cache hints on hits are gated behind cache_hit_headers. When off,
		// serve a plain 200 with no caching headers.
		if ( ! empty( $config['cache_hit_headers'] ) ) {
			$ttl   = max( 0, (int) $config['cache_ttl'] );
			$mtime = @filemtime( $cache_file );

			if ( $ttl > 0 ) {
				header( 'Cache-Control: public, max-age=' . $ttl );
				header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT' );
			}
			if ( false !== $mtime ) {
				header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $mtime ) . ' GMT' );
			}

			// 304 Not Modified for conditional GETs: the client's copy is at
			// least as fresh as the cache file, so answer with the cache
			// headers and no body (saves bandwidth for re-crawling bots).
			$ims = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) ? trim( (string) $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) : '';
			if ( '' !== $ims && false !== $mtime ) {
				$since = strtotime( $ims );
				if ( false !== $since && $since >= $mtime ) {
					http_response_code( 304 );
					tec_bot_guard_flush_log( $config );
					exit;
				}
			}
		}
	}

	echo $html;

	// The output-buffer callback never runs on this path (we exit), so flush
	// the buffered entry here with a single write.
	tec_bot_guard_flush_log( $config );
	exit;
}

/**
 * Build the cache meta tags for a cached page.
 *
 * Self-contained (no WP functions). Mirrors the hit-header format so the
 * HTML itself carries the same caching hints as the HTTP response. Returns
 * an empty string when the TTL is 0 (no caching hints).
 *
 * @param int $ttl Cache TTL in seconds.
 *
 * @return string The meta tag string, or '' when TTL is 0.
 */
function tec_bot_guard_cache_meta_tags( $ttl ) {
	$ttl = max( 0, (int) $ttl );
	if ( 0 === $ttl ) {
		return '';
	}

	return '<meta http-equiv="Cache-Control" content="public, max-age=' . $ttl . '" />' . "\n"
		. '<meta http-equiv="Expires" content="' . gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT" />' . "\n";
}

/**
 * Set up an output buffer to capture and cache the rendered page.
 *
 * @param array $config The cache config.
 *
 * @return void
 */
function tec_bot_guard_start_cache( $config ) {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : '';

	if ( ! tec_bot_guard_is_protected( $uri, $config['protected_patterns'] ) ) {
		return;
	}

	// Never cache pages rendered to logged-in users (admin bar, personalization).
	if ( tec_bot_guard_is_logged_in() ) {
		return;
	}

	$cache_file = rtrim( $config['cache_dir'], '/' ) . '/' . tec_bot_guard_cache_key( $uri );

	// Log the cache miss (buffered; flushed by the buffer callback at shutdown).
	tec_bot_guard_log( $config, 'cache_miss', [ 'note' => basename( $cache_file ) ] );

	ob_start(
		static function ( $buffer ) use ( $cache_file, $config ) {
			// Only cache successful, non-empty responses.
			if ( '' === trim( $buffer ) ) {
				return $buffer;
			}

			// Don't cache if the response is not a 200 (e.g. 404, redirect).
			if ( function_exists( 'http_response_code' ) && http_response_code() !== 200 ) {
				return $buffer;
			}

			// Inject cache meta tags into <head> when enabled. Baked into the
			// cache file once, so every subsequent hit (drop-in or upstream
			// cache) carries the caching hints in the HTML itself.
			if ( ! empty( $config['cache_meta_tags'] ) && false !== stripos( $buffer, '</head>' ) ) {
				$buffer = str_ireplace( '</head>', tec_bot_guard_cache_meta_tags( $config['cache_ttl'] ) . '</head>', $buffer );
			}

			$dir = dirname( $cache_file );
			if ( ! is_dir( $dir ) ) {
				@mkdir( $dir, 0755, true );
			}

			if ( @file_put_contents( $cache_file, $buffer ) ) {
				// Log the store (buffered; flushed below — the callback runs at
				// shutdown, so this is one write per request).
				tec_bot_guard_log( $config, 'cache_stored', [ 'status' => 200, 'note' => basename( $cache_file ) ] );
			}

			tec_bot_guard_flush_log( $config );

			return $buffer;
		}
	);
}

/**
 * Normalize a raw date value to YYYY-MM or YYYY-MM-DD.
 *
 * @param string $raw Raw date.
 *
 * @return string Normalized date, or '' if unparseable.
 */
function tec_bot_guard_normalize_date( $raw ) {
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
function tec_bot_guard_extract_date( $uri ) {
	$uri = (string) $uri;

	$query = parse_url( $uri, PHP_URL_QUERY );
	if ( is_string( $query ) && '' !== $query ) {
		parse_str( $query, $params );
		foreach ( [ 'eventDate', 'tribe-bar-date' ] as $key ) {
			if ( ! empty( $params[ $key ] ) && is_string( $params[ $key ] ) ) {
				$date = tec_bot_guard_normalize_date( $params[ $key ] );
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
 * @param string $date      YYYY-MM or YYYY-MM-DD, or '' (current — always in window).
 * @param int    $months    Window radius in months.
 * @param string $tz_string Timezone string (e.g. "America/New_York" or "+00:00").
 *
 * @return bool
 */
function tec_bot_guard_in_window( $date, $months, $tz_string ) {
	$date = (string) $date;
	if ( '' === $date ) {
		return true;
	}

	$months = max( 0, (int) $months );

	try {
		$tz = new DateTimeZone( $tz_string ? $tz_string : date_default_timezone_get() );
	} catch ( Exception $e ) {
		$tz = new DateTimeZone( date_default_timezone_get() );
	}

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
 * @param array  $list Array of fragments.
 *
 * @return bool
 */
function tec_bot_guard_is_bot_ua( $ua, $list ) {
	$ua = strtolower( (string) $ua );
	if ( '' === $ua ) {
		return false;
	}

	foreach ( (array) $list as $fragment ) {
		$fragment = strtolower( trim( (string) $fragment ) );
		if ( '' !== $fragment && false !== strpos( $ua, $fragment ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Buffer a log entry (no I/O — flushed once per request).
 *
 * Self-contained equivalent of Logger::log() — plain PHP only (no WP
 * functions). No-op unless logging is enabled in the config. Bounded to 10
 * entries per request (excess dropped silently).
 *
 * @param array  $config The cache config.
 * @param string $action The action taken (cache_hit, cache_miss, cache_stored).
 * @param array  $data   Extra fields (status, note, ...).
 *
 * @return void
 */
function tec_bot_guard_log( $config, $action, $data = [] ) {
	global $tec_bot_guard_log_buffer;

	if ( empty( $config['logging_enabled'] ) || empty( $config['log_dir'] ) ) {
		return;
	}
	if ( ! is_array( $tec_bot_guard_log_buffer ) ) {
		$tec_bot_guard_log_buffer = [];
	}
	if ( count( $tec_bot_guard_log_buffer ) >= 10 ) {
		return;
	}

	$entry = array_merge(
		[
			'ts'     => gmdate( 'c' ),
			'ip'     => isset( $_SERVER['REMOTE_ADDR'] ) ? trim( (string) $_SERVER['REMOTE_ADDR'] ) : '',
			'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? trim( (string) $_SERVER['REQUEST_METHOD'] ) : '',
			'uri'    => isset( $_SERVER['REQUEST_URI'] ) ? trim( (string) $_SERVER['REQUEST_URI'] ) : '',
			'ua'     => isset( $_SERVER['HTTP_USER_AGENT'] ) ? trim( (string) $_SERVER['HTTP_USER_AGENT'] ) : '',
			'action' => (string) $action,
			'layer'  => 'dropin',
		],
		(array) $data
	);

	$tec_bot_guard_log_buffer[] = $entry;
}

/**
 * Write all buffered entries with a single append.
 *
 * One fopen('a') + fwrite + fclose per request. No LOCK_EX (O_APPEND is
 * atomic for small lines), no fflush/fsync (informational log). Best-effort:
 * failures are silently dropped. Runs the size check + rotation first.
 *
 * @param array $config The cache config.
 *
 * @return void
 */
function tec_bot_guard_flush_log( $config ) {
	global $tec_bot_guard_log_buffer;

	if ( empty( $tec_bot_guard_log_buffer ) ) {
		return;
	}

	$dir = $config['log_dir'];
	if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
		$tec_bot_guard_log_buffer = [];
		return;
	}

	$file     = rtrim( $dir, '/' ) . '/tec-bot-guard.log';
	$max_size = max( 1, (int) $config['log_max_size'] ) * 1024 * 1024;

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
	foreach ( $tec_bot_guard_log_buffer as $entry ) {
		$lines .= json_encode( $entry ) . "\n";
	}
	$tec_bot_guard_log_buffer = [];

	$fp = @fopen( $file, 'a' );
	if ( false === $fp ) {
		return;
	}
	@fwrite( $fp, $lines );
	@fclose( $fp );
}

/**
 * Reject out-of-window calendar dates with 410 Gone (before WP core loads).
 *
 * @param array $config The cache config.
 *
 * @return bool True if the request was rejected (and exited).
 */
function tec_bot_guard_reject_date_window( $config ) {
	$uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
	if ( '' === $uri ) {
		return false;
	}

	// Scope: bots only → UA must match the block list.
	if ( 'all' !== $config['date_window_scope'] ) {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
		if ( ! tec_bot_guard_is_bot_ua( $ua, $config['bot_ua_list'] ) ) {
			return false;
		}
	}

	$date = tec_bot_guard_extract_date( $uri );
	if ( tec_bot_guard_in_window( $date, $config['window_months'], $config['timezone_string'] ) ) {
		return false;
	}

	// Out of window → 410 Gone.
	if ( ! headers_sent() ) {
		if ( ! empty( $config['cache_headers'] ) ) {
			$ttl = max( 0, (int) $config['cache_ttl'] );
			if ( $ttl > 0 ) {
				header( 'Cache-Control: public, max-age=' . $ttl );
				header( 'Expires: ' . gmdate( 'D, d M Y H:i:s', time() + $ttl ) . ' GMT' );
			}
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
	}

	http_response_code( 410 );
	echo '410 Gone';
	exit;
}

// --- Main drop-in logic ---
//
// Wrapped in a test guard so PHPUnit can include this file (defining
// TEC_BOT_GUARD_DROPIN_TEST) and call the pure helpers without executing
// the request-time logic.

if ( ! defined( 'TEC_BOT_GUARD_DROPIN_TEST' ) ) {
	$tec_bot_guard_config = tec_bot_guard_load_config();

	if ( null !== $tec_bot_guard_config ) {
		// 1. Try to serve a cached copy (cheapest path — no WP boot).
		if ( tec_bot_guard_serve_cache( $tec_bot_guard_config ) ) {
			// Served; tec_bot_guard_serve_cache() exits.
		}

		// 2. Date window: reject out-of-window dates before WP boots.
		if ( ! empty( $tec_bot_guard_config['date_window_enabled'] )
			&& in_array( 'dropin', (array) $tec_bot_guard_config['date_window_layers'], true ) ) {
			tec_bot_guard_reject_date_window( $tec_bot_guard_config );
		}

		// 3. Otherwise, capture output to cache it for next time.
		tec_bot_guard_start_cache( $tec_bot_guard_config );
	}
}
