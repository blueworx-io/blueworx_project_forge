<?php
/**
 * What needs attention today.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Standup;

use Blueworx\Forge\Recurring\Reminders;
use Blueworx\Forge\Tenancy\Agents;
use Blueworx\Forge\Work\ClientReviewer;

/**
 * #169. The fifteen inclusion rules, worked out from what is true now.
 *
 * **Nothing is stored on the item, and that is the whole issue.** The obvious
 * implementation puts a flag on a record when it starts needing attention and
 * clears it when somebody deals with it — and then the flag and the reason for
 * it drift apart. A card stays on the board after the blocker was resolved
 * elsewhere; a card vanishes because somebody cleared a flag rather than doing
 * the work. Both are the same bug, and both are silent.
 *
 * So the list is computed every time it is drawn, from the same records the
 * rest of the product reads. An item is on Standup because a condition is true
 * about it right now, and it leaves the moment that stops being true. There is
 * no state to get out of step, and no sweep to run overnight — the same
 * argument Onboarding\Statuses makes about a step being late, applied to a
 * whole board.
 *
 * **A rule reports; it never decides what to do.** Each returns cards saying
 * what is true and about which record. Which section a card lands in, how it is
 * worded and what can be done from it are the board's business (#170), and
 * keeping them out of here is what lets the rules be stated as rules and tested
 * without a screen.
 *
 * This file is pure. Everything it needs is handed to it, because the alternative
 * — twelve rules each reaching for its own data — is twelve rules nobody can
 * evaluate in a test, and a board that costs a hundred queries to draw.
 */
final class Rules {

	/* --------------------------------------------------------------- the work */

	/**
	 * Past its date and not finished.
	 */
	public const OVERDUE = 'overdue';

	/**
	 * Due today. Separate from overdue because it is not late yet, and the two
	 * want different things done about them.
	 */
	public const DUE_TODAY = 'due-today';

	/**
	 * Stopped on something outside the owner's control.
	 */
	public const BLOCKED = 'blocked';

	/**
	 * Cannot move on until somebody satisfies a requirement.
	 */
	public const GATE_UNMET = 'gate-unmet';

	/* ------------------------------------------------------- waiting on a person */

	/**
	 * Handed over for review and not yet reviewed.
	 */
	public const AWAITING_REVIEW = 'awaiting-review';

	/**
	 * Approved, ready, and not released.
	 */
	public const AWAITING_RELEASE = 'awaiting-release';

	/**
	 * Reviewed and sent back with something to change.
	 */
	public const RETURNED = 'returned';

	/* ---------------------------------------------------------- waiting on us */

	/**
	 * A client has asked for something and nobody has answered.
	 */
	public const REQUEST_WAITING = 'request-waiting';

	/**
	 * A client has handed over an onboarding step for us to check.
	 */
	public const ONBOARDING_WAITING = 'onboarding-waiting';

	/**
	 * An onboarding step past the date it was wanted by.
	 */
	public const ONBOARDING_OVERDUE = 'onboarding-overdue';

	/* --------------------------------------------------------------- the studio */

	/**
	 * Somebody has more committed than they have time for.
	 */
	public const OVER_COMMITTED = 'over-committed';

	/**
	 * Something the product tried to do and could not, that a person has to
	 * pick up: an email that failed, or a client site that has stopped talking
	 * to us.
	 */
	public const NEEDS_INTERVENTION = 'needs-intervention';

	/* ---------------------------------------------------------------- forgotten */

	/**
	 * Open work nobody has touched for thirty days, and that no other rule
	 * has anything to say about (2026-10-05).
	 *
	 * The rest of the board is about work that is moving or stuck. This is
	 * about work that is neither: triaged, set aside, and then never picked
	 * up again. Left alone it would never come up in the morning, so it comes
	 * back for a second look.
	 */
	public const STALE = 'stale';

	/**
	 * How long work can go untouched before it comes back (2026-10-05).
	 */
	public const STALE_AFTER_DAYS = 30;

