<?php
/**
 * Tests for the Logger class.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Logger;
use TEC_Bot_Guard\Settings;

/**
 * Class Logger_Test
 */
class Logger_Test extends TestCase {

	/**
	 * Temp dir used by tests that need a writable log dir.
	 *
	 * @var string
	 */
	private $tmp_dir = '';

	/**
	 * Define WP_CONTENT_DIR once (a fresh temp dir) for the fallback tests.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/tec-bot-guard-wpcontent-' . uniqid() );
		}
	}

	/**
	 * Set up test options and reset logger state.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		global $tec_bot_guard_test_options, $tec_bot_guard_test_filters;
		$tec_bot_guard_test_options = [
			'tec_bot_guard_options' => array_merge( Settings::defaults(), [ 'logging_enabled' => true ] ),
		];
		$tec_bot_guard_test_filters = [];

		$this->tmp_dir = sys_get_temp_dir() . '/tec-bot-guard-test-' . uniqid();
		$this->reset_logger();
	}

	/**
	 * Clean up temp dirs and reset logger state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->reset_logger();
		$this->remove_tree( $this->tmp_dir );

		// Remove the ABSPATH-sibling dir/file created by auto-detect tests.
		$sibling = $this->abspath_sibling();
		if ( is_dir( $sibling ) ) {
			@rmdir( $sibling );
		} elseif ( file_exists( $sibling ) ) {
			@unlink( $sibling );
		}
	}

	/**
	 * The ABSPATH-sibling log dir (realpath-normalized, matching Logger).
	 *
	 * @return string
	 */
	private function abspath_sibling() {
		$abspath = realpath( ABSPATH );
		if ( false === $abspath ) {
			$abspath = ABSPATH;
		}

		return rtrim( dirname( rtrim( $abspath, '/' ) ), '/' ) . '/tec-bot-guard-logs';
	}

	/**
	 * Reset the Logger static buffer/flushed state via reflection.
	 *
	 * @return void
	 */
	private function reset_logger() {
		$ref = new ReflectionClass( Logger::class );
		$ref->getProperty( 'buffer' )->setValue( null, [] );
		$ref->getProperty( 'flushed' )->setValue( null, false );
	}

