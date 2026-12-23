<?php
/**
 * Tests for Cache::stats().
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Cache;

/**
 * Class Cache_Stats_Test
 */
class Cache_Stats_Test extends TestCase {

	/**
	 * The cache dir under the temp wp-content dir.
	 *
	 * @var string
	 */
	private $cache_dir = '';

	/**
	 * Define WP_CONTENT_DIR once (a fresh temp dir) so Cache::cache_dir()
	 * resolves inside the temp dir.
	 *
	 * @return void
	 */
	public static function setUpBeforeClass(): void {
		if ( ! defined( 'WP_CONTENT_DIR' ) ) {
			define( 'WP_CONTENT_DIR', sys_get_temp_dir() . '/tec-bot-guard-wpcontent-' . uniqid() );
		}
	}

	/**
	 * Create a fresh cache dir for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->cache_dir = WP_CONTENT_DIR . '/tec-bot-guard-cache';
		wp_mkdir_p( $this->cache_dir );
	}

	/**
	 * Remove the temp cache dir.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$this->remove_tree( $this->cache_dir );
	}

	/**
	 * Test that a missing cache dir reports zero files/bytes.
	 *
	 * @return void
	 */
	public function test_missing_dir_returns_zero() {
		$this->remove_tree( $this->cache_dir );

		$this->assertSame( [ 'files' => 0, 'bytes' => 0 ], Cache::stats() );
	}

	/**
	 * Test that an empty cache dir reports zero files/bytes.
	 *
	 * @return void
	 */
	public function test_empty_dir_returns_zero() {
		$this->assertSame( [ 'files' => 0, 'bytes' => 0 ], Cache::stats() );
	}

	/**
	 * Test that stats count page files and sum their sizes.
	 *
	 * @return void
	 */
	public function test_stats_count_files_and_bytes() {
		file_put_contents( $this->cache_dir . '/page-1.html', str_repeat( 'a', 100 ) );
		file_put_contents( $this->cache_dir . '/page-2.html', str_repeat( 'b', 250 ) );

		$stats = Cache::stats();

		$this->assertSame( 2, $stats['files'] );
		$this->assertSame( 350, $stats['bytes'] );
	}

	/**
	 * Test that non-page files in the cache dir are ignored.
	 *
	 * @return void
	 */
	public function test_non_page_files_ignored() {
		file_put_contents( $this->cache_dir . '/config.php', '<?php return [];' );
		file_put_contents( $this->cache_dir . '/page-1.html', 'x' );

		$stats = Cache::stats();

		$this->assertSame( 1, $stats['files'] );
		$this->assertSame( 1, $stats['bytes'] );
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
		foreach ( glob( $dir . '/*' ) ?: [] as $file ) {
			is_dir( $file ) ? $this->remove_tree( $file ) : @unlink( $file );
		}
		@rmdir( $dir );
	}
}