	/**
	 * Work before Up Next that nobody has looked at yet (#688).
	 *
	 * Early work with nothing outstanding for its next step, nothing late and
	 * nothing sent back says nothing for itself, so until now it stayed off the
	 * board until its date came round — and new work sat out of sight. This
	 * brings it up the morning after it was added, until it reaches Up Next.
	 */
	public const UNTRIAGED = 'untriaged';

	/**
	 * An urgent reminder before its day (#732).
	 *
	 * Urgent work is on the standup whatever its date, but a task is there
	 * because something about it is outstanding. A reminder's copy is ticked
	 * rather than moved through gates, so before its day nothing else would
	 * ever bring it up.
	 */
	public const URGENT = 'urgent';

	/**
	 * Days a new piece of work is given before it counts as not triaged (#688).
	 */
	public const UNTRIAGED_GRACE_DAYS = 1;

	/**
	 * The fifteen, in the order a person reads them.
	 *
	 * Work first, because most days that is the whole answer. Then the two
	 * queues that are somebody's turn, then what a client is waiting on us for,
	 * then the studio's own problems — which are the rarest and the ones most
	 * easily missed at the bottom of a long list, hence their own section
	 * rather than the end of one.
	 *
	 * @var array<int, string>
	 */
	public const ALL = array(
		self::OVERDUE,
		self::DUE_TODAY,
		self::BLOCKED,
		self::GATE_UNMET,
		self::AWAITING_REVIEW,
		self::AWAITING_RELEASE,
		self::RETURNED,
		self::URGENT,
		self::UNTRIAGED,
		self::STALE,
		self::REQUEST_WAITING,
		self::ONBOARDING_WAITING,
		self::ONBOARDING_OVERDUE,
		self::OVER_COMMITTED,
		self::NEEDS_INTERVENTION,
	);

	/**
	 * Which rules are about a piece of work, so the board can group by item.
	 *
	 * @var array<int, string>
	 */
	public const ABOUT_WORK = array(
		self::OVERDUE,
		self::DUE_TODAY,
		self::BLOCKED,
		self::GATE_UNMET,
		self::AWAITING_REVIEW,
		self::AWAITING_RELEASE,
		self::RETURNED,
		self::URGENT,
		self::UNTRIAGED,
		self::STALE,
	);

	/**
	 * Whether this is one of the fifteen.
	 *
	 * @param string $rule Rule name.
	 * @return bool
	 */
	public static function exists( string $rule ): bool {
		return in_array( $rule, self::ALL, true );
	}

	/**
	 * The whole list, from a snapshot of what is true.
	 *
	 * @param array<string, mixed> $state    items, submissions, onboarding_steps,
	 *                                       capacity, interventions.
	 * @param string               $today    YYYY-MM-DD. The day the list is read for.
	 * @param string|null          $through  YYYY-MM-DD, the last day a look-ahead covers (#572);
	 *                                       null for the plain day.
	 * @return array<int, array<string, mixed>> Cards, in rule order.
	 */
	public static function evaluate( array $state, string $today, ?string $through = null ): array {
		$cards = array();

		foreach ( (array) ( $state['items'] ?? array() ) as $item ) {
			foreach ( self::for_item( (array) $item, $today, $through ) as $card ) {
				$cards[] = $card;
			}
		}

		foreach ( (array) ( $state['submissions'] ?? array() ) as $submission ) {
			$card = self::for_submission( (array) $submission );

			if ( array() !== $card ) {
				$cards[] = $card;
			}
		}

		foreach ( (array) ( $state['onboarding_steps'] ?? array() ) as $step ) {
			foreach ( self::for_step( (array) $step, $today ) as $card ) {
				$cards[] = $card;
			}
		}

		foreach ( (array) ( $state['capacity'] ?? array() ) as $position ) {
			$card = self::for_capacity( (array) $position, null === $through ? null : array( $today, $through ) );

			if ( array() !== $card ) {
				$cards[] = $card;
			}
		}

		foreach ( (array) ( $state['interventions'] ?? array() ) as $problem ) {
			$cards[] = self::card(
				self::NEEDS_INTERVENTION,
				(string) ( $problem['subject_type'] ?? 'system' ),
				(string) ( $problem['id'] ?? '' ),
				$problem
			);
		}

		return self::in_rule_order( $cards );
	}

