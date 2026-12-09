<?php
/**
 * Whether a move would over-book anybody.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Capacity;

use Blueworx\Forge\Tenancy\Users;
use Blueworx\Forge\Work\ListMemo;
use Blueworx\Forge\Work\Transition;

/**
 * CAP-E1: the one place that answers "would this over-book anybody?" (#141).
 *
 * Everything that refuses on capacity asks this — the gate at Up Next, the
 * recheck at In Development, and the screen that shows why. That is the point
 * of it being one class rather than three call sites: the gate and the Capacity
 * screen have to agree about the same person in the same week, and three
 * implementations of the same arithmetic do not stay agreed.
 *
 * Two things make it more than a call to Position.
 *
 * **The item is not counted yet.** Allocations::COMMITTING begins at Up Next,
 * so an item on its way there commits nothing and Position would report a world
 * without it. So the item's own allocations are always added on top, and always
 * removed from the existing set first — because an item entering In Development
 * is already at Up Next and already in that set, and counted twice a job that
 * exactly fills a week would refuse itself.
 *
 * **Week by week (CAP-E2).** Any single week that tips somebody over counts. A
 * total across the whole job hides the two-month piece of work that is
 * comfortable on average and leaves somebody with nothing free next week —
 * which is the case worth catching, and the one the Capacity screen already
 * shows in red.
 */
final class Impact {

	/**
	 * Whether a move leaves everybody inside their hours.
	 *
	 * @param array<string, mixed> $impact An assessment.
	 * @return bool
	 */
	public static function clear( array $impact ): bool {
		return array() === (array) ( $impact['over'] ?? array() );
	}

	/**
	 * The most days one read made for a whole list may cover (#730). A year and
	 * a bit: wider than any one job, and well inside what Availability will
	 * work out day by day, so a stray date years away cannot make every other
	 * card's read ask for years of days.
	 */
	public const REACH_DAYS = 400;

	/**
	 * The weeks one stretch of a long window covers (#663): inside what
	 * Availability reads in one go, what Periods makes weeks of, and the thousand
	 * days a daily schedule is read for at a time: 994 days, Monday to Sunday.
	 */
	public const STRETCH_WEEKS = 142;

	/**
	 * The most stretches one window is weighed in: about twelve years.
	 */
	public const MAX_STRETCHES = 4;

	/**
	 * Says what the cards on a list will be weighed over, before any of them is,
	 * so the commitments and hours behind all of them are read once for the
	 * stretch of days they fall in rather than once for each card's own days
	 * (#730). Does nothing when no list is being drawn, and a card the list did
	 * not announce is read for its own days as it always was.
	 *
	 * @param array<int, array<string, mixed>> $items The list's items.
	 */
	public static function announce( array $items ): void {
		if ( ! ListMemo::is_on() ) {
			return;
		}

		$windows = array();
		$people  = array();
		$today   = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );

		foreach ( $items as $item ) {
			// Only cards whose next move asks about capacity: a released card's
			// old dates would otherwise stretch every other card's read.
			if ( ! Transition::next_asks( $item, 'capacity' ) ) {
				continue;
			}

			$proposed = Allocations::proposed( $item );

			if ( array() === $proposed ) {
				continue;
			}

			// The same whole-week stretches a card is weighed over (#663), or the
			// reads shared here would not be the reads it asks for.
			foreach ( self::stretches_of( $proposed, $today ) as $stretch ) {
				$windows[] = $stretch;
			}

			foreach ( array_column( $proposed, 'user_id' ) as $person ) {
				$people[ (string) $person ] = true;
			}
		}

