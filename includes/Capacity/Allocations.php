<?php
/**
 * What work commits of somebody's time, and over which days.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Capacity;

use Blueworx\Forge\Recurring\Reminders;
use Blueworx\Forge\Work\ClientReviewer;
use Blueworx\Forge\Work\Fields;
use Blueworx\Forge\Work\Stages;

/**
 * CAP-2's per-role hours, read as dated commitments (#137).
 *
 * An allocation is one person, committed for some hours, between two dates,
 * because of one piece of work. Defining it that way round rather than as a
 * total on an item is the whole point: every consumer in M7 — the cross-client
 * figure, the capacity view, the gate at Up Next — needs to know *when*, and if
 * each worked the dates out for itself they would disagree about the same item.
 *
 * There is no table behind this. The three seats, the two substitute seats, the
 * three hours figures and the two dates are already columns on the work item,
 * so a commitment is a reading of a row rather than a second record that can
 * drift from it.
 */
final class Allocations {

	/**
	 * The most days one spread-time stretch runs over (#663): about ten years.
	 * A guard against a typo, not a policy; a longer one stays on its own day.
	 */
	public const MAX_STRETCH_DAYS = 3660;

	/**
	 * The person who does the work.
	 */
	public const PRIMARY = 'primary';

	/**
	 * The person who designs it (#421).
	 */
	public const DESIGN = 'design';

	/**
	 * The person who reviews it.
	 */
	public const REVIEW = 'review';

	/**
	 * The person who ships it.
	 */
	public const DELIVERY = 'delivery';

	/**
	 * The stages at which time is committed.
	 *
	 * Up Next is where hours are reserved (COMM-2), so it is where a person
	 * starts being busy. Counting earlier stages would have everybody
	 * permanently full of ideas that will never be built, and a capacity view
	 * nobody believes is a capacity view nobody opens. Counting later ones —
	 * Completed, Released — would have finished work still taking up next
	 * month.
	 */
	public const COMMITTING = array(
		'up-next',
		// #511. Design comes after Up Next, so it is booked work too.
		'design-process',
		'in-development',
		'in-review',
	);

	/**
	 * The stages at which the time has been used (#384).
	 *
	 * Finished work stays on the days it was planned for, so ticking a task
	 * off does not make a used day look free. It is kept apart from work still
	 * to do, which is why it has its own status rather than joining COMMITTING.
	 */
	public const FINISHED = array(
		'completed',
		'released',
	);

	/**
	 * An allocation's status: the work is still to do.
	 */
	public const TO_DO = 'committed';

	/**
	 * An allocation's status: the work is done, and the time was used.
	 */
	public const DONE = 'completed';

	/**
	 * An allocation's status: the client is reviewing it (#497). Its time so
	 * far is used, as with finished work, and nobody is carrying the rest.
	 */
	public const WITH_CLIENT = 'with-client';

	/**
	 * The stage from which a seat's own part is done, while the item is still
	 * open. The doer has handed over once it is In Review, and the designer
	 * once the build starts; the reviewer and deliverer are done when the item
	 * is (FINISHED). Without this, a doer's hours stayed to do until somebody
	 * else approved the work, and landed on today as overdue (#487).
	 *
	 * @var array<string, string>
	 */
	private const PART_DONE_FROM = array(
		self::DESIGN  => 'in-development',
		self::PRIMARY => 'in-review',
	);

	/**
	 * Each seat: the hours column, whose seat it is, who may be covering, and
	 * the date its hours sit on (#513).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const SEATS = array(
		self::PRIMARY  => array( 'hours_primary', 'primary_user_id', '', 'planned_due' ),
		self::DESIGN   => array( 'hours_designer', 'designer_id', '', 'design_target' ),
		self::REVIEW   => array( 'hours_review', 'reviewer_id', 'reviewer_substitute_id', 'review_target' ),
		self::DELIVERY => array( 'hours_delivery', 'deliverer_id', 'deliverer_substitute_id', 'release_target' ),
	);

	/**
	 * Whether an item commits anybody's time at all.
	 *
	 * @param array<string, mixed> $item A hydrated work item.
	 * @return bool
	 */
	public static function counts( array $item ): bool {
		if ( ! empty( $item['archived'] ) ) {
			return false;
		}

		if ( '' !== (string) ( $item['terminal_outcome'] ?? '' ) ) {
			return false;
		}

		$stage = (string) ( $item['stage'] ?? '' );

		/*
		 * Blocked work is still on somebody's plate. It stopped for a reason
		 * outside the person's control, and the day it unblocks it has to fit
		 * somewhere — so dropping it would show room that is already spoken
		 * for. Where it was blocked before it was ever committed, it is still
		 * only an idea.
		 */
		if ( Stages::BLOCKED === $stage ) {
			$stage = (string) ( $item['prior_stage'] ?? '' );
		}

		return in_array( $stage, self::COMMITTING, true );
	}

