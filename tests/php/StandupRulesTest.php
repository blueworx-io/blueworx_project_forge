<?php
/**
 * What needs attention today.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

use Blueworx\Forge\Standup\Rules;
use PHPUnit\Framework\TestCase;

/**
 * #169. The fourteen inclusion rules, and the property the whole board rests on.
 *
 * **A card leaves only when the condition actually resolves.** Every test here
 * is really a test of that, from one side or the other: nothing is stored, so
 * the same records always produce the same list, and changing the record is the
 * only thing that changes it. There is deliberately no test of "dismissing a
 * card" anywhere in this file, because there is nothing here that could hide
 * one — which is the point.
 *
 * The pairs matter more than the singles. Finished work is never overdue;
 * settled steps are never overdue; a request that has been answered is not
 * waiting. Each of those is a rule that, got wrong, leaves a board full of
 * things nobody can clear — and a board people stop reading is worse than no
 * board.
 */
final class StandupRulesTest extends TestCase {

	private const TODAY = '2026-03-10';

	/**
	 * A piece of work.
	 *
	 * @param array<string, mixed> $overrides Anything else.
	 * @return array<string, mixed>
	 */
	private function item( array $overrides = array() ): array {
		return array_merge(
			array(
				'id'             => 'wrk_one',
				'title'          => 'The checkout page',
				'stage'          => 'in-development',
				'client_id'      => 'cli_one',
				'client_site_id' => 'cst_one',
				'planned_due'    => '',
				// Urgent, so work in delivery stays on the standup undated
				// (2026-09-29) and each test below is about its own rule.
				'priority'       => 'urgent',
			),
			$overrides
		);
	}

	/**
	 * Which rules a set of cards names.
	 *
	 * @param array<int, array<string, mixed>> $cards Cards.
	 * @return array<int, string>
	 */
	private function rules( array $cards ): array {
		return array_map( static fn( array $card ): string => (string) $card['rule'], $cards );
	}

	/* ---------------------------------------------------------------- the work */

	public function test_work_past_its_date_is_overdue(): void {
		$this->assertSame(
			array( Rules::OVERDUE ),
			$this->rules( Rules::for_item( $this->item( array( 'planned_due' => '2026-03-01' ) ), self::TODAY ) )
		);
	}

	public function test_work_due_today_is_not_yet_late(): void {
		// Somebody with something due today still has today to do it in, and
		// being told it is late is being told something untrue.
		$this->assertSame(
			array( Rules::DUE_TODAY ),
			$this->rules( Rules::for_item( $this->item( array( 'planned_due' => self::TODAY ) ), self::TODAY ) )
		);
	}

	public function test_work_due_later_is_not_on_the_list(): void {
		$this->assertSame(
			array(),
			Rules::for_item( $this->item( array( 'planned_due' => '2026-04-01' ) ), self::TODAY )
		);
	}

	public function test_released_work_is_never_late_however_long_it_took(): void {
		/*
		 * The rule that decides whether the board is usable. Without it every
		 * item ever delivered a day late stays on the list for ever, and within
		 * a month nobody opens it.
		 */
		$this->assertSame(
			array(),
			Rules::for_item(
				$this->item(
					array(
						'stage'       => 'released',
						'planned_due' => '2026-01-01',
					)
				),
				self::TODAY
			)
		);
	}

	public function test_work_with_no_date_is_not_late(): void {
		$this->assertSame( array(), Rules::for_item( $this->item(), self::TODAY ) );
	}

	public function test_blocked_work_is_on_the_list(): void {
		$this->assertSame(
			array( Rules::BLOCKED ),
			$this->rules( Rules::for_item( $this->item( array( 'stage' => 'blocked' ) ), self::TODAY ) )
		);
	}

	public function test_blocked_work_that_is_also_late_is_both(): void {
		/*
		 * Two different conversations — one with whoever can unblock it, one
		 * with whoever is waiting — so both are reported and the board decides
		 * how to show them. Picking one would hide the other.
		 */
		$this->assertSame(
			array( Rules::OVERDUE, Rules::BLOCKED ),
			$this->rules(
				Rules::for_item(
					$this->item(
						array(
							'stage'       => 'blocked',
							'planned_due' => '2026-03-01',
						)
					),
					self::TODAY
				)
			)
		);
	}

	/* ------------------------------------------------ in delivery (2026-09-29) */

	/**
	 * Work from Up Next to Completed, with everything that would otherwise
	 * put it on the standup.
	 *
	 * @param string               $stage     The stage.
	 * @param array<string, mixed> $overrides Anything else.
	 * @return array<string, mixed>
	 */
	private function busy_delivery( string $stage, array $overrides = array() ): array {
		return $this->item(
			array_merge(
				array(
					'stage'        => $stage,
					'unmet'        => array( array( 'id' => 'scope-agreed' ) ),
					'was_returned' => true,
					'reviewer_id'  => 'usr_reviewer',
					'deliverer_id' => 'usr_deliverer',
					'priority'     => 'normal',
				),
				$overrides
			)
		);
	}

