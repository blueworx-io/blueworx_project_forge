<?php
/**
 * What somebody's time actually is, before anything is committed against it.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Capacity;

use Blueworx\Forge\Work\ListMemo;

/**
 * The one place a person's available hours for a period are read from (#136).
 *
 * Everything downstream in M7 — the cross-client figure, the capacity view, the
 * gate at Up Next — asks this and nothing else. That is deliberate: the moment
 * two places work out available hours, they disagree, and the one somebody is
 * looking at is not the one the gate used.
 *
 * Availability here is base hours minus time off, and nothing else. What has
 * been committed against it is a separate question with a separate answer, so
 * that "they had no time" and "their time was already spoken for" never arrive
 * as the same number.
 */
final class Availability {

	/**
	 * The most days one call will expand.
	 *
	 * A guard against a typo, not a policy — an end date typed as 2206 instead
	 * of 2026 would otherwise walk day by day through two centuries. Roughly
	 * three years, which is longer than any period anybody plans against.
	 */
	public const MAX_DAYS = 1100;

	/**
	 * A person's available hours across a period.
	 *
	 * @param string $user_id The person.
	 * @param string $from    YYYY-MM-DD, inclusive.
	 * @param string $to      YYYY-MM-DD, inclusive.
	 * @return float
	 */
	public static function hours( string $user_id, string $from, string $to ): float {
		$breakdown = self::by_day( $user_id, $from, $to );

		return round( array_sum( array_column( $breakdown, 'hours' ) ), 2 );
	}

	/**
	 * The same answer, day by day, with the reason for every zero.
	 *
	 * Drill-down needs this and so does trust: a total that cannot be taken
	 * apart is a number people work around rather than with. #139 renders it;
	 * the gates quote it when they refuse something.
	 *
	 * @param string $user_id The person.
	 * @param string $from    YYYY-MM-DD, inclusive.
	 * @param string $to      YYYY-MM-DD, inclusive.
	 * @return array<int, array{date: string, hours: float, base_hours: float, reason: string}>
	 */
	public static function by_day( string $user_id, string $from, string $to ): array {
		if ( '' === $user_id ) {
			return array();
		}

		// Both read once for the whole period rather than once per day. A
		// fortnight was otherwise fourteen pairs of queries returning the same
		// rows, and the capacity view asks this for every person at once.
		return self::calculate(
			Patterns::history( $user_id ),
			Unavailability::overlapping( $user_id, $from, $to ),
			$from,
			$to
		);
	}

	/**
	 * A person's available hours across a period longer than one call reads
	 * (#663): the period is read in turns of {@see self::MAX_DAYS}, so a task
	 * that runs for years has every one of its days.
	 *
	 * @param string $user_id The person.
	 * @param string $from    YYYY-MM-DD, inclusive.
	 * @param string $to      YYYY-MM-DD, inclusive.
	 * @return array<int, array{date: string, hours: float, base_hours: float, reason: string}>
	 */
	public static function across( string $user_id, string $from, string $to ): array {
		if ( '' === $user_id || '' === $from || '' === $to ) {
			return array();
		}

		if ( ! ListMemo::is_on() ) {
			return self::in_turns( Patterns::history( $user_id ), Unavailability::overlapping( $user_id, $from, $to ), $from, $to );
		}

		// On a list, a card's long tasks overlap, and many stretches cover the
		// same days. The person's patterns and days away are read once, and
		// each day is worked out once and shared by every stretch that holds
		// it: a copy per stretch held about 90 MB for 100 four-year tasks.
		$patterns = ListMemo::remember( "patterns-of|{$user_id}", static fn(): array => Patterns::history( $user_id ) );
		$away     = ListMemo::remember( "away-of|{$user_id}", static fn(): array => Unavailability::overlapping( $user_id, '0001-01-01', '9999-12-31' ) );
		$known    = ListMemo::remember( "days-of|{$user_id}", static fn(): \ArrayObject => new \ArrayObject() );

		$last = (int) strtotime( $to . ' 00:00:00 UTC' );
		$day  = (int) strtotime( $from . ' 00:00:00 UTC' );
		$run  = null;
		$out  = array();

		// Work out the days not yet known, a run at a time.
		while ( $day <= $last ) {
			$date = gmdate( 'Y-m-d', $day );

			if ( ! isset( $known[ $date ] ) ) {
				$run ??= $day;
			} elseif ( null !== $run ) {
				self::learn( $known, $patterns, $away, $run, $day - DAY_IN_SECONDS );
				$run = null;
			}

			$day += DAY_IN_SECONDS;
		}

		if ( null !== $run ) {
			self::learn( $known, $patterns, $away, $run, $last );
		}

		for ( $day = (int) strtotime( $from . ' 00:00:00 UTC' ); $day <= $last; $day += DAY_IN_SECONDS ) {
			$out[] = $known[ gmdate( 'Y-m-d', $day ) ];
		}

		return $out;
	}

