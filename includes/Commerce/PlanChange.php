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
	 * The year after a change of package.
	 *
	 * Whole months for a full-term period. For one sold pro-rata the hours were
	 * worked out by the day and rounded to the half hour, so the change is too:
	 * what is still to come is the share of the term left, at the new plan's
	 * hours instead of the old, and the whole is rounded to the half hour the
	 * same way — so a client who has used nothing is never left owing, whatever
	 * the rounding of their grant was.
	 *
	 * @param float                $granted      Hours the term has been given so far, adjustments included.
	 * @param array<string, mixed> $from         The package version being left.
	 * @param array<string, mixed> $to           The package version being moved to.
	 * @param string               $effective    YYYY-MM-DD the change applies.
	 * @param string               $term_ends_on YYYY-MM-DD, the last day of the cover.
	 * @param int                  $term_days    For a pro-rata period, the days in a full term measured the way its grant was; 0 otherwise.
	 * @return array{months_left: int|float, adjustment: float, year_before: float, year_after: float}
	 */
	public static function recalculate( float $granted, array $from, array $to, string $effective, string $term_ends_on, int $term_days = 0 ): array {
		if ( $term_days > 0 ) {
			$share      = ProRata::ratio( $effective, $term_ends_on, $term_days );
			$after      = round( ( $granted + ( Terms::total_hours( $to ) - Terms::total_hours( $from ) ) * $share ) * 2 ) / 2;
			$adjustment = round( max( 0.0, $after ) - $granted, 2 );
			$left       = round( $share * max( 1, (int) ( $from['validity_months'] ?? 12 ) ), 4 );
		} else {
			$left       = self::months_left( $effective, $term_ends_on );
			$adjustment = round( $left * ( self::monthly_hours( $to ) - self::monthly_hours( $from ) ), 2 );
		}

		return array(
			'months_left' => $left,
			'adjustment'  => $adjustment,
			'year_before' => round( $granted, 2 ),
			'year_after'  => round( $granted + $adjustment, 2 ),
		);
	}

	/**
	 * The package hours a client still has unspent at a moment, which a renewal
	 * closes (COMM-4). Walks the ledger in order, taking each use from what could
	 * have been used at that time — top-ups that expire first, then the package,
	 * then top-ups that never do — so hours spent before a top-up was bought
	 * come off the package, not off the top-up.
	 *
	 * @param array<int, array<string, mixed>> $entries Ledger entries, oldest first.
	 * @param int                              $at      Unix time; entries from then on are left out.
	 * @return float
	 */
	public static function unused_package_hours( array $entries, int $at ): float {
		$pools   = array(
			'package' => 0.0,
			'drawn'   => 0.0,
			'topups'  => array(),
		);
		$balance = 0.0;

		foreach ( $entries as $entry ) {
			if ( (int) $entry['occurred_at'] >= $at ) {
				continue;
			}

			$type     = (string) $entry['event_type'];
			$hours    = (float) $entry['hours'];
			$balance += $hours;

			if ( Entries::ALLOCATION === $type || Entries::ROLLOVER === $type ) {
				$pools['package'] += $hours;
			} elseif ( Entries::TOP_UP === $type ) {
				$pools['topups'][] = array(
					'left'    => $hours,
					'cap'     => $hours,
					'expires' => (int) $entry['expires_at'],
				);
			} elseif ( $hours < 0 ) {
				self::draw( $pools, -$hours, Entries::EXPIRY === $type, (int) $entry['occurred_at'] );
			} else {
				self::restore( $pools, $hours );
			}
		}

		return max( 0.0, round( min( $pools['package'], $balance ), 2 ) );
	}

	/**
	 * Takes hours out of the pools in the order they are used.
	 *
	 * @param array<string, mixed> $pools        The pools, changed in place.
	 * @param float                $size         Hours to take.
	 * @param bool                 $package_only Whether only the package may be used, as when it is closed.
	 * @param int                  $when         Unix time of the use.
	 */
	private static function draw( array &$pools, float $size, bool $package_only, int $when ): void {
		$order = array_keys( $pools['topups'] );

		usort(
			$order,
			static function ( int $a, int $b ) use ( $pools ): int {
				$x = 0 === $pools['topups'][ $a ]['expires'] ? PHP_INT_MAX : $pools['topups'][ $a ]['expires'];
				$y = 0 === $pools['topups'][ $b ]['expires'] ? PHP_INT_MAX : $pools['topups'][ $b ]['expires'];

				return $x <=> $y;
			}
		);

		$live = array();

		foreach ( $order as $i ) {
			$expires = $pools['topups'][ $i ]['expires'];

			if ( ! $package_only && ( 0 === $expires || $expires > $when ) ) {
				$live[] = $i;
			}
		}

		foreach ( $live as $i ) {
			if ( 0 !== $pools['topups'][ $i ]['expires'] ) {
				$size -= self::take( $pools['topups'][ $i ]['left'], $size );
			}
		}

		$took              = $package_only ? $size : min( $size, max( 0.0, $pools['package'] ) );
		$pools['package'] -= $took;
		$pools['drawn']   += $took;
		$size             -= $took;

		foreach ( $live as $i ) {
			if ( 0 === $pools['topups'][ $i ]['expires'] ) {
				$size -= self::take( $pools['topups'][ $i ]['left'], $size );
			}
		}

		// What is left over is owed, and shows as the package going short.
		$pools['package'] -= $size;
	}

	/**
	 * Takes up to a size out of one pool.
	 *
	 * @param float $left The pool, changed in place.
	 * @param float $size What is wanted.
	 * @return float What was taken.
	 */
	private static function take( float &$left, float $size ): float {
		$took  = min( $size, max( 0.0, $left ) );
		$left -= $took;

		return $took;
	}

	/**
	 * Puts hours back (a release, a credit) in the reverse of the order they
	 * were taken: top-ups that never expire, then the package as far as it was
	 * drawn on, then top-ups that do expire.
	 *
	 * @param array<string, mixed> $pools The pools, changed in place.
	 * @param float                $size  Hours to put back.
	 */
	private static function restore( array &$pools, float $size ): void {
		foreach ( array_keys( $pools['topups'] ) as $i ) {
			if ( 0 === $pools['topups'][ $i ]['expires'] ) {
				$size -= self::give( $pools['topups'][ $i ], $size );
			}
		}

		$back              = min( $size, $pools['drawn'] );
		$pools['package'] += $back;
		$pools['drawn']   -= $back;
		$size             -= $back;

		foreach ( array_keys( $pools['topups'] ) as $i ) {
			if ( 0 !== $pools['topups'][ $i ]['expires'] ) {
				$size -= self::give( $pools['topups'][ $i ], $size );
			}
		}

		// A credit beyond anything that was drawn on is simply more package.
		$pools['package'] += $size;
	}

	/**
	 * Puts up to a size back into one top-up, no further than it was bought for.
	 *
	 * @param array<string, mixed> $pool The top-up, changed in place.
	 * @param float                $size What is to go back.
	 * @return float What went back.
	 */
	private static function give( array &$pool, float $size ): float {
		$back          = min( $size, max( 0.0, $pool['cap'] - $pool['left'] ) );
		$pool['left'] += $back;

		return $back;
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
