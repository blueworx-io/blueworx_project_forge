<?php
/**
 * Time against commitment, in one place.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Capacity;

/**
 * Where somebody stands (#139).
 *
 * The one place available hours and committed hours meet. Everything that has
 * an opinion about whether there is room — the capacity view, the gates in #141
 * and #142, the answer a client gets in #140 — asks this, so that a figure
 * somebody is looking at is the same figure a gate refused on.
 *
 * The band matters as much as the numbers. A cell showing 39 of 40 hours is
 * technically fine and practically full, and a person nobody has set up is not
 * a person with no room — they are a person to go and set up, which is a
 * different thing to do about it.
 */
final class Position {

	/**
	 * Room to take something on.
	 */
	public const CLEAR = 'clear';

	/**
	 * Nearly full. Not a refusal, a warning.
	 */
	public const TIGHT = 'tight';

	/**
	 * More committed than there is time for.
	 */
	public const OVER = 'over';

	/**
	 * Nobody has said what this person's hours are. Not a capacity state.
	 */
	public const UNRECORDED = 'unrecorded';

	/**
	 * The share of somebody's time at which "fine" becomes "careful".
	 */
	public const TIGHT_AT = 0.8;

	/**
	 * Available against committed, and what to call it.
	 *
	 * No database in it, so the thresholds can be stated in a test.
	 *
	 * Finished work (#384) is reported beside what is still to do, and both
	 * count against the time: the finished hours were used.
	 *
	 * @param float $available Hours the person has.
	 * @param float $committed Hours still to do.
	 * @param bool  $recorded  Whether anybody has set their hours up at all.
	 * @param float $completed Hours of finished work on the same days.
	 * @return array{available: float, committed: float, completed: float, used: float, open: bool, remaining: float, band: string}
	 */
	public static function calculate( float $available, float $committed, bool $recorded, float $completed = 0.0 ): array {
		/*
		 * The two figures are added before they are rounded to be shown: 20.004
		 * hours still to do and 20.004 finished are 40.008 against forty, over,
		 * though each shows as twenty (#663). The comparison is cleaned only of
		 * dust, to the hundredth that is shown, so what is over is what the
		 * screen says is over and a week that fits is never tipped by the rounding
		 * of many small shares.
		 */
		$available = round( $available, 2 );
		$used      = round( $committed + $completed, 2 );

		return array(
			'available' => $available,
			'committed' => round( $committed, 2 ),
			'completed' => round( $completed, 2 ),
			'used'      => round( $used, 2 ),
			// Whether any work is left, however little: a few seconds still to
			// do shows as nothing, but the day is not all done (#663).
			'open'      => round( $committed, 8 ) > 0,
			'remaining' => round( $available - $used, 2 ),
			'band'      => self::band( $available, $used, $recorded ),
		);
	}

	/**
	 * A position worked out from days already in hand.
	 *
	 * The efficient shape, and the reason it exists: a capacity view asks for
	 * eight weeks at once, and reading a person's availability once per week
	 * turns one screen into hundreds of queries. Both series here cover the
	 * whole range, and any window inside it is a sum rather than another read.
	 *
	 * @param array<int, array<string, mixed>> $days      Availability::by_day for the person.
	 * @param array<string, float>             $committed Hours still to do, by date.
	 * @param string                           $from      YYYY-MM-DD, inclusive.
	 * @param string                           $to        YYYY-MM-DD, inclusive.
	 * @param array<string, float>             $completed Hours of finished work, by date (#384).
	 * @return array{available: float, committed: float, completed: float, used: float, open: bool, remaining: float, band: string}
	 */
	public static function over( array $days, array $committed, string $from, string $to, array $completed = array() ): array {
		$available = 0.0;
		$recorded  = false;

		foreach ( $days as $day ) {
			$date = (string) ( $day['date'] ?? '' );

			if ( $date < $from || $date > $to ) {
				continue;
			}

			$available += (float) ( $day['hours'] ?? 0 );

			/*
			 * A day whose reason is "no pattern" is a day nobody has spoken
			 * about. One day in the window that is not that means somebody's
			 * hours are recorded — which is what separates "no room" from "not
			 * set up", without a second query to ask.
			 */
			if ( 'no-pattern' !== (string) ( $day['reason'] ?? '' ) ) {
				$recorded = true;
			}
		}

		return self::calculate( $available, self::sum( $committed, $from, $to ), $recorded, self::sum( $completed, $from, $to ) );
	}

	/**
	 * Hours by date, summed over a window.
	 *
	 * @param array<string, float> $by_day Hours by date.
	 * @param string               $from   YYYY-MM-DD, inclusive.
	 * @param string               $to     YYYY-MM-DD, inclusive.
	 * @return float
	 */
	private static function sum( array $by_day, string $from, string $to ): float {
		$sum = 0.0;

		foreach ( $by_day as $date => $hours ) {
			if ( (string) $date < $from || (string) $date > $to ) {
				continue;
			}

			$sum += (float) $hours;
		}

		return $sum;
	}

	/**
	 * A whole studio's position over a window, person by person.
	 *
	 * @param array<int, string> $user_ids The people.
	 * @param string             $from     YYYY-MM-DD, inclusive.
	 * @param string             $to       YYYY-MM-DD, inclusive.
	 * @return array<string, array<string, mixed>>
	 */
	public static function for_people( array $user_ids, string $from, string $to ): array {
		$read = self::read( $user_ids, $from, $to );
		$out  = array();

		foreach ( $user_ids as $user_id ) {
			$out[ $user_id ] = self::over(
				$read['days'][ $user_id ] ?? array(),
				$read['committed'][ $user_id ]['by_day'] ?? array(),
				$from,
				$to,
				$read['committed'][ $user_id ]['completed_by_day'] ?? array()
			);
		}

		return $out;
	}

