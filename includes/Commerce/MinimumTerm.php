<?php
/**
 * The six-month minimum term.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Commerce;

/**
 * A client gets their full year's hours up front, so they cannot cancel until
 * six months after they started. The clock runs from the original start and
 * is not restarted by a change of package, a renewal or a suspension; it
 * starts again only for somebody who cancelled and came back.
 *
 * Pure: the callers pass the periods in.
 */
final class MinimumTerm {

	/**
	 * How long a client must stay.
	 */
	public const MONTHS = 6;

	/**
	 * When the client's current run of support began.
	 *
	 * @param array<int, array<string, mixed>> $periods A site's periods.
	 * @return string YYYY-MM-DD, or '' when it has never had support.
	 */
	public static function started_on( array $periods ): string {
		usort(
			$periods,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['starts_on'], (string) $b['starts_on'] );
			}
		);

		$start = '';
		$prior = null;

		foreach ( $periods as $period ) {
			if ( null === $prior || in_array( (string) $prior['ended_because'], array( Support::CANCELLED, Support::LAPSE ), true ) ) {
				$start = (string) $period['starts_on'];
			}

			$prior = $period;
		}

		return $start;
	}

	/**
	 * The first day cancelling is allowed.
	 *
	 * @param string $started_on YYYY-MM-DD.
	 * @return string YYYY-MM-DD.
	 */
	public static function allowed_from( string $started_on ): string {
		return PlanChange::add_months( $started_on, self::MONTHS );
	}

	/**
	 * Whether cancelling on a date is too soon.
	 *
	 * @param string $started_on YYYY-MM-DD, or '' when there is no start.
	 * @param string $on         YYYY-MM-DD the cancellation would apply.
	 * @return bool
	 */
	public static function blocks( string $started_on, string $on ): bool {
		return '' !== $started_on && $on < self::allowed_from( $started_on );
	}

	/**
	 * Why a cancel is refused, in a sentence.
	 *
	 * @param string $started_on YYYY-MM-DD.
	 * @return string
	 */
	public static function reason( string $started_on ): string {
		return sprintf(
			/* translators: 1: the date support began, 2: the first date it can be cancelled */
			__( 'Support has a six-month minimum term from %1$s, so it cannot be cancelled before %2$s.', 'blueworx-forge' ),
			PlanChange::long_day( $started_on ),
			PlanChange::long_day( self::allowed_from( $started_on ) )
		);
	}
}