	/**
	 * The commitments one item makes.
	 *
	 * @param array<string, mixed> $item A hydrated work item.
	 * @return array<int, array<string, mixed>>
	 */
	public static function from_item( array $item ): array {
		if ( ! self::counts( $item ) ) {
			return array();
		}

		$allocations = self::seats_of( $item );

		/*
		 * #497. While the client reviews it, nobody in the studio is carrying
		 * the work: its time so far is used, like finished work. Delivering it
		 * is not booked until the client approves (#518): until then it is
		 * not studio work, and booking it would show the deliverer busier
		 * than they are.
		 */
		if ( 'in-review' === (string) ( $item['stage'] ?? '' ) && ClientReviewer::is( $item ) ) {
			$kept = array();

			foreach ( $allocations as $allocation ) {
				if ( self::DELIVERY === $allocation['role'] ) {
					continue;
				}

				$allocation['status'] = self::WITH_CLIENT;
				$kept[]               = $allocation;
			}

			$allocations = $kept;
		}

		// Blocked work keeps the stage it stopped at, as counts() reads it.
		$stage = (string) ( $item['stage'] ?? '' );
		$stage = Stages::BLOCKED === $stage ? (string) ( $item['prior_stage'] ?? '' ) : $stage;

		foreach ( $allocations as $index => $allocation ) {
			$from = self::PART_DONE_FROM[ $allocation['role'] ] ?? '';

			if ( '' !== $from && self::TO_DO === $allocation['status'] && Stages::position( $stage ) >= Stages::position( $from ) ) {
				$allocations[ $index ]['status'] = self::DONE;
			}
		}

		return $allocations;
	}

	/**
	 * The time a finished item used, on the days it was planned for (#384).
	 *
	 * Archived and abandoned work is left out: ended work was not done, and
	 * archived work is out of the picture on purpose.
	 *
	 * @param array<string, mixed> $item A hydrated work item.
	 * @return array<int, array<string, mixed>>
	 */
	public static function finished( array $item ): array {
		if ( ! empty( $item['archived'] ) || '' !== (string) ( $item['terminal_outcome'] ?? '' ) ) {
			return array();
		}

		if ( ! in_array( (string) ( $item['stage'] ?? '' ), self::FINISHED, true ) ) {
			return array();
		}

		return self::seats_of( $item, self::DONE );
	}

	/**
	 * The commitments an item *would* make, asked before it makes them.
	 *
	 * The stage test is deliberately not run. COMMITTING begins at Up Next, so
	 * an item on its way there is not committing anything yet — which is
	 * exactly the move #141 has to weigh. Asking from_item() would return
	 * nothing and permit everything.
	 *
	 * Archived and finished work is still refused: neither is a move anybody
	 * is making.
	 *
	 * @param array<string, mixed> $item A hydrated work item.
	 * @return array<int, array<string, mixed>>
	 */
	public static function proposed( array $item ): array {
		if ( ! empty( $item['archived'] ) || '' !== (string) ( $item['terminal_outcome'] ?? '' ) ) {
			return array();
		}

		return self::seats_of( $item );
	}