	/**
	 * Every rule one piece of work matches.
	 *
	 * More than one can be true at once and all of them are reported. An item
	 * that is both blocked and overdue is two different conversations, and
	 * picking one would hide the other — the board decides how to present that,
	 * not this.
	 *
	 * @param array<string, mixed> $item    The work item.
	 * @param string               $today   YYYY-MM-DD.
	 * @param string|null          $through Last day a look-ahead covers (#572); null for the plain day.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_item( array $item, string $today, ?string $through = null ): array {
		$stage    = (string) ( $item['stage'] ?? '' );
		$finished = in_array( $stage, self::FINISHED, true );
		$due      = (string) ( $item['planned_due'] ?? '' );
		$through  = null === $through || $through < $today ? $today : $through;

		/*
		 * Over is over. Cancelled, rejected or a duplicate is nobody's to do, and
		 * a reminder everyone on it has ticked is done, which is how My tasks
		 * already reads both. Deferred is still open, back at Future idea.
		 */
		if ( self::is_over( $item ) ) {
			return array();
		}

		/*
		 * Work in delivery, or waiting to be released, is off the standup
		 * until it is due today or late, unless it is Urgent (2026-09-29).
		 * Once it is back, everything about it shows. Blocked work keeps its
		 * place whatever its date.
		 */
		$dated_now = '' !== $due && $due <= $through;
		$urgent    = 'urgent' === (string) ( $item['priority'] ?? '' );

		/*
		 * #571. Work waiting on the client sits under Requires Client Review
		 * and nowhere else, whatever its date, so none of its other cards are
		 * kept. What would otherwise be lost, being sent back or late, rides
		 * on the card as a tag.
		 */
		if ( 'in-review' === $stage && ClientReviewer::is( $item ) ) {
			return array(
				self::work_card(
					self::AWAITING_REVIEW,
					$item,
					array(
						'waiting_on'      => (string) ( $item['reviewer_id'] ?? '' ),
						'waiting_on_name' => __( 'The client', 'blueworx-forge' ),
						'client_review'   => true,
						'returned'        => ! empty( $item['was_returned'] ),
						'overdue'         => '' !== $due && $due < $today,
					)
				),
			);
		}

		if ( in_array( $stage, self::IN_DELIVERY, true ) && ! $dated_now && ! $urgent ) {
			return self::stale_or_nothing( $item, $finished, $today );
		}

		$cards = array();

		/*
		 * Finished work is never late, however long it took, and never due
		 * today. It is done, and a board still shouting about it is a board
		 * people stop reading — the same rule Onboarding\Statuses applies to a
		 * checklist step.
		 */
		if ( ! $finished && '' !== $due ) {
			if ( $due < $today ) {
				$cards[] = self::work_card( self::OVERDUE, $item, array( 'due' => $due ) );
			} elseif ( $due <= $through ) {
				$cards[] = self::work_card( self::DUE_TODAY, $item, array( 'due' => $due ) );
			}
		}

		if ( 'blocked' === $stage ) {
			$cards[] = self::work_card( self::BLOCKED, $item, array( 'since' => (int) ( $item['blocked_at'] ?? 0 ) ) );
		}

		if ( 'in-review' === $stage ) {
			// #689. When the agent reviews, it waits on whoever delivers.
			$waiting = array( 'waiting_on' => Agents::stand_in( $item, 'reviewer_id', Agents::ids() ) );

			$cards[] = self::work_card( self::AWAITING_REVIEW, $item, $waiting );
		}

