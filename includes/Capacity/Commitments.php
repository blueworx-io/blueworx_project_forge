<?php
/**
 * What is already spoken for, across every client at once.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Capacity;

use Blueworx\Forge\Data\Schema;
use Blueworx\Forge\Google\Load as GoogleLoad;
use Blueworx\Forge\Meetings\Load;
use Blueworx\Forge\Recurring\Load as RecurringLoad;
use Blueworx\Forge\Work\Fields;
use Blueworx\Forge\Work\ListMemo;
use Blueworx\Forge\Work\Stages;

/**
 * The cross-client commitment figure (#138).
 *
 * A person cannot look free on one client while committed on another, which
 * means this is the one read in Forge whose whole purpose is to span tenants.
 * Everywhere else, a read scoped to a client is the safe answer; here it is the
 * wrong one, and a per-client capacity figure would be actively misleading —
 * three clients each shown a person with plenty of room, and the person with
 * none.
 *
 * People are already global records (AUTH-6), so counting once is a matter of
 * summing across clients rather than reconciling three identities. What has to
 * be got right is the boundary: this read is reachable from the studio only,
 * and the route that exposes it says so.
 */
final class Commitments {

	/**
	 * The columns a capacity read fetches (#730): every one but the long text a
	 * brief is written in, which no capacity rule reads. A read for a list can
	 * cover months of every client's work, and the briefs, checklists and links
	 * of all of it would otherwise be held in memory at once. Assignees is the
	 * one text column kept: a chore's hours are its assignees'.
	 */
	private const COLUMNS = 'id, client_site_id, client_id, parent_id, review_of, level, work_type, title, assignees, hours_each,'
		. ' stage, prior_stage, blocked_at, blocked_elapsed, blocked_on_client, terminal_outcome, duplicate_of, archived, review_attempt,'
		. ' primary_user_id, designer_id, reviewer_id, deliverer_id, reviewer_substitute_id, deliverer_substitute_id, cycle,'
		. ' self_reviewed, override_used, override_reason, capacity_override_used, capacity_override_reason, commercial_class,'
		. ' delivered_by_forge, priority, design_target, planned_start, planned_due, review_target, release_target, spread_time, remaining_estimate,'
		. ' hours_primary, hours_designer, hours_review, hours_delivery, release_method, release_destination, recurring_id, github_repo,'
		. ' client_confirmed_at, client_confirmed_by, created_at, updated_at, created_by, record_version';

	/**
	 * Every allocation across every client overlapping a window.
	 *
	 * Deliberately unscoped. The stages and the window do the narrowing, which
	 * keeps the result to live work rather than to the whole history.
	 *
	 * @param string $from YYYY-MM-DD, inclusive.
	 * @param string $to   YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function live( string $from, string $to ): array {
		if ( '' === $from || '' === $to || $to < $from ) {
			return array();
		}

		return array_merge( self::stored( $from, $to ), self::loads( $from, $to ) );
	}

	/**
	 * The stored work's allocations over a window, without the meetings and
	 * schedules {@see self::loads()} adds.
	 *
	 * Apart from {@see self::live()} so a list can keep a card's own work and
	 * work the meetings and schedules out again for each card (#730): they come
	 * from reads the list already shares, so keeping them with every card's work
	 * held the same schedule days once more for each card kept.
	 *
	 * @param string $from YYYY-MM-DD, inclusive.
	 * @param string $to   YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function stored( string $from, string $to ): array {
		if ( '' === $from || '' === $to || $to < $from ) {
			return array();
		}

		// #730. On a list, the cards each sit on days of their own, and a read
		// for every one of them was the list's whole cost. The stored work is
		// read once for the stretch of days they all fall in and kept, for each
		// card, to what that card's own days would have read.
		$reach = ListMemo::reach_of( $from, $to );

		if ( null === $reach ) {
			return self::allocations( self::read( $from, $to ) );
		}

		// What is kept is each item's dates and hours, never the whole stored
		// row: across a stretch of months the descriptions and checklists of
		// every client's work would be held for the rest of the list.
		$kept = ListMemo::remember( "live|{$reach[0]}|{$reach[1]}", static fn(): array => self::digest( self::read( $reach[0], $reach[1] ) ) );

		return self::for_window( $kept, $from, $to );
	}

	/**
	 * Stored rows cut to what a capacity check uses: the dates that decide
	 * whether a row belongs to a window, and the hours it commits.
	 *
	 * @param array<int, array<string, mixed>> $rows Stored rows.
	 * @return array<int, array{dates: array<string, string>, allocations: array<int, array<string, mixed>>}>
	 */
	public static function digest( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			$dates = array();

			foreach ( array( 'stage', 'planned_start', 'planned_due', 'design_target', 'review_target', 'release_target', 'spread_time' ) as $field ) {
				$dates[ $field ] = (string) ( $row[ $field ] ?? '' );
			}

			$out[] = array(
				'dates'       => $dates,
				'allocations' => self::allocations( array( $row ) ),
			);
		}