		ListMemo::reach( self::reaches( $windows ), array_map( 'strval', array_keys( $people ) ) );
	}

	/**
	 * Windows gathered into stretches of days each read once: windows that fall
	 * within {@see self::REACH_DAYS} of where the stretch began share it, and
	 * one further off is a stretch of its own. A window longer than that is in
	 * none, and is read alone.
	 *
	 * @param array<int, array{0: string, 1: string}> $windows Each [from, to], inclusive.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function reaches( array $windows ): array {
		$windows = array_values(
			array_filter(
				$windows,
				// A card longer than the limit is read for its own days, as it
				// always was, rather than widening every card's read inside it.
				static fn( array $window ): bool => '' !== $window[0] && '' !== $window[1] && $window[0] <= $window[1]
					&& self::days_between( $window[0], $window[1] ) <= self::REACH_DAYS
			)
		);

		usort( $windows, static fn( array $a, array $b ): int => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );

		$reaches = array();

		foreach ( $windows as $window ) {
			$last = count( $reaches ) - 1;

			if ( $last >= 0 && self::days_between( $reaches[ $last ][0], max( $reaches[ $last ][1], $window[1] ) ) <= self::REACH_DAYS ) {
				$reaches[ $last ][1] = max( $reaches[ $last ][1], $window[1] );
				continue;
			}

			$reaches[] = $window;
		}

		return $reaches;
	}

	/**
	 * Whole days from one date to another.
	 *
	 * @param string $from YYYY-MM-DD.
	 * @param string $to   YYYY-MM-DD.
	 * @return int
	 */
	private static function days_between( string $from, string $to ): int {
		return (int) floor( ( (int) strtotime( $to . ' 00:00:00 UTC' ) - (int) strtotime( $from . ' 00:00:00 UTC' ) ) / DAY_IN_SECONDS );
	}

	/**
	 * What this item would do to the people in its seats.
	 *
	 * @param array<string, mixed> $item A hydrated work item.
	 * @return array{over: array<int, array<string, mixed>>, window: array{from: string, to: string}}
	 */
	public static function of( array $item ): array {
		$proposed = Allocations::proposed( $item );

		if ( array() === $proposed ) {
			return self::nothing();
		}

		// #513. Each seat sits on its own day, so the window runs from the
		// earliest of them to the latest.
		$from = (string) min( array_column( $proposed, 'from' ) );
		$to   = (string) max( array_column( $proposed, 'to' ) );

		if ( '' === $from || '' === $to ) {
			return self::nothing();
		}

		$user_ids = array_values( array_unique( array_column( $proposed, 'user_id' ) ) );
		$people   = $user_ids;
		sort( $people );
		$today = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );

<<<<<<< HEAD
		/*
		 * #663. Spread time can run an item for years, past what one read of
		 * availability or one run of weeks covers. Each seat's own days are
		 * weighed a stretch at a time, so two long seats are both weighed to
		 * the end and the years between them are not, and what is over in any
		 * stretch is over.
		 */
		$over = array();

		foreach ( self::stretches_of( $proposed, $today ) as $stretch ) {
			$from_of = $stretch[0];
			$to_of   = $stretch[1];

			// #702. Read once per list for cards on the same days, not once per card.
			// #730. Unless the list already shares the reads behind those days: then
			// each card's workload is worked out and let go, not kept card by card.
			// Only the stored work is kept: the meetings and schedules come from
			// reads the list shares, and kept with it they were held again for
			// every card.
			$part = self::assess(
				$proposed,
				array_merge(
					ListMemo::remember_unless_shared( "commitments|{$from_of}|{$to_of}", $from_of, $to_of, static fn(): array => Commitments::stored( $from_of, $to_of ) ),
					Commitments::loads( $from_of, $to_of )
				),
				ListMemo::remember( 'availability|' . implode( ',', $people ) . "|{$from_of}|{$to_of}", static fn(): array => Availability::for_people( $user_ids, $from_of, $to_of ) ),
				$from_of,
				$to_of,
				$today
			);

			foreach ( $part['over'] as $entry ) {
				// A week two stretches both reach is over once, not twice.
				$over[ $entry['user_id'] . '|' . $entry['week_from'] ] ??= $entry;
			}
		}

		$over = array_values( $over );

		return self::named(
			array(
				'over'   => $over,
				'window' => array(
					'from' => $from,
					'to'   => $to,
				),
			)
		);
	}

	/**
	 * The stretches that weigh a set of allocations (#663).
	 *
	 * Each allocation's own days, taken out to whole weeks Monday to Sunday: a
	 * week is weighed whole or not at all. Work still to do on days that have
	 * gone lands on today, so the days before today are weighed as today's week
	 * and an allocation wholly in the past is weighed there alone. Ranges that sit close together share a read, as
	 * the window of an ordinary item always has; a long one is cut as
	 * {@see self::stretches()} does.
	 *
	 * @param array<int, array<string, mixed>> $proposed What an item would commit.
	 * @param string                           $today    YYYY-MM-DD.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function stretches_of( array $proposed, string $today ): array {
		$ranges = array();

		foreach ( $proposed as $allocation ) {
			$from = (string) ( $allocation['from'] ?? '' );
			$to   = (string) ( $allocation['to'] ?? '' );

			if ( '' === $from || '' === $to ) {
				continue;
			}

			// Days that have gone put their hours on today (#487), so nothing
			// before today's week is weighed, however long ago the work was due.
			$from     = $from < $today ? $today : $from;
			$to       = $to < $today ? $today : $to;
			$ranges[] = array( self::monday_of( $from ), self::sunday_of( $to ) );
		}

		usort( $ranges, static fn( array $a, array $b ): int => $a <=> $b );

		$groups = array();

		foreach ( $ranges as $range ) {
			$last = count( $groups ) - 1;

			if ( $last >= 0 && self::days_between( $groups[ $last ][0], max( $groups[ $last ][1], $range[1] ) ) < self::STRETCH_WEEKS * 7 ) {
				$groups[ $last ][1] = max( $groups[ $last ][1], $range[1] );
				continue;
			}

			$groups[] = $range;
		}

		$all = array();

		foreach ( $groups as $group ) {
			foreach ( self::stretches( $group[0], $group[1] ) as $stretch ) {
				$all[ $stretch[0] . '|' . $stretch[1] ] = $stretch;
			}
		}

		return array_values( $all );
	}

	/**
	 * The Monday of the week a date falls in.
	 *
	 * @param string $date YYYY-MM-DD.
	 * @return string
	 */
	private static function monday_of( string $date ): string {
		$midnight = (int) strtotime( $date . ' 00:00:00 UTC' );

		return gmdate( 'Y-m-d', $midnight - ( ( (int) gmdate( 'N', $midnight ) - 1 ) * DAY_IN_SECONDS ) );
	}

	/**
	 * The Sunday of the week a date falls in.
	 *
	 * @param string $date YYYY-MM-DD.
	 * @return string
	 */
	private static function sunday_of( string $date ): string {
		$midnight = (int) strtotime( $date . ' 00:00:00 UTC' );

		return gmdate( 'Y-m-d', $midnight + ( ( 7 - (int) gmdate( 'N', $midnight ) ) * DAY_IN_SECONDS ) );
	}

	/**
	 * A window cut into stretches Availability and Periods each read whole
	 * (#663): about three years, each from a Monday to a Sunday. A window longer than
	 * a few of those is a mistyped year, and what is past them is not weighed.
	 *
	 * @param string $from YYYY-MM-DD, inclusive.
	 * @param string $to   YYYY-MM-DD, inclusive.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function stretches( string $from, string $to ): array {
		$out   = array();
		$start = $from;

		if ( '' === $from || '' === $to ) {
			return $out;
		}

		$start = self::monday_of( $from );
		$to    = self::sunday_of( $to );

		for ( $made = 0; $made < self::MAX_STRETCHES && $start <= $to; $made++ ) {
			$midnight = (int) strtotime( $start . ' 00:00:00 UTC' );
			$end      = gmdate( 'Y-m-d', $midnight + ( ( self::STRETCH_WEEKS * 7 ) - 1 ) * DAY_IN_SECONDS );
			$end      = $end < $to ? $end : $to;
			$out[]    = array( $start, $end );
			$start    = gmdate( 'Y-m-d', (int) strtotime( $end . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );
		}

		return $out;
	}

	/**
	 * The same assessment with each person's name on it.
	 *
	 * Added here rather than left to the screen. A refusal that says an id is
	 * over-booked is a refusal nobody can act on, and every screen that had to
	 * look the name up separately would be one more place to get it wrong.
	 *
	 * @param array<string, mixed> $impact An assessment.
	 * @return array{over: array<int, array<string, mixed>>, window: array{from: string, to: string}}
	 */
	private static function named( array $impact ): array {
		foreach ( $impact['over'] as $index => $entry ) {
			// #730. A person is looked up once per list, not once for every card
			// they leave over-booked.
			$who    = (string) $entry['user_id'];
			$person = ListMemo::remember( "person|{$who}", static fn(): ?array => Users::get( $who ) );

			$impact['over'][ $index ]['display_name'] = null === $person
				? (string) $entry['user_id']
				: (string) $person['display_name'];
		}

		return $impact;
	}

	/**
	 * The same answer from figures already in hand.
	 *
	 * No database in it, so every rule above can be stated in a test rather
	 * than inferred from a site.
	 *
	 * @param array<int, array<string, mixed>>                $proposed     What this item would commit.
	 * @param array<int, array<string, mixed>>                $existing     Every live allocation, this item's included.
	 * @param array<string, array<int, array<string, mixed>>> $days_by_user Availability::by_day per person.
	 * @param string                                          $from         YYYY-MM-DD, inclusive.
	 * @param string                                          $to           YYYY-MM-DD, inclusive.
	 * @param string                                          $today        YYYY-MM-DD; the site's today when empty.
	 * @return array{over: array<int, array<string, mixed>>, window: array{from: string, to: string}}
	 */
	public static function assess( array $proposed, array $existing, array $days_by_user, string $from, string $to, string $today = '' ): array {
		if ( array() === $proposed || '' === $from || '' === $to ) {
			// No seats filled, or no dates to weigh them over. Both are their
			// own unmet requirement at Up Next, with their own message.
			return self::nothing();
		}

		$today   = '' === $today ? ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ) : $today;
		$item_id = (string) ( $proposed[0]['item_id'] ?? '' );

		/*
		 * This item's own allocations, wherever they already are. Removed and
		 * then added back, so the same code path serves a move into Up Next
		 * (not there yet) and one into In Development (there already).
		 */
		$others = array_values(
			array_filter(
				$existing,
				static function ( array $allocation ) use ( $item_id ): bool {
					return (string) ( $allocation['item_id'] ?? '' ) !== $item_id;
				}
			)
		);

		$committed = Commitments::gather( array_merge( $others, $proposed ), $days_by_user, $today );

		// What this item alone asks of each person, by day, worked out the same
		// way: a week is only made over by it where it puts hours in.
		$mine  = Commitments::gather( $proposed, $days_by_user, $today );
		$weeks = Periods::weeks( $from, $to );
		$over  = array();
		$seen  = array();

		foreach ( $proposed as $allocation ) {
			$user_id = (string) $allocation['user_id'];

			// An item can put the same person in two seats. Their week is over
			// once, not twice, and two rows would read as two problems.
			if ( isset( $seen[ $user_id ] ) ) {
				continue;
			}

			$seen[ $user_id ] = true;
			$days             = (array) ( $days_by_user[ $user_id ] ?? array() );
			$by_day           = (array) ( $committed[ $user_id ]['by_day'] ?? array() );

			// Finished work used its days (#384), so it takes up room here too.
			$done = (array) ( $committed[ $user_id ]['completed_by_day'] ?? array() );

			// #663. Only the weeks this task puts hours on this person in: a week
			// where it asks nothing of them (leave, or somebody else's seat) is
			// not made over by it.
			$asked = (array) ( $mine[ $user_id ]['by_day'] ?? array() );

			foreach ( $weeks as $week ) {
				$booked = false;

				foreach ( $asked as $date => $hours ) {
					if ( (string) $date >= $week['from'] && (string) $date <= $week['to'] && $hours > 0 ) {
						$booked = true;
						break;
					}
				}

				if ( ! $booked ) {
					continue;
				}

				$position = Position::over( $days, $by_day, $week['from'], $week['to'], $done );

				if ( Position::OVER !== $position['band'] ) {
					continue;
				}

				$over[] = array(
					'user_id'   => $user_id,
					'week_from' => $week['from'],
					'week_to'   => $week['to'],
					'available' => $position['available'],
					'committed' => $position['used'],
					'excess'    => round( 0 - $position['remaining'], 2 ),
				);
			}
		}

		return array(
			'over'   => $over,
			'window' => array(
				'from' => $from,
				'to'   => $to,
			),
		);
	}

	/**
	 * No conclusion, which is not the same as a pass — it is a question that
	 * could not be asked, and something else is already refusing the move for
	 * the reason it could not.
	 *
	 * @return array{over: array<int, array<string, mixed>>, window: array{from: string, to: string}}
	 */
	private static function nothing(): array {
		return array(
			'over'   => array(),
			'window' => array(
				'from' => '',
				'to'   => '',
			),
		);
	}
}
