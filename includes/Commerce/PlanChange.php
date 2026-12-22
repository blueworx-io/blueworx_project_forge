<?php
/**
 * What a client's year of hours becomes when they move to another package.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Commerce;

/**
 * The sum is the one on the card: months already on the old plan keep the old
 * plan's hours, and the months left earn the new plan's. Only the months left
 * change, so the adjustment is those months times the difference between the
 * two plans' monthly hours — and the year it lands on is the hours the term
 * had been given, plus that.
 *
 * Pure, and kept apart from anything that reads or writes, so the Hiraste
 * example (140 hours becoming 71) is a test that needs no site.
 */
final class PlanChange {

	/**
	 * The hours a package gives each month: its whole term's hours over the
	 * term's months.
	 *
	 * @param array<string, mixed> $version A package version.
	 * @return float
	 */
	public static function monthly_hours( array $version ): float {
		$months = max( 1, (int) ( $version['validity_months'] ?? Terms::DEFAULT_VALIDITY_MONTHS ) );

		return Terms::total_hours( $version ) / $months;
	}

	/**
	 * Whole months from one date to another, never negative.
	 *
	 * @param string $from YYYY-MM-DD.
	 * @param string $to   YYYY-MM-DD.
	 * @return int
	 */
	public static function months_between( string $from, string $to ): int {
		if ( ! self::is_date( $from ) || ! self::is_date( $to ) || $to <= $from ) {
			return 0;
		}

		$months = 0;

		while ( self::add_months( $from, $months + 1 ) <= $to ) {
			++$months;
		}

		return $months;
	}