	public function test_work_in_delivery_is_off_the_standup_until_it_is_due(): void {
		foreach ( array( 'up-next', 'design-process', 'in-development', 'in-review', 'completed' ) as $stage ) {
			$this->assertSame( array(), Rules::for_item( $this->busy_delivery( $stage ), self::TODAY ), "{$stage}, no date" );
			$this->assertSame( array(), Rules::for_item( $this->busy_delivery( $stage, array( 'planned_due' => '2026-03-11' ) ), self::TODAY ), "{$stage}, due tomorrow" );
		}
	}

	public function test_work_in_delivery_due_today_is_back_with_everything(): void {
		$rules = $this->rules( Rules::for_item( $this->busy_delivery( 'in-review', array( 'planned_due' => self::TODAY ) ), self::TODAY ) );

		$this->assertContains( Rules::DUE_TODAY, $rules );
		$this->assertContains( Rules::AWAITING_REVIEW, $rules );
		$this->assertContains( Rules::RETURNED, $rules );
	}

	public function test_work_in_delivery_past_due_is_back(): void {
		$rules = $this->rules( Rules::for_item( $this->busy_delivery( 'completed', array( 'planned_due' => '2026-03-01' ) ), self::TODAY ) );

		$this->assertContains( Rules::OVERDUE, $rules );
		$this->assertContains( Rules::AWAITING_RELEASE, $rules );
	}

	public function test_urgent_work_in_delivery_stays_on_the_standup(): void {
		$rules = $this->rules( Rules::for_item( $this->busy_delivery( 'in-development', array( 'priority' => 'urgent' ) ), self::TODAY ) );

		$this->assertContains( Rules::RETURNED, $rules );
	}

	public function test_work_before_up_next_is_on_the_standup_undated(): void {
		// #511. Design is after Up Next now, so it is delivery, not before it.
		foreach ( array( 'future-idea', 'triage', 'documentation-period' ) as $stage ) {
			$this->assertContains( Rules::RETURNED, $this->rules( Rules::for_item( $this->busy_delivery( $stage ), self::TODAY ) ), $stage );
		}
	}

	public function test_blocked_work_stays_on_the_standup_whatever_its_date(): void {
		$rules = $this->rules( Rules::for_item( $this->busy_delivery( 'blocked', array( 'prior_stage' => 'in-development' ) ), self::TODAY ) );

		$this->assertContains( Rules::BLOCKED, $rules );
	}

	public function test_a_chore_shows_only_when_due_today_or_late(): void {
		$chore = array( 'assignees' => array( 'usr_one' ) );

		$this->assertSame( array(), Rules::for_item( $this->item( $chore + array( 'stage' => 'up-next', 'planned_due' => '2026-03-11' ) ), self::TODAY ) );
		$this->assertSame( array( Rules::DUE_TODAY ), $this->rules( Rules::for_item( $this->item( $chore + array( 'stage' => 'up-next', 'planned_due' => self::TODAY ) ), self::TODAY ) ) );
		$this->assertSame( array( Rules::OVERDUE ), $this->rules( Rules::for_item( $this->item( $chore + array( 'stage' => 'up-next', 'planned_due' => '2026-03-09' ) ), self::TODAY ) ) );
	}

	public function test_work_waiting_to_be_reviewed_names_who_it_waits_on(): void {
		$cards = Rules::for_item(
			$this->item(
				array(
					'stage'       => 'in-review',
					'reviewer_id' => 'usr_reviewer',
				)
			),
			self::TODAY
		);

		$this->assertSame( array( Rules::AWAITING_REVIEW ), $this->rules( $cards ) );
		$this->assertSame( 'usr_reviewer', $cards[0]['detail']['waiting_on'] );
	}

	public function test_work_ready_and_not_released_is_waiting_on_somebody(): void {
		$cards = Rules::for_item(
			$this->item(
				array(
					'stage'         => 'completed',
					'deliverer_id'  => 'usr_deliverer',
				)
			),
			self::TODAY
		);

		$this->assertSame( array( Rules::AWAITING_RELEASE ), $this->rules( $cards ) );
		$this->assertSame( 'usr_deliverer', $cards[0]['detail']['waiting_on'] );
	}

	public function test_a_work_card_carries_its_seats_so_it_can_say_who_it_waits_on(): void {
		// #420. The screen names whose turn it is from these, by the one rule
		// My tasks uses, so the two never disagree.
		$cards = Rules::for_item(
			$this->item(
				array(
					'stage'           => 'blocked',
					'prior_stage'     => 'in-review',
					'planned_due'     => '2026-03-01',
					'primary_user_id' => 'usr_owner',
					'reviewer_id'     => 'usr_checker',
				)
			),
			self::TODAY
		);

		foreach ( $cards as $card ) {
			$this->assertSame( 'in-review', $card['detail']['prior_stage'] );
			$this->assertSame(
				array(
					'primary_user_id' => 'usr_owner',
					'designer_id'     => '',
					'reviewer_id'     => 'usr_checker',
					'deliverer_id'    => '',
				),
				$card['detail']['seats']
			);
		}
	}

