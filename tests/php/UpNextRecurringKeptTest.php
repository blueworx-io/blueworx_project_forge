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
 * days again for each of the cards kept.
 */
final class UpNextRecurringKeptTest extends TestCase {

	/**
	 * The database the test found.
	 *
	 * @var mixed
	 */
	private $saved;

	protected function setUp(): void {
		$this->saved = $GLOBALS['wpdb'];

		$GLOBALS['wpdb'] = new class() extends BWX_Forge_Test_Wpdb {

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
						'starts_on'       => '2027-01-01',
						'ends_on'         => '',
						'next_due'        => '2027-01-01',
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

	public function test_a_card_on_a_list_does_not_keep_the_days_a_schedule_will_cost(): void {
		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( 'usr_a' ) );

		Impact::of(
			array(
				'id'              => 'wrk_one',
				'title'           => 'A job',
				'client_id'       => 'cli_one',
				'client_site_id'  => 'sit_one',
				'stage'           => 'up-next',
				'planned_start'   => '2027-01-11',
				'planned_due'     => '2027-01-15',
				'primary_user_id' => 'usr_a',
				'hours_primary'   => 4.0,
			)
		);

		$kept = 0;

		foreach ( ( new ReflectionProperty( ListMemo::class, 'recent' ) )->getValue() as $workload ) {
			$kept += $this->projected( $workload );
		}

		$this->assertSame( 0, $kept, 'the schedule days are worked out for each card, never held for it' );
	}

	public function test_a_cards_workload_still_counts_the_days_a_schedule_will_cost(): void {
		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( 'usr_a' ) );

		$this->assertSame( 5, $this->projected( Commitments::live( '2027-01-11', '2027-01-15' ) ) );

		ListMemo::stop();

		$this->assertSame( 5, $this->projected( Commitments::live( '2027-01-11', '2027-01-15' ) ), 'and the same without a list' );
	}
}
