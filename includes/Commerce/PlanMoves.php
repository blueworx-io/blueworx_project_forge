<?php
/**
 * Moving a client between support packages, renewing and ending them.
 *
 * @package Blueworx\Forge
 */

declare( strict_types = 1 );

namespace Blueworx\Forge\Commerce;

/**
 * #687. What happens to a client's hours and cover when their plan changes.
 * Nothing here knows about SureCart: it is told what changed and when, and
 * does the same thing whoever said so.
 *
 * Every move writes three things that agree with each other — the period
 * (which package, from when), the ledger line (what moved, and why), and the
 * history row (the same why, for the client). Nothing waits for approval.
 */
final class PlanMoves {

	/**
	 * How many terms one pass will renew in one go: enough to catch up after
	 * a long gap, few enough that a bad date cannot loop for ever.
	 */
	public const MOST_RENEWALS = 3;

	/**
	 * Starts a client on a package, for a full year, from a date.
	 *
	 * @param array<string, mixed> $site    The client site.
	 * @param array<string, mixed> $package The catalogue package.
	 * @param string               $from    YYYY-MM-DD.
	 * @param int                  $actor   Who it was done for.
	 * @param string               $ref     The SureCart subscription's reference.
	 * @return array<string, mixed>|null The history row, or null.
	 */
	public static function start( array $site, array $package, string $from, int $actor, string $ref ): ?array {
		$key     = $ref . '|start|' . $from;
		$version = Packages::current_version( (string) $package['id'] );

		if ( null === $version || PlanChanges::exists( $key ) ) {
			return null;
		}

		$period = Assignments::assign(
			array(
				'client_site_id'     => (string) $site['id'],
				'client_id'          => (string) $site['client_id'],
				'package_version_id' => (string) $version['id'],
				'starts_on'          => $from,
				'surecart_ref'       => $ref,
				'note'               => __( 'Started from SureCart.', 'blueworx-forge' ),
			),
			$actor
		);

		if ( null === $period ) {
			return null;
		}

		return PlanChanges::record(
			array(
				'client_site_id' => (string) $site['id'],
				'client_id'      => (string) $site['client_id'],
				'kind'           => PlanChanges::STARTED,
				'event_key'      => $key,
				'effective_on'   => $from,
				'to_package'     => (string) $version['name'],
				'hours_after'    => (float) $period['hours_granted'],
				'adjustment'     => (float) $period['hours_granted'],
				'currency'       => (string) $version['currency'],
				'reason'         => sprintf(
					/* translators: 1: package name, 2: date such as 4 Dec 2026, 3: hours */
					__( 'Started on %1$s on %2$s with %3$s hours for the year.', 'blueworx-forge' ),
					(string) $version['name'],
					PlanChange::long_day( $from ),
					PlanChange::figure( (float) $period['hours_granted'] )
				),
			),
			$actor
		);
	}

