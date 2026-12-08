<?php
/**
 * The pure parts of #730: which stretches of days a list is read for, and
 * which stored rows a read for a wider stretch hands back for a narrower one.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Capacity\Allocations;
use Blueworx\Forge\Capacity\Commitments;
use Blueworx\Forge\Capacity\Impact;
use Blueworx\Forge\Work\ListMemo;
use PHPUnit\Framework\TestCase;

/**
 * #730. The Up next list weighed every card for capacity over its own days, and
 * read everybody's commitments and hours again for each one. It now reads them
 * once for the stretch of days the cards fall in and keeps, for each card, what
 * a read for its own days would have said — so the stretches, and the test for
 * what belongs to a card's days, have to be exactly right.
 */
final class UpNextSpeedTest extends TestCase {

	protected function tearDown(): void {
		ListMemo::stop();
	}

	public function test_windows_close_together_share_one_stretch(): void {
		$this->assertSame(
			array( array( '2027-01-04', '2027-03-01' ) ),
			Impact::reaches(
				array(
					array( '2027-02-01', '2027-03-01' ),
					array( '2027-01-04', '2027-01-29' ),
					array( '2027-01-20', '2027-02-10' ),
				)
			)
		);
	}

	public function test_a_window_far_from_the_rest_is_a_stretch_of_its_own(): void {
		$this->assertSame(
			array(
				array( '2027-01-04', '2027-01-29' ),
				array( '2031-06-01', '2031-06-05' ),
			),
			Impact::reaches(
				array(
					array( '2031-06-01', '2031-06-05' ),
					array( '2027-01-04', '2027-01-29' ),
				)
			)
		);
	}

	public function test_a_stretch_never_grows_past_its_limit(): void {
		$reaches = Impact::reaches(
			array(
				array( '2027-01-01', '2027-01-10' ),
				array( '2027-06-01', '2027-06-10' ),
				array( '2027-12-01', '2027-12-10' ),
				array( '2028-05-01', '2028-05-10' ),
			)
		);

		$this->assertGreaterThan( 1, count( $reaches ) );

		foreach ( $reaches as $reach ) {
			$days = ( strtotime( $reach[1] . ' UTC' ) - strtotime( $reach[0] . ' UTC' ) ) / DAY_IN_SECONDS;

			$this->assertLessThanOrEqual( Impact::REACH_DAYS, $days );
		}
	}

	public function test_a_shared_read_keeps_each_items_dates_and_hours_but_none_of_its_text(): void {
		$row = array(
			'id'             => 'w1',
			'title'          => 'Built',
			'client_id'      => 'c',
			'client_site_id' => 's',
			'stage'          => Allocations::FINISHED[0],
			'archived'       => 0,
			'terminal_outcome' => '',
			'hours_each'     => 2,
			'assignees'      => '["3"]',
			'planned_start'  => '2027-01-04',
			'planned_due'    => '2027-01-08',
			'design_target'  => '',
			'review_target'  => '',
			'release_target' => '',
			'description'    => str_repeat( 'A long brief. ', 5000 ),
			'checklist'      => str_repeat( '[]', 5000 ),
		);

		$kept = Commitments::digest( array( $row ) );

		$this->assertStringNotContainsString( 'A long brief.', serialize( $kept ) );
		$this->assertSame( array_merge( Allocations::from_item( $row ), Allocations::finished( $row ) ), Commitments::for_window( $kept, '2027-01-01', '2027-01-31' ) );
		$this->assertNotEmpty( Commitments::for_window( $kept, '2027-01-01', '2027-01-31' ) );
		$this->assertSame( array(), Commitments::for_window( $kept, '2027-03-01', '2027-03-31' ) );
	}