	public function test_a_recurring_task_card_carries_its_people_so_it_can_say_whose_it_is(): void {
		// #455. A chore names its people rather than seats.
		$cards = Rules::for_item(
			$this->item(
				array(
					'planned_due' => self::TODAY,
					'assignees'   => array( 'usr_one' ),
				)
			),
			self::TODAY
		);

		$this->assertNotSame( array(), $cards );

		foreach ( $cards as $card ) {
			$this->assertTrue( $card['detail']['chore'] );
			$this->assertSame( array( 'usr_one' ), $card['detail']['assignees'] );
		}
	}

	public function test_work_sent_back_is_somebody_to_pick_it_up(): void {
		$this->assertSame(
			array( Rules::RETURNED ),
			$this->rules( Rules::for_item( $this->item( array( 'was_returned' => true ) ), self::TODAY ) )
		);
	}

	public function test_work_sent_back_and_then_finished_is_off_the_list(): void {
		$this->assertSame(
			array(),
			Rules::for_item(
				$this->item(
					array(
						'was_returned' => true,
						'stage'        => 'released',
					)
				),
				self::TODAY
			)
		);
	}

	public function test_a_gate_nobody_has_satisfied_is_on_the_list(): void {
		$cards = Rules::for_item(
			$this->item( array( 'unmet' => array( array( 'id' => 'scope-agreed' ) ) ) ),
			self::TODAY
		);

		$this->assertSame( array( Rules::GATE_UNMET ), $this->rules( $cards ) );
		$this->assertCount( 1, $cards[0]['detail']['unmet'] );
	}

	/** A chore is ticked, not gated: its unfilled seats are nobody's problem. */
	public function test_a_chore_is_not_held_up_by_a_gate(): void {
		$cards = Rules::for_item(
			$this->item(
				array(
					'assignees' => array( 'usr_a', 'usr_b' ),
					'unmet'     => array( array( 'id' => 'G-UP-NEXT-1' ) ),
				)
			),
			self::TODAY
		);

		$this->assertNotContains( Rules::GATE_UNMET, $this->rules( $cards ) );
	}

	public function test_a_gate_on_finished_work_is_not_a_problem(): void {
		$this->assertSame(
			array(),
			Rules::for_item(
				$this->item(
					array(
						'stage' => 'released',
						'unmet' => array( array( 'id' => 'scope-agreed' ) ),
					)
				),
				self::TODAY
			)
		);
	}

	/* ------------------------------------------- and only when it is worth saying */

	/*
	 * #251. The rule as first written matched 171 of 204 cards on a real board,
	 * which is the same as matching nothing: the list stopped being readable and
	 * took every other rule down with it. What follows is the narrowing, and the
	 * last two tests are the ones that matter most — a narrowing that quietly
	 * drops work somebody does need to look at is worse than the flood.
	 */

	public function test_every_open_stage_reports_a_requirement(): void {
		// Since 2026-09-19 work is on the standup from the day it is captured
		// until it is released: a task waiting on its documentation is one
		// the team talks about in the morning.
		$open = array( 'future-idea', 'triage', 'bug-tracking', 'documentation-period', 'design-process', 'up-next', 'in-development' );

		foreach ( $open as $stage ) {
			$cards = Rules::for_item(
				$this->item(
					array(
						'stage' => $stage,
						'unmet' => array( array( 'id' => 'scope-agreed' ) ),
					)
				),
				self::TODAY
			);

			$this->assertContains( Rules::GATE_UNMET, $this->rules( $cards ), $stage );
		}
	}

	public function test_released_work_reports_nothing(): void {
		$this->assertSame(
			array(),
			Rules::for_item(
				$this->item(
					array(
						'stage' => 'released',
						'unmet' => array( array( 'id' => 'scope-agreed' ) ),
					)
				),
				self::TODAY
			)
		);
	}

	public function test_work_that_has_been_scheduled_does_report_one(): void {
		$this->assertSame(
			array( Rules::GATE_UNMET ),
			$this->rules(
				Rules::for_item(
					$this->item(
						array(
							'stage' => 'up-next',
							'unmet' => array( array( 'id' => 'scope-agreed' ) ),
						)
					),
					self::TODAY
				)
			)
		);
	}

	public function test_blocked_work_is_not_also_reported_as_stuck(): void {
		// It already has a card saying what is holding it up. A second one adds
		// nothing and costs a line of a list that has to fit on a screen.
		$this->assertSame(
			array( Rules::BLOCKED ),
			$this->rules(
				Rules::for_item(
					$this->item(
						array(
							'stage' => 'blocked',
							'unmet' => array( array( 'id' => 'scope-agreed' ) ),
						)
					),
					self::TODAY
				)
			)
		);
	}

	public function test_work_with_a_reviewer_is_not_also_reported_as_stuck(): void {
		$this->assertSame(
			array( Rules::AWAITING_REVIEW ),
			$this->rules(
				Rules::for_item(
					$this->item(
						array(
							'stage' => 'in-review',
							'unmet' => array( array( 'id' => 'scope-agreed' ) ),
						)
					),
					self::TODAY
				)
			)
		);
	}