	/**
	 * Works out a run of days and keeps each one by its date.
	 *
	 * @param \ArrayObject<string, array<string, mixed>> $known    Days already worked out, by date.
	 * @param array<int, array<string, mixed>>           $patterns Every pattern for the person.
	 * @param array<int, array<string, mixed>>           $away     Unavailability records for the person.
	 * @param int                                        $first    The run's first day, as a moment.
	 * @param int                                        $last     The run's last day, as a moment.
	 */
	private static function learn( \ArrayObject $known, array $patterns, array $away, int $first, int $last ): void {
		foreach ( self::in_turns( $patterns, $away, gmdate( 'Y-m-d', $first ), gmdate( 'Y-m-d', $last ) ) as $row ) {
			$known[ $row['date'] ] = $row;
		}
	}

	/**
	 * A period longer than one call of {@see self::calculate()} reads, in turns.
	 *
	 * @param array<int, array<string, mixed>> $patterns Every pattern for the person.
	 * @param array<int, array<string, mixed>> $away     Unavailability records touching the period.
	 * @param string                           $from     YYYY-MM-DD, inclusive.
	 * @param string                           $to       YYYY-MM-DD, inclusive.
	 * @return array<int, array{date: string, hours: float, base_hours: float, reason: string}>
	 */
	private static function in_turns( array $patterns, array $away, string $from, string $to ): array {
		// Compared as moments, not as text: a date past the year 9999 does
		// not sort as one, and the turns would never end.
		$last = (int) strtotime( $to . ' 00:00:00 UTC' );
		$turn = (int) strtotime( $from . ' 00:00:00 UTC' );
		$out  = array();

		while ( $turn <= $last ) {
			$end  = min( $turn + ( self::MAX_DAYS - 1 ) * DAY_IN_SECONDS, $last );
			$part = self::calculate( $patterns, $away, gmdate( 'Y-m-d', $turn ), gmdate( 'Y-m-d', $end ) );
			$out  = array_merge( $out, $part );
			$turn = $end + DAY_IN_SECONDS;
		}

		return $out;
	}

	/**
	 * The same answer, for several people at once.
	 *
	 * Two queries for the whole studio rather than two per person. The rule
	 * itself is unchanged — every person still goes through {@see self::calculate()}
	 * — but the capacity view asks this for everybody over a quarter, and a pair
	 * of reads each was the difference between a screen and a wait (#139).
	 *
	 * @param array<int, string> $user_ids The people.
	 * @param string             $from     YYYY-MM-DD, inclusive.
	 * @param string             $to       YYYY-MM-DD, inclusive.
	 * @return array<string, array<int, array{date: string, hours: float, base_hours: float, reason: string}>>
	 */
	public static function for_people( array $user_ids, string $from, string $to ): array {
		$reach = ListMemo::reach_of( $from, $to );

		if ( null !== $reach && ListMemo::knows_people( $user_ids ) ) {
			// #730. A list weighs many cards over days of their own: everybody's
			// patterns, and the days anybody is away across the whole stretch, are
			// read once, and each card's days are worked out from them. The days
			// a person is away outside a card's own days change nothing, since
			// they are cut to the days asked for.
			$patterns = ListMemo::remember( 'patterns', static fn(): array => Patterns::for_people( ListMemo::people() ) );
			$away     = ListMemo::remember( "away|{$reach[0]}|{$reach[1]}", static fn(): array => Unavailability::for_people( ListMemo::people(), $reach[0], $reach[1] ) );
		} else {
			$patterns = Patterns::for_people( $user_ids );
			$away     = Unavailability::for_people( $user_ids, $from, $to );
		}

		$out = array();

		foreach ( $user_ids as $user_id ) {
			$out[ $user_id ] = self::calculate(
				$patterns[ $user_id ] ?? array(),
				$away[ $user_id ] ?? array(),
				$from,
				$to
			);
		}

		return $out;
	}

