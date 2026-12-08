<?php
/**
 * Whether a move would over-book anybody.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Capacity\Allocations;
use Blueworx\Forge\Capacity\Impact;
use PHPUnit\Framework\TestCase;

/**
 * CAP-E1 and CAP-E2 (#141, #142). The engine answers questions; this is the
 * thing that turns an answer into a refusal, and it is the only one.
 */
final class CapacityImpactTest extends TestCase {

	/**
	 * An item as the database hands it over.
	 *
	 * @param array<string, mixed> $overrides Anything to change.
	 * @return array<string, mixed>
	 */
	private function item( array $overrides = array() ): array {
		return array_merge(
			array(
				'id'                      => 'wrk_one',
				'title'                   => 'A job',
				'client_id'               => 'cli_one',
				'client_site_id'          => 'sit_one',
				'stage'                   => 'documentation',
				'prior_stage'             => '',
				'archived'                => 0,
				'terminal_outcome'        => '',
				'planned_start'           => '2026-09-07',
				'planned_due'             => '2026-09-11',
				'primary_user_id'         => 'usr_a',
				'reviewer_id'             => 'usr_b',
				'deliverer_id'            => '',
				'reviewer_substitute_id'  => '',
				'deliverer_substitute_id' => '',
				'hours_primary'           => 10.0,
				'hours_review'            => 2.0,
				'hours_delivery'          => 0.0,
			),
			$overrides
		);
	}

	public function test_an_item_not_yet_committing_still_proposes_its_allocations(): void {
		// The whole reason proposed() exists: from_item() reads the stage and
		// returns nothing, which would let every move through.
		$this->assertSame( array(), Allocations::from_item( $this->item() ) );

		$proposed = Allocations::proposed( $this->item() );

		$this->assertCount( 2, $proposed );
		$this->assertSame( 'usr_a', $proposed[0]['user_id'] );
		$this->assertSame( 10.0, $proposed[0]['hours'] );
		$this->assertSame( 'usr_b', $proposed[1]['user_id'] );
	}

	public function test_archived_or_finished_work_proposes_nothing(): void {
		$this->assertSame( array(), Allocations::proposed( $this->item( array( 'archived' => 1 ) ) ) );
		$this->assertSame( array(), Allocations::proposed( $this->item( array( 'terminal_outcome' => 'cancelled' ) ) ) );
	}

	/**
	 * A working week of eight-hour days, Monday to Friday.
	 *
	 * @param string $from  YYYY-MM-DD Monday.
	 * @param int    $days  How many days to produce.
	 * @param float  $hours Hours on each working day.
	 * @return array<int, array{date: string, hours: float, base_hours: float, reason: string}>
	 */
	private function days( string $from, int $days, float $hours = 8.0 ): array {
		$out  = array();
		$time = (int) strtotime( $from . ' 00:00:00 UTC' );

		for ( $i = 0; $i < $days; $i++ ) {
			$at      = $time + ( $i * DAY_IN_SECONDS );
			$weekend = (int) gmdate( 'N', $at ) > 5;

			$out[] = array(
				'date'       => gmdate( 'Y-m-d', $at ),
				'hours'      => $weekend ? 0.0 : $hours,
				'base_hours' => $weekend ? 0.0 : $hours,
				'reason'     => $weekend ? 'non-working-day' : '',
			);
		}

		return $out;
	}

	/*
	 * #663. A long window is weighed in stretches that each end on a Sunday,
	 * so no week is split and none past the first three years is left out.
	 */
	public function test_a_long_window_is_weighed_in_whole_weeks_with_no_day_missing(): void {
		$stretches = Impact::stretches( '2026-09-09', '2031-09-08' );

		$this->assertCount( 2, $stretches );
		$this->assertSame( '2026-09-07', $stretches[0][0], 'a week is weighed whole: from its Monday' );
		$this->assertSame( '2031-09-14', $stretches[1][1], 'to its Sunday' );
		$this->assertSame( '7', gmdate( 'N', (int) strtotime( $stretches[0][1] ) ) );
		$this->assertSame( gmdate( 'Y-m-d', (int) strtotime( $stretches[0][1] . ' +1 day' ) ), $stretches[1][0] );
		$this->assertLessThanOrEqual( 1000, ( (int) strtotime( $stretches[0][1] ) - (int) strtotime( $stretches[0][0] ) ) / DAY_IN_SECONDS + 1 );
	}