	public function test_work_waiting_to_go_out_is_not_also_reported_as_stuck(): void {
		$this->assertSame(
			array( Rules::AWAITING_RELEASE ),
			$this->rules(
				Rules::for_item(
					$this->item(
						array(
							'stage' => 'completed',
							'unmet' => array( array( 'id' => 'scope-agreed' ) ),
						)
					),
					self::TODAY
				)
			)
		);
	}

	public function test_work_handed_back_is_not_also_reported_as_stuck(): void {
		$this->assertSame(
			array( Rules::RETURNED ),
			$this->rules(
				Rules::for_item(
					$this->item(
						array(
							'was_returned' => 1,
							'unmet'        => array( array( 'id' => 'scope-agreed' ) ),
						)
					),
					self::TODAY
				)
			)
		);
	}

	public function test_late_work_still_says_what_is_holding_it_up(): void {
		/*
		 * The one the narrowing must not break. Work that is late *and* stuck is
		 * the most urgent thing on the board, and the date alone does not tell
		 * whoever picks it up what to do about it.
		 */
		$this->assertSame(
			array( Rules::OVERDUE, Rules::GATE_UNMET ),
			$this->rules(
				Rules::for_item(
					$this->item(
						array(
							'planned_due' => '2026-03-01',
							'unmet'       => array( array( 'id' => 'scope-agreed' ) ),
						)
					),
					self::TODAY
				)
			)
		);
	}

	public function test_the_narrowing_never_hides_a_card_of_another_rule(): void {
		// Whatever else changes, the other eleven rules answer exactly as they
		// did. A gate is allowed to go quiet; nothing else is.
		$cards = Rules::for_item(
			$this->item(
				array(
					'stage'        => 'blocked',
					'planned_due'  => '2026-03-01',
					'was_returned' => 1,
					'unmet'        => array( array( 'id' => 'scope-agreed' ) ),
				)
			),
			self::TODAY
		);

		$this->assertSame( array( Rules::OVERDUE, Rules::BLOCKED, Rules::RETURNED ), $this->rules( $cards ) );
	}

	/* ------------------------------------------------------- what clients want */

	public function test_an_unanswered_request_is_waiting_on_us(): void {
		$card = Rules::for_submission(
			array(
				'id'           => 'sub_one',
				'title'        => 'A booking form',
				'intake_state' => 'received',
			)
		);

		$this->assertSame( Rules::REQUEST_WAITING, $card['rule'] );
		$this->assertSame( 'sub_one', $card['subject_id'] );
	}

	public function test_a_request_being_looked_at_is_still_ours(): void {
		$this->assertSame(
			Rules::REQUEST_WAITING,
			Rules::for_submission( array( 'id' => 'sub_one', 'intake_state' => 'in-review' ) )['rule']
		);
	}

	public function test_an_answered_request_is_not_work(): void {
		foreach ( array( 'accepted', 'declined', 'converted' ) as $state ) {
			$this->assertSame(
				array(),
				Rules::for_submission( array( 'id' => 'sub_one', 'intake_state' => $state ) ),
				$state . ' has been answered'
			);
		}
	}

	public function test_a_step_handed_to_us_is_waiting_on_us(): void {
		$this->assertSame(
			array( Rules::ONBOARDING_WAITING ),
			$this->rules(
				Rules::for_step( array( 'id' => 'obs_one', 'status' => 'submitted' ), self::TODAY )
			)
		);
	}

	public function test_a_step_past_its_date_is_overdue(): void {
		$this->assertSame(
			array( Rules::ONBOARDING_OVERDUE ),
			$this->rules(
				Rules::for_step(
					array( 'id' => 'obs_one', 'status' => 'in-progress', 'due_on' => '2026-03-01' ),
					self::TODAY
				)
			)
		);
	}

	public function test_a_finished_step_is_never_overdue(): void {
		foreach ( array( 'approved', 'not-applicable' ) as $status ) {
			$this->assertSame(
				array(),
				Rules::for_step(
					array( 'id' => 'obs_one', 'status' => $status, 'due_on' => '2026-01-01' ),
					self::TODAY
				),
				$status . ' is finished with'
			);
		}
	}

	public function test_a_step_can_be_both_ours_and_late(): void {
		$this->assertSame(
			array( Rules::ONBOARDING_WAITING, Rules::ONBOARDING_OVERDUE ),
			$this->rules(
				Rules::for_step(
					array( 'id' => 'obs_one', 'status' => 'submitted', 'due_on' => '2026-03-01' ),
					self::TODAY
				)
			)
		);
	}

	/* ------------------------------------------------------------- the studio */

	public function test_somebody_over_their_hours_is_on_the_list(): void {
		$card = Rules::for_capacity(
			array( 'user_id' => 'usr_one', 'display_name' => 'Sam', 'band' => 'over', 'committed' => 45, 'available' => 37.5 )
		);

		$this->assertSame( Rules::OVER_COMMITTED, $card['rule'] );
		$this->assertSame( 'Sam', $card['detail']['display_name'] );
	}