	/**
	 * Each filled seat on an item, as an allocation.
	 *
	 * @param array<string, mixed> $item   A hydrated work item.
	 * @param string               $status TO_DO or DONE.
	 * @return array<int, array<string, mixed>>
	 */
	private static function seats_of( array $item, string $status = self::TO_DO ): array {
		$window = self::window( $item );

		if ( array() === $window ) {
			/*
			 * Hours with no dates are a plan nobody has finished making. #141
			 * makes both mandatory before Up Next, as its own requirement with
			 * its own message — so an item like this is left out here rather
			 * than guessed at, and the person is told about the missing dates
			 * rather than about a capacity figure derived from a guess.
			 */
			return array();
		}

		$out = array();

		/*
		 * A recurring chore (2026-09-18): everyone assigned spends the same
		 * hours on it, so each of them carries them. A fourth kind of
		 * allocation beside the three seats, and counted the same way.
		 */
		$each = round( (float) ( $item['hours_each'] ?? 0 ), 2 );

		// Commitments::live() hands over raw rows, where the list is still JSON.
		$assignees = $item['assignees'] ?? array();
		$assignees = is_string( $assignees ) ? (array) json_decode( $assignees, true ) : (array) $assignees;

		/*
		 * #573. A reminder's time sits on its first day, the day it reaches
		 * Today, however many days it covers: an assignment is done in a day
		 * (#513). A chore's sits on its due date (#650): spread over a window
		 * whose due date had been moved, a one-day read put it on a different
		 * day from a fortnight's.
		 */
		$reminder = Reminders::is_reminder( (string) ( $item['recurring_id'] ?? '' ) );
		$span     = $reminder ? array( $window[0], $window[0] ) : array( $window[1], $window[1] );

		if ( $each > 0 ) {
			foreach ( $assignees as $who ) {
				$out[] = array(
					'item_id'        => (string) ( $item['id'] ?? '' ),
					'title'          => (string) ( $item['title'] ?? '' ),
					'client_id'      => (string) ( $item['client_id'] ?? '' ),
					'client_site_id' => (string) ( $item['client_site_id'] ?? '' ),
					'role'           => 'assignee',
					'user_id'        => (string) $who,
					'covering'       => '',
					'hours'          => $each,
					'from'           => $span[0],
					'to'             => $span[1],
					'status'         => $status,
				);
			}
		}

		foreach ( self::SEATS as $role => $columns ) {
			$hours = round( (float) ( $item[ $columns[0] ] ?? 0 ), 2 );
			$seat  = (string) ( $item[ $columns[1] ] ?? '' );
			$cover = '' === $columns[2] ? '' : (string) ( $item[ $columns[2] ] ?? '' );
			$who   = '' !== $cover ? $cover : $seat;

			if ( $hours <= 0 || '' === $who ) {
				continue;
			}

			/*
			 * #513. Every assignment is done in a day, so a seat's hours sit
			 * on its own date — or on Deliver by, the end of the item's
			 * window, when that seat has none.
			 */
			$own = (string) ( $item[ $columns[3] ] ?? '' );
			$day = '' !== $own ? $own : $window[1];
			$end = $day;

			/*
			 * #663. A ticked item is the one exception: the seat's time runs
			 * from its own date to the day before the next person's, so each
			 * stretch between the stages carries its person's time. The last
			 * seat has nothing after it, and a seat with no date of its own
			 * has no stretch to run along, so both stay on their day.
			 */
			if ( ! empty( $item['spread_time'] ) && '' !== $own ) {
				$end = self::stretch_end( $item, $columns[3], $own );
			}

			$out[] = array(
				'item_id'        => (string) ( $item['id'] ?? '' ),
				'title'          => (string) ( $item['title'] ?? '' ),
				'client_id'      => (string) ( $item['client_id'] ?? '' ),
				'client_site_id' => (string) ( $item['client_site_id'] ?? '' ),
				'role'           => $role,
				'user_id'        => $who,

				/*
				 * Who is being covered, where somebody is standing in. The
				 * commitment follows whoever is doing the work (AUTH-4 records
				 * the seat); this says so on the face of it, so a capacity view
				 * can explain why somebody is carrying a review that is not
				 * theirs.
				 */
				'covering'       => '' !== $cover ? $seat : '',
				'hours'          => $hours,
				'from'           => $day,
				'to'             => $end,
				'status'         => $status,
			);
		}

		return $out;
	}