	public function test_a_mistyped_year_is_not_weighed_without_end(): void {
		$this->assertLessThanOrEqual( Impact::MAX_STRETCHES, count( Impact::stretches( '2026-09-07', '2206-09-07' ) ) );
	}

	public function test_two_long_seats_are_each_weighed_to_their_own_end(): void {
		$proposed = Allocations::proposed(
			$this->item(
				array(
					'spread_time'    => 1,
					'planned_due'    => '2026-09-08',
					'review_target'  => '2033-09-08',
					'release_target' => '2040-09-08',
					'deliverer_id'   => 'usr_c',
					'hours_delivery' => 2.0,
				)
			)
		);
		$ends     = array_column( Impact::stretches_of( $proposed, '2026-09-01' ), 1 );

		$this->assertContains( '2033-09-11', $ends, 'the build seat is weighed to its end' );
		$this->assertContains( '2040-09-09', $ends, 'the last seat is too' );
	}

	public function test_a_week_the_job_does_not_book_a_person_in_is_not_made_over_by_it(): void {
		$days = $this->days( '2026-09-07', 14 );

		// usr_a is booked only in the first week; usr_b's own work fills the second.
		$impact = Impact::assess(
			Allocations::proposed( $this->item( array( 'hours_primary' => 8.0, 'planned_due' => '2026-09-08', 'review_target' => '2026-09-15', 'hours_review' => 0.0 ) ) ),
			array(
				array(
					'item_id'        => 'wrk_other',
					'title'          => 'Other',
					'client_id'      => 'cli_x',
					'client_site_id' => 'sit_x',
					'role'           => 'primary',
					'user_id'        => 'usr_a',
					'hours'          => 80.0,
					'from'           => '2026-09-14',
					'to'             => '2026-09-14',
					'status'         => 'to-do',
				),
			),
			array(
				'usr_a' => $days,
				'usr_b' => $days,
			),
			'2026-09-07',
			'2026-09-20',
			'2026-09-07'
		);

		$this->assertSame( array(), $impact['over'], 'the second week is full, but this job asks nothing of usr_a in it' );
	}

	public function test_work_due_before_today_is_weighed_through_the_week_it_lands_on(): void {
		$proposed = Allocations::proposed( $this->item( array( 'planned_due' => '2026-09-08', 'review_target' => '2026-09-22', 'hours_review' => 1.0 ) ) );
		$stretches = Impact::stretches_of( $proposed, '2026-09-16' );

		$this->assertSame( array( array( '2026-09-14', '2026-09-27' ) ), $stretches );
	}

	public function test_a_wednesday_seat_is_weighed_against_its_whole_week(): void {
		$days = $this->days( '2026-09-07', 7 );

		// usr_a already has thirty-six hours on the Monday; four more on the
		// Wednesday is forty-four against forty, though Wednesday alone is fine.
		$impact = Impact::assess(
			Allocations::proposed( $this->item( array( 'hours_primary' => 8.0, 'planned_due' => '2026-09-09', 'review_target' => '2026-09-09', 'hours_review' => 0.0 ) ) ),
			array(
				array(
					'item_id'        => 'wrk_other',
					'title'          => 'Other',
					'client_id'      => 'cli_x',
					'client_site_id' => 'sit_x',
					'role'           => 'primary',
					'user_id'        => 'usr_a',
					'hours'          => 36.0,
					'from'           => '2026-09-07',
					'to'             => '2026-09-07',
					'status'         => 'to-do',
				),
			),
			array(
				'usr_a' => $days,
				'usr_b' => $days,
			),
			'2026-09-07',
			'2026-09-13',
			'2026-09-01'
		);

		$this->assertCount( 1, $impact['over'] );
		$this->assertSame( '2026-09-07', $impact['over'][0]['week_from'] );
		$this->assertSame( 44.0, $impact['over'][0]['committed'] );
	}

	public function test_a_week_of_leave_inside_the_stretch_is_not_made_over_by_it(): void {
		$days = $this->days( '2026-09-07', 14 );

		foreach ( $days as $index => $day ) {
			if ( $index >= 7 ) {
				$days[ $index ]['hours'] = 0.0;
			}
		}

		$other = array(
			'item_id'        => 'wrk_other',
			'title'          => 'Other',
			'client_id'      => 'cli_x',
			'client_site_id' => 'sit_x',
			'role'           => 'primary',
			'user_id'        => 'usr_a',
			'hours'          => 4.0,
			'from'           => '2026-09-16',
			'to'             => '2026-09-16',
			'status'         => 'to-do',
		);

		$impact = Impact::assess(
			Allocations::proposed( $this->item( array( 'spread_time' => 1, 'hours_primary' => 8.0, 'planned_due' => '2026-09-07', 'review_target' => '2026-09-21', 'hours_review' => 0.0 ) ) ),
			array( $other ),
			array(
				'usr_a' => $days,
				'usr_b' => $days,
			),
			'2026-09-07',
			'2026-09-20',
			'2026-09-01'
		);

		$this->assertSame( array(), $impact['over'], 'leave week: the job adds nothing to it' );
	}