	/* #508. The card says which days are over and what fills them. */
	public function test_the_days_over_go_on_the_card(): void {
		$days = array(
			array(
				'date'      => '2026-10-13',
				'used'      => 8.25,
				'available' => 7.0,
				'tasks'     => array(
					array(
						'item_id' => 'wrk_big',
						'title'   => 'Big job',
						'hours'   => 8.25,
					),
				),
			),
		);

		$card = Rules::for_capacity(
			array( 'user_id' => 'usr_one', 'display_name' => 'Sam', 'band' => 'over', 'days' => $days )
		);

		$this->assertSame( $days, $card['detail']['days'] );
	}

	public function test_somebody_merely_busy_is_not(): void {
		/*
		 * Tight is a planning signal and belongs on the capacity screen. A daily
		 * list of everybody who is busy is a daily list of the whole studio.
		 */
		foreach ( array( 'tight', 'clear', 'unrecorded' ) as $band ) {
			$this->assertSame( array(), Rules::for_capacity( array( 'user_id' => 'usr_one', 'band' => $band ) ), $band );
		}
	}

	/* ------------------------------------------------ untouched (2026-10-05) */

	/** Thirty-one days before TODAY, as a timestamp. */
	private const LONG_AGO = 1_770_000_000; // 2026-02-02

	/** Last week, as a timestamp. */
	private const RECENTLY = 1_772_700_000; // 2026-03-05

	public function test_work_nobody_has_touched_for_thirty_days_is_back_on_the_list(): void {
		$item  = $this->busy_delivery( 'in-development', array( 'updated_at' => self::LONG_AGO ) );
		$cards = Rules::for_item( $item, self::TODAY );

		$this->assertSame( array( Rules::STALE ), $this->rules( $cards ) );
		$this->assertSame( '2026-02-02', $cards[0]['detail']['last_touched'] );
	}

	public function test_work_touched_recently_stays_off(): void {
		$this->assertSame( array(), Rules::for_item( $this->busy_delivery( 'in-development', array( 'updated_at' => self::RECENTLY ) ), self::TODAY ) );
	}

	public function test_thirty_days_exactly_is_not_yet_stale(): void {
		// 2026-02-08 is thirty days before 2026-03-10; the thirty-first day is the first stale one.
		$this->assertSame( array(), Rules::for_item( $this->busy_delivery( 'in-development', array( 'updated_at' => strtotime( '2026-02-08 12:00:00 UTC' ) ) ), self::TODAY ) );
		$this->assertSame( array( Rules::STALE ), $this->rules( Rules::for_item( $this->busy_delivery( 'in-development', array( 'updated_at' => strtotime( '2026-02-07 12:00:00 UTC' ) ) ), self::TODAY ) ) );
	}

	public function test_work_already_on_the_list_is_not_also_stale(): void {
		// Something another rule says about it is the thing to act on; "untouched" adds nothing.
		$rules = $this->rules( Rules::for_item( $this->item( array( 'planned_due' => '2026-03-01', 'updated_at' => self::LONG_AGO ) ), self::TODAY ) );

		$this->assertContains( Rules::OVERDUE, $rules );
		$this->assertNotContains( Rules::STALE, $rules );
	}

	public function test_released_work_is_never_stale(): void {
		$this->assertSame( array(), Rules::for_item( $this->item( array( 'stage' => 'released', 'updated_at' => self::LONG_AGO ) ), self::TODAY ) );
	}

	public function test_work_whose_age_is_unknown_is_not_stale(): void {
		$this->assertSame( array(), Rules::for_item( $this->busy_delivery( 'in-development' ), self::TODAY ) );
		$this->assertSame( array(), Rules::for_item( $this->busy_delivery( 'in-development', array( 'updated_at' => 0 ) ), self::TODAY ) );
	}

	public function test_an_old_chore_comes_back_too(): void {
		$chore = array( 'assignees' => array( 'usr_one' ), 'stage' => 'up-next', 'updated_at' => self::LONG_AGO );

		$this->assertSame( array( Rules::STALE ), $this->rules( Rules::for_item( $this->item( $chore ), self::TODAY ) ) );
	}

	/* ------------------------------------------------------ not triaged (untriaged) */

	/**
	 * Early work nothing else says anything about, added at a given time.
	 *
	 * @param string               $stage     The stage.
	 * @param string               $added     When it was added, UTC.
	 * @param array<string, mixed> $overrides Anything else.
	 * @return array<string, mixed>
	 */
	private function early_work( string $stage, string $added, array $overrides = array() ): array {
		return $this->item(
			array_merge(
				array(
					'stage'      => $stage,
					'priority'   => 'normal',
					'created_at' => (int) strtotime( $added . ' UTC' ),
					'updated_at' => (int) strtotime( $added . ' UTC' ),
				),
				$overrides
			)
		);
	}

	public function test_early_work_added_before_today_is_not_triaged(): void {
		foreach ( array( 'future-idea', 'triage', 'bug-tracking', 'documentation-period' ) as $stage ) {
			$cards = Rules::for_item( $this->early_work( $stage, '2026-03-09 12:00:00' ), self::TODAY );

			$this->assertSame( array( Rules::UNTRIAGED ), $this->rules( $cards ), $stage );
			$this->assertSame( '2026-03-09', $cards[0]['detail']['added'], $stage );
		}
	}