	/**
	 * Each person's days that are over, with the tasks that fill them (#508).
	 *
	 * Read over $from to $to, the same window the capacity grid reads by
	 * default, so a task's hours spread across the same days and a day here
	 * reads exactly as its cell there. Only days up to $until are checked.
	 *
	 * @param array<int, string> $user_ids The people.
	 * @param string             $from     YYYY-MM-DD, inclusive.
	 * @param string             $to       YYYY-MM-DD, inclusive: the window read.
	 * @param string             $until    YYYY-MM-DD, inclusive: the last day checked.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function over_days( array $user_ids, string $from, string $to, string $until ): array {
		$read = self::read( $user_ids, $from, $to );
		$out  = array();

		foreach ( $user_ids as $user_id ) {
			$out[ $user_id ] = self::days_over(
				$read['days'][ $user_id ] ?? array(),
				$read['committed'][ $user_id ] ?? array(),
				$from,
				$until
			);
		}

		return $out;
	}

	/**
	 * One person's days that are over, from what is already in hand.
	 *
	 * Any day used past its hours by the hundredth that is shown is over —
	 * work landing on a day off included. Each names its tasks, the biggest share first.
	 *
	 * @param array<int, array<string, mixed>> $days     Availability::by_day for the person.
	 * @param array<string, mixed>             $gathered The person's Commitments::gather() answer.
	 * @param string                           $from     YYYY-MM-DD, inclusive.
	 * @param string                           $until    YYYY-MM-DD, inclusive.
	 * @return array<int, array{date: string, used: float, available: float, tasks: array<int, array{item_id: string, title: string, hours: float}>}>
	 */
	public static function days_over( array $days, array $gathered, string $from, string $until ): array {
		$over = array();

		foreach ( $days as $day ) {
			$date = (string) ( $day['date'] ?? '' );

			if ( $date < $from || $date > $until ) {
				continue;
			}

			$position = self::over( array( $day ), $gathered['by_day'] ?? array(), $date, $date, $gathered['completed_by_day'] ?? array() );

			if ( self::OVER !== $position['band'] ) {
				continue;
			}

			$tasks = array();

			foreach ( $gathered['allocations'] ?? array() as $allocation ) {
				$hours = round( (float) ( $allocation['by_day'][ $date ] ?? 0 ), 8 );

				if ( $hours > 0 ) {
					$tasks[] = array(
						'item_id' => (string) ( $allocation['item_id'] ?? '' ),
						'title'   => (string) ( $allocation['title'] ?? '' ),
						'hours'   => $hours,
					);
				}
			}

			usort( $tasks, static fn( array $a, array $b ): int => $b['hours'] <=> $a['hours'] );

			$over[] = array(
				'date'      => $date,
				'used'      => $position['used'],
				'available' => $position['available'],
				'tasks'     => $tasks,
			);
		}

		return $over;
	}

	/**
	 * The whole grid: a position per person per column, and one for the range.
	 *
	 * One place rather than a loop in the controller, because the loop is where
	 * the cost is. Everything is read once for the whole range and every cell
	 * is a sum over what is already in memory.
	 *
	 * @param array<int, string>                          $user_ids The people.
	 * @param array<int, array{from: string, to: string}> $periods  The columns: days or weeks.
	 * @param string                                      $from     YYYY-MM-DD, inclusive.
	 * @param string                                      $to       YYYY-MM-DD, inclusive.
	 * @return array<string, array{periods: array<int, array<string, mixed>>, total: array<string, mixed>}>
	 */
	public static function grid( array $user_ids, array $periods, string $from, string $to ): array {
		$read = self::read( $user_ids, $from, $to );
		$out  = array();

		foreach ( $user_ids as $user_id ) {
			$days      = $read['days'][ $user_id ] ?? array();
			$committed = $read['committed'][ $user_id ]['by_day'] ?? array();
			$completed = $read['committed'][ $user_id ]['completed_by_day'] ?? array();
			$cells     = array();

			foreach ( $periods as $period ) {
				$cells[] = array_merge(
					array(
						'from' => $period['from'],
						'to'   => $period['to'],
					),
					self::over( $days, $committed, $period['from'], $period['to'], $completed )
				);
			}

			$out[ $user_id ] = array(
				'periods' => $cells,
				'total'   => self::over( $days, $committed, $from, $to, $completed ),
			);
		}

		return $out;
	}

	/**
	 * Both series, for everybody, read once.
	 *
	 * @param array<int, string> $user_ids The people.
	 * @param string             $from     YYYY-MM-DD, inclusive.
	 * @param string             $to       YYYY-MM-DD, inclusive.
	 * @return array{days: array<string, array<int, array<string, mixed>>>, committed: array<string, array<string, mixed>>}
	 */
	private static function read( array $user_ids, string $from, string $to ): array {
		$days = Availability::for_people( $user_ids, $from, $to );

		return array(
			'days'      => $days,
			'committed' => Commitments::gather( Commitments::live( $from, $to ), $days ),
		);
	}

	/**
	 * What to call a position.
	 *
	 * @param float $available Hours the person has.
	 * @param float $committed Hours used or spoken for: still to do and finished.
	 * @param bool  $recorded  Whether their hours are set up.
	 * @return string
	 */
	private static function band( float $available, float $committed, bool $recorded ): string {
		if ( ! $recorded ) {
			return self::UNRECORDED;
		}

		if ( $committed > $available ) {
			return self::OVER;
		}

		if ( $available <= 0 ) {
			// No time and nothing on it: a week of leave, which is a plan
			// rather than a problem.
			return self::CLEAR;
		}

		return $committed / $available >= self::TIGHT_AT ? self::TIGHT : self::CLEAR;
	}
}