	public function test_work_due_years_ago_is_still_weighed_in_this_week(): void {
		$proposed  = Allocations::proposed( $this->item( array( 'planned_due' => '2015-09-08', 'review_target' => '2015-09-08', 'hours_review' => 0.0 ) ) );
		$stretches = Impact::stretches_of( $proposed, '2026-09-16' );

		$this->assertSame( array( array( '2026-09-14', '2026-09-20' ) ), $stretches );
	}

	public function test_a_job_that_fits_over_books_nobody(): void {
		$impact = Impact::assess(
			Allocations::proposed( $this->item() ),
			array(),
			array(
				'usr_a' => $this->days( '2026-09-07', 5 ),
				'usr_b' => $this->days( '2026-09-07', 5 ),
			),
			'2026-09-07',
			'2026-09-11',
			'2026-09-07'
		);

		$this->assertSame( array(), $impact['over'] );
		$this->assertTrue( Impact::clear( $impact ) );
	}

	/*
	 * #384: finished work used the time, so the gate at Up Next counts it.
	 */
	public function test_finished_work_in_the_week_still_takes_up_room(): void {
		$done = Allocations::finished(
			$this->item(
				array(
					'id'            => 'wrk_done',
					'stage'         => 'completed',
					'hours_primary' => 32.0,
					'hours_review'  => 0.0,
				)
			)
		);

		$impact = Impact::assess(
			Allocations::proposed( $this->item() ),
			$done,
			array(
				'usr_a' => $this->days( '2026-09-07', 5 ),
				'usr_b' => $this->days( '2026-09-07', 5 ),
			),
			'2026-09-07',
			'2026-09-11',
			'2026-09-11'
		);

		$this->assertCount( 1, $impact['over'] );
		$this->assertSame( 'usr_a', $impact['over'][0]['user_id'] );
		$this->assertSame( 2.0, $impact['over'][0]['excess'] );
	}

	public function test_a_job_bigger_than_the_week_over_books_the_person_doing_it(): void {
		$impact = Impact::assess(
			Allocations::proposed( $this->item( array( 'hours_primary' => 50.0 ) ) ),
			array(),
			array(
				'usr_a' => $this->days( '2026-09-07', 5 ),
				'usr_b' => $this->days( '2026-09-07', 5 ),
			),
			'2026-09-07',
			'2026-09-11',
			'2026-09-07'
		);

		$this->assertFalse( Impact::clear( $impact ) );
		$this->assertCount( 1, $impact['over'] );
		$this->assertSame( 'usr_a', $impact['over'][0]['user_id'] );
		$this->assertSame( '2026-09-07', $impact['over'][0]['week_from'] );
		$this->assertSame( 10.0, $impact['over'][0]['excess'] );
	}

	public function test_comfortable_overall_and_impossible_in_one_week_is_over_booked(): void {
		/*
		 * CAP-E2, and the case the whole decision turns on. Two working weeks,
		 * 80 hours available. Since #513 every seat sits on its own day: this
		 * job puts 15 hours on Friday of the first week, and something else
		 * already puts 30 on its Thursday.
		 *
		 * Across the fortnight: 45 committed against 80 available, comfortable.
		 * Week by week: the first week is 45 against 40, over by five.
		 */
		$mine = $this->item(
			array(
				'planned_due'   => '2026-09-11',
				'hours_primary' => 15.0,
				'hours_review'  => 0.0,
			)
		);

		$already = $this->item(
			array(
				'id'            => 'wrk_two',
				'stage'         => 'up-next',
				'planned_start' => '2026-09-07',
				'planned_due'   => '2026-09-10',
				'hours_primary' => 30.0,
				'hours_review'  => 0.0,
			)
		);

		$impact = Impact::assess(
			Allocations::proposed( $mine ),
			Allocations::proposed( $already ),
			array( 'usr_a' => $this->days( '2026-09-07', 12 ) ),
			'2026-09-07',
			'2026-09-18',
			'2026-09-07'
		);

		$this->assertFalse( Impact::clear( $impact ) );
		$this->assertCount( 1, $impact['over'], 'Only the first week is over.' );
		$this->assertSame( '2026-09-07', $impact['over'][0]['week_from'] );
		$this->assertSame( 5.0, $impact['over'][0]['excess'] );
	}