	public function test_only_cards_whose_next_move_checks_capacity_set_the_days_a_list_reads(): void {
		$card = static fn( string $id, string $stage, string $from, string $to ): array => array(
			'id'            => $id,
			'stage'         => $stage,
			'work_type'     => 'feature',
			'hours_each'    => 1,
			'assignees'     => array( '3' ),
			'planned_start' => $from,
			'planned_due'   => $to,
		);

		ListMemo::start();
		Impact::announce(
			array(
				$card( 'old', 'released', '2026-01-05', '2026-01-09' ),
				$card( 'next', 'up-next', '2027-03-01', '2027-03-05' ),
			)
		);

		// A released card's old dates would have stretched the up-next card's
		// read back over a year, and across today. The card is weighed over whole
		// weeks, so the days read are its week, Monday to Sunday (#663).
		$this->assertSame( array( '2027-03-01', '2027-03-07' ), ListMemo::reach_of( '2027-03-05', '2027-03-05' ) );
		$this->assertNull( ListMemo::reach_of( '2026-01-09', '2026-01-09' ) );
	}

	public function test_a_capacity_read_leaves_the_long_text_of_a_brief_in_the_database(): void {
		$saved           = $GLOBALS['wpdb'];
		$GLOBALS['wpdb'] = new class() extends BWX_Forge_Test_Wpdb {

			/**
			 * Queries made.
			 *
			 * @var array<int, string>
			 */
			public array $queries = array();

			/**
			 * @param string $query  Query.
			 * @param string $output Output type.
			 * @return array<int, array<string, mixed>>
			 */
			public function get_results( string $query, $output = 'ARRAY_A' ): array {
				$this->queries[] = $query;

				return array();
			}
		};

		try {
			ListMemo::start();
			ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3' ) );
			( new ReflectionMethod( Commitments::class, 'read' ) )->invoke( null, '2027-01-01', '2027-03-31' );

			$query = $GLOBALS['wpdb']->queries[0];
		} finally {
			$GLOBALS['wpdb'] = $saved;
		}

		$this->assertStringNotContainsString( 'SELECT *', $query );
		$this->assertStringNotContainsString( 'problem', $query );
		$this->assertStringContainsString( 'hours_primary', $query );
	}

	public function test_a_window_longer_than_the_limit_is_read_on_its_own_and_widens_nothing(): void {
		$this->assertSame(
			array( array( '2027-03-01', '2027-03-05' ) ),
			Impact::reaches(
				array(
					array( '2027-01-01', '2029-12-31' ),
					array( '2027-03-01', '2027-03-05' ),
				)
			)
		);
	}

	public function test_a_window_without_dates_or_the_wrong_way_round_is_left_out(): void {
		$this->assertSame(
			array( array( '2027-01-04', '2027-01-29' ) ),
			Impact::reaches(
				array(
					array( '', '2027-01-29' ),
					array( '2027-02-10', '2027-02-01' ),
					array( '2027-01-04', '2027-01-29' ),
				)
			)
		);

		$this->assertSame( array(), Impact::reaches( array() ) );
	}

	public function test_every_window_falls_inside_the_stretch_it_is_given(): void {
		$windows = array();

		for ( $i = 0; $i < 60; $i++ ) {
			$from      = gmdate( 'Y-m-d', strtotime( '2027-01-01 UTC' ) + $i * 9 * DAY_IN_SECONDS );
			$to        = gmdate( 'Y-m-d', strtotime( $from . ' UTC' ) + ( $i % 7 ) * DAY_IN_SECONDS );
			$windows[] = array( $from, $to );
		}

		$reaches = Impact::reaches( $windows );

		foreach ( $windows as $window ) {
			$held = array_filter( $reaches, static fn( array $reach ): bool => $reach[0] <= $window[0] && $window[1] <= $reach[1] );

			$this->assertNotEmpty( $held, "{$window[0]} to {$window[1]} is in no stretch" );
		}
	}