	/**
	 * Recursively remove a directory tree.
	 *
	 * @param string $dir Directory to remove.
	 *
	 * @return void
	 */
	private function remove_tree( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		foreach ( $items as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_dir( $path ) ) {
				$this->remove_tree( $path );
			} else {
				@unlink( $path );
			}
		}
		@rmdir( $dir );
	}

	/**
	 * Set the log_dir override option.
	 *
	 * @param string $dir Directory path ('' = auto-detect).
	 *
	 * @return void
	 */
	private function set_log_dir( $dir ) {
		global $tec_bot_guard_test_options;
		$tec_bot_guard_test_options['tec_bot_guard_options']['log_dir'] = $dir;
	}

	/**
	 * Test that the override wins over auto-detection.
	 *
	 * @return void
	 */
	public function test_override_wins() {
		$this->set_log_dir( $this->tmp_dir );

		$this->assertSame( $this->tmp_dir, Logger::log_dir() );
	}

	/**
	 * Test that dirname( ABSPATH ) is preferred over WP_CONTENT_DIR.
	 *
	 * @return void
	 */
	public function test_abspath_sibling_preferred() {
		$expected = $this->abspath_sibling();

		$this->assertSame( $expected, Logger::log_dir() );
		$this->assertDirectoryExists( $expected );
	}

	/**
	 * Test the WP_CONTENT_DIR fallback when the ABSPATH sibling is unusable.
	 *
	 * @return void
	 */
	public function test_wp_content_fallback() {
		// Block the ABSPATH-sibling candidate with a plain file.
		@file_put_contents( $this->abspath_sibling(), 'block' );

		$expected = WP_CONTENT_DIR . '/tec-bot-guard-logs';

		$this->assertSame( $expected, Logger::log_dir() );
		$this->assertDirectoryExists( $expected );
	}

	/**
	 * Test that the wp-content fallback gets .htaccess + index.php protection.
	 *
	 * @return void
	 */
	public function test_fallback_dir_is_protected() {
		@file_put_contents( $this->abspath_sibling(), 'block' );

		$dir = Logger::log_dir();

		$this->assertFileExists( $dir . '/.htaccess' );
		$this->assertStringContainsString( 'Require all denied', (string) file_get_contents( $dir . '/.htaccess' ) );
		$this->assertFileExists( $dir . '/index.php' );
	}

	/**
	 * Test that log() is a no-op when logging is disabled.
	 *
	 * @return void
	 */
	public function test_log_noop_when_disabled() {
		global $tec_bot_guard_test_options;
		$tec_bot_guard_test_options['tec_bot_guard_options']['logging_enabled'] = false;
		$this->set_log_dir( $this->tmp_dir );

		Logger::log( 'blocked', [ 'status' => 403 ] );
		Logger::flush();

		$this->assertFileDoesNotExist( $this->tmp_dir . '/tec-bot-guard.log' );
	}

	/**
	 * Test that entries are buffered and only written on flush().
	 *
	 * @return void
	 */
	public function test_buffered_until_flush() {
		$this->set_log_dir( $this->tmp_dir );

		Logger::log( 'blocked', [ 'status' => 403 ] );
		Logger::log( 'passed', [ 'status' => 200 ] );

		// Nothing written before flush.
		$this->assertFileDoesNotExist( $this->tmp_dir . '/tec-bot-guard.log' );

		Logger::flush();

		$file = $this->tmp_dir . '/tec-bot-guard.log';
		$this->assertFileExists( $file );
		$this->assertSame( 2, substr_count( (string) file_get_contents( $file ), "\n" ) );
	}

	/**
	 * Test the JSONL line format and expected keys.
	 *
	 * @return void
	 */
	public function test_jsonl_format() {
		$this->set_log_dir( $this->tmp_dir );

		Logger::log( 'blocked', [ 'status' => 403, 'layer' => 'blocker' ] );
		Logger::flush();

		$line = trim( (string) file_get_contents( $this->tmp_dir . '/tec-bot-guard.log' ) );
		$entry = json_decode( $line, true );

		$this->assertIsArray( $entry );
		foreach ( [ 'ts', 'ip', 'method', 'uri', 'ua', 'action', 'status', 'layer' ] as $key ) {
			$this->assertArrayHasKey( $key, $entry );
		}
		$this->assertSame( 'blocked', $entry['action'] );
		$this->assertSame( 403, $entry['status'] );
		$this->assertSame( 'blocker', $entry['layer'] );
	}

	/**
	 * Test the 10-entry per-request buffer cap.
	 *
	 * @return void
	 */
	public function test_buffer_cap() {
		$this->set_log_dir( $this->tmp_dir );

		for ( $i = 0; $i < 15; $i++ ) {
			Logger::log( 'passed', [ 'status' => 200 ] );
		}
		Logger::flush();

		$this->assertSame( 10, substr_count( (string) file_get_contents( $this->tmp_dir . '/tec-bot-guard.log' ), "\n" ) );
	}

	/**
	 * Test best-effort behavior: unwritable dir → no exception, entries dropped.
	 *
	 * @return void
	 */
	public function test_best_effort_unwritable_dir() {
		// Override points at a path under a plain file — cannot be a dir.
		$blocker = $this->tmp_dir . '-file';
		@file_put_contents( $blocker, 'x' );
		$this->set_log_dir( $blocker . '/tec-bot-guard-logs' );

		Logger::log( 'blocked', [ 'status' => 403 ] );
		Logger::flush();

		// No exception thrown; nothing written anywhere.
		$this->assertFileDoesNotExist( $blocker . '/tec-bot-guard-logs/tec-bot-guard.log' );
		$this->assertFalse( Logger::is_active() );
	}

	/**
	 * Test rotation: oversized log shifts to .log.1 and keeps 5 files.
	 *
	 * @return void
	 */
	public function test_rotation() {
		$this->set_log_dir( $this->tmp_dir );
		global $tec_bot_guard_test_options;
		$tec_bot_guard_test_options['tec_bot_guard_options']['log_max_size'] = 1; // 1 MB.

		// Ensure the log dir exists before writing the oversized file.
		wp_mkdir_p( $this->tmp_dir );

		$file = $this->tmp_dir . '/tec-bot-guard.log';

		// Write a > 1 MB log directly.
		$big = str_repeat( 'x', 1024 * 1024 + 10 );
		@file_put_contents( $file, $big );

		Logger::rotate( $file, Logger::max_size() );

		$this->assertFileExists( $file . '.1' );
		$this->assertFileDoesNotExist( $file );

		// Simulate 5 rotations → .log.4 exists, .log.5 does not.
		for ( $i = 0; $i < 5; $i++ ) {
			@file_put_contents( $file, $big );
			Logger::rotate( $file, Logger::max_size() );
		}
		$this->assertFileExists( $file . '.4' );
		$this->assertFileDoesNotExist( $file . '.5' );
	}

	/**
	 * Test read_tail(): newest first, limited to N entries.
	 *
	 * @return void
	 */
	public function test_read_tail() {
		$this->set_log_dir( $this->tmp_dir );

		for ( $i = 1; $i <= 5; $i++ ) {
			Logger::log( 'passed', [ 'status' => 200, 'note' => "req-$i" ] );
		}
		Logger::flush();

		$tail = Logger::read_tail( 3 );

		$this->assertCount( 3, $tail );
		$this->assertSame( 'req-5', $tail[0]['note'] );
		$this->assertSame( 'req-3', $tail[2]['note'] );
	}

	/**
	 * Test read_page(): newest first, pagination, action filter.
	 *
	 * @return void
	 */
	public function test_read_page() {
		$this->set_log_dir( $this->tmp_dir );

		for ( $i = 1; $i <= 5; $i++ ) {
			Logger::log( 'passed', [ 'status' => 200, 'note' => "req-$i" ] );
		}
		Logger::log( 'blocked', [ 'status' => 403, 'note' => 'bot-1' ] );
		Logger::flush();

		$page1 = Logger::read_page( 1, 2 );
		$this->assertSame( 6, $page1['total'] );
		$this->assertSame( 3, $page1['pages'] );
		$this->assertCount( 2, $page1['entries'] );
		$this->assertSame( 'bot-1', $page1['entries'][0]['note'] ); // Newest first.

		$page3 = Logger::read_page( 3, 2 );
		$this->assertCount( 2, $page3['entries'] );
		$this->assertSame( 'req-1', $page3['entries'][1]['note'] );

		$blocked = Logger::read_page( 1, 50, 'blocked' );
		$this->assertSame( 1, $blocked['total'] );
		$this->assertSame( 'blocked', $blocked['entries'][0]['action'] );
	}

	/**
	 * Test the tec_bot_guard_log_data filter can redact fields.
	 *
	 * @return void
	 */
	public function test_filter_redacts_ip() {
		$this->set_log_dir( $this->tmp_dir );

		add_filter(
			'tec_bot_guard_log_data',
			static function ( $entry ) {
				$entry['ip'] = 'redacted';
				return $entry;
			}
		);

		Logger::log( 'blocked', [ 'status' => 403 ] );
		Logger::flush();

		$line = trim( (string) file_get_contents( $this->tmp_dir . '/tec-bot-guard.log' ) );
		$entry = json_decode( $line, true );

		$this->assertSame( 'redacted', $entry['ip'] );
	}
}