	/**
	 * The last day of a seat's stretch when its item spreads time (#663): the
	 * day before the next person's date, so the stretches do not overlap.
	 *
	 * @param array<string, mixed> $item  A hydrated work item.
	 * @param string               $field The seat's date column.
	 * @param string               $own   The seat's own date.
	 * @return string YYYY-MM-DD; the seat's own date when no later date follows.
	 */
	private static function stretch_end( array $item, string $field, string $own ): string {
		$order = Fields::DATE_ORDER;
		$after = array_slice( $order, (int) array_search( $field, $order, true ) + 1 );

		foreach ( $after as $next ) {
			$date = (string) ( $item[ $next ] ?? '' );

			if ( '' === $date ) {
				continue;
			}

			// The next date set is where the stretch ends. When it is the same
			// day there is no stretch: the hours stay on that one day, and do
			// not run on into the stretch after it.
			if ( $date <= $own ) {
				return $own;
			}

			$before = ( new \DateTimeImmutable( $date ) )->modify( '-1 day' )->format( 'Y-m-d' );

			/*
			 * A stretch can be longer than Availability reads in one go: the
			 * days are read in turn (Availability::across), so none of it is
			 * left without its hours. Only a stretch longer than anybody plans
			 * is kept on its own day, which can only over-state the load and
			 * never hide it: an end date typed as 2206 for 2026.
			 */
			$limit = ( new \DateTimeImmutable( $own ) )->modify( '+' . ( self::MAX_STRETCH_DAYS - 1 ) . ' days' )->format( 'Y-m-d' );

			if ( $before > $limit ) {
				return $own;
			}

			return $before < $own ? $own : $before;
		}

		return $own;
	}

	/**
	 * One allocation's hours, day by day.
	 *
	 * Evenly across the days the person actually works, so a fortnight's job
	 * reads as a fortnight's load. The days come from Availability, which is
	 * why a day of leave carries none of it and the rest of the window absorbs
	 * it.
	 *
	 * @param array<string, mixed>             $allocation One allocation.
	 * @param array<int, array<string, mixed>> $days       Availability::by_day for the person.
	 * @return array<string, float> Date to hours.
	 */
	public static function spread( array $allocation, array $days ): array {
		$from  = (string) ( $allocation['from'] ?? '' );
		$to    = (string) ( $allocation['to'] ?? '' );
		$hours = round( (float) ( $allocation['hours'] ?? 0 ), 2 );

		if ( '' === $from || '' === $to || $hours <= 0 ) {
			return array();
		}

		$within  = array();
		$working = array();

		foreach ( $days as $day ) {
			$date = (string) ( $day['date'] ?? '' );

			if ( $date < $from || $date > $to ) {
				continue;
			}

			$within[] = $date;

			if ( (float) ( $day['hours'] ?? 0 ) > 0 ) {
				$working[] = $date;
			}
		}

		if ( array() === $working ) {
			/*
			 * Nobody works a day in this window — all leave, or their hours
			 * were never set up. The hours still exist and somebody still owes
			 * them, so they land on the first day rather than vanishing. A
			 * total that reconciles to nothing is worse than a total that looks
			 * awkward, because the awkward one gets fixed.
			 */
			$first = array() !== $within ? $within[0] : $from;

			return array( $first => $hours );
		}

		/*
		 * Whole hundred-millionths of an hour, shared out: every day takes the same share
		 * and the odd ones are scattered evenly along the days rather than piled
		 * on the last few, so the days always add back up to the hours that were
		 * committed, none of them is ever below zero (four hours over forty-two
		 * days once left a day at minus 0.10), and a few hours over years do not
		 * all land at the far end (#663).
		 */
		// Floats hold whole numbers exactly far beyond any hours worth planning,
		// and cannot overflow where PHP's integers are thirty-two bits.
		$count  = count( $working );
		$cents  = round( $hours * 100000000 );
		$spread = array();
		$given  = 0.0;

		foreach ( $working as $index => $date ) {
			$until           = floor( $cents * ( $index + 1 ) / $count );
			$spread[ $date ] = round( ( $until - $given ) / 100000000, 8 );
			$given           = $until;
		}

		return $spread;
	}

	/**
	 * An item's window, where it has one.
	 *
	 * @param array<string, mixed> $item A hydrated work item.
	 * @return array<int, string> Empty when there are no dates.
	 */
	private static function window( array $item ): array {
		$from = (string) ( $item['planned_start'] ?? '' );
		$to   = (string) ( $item['planned_due'] ?? '' );

		if ( '' === $from && '' === $to ) {
			return array();
		}

		// One date is a plan for a day. Dates the wrong way round are a typo,
		// and reading them literally would produce an empty window that
		// silently drops the hours.
		$from = '' === $from ? $to : $from;
		$to   = '' === $to || $to < $from ? $from : $to;

		return array( $from, $to );
	}
}