		if ( 'completed' === $stage ) {
			$cards[] = self::work_card( self::AWAITING_RELEASE, $item, array( 'waiting_on' => (string) ( $item['deliverer_id'] ?? '' ) ) );
		}

		// A returned item is one somebody has to pick back up, and it stays on
		// the list until it moves — not until somebody has read the feedback.
		if ( ! empty( $item['was_returned'] ) && ! $finished ) {
			$cards[] = self::work_card( self::RETURNED, $item, array( 'reason' => (string) ( $item['return_reason'] ?? '' ) ) );
		}

		/*
		 * A gate nobody can get past yet. Handed in rather than worked out here
		 * because deciding it means running the workflow engine, and a second
		 * implementation of the gates inside the standup rules is exactly the
		 * disagreement this product keeps refusing to create.
		 *
		 * Narrowed in #251, and the narrowing is the point of the rule rather
		 * than a tidy-up. Unnarrowed it matched almost everything — 171 of 204
		 * cards on a real board — because work that is not finished nearly
		 * always has something it has not done yet, and a list that long is one
		 * nobody reads. See {@see self::gate_is_news()}.
		 *
		 * A recurring chore moves by its people's ticks, not by a gate, so
		 * the seats and dates it would never fill are not news (2026-09-20).
		 */
		$chore = array() !== (array) ( $item['assignees'] ?? array() );

		if ( ! $finished && ! $chore && array() !== (array) ( $item['unmet'] ?? array() ) && self::gate_is_news( $stage, $cards ) ) {
			$cards[] = self::work_card( self::GATE_UNMET, $item, array( 'unmet' => (array) $item['unmet'] ) );
		}

		// #732. An urgent reminder with nothing else to say is still on the list.
		if ( array() === $cards && $urgent && ! $finished && Reminders::is_reminder( (string) ( $item['recurring_id'] ?? '' ) ) ) {
			$cards[] = self::work_card( self::URGENT, $item, array( 'starts' => (string) ( $item['planned_start'] ?? '' ) ) );
		}

		// Only when nothing else is said about it: a card already on the board
		// for a reason does not need a second one saying it is old.
		if ( array() === $cards ) {
			return self::untriaged_or_stale( $item, $finished, $today );
		}

