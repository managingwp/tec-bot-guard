<?php
/**
 * Request logger for the TEC Bot Guard plugin.
 *
 * @package TEC_Bot_Guard
 */

namespace TEC_Bot_Guard;

/**
 * Class Logger
 *
 * Logs every request to a protected TEC URL and what the plugin did with it.
 *
 * Performance design (informational log — must never slow the app):
 *  - Entries are buffered in memory and flushed ONCE per request with a
 *    single fopen('a') + fwrite + fclose. No per-entry syscalls.
 *  - No LOCK_EX: O_APPEND is atomic for small lines on POSIX, and locking
 *    would serialize concurrent bot requests.
 *  - No fflush/fsync: data lands in the OS page cache; a crash may lose the
 *    last few entries — acceptable for an informational log.
 *  - Best-effort: all writes are @-suppressed; a failed write is silently
 *    dropped and never affects the response.
 *  - Bounded memory: max 10 buffered entries per request.
 *
 * The log lives OUTSIDE the WordPress root by default (a sibling of the web
 * root), auto-detected. Fallback: wp-content/tec-bot-guard-logs with
 * .htaccess protection.
 */
class Logger {

	/**
	 * The log directory name (relative to the WP root's parent or wp-content).
	 *
	 * @var string
	 */
	const LOG_DIR_NAME = 'tec-bot-guard-logs';

	/**
	 * The log filename.
	 *
	 * @var string
	 */
	const LOG_FILENAME = 'tec-bot-guard.log';

	/**
	 * Max buffered entries per request (excess dropped silently).
	 *
	 * @var int
	 */
	const MAX_BUFFER = 10;

	/**
	 * Max entries read by the viewer (bounded memory).
	 *
	 * @var int
	 */
	const MAX_READ = 10000;

	/**
	 * In-memory buffer of entries for the current request.
	 *
	 * @var array
	 */
	private static $buffer = [];

	/**
	 * Whether the current request already flushed.
	 *
	 * @var bool
	 */
	private static $flushed = false;

	/**
	 * Resolve the log directory (auto-detected, outside the WP root).
	 *
	 * Resolution order:
	 *  1. Manual override from settings (log_dir).
	 *  2. dirname( ABSPATH ) . '/tec-bot-guard-logs' — a sibling of the web
	 *     root, inherently protected (not web-accessible).
	 *  3. WP_CONTENT_DIR . '/tec-bot-guard-logs' — inside wp-content,
	 *     protected with .htaccess + index.php.
	 *
	 * The first writable candidate wins; the directory is created if needed.
	 *
	 * @return string|false The resolved directory, or false when none is writable.
	 */
	public static function log_dir() {
		$override = Settings::get( 'log_dir', '' );
		if ( '' !== $override ) {
			if ( ! is_dir( $override ) ) {
				wp_mkdir_p( $override );
			}
			if ( is_writable( $override ) ) {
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
			$candidates[] = rtrim( dirname( rtrim( $abspath, '/' ) ), '/' ) . '/' . self::LOG_DIR_NAME;
		}
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$candidates[] = WP_CONTENT_DIR . '/' . self::LOG_DIR_NAME;
		}

		foreach ( $candidates as $dir ) {
			if ( ! is_dir( $dir ) ) {
				wp_mkdir_p( $dir );
			}
			// is_dir() guard: a plain file blocking the path must be skipped
			// (is_writable() alone would accept it).
			if ( is_dir( $dir ) && is_writable( $dir ) ) {
				// Protect the wp-content fallback (outside-root dirs need no
				// protection — they are not web-accessible).
				if ( defined( 'WP_CONTENT_DIR' ) && 0 === strpos( $dir, WP_CONTENT_DIR ) ) {
					self::protect_dir( $dir );
				}
				return $dir;
			}
		}

		return false;
	}

