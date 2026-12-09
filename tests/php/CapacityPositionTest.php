<?php
/**
 * Time against commitment, and what to call the result.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Capacity\Periods;
use Blueworx\Forge\Capacity\Position;
use PHPUnit\Framework\TestCase;

/**
 * The two sides of a capacity figure, in one place (#139).
 *
 * "They had no time" and "their time was already spoken for" are different
 * facts, and a view that showed both as a red cell would have people chasing
 * the wrong thing. So would a person nobody has set up reading as a person with
 * no room.
 */
final class CapacityPositionTest extends TestCase {

	public function test_room_to_spare_reads_as_clear(): void {
		$position = Position::calculate( 40.0, 10.0, true );

		$this->assertSame( 30.0, $position['remaining'] );
		$this->assertSame( Position::CLEAR, $position['band'] );
	}

	public function test_nearly_full_reads_as_tight(): void {
		$this->assertSame( Position::TIGHT, Position::calculate( 40.0, 32.0, true )['band'] );
		$this->assertSame( Position::TIGHT, Position::calculate( 40.0, 40.0, true )['band'] );
	}

	public function test_more_committed_than_available_reads_as_over(): void {
		$position = Position::calculate( 40.0, 44.0, true );

		$this->assertSame( -4.0, $position['remaining'] );
		$this->assertSame( Position::OVER, $position['band'] );
	}

	public function test_booked_and_finished_hours_are_added_before_they_are_rounded(): void {
		$position = Position::calculate( 40.0, 20.004, true, 20.004 );

		$this->assertSame( Position::OVER, $position['band'], 'forty and eight thousandths is over forty' );
		$this->assertSame( 40.01, $position['used'] );
	}

	public function test_rounding_dust_from_many_small_shares_does_not_tip_a_week_that_fits(): void {
		$position = Position::calculate( 40.0, 40.0000004, true );

		$this->assertNotSame( Position::OVER, $position['band'] );
		$this->assertSame( 0.0, $position['remaining'] );
	}

	public function test_a_week_over_by_less_than_a_hundredth_reads_as_the_screen_says(): void {
		$position = Position::calculate( 40.0, 40.003, true );

		$this->assertNotSame( Position::OVER, $position['band'], 'forty of forty is not over' );
		$this->assertSame( 40.0, $position['used'] );
	}

	public function test_work_left_too_small_to_show_still_counts_as_work_left(): void {
		$position = Position::calculate( 8.0, 0.004, true, 2.0 );

		$this->assertSame( 0.0, $position['committed'], 'too small to show' );
		$this->assertTrue( $position['open'], 'but the day is not all done' );
	}

	public function test_a_day_with_only_finished_work_has_none_left(): void {
		$this->assertFalse( Position::calculate( 8.0, 0.0, true, 2.0 )['open'] );
	}

	public function test_a_person_nobody_has_set_up_is_not_a_person_with_no_room(): void {
		$position = Position::calculate( 0.0, 0.0, false );

		$this->assertSame( Position::UNRECORDED, $position['band'] );
	}

	public function test_a_full_week_of_leave_is_not_over_committed(): void {
		$this->assertSame( Position::CLEAR, Position::calculate( 0.0, 0.0, true )['band'] );
		$this->assertSame( Position::OVER, Position::calculate( 0.0, 3.0, true )['band'] );
	}

	/*
	 * #384. Finished work used the time, so it fills the day as much as work
	 * still to do — and is reported beside it rather than inside it.
	 */
	public function test_finished_work_counts_towards_a_full_day(): void {
		$position = Position::calculate( 8.0, 3.0, true, 6.0 );

		$this->assertSame( 3.0, $position['committed'] );
		$this->assertSame( 6.0, $position['completed'] );
		$this->assertSame( -1.0, $position['remaining'] );
		$this->assertSame( Position::OVER, $position['band'] );
	}

	public function test_a_window_sums_finished_work_too(): void {
		$days = array(
			array(
				'date'   => '2026-09-07',
				'hours'  => 8.0,
				'reason' => '',
			),
		);

		$position = Position::over( $days, array( '2026-09-07' => 2.0 ), '2026-09-07', '2026-09-07', array( '2026-09-07' => 5.0 ) );

		$this->assertSame( 2.0, $position['committed'] );
		$this->assertSame( 5.0, $position['completed'] );
		$this->assertSame( 1.0, $position['remaining'] );
	}

	/**
	 * Days as Availability reports them.
	 *
	 * @param array<string, float> $hours Date to hours.
	 * @param string               $reason Reason on every zero day.
	 * @return array<int, array<string, mixed>>
	 */
	private function days( array $hours, string $reason = '' ): array {
		$days = array();

		foreach ( $hours as $date => $value ) {
			$days[] = array(
				'date'       => (string) $date,
				'hours'      => $value,
				'base_hours' => $value,
				'reason'     => $value > 0 ? '' : $reason,
			);
		}

		return $days;
	}

	public function test_a_window_inside_the_range_is_a_sum_not_another_read(): void {
		$days = $this->days(
			array(
				'2026-09-07' => 8.0,
				'2026-09-08' => 8.0,
				'2026-09-14' => 8.0,
			)
		);

		$committed = array(
			'2026-09-07' => 4.0,
			'2026-09-14' => 7.0,
		);

		$first = Position::over( $days, $committed, '2026-09-07', '2026-09-13' );

		$this->assertSame( 16.0, $first['available'], 'only the days in the window' );
		$this->assertSame( 4.0, $first['committed'] );

		$second = Position::over( $days, $committed, '2026-09-14', '2026-09-20' );

		$this->assertSame( 8.0, $second['available'] );
		$this->assertSame( 7.0, $second['committed'] );
		$this->assertSame( Position::TIGHT, $second['band'] );
	}