	public function test_early_work_added_today_waits_until_tomorrow(): void {
		$this->assertSame( array(), Rules::for_item( $this->early_work( 'triage', '2026-03-10 00:00:00' ), self::TODAY ) );
		$this->assertSame( array(), Rules::for_item( $this->early_work( 'triage', '2026-03-10 23:59:59' ), self::TODAY ) );
		$this->assertSame( array( Rules::UNTRIAGED ), $this->rules( Rules::for_item( $this->early_work( 'triage', '2026-03-09 23:59:59' ), self::TODAY ) ) );
	}

	public function test_the_grace_day_follows_the_day_the_list_is_read_for(): void {
		$item = $this->early_work( 'triage', '2026-03-10 09:00:00' );

		$this->assertSame( array(), Rules::for_item( $item, self::TODAY ) );
		$this->assertSame( array( Rules::UNTRIAGED ), $this->rules( Rules::for_item( $item, '2026-03-11' ) ) );
	}

	public function test_work_from_up_next_on_is_never_not_triaged(): void {
		foreach ( array( 'up-next', 'design-process', 'in-development', 'in-review', 'completed', 'released' ) as $stage ) {
			$this->assertSame( array(), Rules::for_item( $this->early_work( $stage, '2026-03-01 12:00:00' ), self::TODAY ), $stage );
		}
	}

	public function test_early_work_with_something_outstanding_keeps_its_own_card(): void {
		$item = $this->early_work( 'triage', '2026-03-01 12:00:00', array( 'unmet' => array( array( 'id' => 'scope-agreed' ) ) ) );

		$this->assertSame( array( Rules::GATE_UNMET ), $this->rules( Rules::for_item( $item, self::TODAY ) ) );
	}

	public function test_early_work_sent_back_keeps_its_own_card(): void {
		$item = $this->early_work( 'triage', '2026-03-01 12:00:00', array( 'was_returned' => true ) );

		$this->assertSame( array( Rules::RETURNED ), $this->rules( Rules::for_item( $item, self::TODAY ) ) );
	}

	public function test_early_work_that_is_late_keeps_its_own_card(): void {
		$item = $this->early_work( 'triage', '2026-03-01 12:00:00', array( 'planned_due' => '2026-03-05' ) );

		$this->assertSame( array( Rules::OVERDUE ), $this->rules( Rules::for_item( $item, self::TODAY ) ) );
	}

	public function test_recurring_tasks_and_reminders_are_left_out(): void {
		$chore    = $this->early_work( 'future-idea', '2026-03-01 12:00:00', array( 'assignees' => array( 'usr_one' ) ) );
		$reminder = $this->early_work( 'future-idea', '2026-03-01 12:00:00', array( 'recurring_id' => 'rem_one' ) );

		$this->assertSame( array(), Rules::for_item( $chore, self::TODAY ) );
		$this->assertSame( array(), Rules::for_item( $reminder, self::TODAY ) );
	}

	public function test_work_whose_added_date_is_unknown_is_not_flagged(): void {
		$item = $this->early_work( 'triage', '2026-03-01 12:00:00', array( 'created_at' => 0, 'updated_at' => 0 ) );

		$this->assertSame( array(), Rules::for_item( $item, self::TODAY ) );
	}

	public function test_not_triaged_takes_the_place_of_untouched_for_work_before_up_next(): void {
		$item = $this->early_work( 'triage', '2026-01-01 12:00:00' );

		$this->assertSame( array( Rules::UNTRIAGED ), $this->rules( Rules::for_item( $item, self::TODAY ) ) );
	}

	public function test_not_triaged_is_one_of_the_fifteen_and_about_work(): void {
		$this->assertCount( 15, Rules::ALL );
		$this->assertTrue( Rules::exists( 'untriaged' ) );
		$this->assertContains( Rules::UNTRIAGED, Rules::ABOUT_WORK );
	}

	/* ---------------------------------------- over is over (cancelled, ticked) */

	public function test_cancelled_rejected_or_duplicate_work_is_not_on_the_list(): void {
		foreach ( array( 'cancelled', 'rejected', 'duplicate' ) as $outcome ) {
			$item = $this->item( array( 'planned_due' => '2026-03-01', 'terminal_outcome' => $outcome, 'assignees' => array( 'usr_one' ) ) );

			$this->assertSame( array(), Rules::for_item( $item, self::TODAY ), $outcome );
			$this->assertSame( array(), Rules::evaluate( array( 'items' => array( $item ) ), self::TODAY ), $outcome );
		}
	}

	public function test_deferred_work_stays_on_the_list(): void {
		$item = $this->item( array( 'planned_due' => '2026-03-01', 'terminal_outcome' => 'deferred' ) );

		$this->assertSame( array( Rules::OVERDUE ), $this->rules( Rules::for_item( $item, self::TODAY ) ) );
	}