	/**
	 * Moves a client to another package from a date, inside the term they are
	 * in, and re-works the year's hours.
	 *
	 * @param array<string, mixed> $running   The period being left.
	 * @param array<string, mixed> $package   The catalogue package moved to.
	 * @param string               $effective YYYY-MM-DD, when SureCart applied it.
	 * @param int                  $actor     Who it was done for.
	 * @param string               $ref       The SureCart subscription's reference.
	 * @return array<string, mixed>|null The history row, or null when it was already done or could not be.
	 */
	public static function move( array $running, array $package, string $effective, int $actor, string $ref ): ?array {
		$site = (string) $running['client_site_id'];
		$from = Packages::version( (string) $running['package_version_id'] );
		$to   = Packages::current_version( (string) $package['id'] );

		if ( null === $from || null === $to || $from['package_id'] === $to['package_id'] ) {
			return null;
		}

		// Never before the period began, and never in the future: SureCart
		// has applied it, so it is already true.
		$today     = gmdate( 'Y-m-d', bwx_forge_now() );
		$effective = max( (string) $running['starts_on'], min( $effective, $today ) );
		$key       = $ref . '|move|' . $effective . '|' . $to['package_id'];

		if ( PlanChanges::exists( $key ) ) {
			return null;
		}

		$calc    = PlanChange::recalculate( self::granted_in_term( $site, (string) $running['term_ends_on'] ), $from, $to, $effective, (string) $running['term_ends_on'] );
		$landing = PlanChange::land( (float) $calc['adjustment'], Ledger::balance( $site ) );
		$settle  = PlanChange::settle_amount( (float) $landing['settle_hours'], $to );
		$reason  = PlanChange::reason( (string) $from['name'], (string) $to['name'], $effective, $calc );

		if ( (float) $landing['settle_hours'] > 0 ) {
			$reason .= ' ' . sprintf(
				/* translators: 1: hours, 2: currency code, 3: amount */
				__( '%1$s hours were used beyond the new total, to settle: %2$s %3$s.', 'blueworx-forge' ),
				PlanChange::figure( (float) $landing['settle_hours'] ),
				(string) $to['currency'],
				number_format_i18n( $settle )
			);
		}

		$moved = self::post( $site, (float) $landing['post'], $reason, $effective, $actor );

		if ( false === $moved ) {
			return null;
		}

		$period = Assignments::change_package( $running, $to, $effective, (float) $calc['year_after'], $actor );

		if ( null === $period ) {
			// The period would not write, so the hours go back as they were.
			self::post( $site, - (float) $landing['post'], __( 'Plan change could not be saved; hours put back.', 'blueworx-forge' ), $effective, $actor );

			return null;
		}

		return PlanChanges::record(
			array(
				'client_site_id' => $site,
				'client_id'      => (string) $running['client_id'],
				'kind'           => PlanChange::monthly_hours( $to ) >= PlanChange::monthly_hours( $from ) ? PlanChanges::UPGRADE : PlanChanges::DOWNGRADE,
				'event_key'      => $key,
				'effective_on'   => $effective,
				'from_package'   => (string) $from['name'],
				'to_package'     => (string) $to['name'],
				'hours_before'   => (float) $calc['year_before'],
				'hours_after'    => (float) $calc['year_after'],
				'adjustment'     => (float) $landing['post'],
				'settle_hours'   => (float) $landing['settle_hours'],
				'settle_amount'  => $settle,
				'currency'       => (string) $to['currency'],
				'reason'         => $reason,
			),
			$actor
		);
	}