	public function test_a_person_with_no_pattern_reads_as_unrecorded(): void {
		$days = $this->days( array( '2026-09-07' => 0.0, '2026-09-08' => 0.0 ), 'no-pattern' );

		$this->assertSame( Position::UNRECORDED, Position::over( $days, array(), '2026-09-07', '2026-09-08' )['band'] );
	}

	public function test_a_week_entirely_on_leave_is_recorded_and_clear(): void {
		$days = $this->days( array( '2026-09-07' => 0.0, '2026-09-08' => 0.0 ), 'leave' );

		$position = Position::over( $days, array(), '2026-09-07', '2026-09-08' );

		$this->assertSame( Position::CLEAR, $position['band'], 'being away is a plan, not a gap in the records' );
		$this->assertSame( 0.0, $position['available'] );
	}

	public function test_a_range_splits_into_weeks_starting_monday(): void {
		$weeks = Periods::weeks( '2026-09-09', '2026-09-22' );

		$this->assertSame( '2026-09-09', $weeks[0]['from'], 'the first week starts where the range does' );
		$this->assertSame( '2026-09-13', $weeks[0]['to'], 'and ends on the Sunday' );
		$this->assertSame( '2026-09-14', $weeks[1]['from'] );
		$this->assertSame( '2026-09-20', $weeks[1]['to'] );
		$this->assertSame( '2026-09-22', $weeks[2]['to'], 'the last week stops where the range does' );
		$this->assertCount( 3, $weeks );
	}

	public function test_a_range_splits_into_single_days(): void {
		$days = Periods::days( '2026-09-12', '2026-09-14' );

		$this->assertCount( 3, $days );
		$this->assertSame( array( 'from' => '2026-09-12', 'to' => '2026-09-12' ), $days[0], 'a day is a period one day long' );
		$this->assertSame( '2026-09-14', $days[2]['to'], 'the last day is the end of the range' );
	}

	public function test_a_backwards_range_has_no_days(): void {
		$this->assertSame( array(), Periods::days( '2026-09-14', '2026-09-12' ) );
	}

	public function test_a_backwards_range_has_no_weeks(): void {
		$this->assertSame( array(), Periods::weeks( '2026-09-22', '2026-09-09' ) );
	}

	public function test_a_range_starting_on_a_monday_gives_whole_weeks(): void {
		$weeks = Periods::weeks( '2026-09-07', '2026-09-20' );

		$this->assertCount( 2, $weeks );
		$this->assertSame( '2026-09-13', $weeks[0]['to'] );
		$this->assertSame( '2026-09-14', $weeks[1]['from'] );
	}

	public function test_one_day_is_one_week(): void {
		$weeks = Periods::weeks( '2026-09-09', '2026-09-09' );

		$this->assertCount( 1, $weeks );
		$this->assertSame( '2026-09-09', $weeks[0]['to'] );
	}

	/*
	 * #508. The standup's Over hours names each day that is over, by the same
	 * day-by-day figures the capacity grid draws, and the tasks that fill it.
	 */
	public function test_each_day_over_is_named_with_the_tasks_that_fill_it(): void {
		$days = array(
			array(
				'date'   => '2026-10-13',
				'hours'  => 7.0,
				'reason' => '',
			),
			array(
				'date'   => '2026-10-14',
				'hours'  => 7.0,
				'reason' => '',
			),
			array(
				'date'   => '2026-10-18',
				'hours'  => 0.0,
				'reason' => 'weekend',
			),
			array(
				'date'   => '2026-10-21',
				'hours'  => 7.0,
				'reason' => '',
			),
		);

		$gathered = array(
			'by_day'           => array(
				'2026-10-13' => 6.0,
				'2026-10-14' => 4.0,
				'2026-10-18' => 0.17,
				'2026-10-21' => 9.0,
			),
			'completed_by_day' => array( '2026-10-13' => 2.25 ),
			'allocations'      => array(
				array(
					'item_id' => 'wrk_big',
					'title'   => 'Big job',
					'by_day'  => array(
						'2026-10-13' => 4.0,
						'2026-10-14' => 4.0,
						'2026-10-21' => 9.0,
					),
				),
				array(
					'item_id' => 'wrk_small',
					'title'   => 'Small job',
					'by_day'  => array( '2026-10-13' => 2.0 ),
				),
				array(
					'item_id' => 'wrk_done',
					'title'   => 'Done job',
					'by_day'  => array( '2026-10-13' => 2.25 ),
				),
				array(
					'item_id' => 'mtg_sunday',
					'title'   => 'Sunday call',
					'by_day'  => array( '2026-10-18' => 0.17 ),
				),
			),
		);

		$over = Position::days_over( $days, $gathered, '2026-10-13', '2026-10-19' );

		// Not the 14th, which has room; not the 21st, which is past the week.
		$this->assertSame( array( '2026-10-13', '2026-10-18' ), array_column( $over, 'date' ) );

		$this->assertSame( 8.25, $over[0]['used'] );
		$this->assertSame( 7.0, $over[0]['available'] );
		$this->assertSame(
			array(
				array(
					'item_id' => 'wrk_big',
					'title'   => 'Big job',
					'hours'   => 4.0,
				),
				array(
					'item_id' => 'wrk_done',
					'title'   => 'Done job',
					'hours'   => 2.25,
				),
				array(
					'item_id' => 'wrk_small',
					'title'   => 'Small job',
					'hours'   => 2.0,
				),
			),
			$over[0]['tasks']
		);

		// Any work on a day off is over, however little.
		$this->assertSame( 0.17, $over[1]['used'] );
		$this->assertSame( 0.0, $over[1]['available'] );
	}
}