	public function test_a_reminder_everyone_has_ticked_is_not_on_the_list(): void {
		$item = $this->item(
			array(
				'planned_due'  => '2026-03-01',
				'recurring_id' => 'rem_one',
				'assignees'    => array( 'usr_one', 'usr_two' ),
				'ticks'        => array( 'usr_one' => 1_770_000_000, 'usr_two' => 1_770_000_100 ),
			)
		);

		$this->assertSame( array(), Rules::for_item( $item, self::TODAY ) );
	}

	public function test_a_reminder_with_someone_still_to_tick_stays_on_the_list(): void {
		$item = $this->item(
			array(
				'planned_due'  => '2026-03-01',
				'recurring_id' => 'rem_one',
				'assignees'    => array( 'usr_one', 'usr_two' ),
				'ticks'        => array( 'usr_one' => 1_770_000_000 ),
			)
		);

		$this->assertSame( array( Rules::OVERDUE ), $this->rules( Rules::for_item( $item, self::TODAY ) ) );

		$item['ticks'] = array();

		$this->assertSame( array( Rules::OVERDUE ), $this->rules( Rules::for_item( $item, self::TODAY ) ) );
	}

	/* ----------------------------------------------------------- the whole list */

	public function test_the_list_is_everything_that_is_true(): void {
		$cards = Rules::evaluate(
			array(
				'items'            => array(
					$this->item( array( 'id' => 'wrk_late', 'planned_due' => '2026-03-01' ) ),
					$this->item( array( 'id' => 'wrk_stuck', 'stage' => 'blocked' ) ),
				),
				'submissions'      => array( array( 'id' => 'sub_one', 'intake_state' => 'received' ) ),
				'onboarding_steps' => array( array( 'id' => 'obs_one', 'status' => 'submitted' ) ),
				'capacity'         => array( array( 'user_id' => 'usr_one', 'band' => 'over' ) ),
				'interventions'    => array( array( 'id' => 'nev_one', 'subject_type' => 'notification' ) ),
			),
			self::TODAY
		);

		$this->assertSame(
			array(
				Rules::OVERDUE,
				Rules::BLOCKED,
				Rules::REQUEST_WAITING,
				Rules::ONBOARDING_WAITING,
				Rules::OVER_COMMITTED,
				Rules::NEEDS_INTERVENTION,
			),
			$this->rules( $cards )
		);
	}

	public function test_the_same_records_always_give_the_same_list(): void {
		/*
		 * Nothing is stored, so nothing can drift — and the order is fixed as
		 * well as the contents, because a list that reshuffles between two page
		 * loads is one nobody can work down.
		 */
		$state = array(
			'items' => array(
				$this->item( array( 'id' => 'wrk_b', 'stage' => 'blocked' ) ),
				$this->item( array( 'id' => 'wrk_a', 'planned_due' => '2026-03-01' ) ),
			),
		);

		$this->assertSame( Rules::evaluate( $state, self::TODAY ), Rules::evaluate( $state, self::TODAY ) );
	}

	public function test_an_empty_studio_has_an_empty_list(): void {
		// And says so by being empty, rather than by inventing a card.
		$this->assertSame( array(), Rules::evaluate( array(), self::TODAY ) );
	}

	public function test_a_card_names_the_record_it_is_about(): void {
		// So the board can open the thing rather than describing it.
		foreach ( Rules::evaluate( array( 'items' => array( $this->item( array( 'stage' => 'blocked' ) ) ) ), self::TODAY ) as $card ) {
			$this->assertSame( 'work_item', $card['subject_type'] );
			$this->assertSame( 'wrk_one', $card['subject_id'] );
			$this->assertTrue( Rules::exists( $card['rule'] ) );
		}
	}

	public function test_work_waiting_on_the_client_has_only_the_client_review_card(): void {
		// #571. Overdue as well as in review, and still only the one card.
		$cards = Rules::for_item(
			$this->item( array( 'stage' => 'in-review', 'reviewer_id' => 'client', 'planned_due' => '2026-03-01' ) ),
			self::TODAY
		);

		$this->assertSame( array( Rules::AWAITING_REVIEW ), $this->rules( $cards ) );
		$this->assertTrue( $cards[0]['detail']['client_review'] );
	}

	public function test_client_review_shows_whatever_its_date_and_carries_why_it_is_urgent(): void {
		foreach ( array( '', '2026-04-01' ) as $due ) {
			$cards = Rules::for_item(
				$this->item( array( 'stage' => 'in-review', 'reviewer_id' => 'client', 'planned_due' => $due, 'priority' => 'normal' ) ),
				self::TODAY
			);

			$this->assertSame( array( Rules::AWAITING_REVIEW ), $this->rules( $cards ), "due '{$due}'" );
			$this->assertFalse( $cards[0]['detail']['overdue'] );
			$this->assertFalse( $cards[0]['detail']['returned'] );
		}

		$late = Rules::for_item(
			$this->item( array( 'stage' => 'in-review', 'reviewer_id' => 'client', 'planned_due' => '2026-03-01', 'was_returned' => true, 'unmet' => array( array( 'id' => 'x' ) ) ) ),
			self::TODAY
		);

		$this->assertSame( array( Rules::AWAITING_REVIEW ), $this->rules( $late ) );
		$this->assertTrue( $late[0]['detail']['overdue'] );
		$this->assertTrue( $late[0]['detail']['returned'] );
	}