	public function test_a_person_nobody_has_set_up_is_not_over_booked(): void {
		// The gate must not refuse a move because an admin screen is unfilled.
		$blank = array_map(
			static function ( array $day ): array {
				return array_merge( $day, array( 'hours' => 0.0, 'base_hours' => 0.0, 'reason' => 'no-pattern' ) );
			},
			$this->days( '2026-09-07', 5 )
		);

		$impact = Impact::assess(
			Allocations::proposed( $this->item() ),
			array(),
			array(
				'usr_a' => $blank,
				'usr_b' => $blank,
			),
			'2026-09-07',
			'2026-09-11',
			'2026-09-07'
		);

		$this->assertTrue( Impact::clear( $impact ) );
	}

	public function test_the_item_is_not_counted_twice_when_it_is_already_committing(): void {
		/*
		 * CAP-E1. Entering In Development, the item is already at Up Next and
		 * therefore already in the live set. Counted twice, a job that exactly
		 * fills a week would refuse itself.
		 */
		$item = $this->item(
			array(
				'stage'         => 'up-next',
				'hours_primary' => 40.0,
				'hours_review'  => 0.0,
			)
		);

		$impact = Impact::assess(
			Allocations::proposed( $item ),
			Allocations::proposed( $item ),
			array( 'usr_a' => $this->days( '2026-09-07', 5 ) ),
			'2026-09-07',
			'2026-09-11',
			'2026-09-07'
		);

		$this->assertTrue( Impact::clear( $impact ) );
	}

	public function test_somebody_elses_work_still_counts_against_the_same_person(): void {
		$mine   = $this->item(
			array(
				'hours_primary' => 20.0,
				'hours_review'  => 0.0,
			)
		);
		$theirs = $this->item(
			array(
				'id'            => 'wrk_two',
				'stage'         => 'up-next',
				'client_id'     => 'cli_two',
				'hours_primary' => 30.0,
				'hours_review'  => 0.0,
			)
		);

		$impact = Impact::assess(
			Allocations::proposed( $mine ),
			Allocations::proposed( $theirs ),
			array( 'usr_a' => $this->days( '2026-09-07', 5 ) ),
			'2026-09-07',
			'2026-09-11',
			'2026-09-07'
		);

		$this->assertFalse( Impact::clear( $impact ) );
		$this->assertSame( 10.0, $impact['over'][0]['excess'] );
	}

	public function test_a_substitute_carries_the_commitment_rather_than_the_seat(): void {
		$impact = Impact::assess(
			Allocations::proposed(
				$this->item(
					array(
						'hours_primary'          => 0.0,
						'hours_review'           => 50.0,
						'reviewer_substitute_id' => 'usr_c',
					)
				)
			),
			array(),
			array(
				'usr_b' => $this->days( '2026-09-07', 5 ),
				'usr_c' => $this->days( '2026-09-07', 5 ),
			),
			'2026-09-07',
			'2026-09-11',
			'2026-09-07'
		);

		$this->assertSame( 'usr_c', $impact['over'][0]['user_id'] );
	}

	public function test_somebody_in_two_seats_is_reported_once_for_a_week(): void {
		// Two rows for one week reads as two problems. It is one.
		$impact = Impact::assess(
			Allocations::proposed(
				$this->item(
					array(
						'reviewer_id'   => 'usr_a',
						'hours_primary' => 30.0,
						'hours_review'  => 30.0,
					)
				)
			),
			array(),
			array( 'usr_a' => $this->days( '2026-09-07', 5 ) ),
			'2026-09-07',
			'2026-09-11',
			'2026-09-07'
		);

		$this->assertCount( 1, $impact['over'] );
		$this->assertSame( 20.0, $impact['over'][0]['excess'] );
	}

	public function test_an_item_with_no_dates_reaches_no_conclusion(): void {
		/*
		 * The missing dates are their own unmet requirement at Up Next. A
		 * capacity verdict guessed from nothing would refuse for the wrong
		 * reason and send somebody looking in the wrong place.
		 */
		$impact = Impact::assess(
			Allocations::proposed(
				$this->item(
					array(
						'planned_start' => '',
						'planned_due'   => '',
					)
				)
			),
			array(),
			array(),
			'',
			''
		);

		$this->assertTrue( Impact::clear( $impact ) );
	}
}
