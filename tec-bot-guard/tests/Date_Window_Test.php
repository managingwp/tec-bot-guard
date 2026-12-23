<?php
/**
 * Tests for the Date_Window class.
 *
 * @package TEC_Bot_Guard
 */

use PHPUnit\Framework\TestCase;
use TEC_Bot_Guard\Date_Window;

/**
 * Class Date_Window_Test
 */
class Date_Window_Test extends TestCase {

	/**
	 * Test that eventDate query param is extracted.
	 *
	 * @return void
	 */
	public function test_extracts_event_date_query_param() {
		$this->assertSame( '2024-04-09', Date_Window::extract_date( '/?post_type=tribe_events&eventDisplay=day&eventDate=2024-04-09' ) );
	}

	/**
	 * Test that tribe-bar-date query param is extracted.
	 *
	 * @return void
	 */
	public function test_extracts_tribe_bar_date() {
		$this->assertSame( '2024-04-09', Date_Window::extract_date( '/events/list/?tribe-bar-date=2024-04-09' ) );
	}

	/**
	 * Test that a month-precision query param is extracted.
	 *
	 * @return void
	 */
	public function test_extracts_month_precision_query_param() {
		$this->assertSame( '2024-04', Date_Window::extract_date( '/events/list/?tribe-bar-date=2024-04' ) );
	}

	/**
	 * Test that a pretty path date is extracted.
	 *
	 * @return void
	 */
	public function test_extracts_path_date() {
		$this->assertSame( '2024-04-09', Date_Window::extract_date( '/events/2024-04-09/' ) );
	}

	/**
	 * Test that a pretty path month is extracted.
	 *
	 * @return void
	 */
	public function test_extracts_path_month() {
		$this->assertSame( '2024-04', Date_Window::extract_date( '/events/2024-04/' ) );
	}

	/**
	 * Test that a URL without a date returns empty.
	 *
	 * @return void
	 */
	public function test_no_date_returns_empty() {
		$this->assertSame( '', Date_Window::extract_date( '/events/list/' ) );
		$this->assertSame( '', Date_Window::extract_date( '/about-us/' ) );
	}

	/**
	 * Test that m-d-Y input is normalized.
	 *
	 * @return void
	 */
	public function test_normalizes_m_d_y() {
		$this->assertSame( '2015-05-10', Date_Window::extract_date( '/events/list/?tribe-bar-date=5-10-2015' ) );
	}

	/**
	 * Test that an empty date is always in window.
	 *
	 * @return void
	 */
	public function test_empty_date_always_in_window() {
		$this->assertTrue( Date_Window::in_window( '', 6 ) );
	}

	/**
	 * Test that the current month is in window.
	 *
	 * @return void
	 */
	public function test_current_month_in_window() {
		$now = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$this->assertTrue( Date_Window::in_window( $now->format( 'Y-m' ), 6 ) );
	}

	/**
	 * Test that exactly ±N months is still in window.
	 *
	 * @return void
	 */
	public function test_boundary_in_window() {
		$now = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$this->assertTrue( Date_Window::in_window( $now->modify( '+6 months' )->format( 'Y-m' ), 6 ) );
		$this->assertTrue( Date_Window::in_window( $now->modify( '-6 months' )->format( 'Y-m' ), 6 ) );
	}

	/**
	 * Test that beyond ±N months is out of window.
	 *
	 * @return void
	 */
	public function test_out_of_window() {
		$now = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$this->assertFalse( Date_Window::in_window( $now->modify( '+7 months' )->format( 'Y-m' ), 6 ) );
		$this->assertFalse( Date_Window::in_window( $now->modify( '-7 months' )->format( 'Y-m' ), 6 ) );
	}

	/**
	 * Test that a malformed date is out of window.
	 *
	 * @return void
	 */
	public function test_malformed_date_out_of_window() {
		$this->assertFalse( Date_Window::in_window( 'not-a-date', 6 ) );
	}

	/**
	 * Test the is_out_of_window convenience wrapper.
	 *
	 * @return void
	 */
	public function test_is_out_of_window_wrapper() {
		$now = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		$this->assertFalse( Date_Window::is_out_of_window( '/events/list/?tribe-bar-date=' . $now->format( 'Y-m-d' ), 6 ) );
		$this->assertTrue( Date_Window::is_out_of_window( '/events/list/?tribe-bar-date=2020-01-01', 6 ) );
		$this->assertFalse( Date_Window::is_out_of_window( '/events/list/', 6 ) );
	}
}