	public function test_a_week_look_ahead_includes_day_six_and_not_day_seven(): void {
		$six   = $this->item( array( 'stage' => 'triage', 'planned_due' => '2026-03-16' ) );
		$seven = $this->item( array( 'stage' => 'triage', 'planned_due' => '2026-03-17' ) );

		$this->assertSame( array( Rules::DUE_TODAY ), $this->rules( Rules::for_item( $six, self::TODAY, '2026-03-16' ) ) );
		$this->assertSame( array(), Rules::for_item( $seven, self::TODAY, '2026-03-16' ) );
	}

	public function test_work_waiting_on_a_team_reviewer_keeps_its_other_cards(): void {
		$cards = Rules::for_item(
			$this->item( array( 'stage' => 'in-review', 'reviewer_id' => 'usr_reviewer', 'planned_due' => '2026-03-01' ) ),
			self::TODAY
		);

		$this->assertSame( array( Rules::OVERDUE, Rules::AWAITING_REVIEW ), $this->rules( $cards ) );
		$this->assertArrayNotHasKey( 'client_review', $cards[1]['detail'] );
	}

	public function test_a_look_ahead_counts_work_due_through_its_last_day(): void {
		$item = $this->item( array( 'stage' => 'triage', 'planned_due' => '2026-03-13' ) );

		$this->assertSame( array(), Rules::for_item( $item, self::TODAY ) );
		$this->assertSame( array(), Rules::for_item( $item, self::TODAY, '2026-03-12' ) );
		$this->assertSame( array( Rules::DUE_TODAY ), $this->rules( Rules::for_item( $item, self::TODAY, '2026-03-16' ) ) );
		// Read for the day itself, it is the same work as today's list.
		$this->assertSame( array( Rules::DUE_TODAY ), $this->rules( Rules::for_item( $item, '2026-03-13', '2026-03-13' ) ) );
		$this->assertSame( array( Rules::OVERDUE ), $this->rules( Rules::for_item( $item, '2026-03-14', '2026-03-14' ) ) );
	}

	public function test_a_look_ahead_shows_only_the_over_hours_days_it_covers(): void {
		$position = array(
			'user_id' => 'usr_one',
			'band'    => 'over',
			'days'    => array(
				array( 'date' => '2026-03-10', 'used' => 9, 'available' => 8, 'tasks' => array() ),
				array( 'date' => '2026-03-12', 'used' => 9, 'available' => 8, 'tasks' => array() ),
			),
		);

		$this->assertCount( 2, Rules::for_capacity( $position )['detail']['days'] );
		$this->assertCount( 1, Rules::for_capacity( $position, array( '2026-03-11', '2026-03-12' ) )['detail']['days'] );
		$this->assertSame( array(), Rules::for_capacity( $position, array( '2026-03-11', '2026-03-11' ) ) );
	}

	public function test_there_are_fifteen_of_them(): void {
		$this->assertCount( 15, Rules::ALL );
		$this->assertSame( Rules::ALL, array_unique( Rules::ALL ) );
		$this->assertFalse( Rules::exists( 'looks-a-bit-quiet' ) );
	}

	/* ------------------------------------------------------- urgent reminders */

	/**
	 * A reminder's copy before its day, at Up Next, for one person (#732).
	 *
	 * @param string $priority Its priority.
	 * @param string $due      Its last day.
	 * @return array<string, mixed>
	 */
	private function reminder_copy( string $priority, string $due = '2026-03-17' ): array {
		return $this->item(
			array(
				'stage'         => 'up-next',
				'priority'      => $priority,
				'planned_start' => $due,
				'planned_due'   => $due,
				'recurring_id'  => 'rem_one',
				'assignees'     => array( 'usr_one' ),
			)
		);
	}

	public function test_an_urgent_reminder_is_on_the_list_before_its_day(): void {
		$cards = Rules::for_item( $this->reminder_copy( 'urgent' ), self::TODAY );

		$this->assertSame( array( Rules::URGENT ), $this->rules( $cards ) );
		$this->assertSame( '2026-03-17', $cards[0]['detail']['starts'] );
	}

	public function test_a_reminder_that_is_not_urgent_waits_for_its_day(): void {
		$this->assertSame( array(), Rules::for_item( $this->reminder_copy( 'high' ), self::TODAY ) );
	}

	public function test_an_urgent_reminder_on_its_day_is_due_today_and_nothing_more(): void {
		$this->assertSame( array( Rules::DUE_TODAY ), $this->rules( Rules::for_item( $this->reminder_copy( 'urgent', self::TODAY ), self::TODAY ) ) );
	}

	public function test_urgent_is_one_of_the_fifteen_and_about_work(): void {
		$this->assertTrue( Rules::exists( 'urgent' ) );
		$this->assertContains( Rules::URGENT, Rules::ABOUT_WORK );
	}
}