	public function test_a_list_finds_the_stretch_that_holds_a_window_and_nothing_outside_one(): void {
		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3', '5' ) );

		$this->assertSame( array( '2027-01-01', '2027-03-31' ), ListMemo::reach_of( '2027-02-01', '2027-02-10' ) );
		$this->assertSame( array( '2027-01-01', '2027-03-31' ), ListMemo::reach_of( '2027-01-01', '2027-03-31' ) );
		$this->assertNull( ListMemo::reach_of( '2026-12-30', '2027-01-05' ) );
		$this->assertNull( ListMemo::reach_of( '2027-03-30', '2027-04-02' ) );

		$this->assertTrue( ListMemo::knows_people( array( '3', '5' ) ) );
		$this->assertFalse( ListMemo::knows_people( array( '3', '9' ) ) );
	}

	public function test_nothing_is_announced_off_a_list_and_nothing_survives_one(): void {
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3' ) );

		$this->assertNull( ListMemo::reach_of( '2027-02-01', '2027-02-10' ) );
		$this->assertFalse( ListMemo::knows_people( array( '3' ) ) );

		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3' ) );
		ListMemo::stop();

		$this->assertNull( ListMemo::reach_of( '2027-02-01', '2027-02-10' ) );
		$this->assertSame( array(), ListMemo::people() );
	}

	/**
	 * A stored row, as the query hands it back.
	 *
	 * @param array<string, string> $dates Dates and stage to set over the defaults.
	 * @return array<string, string>
	 */
	private function row( array $dates ): array {
		return array_merge(
			array(
				'stage'          => 'up-next',
				'planned_start'  => '2027-02-10',
				'planned_due'    => '2027-02-20',
				'design_target'  => '',
				'review_target'  => '',
				'release_target' => '',
			),
			$dates
		);
	}

	public function test_a_row_overlapping_the_window_is_read_and_one_beside_it_is_not(): void {
		$this->assertTrue( Commitments::overlaps( $this->row( array() ), '2027-02-15', '2027-02-28', '2026-12-04' ) );
		$this->assertTrue( Commitments::overlaps( $this->row( array() ), '2027-02-20', '2027-02-20', '2026-12-04' ) );
		$this->assertTrue( Commitments::overlaps( $this->row( array() ), '2027-01-01', '2027-02-10', '2026-12-04' ) );
		$this->assertFalse( Commitments::overlaps( $this->row( array() ), '2027-02-21', '2027-02-28', '2026-12-04' ) );
		$this->assertFalse( Commitments::overlaps( $this->row( array() ), '2027-01-01', '2027-02-09', '2026-12-04' ) );
	}

	public function test_a_row_is_read_when_any_one_of_its_other_dates_is_in_the_window(): void {
		$row = $this->row( array( 'review_target' => '2027-03-05' ) );

		$this->assertTrue( Commitments::overlaps( $row, '2027-03-01', '2027-03-10', '2026-12-04' ) );
		$this->assertFalse( Commitments::overlaps( $row, '2027-03-06', '2027-03-10', '2026-12-04' ) );

		$this->assertTrue( Commitments::overlaps( $this->row( array( 'design_target' => '2027-02-01' ) ), '2027-01-25', '2027-02-02', '2026-12-04' ) );
		$this->assertTrue( Commitments::overlaps( $this->row( array( 'release_target' => '2027-04-01' ) ), '2027-04-01', '2027-04-01', '2026-12-04' ) );
	}

	public function test_open_work_due_before_a_window_holding_today_is_read_and_finished_work_is_not(): void {
		$old = array(
			'planned_start' => '2026-09-01',
			'planned_due'   => '2026-09-30',
		);

		$this->assertTrue( Commitments::overlaps( $this->row( $old ), '2026-12-01', '2026-12-10', '2026-12-04' ) );
		$this->assertFalse( Commitments::overlaps( $this->row( $old ), '2026-12-05', '2026-12-10', '2026-12-04' ) );
		$this->assertFalse( Commitments::overlaps( $this->row( $old + array( 'stage' => 'completed' ) ), '2026-12-01', '2026-12-10', '2026-12-04' ) );
		$this->assertTrue( Commitments::overlaps( $this->row( $old + array( 'stage' => 'blocked' ) ), '2026-12-01', '2026-12-10', '2026-12-04' ) );
	}
}
