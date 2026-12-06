<?php
/**
 * #730. What the reads a list shares must still say for each card.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Meetings\Series;
use Blueworx\Forge\Recurring\Sources;
use Blueworx\Forge\Work\ListMemo;
use PHPUnit\Framework\TestCase;

/**
 * Meetings and schedules are read once for the stretch of days a list's cards
 * fall in. Each card must still get what a read for its own days would have
 * given it, and only its own days must ever be worked out from them.
 */
final class UpNextSharedReadTest extends TestCase {

	/**
	 * The database the test found.
	 *
	 * @var mixed
	 */
	private $saved;

	protected function setUp(): void {
		$this->saved = $GLOBALS['wpdb'];
	}

	protected function tearDown(): void {
		ListMemo::stop();

		$GLOBALS['wpdb'] = $this->saved;
	}

	/**
	 * Puts a counting stand-in for the database in place.
	 *
	 * @param array<int, array<string, mixed>> $rows What every read answers.
	 * @return object
	 */
	private function database( array $rows ): object {
		$GLOBALS['wpdb'] = new class( $rows ) extends BWX_Forge_Test_Wpdb {

			/**
			 * Reads made.
			 *
			 * @var int
			 */
			public int $reads = 0;

			/**
			 * What every read answers.
			 *
			 * @var array<int, array<string, mixed>>
			 */
			private array $answer;

			/**
			 * @param array<int, array<string, mixed>> $answer Rows.
			 */
			public function __construct( array $answer ) {
				$this->answer = $answer;
			}

			/**
			 * @param string $query  Query.
			 * @param string $output Output type.
			 * @return array<int, array<string, mixed>>
			 */
			public function get_results( string $query, $output = 'ARRAY_A' ): array {
				++$this->reads;

				return $this->answer;
			}
		};

		return $GLOBALS['wpdb'];
	}

	/**
	 * A meeting series as the database stores it.
	 *
	 * @param string $id   Id.
	 * @param string $ends When it ends, or ''.
	 * @return array<string, mixed>
	 */
	private function series( string $id, string $ends ): array {
		return array(
			'id'             => $id,
			'client_site_id' => 's',
			'client_id'      => 'c',
			'title'          => 'Weekly',
			'frequency'      => 'weekly',
			'starts_on'      => '2027-01-04',
			'ends_on'        => $ends,
			'time_of_day'    => '10:00',
			'duration_mins'  => 60,
			'timezone'       => 'UTC',
			'host_user_id'   => '3',
			'attendees'      => '',
			'attendee_ids'   => '[]',
			'planned_hours'  => 1,
			'state'          => 'active',
			'created_at'     => 0,
			'updated_at'     => 0,
			'created_by'     => 0,
			'record_version' => 1,
		);
	}

	public function test_a_series_that_ended_before_a_cards_days_is_not_handed_to_it_by_the_shared_read(): void {
		$db = $this->database( array( $this->series( 'ended', '2027-01-31' ), $this->series( 'going', '' ) ) );

		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3' ) );

		$early = array_column( Series::running_between( '2027-01-10', '2027-01-20' ), 'id' );
		$late  = array_column( Series::running_between( '2027-02-10', '2027-02-20' ), 'id' );

		$this->assertSame( array( 'ended', 'going' ), $early );
		$this->assertSame( array( 'going' ), $late );
		$this->assertSame( 1, $db->reads, 'both cards share one read' );
	}

	public function test_a_window_outside_the_announced_stretch_is_read_on_its_own(): void {
		$db = $this->database( array( $this->series( 'going', '' ) ) );

		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3' ) );

		Series::running_between( '2027-02-10', '2027-02-20' );
		Series::running_between( '2028-02-10', '2028-02-20' );

		$this->assertSame( 2, $db->reads );
	}

	public function test_running_schedules_are_read_once_for_a_list(): void {
		$db = $this->database( array() );

		ListMemo::start();
		Sources::running();
		Sources::running();

		$this->assertSame( 1, $db->reads );
	}

	public function test_a_cards_own_workload_is_not_kept_when_the_list_shares_the_reads_behind_it(): void {
		$made = 0;
		$work = static function () use ( &$made ): array {
			++$made;

			return array_fill( 0, 1000, array( 'hours' => 1 ) );
		};

		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3' ) );

		ListMemo::remember_unless_shared( 'commitments|2027-01-10|2027-01-20', '2027-01-10', '2027-01-20', $work );
		ListMemo::remember_unless_shared( 'commitments|2027-01-10|2027-01-20', '2027-01-10', '2027-01-20', $work );

		// The reads behind it are shared, so working it out again costs no
		// query. Kept for every card, overlapping cards held the same days'
		// schedules many times over and ran the server out of memory.
		$this->assertSame( 2, $made );
	}

	public function test_a_cards_own_workload_is_still_kept_when_nothing_is_shared_for_its_days(): void {
		$made = 0;
		$work = static function () use ( &$made ): array {
			++$made;

			return array();
		};

		ListMemo::start();
		ListMemo::reach( array( array( '2027-01-01', '2027-03-31' ) ), array( '3' ) );

		ListMemo::remember_unless_shared( 'commitments|2028-01-10|2028-01-20', '2028-01-10', '2028-01-20', $work );
		ListMemo::remember_unless_shared( 'commitments|2028-01-10|2028-01-20', '2028-01-10', '2028-01-20', $work );

		$this->assertSame( 1, $made );
	}

	public function test_without_a_list_every_read_goes_to_the_database(): void {
		$db = $this->database( array() );

		Sources::running();
		Sources::running();

		$this->assertSame( 2, $db->reads );
	}
}
