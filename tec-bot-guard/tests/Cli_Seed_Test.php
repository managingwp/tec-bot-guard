<?php
/**
 * Tests for the Cli seed-events date spread helper.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Cli;

/**
 * Class Cli_Seed_Test
 */
class Cli_Seed_Test extends TestCase {

	/**
	 * Fixed reference date so tests are deterministic.
	 *
	 * @var DateTimeImmutable
	 */
	private $now;

	/**
	 * Set up the fixed reference date.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->now = new DateTimeImmutable( '2026-08-25 00:00:00', new DateTimeZone( 'UTC' ) );
	}

	/**
	 * Test that the returned count matches the requested count.
	 *
	 * @return void
	 */
	public function test_count_matches() {
		$this->assertCount( 50, Cli::seed_event_dates( 50, 12, $this->now ) );
		$this->assertCount( 1, Cli::seed_event_dates( 1, 12, $this->now ) );
	}

	/**
	 * Test that the spread extends beyond ±6 months (the default date window).
	 *
	 * @return void
	 */
	public function test_spread_beyond_six_months() {
		$dates = Cli::seed_event_dates( 50, 12, $this->now );

		$offset = static function ( DateTimeImmutable $d ) {
			return ( (int) $d->format( 'Y' ) - 2026 ) * 12 + ( (int) $d->format( 'n' ) - 8 );
		};

		$this->assertSame( -12, $offset( new DateTimeImmutable( $dates[0]['start'] ) ) );
		$this->assertSame( 12, $offset( new DateTimeImmutable( $dates[49]['start'] ) ) );
	}

	/**
	 * Test that the ±6-month window boundary is covered exactly.
	 *
	 * @return void
	 */
	public function test_window_boundary_covered() {
		$dates = Cli::seed_event_dates( 50, 12, $this->now );

		$offsets = array_map( static function ( $d ) {
			$dt = new DateTimeImmutable( $d['start'] );
			return ( (int) $dt->format( 'Y' ) - 2026 ) * 12 + ( (int) $dt->format( 'n' ) - 8 );
		}, $dates );

		$this->assertContains( -6, $offsets );
		$this->assertContains( 6, $offsets );
	}

	/**
	 * Test that two calls with the same args produce identical dates.
	 *
	 * @return void
	 */
	public function test_deterministic_output() {
		$this->assertSame(
			Cli::seed_event_dates( 50, 12, $this->now ),
			Cli::seed_event_dates( 50, 12, $this->now )
		);
	}

	/**
	 * Test that days of month vary across the spread.
	 *
	 * @return void
	 */
	public function test_day_of_month_varies() {
		$dates = Cli::seed_event_dates( 50, 12, $this->now );

		$days = array_map( static function ( $d ) {
			return (int) ( new DateTimeImmutable( $d['start'] ) )->format( 'j' );
		}, $dates );

		$this->assertGreaterThan( 1, count( array_unique( $days ) ) );
	}

	/**
	 * Test start/end times and UTC conversion with a non-UTC timezone.
	 *
	 * @return void
	 */
	public function test_timezone_and_utc_conversion() {
		global $tec_bot_guard_test_options;
		$tec_bot_guard_test_options['timezone_string'] = 'America/New_York';

		$dates = Cli::seed_event_dates( 2, 12, $this->now );

		// Local times: 10:00–12:00.
		$this->assertSame( '10:00:00', substr( $dates[0]['start'], 11 ) );
		$this->assertSame( '12:00:00', substr( $dates[0]['end'], 11 ) );
		// 10:00 EDT (August) = 14:00 UTC.
		$this->assertSame( '14:00:00', substr( $dates[0]['start_utc'], 11 ) );
		$this->assertSame( '16:00:00', substr( $dates[0]['end_utc'], 11 ) );

		unset( $tec_bot_guard_test_options['timezone_string'] );
	}
}