		return $cards;
	}

	/**
	 * Whether a piece of work is finished with, whatever its stage says.
	 *
	 * Two kinds, both already treated as done on My tasks: work with a final
	 * outcome other than deferred (cancelled, rejected, duplicate), and a
	 * reminder whose every person has ticked it. A reminder with someone still
	 * to tick stays, and so does any other chore.
	 *
	 * @param array<string, mixed> $item The work item.
	 * @return bool
	 */
	private static function is_over( array $item ): bool {
		$outcome = (string) ( $item['terminal_outcome'] ?? '' );

		if ( '' !== $outcome && 'deferred' !== $outcome ) {
			return true;
		}

		$people = array_map( 'strval', (array) ( $item['assignees'] ?? array() ) );

		if ( array() === $people || ! Reminders::is_reminder( (string) ( $item['recurring_id'] ?? '' ) ) ) {
			return false;
		}

		return array() === array_diff( $people, array_map( 'strval', array_keys( (array) ( $item['ticks'] ?? array() ) ) ) );
	}

	/**
	 * The one card for work still before Up Next that nobody has triaged, or the
	 * untouched-for-thirty-days one, or none (#688).
	 *
	 * Reached only when nothing else is said about the item, so work with
	 * something outstanding, sent back, late or blocked keeps its own card.
	 * Recurring tasks and reminders are left out: they are made on a schedule,
	 * so there is nothing for anyone to triage. Reads `created_at`, and an
	 * unknown one is left alone for the same reason an unknown age is stale's.
	 *
	 * The day it was added is the grace: it shows from the next day, whatever
	 * time it was made, by the same UTC clock stale uses.
	 *
	 * @param array<string, mixed> $item     The work item.
	 * @param bool                 $finished Whether its stage is a finished one.
	 * @param string               $today    YYYY-MM-DD.
	 * @return array<int, array<string, mixed>>
	 */
	private static function untriaged_or_stale( array $item, bool $finished, string $today ): array {
		$added = (int) ( $item['created_at'] ?? 0 );
		$chore = array() !== (array) ( $item['assignees'] ?? array() ) || '' !== (string) ( $item['recurring_id'] ?? '' );

		if ( in_array( (string) ( $item['stage'] ?? '' ), self::BEFORE_UP_NEXT, true ) && ! $chore && 0 < $added ) {
			$first_day = (int) strtotime( $today . ' 00:00:00 UTC' ) - ( self::UNTRIAGED_GRACE_DAYS - 1 ) * DAY_IN_SECONDS;

			if ( $added < $first_day ) {
				return array( self::work_card( self::UNTRIAGED, $item, array( 'added' => gmdate( 'Y-m-d', $added ) ) ) );
			}
		}

		return self::stale_or_nothing( $item, $finished, $today );
	}

	/**
	 * The one card for work nobody has touched in thirty days, or none.
	 *
	 * Reads `updated_at`, which every edit and move writes, so "touched" means
	 * somebody changed the record. Work whose age is not known is left alone:
	 * guessing it old would put things on the board for no reason anyone could
	 * see.
	 *
	 * @param array<string, mixed> $item     The work item.
	 * @param bool                 $finished Whether its stage is a finished one.
	 * @param string               $today    YYYY-MM-DD.
	 * @return array<int, array<string, mixed>>
	 */
	private static function stale_or_nothing( array $item, bool $finished, string $today ): array {
		$touched = (int) ( $item['updated_at'] ?? 0 );

		if ( $finished || 0 >= $touched ) {
			return array();
		}

		$cutoff = (int) strtotime( $today . ' 00:00:00 UTC' ) - self::STALE_AFTER_DAYS * DAY_IN_SECONDS;

		if ( $touched >= $cutoff ) {
			return array();
		}

		return array( self::work_card( self::STALE, $item, array( 'last_touched' => gmdate( 'Y-m-d', $touched ) ) ) );
	}

	/**
	 * Whether an unmet requirement is worth telling somebody about.
	 *
	 * Two questions, and both are about the reader rather than the record.
	 *
	 * *Is it still open?* Since 2026-09-19 every stage before Released counts:
	 * a task waiting on its documentation or its design is one the team talks
	 * about in the morning, the same as one waiting on a review. (#251 had
	 * narrowed this to work somebody had scheduled; the studio asked for the
	 * earlier stages back.)
	 *
	 * *Has the board already said it?* Work that is blocked, with a reviewer,
	 * waiting to go out or handed back already carries a card saying what is
	 * holding it up. A second card for the same item adds no information and
	 * costs a line of a list that has to fit on a screen.
	 *
	 * @param string                           $stage The item's stage.
	 * @param array<int, array<string, mixed>> $cards What this item has matched so far.
	 * @return bool
	 */
	private static function gate_is_news( string $stage, array $cards ): bool {
		if ( in_array( $stage, self::FINISHED, true ) ) {
			return false;
		}

		foreach ( $cards as $card ) {
			if ( in_array( (string) $card['rule'], self::EXPLAINED, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a client's request is still waiting on us.
	 *
	 * @param array<string, mixed> $submission The request.
	 * @return array<string, mixed>
	 */
	public static function for_submission( array $submission ): array {
		$state = (string) ( $submission['intake_state'] ?? '' );

		// Received and being looked at are both still ours. Accepted, declined
		// and converted are all answers, and an answered request is not work.
		if ( ! in_array( $state, array( 'received', 'in-review' ), true ) ) {
			return array();
		}

		return self::card(
			self::REQUEST_WAITING,
			'submission',
			(string) ( $submission['id'] ?? '' ),
			array(
				'title'          => (string) ( $submission['title'] ?? '' ),
				'client_id'      => (string) ( $submission['client_id'] ?? '' ),
				'client_site_id' => (string) ( $submission['client_site_id'] ?? '' ),
				'since'          => (int) ( $submission['created_at'] ?? 0 ),
				'state'          => $state,
			)
		);
	}

	/**
	 * Every rule one onboarding step matches.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param string               $today YYYY-MM-DD.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_step( array $step, string $today ): array {
		$status  = (string) ( $step['status'] ?? '' );
		$settled = in_array( $status, array( 'approved', 'not-applicable' ), true );
		$due     = (string) ( $step['due_on'] ?? '' );

		$cards = array();

		if ( 'submitted' === $status ) {
			$cards[] = self::card(
				self::ONBOARDING_WAITING,
				'onboarding_step',
				(string) ( $step['id'] ?? '' ),
				array(
					'title'          => (string) ( $step['title'] ?? '' ),
					'client_site_id' => (string) ( $step['client_site_id'] ?? '' ),
					'critical'       => ! empty( $step['launch_critical'] ),
				)
			);
		}

		if ( ! $settled && '' !== $due && $due < $today ) {
			$cards[] = self::card(
				self::ONBOARDING_OVERDUE,
				'onboarding_step',
				(string) ( $step['id'] ?? '' ),
				array(
					'title'          => (string) ( $step['title'] ?? '' ),
					'client_site_id' => (string) ( $step['client_site_id'] ?? '' ),
					'due'            => $due,
					'critical'       => ! empty( $step['launch_critical'] ),
				)
			);
		}

		return $cards;
	}

	/**
	 * Whether somebody is committed past what they have.
	 *
	 * Only genuinely over. Tight is a planning signal and belongs on the
	 * capacity screen; a daily list that included everybody who is busy would
	 * be a daily list of the whole studio.
	 *
	 * @param array<string, mixed>             $position One person's week.
	 * @param array{0: string, 1: string}|null $window   First and last day a look-ahead covers (#572); null for the whole week.
	 * @return array<string, mixed>
	 */
	public static function for_capacity( array $position, ?array $window = null ): array {
		if ( 'over' !== (string) ( $position['band'] ?? '' ) ) {
			return array();
		}

		if ( null !== $window ) {
			$position['days'] = array_values(
				array_filter(
					(array) ( $position['days'] ?? array() ),
					static fn( $day ): bool => (string) ( $day['date'] ?? '' ) >= $window[0] && (string) ( $day['date'] ?? '' ) <= $window[1]
				)
			);

			if ( array() === $position['days'] ) {
				return array();
			}
		}

		return self::card(
			self::OVER_COMMITTED,
			'person',
			(string) ( $position['user_id'] ?? '' ),
			array(
				'display_name' => (string) ( $position['display_name'] ?? '' ),
				// Finished work used the time too (#384).
				'committed'    => (float) ( $position['committed'] ?? 0 ) + (float) ( $position['completed'] ?? 0 ),
				'available'    => (float) ( $position['available'] ?? 0 ),
				'from'         => (string) ( $position['from'] ?? '' ),
				// #508. Each day over, and the tasks that fill it.
				'days'         => (array) ( $position['days'] ?? array() ),
			)
		);
	}

	/* ---------------------------------------------------------------- internals */

	/**
	 * The stages at which work stops appearing on a daily list.
	 *
	 * @var array<int, string>
	 */
	private const FINISHED = array( 'released' );

	/**
	 * Stages on the standup only once due or late, or when Urgent (2026-09-29).
	 *
	 * @var array<int, string>
	 */
	private const IN_DELIVERY = array( 'up-next', 'design-process', 'design-review', 'in-development', 'in-review', 'completed' );

	/**
	 * Stages before Up Next, where work is still waiting to be triaged (#688).
	 * Blocked is not one of them: it has a card of its own.
	 *
	 * @var array<int, string>
	 */
	private const BEFORE_UP_NEXT = array( 'future-idea', 'triage', 'bug-tracking', 'documentation-period' );

	/**
	 * Rules that already account for why an item is not moving (#251).
	 *
	 * @var array<int, string>
	 */
	private const EXPLAINED = array(
		self::BLOCKED,
		self::AWAITING_REVIEW,
		self::AWAITING_RELEASE,
		self::RETURNED,
	);

	/**
	 * A card about a piece of work.
	 *
	 * @param string               $rule   Which rule.
	 * @param array<string, mixed> $item   The item.
	 * @param array<string, mixed> $detail Whatever that rule needs said.
	 * @return array<string, mixed>
	 */
	private static function work_card( string $rule, array $item, array $detail ): array {
		return self::card(
			$rule,
			'work_item',
			(string) ( $item['id'] ?? '' ),
			array_merge(
				array(
					'title'          => (string) ( $item['title'] ?? '' ),
					'stage'          => (string) ( $item['stage'] ?? '' ),
					// #483. Shown on the card, and what the cards sort by.
					'priority'       => (string) ( $item['priority'] ?? '' ),
					'planned_due'    => (string) ( $item['planned_due'] ?? '' ),
					'client_id'      => (string) ( $item['client_id'] ?? '' ),
					'client_site_id' => (string) ( $item['client_site_id'] ?? '' ),
					// #736. The version the card was worked out from, so a design approval
					// made from it can be refused once the task has moved on.
					'record_version' => (int) ( $item['record_version'] ?? 0 ),
					// #420. Who holds each seat, so the screen can say whose turn
					// it is by the same rule My tasks uses.
					'prior_stage'    => (string) ( $item['prior_stage'] ?? '' ),
					// A chore names its people rather than seats.
					'chore'          => ! empty( $item['assignees'] ),
					// #455. Whose it is, so two people's copies can be told apart.
					'assignees'      => array_values( array_map( 'strval', (array) ( $item['assignees'] ?? array() ) ) ),
					'seats'          => array(
						'primary_user_id' => (string) ( $item['primary_user_id'] ?? '' ),
						'designer_id'     => (string) ( $item['designer_id'] ?? '' ),
						'reviewer_id'     => (string) ( $item['reviewer_id'] ?? '' ),
						'deliverer_id'    => (string) ( $item['deliverer_id'] ?? '' ),
					),
				),
				$detail
			)
		);
	}

	/**
	 * One card.
	 *
	 * @param string               $rule    Which rule put it here.
	 * @param string               $type    What kind of record it is about.
	 * @param string               $id      Which record.
	 * @param array<string, mixed> $detail  What the rule wants said.
	 * @return array<string, mixed>
	 */
	private static function card( string $rule, string $type, string $id, array $detail ): array {
		return array(
			'rule'         => $rule,
			'subject_type' => $type,
			'subject_id'   => $id,
			'detail'       => $detail,
		);
	}

	/**
	 * The cards in the order the rules are declared in.
	 *
	 * Sorted rather than built in order, because one record can match several
	 * rules and the loops above walk records rather than rules. A stable order
	 * matters: a list that reshuffles between two page loads is one nobody can
	 * work down.
	 *
	 * @param array<int, array<string, mixed>> $cards The cards.
	 * @return array<int, array<string, mixed>>
	 */
	private static function in_rule_order( array $cards ): array {
		$rank = array_flip( self::ALL );

		usort(
			$cards,
			static function ( array $a, array $b ) use ( $rank ): int {
				$by_rule = ( $rank[ $a['rule'] ] ?? 99 ) <=> ( $rank[ $b['rule'] ] ?? 99 );

				// Then by subject, so the same two cards never swap places.
				return 0 !== $by_rule ? $by_rule : strcmp( (string) $a['subject_id'], (string) $b['subject_id'] );
			}
		);

		return $cards;
	}
}