	/**
	 * The same answer, worked out from records already in hand.
	 *
	 * The whole rule lives here and nowhere else, with no database in it, so
	 * what it does can be stated in tests rather than inferred from a site.
	 *
	 * @param array<int, array<string, mixed>> $patterns Every pattern for the person.
	 * @param array<int, array<string, mixed>> $away     Unavailability records touching the period.
	 * @param string                           $from     YYYY-MM-DD, inclusive.
	 * @param string                           $to       YYYY-MM-DD, inclusive.
	 * @return array<int, array{date: string, hours: float, base_hours: float, reason: string}>
	 */
	public static function calculate( array $patterns, array $away, string $from, string $to ): array {
		if ( '' === $from || '' === $to || $to < $from ) {
			return array();
		}

		$off  = Unavailability::expand( $away, $from, $to );
		$days = array();
		$day  = $from;
		$seen = 0;

		while ( $day <= $to && $seen < self::MAX_DAYS ) {
			$days[] = self::one_day( $patterns, $day, $off );

			// The last day asked for is the last day read: the day after the
			// year 9999 is written with five digits, which sorts before it.
			if ( $day === $to ) {
				break;
			}

			$day = gmdate( 'Y-m-d', (int) strtotime( $day . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );
			++$seen;
		}

		return $days;
	}

	/**
	 * Whether anybody has said what this person's hours are.
	 *
	 * Asked separately because zero hours and nothing recorded are different
	 * facts that look identical in a total. A capacity view that shows somebody
	 * at zero is saying they have no room; one that shows them as unrecorded is
	 * saying to go and set them up.
	 *
	 * @param string $user_id The person.
	 * @param string $date    YYYY-MM-DD.
	 * @return bool
	 */
	public static function is_recorded( string $user_id, string $date ): bool {
		return null !== Patterns::in_force( $user_id, $date );
	}

	/**
	 * One day's availability, and why.
	 *
	 * @param array<int, array<string, mixed>> $patterns Every pattern for the person.
	 * @param string                           $date     YYYY-MM-DD.
	 * @param array<string, string>            $away     Dates the person is unavailable, to the kind.
	 * @return array{date: string, hours: float, base_hours: float, reason: string}
	 */
	private static function one_day( array $patterns, string $date, array $away ): array {
		$pattern = Patterns::pick( $patterns, $date );

		if ( null === $pattern ) {
			return array(
				'date'       => $date,
				'hours'      => 0.0,
				'base_hours' => 0.0,
				'reason'     => 'no-pattern',
			);
		}

		$base = Patterns::hours_for_weekday( $pattern, $date );

		if ( isset( $away[ $date ] ) ) {
			return array(
				'date'       => $date,
				'hours'      => 0.0,
				'base_hours' => $base,
				'reason'     => $away[ $date ],
			);
		}

		return array(
			'date'       => $date,
			'hours'      => $base,
			'base_hours' => $base,
			// A day off in somebody's normal week is not the same as leave, and
			// a view that showed both as blank would have people asking why
			// somebody is on leave every Friday.
			'reason'     => $base > 0 ? '' : 'non-working-day',
		);
	}
}