	/**
	 * Starts the next term on the package a client is paying for, once the last
	 * one has run out and SureCart has taken the renewal.
	 *
	 * @param array<string, mixed> $latest  The period that ended with its term.
	 * @param array<string, mixed> $package The catalogue package they are on now.
	 * @param int                  $actor   Who it was done for.
	 * @param string               $ref     The SureCart subscription's reference.
	 * @return array<string, mixed>|null The history row, or null.
	 */
	public static function renew( array $latest, array $package, int $actor, string $ref ): ?array {
		$from    = gmdate( 'Y-m-d', (int) strtotime( (string) $latest['term_ends_on'] . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );
		$key     = $ref . '|renew|' . $from;
		$version = Packages::current_version( (string) $package['id'] );

		if ( null === $version || PlanChanges::exists( $key ) ) {
			return null;
		}

		$period = Assignments::assign(
			array(
				'client_site_id'     => (string) $latest['client_site_id'],
				'client_id'          => (string) $latest['client_id'],
				'package_version_id' => (string) $version['id'],
				'starts_on'          => $from,
				'surecart_ref'       => $ref,
			),
			$actor,
			Support::RENEWED
		);

		if ( null === $period ) {
			return null;
		}

		$before = Packages::version( (string) $latest['package_version_id'] );

		return PlanChanges::record(
			array(
				'client_site_id' => (string) $latest['client_site_id'],
				'client_id'      => (string) $latest['client_id'],
				'kind'           => PlanChanges::RENEWED,
				'event_key'      => $key,
				'effective_on'   => $from,
				'from_package'   => null === $before ? '' : (string) $before['name'],
				'to_package'     => (string) $version['name'],
				'hours_after'    => (float) $period['hours_granted'],
				'adjustment'     => (float) $period['hours_granted'],
				'currency'       => (string) $version['currency'],
				'reason'         => sprintf(
					/* translators: 1: package name, 2: date such as 4 Sep 2027, 3: hours */
					__( 'Renewed on %1$s from %2$s. %3$s hours added for the new year.', 'blueworx-forge' ),
					(string) $version['name'],
					PlanChange::long_day( $from ),
					PlanChange::figure( (float) $period['hours_granted'] )
				),
			),
			$actor
		);
	}

	/**
	 * Ends a client's cover from a date, unless they are still inside the
	 * minimum term, in which case the attempt is written down and the cover
	 * stays.
	 *
	 * Hours used beyond what was paid for are not settled on a cancellation
	 * (Luke, 22 Dec).
	 *
	 * @param array<string, mixed> $running   The running period.
	 * @param string               $effective YYYY-MM-DD, when SureCart ended it.
	 * @param int                  $actor     Who it was done for.
	 * @param string               $ref       The SureCart subscription's reference.
	 * @return array<string, mixed>|null The history row, or null when nothing was written.
	 */
	public static function cancel( array $running, string $effective, int $actor, string $ref ): ?array {
		$site    = (string) $running['client_site_id'];
		$started = MinimumTerm::started_on( Assignments::for_site( $site ) );
		$version = Packages::version( (string) $running['package_version_id'] );
		$name    = null === $version ? '' : (string) $version['name'];

		if ( MinimumTerm::blocks( $started, $effective ) ) {
			$key = $ref . '|held|' . $effective;

			if ( PlanChanges::exists( $key ) ) {
				return null;
			}

			return PlanChanges::record(
				array(
					'client_site_id' => $site,
					'client_id'      => (string) $running['client_id'],
					'kind'           => PlanChanges::HELD,
					'event_key'      => $key,
					'effective_on'   => $effective,
					'from_package'   => $name,
					'reason'         => MinimumTerm::reason( $started ) . ' ' . __( 'Support carries on until it is reviewed.', 'blueworx-forge' ),
				),
				$actor
			);
		}

		$key = $ref . '|cancel|' . $effective;

		if ( PlanChanges::exists( $key ) || ! Assignments::cancel( $site, $effective, $actor, Support::CANCELLED ) ) {
			return null;
		}

		return PlanChanges::record(
			array(
				'client_site_id' => $site,
				'client_id'      => (string) $running['client_id'],
				'kind'           => PlanChanges::CANCELLED,
				'event_key'      => $key,
				'effective_on'   => $effective,
				'from_package'   => $name,
				'reason'         => sprintf(
					/* translators: %s: a date such as 4 Mar 2027 */
					__( 'Support cancelled on %s.', 'blueworx-forge' ),
					PlanChange::long_day( $effective )
				),
			),
			$actor
		);
	}

	/**
	 * What the term has been given so far: the latest period in the term that
	 * says what the year gives. A suspension's period gives nothing of its own.
	 *
	 * @param string $client_site_id The site.
	 * @param string $term_ends_on   YYYY-MM-DD, the term's last day.
	 * @return float
	 */
	public static function granted_in_term( string $client_site_id, string $term_ends_on ): float {
		$granted = 0.0;

		foreach ( Assignments::for_site( $client_site_id ) as $period ) {
			if ( (string) $period['term_ends_on'] === $term_ends_on && (float) $period['hours_granted'] > 0 ) {
				$granted = (float) $period['hours_granted'];
			}
		}

		return $granted;
	}

	/**
	 * Puts hours on, or takes them off, the ledger on the day they apply.
	 *
	 * @param string $client_site_id The site.
	 * @param float  $hours          Signed.
	 * @param string $reason         Why, in words.
	 * @param string $on             YYYY-MM-DD.
	 * @param int    $actor          Who it was done for.
	 * @return bool False when the ledger refused it. A nought change is nothing to post and counts as done.
	 */
	private static function post( string $client_site_id, float $hours, string $reason, string $on, int $actor ): bool {
		if ( 0.0 === round( $hours, 2 ) ) {
			return true;
		}

		return null !== Ledger::append(
			array(
				'client_site_id' => $client_site_id,
				'event_type'     => Entries::ADJUSTMENT,
				'hours'          => $hours,
				'source_type'    => 'plan-change',
				'source_id'      => $client_site_id,
				'reason'         => $reason,
				'actor'          => $actor,
				'occurred_at'    => (int) strtotime( $on . ' 00:00:00 UTC' ),
			)
		);
	}
}