		return $out;
	}

	/**
	 * What a digested read says for one window inside the days it was made
	 * for: the hours of every row the database would have handed back for
	 * these days alone, by the same test.
	 *
	 * @param array<int, array{dates: array<string, string>, allocations: array<int, array<string, mixed>>}> $kept A digested read.
	 * @param string                                                                                         $from YYYY-MM-DD, inclusive.
	 * @param string                                                                                         $to   YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_window( array $kept, string $from, string $to ): array {
		$today = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$out   = array();

		foreach ( $kept as $entry ) {
			if ( ! self::overlaps( $entry['dates'], $from, $to, $today ) ) {
				continue;
			}

			foreach ( $entry['allocations'] as $allocation ) {
				$out[] = $allocation;
			}
		}

		return $out;
	}

	/**
	 * Everything that could commit somebody's time over a window, as stored.
	 *
	 * @param string $from YYYY-MM-DD, inclusive.
	 * @param string $to   YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	private static function read( string $from, string $to ): array {
		global $wpdb;

		// Finished work too (#384): the time was used, so it stays on its days.
		$table   = Schema::work_items_table();
		$columns = self::COLUMNS;
		$stages  = array_merge( Allocations::COMMITTING, array( Stages::BLOCKED ), Allocations::FINISHED );
		$slots   = implode( ', ', array_fill( 0, count( $stages ), '%s' ) );

		$values = $stages;

		/*
		 * An item overlaps the window when it starts before the window ends and
		 * ends after the window starts — or, since each seat now sits on its
		 * own day (#513), when any of its four dates falls inside it. Review
		 * and release dates run past the due date, so the first test alone
		 * would miss them.
		 */
		$values[] = $to;
		$values[] = $from;

		foreach ( Fields::DATE_ORDER as $field ) {
			$values[] = $from;
			$values[] = $to;
		}

		// #663. A ticked item's time runs along the stretches between its
		// dates, so a window can sit inside one without holding a date.
		$values[] = $to;
		$values[] = $from;

		/*
		 * #487. Work still open but due before the window lands on today, so
		 * a window holding today reads it too. Finished work never moves.
		 */
		$today = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' );
		$late  = '';

		if ( $from <= $today && $today <= $to ) {
			$open   = array_merge( Allocations::COMMITTING, array( Stages::BLOCKED ) );
			$late   = ' OR stage IN (' . implode( ', ', array_fill( 0, count( $open ), '%s' ) ) . ')';
			$values = array_merge( $values, $open );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Table name and stage list are this class's own literals; the placeholders are counted above.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT {$columns} FROM {$table}
				WHERE archived = 0
				AND terminal_outcome = ''
				AND stage IN ({$slots})
				AND planned_start <> ''
				AND planned_due <> ''
				AND (
					( planned_start <= %s AND planned_due >= %s )
					OR design_target BETWEEN %s AND %s
					OR planned_due BETWEEN %s AND %s
					OR review_target BETWEEN %s AND %s
					OR release_target BETWEEN %s AND %s
					OR ( spread_time = 1 AND planned_start <= %s AND GREATEST( planned_due, review_target, release_target ) >= %s ){$late}
				)",
				$values
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * The hours stored rows commit.
	 *
	 * @param array<int, array<string, mixed>> $rows The stored rows read.
	 * @return array<int, array<string, mixed>>
	 */
	private static function allocations( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			// Allocations decides whether a Blocked item counts, from the stage
			// it was blocked out of. The query cannot ask that question, so it
			// fetches Blocked and lets the rule refuse it.
			foreach ( array_merge( Allocations::from_item( $row ), Allocations::finished( $row ) ) as $allocation ) {
				$out[] = $allocation;
			}
		}

		return $out;
	}

	/**
	 * Whether a stored row is one the query in {@see self::read()} would have
	 * handed back for a window: the same test, in the same terms.
	 *
	 * @param array<string, mixed> $row   A stored row, already inside the stages and with both dates.
	 * @param string               $from  YYYY-MM-DD, inclusive.
	 * @param string               $to    YYYY-MM-DD, inclusive.
	 * @param string               $today YYYY-MM-DD.
	 * @return bool
	 */
	public static function overlaps( array $row, string $from, string $to, string $today ): bool {
		if ( (string) $row['planned_start'] <= $to && (string) $row['planned_due'] >= $from ) {
			return true;
		}

		foreach ( array( 'design_target', 'planned_due', 'review_target', 'release_target' ) as $field ) {
			$date = (string) ( $row[ $field ] ?? '' );

			if ( $date >= $from && $date <= $to ) {
				return true;
			}
		}

		// #663. A ticked item's time runs on to its last date.
		if ( ! empty( $row['spread_time'] ) && (string) $row['planned_start'] <= $to && max( (string) $row['planned_due'], (string) ( $row['review_target'] ?? '' ), (string) ( $row['release_target'] ?? '' ) ) >= $from ) {
			return true;
		}

		// #487. Work still open but due before the window lands on today, so a
		// window holding today reads it too.
		return $from <= $today && $today <= $to && in_array( (string) $row['stage'], array_merge( Allocations::COMMITTING, array( Stages::BLOCKED ) ), true );
	}

	/**
	 * The one-day commitments in a window that are not work.
	 *
	 * On a list, a window inside the stretch every card falls in is worked out
	 * from the reads the list shares, and only the latest window is kept (#730),
	 * so cards on the same days share it. Any other window is kept for the
	 * list, as it was before.
	 *
	 * @param string $from YYYY-MM-DD, inclusive.
	 * @param string $to   YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	public static function loads( string $from, string $to ): array {
		if ( null === ListMemo::reach_of( $from, $to ) ) {
			return ListMemo::remember( "loads|{$from}|{$to}", static fn(): array => self::project( $from, $to ) );
		}

		return ListMemo::remember_latest( "loads|{$from}|{$to}", static fn(): array => self::project( $from, $to ) );
	}

	/**
	 * The one-day commitments in a window, read and worked out.
	 *
	 * @param string $from YYYY-MM-DD, inclusive.
	 * @param string $to   YYYY-MM-DD, inclusive.
	 * @return array<int, array<string, mixed>>
	 */
	private static function project( string $from, string $to ): array {
		/*
		 * #155. Standing meetings, in the same shape and the same list.
		 *
		 * A support meeting never appears on a board and nobody moves it
		 * through a workflow, so it is the easiest commitment in the studio to
		 * leave out — and leaving it out is wrong in the one direction that
		 * costs, because it says there is room. Two hours a fortnight is a
		 * working day a quarter.
		 *
		 * Added here rather than by each caller, so the capacity screen, the
		 * gate at Up Next and the answer a client gets about room all count it
		 * without any of them learning what a meeting is.
		 */
		// And the days ahead of every running schedule (2026-09-19), for the
		// same reason: a task made each morning is invisible to next week.
		// And meetings from Google Calendar (#606), in the same shape.
		return array_merge( Load::across( $from, $to ), RecurringLoad::across( $from, $to ), GoogleLoad::across( $from, $to ) );
	}

	/**
	 * The same answer, worked out from allocations already in hand.
	 *
	 * No database in it, so "one person, one total, however many clients" can
	 * be stated in a test rather than inferred from a site.
	 *
	 * @param array<int, array<string, mixed>>                $allocations  Every allocation to consider.
	 * @param array<string, array<int, array<string, mixed>>> $days_by_user Availability::by_day per person.
	 * @param string                                          $today        YYYY-MM-DD; the site's today when empty.
	 * @return array<string, array<string, mixed>>
	 */
	public static function gather( array $allocations, array $days_by_user, string $today = '' ): array {
		$today = '' === $today ? ( new \DateTimeImmutable( 'now', wp_timezone() ) )->format( 'Y-m-d' ) : $today;
		$out   = array();

		foreach ( array_keys( $days_by_user ) as $user_id ) {
			$out[ $user_id ] = array(
				'hours'            => 0.0,
				'by_day'           => array(),
				'completed'        => 0.0,
				'completed_by_day' => array(),
				'allocations'      => array(),
			);
		}

		$reach = array();

		foreach ( $allocations as $allocation ) {
			$user_id = (string) ( $allocation['user_id'] ?? '' );

			if ( ! isset( $out[ $user_id ] ) ) {
				continue;
			}

			/*
			 * #663. The hours are shared out over the whole of the allocation's
			 * own days, then cut down to the days this window shows below. Shared
			 * over the window's days alone, a stretch that runs past it would
			 * show all of its hours on the few days inside — and a day opened
			 * from the grid would not agree with the grid.
			 */
			$spread = Allocations::spread( $allocation, self::days_of( $allocation, $user_id, $days_by_user[ $user_id ], $reach ) );
			$booked = $spread;

			/*
			 * #384. Finished work is counted beside what is still to do rather
			 * than inside it, so "hours" and "by_day" keep meaning what they
			 * always meant. Anything without a status — a meeting, a schedule's
			 * day ahead — is still to do. Work with the client is counted as
			 * finished work is (#497): nobody in the studio is carrying it.
			 */
			$status = (string) ( $allocation['status'] ?? Allocations::TO_DO );
			$done   = in_array( $status, array( Allocations::DONE, Allocations::WITH_CLIENT ), true );
			$series = $done ? 'completed_by_day' : 'by_day';
			$total  = $done ? 'completed' : 'hours';

			/*
			 * Finished work used the days that have been, and today — not the
			 * days it was planned for that have not come yet. A task finished
			 * early leaves those days free, and every reader of this (the
			 * screen, the gate, the standup, reports, the client's answer)
			 * has to see them free, so it is decided here and nowhere else.
			 */
			if ( $done ) {
				$spread = array_filter(
					$spread,
					static fn( $date ): bool => (string) $date <= $today,
					ARRAY_FILTER_USE_KEY
				);
			}

			/*
			 * #487. Work still to do on days that have gone is still to do, so
			 * those hours land on today. Only work carries a status of its own;
			 * a meeting on a past day happened or it did not.
			 */
			if ( Allocations::TO_DO === ( $allocation['status'] ?? '' ) ) {
				$spread = self::onto_today( $spread, $days_by_user[ $user_id ], $today );
			}

			/*
			 * #521. Only the days this window shows. An item is read when any
			 * of its dates falls in the window, and a seat's hours sit on that
			 * seat's own day (#513) — which can be a day outside it. The grid
			 * only ever sums the days it draws, so the panel behind a day has
			 * to count the same days, or the two disagree.
			 */
			$shown = self::within( $spread, $days_by_user[ $user_id ] );

			// Every day of it is outside this window, or was given back by an
			// early finish (#650): it is not listed here at all. Work with the
			// client stays listed, with no hours, while it waits (#497).
			if ( array() === $shown && array() !== ( Allocations::WITH_CLIENT === $status ? $spread : $booked ) ) {
				continue;
			}

			$spread = $shown;

			foreach ( $spread as $date => $hours ) {
				$out[ $user_id ][ $series ][ $date ] = round( ( $out[ $user_id ][ $series ][ $date ] ?? 0.0 ) + $hours, 2 );
			}

			$out[ $user_id ]['allocations'][] = array_merge(
				$allocation,
				array(
					'status' => $status,
					'by_day' => $spread,
				)
			);
			$out[ $user_id ][ $total ]        = round( $out[ $user_id ][ $total ] + array_sum( $spread ), 2 );
		}

		foreach ( array_keys( $out ) as $user_id ) {
			ksort( $out[ $user_id ]['by_day'] );
			ksort( $out[ $user_id ]['completed_by_day'] );
		}

		return $out;
	}

	/**
	 * The days an allocation's hours are shared over: the window's own days,
	 * unless the allocation runs outside them, when it is the person's days
	 * across the whole of it (#663).
	 *
	 * @param array<string, mixed>                            $allocation One allocation.
	 * @param string                                          $user_id    The person.
	 * @param array<int, array<string, mixed>>                $days       Availability::by_day for the window.
	 * @param array<string, array<int, array<string, mixed>>> $reach      Days already read, by person and stretch; by reference.
	 * @return array<int, array<string, mixed>>
	 */
	private static function days_of( array $allocation, string $user_id, array $days, array &$reach ): array {
		$from = (string) ( $allocation['from'] ?? '' );
		$to   = (string) ( $allocation['to'] ?? '' );

		// A single day needs nothing but itself, wherever it falls.
		if ( '' === $from || $from >= $to || array() === $days ) {
			return $days;
		}

		$dates = array_map( static fn( array $day ): string => (string) ( $day['date'] ?? '' ), $days );

		if ( $from >= min( $dates ) && $to <= max( $dates ) ) {
			return $days;
		}

		// Wholly after the window: none of it is shown, so what it would be
		// shared over does not change what is. Not read, which keeps a list
		// with many future stretches from reading availability for each.
		if ( $from > max( $dates ) ) {
			return $days;
		}

		$key = "{$user_id}|{$from}|{$to}";

		if ( ! isset( $reach[ $key ] ) ) {
			$reach[ $key ] = Availability::by_day( $user_id, $from, $to );
		}

		return $reach[ $key ];
	}

	/**
	 * The hours on the days a window shows, and no others (#521).
	 *
	 * @param array<string, float>             $spread Date to hours.
	 * @param array<int, array<string, mixed>> $days   Availability::by_day for the person.
	 * @return array<string, float>
	 */
	private static function within( array $spread, array $days ): array {
		$dates = array_map( static fn( array $day ): string => (string) ( $day['date'] ?? '' ), $days );

		if ( array() === $dates ) {
			return $spread;
		}

		$first = min( $dates );
		$last  = max( $dates );

		return array_filter(
			$spread,
			static fn( $date ): bool => (string) $date >= $first && (string) $date <= $last,
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Unfinished hours on past days, moved onto today (#487).
	 *
	 * Forge cannot tell how much of a task is done, so all of it counts as
	 * still to do until it is finished. When today is outside the window
	 * being read, the hours are on a day this window does not show.
	 *
	 * @param array<string, float>             $spread Date to hours.
	 * @param array<int, array<string, mixed>> $days   Availability::by_day for the person.
	 * @param string                           $today  YYYY-MM-DD.
	 * @return array<string, float>
	 */
	private static function onto_today( array $spread, array $days, string $today ): array {
		$late = 0.0;

		foreach ( $spread as $date => $hours ) {
			if ( (string) $date < $today ) {
				$late += $hours;
				unset( $spread[ $date ] );
			}
		}

		$dates = array_map( static fn( array $day ): string => (string) ( $day['date'] ?? '' ), $days );

		if ( $late > 0 && in_array( $today, $dates, true ) ) {
			$spread[ $today ] = round( ( $spread[ $today ] ?? 0.0 ) + $late, 2 );
			ksort( $spread );
		}

		return $spread;
	}

	/**
	 * What a set of people are committed to over a window.
	 *
	 * @param array<int, string> $user_ids The people.
	 * @param string             $from     YYYY-MM-DD, inclusive.
	 * @param string             $to       YYYY-MM-DD, inclusive.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_people( array $user_ids, string $from, string $to ): array {
		$days = array();

		foreach ( $user_ids as $user_id ) {
			$days[ $user_id ] = Availability::by_day( $user_id, $from, $to );
		}

		// One query for everybody, not one per person: the capacity view asks
		// this for the whole studio at once, and a query per person over eight
		// weeks was the difference between a page and a wait.
		return self::gather( self::live( $from, $to ), $days );
	}

	/**
	 * One person's committed hours over a window.
	 *
	 * @param string $user_id The person.
	 * @param string $from    YYYY-MM-DD, inclusive.
	 * @param string $to      YYYY-MM-DD, inclusive.
	 * @return float
	 */
	public static function hours( string $user_id, string $from, string $to ): float {
		$gathered = self::for_people( array( $user_id ), $from, $to );

		return (float) ( $gathered[ $user_id ]['hours'] ?? 0.0 );
	}
}