	/**
	 * How many months of the term are left from a date, counting a part month
	 * as a month: somebody who moves mid-month is on the new plan for the rest
	 * of it.
	 *
	 * @param string $effective   YYYY-MM-DD the change applies.
	 * @param string $term_ends_on YYYY-MM-DD, the last day of the term.
	 * @return int
	 */
	public static function months_left( string $effective, string $term_ends_on ): int {
		if ( ! self::is_date( $effective ) || ! self::is_date( $term_ends_on ) ) {
			return 0;
		}

		// The term's end is a covered day, so the term runs up to the day after.
		$until = gmdate( 'Y-m-d', (int) strtotime( $term_ends_on . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );

		if ( $until <= $effective ) {
			return 0;
		}

		$whole = self::months_between( $effective, $until );

		return self::add_months( $effective, $whole ) < $until ? $whole + 1 : $whole;
	}

	/**
	 * The months left, to a fraction, for a period sold pro-rata: its hours were
	 * worked out by the day, so what is left is too — a single day left is a
	 * thirtieth of a month, not a month.
	 *
	 * @param string $effective YYYY-MM-DD the change applies.
	 * @param string $ends_on   YYYY-MM-DD, the last day of the cover.
	 * @return float
	 */
	public static function months_left_by_days( string $effective, string $ends_on ): float {
		return round( ProRata::days( $effective, $ends_on ) / 30.4375, 4 );
	}

	/**
	 * The year after a change of package.
	 *
	 * @param float                $granted      Hours the term has been given so far, adjustments included.
	 * @param array<string, mixed> $from         The package version being left.
	 * @param array<string, mixed> $to           The package version being moved to.
	 * @param string               $effective    YYYY-MM-DD the change applies.
	 * @param string               $term_ends_on YYYY-MM-DD, the last day of the cover.
	 * @param bool                 $prorated     Whether the hours were sold pro-rata, so the months left are counted by the day.
	 * @return array{months_left: int|float, adjustment: float, year_before: float, year_after: float}
	 */
	public static function recalculate( float $granted, array $from, array $to, string $effective, string $term_ends_on, bool $prorated = false ): array {
		$left       = $prorated ? self::months_left_by_days( $effective, $term_ends_on ) : self::months_left( $effective, $term_ends_on );
		$adjustment = round( $left * ( self::monthly_hours( $to ) - self::monthly_hours( $from ) ), 2 );

		return array(
			'months_left' => $left,
			'adjustment'  => $adjustment,
			'year_before' => round( $granted, 2 ),
			'year_after'  => round( $granted + $adjustment, 2 ),
		);
	}

	/**
	 * What to post to the ledger, given what the balance is.
	 *
	 * A balance that would go below zero is held at zero and the rest is
	 * settled: it never carries into the new plan.
	 *
	 * @param float $adjustment The change to the year's hours.
	 * @param float $balance    The hours left now.
	 * @return array{post: float, settle_hours: float}
	 */
	public static function land( float $adjustment, float $balance ): array {
		$after = round( $balance + $adjustment, 2 );

		if ( $adjustment >= 0 || $after >= 0 ) {
			return array(
				'post'         => round( $adjustment, 2 ),
				'settle_hours' => 0.0,
			);
		}

		// Held at zero: a balance already below it is brought up to it, so what
		// the client settles is not also left owing in the new plan.
		return array(
			'post'         => round( -$balance, 2 ),
			'settle_hours' => round( -$after, 2 ),
		);
	}

	/**
	 * What the client settles for hours used beyond what they now have: the
	 * extra hours at the package's hourly rate, in whole currency units.
	 *
	 * @param float                $hours   The extra hours.
	 * @param array<string, mixed> $version The package version their hours are priced on.
	 * @return int
	 */
	public static function settle_amount( float $hours, array $version ): int {
		return $hours > 0 ? (int) round( $hours * Terms::price_per_hour( $version ) ) : 0;
	}

	/**
	 * The change in plain English, for the ledger line and the client's history.
	 *
	 * @param string               $from   Name of the package being left.
	 * @param string               $to     Name of the package being moved to.
	 * @param string               $on     YYYY-MM-DD the change applies.
	 * @param array<string, mixed> $change From {@see self::recalculate()}.
	 * @return string
	 */
	public static function reason( string $from, string $to, string $on, array $change ): string {
		return sprintf(
			/* translators: 1: old package, 2: new package, 3: date such as 4 Dec, 4: hours before, 5: hours after */
			__( 'Moved from %1$s to %2$s on %3$s. Hours adjusted from %4$s to %5$s for this year.', 'blueworx-forge' ),
			$from,
			$to,
			self::day( $on ),
			self::figure( (float) $change['year_before'] ),
			self::figure( (float) $change['year_after'] )
		);
	}

	/**
	 * A date as "4 Dec".
	 *
	 * @param string $date YYYY-MM-DD.
	 * @return string
	 */
	public static function day( string $date ): string {
		return self::is_date( $date ) ? gmdate( 'j M', (int) strtotime( $date . ' 00:00:00 UTC' ) ) : $date;
	}

	/**
	 * A date as "4 Dec 2026".
	 *
	 * @param string $date YYYY-MM-DD.
	 * @return string
	 */
	public static function long_day( string $date ): string {
		return self::is_date( $date ) ? gmdate( 'j M Y', (int) strtotime( $date . ' 00:00:00 UTC' ) ) : $date;
	}

	/**
	 * Hours as a plain figure: 71, or 7.67.
	 *
	 * @param float $hours Hours.
	 * @return string
	 */
	public static function figure( float $hours ): string {
		return rtrim( rtrim( number_format( $hours, 2, '.', '' ), '0' ), '.' );
	}

	/**
	 * A date some months on, the day clamped to the month's real length.
	 *
	 * @param string $date   YYYY-MM-DD.
	 * @param int    $months How many months on.
	 * @return string YYYY-MM-DD.
	 */
	public static function add_months( string $date, int $months ): string {
		[ $year, $month, $day ] = array_map( 'intval', explode( '-', $date ) );

		$total = ( $month - 1 ) + $months;
		$year += intdiv( $total, 12 );
		$month = ( $total % 12 ) + 1;
		$day   = min( $day, (int) gmdate( 't', (int) gmmktime( 0, 0, 0, $month, 1, $year ) ) );

		return gmdate( 'Y-m-d', (int) gmmktime( 0, 0, 0, $month, $day, $year ) );
	}

	/**
	 * Whether a string is a real YYYY-MM-DD date.
	 *
	 * @param string $date The string.
	 * @return bool
	 */
	private static function is_date( string $date ): bool {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m ) ) {
			return false;
		}

		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}
}
