<?php
/**
 * When a move clears the ticks on a task.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Work\Transition;
use PHPUnit\Framework\TestCase;

/**
 * #741. A recurring task everyone ticked off is released. Brought back out of
 * Released, it is open again, so the old ticks go with it: kept, they hide it
 * from Today as though it were still done.
 */
final class WorkTicksTest extends TestCase {

	/**
	 * A recurring task.
	 *
	 * @param string               $stage Where it is.
	 * @param array<string, mixed> $ticks Who has ticked it.
	 * @return array<string, mixed>
	 */
	private function item( string $stage, array $ticks ): array {
		return array(
			'id'           => 'wrk_1',
			'stage'        => $stage,
			'recurring_id' => 'rem_1',
			'assignees'    => array( 'usr_one' ),
			'ticks'        => $ticks,
		);
	}

	public function test_leaving_released_clears_the_ticks(): void {
		$this->assertTrue( Transition::clears_ticks( $this->item( 'released', array( 'usr_one' => 1 ) ), 'up-next' ) );
	}

	public function test_staying_released_keeps_them(): void {
		$this->assertFalse( Transition::clears_ticks( $this->item( 'released', array( 'usr_one' => 1 ) ), 'released' ) );
	}

	public function test_an_open_task_keeps_a_part_ticked_list(): void {
		$this->assertFalse( Transition::clears_ticks( $this->item( 'up-next', array( 'usr_one' => 1 ) ), 'in-development' ) );
	}

	public function test_nothing_to_clear_writes_nothing(): void {
		$this->assertFalse( Transition::clears_ticks( $this->item( 'released', array() ), 'up-next' ) );
	}
}
