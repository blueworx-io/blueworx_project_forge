<?php
/**
 * #730. A schedule's projected days are not kept again for every card.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Capacity\Commitments;
use Blueworx\Forge\Capacity\Impact;
use Blueworx\Forge\Work\ListMemo;
use PHPUnit\Framework\TestCase;

/**
 * On a list, each card's workload is kept for the next card on the same days.
 * The days a running schedule will cost are worked out from a read the list
 * already shares, so keeping them in every card's workload only holds the same
 * days again for each of the cards kept. The latest window is the exception:
 * cards on the same days share one answer.
 */
final class UpNextRecurringKeptTest extends TestCase {

	/**
	 * The database the test found.
	 *
	 * @var mixed
	 */
	private $saved;

	/**
	 * The moment every date in a test is counted from, read once so midnight
	 * falling mid-test cannot give two calls different days.
	 *
	 * @var int
	 */
	private int $now = 0;

	/**
	 * A date some days from today, so the test never depends on the day it runs.
	 *
	 * @param int $days Days from today.
	 * @return string
	 */
	private function day( int $days ): string {
		return gmdate( 'Y-m-d', $this->now + $days * DAY_IN_SECONDS );
	}

	protected function setUp(): void {
		$this->saved = $GLOBALS['wpdb'];
		$this->now   = time();

		$GLOBALS['wpdb'] = new class( $this->day( 1 ) ) extends BWX_Forge_Test_Wpdb {

			/**
			 * The day the schedule starts.
			 *
			 * @var string
			 */
			private string $starts;

			/**
			 * @param string $starts The day the schedule starts.
			 */
			public function __construct( string $starts ) {
				$this->starts = $starts;
			}

			/**
			 * @param string $query  Query.
			 * @param string $output Output type.
			 * @return array<int, array<string, mixed>>
			 */
			public function get_results( string $query, $output = 'ARRAY_A' ): array {
				if ( false === strpos( $query, 'bwx_forge_recurring' ) ) {
					return array();
				}

				return array(
					array(
						'id'              => 'rec_daily',
						'kind'            => 'schedule',
						'client_site_id'  => 'sit_one',
						'client_id'       => 'cli_one',
						'title'           => 'Backups',
						'description'     => '',
						'work_type'       => 'chore',
						'primary_user_id' => '',
						'reviewer_id'     => '',
						'deliverer_id'    => '',
						'hours_primary'   => 0,
						'hours_review'    => 0,
						'hours_delivery'  => 0,
						'assignees'       => '["usr_a"]',
						'hours_each'      => 1,
						'checklist'       => '[]',
						'rule'            => '{"every":"day"}',
						'starts_on'       => $this->starts,
						'ends_on'         => '',
						'next_due'        => $this->starts,
						'last_created_at' => 0,
						'status'          => 'active',
						'source_ref'      => '',
						'created_at'      => 0,
						'updated_at'      => 0,
						'created_by'      => 0,
						'record_version'  => 1,
					),
				);
			}
		};
	}

	protected function tearDown(): void {
		ListMemo::stop();

		$GLOBALS['wpdb'] = $this->saved;
	}

	/**
	 * Every allocation a window's workload holds that a schedule projected.
	 *
	 * @param array<int, array<string, mixed>> $workload A workload.
	 * @return int
	 */
	private function projected( array $workload ): int {
		return count(
			array_filter(
				$workload,
				static fn( array $allocation ): bool => 0 === strpos( (string) ( $allocation['item_id'] ?? '' ), 'rec_daily:' )
			)
		);
	}

	/**
	 * A card with one seat, on a day.
	 *
	 * @param string $id  Card id.
	 * @param string $day Its day.
	 * @return array<string, mixed>
	 */
	private function card( string $id, string $day ): array {
		return array(
			'id'              => $id,
			'title'           => 'A job',
			'client_id'       => 'cli_one',
			'client_site_id'  => 'sit_one',
			'stage'           => 'up-next',
			'planned_start'   => $day,
			'planned_due'     => $day,
			'primary_user_id' => 'usr_a',
			'hours_primary'   => 4.0,
		);
	}

	public function test_a_card_on_a_list_does_not_keep_the_days_a_schedule_will_cost(): void {
		ListMemo::start();
		ListMemo::reach( array( array( $this->day( 1 ), $this->day( 90 ) ) ), array( 'usr_a' ) );

		Impact::of( $this->card( 'wrk_one', $this->day( 11 ) ) );

		$kept = 0;

		foreach ( ( new ReflectionProperty( ListMemo::class, 'recent' ) )->getValue() as $workload ) {
			$kept += $this->projected( $workload );
		}

		$this->assertSame( 0, $kept, 'the schedule days are worked out for each card, never held for it' );
	}

	public function test_cards_on_the_same_days_work_the_schedule_days_out_once_and_only_the_latest_window_is_kept(): void {
		ListMemo::start();
		ListMemo::reach( array( array( $this->day( 1 ), $this->day( 90 ) ) ), array( 'usr_a' ) );

		$first = Commitments::loads( $this->day( 11 ), $this->day( 15 ) );

		// Planted under the window's key: a second card on the same days is
		// handed it instead of the days being worked out again.
		$key = array_key_first( ( new ReflectionProperty( ListMemo::class, 'latest' ) )->getValue() );
		( new ReflectionProperty( ListMemo::class, 'latest' ) )->setValue( null, array( $key => array( 'same answer' ) ) );

		$this->assertSame( array( 'same answer' ), Commitments::loads( $this->day( 11 ), $this->day( 15 ) ) );
		$this->assertSame( 5, $this->projected( $first ) );

		for ( $day = 12; $day <= 30; $day++ ) {
			Commitments::loads( $this->day( $day ), $this->day( $day + 2 ) );
		}

		$this->assertCount( 1, ( new ReflectionProperty( ListMemo::class, 'latest' ) )->getValue(), 'a window for every day seen is not kept' );
	}

	public function test_the_previous_window_is_let_go_before_the_next_is_worked_out(): void {
		ListMemo::start();

		ListMemo::remember_latest( 'first', static fn(): array => array( 'first' ) );

		$held = null;

		ListMemo::remember_latest(
			'second',
			static function () use ( &$held ): array {
				$held = array_keys( ( new ReflectionProperty( ListMemo::class, 'latest' ) )->getValue() );

				return array( 'second' );
			}
		);

		$this->assertSame( array(), $held, 'two windows of schedule days are never held at once' );
	}

	public function test_a_cards_workload_still_counts_the_days_a_schedule_will_cost(): void {
		ListMemo::start();
		ListMemo::reach( array( array( $this->day( 1 ), $this->day( 90 ) ) ), array( 'usr_a' ) );

		$this->assertSame( 5, $this->projected( Commitments::live( $this->day( 11 ), $this->day( 15 ) ) ) );

		ListMemo::stop();

		$this->assertSame( 5, $this->projected( Commitments::live( $this->day( 11 ), $this->day( 15 ) ) ), 'and the same without a list' );
	}
}