	/**
	 * Protect a log directory inside wp-content from web access.
	 *
	 * Writes an .htaccess (Apache) deny-all and an empty index.php silence
	 * file. Best-effort — nginx users should prefer the outside-root path.
	 *
	 * @param string $dir Absolute path to the log directory.
	 *
	 * @return void
	 */
	public static function protect_dir( $dir ) {
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			@file_put_contents(
				$htaccess,
				"# Deny all access to the TEC Bot Guard log directory.\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder deny,allow\nDeny from all\n</IfModule>\n"
			);
		}

		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" );
		}
	}

	/**
	 * Buffer a log entry (no I/O — flushed once per request).
	 *
	 * No-op unless logging is enabled. Applies the tec_bot_guard_log_data
	 * filter so sites can redact/remove fields (e.g. ip, ua) before writing.
	 *
	 * @param string $action The action taken (cache_hit, blocked, passed, ...).
	 * @param array  $data   Extra fields (status, layer, note, ...).
	 *
	 * @return void
	 */
	public static function log( $action, array $data = [] ) {
		if ( ! self::is_active() ) {
			return;
		}

		// Bounded memory: drop excess entries silently.
		if ( count( self::$buffer ) >= self::MAX_BUFFER ) {
			return;
		}

		$entry = array_merge(
			[
				'ts'     => gmdate( 'c' ),
				'ip'     => self::client_ip(),
				'method' => isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '',
				'uri'    => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
				'ua'     => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
				'action' => (string) $action,
			],
			$data
		);

		/**
		 * Filter the log entry before it is written.
		 *
		 * @param array $entry The entry fields (ts, ip, method, uri, ua, action, ...).
		 */
		$entry = apply_filters( 'tec_bot_guard_log_data', $entry );

		if ( is_array( $entry ) && ! empty( $entry['action'] ) ) {
			self::$buffer[] = $entry;
		}
	}

	/**
	 * Write all buffered entries with a single append.
	 *
	 * One fopen('a') + fwrite + fclose per request. Best-effort: failures are
	 * silently dropped. Runs the size check + rotation first.
	 *
	 * @return void
	 */
	public static function flush() {
		if ( self::$flushed || empty( self::$buffer ) ) {
			self::$buffer = [];
			return;
		}

		self::$flushed = true;

		$dir = self::log_dir();
		if ( false === $dir ) {
			self::$buffer = [];
			return;
		}

		$file = $dir . '/' . self::LOG_FILENAME;

		// Rotate first so the size check happens before the write.
		self::rotate( $file, self::max_size() );

		$lines = '';
		foreach ( self::$buffer as $entry ) {
			$lines .= wp_json_encode( $entry ) . "\n";
		}
		self::$buffer = [];

		$fp = @fopen( $file, 'a' );
		if ( false === $fp ) {
			return;
		}
		@fwrite( $fp, $lines );
		@fclose( $fp );
	}

	/**
	 * Rotate the log file when it exceeds the max size.
	 *
	 * Keeps 5 files: tec-bot-guard.log, .log.1 ... .log.4.
	 *
	 * @param string $file     Absolute path to the log file.
	 * @param int    $max_size Max size in bytes.
	 *
	 * @return void
	 */
	public static function rotate( $file, $max_size ) {
		$max_size = max( 1, (int) $max_size );

		if ( ! file_exists( $file ) || filesize( $file ) < $max_size ) {
			return;
		}

		// Shift .log.3 → .log.4, .log.2 → .log.3, .log.1 → .log.2.
		for ( $i = 3; $i >= 1; $i-- ) {
			$from = $file . '.' . $i;
			$to   = $file . '.' . ( $i + 1 );
			if ( file_exists( $from ) ) {
				@rename( $from, $to );
			}
		}

		// Current → .log.1.
		@rename( $file, $file . '.1' );
	}

	/**
	 * Read a page of entries, newest first, for the log viewer.
	 *
	 * Reads the file backwards in 64 KB chunks, bounded to the last
	 * MAX_READ entries, so the viewer never loads a huge file into memory.
	 *
	 * @param int    $page         1-based page number.
	 * @param int    $per_page     Entries per page (default 50).
	 * @param string $action_filter Optional action to filter by ('' = all).
	 *
	 * @return array{entries: array, total: int, pages: int}
	 */
	public static function read_page( $page = 1, $per_page = 50, $action_filter = '' ) {
		$page     = max( 1, (int) $page );
		$per_page = max( 1, min( 200, (int) $per_page ) );

		$all = self::read_tail( self::MAX_READ );

		if ( '' !== $action_filter ) {
			$all = array_values(
				array_filter(
					$all,
					static function ( $entry ) use ( $action_filter ) {
						return isset( $entry['action'] ) && $entry['action'] === $action_filter;
					}
				)
			);
		}

		$total = count( $all );
		$pages = max( 1, (int) ceil( $total / $per_page ) );
		$page  = min( $page, $pages );

		$entries = array_slice( $all, ( $page - 1 ) * $per_page, $per_page );

		return [
			'entries' => $entries,
			'total'   => $total,
			'pages'   => $pages,
		];
	}

	/**
	 * Read the last N entries, newest first.
	 *
	 * @param int $lines Max number of entries to return.
	 *
	 * @return array[] List of decoded entries, newest first.
	 */
	public static function read_tail( $lines = 50 ) {
		$lines = max( 1, (int) $lines );

		$file = self::log_file();
		if ( ! file_exists( $file ) ) {
			return [];
		}

		$size = filesize( $file );
		if ( false === $size || 0 === $size ) {
			return [];
		}

		$entries = [];
		$chunk   = 65536; // 64 KB.
		$offset  = $size;
		$carry   = '';

		// Read backwards in chunks until we have enough lines or reach the start.
		while ( $offset > 0 && count( $entries ) < $lines ) {
			$read_len = min( $chunk, $offset );
			$offset  -= $read_len;

			$fp = @fopen( $file, 'r' );
			if ( false === $fp ) {
				break;
			}
			@fseek( $fp, $offset );
			$data = @fread( $fp, $read_len );
			@fclose( $fp );

			if ( false === $data ) {
				break;
			}

			$data .= $carry;
			$parts = explode( "\n", $data );

			// The first part is a partial line (continues in the next chunk).
			$carry = array_shift( $parts );

			// Process parts newest-first.
			for ( $i = count( $parts ) - 1; $i >= 0; $i-- ) {
				$line = trim( $parts[ $i ] );
				if ( '' === $line ) {
					continue;
				}
				$entry = json_decode( $line, true );
				if ( is_array( $entry ) ) {
					$entries[] = $entry;
				}
				if ( count( $entries ) >= $lines ) {
					break;
				}
			}
		}

		// Handle the final carry (start of file).
		if ( count( $entries ) < $lines && '' !== trim( $carry ) ) {
			$entry = json_decode( trim( $carry ), true );
			if ( is_array( $entry ) ) {
				$entries[] = $entry;
			}
		}

		return $entries;
	}

	/**
	 * Count log entries (line count of the current log file).
	 *
	 * @return int
	 */
	public static function entry_count() {
		$file = self::log_file();
		if ( ! file_exists( $file ) ) {
			return 0;
		}

		$count = 0;
		$fp    = @fopen( $file, 'r' );
		if ( false === $fp ) {
			return 0;
		}
		while ( false !== fgets( $fp ) ) {
			$count++;
		}
		@fclose( $fp );

		return $count;
	}

	/**
	 * Truncate the log file.
	 *
	 * @return bool True on success.
	 */
	public static function clear() {
		$file = self::log_file();
		if ( ! file_exists( $file ) ) {
			return true;
		}

		return (bool) @file_put_contents( $file, '' );
	}

	/**
	 * The absolute path to the current log file.
	 *
	 * @return string
	 */
	public static function log_file() {
		$dir = self::log_dir();

		return false === $dir ? '' : $dir . '/' . self::LOG_FILENAME;
	}

	/**
	 * Whether logging is active (enabled + writable dir).
	 *
	 * @return bool
	 */
	public static function is_active() {
		if ( ! Settings::get( 'logging_enabled', false ) ) {
			return false;
		}

		return false !== self::log_dir();
	}

	/**
	 * The configured max log size in bytes.
	 *
	 * @return int
	 */
	public static function max_size() {
		return max( 1, (int) Settings::get( 'log_max_size', 5 ) ) * 1024 * 1024;
	}

	/**
	 * Get the client IP address.
	 *
	 * @return string
	 */
	private static function client_ip() {
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}

		return '';
	}
}