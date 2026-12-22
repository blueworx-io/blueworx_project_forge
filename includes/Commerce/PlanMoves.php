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

		if ( null === $version ) {
			return null;
		}

		$hours  = Terms::total_hours( $version );
		$reason = sprintf(
			/* translators: 1: package name, 2: date such as 4 Dec 2026, 3: hours */
			__( 'Started on %1$s on %2$s with %3$s hours for the year.', 'blueworx-forge' ),
			(string) $version['name'],
			PlanChange::long_day( $from ),
			PlanChange::figure( $hours )
		);

		return self::atomically(
			static function () use ( $site, $version, $from, $actor, $ref, $key, $hours, $reason ): ?array {
				$claimed = PlanChanges::record(
					array(
						'client_site_id' => (string) $site['id'],
						'client_id'      => (string) $site['client_id'],
						'kind'           => PlanChanges::STARTED,
						'event_key'      => $key,
						'effective_on'   => $from,
						'to_package'     => (string) $version['name'],
						'hours_after'    => $hours,
						'adjustment'     => $hours,
						'currency'       => (string) $version['currency'],
						'reason'         => $reason,
					),
					$actor
				);

				if ( null === $claimed ) {
					return null;
				}

				$period = Assignments::assign(
					array(
						'client_site_id'     => (string) $site['id'],
						'client_id'          => (string) $site['client_id'],
						'package_version_id' => (string) $version['id'],
						'starts_on'          => $from,
						'surecart_ref'       => $ref,
						'reason'             => $reason,
						'note'               => __( 'Started from SureCart.', 'blueworx-forge' ),
					),
					$actor
				);

				return null === $period ? null : $claimed;
			}
		);
	}

	/**
	 * Moves a client to another package from a date, inside the term they are
	 * in, and re-works the year's hours.
	 *
	 * The history row is written first, as the claim on this change: the period,
	 * the ledger line and the row stand or fall together, and a second sync
	 * running at the same moment finds the claim taken and does nothing.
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
		// Tied to the period being left as well as the date and the destination,
		// so a move back and forth in one day is not taken for a retry of the first.
		$key = $ref . '|move|' . $effective . '|' . $running['id'] . '|' . $to['package_id'];

		if ( PlanChanges::exists( $key ) ) {
			return null;
		}

		/*
		 * To the end of the cover this period was actually sold for, which is
		 * the term's end unless it was pro-rated to an earlier date: the hours
		 * it granted stop there, so the adjustment must too.
		 */
		$ends    = '' !== (string) $running['ends_on'] ? (string) $running['ends_on'] : (string) $running['term_ends_on'];
		$calc    = PlanChange::recalculate( self::granted_in_term( $site, (string) $running['term_ends_on'] ), $from, $to, $effective, $ends, ! empty( $running['prorated'] ) ? self::term_days( $site, $from, (string) $running['term_ends_on'] ) : 0 );
		$landing = PlanChange::land( (float) $calc['adjustment'], Ledger::balance( $site ) );
		$settle  = PlanChange::settle_amount( (float) $landing['settle_hours'], $to );
		$reason  = PlanChange::reason( (string) $from['name'], (string) $to['name'], $effective, $calc );

		// Hours only: what the extra comes to is money, and a ledger line or a
		// Manager's view carries no prices. The amount is its own field.
		if ( (float) $landing['settle_hours'] > 0 ) {
			$reason .= ' ' . sprintf(
				/* translators: %s: hours */
				__( '%s hours were used beyond the new total, to settle.', 'blueworx-forge' ),
				PlanChange::figure( (float) $landing['settle_hours'] )
			);
		}

		return self::atomically(
			static function () use ( $running, $site, $from, $to, $effective, $key, $calc, $landing, $settle, $reason, $actor ): ?array {
				$claimed = PlanChanges::record(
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

				if ( null === $claimed || ! self::post( $site, (float) $landing['post'], $reason, $effective, $actor ) ) {
					return null;
				}

				$period = Assignments::change_package( $running, $to, $effective, (float) $calc['year_after'], $actor );

				return null === $period ? null : $claimed;
			}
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
		// From the day after the cover ended: the shared renewal date a period
		// was sold to (COMM-1) where there is one, else the term's own end.
		$from    = gmdate( 'Y-m-d', (int) strtotime( self::cover_ends( $latest ) . ' 00:00:00 UTC' ) + DAY_IN_SECONDS );
		$key     = $ref . '|renew|' . $from;
		$version = Packages::current_version( (string) $package['id'] );

		if ( null === $version ) {
			return null;
		}

		$before = Packages::version( (string) $latest['package_version_id'] );
		$hours  = Terms::total_hours( $version );
		$reason = sprintf(
			/* translators: 1: package name, 2: date such as 4 Sep 2027, 3: hours */
			__( 'Renewed on %1$s from %2$s. %3$s hours added for the new year.', 'blueworx-forge' ),
			(string) $version['name'],
			PlanChange::long_day( $from ),
			PlanChange::figure( $hours )
		);

		return self::atomically(
			static function () use ( $latest, $version, $before, $from, $key, $hours, $reason, $actor, $ref ): ?array {
				$claimed = PlanChanges::record(
					array(
						'client_site_id' => (string) $latest['client_site_id'],
						'client_id'      => (string) $latest['client_id'],
						'kind'           => PlanChanges::RENEWED,
						'event_key'      => $key,
						'effective_on'   => $from,
						'from_package'   => null === $before ? '' : (string) $before['name'],
						'to_package'     => (string) $version['name'],
						'hours_after'    => $hours,
						'adjustment'     => $hours,
						'currency'       => (string) $version['currency'],
						'reason'         => $reason,
					),
					$actor
				);

				if ( null === $claimed ) {
					return null;
				}

				// What is unused is worked out from the ledger as it stood on the day
				// of renewal, before the new term's hours are added to it.
				$unused = self::unused_package_hours( (string) $latest['client_site_id'], $from );

				$period = Assignments::assign(
					array(
						'client_site_id'     => (string) $latest['client_site_id'],
						'client_id'          => (string) $latest['client_id'],
						'package_version_id' => (string) $version['id'],
						'starts_on'          => $from,
						'surecart_ref'       => $ref,
						'reason'             => $reason,
					),
					$actor,
					Support::RENEWED
				);

				if ( null === $period ) {
					return null;
				}

				// No rollover of unused package hours at renewal (COMM-4); top-ups
				// keep to their own expiry. Closed once the new term's hours are in,
				// so the balance can always cover it, and dated the renewal day, so
				// nothing added after that day is touched.
				if ( $unused > 0 && null === Ledger::append(
					array(
						'client_site_id' => (string) $latest['client_site_id'],
						'event_type'     => Entries::EXPIRY,
						'hours'          => $unused,
						'source_type'    => 'plan-change',
						'source_id'      => (string) $latest['client_site_id'],
						'reason'         => sprintf(
							/* translators: %s: hours */
							__( 'Unused hours from the last term closed at renewal: %s.', 'blueworx-forge' ),
							PlanChange::figure( $unused )
						),
						'actor'          => $actor,
						'occurred_at'    => (int) strtotime( $from . ' 00:00:00 UTC' ),
					)
				) ) {
					return null;
				}

				return $claimed;
			}
		);
	}

	/**
	 * Ends a client's cover from a date, unless they are still inside the
	 * minimum term, in which case the attempt is written down and the cover
	 * stays.
	 *
	 * Hours used beyond what was paid for are not settled on a cancellation
	 * (Luke, 22 Dec). A cancellation moves no hours, and the ledger refuses a
	 * line with none, so it is explained by the period ending as cancelled and
	 * by the history row.
	 *
	 * @param array<string, mixed> $running   The period the cancellation affects.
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
			return PlanChanges::record(
				array(
					'client_site_id' => $site,
					'client_id'      => (string) $running['client_id'],
					'kind'           => PlanChanges::HELD,
					'event_key'      => $ref . '|held|' . $effective,
					'effective_on'   => $effective,
					'from_package'   => $name,
					'reason'         => MinimumTerm::reason( $started ) . ' ' . __( 'Support carries on until it is reviewed.', 'blueworx-forge' ),
				),
				$actor
			);
		}

		return self::atomically(
			static function () use ( $running, $site, $effective, $name, $actor, $ref ): ?array {
				$claimed = PlanChanges::record(
					array(
						'client_site_id' => $site,
						'client_id'      => (string) $running['client_id'],
						'kind'           => PlanChanges::CANCELLED,
						'event_key'      => $ref . '|cancel|' . $effective,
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

				return null === $claimed || ! Assignments::cancel( $site, $effective, $actor, Support::CANCELLED ) ? null : $claimed;
			}
		);
	}

	/**
	 * Runs a change as one unit: the claim on it, the period and the ledger
	 * line are all kept or none are, the way {@see Subscriptions::replace()}
	 * keeps its rows. A second caller at the same moment cannot take the claim
	 * until this one has finished, and then finds it taken.
	 *
	 * @param callable $work Returns the history row, or null to undo everything.
	 * @return array<string, mixed>|null
	 */
	private static function atomically( callable $work ): ?array {
		global $wpdb;

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A transaction has no core API.
		$wpdb->query( 'START TRANSACTION' );
		$done = $work();
		if ( null === $done ) {
			$wpdb->query( 'ROLLBACK' );
		} else {
			$wpdb->query( 'COMMIT' );
		}
		// phpcs:enable

		return $done;
	}

	/**
	 * The last day a period covers: the date it was sold to, or its term's end.
	 *
	 * @param array<string, mixed> $period The period.
	 * @return string YYYY-MM-DD.
	 */
	public static function cover_ends( array $period ): string {
		return '' !== (string) $period['ends_on'] ? (string) $period['ends_on'] : (string) $period['term_ends_on'];
	}

	/**
	 * The package hours still unspent on a date, which a renewal closes.
	 *
	 * @param string $client_site_id The site.
	 * @param string $on             YYYY-MM-DD the renewal applies.
	 * @return float
	 */
	public static function unused_package_hours( string $client_site_id, string $on ): float {
		return PlanChange::unused_package_hours( Ledger::for_site( $client_site_id ), (int) strtotime( $on . ' 00:00:00 UTC' ) );
	}

	/**
	 * The days in a full term, measured as a pro-rata grant measures them: from
	 * the day the term first began, for the months it runs.
	 *
	 * @param string               $client_site_id The site.
	 * @param array<string, mixed> $version        The package version being left.
	 * @param string               $term_ends_on   YYYY-MM-DD, the term's last day.
	 * @return int
	 */
	private static function term_days( string $client_site_id, array $version, string $term_ends_on ): int {
		$began = '';

		foreach ( Assignments::for_site( $client_site_id ) as $period ) {
			if ( (string) $period['term_ends_on'] === $term_ends_on && ( '' === $began || (string) $period['starts_on'] < $began ) ) {
				$began = (string) $period['starts_on'];
			}
		}

		return '' === $began ? 0 : ProRata::days( $began, ProRata::term_end( $began, max( 1, (int) $version['validity_months'] ) ) );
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
